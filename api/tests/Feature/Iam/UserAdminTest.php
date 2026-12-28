<?php

use App\Modules\Auth\Notifications\AuthLinkNotification;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->teacherRole = Role::query()->withoutGlobalScopes()->whereNull('tenant_id')->where('key', 'teacher')->first();
});

it('invites a new staff member with a role at one school', function () {
    Notification::fake();

    $response = $this->actingAsUser($this->admin)->postJson('/api/v1/users', [
        'email' => 'new.teacher@example.com',
        'first_name' => 'Noura',
        'phone' => '050 765 4321',
        'roles' => [['role_id' => $this->teacherRole->id, 'school_id' => $this->school->id]],
    ])->assertCreated()
        ->assertJsonPath('data.status', 'INVITED')
        ->assertJsonPath('data.phone', '+971507654321')
        ->assertJsonPath('data.roles.0.role_key', 'teacher');

    $invited = User::query()->withoutGlobalScopes()->find($response->json('data.id'));
    $notification = null;
    Notification::assertSentTo($invited, AuthLinkNotification::class, function ($n) use (&$notification) {
        $notification = $n;

        return $n->kind === 'invite';
    });
    parse_str(parse_url($notification->url, PHP_URL_QUERY), $q);

    $this->postJson('/api/v1/auth/invite/accept', ['token' => $q['token'], 'password' => 'Welcome-2027-pass', 'password_confirmation' => 'Welcome-2027-pass'])
        ->assertOk()->assertJsonStructure(['access_token']);
    $this->assertDatabaseHas('users', ['id' => $invited->id, 'status' => 'ACTIVE']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'CREATE', 'entity_type' => 'User', 'entity_id' => $invited->id, 'actor_user_id' => $this->admin->id]);
});

it('keeps emails unique inside a tenant but not across tenants', function () {
    Notification::fake();
    $payload = ['email' => 'dup@example.com', 'first_name' => 'A', 'roles' => [['role_id' => $this->teacherRole->id]]];

    $this->actingAsUser($this->admin)->postJson('/api/v1/users', $payload)->assertCreated();
    $this->actingAsUser($this->admin)->postJson('/api/v1/users', $payload)->assertStatus(422)->assertJsonValidationErrors('email');

    [$otherTenant] = $this->tenantWithSchool();
    $otherAdmin = $this->userWithRole($otherTenant, 'school_admin');
    $this->actingAsUser($otherAdmin)->postJson('/api/v1/users', $payload)->assertCreated();
});

it('never lets a tenant grant the platform super admin role', function () {
    $superAdmin = Role::query()->withoutGlobalScopes()->where('key', 'super_admin')->first();

    $this->actingAsUser($this->admin)->postJson('/api/v1/users', [
        'email' => 'x@example.com', 'first_name' => 'X', 'roles' => [['role_id' => $superAdmin->id]],
    ])->assertStatus(422)->assertJsonValidationErrors('roles.0.role_id');
});

it('forbids staff without the permission', function () {
    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);

    $this->actingAsUser($teacher)->getJson('/api/v1/users')->assertForbidden();
    $this->actingAsUser($teacher)->postJson('/api/v1/users', [])->assertForbidden();
});

it('replaces role assignments and records the change', function () {
    $user = $this->userWithRole($this->tenant, 'receptionist', $this->school->id);

    $this->actingAsUser($this->admin)->putJson("/api/v1/users/{$user->id}/roles", [
        'roles' => [['role_id' => $this->teacherRole->id, 'school_id' => $this->school->id]],
    ])->assertOk()->assertJsonCount(1, 'data.roles')->assertJsonPath('data.roles.0.role_key', 'teacher');

    $this->assertDatabaseHas('audit_logs', ['action' => 'PERMISSION_CHANGE', 'entity_id' => $user->id]);
});

it('does not let admins delete or suspend themselves', function () {
    $this->actingAsUser($this->admin)->deleteJson("/api/v1/users/{$this->admin->id}")->assertStatus(422);
    $this->actingAsUser($this->admin)->patchJson("/api/v1/users/{$this->admin->id}", ['status' => 'SUSPENDED'])->assertStatus(422);
});

it('lists and searches users', function () {
    $this->userWithRole($this->tenant, 'teacher', null, ['first_name' => 'Zainab']);

    $this->actingAsUser($this->admin)->getJson('/api/v1/users?search=Zain')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.first_name', 'Zainab');
    $this->actingAsUser($this->admin)->getJson('/api/v1/users?role=teacher')->assertJsonCount(1, 'data');
});

it('soft deletes a user and signs them out', function () {
    $user = $this->userWithRole($this->tenant, 'teacher');

    $this->actingAsUser($this->admin)->deleteJson("/api/v1/users/{$user->id}")->assertNoContent();

    $this->assertSoftDeleted('users', ['id' => $user->id]);
    $this->actingAsUser($user)->getJson('/api/v1/me')->assertUnauthorized();
});

it('emails an active user a password link and refuses one for invited or suspended logins', function () {
    Notification::fake();
    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id, ['status' => 'ACTIVE']);
    $as = fn () => $this->actingAsUser($this->admin);

    $as()->postJson("/api/v1/users/{$teacher->id}/password-link")->assertStatus(202);
    Notification::assertSentTo($teacher, AuthLinkNotification::class);
    $this->assertDatabaseHas('audit_logs', ['action' => 'UPDATE', 'entity_type' => 'User', 'entity_id' => $teacher->id]);

    $invited = $this->userWithRole($this->tenant, 'teacher', $this->school->id, ['status' => 'INVITED']);
    $as()->postJson("/api/v1/users/{$invited->id}/password-link")->assertStatus(422);
    $as()->patchJson("/api/v1/users/{$teacher->id}", ['status' => 'SUSPENDED'])->assertOk();
    $as()->postJson("/api/v1/users/{$teacher->id}/password-link")->assertStatus(422);

    // A teacher may not send links to others.
    $other = $this->userWithRole($this->tenant, 'teacher', $this->school->id, ['status' => 'ACTIVE']);
    $this->actingAsUser($other)->postJson("/api/v1/users/{$invited->id}/password-link")->assertForbidden();
});

it('answers a guest without a JSON header with 401, not an error page', function () {
    $this->get('/api/v1/me')->assertUnauthorized();
});

it('lets an admin set the password, without an invite, and asks for a new one at first sign-in', function () {
    Notification::fake();
    $body = ['email' => 'set.pass@example.com', 'first_name' => 'Huda', 'roles' => [['role_id' => $this->teacherRole->id, 'school_id' => $this->school->id]]];

    $this->actingAsUser($this->admin)->postJson('/api/v1/users', $body + ['password' => 'Start-2027-pass', 'password_confirmation' => 'Other-2027-pass'])->assertStatus(422)->assertJsonValidationErrors('password');
    $this->actingAsUser($this->admin)->postJson('/api/v1/users', $body + ['password' => 'short1', 'password_confirmation' => 'short1'])->assertStatus(422)->assertJsonValidationErrors('password');

    $id = $this->actingAsUser($this->admin)->postJson('/api/v1/users', $body + ['password' => 'Start-2027-pass', 'password_confirmation' => 'Start-2027-pass', 'must_change_password' => true])
        ->assertCreated()->assertJsonPath('data.status', 'ACTIVE')->assertJsonPath('data.must_change_password', true)->json('data.id');
    Notification::assertNothingSent();
    $log = DB::table('audit_logs')->where('entity_id', $id)->get();
    expect($log->pluck('after')->implode(' '))->toContain('set by admin')
        ->and($log->pluck('after')->implode(' '))->not->toContain('Start-2027-pass')->not->toContain('$2y$');

    $token = $this->postJson('/api/v1/auth/login', ['email' => 'set.pass@example.com', 'password' => 'Start-2027-pass'])->assertOk()->json('access_token');
    $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/me')->assertJsonPath('data.user.must_change_password', true);
    $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/auth/password/change', ['current_password' => 'Start-2027-pass', 'password' => 'Mine-2027-better', 'password_confirmation' => 'Mine-2027-better'])->assertOk();
    $this->assertDatabaseHas('users', ['id' => $id, 'must_change_password' => false]);
});

it('lets an admin set a new password for an existing user and signs them out', function () {
    $user = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($this->admin)->putJson("/api/v1/users/{$user->id}/password", ['password' => 'Fresh-2027-pass', 'password_confirmation' => 'Fresh-2027-nope'])->assertStatus(422);
    $this->actingAsUser($this->admin)->putJson("/api/v1/users/{$user->id}/password", ['password' => 'Fresh-2027-pass', 'password_confirmation' => 'Fresh-2027-pass', 'must_change_password' => false])
        ->assertOk()->assertJsonPath('data.must_change_password', false);
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Fresh-2027-pass'])->assertOk();
    expect(DB::table('audit_logs')->where('entity_id', $user->id)->pluck('after')->implode(' '))->toContain('set by admin')->not->toContain('Fresh-2027-pass');

    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($teacher)->putJson("/api/v1/users/{$user->id}/password", ['password' => 'Fresh-2027-pass', 'password_confirmation' => 'Fresh-2027-pass'])->assertForbidden();
});

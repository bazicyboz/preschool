<?php

use App\Modules\Iam\Models\User;
use Database\Factories\UserFactory;

it('signs a staff member in and returns tokens', function () {
    [$tenant, $school] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'principal', $school->id);

    $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD]);

    $response->assertOk()
        ->assertJsonStructure(['access_token', 'refresh_token', 'expires_in', 'token_type'])
        ->assertCookie('refresh_token');
    expect($response->json('expires_in'))->toBe(900);
    $this->assertDatabaseHas('audit_logs', ['action' => 'LOGIN', 'entity_id' => $user->id]);

    $this->withToken($response->json('access_token'))->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', $user->email)
        ->assertJsonPath('data.schools.0.id', $school->id)
        ->assertJsonFragment(['admissions.application.approve']);
});

it('rejects a wrong password without saying whether the email exists', function () {
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'teacher');

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
        ->assertStatus(422)->assertJsonValidationErrors('email');

    $this->assertDatabaseHas('users', ['id' => $user->id, 'failed_login_count' => 1]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'LOGIN_FAILED', 'entity_id' => $user->id]);
});

it('locks the account after five failed attempts', function () {
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'teacher');

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
        ->assertStatus(423)->assertJsonPath('code', 'account_locked');
});

it('does not sign in suspended users', function () {
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'teacher', null, ['status' => 'SUSPENDED']);

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD])
        ->assertStatus(403)->assertJsonPath('code', 'account_inactive');
});

it('asks for the school group when one email exists in two tenants', function () {
    [$tenantA] = $this->tenantWithSchool();
    [$tenantB] = $this->tenantWithSchool();
    $this->userWithRole($tenantA, 'teacher', null, ['email' => 'shared@example.com']);
    $userB = $this->userWithRole($tenantB, 'teacher', null, ['email' => 'shared@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'shared@example.com', 'password' => UserFactory::PASSWORD])
        ->assertStatus(422)->assertJsonPath('code', 'tenant_required');

    $token = $this->postJson('/api/v1/auth/login', ['email' => 'shared@example.com', 'password' => UserFactory::PASSWORD, 'tenant' => $tenantB->slug])
        ->assertOk()->json('access_token');

    $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('data.user.id', $userB->id);
});

it('refuses requests without a valid token', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->withToken('not-a-jwt')->getJson('/api/v1/me')->assertUnauthorized();
});

it('refuses a token once the user is suspended', function () {
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'teacher');
    $this->actingAsUser($user)->getJson('/api/v1/me')->assertOk();

    User::query()->withoutGlobalScopes()->whereKey($user->id)->update(['status' => 'SUSPENDED']);

    $this->getJson('/api/v1/me')->assertUnauthorized();
});

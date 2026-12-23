<?php

use App\Modules\Auth\Notifications\AuthLinkNotification;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;

function tokenFrom(AuthLinkNotification $n): string
{
    parse_str(parse_url($n->url, PHP_URL_QUERY), $query);

    return $query['token'];
}

it('resets a password from an emailed link and signs out other sessions', function () {
    Notification::fake();
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'accountant');
    $refresh = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD])->json('refresh_token');

    $this->postJson('/api/v1/auth/password/forgot', ['email' => $user->email])->assertStatus(202);

    $notification = null;
    Notification::assertSentTo($user, AuthLinkNotification::class, function ($n) use (&$notification) {
        $notification = $n;

        return $n->kind === 'reset' && str_contains($n->url, '/reset-password?token=');
    });

    $this->postJson('/api/v1/auth/password/reset', ['token' => tokenFrom($notification), 'password' => 'New-password-2027', 'password_confirmation' => 'New-password-2027'])
        ->assertOk();

    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $refresh])->assertUnauthorized();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'New-password-2027'])->assertOk();
    $this->postJson('/api/v1/auth/password/reset', ['token' => tokenFrom($notification), 'password' => 'Other-password-2027', 'password_confirmation' => 'Other-password-2027'])
        ->assertStatus(422);
});

it('answers the same for unknown emails', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@example.com'])->assertStatus(202);

    Notification::assertNothingSent();
});

it('rejects weak passwords', function () {
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'teacher');

    $this->actingAsUser($user)->postJson('/api/v1/auth/password/change', [
        'current_password' => UserFactory::PASSWORD, 'password' => 'short', 'password_confirmation' => 'short',
    ])->assertStatus(422)->assertJsonValidationErrors('password');
});

it('changes the password when the current one is right', function () {
    [$tenant] = $this->tenantWithSchool();
    $user = $this->userWithRole($tenant, 'teacher');

    $this->actingAsUser($user)->postJson('/api/v1/auth/password/change', [
        'current_password' => 'not-it', 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1',
    ])->assertStatus(422)->assertJsonValidationErrors('current_password');

    $this->actingAsUser($user)->postJson('/api/v1/auth/password/change', [
        'current_password' => UserFactory::PASSWORD, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1',
    ])->assertOk();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Brand-new-pass-1'])->assertOk();
});

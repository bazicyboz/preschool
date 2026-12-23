<?php

use Database\Factories\UserFactory;

function login(object $test, $user): array
{
    return $test->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => UserFactory::PASSWORD])->assertOk()->json();
}

it('rotates the refresh token on every use', function () {
    [$tenant] = $this->tenantWithSchool();
    $tokens = login($this, $this->userWithRole($tenant, 'teacher'));

    $next = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertOk()->json();

    expect($next['refresh_token'])->not->toBe($tokens['refresh_token']);
    $this->withToken($next['access_token'])->getJson('/api/v1/me')->assertOk();
});

it('accepts the refresh token from the httpOnly cookie', function () {
    [$tenant] = $this->tenantWithSchool();
    $tokens = login($this, $this->userWithRole($tenant, 'teacher'));

    $this->withCredentials()->withUnencryptedCookie('refresh_token', $tokens['refresh_token'])
        ->postJson('/api/v1/auth/refresh')->assertOk()->assertCookie('refresh_token');
});

it('revokes the whole family when an old refresh token is reused', function () {
    [$tenant] = $this->tenantWithSchool();
    $tokens = login($this, $this->userWithRole($tenant, 'teacher'));
    $next = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertOk()->json();

    // Someone replays the first token: refused, and the legitimate newer token dies too.
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $next['refresh_token']])->assertUnauthorized();
});

it('revokes the refresh token on logout', function () {
    [$tenant] = $this->tenantWithSchool();
    $tokens = login($this, $this->userWithRole($tenant, 'teacher'));

    $this->postJson('/api/v1/auth/logout', ['refresh_token' => $tokens['refresh_token']])->assertOk();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
});

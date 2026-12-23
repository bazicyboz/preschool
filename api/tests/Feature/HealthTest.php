<?php

it('reports the API and database as healthy', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok')
        ->assertHeader('X-Request-Id');
});

it('keeps a well-formed request id from the caller', function () {
    $this->getJson('/api/v1/health', ['X-Request-Id' => 'abc12345-test'])
        ->assertHeader('X-Request-Id', 'abc12345-test');
});

it('answers in Arabic when asked', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'], ['Accept-Language' => 'ar'])
        ->assertStatus(422)
        ->assertHeader('Content-Language', 'ar')
        ->assertJsonPath('message', 'البريد الإلكتروني أو كلمة المرور غير صحيحة.');
});

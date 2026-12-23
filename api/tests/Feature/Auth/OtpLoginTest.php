<?php

use App\Modules\Auth\Services\OtpSender;

beforeEach(function () {
    $this->sent = new class implements OtpSender
    {
        public array $messages = [];

        public function send(string $destination, string $channel, string $code, string $locale): void
        {
            $this->messages[] = compact('destination', 'channel', 'code');
        }
    };
    $this->app->instance(OtpSender::class, $this->sent);

    [$this->tenant] = $this->tenantWithSchool();
    $this->parent = $this->userWithRole($this->tenant, 'parent', null, ['email' => null, 'phone' => '+971501234567', 'password_hash' => null]);
});

it('signs a parent in with a code sent to their phone', function () {
    $this->postJson('/api/v1/auth/otp/request', ['tenant' => $this->tenant->slug, 'phone' => '050 123 4567', 'channel' => 'WHATSAPP'])
        ->assertStatus(202);

    expect($this->sent->messages)->toHaveCount(1)
        ->and($this->sent->messages[0]['destination'])->toBe('+971501234567')
        ->and($this->sent->messages[0]['channel'])->toBe('WHATSAPP');

    $this->postJson('/api/v1/auth/otp/verify', ['tenant' => $this->tenant->slug, 'phone' => '+971501234567', 'code' => $this->sent->messages[0]['code']])
        ->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);

    $this->assertDatabaseMissing('users', ['id' => $this->parent->id, 'phone_verified_at' => null]);
});

it('gives the same answer for unknown numbers and sends nothing', function () {
    $this->postJson('/api/v1/auth/otp/request', ['tenant' => $this->tenant->slug, 'phone' => '0559999999'])
        ->assertStatus(202);

    expect($this->sent->messages)->toBeEmpty();
});

it('stops accepting a code after five wrong attempts', function () {
    $this->postJson('/api/v1/auth/otp/request', ['tenant' => $this->tenant->slug, 'phone' => '0501234567'])->assertStatus(202);
    $code = $this->sent->messages[0]['code'];
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/otp/verify', ['tenant' => $this->tenant->slug, 'phone' => '0501234567', 'code' => $wrong])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/otp/verify', ['tenant' => $this->tenant->slug, 'phone' => '0501234567', 'code' => $code])->assertStatus(422);
});

it('does not accept a code once it has been used', function () {
    $this->postJson('/api/v1/auth/otp/request', ['tenant' => $this->tenant->slug, 'phone' => '0501234567'])->assertStatus(202);
    $payload = ['tenant' => $this->tenant->slug, 'phone' => '0501234567', 'code' => $this->sent->messages[0]['code']];

    $this->postJson('/api/v1/auth/otp/verify', $payload)->assertOk();
    $this->postJson('/api/v1/auth/otp/verify', $payload)->assertStatus(422);
});

it('does not let a code from one school group sign in at another', function () {
    [$otherTenant] = $this->tenantWithSchool();
    $this->postJson('/api/v1/auth/otp/request', ['tenant' => $this->tenant->slug, 'phone' => '0501234567'])->assertStatus(202);

    $this->postJson('/api/v1/auth/otp/verify', ['tenant' => $otherTenant->slug, 'phone' => '0501234567', 'code' => $this->sent->messages[0]['code']])
        ->assertStatus(422);
});

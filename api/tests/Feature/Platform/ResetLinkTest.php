<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

it('prints a set-password link that lets the admin choose a new password', function () {
    [$tenant] = $this->tenantWithSchool();
    $admin = $this->userWithRole($tenant, 'school_admin');

    $this->artisan('preschool:reset-link')->expectsOutputToContain($admin->email)->assertSuccessful();

    expect(Artisan::call('preschool:reset-link', ['email' => $admin->email]))->toBe(0);
    $output = Artisan::output();
    preg_match('/reset-password\?token=([A-Za-z0-9]+)/', $output, $m);
    expect($m[1] ?? null)->not->toBeNull();

    $this->postJson('/api/v1/auth/password/reset', ['token' => $m[1], 'password' => 'NewGarden2027x', 'password_confirmation' => 'NewGarden2027x'])->assertOk();
    $this->postJson('/api/v1/auth/password/reset', ['token' => $m[1], 'password' => 'NewGarden2027x', 'password_confirmation' => 'NewGarden2027x'])->assertStatus(422);
    $slug = DB::table('tenants')->where('id', $tenant->id)->value('slug');
    $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'NewGarden2027x', 'tenant' => $slug])->assertOk();
});

it('refuses unknown emails and asks which group when an email is in two', function () {
    [$a] = $this->tenantWithSchool();
    [$b] = $this->tenantWithSchool();
    $first = $this->userWithRole($a, 'school_admin');
    DB::table('users')->where('id', $first->id)->update(['email' => 'same@example.com']);
    $second = $this->userWithRole($b, 'school_admin');
    DB::table('users')->where('id', $second->id)->update(['email' => 'same@example.com']);

    $this->artisan('preschool:reset-link', ['email' => 'nobody@example.com'])->assertFailed();
    $this->artisan('preschool:reset-link', ['email' => 'same@example.com'])->expectsOutputToContain('more than one')->assertFailed();
    $slug = DB::table('tenants')->where('id', $b->id)->value('slug');
    $this->artisan('preschool:reset-link', ['email' => 'same@example.com', '--tenant' => $slug])->expectsOutputToContain('reset-password?token=')->assertSuccessful();
});

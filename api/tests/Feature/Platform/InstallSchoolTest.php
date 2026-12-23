<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('creates the school group, branch and an invited School Admin', function () {
    Notification::fake();

    $this->artisan('preschool:install', [
        '--group' => 'Gulf Kids Group', '--slug' => 'gulf-kids', '--branch' => 'Gulf Kids, Al Barsha', '--code' => 'brs',
        '--admin-email' => 'owner@example.com', '--admin-name' => 'Basma',
    ])->expectsOutputToContain('accept-invite?token=')->assertSuccessful();

    $tenant = DB::table('tenants')->where('slug', 'gulf-kids')->first();
    expect($tenant)->not->toBeNull();
    $this->assertDatabaseHas('schools', ['tenant_id' => $tenant->id, 'code' => 'BRS']);
    $this->assertDatabaseHas('users', ['tenant_id' => $tenant->id, 'email' => 'owner@example.com', 'status' => 'INVITED']);
    Notification::assertCount(1);

    $this->artisan('preschool:install', [
        '--group' => 'Again', '--slug' => 'gulf-kids', '--branch' => 'X', '--code' => 'X', '--admin-email' => 'a@example.com', '--admin-name' => 'A',
    ])->assertFailed();
});

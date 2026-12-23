<?php

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantViolation;

/*
| Cross-tenant suite: a user in tenant B must never read or change tenant A.
*/

beforeEach(function () {
    [$this->tenantA, $this->schoolA] = $this->tenantWithSchool();
    [$this->tenantB, $this->schoolB] = $this->tenantWithSchool();
    $this->adminA = $this->userWithRole($this->tenantA, 'school_admin');
    $this->adminB = $this->userWithRole($this->tenantB, 'school_admin');
});

it('hides other tenants from list endpoints', function () {
    $this->actingAsUser($this->adminB)->getJson('/api/v1/users')
        ->assertOk()->assertJsonMissing(['id' => $this->adminA->id]);
    $this->actingAsUser($this->adminB)->getJson('/api/v1/schools')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->schoolB->id);
});

it('returns 404 for another tenant\'s records on every verb', function () {
    $as = $this->actingAsUser($this->adminB);

    $as->getJson("/api/v1/users/{$this->adminA->id}")->assertNotFound();
    $as->patchJson("/api/v1/users/{$this->adminA->id}", ['first_name' => 'Hacked'])->assertNotFound();
    $as->deleteJson("/api/v1/users/{$this->adminA->id}")->assertNotFound();
    $as->getJson("/api/v1/schools/{$this->schoolA->id}")->assertNotFound();
    $as->patchJson("/api/v1/schools/{$this->schoolA->id}", ['name_en' => 'Hacked'])->assertNotFound();

    $this->assertDatabaseHas('users', ['id' => $this->adminA->id, 'first_name' => $this->adminA->first_name]);
    $this->assertDatabaseHas('schools', ['id' => $this->schoolA->id, 'name_en' => $this->schoolA->name_en]);
});

it('cannot assign another tenant\'s school to a user', function () {
    $as = $this->actingAsUser($this->adminB);
    $roleId = $as->getJson('/api/v1/roles')->json('data.0.id');

    $as->postJson('/api/v1/users', ['email' => 'x@example.com', 'first_name' => 'X', 'roles' => [['role_id' => $roleId, 'school_id' => $this->schoolA->id]]])
        ->assertStatus(422)->assertJsonValidationErrors('roles.0.school_id');
});

it('fails closed when no tenant is in context', function () {
    expect(School::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0);
});

it('refuses to write a row for another tenant', function () {
    app(TenantContext::class)->run($this->tenantB->id, fn () => School::query()->forceCreate([
        'tenant_id' => $this->tenantA->id, 'code' => 'EVIL', 'name_en' => 'Evil',
    ]));
})->throws(TenantViolation::class);

it('refuses to create a tenant row with no tenant at all', function () {
    School::query()->create(['code' => 'NONE', 'name_en' => 'No tenant']);
})->throws(TenantViolation::class);

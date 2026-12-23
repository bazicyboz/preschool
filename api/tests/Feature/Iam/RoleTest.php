<?php

use App\Modules\Iam\Models\Role;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('lists the system roles without the platform role', function () {
    $keys = collect($this->actingAsUser($this->admin)->getJson('/api/v1/roles')->assertOk()->json('data'))->pluck('key');

    expect($keys)->toContain('teacher', 'principal', 'parent', 'driver')->not->toContain('super_admin');
});

it('creates a custom role cloned from a template and edits its permissions', function () {
    $teacher = Role::query()->withoutGlobalScopes()->where('key', 'teacher')->first();

    $id = $this->actingAsUser($this->admin)->postJson('/api/v1/roles', [
        'key' => 'lead_teacher', 'name_en' => 'Lead teacher', 'clone_from' => $teacher->id, 'permissions' => ['academics.class.update'],
    ])->assertCreated()->assertJsonFragment(['academics.class.update'])->assertJsonFragment(['attendance.student.read'])->json('data.id');

    $this->actingAsUser($this->admin)->putJson("/api/v1/roles/$id/permissions", ['permissions' => ['crm.lead.read']])
        ->assertOk()->assertJsonPath('data.permissions', ['crm.lead.read']);

    $this->actingAsUser($this->admin)->putJson("/api/v1/roles/$id/permissions", ['permissions' => ['made.up.permission']])
        ->assertStatus(422);
});

it('does not allow editing system roles', function () {
    $teacher = Role::query()->withoutGlobalScopes()->where('key', 'teacher')->first();

    $this->actingAsUser($this->admin)->putJson("/api/v1/roles/{$teacher->id}/permissions", ['permissions' => []])->assertStatus(422);
    $this->actingAsUser($this->admin)->deleteJson("/api/v1/roles/{$teacher->id}")->assertStatus(422);
});

it('lists the permission catalogue by module', function () {
    $this->actingAsUser($this->admin)->getJson('/api/v1/permissions')
        ->assertOk()
        ->assertJsonStructure(['data' => ['crm', 'finance', 'students']])
        ->assertJsonFragment(['key' => 'students.medical.read', 'is_sensitive' => true]);
});

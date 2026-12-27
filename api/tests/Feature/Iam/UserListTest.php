<?php

require_once __DIR__.'/../SchoolSetup.php';
require_once __DIR__.'/../Portal/PortalTestHelpers.php';

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('lists parents with the children they are linked to, and filters by role', function () {
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);

    $rows = collect($this->actingAsUser($this->admin)->getJson('/api/v1/users?role=parent&per_page=50')->assertOk()->json('data'));
    expect($rows->pluck('id')->all())->toBe([$parent->id])
        ->and(collect($rows[0]['linked_children'])->pluck('name_en')->sort()->values()->all())->toHaveCount(2);

    $staff = collect($this->actingAsUser($this->admin)->getJson('/api/v1/users?role=teacher')->json('data'));
    expect($staff->pluck('id'))->toContain($this->s->teacherUser->id)->and($staff[0]['linked_children'])->toBe([]);
});

<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Academics\Models\Program;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('lists programs with their classes, edits them and deletes only unused ones', function () {
    $as = fn () => $this->actingAsUser($this->admin);
    $new = $as()->postJson('/api/v1/programs', ['code' => 'TB', 'name_en' => 'Tiny Buds', 'name_ar' => 'البراعم', 'min_age_months' => 18, 'max_age_months' => 30, 'sequence' => 1])->assertCreated()->json('data');
    $as()->postJson('/api/v1/programs', ['code' => 'TB', 'name_en' => 'Again'])->assertStatus(422)->assertJsonValidationErrors('code');
    $as()->patchJson("/api/v1/programs/{$new['id']}", ['min_age_months' => 30, 'max_age_months' => 18])->assertStatus(422)->assertJsonValidationErrors('max_age_months');
    $as()->patchJson("/api/v1/programs/{$new['id']}", ['name_en' => 'Tiny Buds Toddlers', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

    $rows = collect($as()->getJson('/api/v1/programs')->assertOk()->json('data'))->keyBy('id');
    expect($rows[$this->s->program->id]['classes_count'])->toBeGreaterThan(0)->and($rows[$new['id']]['classes_count'])->toBe(0);

    $as()->deleteJson("/api/v1/programs/{$this->s->program->id}")->assertStatus(422)->assertJsonValidationErrors('program');
    $as()->deleteJson("/api/v1/programs/{$new['id']}")->assertNoContent();
    expect(Program::query()->withoutGlobalScopes()->whereKey($new['id'])->exists())->toBeFalse();
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/programs', ['code' => 'X', 'name_en' => 'X'])->assertForbidden();
});

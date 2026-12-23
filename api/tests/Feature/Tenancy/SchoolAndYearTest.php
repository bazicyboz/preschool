<?php

use App\Modules\Tenancy\Models\School;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('limits a principal to their own branch', function () {
    $other = School::factory()->create(['tenant_id' => $this->tenant->id]);
    $principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);

    $this->actingAsUser($principal)->getJson('/api/v1/schools')->assertJsonCount(1, 'data');
    $this->actingAsUser($principal)->getJson("/api/v1/schools/{$other->id}")->assertNotFound();
    $this->actingAsUser($this->admin)->getJson('/api/v1/schools')->assertJsonCount(2, 'data');
});

it('creates a branch with a code unique per tenant', function () {
    $this->actingAsUser($this->admin)->postJson('/api/v1/schools', ['code' => 'MIR', 'name_en' => 'Mirdif', 'emirate' => 'DXB'])->assertCreated();
    $this->actingAsUser($this->admin)->postJson('/api/v1/schools', ['code' => 'MIR', 'name_en' => 'Again'])->assertStatus(422);
});

it('keeps exactly one current academic year', function () {
    $as = $this->actingAsUser($this->admin);
    $first = $as->postJson('/api/v1/academic-years', ['name' => '2026-2027', 'start_date' => '2026-08-31', 'end_date' => '2027-07-02', 'is_current' => true])->assertCreated()->json('data.id');
    $second = $as->postJson('/api/v1/academic-years', ['name' => '2027-2028', 'start_date' => '2027-08-30', 'end_date' => '2028-07-01'])->assertCreated()->json('data.id');

    $as->postJson("/api/v1/academic-years/$second/make-current")->assertOk()->assertJsonPath('data.is_current', true);

    $this->assertDatabaseHas('academic_years', ['id' => $first, 'is_current' => false]);
    $as->postJson('/api/v1/academic-years', ['name' => 'bad', 'start_date' => '2028-08-30', 'end_date' => '2028-01-01'])->assertStatus(422);
});

it('keeps terms inside their academic year', function () {
    $as = $this->actingAsUser($this->admin);
    $year = $as->postJson('/api/v1/academic-years', ['name' => '2026-2027', 'start_date' => '2026-08-31', 'end_date' => '2027-07-02'])->json('data.id');

    $as->postJson('/api/v1/terms', ['academic_year_id' => $year, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => '2026-08-31', 'end_date' => '2026-12-11'])->assertCreated();
    $as->postJson('/api/v1/terms', ['academic_year_id' => $year, 'name' => 'Term 9', 'sequence' => 9, 'start_date' => '2027-06-01', 'end_date' => '2027-08-01'])->assertStatus(422);
    $as->getJson("/api/v1/academic-years/$year")->assertJsonCount(1, 'data.terms');
});

it('stores tenant settings with per-school overrides', function () {
    $as = $this->actingAsUser($this->admin);
    $as->putJson('/api/v1/settings', ['settings' => ['finance.invoice_due_days' => 14, 'attendance.cutoff_time' => '09:30']])->assertOk();
    $as->putJson('/api/v1/settings', ['school_id' => $this->school->id, 'settings' => ['finance.invoice_due_days' => 7]])->assertOk();

    expect($as->getJson('/api/v1/settings?school_id='.$this->school->id)->json('data.settings'))
        ->toEqualCanonicalizing(['finance.invoice_due_days' => 7, 'attendance.cutoff_time' => '09:30']);
    expect($as->getJson('/api/v1/settings')->json('data.settings'))
        ->toMatchArray(['finance.invoice_due_days' => 14]);
});

it('records before and after values in the audit log with secrets redacted', function () {
    $as = $this->actingAsUser($this->admin);
    $as->patchJson("/api/v1/schools/{$this->school->id}", ['name_en' => 'Renamed branch'])->assertOk();

    $log = $as->getJson('/api/v1/audit-logs?filter[entity_type]=School&filter[action]=UPDATE')->assertOk()->json('data.0');
    expect($log['before']['name_en'])->toBe($this->school->name_en)
        ->and($log['after']['name_en'])->toBe('Renamed branch')
        ->and($log['actor_user_id'])->toBe($this->admin->id);

    $created = $as->getJson('/api/v1/audit-logs?filter[entity_type]=User&filter[action]=CREATE&filter[entity_id]='.$this->admin->id)->json('data.0');
    expect($created['after']['password_hash'])->toBe('[redacted]');
});

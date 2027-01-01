<?php

require_once __DIR__.'/CrmTestHelpers.php';

use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadSource;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin', $this->school->id);
    $this->teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
});

it('makes the Instagram enquiry link once and turns its enquiries into Instagram leads', function () {
    $this->actingAsUser($this->teacher)->postJson('/api/v1/enquiry-link')->assertForbidden();
    expect($this->actingAsUser($this->admin)->getJson('/api/v1/enquiry-link')->assertOk()->json('data.form'))->toBeNull();
    $key = $this->actingAsUser($this->admin)->postJson('/api/v1/enquiry-link')->assertOk()->json('data.form.public_key');
    expect($this->actingAsUser($this->admin)->postJson('/api/v1/enquiry-link')->json('data.form.public_key'))->toBe($key);

    $info = $this->getJson("/api/v1/public/enquiries/{$key}")->assertOk()->json('data');
    expect($info['school']['name_en'])->toBe($this->school->name_en)->and($info['consent_version'])->toBe('link-1');

    $payload = [
        'parent_first_name' => 'Fatima', 'parent_last_name' => 'Al Hosani', 'phone' => '050 123 4567', 'preferred_locale' => 'ar',
        'children' => [['first_name' => 'Maryam', 'date_of_birth' => now()->subYears(3)->toDateString(), 'program_code' => 'FS1']],
        'interests' => ['FS1', 'Daycare'], 'start' => 'NEXT_TERM', 'consent' => true, 'consent_version' => 'link-1', 'source' => 'instagram',
    ];
    $this->postJson("/api/v1/public/enquiries/{$key}", $payload, ['Origin' => 'https://evil.example'])->assertForbidden();
    $this->postJson("/api/v1/public/enquiries/{$key}", array_merge($payload, ['source' => 'myspace']))->assertStatus(422)->assertJsonValidationErrors('source');
    $this->postJson("/api/v1/public/enquiries/{$key}", $payload, ['Origin' => 'http://localhost'])->assertCreated();

    $lead = Lead::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->latest('created_at')->firstOrFail();
    $source = LeadSource::query()->withoutGlobalScopes()->findOrFail($lead->source_id);
    expect($source->key)->toBe('instagram')->and($lead->utm)->toMatchArray(['utm_source' => 'instagram', 'utm_medium' => 'link'])
        ->and($lead->notes)->toContain('Interested in: FS1, Daycare')->and($lead->notes)->toContain('Start: next term');
    expect($this->actingAsUser($this->admin)->getJson('/api/v1/enquiry-link')->json('data.instagram_leads'))->toBe(1);

    // A second enquiry from the same mobile is flagged as a possible duplicate.
    $this->postJson("/api/v1/public/enquiries/{$key}", $payload)->assertCreated();
    expect(Lead::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->whereNotNull('duplicate_of_id')->count())->toBe(1);
});

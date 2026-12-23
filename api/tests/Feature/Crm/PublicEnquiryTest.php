<?php

use Illuminate\Support\Facades\DB;

require_once __DIR__.'/CrmTestHelpers.php';

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->url = '/api/v1/public/enquiries/'.$this->crm['form']->public_key;
    $this->payload = [
        'parent_first_name' => 'Huda',
        'phone' => '0504445566',
        'children' => [['first_name' => 'Saif', 'date_of_birth' => '2022-09-10', 'program_code' => 'FS1']],
        'consent' => true,
        'consent_version' => 'v1',
        'marketing_opt_in' => false,
        'utm' => ['utm_source' => 'google', 'utm_campaign' => 'autumn-intake'],
    ];
});

it('turns a website enquiry into a lead with consent recorded', function () {
    $reference = $this->postJson($this->url, $this->payload, ['Origin' => 'https://www.littlestars.ae'])
        ->assertCreated()->json('reference');

    $this->assertDatabaseHas('leads', [
        'lead_no' => $reference, 'tenant_id' => $this->tenant->id, 'school_id' => $this->school->id,
        'phone_normalized' => '+971504445566', 'source_id' => $this->crm['source']->id, 'campaign' => 'autumn-intake',
    ]);
    $this->assertDatabaseHas('lead_children', ['first_name' => 'Saif', 'program_id' => $this->crm['program']->id]);
    $this->assertDatabaseHas('consents', ['type' => 'DATA_PROCESSING', 'granted' => true, 'text_version' => 'v1', 'source' => 'web_form']);
    $this->assertDatabaseHas('consents', ['type' => 'MARKETING', 'granted' => false]);
});

it('shows the form definition with the consent wording', function () {
    $this->getJson($this->url)->assertOk()
        ->assertJsonPath('data.consent_version', 'v1')
        ->assertJsonPath('data.programs.0.code', 'FS1');
});

it('rejects submissions from other websites', function () {
    $this->postJson($this->url, $this->payload, ['Origin' => 'https://evil.example'])->assertForbidden();
});

it('requires consent to the current wording', function () {
    $this->postJson($this->url, ['consent' => false] + $this->payload)->assertStatus(422)->assertJsonValidationErrors('consent');
    $this->postJson($this->url, ['consent_version' => 'old'] + $this->payload)->assertStatus(422)->assertJsonValidationErrors('consent_version');
});

it('drops bot submissions that fill the hidden field', function () {
    $this->postJson($this->url, $this->payload + ['website' => 'http://spam.example'])->assertStatus(422);
    $this->assertDatabaseCount('leads', 0);
});

it('links a repeat enquiry to the earlier lead', function () {
    $this->postJson($this->url, $this->payload)->assertCreated();
    $this->postJson($this->url, $this->payload)->assertCreated();

    $first = DB::table('leads')->orderBy('created_at')->first();
    $this->assertDatabaseHas('leads', ['duplicate_of_id' => $first->id]);
});

it('returns 404 for an unknown or inactive form', function () {
    $this->postJson('/api/v1/public/enquiries/nope', $this->payload)->assertNotFound();
});

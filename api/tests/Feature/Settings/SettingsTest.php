<?php

require_once __DIR__.'/../Crm/CrmTestHelpers.php';

use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Models\MetaLeadConnection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('updates the nursery profile and logo, and only admins may', function () {
    Storage::fake('local');
    $this->actingAsUser($this->admin)->patchJson('/api/v1/organisation', ['name' => 'Talent Buds', 'name_ar' => 'تالنت بدز', 'trn' => '100234567800003', 'phone' => '+97125551234'])
        ->assertOk()->assertJsonPath('data.name', 'Talent Buds')->assertJsonPath('data.name_ar', 'تالنت بدز');
    $this->actingAsUser($this->admin)->patchJson('/api/v1/organisation', ['trn' => '123'])->assertStatus(422);
    $this->actingAsUser($this->admin)->post('/api/v1/organisation/logo', ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.has_logo', true);
    $this->actingAsUser($this->admin)->get('/api/v1/organisation/logo')->assertOk();
    $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Tenant', 'action' => 'UPDATE']);

    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($teacher)->patchJson('/api/v1/organisation', ['name' => 'X'])->assertForbidden();
    $this->actingAsUser($teacher)->patchJson('/api/v1/me', ['first_name' => 'Fatima', 'phone' => '0501234567'])->assertOk();
    $this->assertDatabaseHas('users', ['id' => $teacher->id, 'phone' => '+971501234567']);
});

it('lists and exports the audit log with filters', function () {
    $this->actingAsUser($this->admin)->patchJson("/api/v1/schools/{$this->school->id}", ['name_en' => 'Talent Buds Muroor'])->assertOk();
    $rows = $this->actingAsUser($this->admin)->getJson('/api/v1/audit-logs?filter[action]=UPDATE&filter[entity_type]=School')->assertOk()->json('data');
    expect($rows)->toHaveCount(1)->and($rows[0]['after']['name_en'])->toBe('Talent Buds Muroor')->and($rows[0]['actor_user']['id'])->toBe($this->admin->id);

    $this->actingAsUser($this->admin)->get('/api/v1/audit-logs/export?filter[entity_type]=School')->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $this->assertDatabaseHas('audit_logs', ['action' => 'EXPORT', 'entity_type' => 'AuditLog', 'tenant_id' => $this->tenant->id]);

    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($teacher)->getJson('/api/v1/audit-logs')->assertForbidden();
});

it('takes Instagram lead ads into the CRM', function () {
    $c = $this->actingAsUser($this->admin)->postJson('/api/v1/meta-connections', [
        'page_id' => '1234567890', 'page_name' => 'Talent Buds', 'school_id' => $this->school->id, 'app_secret' => 'app-secret-0123456789', 'page_access_token' => str_repeat('T', 40),
    ])->assertCreated()->json('data');
    expect($c)->not->toHaveKey('app_secret_encrypted')->and($c['has_app_secret'])->toBeTrue();

    $this->get("/api/v1/webhooks/meta-leads?hub_mode=subscribe&hub_verify_token={$c['verify_token']}&hub_challenge=abc123")->assertOk()->assertSee('abc123');
    $this->get('/api/v1/webhooks/meta-leads?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=abc123')->assertForbidden();

    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '998877665544', 'platform' => 'ig', 'form_id' => '55', 'campaign_name' => 'Spring open day', 'field_data' => [
        ['name' => 'full_name', 'values' => ['Amna Al Nuaimi']], ['name' => 'phone_number', 'values' => ['+971504445566']], ['name' => 'email', 'values' => ['amna@example.com']], ['name' => 'child_age', 'values' => ['3 years']],
    ]])]);
    $body = json_encode(['object' => 'page', 'entry' => [['id' => '1234567890', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => '998877665544', 'page_id' => '1234567890']]]]]]);
    $sig = 'sha256='.hash_hmac('sha256', $body, 'app-secret-0123456789');
    $this->call('POST', '/api/v1/webhooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $body)->assertOk();
    $this->call('POST', '/api/v1/webhooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $body)->assertOk(); // sent twice, kept once
    $this->call('POST', '/api/v1/webhooks/meta-leads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], str_replace('998877665544', '111122223333', $body))->assertOk();

    $leads = Lead::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->get();
    expect($leads)->toHaveCount(1)->and($leads[0]->parent_first_name)->toBe('Amna')->and(LeadSource::query()->withoutGlobalScopes()->find($leads[0]->source_id)->key)->toBe('instagram')
        ->and($leads[0]->campaign)->toBe('Spring open day')->and($leads[0]->notes)->toContain('Child age: 3 years');
    expect(MetaLeadConnection::query()->withoutGlobalScopes()->find($c['id'])->leads_received)->toBe(1);
});

it('records Instagram as the channel of a registration opened from an Instagram link', function () {
    $form = $this->actingAsUser($this->admin)->postJson('/api/v1/registration-forms', ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id])->json('data');
    $body = [
        'child' => ['full_name_en' => 'Noor Saeed', 'date_of_birth' => now()->subYears(3)->toDateString(), 'gender' => 'FEMALE', 'nationality' => 'AE', 'religion' => 'ISLAM', 'mother_tongue' => 'Arabic', 'emirates_id' => '784-2023-1234567-1', 'passport_no' => 'N1234567', 'position' => 'ONLY'],
        'program_id' => $this->crm['program']->id, 'preferred_start_date' => now()->addMonth()->toDateString(), 'father' => ['name' => 'Omar', 'nationality' => 'AE', 'phone' => '0501112233', 'email' => 'omar@example.com'], 'mother' => ['name' => 'Rania', 'nationality' => 'AE', 'phone' => '0504445566', 'email' => 'rania@example.com'],
        'emergency' => [['name' => 'Sara', 'phone' => '0502223344', 'relation' => 'Aunt']], 'health' => 'FIT', 'confirm' => true, 'signed_name' => 'Rania', 'consent_version' => 'registration-v1', 'channel' => 'instagram',
    ];
    $this->postJson("/api/v1/public/registration/{$form['public_key']}", $body)->assertCreated();
    $this->actingAsUser($this->admin)->getJson('/api/v1/applications?filter[channel]=instagram')->assertJsonCount(1, 'data')->assertJsonPath('data.0.channel', 'instagram');
    $this->postJson("/api/v1/public/registration/{$form['public_key']}", ['channel' => 'tiktok'] + $body)->assertStatus(422)->assertJsonValidationErrors('channel');
});

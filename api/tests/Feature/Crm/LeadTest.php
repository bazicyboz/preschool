<?php

use App\Modules\Tenancy\Models\School;

require_once __DIR__.'/CrmTestHelpers.php';

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->officer = $this->userWithRole($this->tenant, 'admission_officer', $this->school->id);
});

function newLead(object $test, array $overrides = []): array
{
    return $test->actingAsUser($test->officer)->postJson('/api/v1/leads', $overrides + [
        'school_id' => $test->school->id,
        'parent_first_name' => 'Mariam',
        'parent_last_name' => 'Al Suwaidi',
        'phone' => '050 111 2222',
        'email' => 'mariam@example.com',
        'source_id' => $test->crm['source']->id,
        'children' => [['first_name' => 'Hamdan', 'date_of_birth' => '2023-03-01', 'gender' => 'MALE', 'program_id' => $test->crm['program']->id]],
    ])->assertCreated()->json();
}

it('creates a lead with a number, the first stage and its children', function () {
    $body = newLead($this);

    expect($body['data']['lead_no'])->toStartWith('LD-')
        ->and($body['data']['phone_normalized'])->toBe('+971501112222')
        ->and($body['data']['stage']['key'])->toBe('new')
        ->and($body['data']['children'])->toHaveCount(1)
        ->and($body['possible_duplicates'])->toBeEmpty();
});

it('flags possible duplicates by phone or email', function () {
    $first = newLead($this);
    $second = newLead($this, ['phone' => '+971501112222', 'email' => 'other@example.com']);

    expect($second['possible_duplicates'][0]['id'])->toBe($first['data']['id']);
    $this->actingAsUser($this->officer)->getJson('/api/v1/leads/duplicates?email=mariam@example.com')
        ->assertOk()->assertJsonCount(1, 'data');
});

it('needs a phone or an email', function () {
    $this->actingAsUser($this->officer)->postJson('/api/v1/leads', ['parent_first_name' => 'No contact'])
        ->assertStatus(422)->assertJsonValidationErrors('phone');
});

it('logs stage changes and needs a reason to mark a lead lost', function () {
    $lead = newLead($this)['data'];
    $as = $this->actingAsUser($this->officer);

    $as->patchJson("/api/v1/leads/{$lead['id']}", ['stage_id' => $this->crm['stages']['contacted']->id])
        ->assertOk()->assertJsonPath('data.stage.key', 'contacted');
    $as->patchJson("/api/v1/leads/{$lead['id']}", ['stage_id' => $this->crm['stages']['lost']->id])
        ->assertStatus(422)->assertJsonValidationErrors('lost_reason');
    $as->patchJson("/api/v1/leads/{$lead['id']}", ['stage_id' => $this->crm['stages']['lost']->id, 'lost_reason' => 'Chose another nursery'])
        ->assertOk()->assertJsonPath('data.status', 'LOST');

    $types = collect($as->getJson("/api/v1/leads/{$lead['id']}/activities")->json('data'))->pluck('type');
    expect($types->filter(fn ($t) => $t === 'STAGE_CHANGE'))->toHaveCount(2);
});

it('records calls on the timeline and schedules follow-ups', function () {
    $lead = newLead($this)['data'];
    $as = $this->actingAsUser($this->officer);

    $as->postJson("/api/v1/leads/{$lead['id']}/activities", ['type' => 'CALL', 'direction' => 'OUTBOUND', 'outcome' => 'Wants a tour'])->assertCreated();
    $followUp = $as->postJson("/api/v1/leads/{$lead['id']}/follow-ups", ['type' => 'CALL', 'due_at' => now()->addDay()->toIso8601String(), 'purpose' => 'Confirm tour'])
        ->assertCreated()->json('data');

    $shown = $as->getJson("/api/v1/leads/{$lead['id']}")->json('data');
    expect($shown['last_contacted_at'])->not->toBeNull()
        ->and($shown['next_follow_up_at'])->not->toBeNull()
        ->and($shown['follow_ups'])->toHaveCount(1);

    $as->getJson('/api/v1/follow-ups?mine=1')->assertOk()->assertJsonCount(1, 'data');
    $as->patchJson("/api/v1/follow-ups/{$followUp['id']}", ['status' => 'DONE', 'outcome' => 'Tour booked'])
        ->assertOk()->assertJsonPath('data.status', 'DONE');
    expect($as->getJson("/api/v1/leads/{$lead['id']}")->json('data.next_follow_up_at'))->toBeNull();
});

it('assigns a lead only to staff who work on leads', function () {
    $lead = newLead($this)['data'];
    $colleague = $this->userWithRole($this->tenant, 'admission_officer', $this->school->id);
    $accountant = $this->userWithRole($this->tenant, 'accountant', $this->school->id);
    $as = $this->actingAsUser($this->officer);

    $as->postJson("/api/v1/leads/{$lead['id']}/assign", ['assigned_to_id' => $colleague->id])
        ->assertOk()->assertJsonPath('data.assigned_to_id', $colleague->id);
    $as->postJson("/api/v1/leads/{$lead['id']}/assign", ['assigned_to_id' => $accountant->id])
        ->assertStatus(422);
});

it('merges a duplicate lead into the original', function () {
    $original = newLead($this)['data'];
    $duplicate = newLead($this, ['email' => null, 'children' => [['first_name' => 'Latifa']]])['data'];
    $as = $this->actingAsUser($this->officer);

    $merged = $as->postJson("/api/v1/leads/{$duplicate['id']}/merge", ['into_lead_id' => $original['id']])->assertOk()->json('data');

    expect($merged['children'])->toHaveCount(2);
    $as->getJson("/api/v1/leads/{$duplicate['id']}")->assertJsonPath('data.status', 'DUPLICATE')->assertJsonPath('data.duplicate_of_id', $original['id']);
    $as->postJson("/api/v1/leads/{$original['id']}/merge", ['into_lead_id' => $original['id']])->assertStatus(422);
});

it('filters and searches the lead list', function () {
    newLead($this);
    newLead($this, ['parent_first_name' => 'Rashid', 'phone' => '0559998877', 'email' => null]);
    $as = $this->actingAsUser($this->officer);

    $as->getJson('/api/v1/leads?search=Rashid')->assertJsonCount(1, 'data');
    $as->getJson('/api/v1/leads?filter[status]=OPEN&sort=-created_at&per_page=1')
        ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
});

it('hides leads of a branch the user cannot access', function () {
    $otherSchool = School::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin = $this->userWithRole($this->tenant, 'school_admin');
    $lead = $this->actingAsUser($admin)->postJson('/api/v1/leads', [
        'school_id' => $otherSchool->id, 'parent_first_name' => 'Other', 'phone' => '0501231231',
    ])->assertCreated()->json('data');

    $this->actingAsUser($this->officer)->getJson("/api/v1/leads/{$lead['id']}")->assertNotFound();
    $this->actingAsUser($this->officer)->getJson('/api/v1/leads')->assertJsonCount(0, 'data');
});

it('keeps receptionists from deleting leads and teachers out of the CRM', function () {
    $lead = newLead($this)['data'];

    $this->actingAsUser($this->userWithRole($this->tenant, 'receptionist', $this->school->id))
        ->deleteJson("/api/v1/leads/{$lead['id']}")->assertForbidden();
    $this->actingAsUser($this->userWithRole($this->tenant, 'teacher', $this->school->id))
        ->getJson('/api/v1/leads')->assertForbidden();
});

it('does not show leads to another tenant', function () {
    $lead = newLead($this)['data'];
    [$otherTenant] = $this->tenantWithSchool();
    $intruder = $this->userWithRole($otherTenant, 'school_admin');

    $this->actingAsUser($intruder)->getJson("/api/v1/leads/{$lead['id']}")->assertNotFound();
    $this->actingAsUser($intruder)->postJson("/api/v1/leads/{$lead['id']}/activities", ['type' => 'NOTE', 'body' => 'x'])->assertNotFound();
});

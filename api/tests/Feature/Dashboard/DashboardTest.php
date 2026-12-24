<?php

require_once __DIR__.'/../SchoolSetup.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('shows today\'s tiles in the default order with numbers', function () {
    DB::table('student_attendance')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $this->s->childA->id,
        'class_section_id' => $this->s->classA->id, 'date' => now('Asia/Dubai')->toDateString(), 'status' => 'PRESENT']);

    $data = $this->actingAsUser($this->admin)->getJson('/api/v1/dashboard')->assertOk()->json('data');
    $tiles = collect($data['tiles']);

    expect($tiles->pluck('key')->take(4)->all())->toBe(['children_present', 'staff_in', 'fees_overdue', 'new_enquiries'])
        ->and($tiles->firstWhere('key', 'children_present'))->toMatchArray(['value' => 1, 'of' => 2, 'not_marked' => 1, 'visible' => true])
        ->and($tiles->firstWhere('key', 'collected_today')['visible'])->toBeFalse()
        ->and($data['customised'])->toBeFalse()
        ->and($data['view'])->toBe('admin')
        ->and($data['trends'])->toHaveKeys(['enquiries', 'collections', 'attendance'])
        ->and(collect($data['trends']['attendance'])->last()['value'])->toEqual(100);
});

it('saves each user\'s own layout and resets it', function () {
    $as = fn () => $this->actingAsUser($this->admin);
    $as()->putJson('/api/v1/dashboard/layout', ['tiles' => [
        ['key' => 'fees_overdue', 'visible' => true], ['key' => 'children_present', 'visible' => false], ['key' => 'collected_today', 'visible' => true],
    ]])->assertOk();

    $tiles = collect($as()->getJson('/api/v1/dashboard')->assertOk()->json('data.tiles'));
    expect($tiles->pluck('key')->take(3)->all())->toBe(['fees_overdue', 'children_present', 'collected_today'])
        ->and($tiles->firstWhere('key', 'children_present')['visible'])->toBeFalse()
        ->and($tiles->firstWhere('key', 'collected_today')['visible'])->toBeTrue()
        ->and($tiles)->toHaveCount(8);

    // Another admin still sees the default.
    $other = $this->userWithRole($this->tenant, 'school_admin');
    expect($this->actingAsUser($other)->getJson('/api/v1/dashboard/layout')->json('data.tiles.0.key'))->toBe('children_present');

    $as()->deleteJson('/api/v1/dashboard/layout')->assertOk()->assertJsonPath('data.customised', false);
    $as()->putJson('/api/v1/dashboard/layout', ['tiles' => [['key' => 'not_a_tile', 'visible' => true]]])->assertStatus(422);
});

it('opens the accountant on the fees dashboard', function () {
    $accountant = $this->userWithRole($this->tenant, 'accountant', $this->school->id);
    $data = $this->actingAsUser($accountant)->getJson('/api/v1/dashboard')->assertOk()->json('data');
    expect($data['view'])->toBe('accounts')
        ->and(collect($data['tiles'])->pluck('key')->take(2)->all())->toBe(['collected_today', 'fees_overdue'])
        ->and(collect($data['tiles'])->pluck('key'))->not->toContain('children_present', 'new_enquiries')
        ->and($data['trends'])->toHaveKey('collections')->not->toHaveKey('enquiries');
});

it('lists leave requests waiting on the principal, not their own', function () {
    $principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
    $typeId = (string) Str::uuid();
    DB::table('leave_types')->insert(['id' => $typeId, 'tenant_id' => $this->tenant->id, 'name' => 'Annual', 'days_per_year' => 30, 'is_paid' => true]);
    DB::table('leave_requests')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'staff_id' => $this->s->teacher->id, 'leave_type_id' => $typeId,
        'start_date' => '2027-01-10', 'end_date' => '2027-01-11', 'days' => 2, 'status' => 'PENDING']);

    $approvals = collect($this->actingAsUser($principal)->getJson('/api/v1/dashboard')->assertOk()->json('data.approvals'));
    expect($approvals->firstWhere('type', 'leave')['count'])->toBe(1);

    // The school admin sees it too when looking at this branch.
    expect(collect($this->actingAsUser($this->admin)->getJson("/api/v1/dashboard?school_id={$this->school->id}")->json('data.approvals'))->firstWhere('type', 'leave')['count'])->toBe(1);
});

it('refuses a branch the user cannot reach', function () {
    [, $otherSchool] = $this->tenantWithSchool();
    $principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
    $this->actingAsUser($principal)->getJson("/api/v1/dashboard?school_id={$otherSchool->id}")->assertNotFound();
});

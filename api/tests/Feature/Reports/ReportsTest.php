<?php

require_once __DIR__.'/../SchoolSetup.php';
require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Modules\Reports\Jobs\GenerateExport;
use App\Modules\Reports\ReportRegistry;
use App\Modules\Reports\ReportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->accountant = $this->userWithRole($this->tenant, 'accountant', $this->school->id);
});

function overdueInvoice(object $test, object $s, string $due, string $amount): void
{
    $id = issuedInvoice($test, $s, $amount);
    DB::table('invoices')->where('id', $id)->update(['due_date' => $due, 'issue_date' => '2026-01-01', 'status' => 'OVERDUE']);
}

it('runs every report without errors for a school admin', function () {
    foreach (ReportRegistry::REPORTS as $class) {
        $this->actingAsUser($this->admin)->getJson('/api/v1/reports/'.$class::key().'?from=2026-01-01&to=2026-12-31')
            ->assertOk()->assertJsonStructure(['data' => ['columns', 'rows', 'totals', 'row_count', 'subtitle']]);
    }
});

it('lists only the reports a role may see', function () {
    $keys = collect($this->actingAsUser($this->accountant)->getJson('/api/v1/reports')->assertOk()->json('data'))->pluck('key')->all();
    expect($keys)->toEqualCanonicalizing(['finance.aged_receivables', 'finance.collections', 'students.enrolment']);

    $this->actingAsUser($this->accountant)->getJson('/api/v1/reports/staff.leave')->assertForbidden();
    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/reports')->assertForbidden();
});

it('shows class occupancy', function () {
    $rows = collect($this->actingAsUser($this->admin)->getJson('/api/v1/reports/students.enrolment')->assertOk()->json('data.rows'));
    expect($rows->firstWhere('class', 'FS1 A')['enrolled'])->toBe(1)
        ->and($rows->sum('enrolled'))->toBe(2);
});

it('ages what each family owes', function () {
    overdueInvoice($this, $this->s, now('Asia/Dubai')->subDays(100)->toDateString(), '1000.00');
    overdueInvoice($this, $this->s, now('Asia/Dubai')->subDays(10)->toDateString(), '250.50');
    overdueInvoice($this, $this->s, now('Asia/Dubai')->addDays(20)->toDateString(), '300.00');

    $data = $this->actingAsUser($this->accountant)->getJson('/api/v1/reports/finance.aged_receivables')->assertOk()->json('data');
    expect($data['rows'][0])->toMatchArray(['invoices' => 3, 'd90_plus' => 1000, 'd0_30' => 250.5, 'not_due' => 300, 'total' => 1550.5])
        ->and($data['totals']['total'])->toEqual(1550.5);
});

it('lists collections in the period with their total', function () {
    DB::table('payments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'family_id' => $this->s->family->id,
        'receipt_no' => 'RCT-000001', 'amount' => '500.00', 'currency' => 'AED', 'method' => 'CASH', 'status' => 'SUCCEEDED', 'paid_at' => now()]);

    $data = $this->actingAsUser($this->accountant)->getJson('/api/v1/reports/finance.collections')->assertOk()->json('data');
    expect($data['rows'][0]['receipt_no'])->toBe('RCT-000001')->and($data['totals']['amount'])->toEqual(500);
});

it('exports to CSV, Excel and PDF, in English and Arabic, for the requester only', function () {
    overdueInvoice($this, $this->s, now('Asia/Dubai')->subDays(40)->toDateString(), '1200.00');
    DB::table('families')->where('id', $this->s->family->id)->update(['name' => '=HYPERLINK("x")']);

    foreach (['csv' => "\xEF\xBB\xBF", 'xlsx' => 'PK', 'pdf' => '%PDF'] as $format => $magic) {
        foreach (['en', 'ar'] as $lang) {
            $job = $this->actingAsUser($this->accountant)->withHeader('Accept-Language', $lang)
                ->postJson('/api/v1/reports/finance.aged_receivables/exports', ['format' => $format])
                ->assertCreated()->assertJsonPath('data.status', 'DONE')->json('data');

            $response = $this->actingAsUser($this->accountant)->get("/api/v1/exports/{$job['id']}/download")->assertOk();
            $body = $response->streamedContent();
            expect(str_starts_with($body, $magic))->toBeTrue();
            if ($format === 'csv') {
                expect($body)->toContain("'=HYPERLINK");
            }
        }
    }

    $this->assertDatabaseHas('audit_logs', ['action' => 'EXPORT', 'actor_user_id' => $this->accountant->id]);
    $other = $this->userWithRole($this->tenant, 'accountant', $this->school->id);
    $this->actingAsUser($other)->get("/api/v1/exports/{$job['id']}/download")->assertNotFound();
});

it('sends large exports to the queue and removes old files', function () {
    Queue::fake();
    config(['preschool.exports.sync_limit' => 0]);
    overdueInvoice($this, $this->s, now('Asia/Dubai')->subDays(5)->toDateString(), '100.00');

    $job = $this->actingAsUser($this->accountant)->postJson('/api/v1/reports/finance.aged_receivables/exports', ['format' => 'xlsx'])
        ->assertCreated()->assertJsonPath('data.status', 'QUEUED')->json('data');
    Queue::assertPushed(GenerateExport::class);

    (new GenerateExport($this->tenant->id, $job['id']))->handle(app(ReportService::class), app(TenantContext::class));
    $this->assertDatabaseHas('export_jobs', ['id' => $job['id'], 'status' => 'DONE', 'row_count' => 1]);
    expect($this->actingAsUser($this->accountant)->getJson('/api/v1/exports')->json('data.0.status'))->toBe('DONE');

    $this->travel(8)->days();
    $this->artisan('reports:prune-exports')->assertSuccessful();
    $this->assertDatabaseHas('export_jobs', ['id' => $job['id'], 'status' => 'EXPIRED']);
    $this->actingAsUser($this->accountant)->get("/api/v1/exports/{$job['id']}/download")->assertStatus(410);
});

it('keeps report periods to a year and branches to the user\'s own', function () {
    $this->actingAsUser($this->accountant)->getJson('/api/v1/reports/finance.collections?from=2025-01-01&to=2026-12-31')->assertStatus(422);
    [, $other] = $this->tenantWithSchool();
    $this->actingAsUser($this->accountant)->getJson("/api/v1/reports/finance.collections?school_id={$other->id}")->assertNotFound();
});

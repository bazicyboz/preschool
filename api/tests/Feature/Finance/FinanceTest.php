<?php

require_once __DIR__.'/../SchoolSetup.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->accountant = $this->userWithRole($this->tenant, 'accountant', $this->school->id);
    $this->principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);

    $as = fn () => $this->actingAsUser($this->admin);
    $zero = $as()->postJson('/api/v1/tax-rates', ['code' => 'ZR', 'name' => 'Zero rated', 'rate' => 0])->assertCreated()->json('data.id');
    $standard = $as()->postJson('/api/v1/tax-rates', ['code' => 'SR', 'name' => 'Standard 5%', 'rate' => 5])->assertCreated()->json('data.id');
    $this->tuition = $as()->postJson('/api/v1/fee-heads', ['code' => 'TUITION', 'name_en' => 'Tuition', 'name_ar' => 'الرسوم الدراسية', 'tax_rate_id' => $zero, 'is_discountable' => true])->assertCreated()->json('data.id');
    $this->registration = $as()->postJson('/api/v1/fee-heads', ['code' => 'REG', 'name_en' => 'Registration', 'tax_rate_id' => $standard, 'is_discountable' => false])->assertCreated()->json('data.id');
    $this->transport = $as()->postJson('/api/v1/fee-heads', ['code' => 'BUS', 'name_en' => 'Transport', 'tax_rate_id' => $standard, 'is_discountable' => true])->assertCreated()->json('data.id');

    $this->structure = $as()->postJson('/api/v1/fee-structures', [
        'school_id' => $this->school->id, 'academic_year_id' => $this->s->year->id, 'program_id' => $this->s->program->id, 'name' => 'FS1 2026-27',
        'items' => [
            ['fee_head_id' => $this->tuition, 'amount' => '30000.00', 'frequency' => 'ANNUAL'],
            ['fee_head_id' => $this->registration, 'amount' => '500.00', 'frequency' => 'ONE_TIME'],
            ['fee_head_id' => $this->transport, 'amount' => '2000.00', 'frequency' => 'TERM'],
        ],
    ])->assertCreated()->json('data.id');

    $this->plan = $as()->postJson('/api/v1/installment-plans', ['name' => 'Three terms', 'items' => [
        ['label' => 'Term 1', 'percentage' => 40, 'due_date' => '2026-09-01'],
        ['label' => 'Term 2', 'percentage' => 30, 'due_date' => '2027-01-04'],
        ['label' => 'Term 3', 'percentage' => 30, 'due_date' => '2027-04-12'],
    ]])->assertCreated()->json('data');

    $as()->putJson("/api/v1/students/{$this->s->childA->id}/fee-plan", [
        'academic_year_id' => $this->s->year->id, 'fee_structure_id' => $this->structure, 'installment_plan_id' => $this->plan['id'],
    ])->assertOk();
});

function runTerm1(object $test, bool $dryRun = false)
{
    return $test->actingAsUser($test->accountant)->postJson('/api/v1/invoice-runs', [
        'academic_year_id' => $test->s->year->id, 'label' => 'Term 1', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(14)->toDateString(),
        'frequencies' => ['ANNUAL', 'ONE_TIME', 'TERM'], 'installment_plan_item_id' => $test->plan['items'][0]['id'], 'issue' => true, 'dry_run' => $dryRun,
    ]);
}

it('refuses instalment plans that do not add up to 100 percent', function () {
    $this->actingAsUser($this->admin)->postJson('/api/v1/installment-plans', ['name' => 'Bad', 'items' => [
        ['label' => 'A', 'percentage' => 60, 'due_date' => '2026-09-01'], ['label' => 'B', 'percentage' => 30, 'due_date' => '2027-01-01'],
    ]])->assertStatus(422);
});

it('runs term invoices with instalments, a discount and VAT per fee head', function () {
    $discount = $this->actingAsUser($this->admin)->postJson('/api/v1/discounts', [
        'code' => 'SIB2', 'name' => 'Second child', 'category' => 'SIBLING', 'type' => 'PERCENT', 'value' => '10', 'requires_approval' => true, 'sibling_order' => 2,
    ])->assertCreated()->json('data.id');
    $grant = $this->actingAsUser($this->accountant)->postJson('/api/v1/student-discounts', [
        'student_id' => $this->s->childA->id, 'discount_id' => $discount, 'academic_year_id' => $this->s->year->id, 'reason' => 'Sister enrolled',
    ])->assertCreated()->assertJsonPath('data.status', 'PENDING')->json('data.id');
    $this->actingAsUser($this->accountant)->postJson("/api/v1/student-discounts/$grant/approve", ['approve' => true])->assertForbidden();
    $this->actingAsUser($this->principal)->postJson("/api/v1/student-discounts/$grant/approve", ['approve' => true])->assertOk();

    expect(runTerm1($this, true)->assertOk()->json('data'))->toMatchArray(['created' => 1, 'total' => '13215.00']);
    $this->assertDatabaseCount('invoices', 0);

    $run = runTerm1($this)->assertCreated()->json('data');
    $invoice = $this->actingAsUser($this->accountant)->getJson("/api/v1/invoices/{$run['invoices'][0]['id']}")->assertOk()->json('data');

    // Tuition 40% of 30,000 = 12,000 less 10% = 10,800 at 0% VAT.
    // Registration 500 + 5% VAT = 525 (not discountable).
    // Transport 2,000 less 10% = 1,800 + 5% VAT = 1,890.
    expect($invoice)->toMatchArray([
        'status' => 'ISSUED', 'subtotal' => '14500.00', 'discount_total' => '1400.00', 'tax_total' => '115.00', 'total' => '13215.00', 'balance_due' => '13215.00',
    ]);
    expect(collect($invoice['lines'])->pluck('line_total')->all())->toBe(['10800.00', '525.00', '1890.00']);

    // Running the same period again creates nothing.
    expect(runTerm1($this)->json('data'))->toMatchArray(['created' => 0, 'skipped' => 1]);
});

it('takes a payment, allocates it oldest first and issues a receipt', function () {
    runTerm1($this)->assertCreated();
    $invoice = DB::table('invoices')->first();

    $payment = $this->actingAsUser($this->accountant)->postJson('/api/v1/payments', [
        'school_id' => $this->school->id, 'family_id' => $this->s->family->id, 'amount' => '5000.00', 'method' => 'BANK_TRANSFER', 'reference' => 'FT-778812',
    ])->assertCreated()->json('data');

    expect($payment['receipt_no'])->toStartWith('RCT-')->and($payment['allocations'][0]['amount'])->toBe('5000.00');
    // No discount here: 12,000 tuition + 525 registration + 2,100 transport = 14,625.
    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'PARTIALLY_PAID', 'amount_paid' => '5000.00', 'balance_due' => '9625.00']);

    $this->actingAsUser($this->accountant)->postJson('/api/v1/payments', [
        'school_id' => $this->school->id, 'amount' => '10000.00', 'method' => 'CASH',
        'allocations' => [['invoice_id' => $invoice->id, 'amount' => '10000.00']],
    ])->assertStatus(422)->assertJsonValidationErrors('allocations.0.amount');

    $this->actingAsUser($this->accountant)->postJson('/api/v1/payments', [
        'school_id' => $this->school->id, 'family_id' => $this->s->family->id, 'amount' => '9625.00', 'method' => 'POS_CARD',
    ])->assertCreated();
    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'PAID', 'balance_due' => '0.00']);

    $html = $this->actingAsUser($this->accountant)->get("/api/v1/payments/{$payment['id']}/receipt")->assertOk()->getContent();
    expect($html)->toContain('إيصال استلام')->toContain('5,000.00');
    $invoiceHtml = $this->actingAsUser($this->accountant)->get("/api/v1/invoices/{$invoice->id}/print")->assertOk()->getContent();
    expect($invoiceHtml)->toContain($invoice->invoice_no)->toContain('ضريبة القيمة المضافة');
});

it('needs a second person to approve a refund, then takes it off the invoice', function () {
    runTerm1($this)->assertCreated();
    $invoice = DB::table('invoices')->first();
    $payment = $this->actingAsUser($this->accountant)->postJson('/api/v1/payments', [
        'school_id' => $this->school->id, 'amount' => '1000.00', 'method' => 'CASH', 'allocations' => [['invoice_id' => $invoice->id, 'amount' => '1000.00']],
    ])->json('data');

    $this->actingAsUser($this->admin)->postJson('/api/v1/refunds', ['payment_id' => $payment['id'], 'invoice_id' => $invoice->id, 'amount' => '1500.00', 'reason' => 'x'])
        ->assertStatus(422);
    $refund = $this->actingAsUser($this->admin)->postJson('/api/v1/refunds', [
        'payment_id' => $payment['id'], 'invoice_id' => $invoice->id, 'amount' => '400.00', 'reason' => 'Paid twice by mistake',
    ])->assertCreated()->json('data');

    $this->actingAsUser($this->admin)->postJson("/api/v1/refunds/{$refund['id']}/approve", ['approve' => true])->assertStatus(422); // own request
    $this->actingAsUser($this->accountant)->postJson("/api/v1/refunds/{$refund['id']}/approve", ['approve' => true])->assertForbidden(); // no approve right
    $this->actingAsUser($this->principal)->postJson("/api/v1/refunds/{$refund['id']}/approve", ['approve' => true])->assertOk();
    $this->actingAsUser($this->accountant)->postJson("/api/v1/refunds/{$refund['id']}/process", ['reference' => 'CASH-OUT-1'])->assertOk()->assertJsonPath('data.status', 'PROCESSED');

    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'amount_paid' => '600.00', 'balance_due' => '14025.00', 'status' => 'PARTIALLY_PAID']);
    $this->assertDatabaseHas('payments', ['id' => $payment['id'], 'status' => 'PARTIALLY_REFUNDED']);
});

it('voids only unpaid invoices and only with approval rights', function () {
    $invoice = $this->actingAsUser($this->accountant)->postJson('/api/v1/invoices', [
        'student_id' => $this->s->childA->id, 'issue_date' => '2026-09-10', 'due_date' => '2026-09-20', 'issue' => true,
        'lines' => [['fee_head_id' => $this->registration, 'description' => 'Uniform set', 'quantity' => 2, 'unit_amount' => '150.00']],
    ])->assertCreated()->assertJsonPath('data.total', '315.00')->json('data');

    $this->actingAsUser($this->accountant)->postJson("/api/v1/invoices/{$invoice['id']}/void", ['reason' => 'Wrong child'])->assertForbidden();
    $this->actingAsUser($this->principal)->postJson("/api/v1/invoices/{$invoice['id']}/void", ['reason' => 'Wrong child'])
        ->assertOk()->assertJsonPath('data.status', 'VOID');
});

it('marks unpaid invoices overdue after the due date', function () {
    runTerm1($this)->assertCreated();
    $this->assertDatabaseHas('invoices', ['status' => 'ISSUED']);
    $this->travelTo(now()->addDays(20));

    $this->artisan('finance:mark-overdue')->assertSuccessful();

    $this->assertDatabaseHas('invoices', ['status' => 'OVERDUE']);
});

it('completes an online payment once, from a signed gateway webhook', function () {
    runTerm1($this)->assertCreated();
    $invoice = DB::table('invoices')->first();
    $paymentId = (string) Str::uuid();
    DB::table('payments')->insert(['id' => $paymentId, 'tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'family_id' => $this->s->family->id,
        'amount' => '2000.00', 'currency' => 'AED', 'method' => 'CARD_ONLINE', 'status' => 'PENDING', 'gateway' => 'test', 'gateway_order_ref' => 'ORDER-1']);
    DB::table('payment_allocations')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'payment_id' => $paymentId, 'invoice_id' => $invoice->id, 'amount' => '2000.00']);

    $body = json_encode(['id' => 'evt_1', 'type' => 'payment.succeeded', 'order_ref' => 'ORDER-1', 'payment_id' => 'gw_123']);
    $send = fn (string $signature) => $this->call('POST', '/api/v1/webhooks/payments/test', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => $signature, 'HTTP_ACCEPT' => 'application/json'], $body);

    $send('bad-signature')->assertUnauthorized();
    $send(hash_hmac('sha256', $body, 'test-webhook-secret'))->assertOk();
    $send(hash_hmac('sha256', $body, 'test-webhook-secret'))->assertOk()->assertJsonPath('message', 'Already processed.');

    $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'SUCCEEDED', 'gateway_payment_id' => 'gw_123']);
    $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'amount_paid' => '2000.00']);
    $this->assertDatabaseCount('payment_gateway_events', 1);
});

it('keeps invoices inside the tenant', function () {
    runTerm1($this)->assertCreated();
    $invoice = DB::table('invoices')->first();
    [$other] = $this->tenantWithSchool();

    $this->actingAsUser($this->userWithRole($other, 'school_admin'))->getJson("/api/v1/invoices/{$invoice->id}")->assertNotFound();
});

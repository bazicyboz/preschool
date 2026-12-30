<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Models\LedgerAccount;
use App\Modules\Staff\Models\LeaveRequest;
use App\Modules\Staff\Models\LeaveType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->school->forceFill(['emirate' => 'AUH'])->save();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->accountant = $this->userWithRole($this->tenant, 'accountant', $this->school->id);
    $this->as = fn ($u = null) => $this->actingAsUser($u ?? $this->admin);
    $this->zero = ($this->as)()->postJson('/api/v1/tax-rates', ['code' => 'ZR', 'name' => 'Zero rated', 'rate' => 0])->json('data.id');
    $this->standard = ($this->as)()->postJson('/api/v1/tax-rates', ['code' => 'SR', 'name' => 'Standard 5%', 'rate' => 5])->json('data.id');
    $this->tuition = ($this->as)()->postJson('/api/v1/fee-heads', ['code' => 'TUITION', 'name_en' => 'Tuition', 'tax_rate_id' => $this->zero])->json('data.id');
    $this->uniform = ($this->as)()->postJson('/api/v1/fee-heads', ['code' => 'UNIFORM', 'name_en' => 'Uniform', 'tax_rate_id' => $this->standard])->json('data.id');
});

function books(object $t): array
{
    $rows = ($t->as)()->getJson('/api/v1/ledger-accounts?at=2027-12-31')->assertOk()->json('data');

    return collect($rows)->keyBy('code')->all();
}

function balanced(): bool
{
    return (string) JournalLine::query()->withoutGlobalScopes()->sum('debit') === (string) JournalLine::query()->withoutGlobalScopes()->sum('credit');
}

it('posts invoices, payments and refunds to the books and reports them', function () {
    $invoice = ($this->as)($this->accountant)->postJson('/api/v1/invoices', [
        'student_id' => $this->s->childA->id, 'issue_date' => '2026-12-05', 'due_date' => '2026-12-15', 'issue' => true,
        'lines' => [['fee_head_id' => $this->tuition, 'description' => 'December fees', 'unit_amount' => '1000.00'], ['fee_head_id' => $this->uniform, 'description' => 'Uniform', 'unit_amount' => '200.00']],
    ])->assertCreated()->json('data');
    expect($invoice['total'])->toBe('1210.00');
    ($this->as)($this->accountant)->postJson('/api/v1/payments', ['school_id' => $this->school->id, 'family_id' => $this->s->family->id, 'amount' => '1500.00', 'method' => 'CASH'])->assertCreated();

    $b = books($this);
    expect($b['1100']['balance'])->toBe('0.00')        // fees owed: 1210 invoiced, 1210 paid
        ->and($b['1010']['balance'])->toBe('1500.00')   // cash box
        ->and($b['2100']['balance'])->toBe('290.00')    // paid in advance
        ->and($b['4010']['balance'])->toBe('1000.00')   // school fees
        ->and($b['4090']['balance'])->toBe('200.00')    // other income (uniform)
        ->and($b['2200']['balance'])->toBe('10.00')     // VAT owed
        ->and(balanced())->toBeTrue();

    // Syncing again changes nothing; a voided invoice comes out of the books.
    $count = JournalLine::query()->withoutGlobalScopes()->count();
    books($this);
    expect(JournalLine::query()->withoutGlobalScopes()->count())->toBe($count);

    $cash = LedgerAccount::query()->withoutGlobalScopes()->where('code', '1010')->first();
    $ledger = ($this->as)()->getJson("/api/v1/ledger-accounts/{$cash->id}/ledger?from=2026-01-01&to=2027-12-31")->assertOk()->json('data');
    expect($ledger['closing'])->toBe('1500.00')->and($ledger['lines'][0]['source_type'])->toBe('payment');

    $pl = ($this->as)()->getJson('/api/v1/finance-reports/profit-loss?from=2026-12-01&to=2026-12-31')->assertOk()->json('data');
    expect($pl['total_income']['total'])->toBe('1200.00')->and($pl['profit']['2026-12'])->toBe('1200.00');
    $bs = ($this->as)()->getJson('/api/v1/finance-reports/balance-sheet?at=2026-12-31')->assertOk()->json('data');
    expect($bs['balanced'])->toBeTrue()->and($bs['total_assets'])->toBe('1500.00');

    $vat = ($this->as)()->getJson('/api/v1/finance-reports/vat-return?from=2026-10-01&to=2026-12-31')->assertOk()->json('data');
    expect($vat['sales']['1AUH']['amount'])->toBe('200.00')->and($vat['sales']['1AUH']['vat'])->toBe('10.00')
        ->and($vat['sales']['4']['amount'])->toBe('1000.00')->and($vat['net_vat'])->toBe('10.00');
    ($this->as)()->get('/api/v1/finance-reports/vat-return/export?from=2026-10-01&to=2026-12-31')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

    // Manual entries must balance; a teacher can't see the books.
    $equity = LedgerAccount::query()->withoutGlobalScopes()->where('code', '3000')->first();
    ($this->as)()->postJson('/api/v1/journal-entries', ['date' => '2026-12-20', 'memo' => 'Owner money', 'lines' => [['account_id' => $cash->id, 'debit' => '500'], ['account_id' => $equity->id, 'credit' => '400']]])
        ->assertStatus(422)->assertJsonValidationErrors('lines');
    $entry = ($this->as)()->postJson('/api/v1/journal-entries', ['date' => '2026-12-20', 'memo' => 'Owner money', 'lines' => [['account_id' => $cash->id, 'debit' => '500'], ['account_id' => $equity->id, 'credit' => '500']]])
        ->assertCreated()->json('data');
    expect($entry['entry_no'])->toStartWith('JV-')->and(books($this)['1010']['balance'])->toBe('2000.00');
    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/ledger-accounts')->assertForbidden();

    // Locking the books stops changes up to that date.
    ($this->as)()->putJson('/api/v1/finance-settings', ['books_locked_until' => '2026-12-25'])->assertOk();
    ($this->as)()->deleteJson("/api/v1/journal-entries/{$entry['id']}")->assertStatus(422);
    ($this->as)()->postJson('/api/v1/journal-entries', ['date' => '2026-12-21', 'memo' => 'Late', 'lines' => [['account_id' => $cash->id, 'debit' => '1'], ['account_id' => $equity->id, 'credit' => '1']]])->assertStatus(422);
    ($this->as)()->putJson('/api/v1/finance-settings', ['books_locked_until' => null])->assertOk();
    ($this->as)()->deleteJson("/api/v1/journal-entries/{$entry['id']}")->assertNoContent();
});

it('records expenses with VAT, pays them and puts them in the VAT return', function () {
    Storage::fake('local');
    $categories = ($this->as)()->getJson('/api/v1/expense-categories')->assertOk()->json('data');
    $supplies = collect($categories)->firstWhere('name_en', 'Classroom supplies')['id'];
    ($this->as)()->postJson('/api/v1/suppliers', ['name' => 'Crayons and Co', 'trn' => '123'])->assertStatus(422)->assertJsonValidationErrors('trn');
    $supplier = ($this->as)()->postJson('/api/v1/suppliers', ['name' => 'Crayons and Co', 'trn' => '100123456700003', 'payment_terms_days' => 15])->assertCreated()->json('data');

    $bill = ($this->as)($this->accountant)->postJson('/api/v1/expenses', [
        'school_id' => $this->school->id, 'supplier_id' => $supplier['id'], 'category_id' => $supplies, 'date' => '2026-12-24', 'amount' => '1800', 'tax_rate_id' => $this->standard, 'supplier_ref' => 'CC-2291',
    ])->assertCreated()->json('data');
    expect($bill)->toMatchArray(['tax_amount' => '90.00', 'total' => '1890.00', 'status' => 'UNPAID', 'due_date' => '2027-01-08'])->and($bill['expense_no'])->toStartWith('EXP-');
    $b = books($this);
    expect($b['2010']['balance'])->toBe('1890.00')->and($b['1300']['balance'])->toBe('90.00')->and($b['5040']['balance'])->toBe('1800.00');

    $bank = BankAccount::query()->withoutGlobalScopes()->where('kind', 'BANK')->first();
    ($this->as)($this->accountant)->postJson("/api/v1/expenses/{$bill['id']}/pay", ['paid_on' => '2026-12-28', 'bank_account_id' => $bank->id])->assertOk()->assertJsonPath('data.status', 'PAID');
    $b = books($this);
    expect($b['2010']['balance'])->toBe('0.00')->and($b['1020']['balance'])->toBe('-1890.00')->and(balanced())->toBeTrue();

    ($this->as)($this->accountant)->post("/api/v1/expenses/{$bill['id']}/receipt", ['file' => UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')])->assertOk()->assertJsonPath('data.has_receipt', true);
    ($this->as)()->get("/api/v1/expenses/{$bill['id']}/receipt")->assertOk();

    // A paid-on-the-spot cash expense, then cancelled.
    $cash = BankAccount::query()->withoutGlobalScopes()->where('kind', 'CASH')->first();
    $snack = ($this->as)($this->accountant)->postJson('/api/v1/expenses', [
        'school_id' => $this->school->id, 'category_id' => $supplies, 'date' => '2026-12-22', 'amount' => '610', 'tax_amount' => '30.50', 'paid_on' => '2026-12-22', 'bank_account_id' => $cash->id,
    ])->assertCreated()->assertJsonPath('data.status', 'PAID')->json('data');
    expect(books($this)['1010']['balance'])->toBe('-640.50');
    ($this->as)($this->accountant)->postJson("/api/v1/expenses/{$snack['id']}/void", ['reason' => 'Entered twice'])->assertForbidden();
    ($this->as)()->postJson("/api/v1/expenses/{$snack['id']}/void", ['reason' => 'Entered twice'])->assertOk();
    expect(books($this)['1010']['balance'])->toBe('0.00');

    $list = ($this->as)()->getJson('/api/v1/expenses?school_id='.$this->school->id)->assertOk()->json();
    expect($list['meta']['total'])->toBe(2)->and(($this->as)()->getJson('/api/v1/suppliers')->json('data.0.paid'))->toBe('1890.00');

    $vat = ($this->as)()->getJson('/api/v1/finance-reports/vat-return?from=2026-10-01&to=2026-12-31')->assertOk()->json('data');
    expect($vat['purchases']['9'])->toMatchArray(['amount' => '1800.00', 'vat' => '90.00'])->and($vat['net_vat'])->toBe('-90.00');
});

it('imports a bank statement, matches it and books what is left', function () {
    $bank = BankAccount::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->first() ?? null;
    ($this->as)()->getJson('/api/v1/bank-accounts')->assertOk();
    $bank = BankAccount::query()->withoutGlobalScopes()->where('kind', 'BANK')->first();
    ($this->as)($this->accountant)->postJson('/api/v1/payments', ['school_id' => $this->school->id, 'family_id' => $this->s->family->id, 'amount' => '8200.00', 'method' => 'BANK_TRANSFER', 'reference' => 'FT1'])->assertCreated();
    $cheque = ($this->as)($this->accountant)->postJson('/api/v1/payments', ['school_id' => $this->school->id, 'family_id' => $this->s->family->id, 'amount' => '3000.00', 'method' => 'CHEQUE', 'reference' => '000231', 'cheque_date' => '2027-02-01', 'bank_name' => 'ADCB'])->assertCreated()->json('data');
    $today = now('Asia/Dubai')->format('d/m/Y');

    $csv = "Emirates NBD statement\nTransaction Date,Description,Debit,Credit,Balance\n{$today},IPI TRANSFER FATIMA,,\"8,200.00\",8200.00\n{$today},BANK CHARGES,26.25,,8173.75\n";
    $file = UploadedFile::fake()->createWithContent('statement.csv', $csv);
    $result = ($this->as)($this->accountant)->post("/api/v1/bank-accounts/{$bank->id}/statement", ['file' => $file])->assertOk()->json('data');
    expect($result)->toBe(['added' => 2, 'skipped' => 0, 'matched' => 1]);
    $again = ($this->as)($this->accountant)->post("/api/v1/bank-accounts/{$bank->id}/statement", ['file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)])->json('data');
    expect($again['added'])->toBe(0)->and($again['skipped'])->toBe(2);

    $lines = ($this->as)()->getJson("/api/v1/bank-accounts/{$bank->id}/statement?status=UNMATCHED")->assertOk()->json('data');
    expect($lines)->toHaveCount(1)->and($lines[0]['amount'])->toBe('-26.25');
    $charges = LedgerAccount::query()->withoutGlobalScopes()->where('system_key', 'EXP_BANK')->first();
    ($this->as)($this->accountant)->postJson("/api/v1/statement-lines/{$lines[0]['id']}/post", ['account_id' => $charges->id])->assertCreated();
    $accounts = collect(($this->as)()->getJson('/api/v1/bank-accounts')->json('data'))->keyBy('kind');
    expect($accounts['BANK']['balance'])->toBe('11173.75')->and($accounts['BANK']['unmatched'])->toBe(0);

    // Moving money between accounts, and the cheque list.
    $cash = BankAccount::query()->withoutGlobalScopes()->where('kind', 'CASH')->first();
    ($this->as)($this->accountant)->postJson('/api/v1/bank-transfers', ['from_id' => $bank->id, 'to_id' => $cash->id, 'amount' => '500', 'date' => now('Asia/Dubai')->toDateString()])->assertCreated();
    expect(books($this)['1010']['balance'])->toBe('500.00');
    $cheques = ($this->as)()->getJson('/api/v1/cheques')->assertOk()->json('data');
    expect($cheques[0])->toMatchArray(['reference' => '000231', 'cheque_status' => 'RECEIVED', 'can_deposit' => false]);
    ($this->as)($this->accountant)->patchJson("/api/v1/payments/{$cheque['id']}/cheque", ['status' => 'DEPOSITED'])->assertOk()->assertJsonPath('data.cheque_status', 'DEPOSITED');
});

it('runs salaries with unpaid leave, books them and makes the WPS file', function () {
    $staff = $this->s->teacher;
    $staff->forceFill(['join_date' => '2022-01-01', 'status' => 'ACTIVE', 'leave_date' => null])->save();
    ($this->as)()->putJson("/api/v1/payroll/salaries/{$staff->id}", ['basic' => '3000', 'housing' => '1000', 'transport' => '200', 'pay_method' => 'BANK'])->assertStatus(422)->assertJsonValidationErrors('iban');
    ($this->as)()->putJson("/api/v1/payroll/salaries/{$staff->id}", ['basic' => '3000', 'housing' => '1000', 'transport' => '200', 'pay_method' => 'BANK', 'iban' => 'AE070331234567890123456', 'bank_routing_code' => '803320101', 'labour_personal_no' => '10012345678901'])->assertOk();
    $setup = ($this->as)()->getJson('/api/v1/payroll/salaries?school_id='.$this->school->id)->assertOk()->json();
    expect($setup['meta']['monthly_total'])->toBe('4200.00')->and((float) $setup['data'][0]['end_of_service'])->toBeGreaterThan(0);

    $unpaid = LeaveType::query()->forceCreate(['tenant_id' => $this->tenant->id, 'name' => 'Unpaid', 'is_paid' => false]);
    LeaveRequest::query()->forceCreate(['tenant_id' => $this->tenant->id, 'staff_id' => $staff->id, 'leave_type_id' => $unpaid->id, 'start_date' => '2027-01-11', 'end_date' => '2027-01-12', 'days' => 2, 'status' => 'APPROVED']);

    $run = ($this->as)($this->accountant)->postJson('/api/v1/payroll-runs', ['school_id' => $this->school->id, 'month' => '2027-01'])->assertCreated()->json('data');
    expect($run['lines'][0])->toMatchArray(['gross' => '4200.00', 'unpaid_days' => '2.0', 'unpaid_deduction' => '280.00', 'net' => '3920.00']);
    ($this->as)($this->accountant)->patchJson("/api/v1/payroll-lines/{$run['lines'][0]['id']}", ['advance_deduction' => '400'])->assertOk()->assertJsonPath('data.net_total', '3520.00');
    ($this->as)($this->accountant)->postJson("/api/v1/payroll-runs/{$run['id']}/approve")->assertForbidden();
    ($this->as)()->getJson("/api/v1/payroll-runs/{$run['id']}/wps")->assertStatus(422);
    ($this->as)()->postJson("/api/v1/payroll-runs/{$run['id']}/approve")->assertOk()->assertJsonPath('data.status', 'APPROVED');
    ($this->as)($this->accountant)->patchJson("/api/v1/payroll-lines/{$run['lines'][0]['id']}", ['addition' => '100'])->assertStatus(422);

    $b = books($this);
    expect($b['5010']['balance'])->toBe('3920.00')->and($b['2300']['balance'])->toBe('3520.00')->and($b['1200']['balance'])->toBe('-400.00');

    ($this->as)()->getJson("/api/v1/payroll-runs/{$run['id']}/wps")->assertStatus(422)->assertJsonValidationErrors('settings');
    ($this->as)()->putJson('/api/v1/payroll/settings', ['employer_id' => '1234567890123', 'employer_bank_code' => '803320101'])->assertOk();
    $file = ($this->as)()->get("/api/v1/payroll-runs/{$run['id']}/wps")->assertOk()->getContent();
    expect($file)->toContain('EDR,10012345678901,803320101,AE070331234567890123456,2027-01-01,2027-01-31,31,3520.00,0.00,2')
        ->and($file)->toContain('SCR,1234567890123,803320101')->and($file)->toContain(',012027,1,3520.00,AED');

    $bank = BankAccount::query()->withoutGlobalScopes()->where('kind', 'BANK')->first();
    ($this->as)()->postJson("/api/v1/payroll-runs/{$run['id']}/paid", ['paid_on' => '2027-02-01', 'bank_account_id' => $bank->id])->assertOk()->assertJsonPath('data.status', 'PAID');
    $b = books($this);
    expect($b['2300']['balance'])->toBe('0.00')->and($b['1020']['balance'])->toBe('-3520.00')->and(balanced())->toBeTrue();
    ($this->as)()->get("/api/v1/payroll-lines/{$run['lines'][0]['id']}/payslip")->assertOk()->assertSee('Payslip')->assertSee('3,520.00');
    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/payroll-runs?school_id='.$this->school->id)->assertForbidden();
});

<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Models\ExpenseCategory;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Models\LedgerAccount;
use App\Modules\Accounting\Models\PayrollRun;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Refund;
use App\Modules\Tenancy\Models\Setting;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Double-entry books. Invoices, payments, refunds, expenses, salary runs and
 * bank opening balances post to the journal by themselves: sync() works out
 * the entry each of them should have and rewrites only the ones that changed.
 * Entries dated on or before the lock date are left as they are.
 */
class Ledger
{
    /** code, English, Arabic, type, system key */
    public const CHART = [
        ['1100', 'Fees owed by parents', 'رسوم مستحقة على أولياء الأمور', 'ASSET', 'RECEIVABLE'],
        ['1200', 'Staff advances', 'سلف الموظفين', 'ASSET', 'STAFF_ADVANCE'],
        ['1300', 'VAT to claim back', 'ضريبة قابلة للاسترداد', 'ASSET', 'VAT_CLAIM'],
        ['2010', 'Suppliers owed', 'مستحقات الموردين', 'LIABILITY', 'PAYABLE'],
        ['2100', 'Fees paid in advance', 'رسوم مدفوعة مقدمًا', 'LIABILITY', 'ADVANCE'],
        ['2200', 'VAT owed', 'ضريبة مستحقة', 'LIABILITY', 'VAT_OWED'],
        ['2300', 'Salaries to pay', 'رواتب مستحقة الدفع', 'LIABILITY', 'SALARY_PAYABLE'],
        ['2400', 'Staff end-of-service', 'مكافأة نهاية الخدمة', 'LIABILITY', 'EOS'],
        ['3000', "Owner's equity", 'حقوق المالك', 'EQUITY', 'EQUITY'],
        ['3100', 'Opening balances', 'أرصدة افتتاحية', 'EQUITY', 'OPENING'],
        ['4010', 'School fees', 'الرسوم الدراسية', 'INCOME', 'INCOME_SCHOOL'],
        ['4020', 'Daycare fees', 'رسوم الرعاية النهارية', 'INCOME', 'INCOME_DAYCARE'],
        ['4030', 'Transport fees', 'رسوم النقل', 'INCOME', 'INCOME_TRANSPORT'],
        ['4040', 'Registration and admission fees', 'رسوم التسجيل والقبول', 'INCOME', 'INCOME_REGISTRATION'],
        ['4090', 'Other income', 'إيرادات أخرى', 'INCOME', 'INCOME_OTHER'],
        ['4900', 'Fees refunded', 'رسوم مستردة', 'INCOME', 'REFUNDS'],
        ['5010', 'Salaries', 'الرواتب', 'EXPENSE', 'EXP_SALARY'],
        ['5020', 'Rent', 'الإيجار', 'EXPENSE', null],
        ['5030', 'Water and power', 'الماء والكهرباء', 'EXPENSE', null],
        ['5040', 'Classroom supplies', 'مستلزمات الفصول', 'EXPENSE', null],
        ['5050', 'Food and snacks', 'الطعام والوجبات الخفيفة', 'EXPENSE', null],
        ['5060', 'Bus running costs', 'تشغيل الحافلات', 'EXPENSE', null],
        ['5070', 'Phone and internet', 'الهاتف والإنترنت', 'EXPENSE', null],
        ['5080', 'Repairs and maintenance', 'الإصلاح والصيانة', 'EXPENSE', null],
        ['5090', 'Marketing', 'التسويق', 'EXPENSE', null],
        ['5100', 'Bank charges', 'رسوم بنكية', 'EXPENSE', 'EXP_BANK'],
        ['5190', 'Other expenses', 'مصروفات أخرى', 'EXPENSE', 'EXP_OTHER'],
    ];

    /** name, Arabic, kind, ledger code, methods */
    private const BANKS = [
        ['Cash box', 'الصندوق', 'CASH', '1010', ['CASH']],
        ['Main bank account', 'الحساب البنكي', 'BANK', '1020', ['BANK_TRANSFER', 'CHEQUE', 'WALLET', 'CARD_ONLINE']],
        ['Card machine', 'جهاز البطاقات', 'CARD', '1030', ['POS_CARD']],
    ];

    private const INCOME_BY_HEAD = ['TUITION' => 'INCOME_SCHOOL', 'CLASS' => 'INCOME_SCHOOL', 'DAYCARE' => 'INCOME_DAYCARE', 'TRANSPORT' => 'INCOME_TRANSPORT', 'REGISTRATION' => 'INCOME_REGISTRATION', 'ADMISSION' => 'INCOME_REGISTRATION'];

    /** @var array<string, string> system key => account id */
    private array $keys = [];

    /** Creates the default accounts, bank accounts and expense categories the first time. */
    public function ensureChart(): void
    {
        if (LedgerAccount::query()->exists()) {
            return;
        }
        DB::transaction(function () {
            foreach (self::BANKS as [$name, $ar, $kind, $code, $methods]) {
                $account = LedgerAccount::query()->create(['code' => $code, 'name_en' => $name, 'name_ar' => $ar, 'type' => 'ASSET']);
                BankAccount::query()->create(['name' => $name, 'kind' => $kind, 'ledger_account_id' => $account->id, 'methods' => $methods, 'opening_balance' => '0.00']);
            }
            foreach (self::CHART as [$code, $en, $ar, $type, $key]) {
                $account = LedgerAccount::query()->create(['code' => $code, 'name_en' => $en, 'name_ar' => $ar, 'type' => $type, 'system_key' => $key]);
                if ($type === 'EXPENSE' && $key !== 'EXP_SALARY') {
                    ExpenseCategory::query()->create(['name_en' => $en, 'name_ar' => $ar, 'ledger_account_id' => $account->id]);
                }
            }
        });
    }

    public function account(string $key): string
    {
        if (! $this->keys) {
            $this->keys = LedgerAccount::query()->whereNotNull('system_key')->pluck('id', 'system_key')->all();
        }

        return $this->keys[$key] ?? throw new \RuntimeException("Ledger account {$key} is missing.");
    }

    /** The next free code in a range, for a new account. */
    public function nextCode(string $type): string
    {
        $start = ['ASSET' => 1000, 'LIABILITY' => 2000, 'EQUITY' => 3000, 'INCOME' => 4000, 'EXPENSE' => 5000][$type];
        $used = LedgerAccount::query()->pluck('code')->map(fn ($c) => (int) $c)->all();
        for ($code = $start + 10; $code < $start + 1000; $code += 10) {
            if (! in_array($code, $used, true)) {
                return (string) $code;
            }
        }

        return (string) ($start + 999);
    }

    public function lockDate(): ?string
    {
        $value = Setting::query()->where('key', 'finance.books_locked_until')->whereNull('school_id')->value('value');

        return is_array($value) ? ($value['date'] ?? null) : null;
    }

    public function isLocked(string $date): bool
    {
        $lock = $this->lockDate();

        return $lock !== null && $date <= $lock;
    }

    /** Brings the journal in line with every invoice, payment, refund, expense, salary run and opening balance. */
    public function sync(): void
    {
        $this->ensureChart();
        $this->keys = [];
        $want = $this->expected();
        $lock = $this->lockDate();
        $existing = JournalEntry::query()->where('is_manual', false)->whereNotNull('source_key')->get(['id', 'source_key', 'hash', 'date'])->keyBy('source_key');

        foreach ($want as $key => $entry) {
            $entry['lines'] = array_values(array_filter($entry['lines'], fn ($l) => $l[1] !== 0 || $l[2] !== 0));
            $hash = sha1(json_encode([$entry['date'], $entry['school'], $entry['memo'], $entry['lines']]));
            $old = $existing->get($key);
            if ($old && $old->hash === $hash) {
                continue;
            }
            if ($lock && ($entry['date'] <= $lock || ($old && $old->date->toDateString() <= $lock))) {
                continue;
            }
            DB::transaction(function () use ($old, $entry, $key, $hash) {
                if ($old) {
                    JournalLine::query()->where('journal_entry_id', $old->id)->delete();
                    JournalEntry::query()->whereKey($old->id)->delete();
                }
                if (! $entry['lines']) {
                    return;
                }
                $this->write($entry + ['source_key' => $key, 'hash' => $hash]);
            });
        }

        foreach ($existing as $key => $old) {
            if (! isset($want[$key]) && ! ($lock && $old->date->toDateString() <= $lock)) {
                JournalLine::query()->where('journal_entry_id', $old->id)->delete();
                JournalEntry::query()->whereKey($old->id)->delete();
            }
        }
    }

    /**
     * Writes one entry. $entry: date, school, memo, type, id, lines [[account_id, debit fils, credit fils, memo]],
     * and optionally source_key, hash, manual, entry_no, created_by.
     */
    public function write(array $entry): JournalEntry
    {
        $debits = array_sum(array_column($entry['lines'], 1));
        $credits = array_sum(array_column($entry['lines'], 2));
        if ($debits !== $credits) {
            throw new \RuntimeException("Journal entry {$entry['memo']} does not balance.");
        }
        $journal = JournalEntry::query()->create([
            'school_id' => $entry['school'], 'date' => $entry['date'], 'memo' => mb_substr((string) $entry['memo'], 0, 250),
            'source_type' => $entry['type'], 'source_id' => $entry['id'], 'source_key' => $entry['source_key'] ?? null, 'hash' => $entry['hash'] ?? null,
            'is_manual' => $entry['manual'] ?? false, 'entry_no' => $entry['entry_no'] ?? null, 'created_by_id' => $entry['created_by'] ?? null,
        ]);
        foreach ($entry['lines'] as [$account, $debit, $credit, $memo]) {
            JournalLine::query()->create([
                'journal_entry_id' => $journal->id, 'ledger_account_id' => $account, 'school_id' => $entry['school'], 'date' => $entry['date'],
                'debit' => Money::format($debit), 'credit' => Money::format($credit), 'memo' => $memo ? mb_substr($memo, 0, 250) : null,
            ]);
        }

        return $journal;
    }

    /** @return array<string, array> source key => entry */
    private function expected(): array
    {
        $want = [];
        $heads = FeeHead::query()->get(['id', 'code', 'gl_account'])->keyBy('id');
        $codes = LedgerAccount::query()->pluck('id', 'code');
        $income = function (?string $headId) use ($heads, $codes) {
            $head = $headId ? $heads->get($headId) : null;
            if ($head?->gl_account && $codes->has($head->gl_account)) {
                return $codes[$head->gl_account];
            }

            return $this->account(self::INCOME_BY_HEAD[strtoupper((string) $head?->code)] ?? 'INCOME_OTHER');
        };
        $banks = BankAccount::query()->get();
        $bankFor = fn (string $method) => ($banks->first(fn ($b) => in_array($method, $b->methods ?? [], true)) ?? $banks->firstWhere('kind', 'BANK') ?? $banks->first())?->ledger_account_id;
        $dubai = fn ($at) => $at ? Carbon::parse($at)->timezone('Asia/Dubai')->toDateString() : null;

        Invoice::query()->whereNotIn('status', ['DRAFT', 'VOID'])->with('lines:id,invoice_id,fee_head_id,line_total,tax_amount,description')
            ->get(['id', 'school_id', 'invoice_no', 'issue_date', 'status'])
            ->each(function ($invoice) use (&$want, $income) {
                $lines = [];
                $total = 0;
                foreach ($invoice->lines as $line) {
                    $gross = Money::toFils($line->line_total);
                    $tax = Money::toFils($line->tax_amount);
                    $total += $gross;
                    $lines[] = [$income($line->fee_head_id), 0, $gross - $tax, $line->description];
                    if ($tax) {
                        $lines[] = [$this->account('VAT_OWED'), 0, $tax, 'VAT'];
                    }
                }
                array_unshift($lines, [$this->account('RECEIVABLE'), $total, 0, null]);
                $want["invoice:{$invoice->id}"] = ['date' => $invoice->issue_date->toDateString(), 'school' => $invoice->school_id, 'memo' => "Invoice {$invoice->invoice_no}", 'type' => 'invoice', 'id' => $invoice->id, 'lines' => $lines];
            });

        Payment::query()->whereIn('status', ['SUCCEEDED', 'PARTIALLY_REFUNDED', 'REFUNDED'])->withSum('allocations', 'amount')
            ->get(['id', 'school_id', 'receipt_no', 'amount', 'method', 'paid_at', 'created_at'])
            ->each(function ($payment) use (&$want, $bankFor, $dubai) {
                $amount = Money::toFils($payment->amount);
                $allocated = min($amount, Money::toFils((string) ($payment->allocations_sum_amount ?? 0)));
                $want["payment:{$payment->id}"] = ['date' => $dubai($payment->paid_at ?? $payment->created_at), 'school' => $payment->school_id, 'memo' => 'Payment '.($payment->receipt_no ?? ''), 'type' => 'payment', 'id' => $payment->id, 'lines' => [
                    [$bankFor($payment->method), $amount, 0, null],
                    [$this->account('RECEIVABLE'), 0, $allocated, null],
                    [$this->account('ADVANCE'), 0, $amount - $allocated, 'Not yet set against an invoice'],
                ]];
            });

        Refund::query()->where('status', 'PROCESSED')->with('payment:id,school_id')->get(['id', 'payment_id', 'refund_no', 'amount', 'method', 'processed_at', 'reason'])
            ->each(function ($refund) use (&$want, $bankFor, $dubai) {
                $amount = Money::toFils($refund->amount);
                $want["refund:{$refund->id}"] = ['date' => $dubai($refund->processed_at), 'school' => $refund->payment?->school_id, 'memo' => "Refund {$refund->refund_no}", 'type' => 'refund', 'id' => $refund->id, 'lines' => [
                    [$this->account('REFUNDS'), $amount, 0, $refund->reason],
                    [$bankFor($refund->method), 0, $amount, null],
                ]];
            });

        $categories = ExpenseCategory::query()->pluck('ledger_account_id', 'id');
        Expense::query()->where('status', '!=', 'VOID')->with('supplier:id,name')->get()
            ->each(function ($e) use (&$want, $categories, $banks) {
                $net = Money::toFils($e->amount);
                $tax = Money::toFils($e->tax_amount);
                $total = Money::toFils($e->total);
                $memo = "Expense {$e->expense_no}".($e->supplier ? ", {$e->supplier->name}" : '');
                $claim = $tax && ($e->has_tax_invoice || $e->reverse_charge);
                $lines = [[$categories[$e->category_id] ?? $this->account('EXP_OTHER'), $claim ? $net : $net + ($e->reverse_charge ? 0 : $tax), 0, $e->description]];
                if ($claim) {
                    $lines[] = [$this->account('VAT_CLAIM'), $tax, 0, 'VAT'];
                }
                if ($e->reverse_charge && $tax) {
                    $lines[] = [$this->account('VAT_OWED'), 0, $tax, 'VAT, reverse charge'];
                }
                $lines[] = [$this->account('PAYABLE'), 0, $total, null];
                $want["expense:{$e->id}:bill"] = ['date' => $e->date->toDateString(), 'school' => $e->school_id, 'memo' => $memo, 'type' => 'expense', 'id' => $e->id, 'lines' => $lines];
                if ($e->status === 'PAID' && $e->paid_on) {
                    $bank = $banks->firstWhere('id', $e->bank_account_id) ?? $banks->firstWhere('kind', 'BANK');
                    $want["expense:{$e->id}:pay"] = ['date' => $e->paid_on->toDateString(), 'school' => $e->school_id, 'memo' => "Paid {$memo}", 'type' => 'expense', 'id' => $e->id, 'lines' => [
                        [$this->account('PAYABLE'), $total, 0, null],
                        [$bank->ledger_account_id, 0, $total, null],
                    ]];
                }
            });

        PayrollRun::query()->whereIn('status', ['APPROVED', 'PAID'])->with('lines')->get()
            ->each(function ($run) use (&$want, $banks) {
                $sum = fn (string $col) => $run->lines->sum(fn ($l) => Money::toFils($l->{$col}));
                $cost = $sum('gross') - $sum('unpaid_deduction') + $sum('addition');
                $net = $sum('net');
                $end = Carbon::parse("{$run->month}-01")->endOfMonth()->toDateString();
                $want["payroll:{$run->id}"] = ['date' => $end, 'school' => $run->school_id, 'memo' => "Salaries {$run->month}", 'type' => 'payroll', 'id' => $run->id, 'lines' => [
                    [$this->account('EXP_SALARY'), $cost, 0, null],
                    [$this->account('STAFF_ADVANCE'), 0, $sum('advance_deduction'), 'Advances taken back'],
                    [$this->account('INCOME_OTHER'), 0, $sum('other_deduction'), 'Other deductions'],
                    [$this->account('SALARY_PAYABLE'), 0, $net, null],
                ]];
                if ($run->status === 'PAID' && $run->paid_on) {
                    $bank = $banks->firstWhere('id', $run->bank_account_id) ?? $banks->firstWhere('kind', 'BANK');
                    $cash = $banks->firstWhere('kind', 'CASH') ?? $bank;
                    $byBank = $run->lines->where('pay_method', 'BANK')->sum(fn ($l) => Money::toFils($l->net));
                    $want["payroll:{$run->id}:pay"] = ['date' => $run->paid_on->toDateString(), 'school' => $run->school_id, 'memo' => "Salaries paid {$run->month}", 'type' => 'payroll', 'id' => $run->id, 'lines' => [
                        [$this->account('SALARY_PAYABLE'), $net, 0, null],
                        [$bank->ledger_account_id, 0, $byBank, 'By bank'],
                        [$cash->ledger_account_id, 0, $net - $byBank, 'In cash'],
                    ]];
                }
            });

        foreach ($banks as $bank) {
            $opening = Money::toFils($bank->opening_balance);
            if ($opening !== 0 && $bank->opening_date) {
                $want["bank:{$bank->id}:opening"] = ['date' => $bank->opening_date->toDateString(), 'school' => $bank->school_id, 'memo' => "Opening balance, {$bank->name}", 'type' => 'bank', 'id' => $bank->id, 'lines' => [
                    [$bank->ledger_account_id, max($opening, 0), max(-$opening, 0), null],
                    [$this->account('OPENING'), max(-$opening, 0), max($opening, 0), null],
                ]];
            }
        }

        return $want;
    }

    /**
     * Balance of each account (debit minus credit, in fils) up to a date.
     *
     * @return Collection<string, int> account id => balance
     */
    public function balances(?string $to = null, ?string $from = null, ?string $school = null): Collection
    {
        return JournalLine::query()
            ->when($to, fn ($q) => $q->where('date', '<=', $to))
            ->when($from, fn ($q) => $q->where('date', '>=', $from))
            ->when($school, fn ($q) => $q->where('school_id', $school))
            ->selectRaw('ledger_account_id, SUM(debit) d, SUM(credit) c')->groupBy('ledger_account_id')->get()
            ->mapWithKeys(fn ($r) => [$r->ledger_account_id => Money::toFils((string) $r->d) - Money::toFils((string) $r->c)]);
    }

    /** Which school ids the caller may see: one school, or all they can reach. */
    public static function schoolFilter(?string $school): ?string
    {
        if ($school) {
            abort_unless(TenantContext::current()->canAccessSchool($school), 403);

            return $school;
        }
        $allowed = TenantContext::current()->schoolIds();

        return $allowed === null ? null : ($allowed[0] ?? abort(403));
    }
}

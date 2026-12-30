<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Models\LedgerAccount;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Models\TaxRate;
use App\Modules\Tenancy\Models\School;
use App\Support\Money\Money;
use Illuminate\Support\Carbon;

/** Profit and loss, balance sheet and the UAE VAT return. */
class FinanceReports
{
    private const EMIRATES = ['AUH' => 'Abu Dhabi', 'DXB' => 'Dubai', 'SHJ' => 'Sharjah', 'AJM' => 'Ajman', 'UAQ' => 'Umm Al Quwain', 'RAK' => 'Ras Al Khaimah', 'FUJ' => 'Fujairah'];

    public function __construct(private Ledger $ledger) {}

    /** Income and costs by month between two dates. */
    public function profitAndLoss(string $from, string $to, ?string $school): array
    {
        $months = [];
        for ($m = Carbon::parse($from)->startOfMonth(); $m->lte(Carbon::parse($to)); $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $accounts = LedgerAccount::query()->whereIn('type', ['INCOME', 'EXPENSE'])->orderBy('code')->get(['id', 'code', 'name_en', 'name_ar', 'type'])->keyBy('id');
        $rows = JournalLine::query()->whereIn('ledger_account_id', $accounts->keys())->whereBetween('date', [$from, $to])
            ->when($school, fn ($q) => $q->where('school_id', $school))
            ->selectRaw("ledger_account_id, DATE_FORMAT(date, '%Y-%m') m, SUM(debit) d, SUM(credit) c")->groupBy('ledger_account_id', 'm')->get();

        $lines = [];
        foreach ($rows as $r) {
            $account = $accounts[$r->ledger_account_id];
            $value = Money::toFils((string) $r->c) - Money::toFils((string) $r->d);
            $lines[$account->id] ??= ['account_id' => $account->id, 'code' => $account->code, 'name_en' => $account->name_en, 'name_ar' => $account->name_ar, 'type' => $account->type, 'months' => array_fill_keys($months, 0)];
            $lines[$account->id]['months'][$r->m] = ($lines[$account->id]['months'][$r->m] ?? 0) + ($account->type === 'INCOME' ? $value : -$value);
        }
        $lines = collect($lines)->sortBy('code')->values();
        $sum = fn (string $type) => array_map(fn ($m) => $lines->where('type', $type)->sum(fn ($l) => $l['months'][$m]), array_combine($months, $months));
        $income = $sum('INCOME');
        $costs = $sum('EXPENSE');
        $profit = array_map(fn ($m) => $income[$m] - $costs[$m], array_combine($months, $months));
        $fmt = fn (array $values) => array_map(fn ($v) => Money::format($v), $values) + ['total' => Money::format(array_sum($values))];

        return [
            'months' => $months,
            'income' => $lines->where('type', 'INCOME')->map(fn ($l) => ['months' => $fmt($l['months'])] + $l)->values(),
            'costs' => $lines->where('type', 'EXPENSE')->map(fn ($l) => ['months' => $fmt($l['months'])] + $l)->values(),
            'total_income' => $fmt($income), 'total_costs' => $fmt($costs), 'profit' => $fmt($profit),
        ];
    }

    /** What the business owns and owes on a date. */
    public function balanceSheet(string $at, ?string $school): array
    {
        $balances = $this->ledger->balances($at, null, $school);
        $accounts = LedgerAccount::query()->orderBy('code')->get(['id', 'code', 'name_en', 'name_ar', 'type']);
        $group = function (string $type, int $sign) use ($accounts, $balances) {
            return $accounts->where('type', $type)->map(fn ($a) => ['account_id' => $a->id, 'code' => $a->code, 'name_en' => $a->name_en, 'name_ar' => $a->name_ar, 'fils' => $sign * ($balances[$a->id] ?? 0)])
                ->filter(fn ($a) => $a['fils'] !== 0)->values();
        };
        $assets = $group('ASSET', 1);
        $liabilities = $group('LIABILITY', -1);
        $equity = $group('EQUITY', -1);
        $profit = -$accounts->whereIn('type', ['INCOME', 'EXPENSE'])->sum(fn ($a) => $balances[$a->id] ?? 0);
        $equity->push(['account_id' => null, 'code' => '', 'name_en' => 'Profit so far', 'name_ar' => 'الأرباح حتى الآن', 'fils' => $profit]);
        $out = fn ($rows) => $rows->map(fn ($r) => ['amount' => Money::format($r['fils'])] + collect($r)->except('fils')->all())->values();

        return [
            'at' => $at,
            'assets' => $out($assets), 'liabilities' => $out($liabilities), 'equity' => $out($equity),
            'total_assets' => Money::format($assets->sum('fils')),
            'total_liabilities' => Money::format($liabilities->sum('fils')),
            'total_equity' => Money::format($equity->sum('fils')),
            'balanced' => $assets->sum('fils') === $liabilities->sum('fils') + $equity->sum('fils'),
        ];
    }

    /**
     * The UAE VAT return (form VAT 201) for a period, worked out from the
     * invoices issued and expenses dated in it, with the documents behind each box.
     */
    public function vatReturn(string $from, string $to, ?string $school): array
    {
        $rates = TaxRate::query()->get(['id', 'code', 'rate'])->keyBy('id');
        $schools = School::query()->pluck('emirate', 'id');
        $boxes = [];
        $add = function (string $box, int $amount, int $vat, array $doc) use (&$boxes) {
            $boxes[$box] ??= ['amount' => 0, 'vat' => 0, 'docs' => []];
            $boxes[$box]['amount'] += $amount;
            $boxes[$box]['vat'] += $vat;
            $key = $doc['type'].':'.$doc['id'];
            $boxes[$box]['docs'][$key] ??= $doc + ['amount' => 0, 'vat' => 0];
            $boxes[$box]['docs'][$key]['amount'] += $amount;
            $boxes[$box]['docs'][$key]['vat'] += $vat;
        };

        InvoiceLine::query()->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['DRAFT', 'VOID'])->whereBetween('issue_date', [$from, $to])->when($school, fn ($q) => $q->where('school_id', $school)))
            ->with('invoice:id,invoice_no,issue_date,school_id')->get(['id', 'invoice_id', 'tax_rate_id', 'tax_rate_percent', 'line_total', 'tax_amount'])
            ->each(function ($line) use ($add, $rates, $schools) {
                $tax = Money::toFils($line->tax_amount);
                $net = Money::toFils($line->line_total) - $tax;
                $code = strtoupper((string) ($rates[$line->tax_rate_id]->code ?? ''));
                $box = match (true) {
                    $tax > 0 || (float) $line->tax_rate_percent > 0 => '1'.($schools[$line->invoice->school_id] ?? 'AUH'),
                    $code === 'EX' => '5',
                    $code === 'ZR' => '4',
                    default => 'none',
                };
                $add($box, $net, $tax, ['type' => 'invoice', 'id' => $line->invoice_id, 'no' => $line->invoice->invoice_no, 'date' => $line->invoice->issue_date->toDateString()]);
            });

        Refund::query()->where('status', 'PROCESSED')->whereBetween('processed_at', [Carbon::parse($from, 'Asia/Dubai')->startOfDay()->utc(), Carbon::parse($to, 'Asia/Dubai')->endOfDay()->utc()])
            ->with('invoice:id,invoice_no,total,tax_total,school_id')->get()
            ->each(function ($refund) use ($add, $school) {
                $invoice = $refund->invoice;
                if (! $invoice || ($school && $invoice->school_id !== $school) || Money::toFils($invoice->tax_total) === 0) {
                    return;
                }
                $amount = Money::toFils($refund->amount);
                $vat = intdiv($amount * Money::toFils($invoice->tax_total), max(1, Money::toFils($invoice->total)));
                $add('7', -($amount - $vat), -$vat, ['type' => 'refund', 'id' => $refund->id, 'no' => $refund->refund_no, 'date' => $refund->processed_at->timezone('Asia/Dubai')->toDateString()]);
            });

        Expense::query()->where('status', '!=', 'VOID')->whereBetween('date', [$from, $to])->when($school, fn ($q) => $q->where('school_id', $school))
            ->with('supplier:id,name')->get()
            ->each(function ($e) use ($add) {
                $tax = Money::toFils($e->tax_amount);
                $doc = ['type' => 'expense', 'id' => $e->id, 'no' => $e->expense_no, 'date' => $e->date->toDateString(), 'name' => $e->supplier?->name];
                if ($e->reverse_charge) {
                    $add('3', Money::toFils($e->amount), $tax, $doc);
                    $add('10', Money::toFils($e->amount), $tax, $doc);
                } elseif ($tax > 0 && $e->has_tax_invoice) {
                    $add('9', Money::toFils($e->amount), $tax, $doc);
                }
            });

        $box = fn (string $k) => $boxes[$k] ?? ['amount' => 0, 'vat' => 0, 'docs' => []];
        $out = fn (array $b, string $label) => ['label' => $label, 'amount' => Money::format($b['amount']), 'vat' => Money::format($b['vat']),
            'docs' => collect($b['docs'])->map(fn ($d) => array_merge($d, ['amount' => Money::format($d['amount']), 'vat' => Money::format($d['vat'])]))->sortBy('date')->values()];

        $sales = [];
        foreach (self::EMIRATES as $code => $name) {
            if (isset($boxes['1'.$code])) {
                $sales['1'.$code] = $out($boxes['1'.$code], "1. Standard rated sales, {$name}");
            }
        }
        if (! $sales) {
            $sales['1'] = $out($box('1'), '1. Standard rated sales');
        }
        $salesTotal = ['amount' => 0, 'vat' => 0];
        foreach ([...array_keys(array_filter($boxes, fn ($k) => str_starts_with($k, '1'), ARRAY_FILTER_USE_KEY)), '3', '4', '5', '7'] as $k) {
            $salesTotal['amount'] += $box($k)['amount'];
            $salesTotal['vat'] += $box($k)['vat'];
        }
        $sales['3'] = $out($box('3'), '3. Supplies subject to reverse charge');
        $sales['4'] = $out($box('4'), '4. Zero-rated sales');
        $sales['5'] = $out($box('5'), '5. Exempt sales');
        $sales['7'] = $out($box('7'), '7. Refunds and other changes');
        $purchaseVat = $box('9')['vat'] + $box('10')['vat'];

        return [
            'from' => $from, 'to' => $to,
            'sales' => $sales,
            'total_sales' => ['amount' => Money::format($salesTotal['amount']), 'vat' => Money::format($salesTotal['vat'])],
            'purchases' => ['9' => $out($box('9'), '9. Standard rated expenses'), '10' => $out($box('10'), '10. Supplies subject to reverse charge')],
            'total_purchases' => ['amount' => Money::format($box('9')['amount'] + $box('10')['amount']), 'vat' => Money::format($purchaseVat)],
            'vat_due' => Money::format($salesTotal['vat']),
            'vat_recoverable' => Money::format($purchaseVat),
            'net_vat' => Money::format($salesTotal['vat'] - $purchaseVat),
            'no_vat_set' => $out($box('none'), 'Sales with no VAT set on the fee item'),
        ];
    }
}

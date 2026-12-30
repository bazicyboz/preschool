<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\BankStatementLine;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Models\LedgerAccount;
use App\Modules\Accounting\Services\FinanceReports;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Tenancy\Models\Setting;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Numbering\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Chart of accounts, ledger, journal entries, the lock date and the finance reports. */
class AccountingController
{
    public const MONEY = 'regex:/^-?\d{1,10}(\.\d{1,2})?$/';

    public function __construct(private Ledger $ledger, private FinanceReports $reports, private NumberSequence $numbers) {}

    /** GET /ledger-accounts?school_id&at */
    public function accounts(Request $request): JsonResponse
    {
        $this->ledger->sync();
        $school = Ledger::schoolFilter($request->query('school_id'));
        $balances = $this->ledger->balances($request->query('at') ?: now('Asia/Dubai')->toDateString(), null, $school);
        $rows = LedgerAccount::query()->orderBy('code')->get()->map(fn ($a) => $a->toArray() + [
            'balance' => Money::format(in_array($a->type, ['ASSET', 'EXPENSE'], true) ? ($balances[$a->id] ?? 0) : -($balances[$a->id] ?? 0)),
        ]);

        return response()->json(['data' => $rows, 'meta' => ['locked_until' => $this->ledger->lockDate()]]);
    }

    public function storeAccount(Request $request): JsonResponse
    {
        $this->ledger->ensureChart();
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'code' => ['nullable', 'regex:/^\d{3,6}$/', Rule::unique('ledger_accounts', 'code')->where('tenant_id', $tenant)],
            'name_en' => ['required', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'type' => ['required', Rule::in(LedgerAccount::ENUMS['type'])],
        ]);
        $data['code'] ??= $this->ledger->nextCode($data['type']);

        return response()->json(['data' => LedgerAccount::query()->create($data)], 201);
    }

    public function updateAccount(Request $request, LedgerAccount $account): JsonResponse
    {
        $data = $request->validate([
            'name_en' => ['sometimes', 'string', 'max:150'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (($data['is_active'] ?? true) === false && $account->system_key) {
            throw ValidationException::withMessages(['is_active' => ['The app posts to this account by itself, so it stays on.']]);
        }
        $account->fill($data)->save();

        return response()->json(['data' => $account]);
    }

    /** GET /ledger-accounts/{account}/ledger?from&to&school_id: every line with a running balance. */
    public function ledger(Request $request, LedgerAccount $account): JsonResponse
    {
        $this->ledger->sync();
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $school = Ledger::schoolFilter($request->query('school_id'));
        $sign = in_array($account->type, ['ASSET', 'EXPENSE'], true) ? 1 : -1;
        $opening = $sign * ($this->ledger->balances(date('Y-m-d', strtotime($data['from'].' -1 day')), null, $school)[$account->id] ?? 0);
        $matched = BankStatementLine::query()->whereNotNull('journal_line_id')->pluck('journal_line_id')->flip();
        $running = $opening;
        $lines = JournalLine::query()->where('ledger_account_id', $account->id)->whereBetween('date', [$data['from'], $data['to']])
            ->when($school, fn ($q) => $q->where('school_id', $school))
            ->with('entry:id,entry_no,memo,source_type,source_id,is_manual')->orderBy('date')->orderBy('created_at')->get()
            ->map(function ($l) use (&$running, $sign, $matched) {
                $running += $sign * (Money::toFils($l->debit) - Money::toFils($l->credit));

                return [
                    'id' => $l->id, 'date' => $l->date->toDateString(), 'debit' => $l->debit, 'credit' => $l->credit, 'memo' => $l->memo,
                    'entry_id' => $l->journal_entry_id, 'entry_no' => $l->entry?->entry_no, 'detail' => $l->entry?->memo,
                    'source_type' => $l->entry?->source_type, 'source_id' => $l->entry?->source_id, 'is_manual' => (bool) $l->entry?->is_manual,
                    'balance' => Money::format($running), 'matched' => $matched->has($l->id),
                ];
            });

        return response()->json(['data' => ['account' => $account, 'opening' => Money::format($opening), 'closing' => Money::format($running), 'lines' => $lines]]);
    }

    /** GET /journal-entries?from&to&manual */
    public function entries(Request $request): JsonResponse
    {
        $this->ledger->sync();
        $page = JournalEntry::query()->with('lines.account:id,code,name_en,name_ar')
            ->when($request->query('from'), fn ($q, $d) => $q->where('date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('date', '<=', $d))
            ->when($request->boolean('manual'), fn ($q) => $q->where('is_manual', true))
            ->orderByDesc('date')->orderByDesc('created_at')->paginate(min(100, (int) $request->query('per_page', 30)));

        return response()->json(['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()]]);
    }

    /** POST /journal-entries: a manual entry whose debits and credits match. */
    public function storeEntry(Request $request): JsonResponse
    {
        $this->ledger->ensureChart();
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'memo' => ['required', 'string', 'max:250'],
            'school_id' => ['nullable', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'lines' => ['required', 'array', 'min:2', 'max:30'],
            'lines.*.account_id' => ['required', 'uuid', Rule::exists('ledger_accounts', 'id')->where('tenant_id', $tenant)],
            'lines.*.debit' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'lines.*.memo' => ['nullable', 'string', 'max:250'],
        ]);
        if ($data['school_id'] ?? null) {
            abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 403);
        }
        $this->guardLock($data['date']);
        $lines = array_map(fn ($l) => [$l['account_id'], Money::toFils($l['debit'] ?? '0'), Money::toFils($l['credit'] ?? '0'), $l['memo'] ?? null], $data['lines']);
        foreach ($lines as $i => $l) {
            if (($l[1] > 0) === ($l[2] > 0)) {
                throw ValidationException::withMessages(["lines.{$i}.debit" => ['Give each line a debit or a credit, not both.']]);
            }
        }
        if (array_sum(array_column($lines, 1)) !== array_sum(array_column($lines, 2))) {
            throw ValidationException::withMessages(['lines' => ['Debits and credits must add up to the same amount.']]);
        }
        $entry = $this->manual($data['date'], $data['memo'], $data['school_id'] ?? null, $lines, 'manual');

        return response()->json(['data' => $entry->load('lines.account:id,code,name_en,name_ar')], 201);
    }

    public function destroyEntry(JournalEntry $entry): JsonResponse
    {
        if (! $entry->is_manual) {
            throw ValidationException::withMessages(['entry' => ['This entry comes from an invoice, payment, expense or salary run. Change that instead.']]);
        }
        $this->guardLock($entry->date->toDateString());
        DB::transaction(function () use ($entry) {
            $ids = $entry->lines()->pluck('id');
            BankStatementLine::query()->whereIn('journal_line_id', $ids)->update(['journal_line_id' => null, 'status' => 'UNMATCHED']);
            JournalLine::query()->whereIn('id', $ids)->delete();
            $entry->delete();
        });
        AuditLogger::write('DELETE', 'journal_entry', $entry->id, TenantContext::current()->id(), after: ['entry_no' => $entry->entry_no, 'memo' => $entry->memo]);

        return response()->json(null, 204);
    }

    /** A manual or transfer entry, numbered and audited. */
    public function manual(string $date, string $memo, ?string $school, array $lines, string $type): JournalEntry
    {
        $entry = DB::transaction(fn () => $this->ledger->write([
            'date' => $date, 'school' => $school, 'memo' => $memo, 'type' => $type, 'id' => null, 'lines' => $lines,
            'manual' => true, 'entry_no' => $this->numbers->next('journal'), 'created_by' => TenantContext::current()->user()?->id,
        ]));
        AuditLogger::write('CREATE', 'journal_entry', $entry->id, TenantContext::current()->id(), after: ['entry_no' => $entry->entry_no, 'memo' => $memo, 'total' => Money::format(array_sum(array_column($lines, 1)))]);

        return $entry;
    }

    public function guardLock(string $date): void
    {
        if ($this->ledger->isLocked($date)) {
            throw ValidationException::withMessages(['date' => ['The books are closed up to '.$this->ledger->lockDate().'. Pick a later date.']]);
        }
    }

    /** GET/PUT /finance-settings: the date up to which the books are closed. */
    public function settings(): JsonResponse
    {
        return response()->json(['data' => ['books_locked_until' => $this->ledger->lockDate()]]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate(['books_locked_until' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']]);
        Setting::query()->updateOrCreate(['key' => 'finance.books_locked_until', 'school_id' => null], ['value' => ['date' => $data['books_locked_until'] ?? null]]);

        return $this->settings();
    }

    public function profitLoss(Request $request): JsonResponse
    {
        $this->ledger->sync();
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        abort_if(strtotime($data['to']) - strtotime($data['from']) > 400 * 86400, 422, 'Pick up to 13 months.');

        return response()->json(['data' => $this->reports->profitAndLoss($data['from'], $data['to'], Ledger::schoolFilter($request->query('school_id')))]);
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        $this->ledger->sync();
        $data = $request->validate(['at' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->reports->balanceSheet($data['at'], Ledger::schoolFilter($request->query('school_id')))]);
    }

    public function vatReturn(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return response()->json(['data' => $this->reports->vatReturn($data['from'], $data['to'], Ledger::schoolFilter($request->query('school_id')))]);
    }

    /** GET /finance-reports/vat-return/export: the return as a CSV file for Excel. */
    public function vatExport(Request $request): StreamedResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $vat = $this->reports->vatReturn($data['from'], $data['to'], Ledger::schoolFilter($request->query('school_id')));

        return response()->streamDownload(function () use ($vat) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['VAT return', $vat['from'].' to '.$vat['to']]);
            fputcsv($out, ['Box', 'Amount (AED)', 'VAT (AED)']);
            foreach ($vat['sales'] as $row) {
                fputcsv($out, [$row['label'], $row['amount'], $row['vat']]);
            }
            fputcsv($out, ['8. Totals', $vat['total_sales']['amount'], $vat['total_sales']['vat']]);
            foreach ($vat['purchases'] as $row) {
                fputcsv($out, [$row['label'], $row['amount'], $row['vat']]);
            }
            fputcsv($out, ['11. Totals', $vat['total_purchases']['amount'], $vat['total_purchases']['vat']]);
            fputcsv($out, ['12. Total VAT due', '', $vat['vat_due']]);
            fputcsv($out, ['13. VAT you can claim back', '', $vat['vat_recoverable']]);
            fputcsv($out, ['14. Net VAT', '', $vat['net_vat']]);
            fputcsv($out, []);
            fputcsv($out, ['Box', 'Document', 'Date', 'Amount (AED)', 'VAT (AED)']);
            foreach ([...$vat['sales'], ...$vat['purchases']] as $row) {
                foreach ($row['docs'] as $doc) {
                    fputcsv($out, [$row['label'], $doc['no'], $doc['date'], $doc['amount'], $doc['vat']]);
                }
            }
            fclose($out);
        }, "vat-return-{$vat['from']}-to-{$vat['to']}.csv", ['Content-Type' => 'text/csv']);
    }
}

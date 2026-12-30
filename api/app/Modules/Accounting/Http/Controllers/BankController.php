<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankStatementLine;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Models\LedgerAccount;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Accounting\Services\StatementImport;
use App\Modules\Finance\Models\Payment;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bank and cash accounts, money moved between them, statement matching and the cheque list. */
class BankController
{
    private const METHODS = ['CARD_ONLINE', 'POS_CARD', 'CASH', 'CHEQUE', 'BANK_TRANSFER', 'WALLET'];

    public function __construct(private Ledger $ledger, private StatementImport $statements, private AccountingController $books) {}

    private function tenant(): string
    {
        return TenantContext::current()->id();
    }

    /** GET /bank-accounts: each with its book balance and lines still to match. */
    public function index(): JsonResponse
    {
        $this->ledger->sync();
        $balances = $this->ledger->balances(now('Asia/Dubai')->toDateString());
        $unmatched = BankStatementLine::query()->where('status', 'UNMATCHED')->selectRaw('bank_account_id, COUNT(*) n, SUM(amount) t')->groupBy('bank_account_id')->get()->keyBy('bank_account_id');
        $statement = BankStatementLine::query()->selectRaw('bank_account_id, MAX(date) last')->groupBy('bank_account_id')->pluck('last', 'bank_account_id');
        $rows = BankAccount::query()->with('account:id,code,name_en')->orderBy('kind')->orderBy('name')->get()->map(fn ($b) => $b->toArray() + [
            'balance' => Money::format($balances[$b->ledger_account_id] ?? 0),
            'unmatched' => (int) ($unmatched[$b->id]->n ?? 0),
            'unmatched_total' => Money::format(Money::toFils((string) ($unmatched[$b->id]->t ?? 0))),
            'statement_to' => $statement[$b->id] ?? null,
        ]);

        return response()->json(['data' => $rows]);
    }

    private function rules(bool $create, ?BankAccount $bank = null): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:120'],
            'kind' => [$create ? 'required' : 'prohibited', Rule::in(BankAccount::ENUMS['kind'])],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'iban' => ['nullable', 'regex:/^AE\d{21}$/'],
            'school_id' => ['nullable', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $this->tenant())],
            'opening_balance' => ['nullable', AccountingController::MONEY],
            'opening_date' => ['nullable', 'date_format:Y-m-d'],
            'methods' => ['nullable', 'array'],
            'methods.*' => [Rule::in(self::METHODS)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $this->ledger->ensureChart();
        $data = $request->validate($this->rules(true), ['iban.regex' => 'A UAE IBAN is AE followed by 21 digits.']);
        if (! empty($data['opening_date'])) {
            $this->books->guardLock($data['opening_date']);
        }
        $bank = DB::transaction(function () use ($data) {
            $account = LedgerAccount::query()->create(['code' => $this->bankCode(), 'name_en' => $data['name'], 'type' => 'ASSET']);
            $this->freeMethods($data['methods'] ?? []);

            return BankAccount::query()->create($data + ['ledger_account_id' => $account->id, 'opening_balance' => $data['opening_balance'] ?? '0.00']);
        });
        $this->ledger->sync();

        return response()->json(['data' => $bank], 201);
    }

    public function update(Request $request, BankAccount $bank): JsonResponse
    {
        $data = $request->validate($this->rules(false, $bank), ['iban.regex' => 'A UAE IBAN is AE followed by 21 digits.']);
        foreach (array_filter([$bank->opening_date?->toDateString(), $data['opening_date'] ?? null]) as $date) {
            if (array_key_exists('opening_balance', $data) || array_key_exists('opening_date', $data)) {
                $this->books->guardLock($date);
            }
        }
        DB::transaction(function () use ($bank, $data) {
            if (isset($data['methods'])) {
                $this->freeMethods($data['methods'], $bank->id);
            }
            $bank->fill($data)->save();
            if (isset($data['name'])) {
                $bank->account()->update(['name_en' => $data['name']]);
            }
        });
        $this->ledger->sync();

        return response()->json(['data' => $bank->fresh()]);
    }

    /** A payment method lands in one account only. */
    private function freeMethods(array $methods, ?string $except = null): void
    {
        if (! $methods) {
            return;
        }
        BankAccount::query()->when($except, fn ($q) => $q->whereKeyNot($except))->get()->each(function ($b) use ($methods) {
            $left = array_values(array_diff($b->methods ?? [], $methods));
            if ($left !== ($b->methods ?? [])) {
                $b->forceFill(['methods' => $left])->save();
            }
        });
    }

    private function bankCode(): string
    {
        $used = LedgerAccount::query()->pluck('code')->all();
        for ($code = 1010; $code < 1100; $code += 10) {
            if (! in_array((string) $code, $used, true)) {
                return (string) $code;
            }
        }

        return $this->ledger->nextCode('ASSET');
    }

    /** POST /bank-transfers {from_id, to_id, amount, date, memo}: money moved between two accounts. */
    public function transfer(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        $data = $request->validate([
            'from_id' => ['required', 'uuid', Rule::exists('bank_accounts', 'id')->where('tenant_id', $tenant)],
            'to_id' => ['required', 'uuid', 'different:from_id', Rule::exists('bank_accounts', 'id')->where('tenant_id', $tenant)],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/', 'not_in:0,0.0,0.00'],
            'date' => ['required', 'date_format:Y-m-d'],
            'memo' => ['nullable', 'string', 'max:200'],
        ]);
        $this->books->guardLock($data['date']);
        $from = BankAccount::query()->findOrFail($data['from_id']);
        $to = BankAccount::query()->findOrFail($data['to_id']);
        $fils = Money::toFils($data['amount']);
        $entry = $this->books->manual($data['date'], ($data['memo'] ?? null) ?: "Moved from {$from->name} to {$to->name}", null, [
            [$to->ledger_account_id, $fils, 0, null], [$from->ledger_account_id, 0, $fils, null],
        ], 'transfer');

        return response()->json(['data' => $entry], 201);
    }

    /** POST /bank-accounts/{bank}/statement (file): import a statement and match what it can. */
    public function upload(Request $request, BankAccount $bank): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt']]);
        $this->ledger->sync();
        $read = $this->statements->read($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        if (isset($read['error'])) {
            throw ValidationException::withMessages(['file' => [$read['error'] === 'no_header'
                ? 'The file needs a heading row with a date column and either an amount column or debit and credit columns.'
                : 'This file could not be read. Save it as Excel (.xlsx) or CSV and try again.']]);
        }
        if (! $read['rows']) {
            throw ValidationException::withMessages(['file' => ['No lines with a date and an amount were found in this file.']]);
        }

        return response()->json(['data' => $this->statements->import($bank, $read['rows'])]);
    }

    /** GET /bank-accounts/{bank}/statement?status&from&to */
    public function statement(Request $request, BankAccount $bank): JsonResponse
    {
        $lines = BankStatementLine::query()->where('bank_account_id', $bank->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->where('date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('date', '<=', $d))
            ->orderByDesc('date')->limit(500)->get();
        $journal = JournalLine::query()->whereIn('id', $lines->pluck('journal_line_id')->filter())->with('entry:id,memo,entry_no,source_type,source_id')->get()->keyBy('id');

        return response()->json(['data' => $lines->map(fn ($l) => $l->toArray() + ['match' => $l->journal_line_id && $journal->has($l->journal_line_id) ? [
            'date' => $journal[$l->journal_line_id]->date->toDateString(), 'detail' => $journal[$l->journal_line_id]->entry?->memo,
            'source_type' => $journal[$l->journal_line_id]->entry?->source_type, 'source_id' => $journal[$l->journal_line_id]->entry?->source_id,
        ] : null])]);
    }

    /** GET /statement-lines/{line}/candidates: ledger lines this line could be, same direction, nearest amount and date. */
    public function candidates(BankStatementLine $line): JsonResponse
    {
        $bank = BankAccount::query()->findOrFail($line->bank_account_id);
        $fils = Money::toFils($line->amount);
        $taken = BankStatementLine::query()->whereNotNull('journal_line_id')->pluck('journal_line_id')->all();
        $rows = JournalLine::query()->where('ledger_account_id', $bank->ledger_account_id)->whereNotIn('id', $taken)
            ->whereBetween('date', [$line->date->copy()->subDays(45)->toDateString(), $line->date->copy()->addDays(45)->toDateString()])
            ->where($fils > 0 ? 'debit' : 'credit', '>', 0)->with('entry:id,memo,entry_no')->get()
            ->sortBy(fn ($j) => [abs(Money::toFils($fils > 0 ? $j->debit : $j->credit) - abs($fils)), abs($j->date->diffInDays($line->date))])
            ->take(15)->values()->map(fn ($j) => ['id' => $j->id, 'date' => $j->date->toDateString(), 'amount' => $fils > 0 ? $j->debit : $j->credit, 'detail' => $j->entry?->memo]);

        return response()->json(['data' => $rows]);
    }

    /** POST /statement-lines/{line}/match {journal_line_id} */
    public function match(Request $request, BankStatementLine $line): JsonResponse
    {
        $bank = BankAccount::query()->findOrFail($line->bank_account_id);
        $data = $request->validate(['journal_line_id' => ['required', 'uuid', Rule::exists('journal_lines', 'id')->where('tenant_id', $this->tenant())->where('ledger_account_id', $bank->ledger_account_id)]]);
        if (BankStatementLine::query()->where('journal_line_id', $data['journal_line_id'])->whereKeyNot($line->id)->exists()) {
            throw ValidationException::withMessages(['journal_line_id' => ['That line is already matched to another statement line.']]);
        }
        $line->forceFill(['journal_line_id' => $data['journal_line_id'], 'status' => 'MATCHED'])->save();

        return response()->json(['data' => $line]);
    }

    /** POST /statement-lines/{line}/status {status: UNMATCHED|IGNORED} */
    public function setStatus(Request $request, BankStatementLine $line): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['UNMATCHED', 'IGNORED'])]]);
        $line->forceFill(['status' => $data['status'], 'journal_line_id' => null])->save();

        return response()->json(['data' => $line]);
    }

    /** POST /statement-lines/{line}/post {account_id, memo}: books a line the app has no record of, such as bank charges. */
    public function post(Request $request, BankStatementLine $line): JsonResponse
    {
        if ($line->status === 'MATCHED') {
            throw ValidationException::withMessages(['status' => ['This line is already matched.']]);
        }
        $bank = BankAccount::query()->findOrFail($line->bank_account_id);
        $data = $request->validate([
            'account_id' => ['required', 'uuid', 'not_in:'.$bank->ledger_account_id, Rule::exists('ledger_accounts', 'id')->where('tenant_id', $this->tenant())],
            'memo' => ['nullable', 'string', 'max:200'],
        ]);
        $this->books->guardLock($line->date->toDateString());
        $fils = Money::toFils($line->amount);
        $entry = DB::transaction(function () use ($line, $bank, $data, $fils) {
            $entry = $this->books->manual($line->date->toDateString(), ($data['memo'] ?? null) ?: ($line->description ?: 'Bank statement line'), $bank->school_id, $fils > 0
                ? [[$bank->ledger_account_id, $fils, 0, null], [$data['account_id'], 0, $fils, null]]
                : [[$data['account_id'], -$fils, 0, null], [$bank->ledger_account_id, 0, -$fils, null]], 'statement');
            $bankLine = $entry->lines()->where('ledger_account_id', $bank->ledger_account_id)->first();
            $line->forceFill(['journal_line_id' => $bankLine->id, 'status' => 'MATCHED'])->save();

            return $entry;
        });

        return response()->json(['data' => ['line' => $line->fresh(), 'entry' => $entry]], 201);
    }

    /** GET /cheques?status: cheques received for fees. */
    public function cheques(Request $request): JsonResponse
    {
        $school = Ledger::schoolFilter($request->query('school_id'));
        $rows = Payment::query()->where('method', 'CHEQUE')->whereIn('status', ['SUCCEEDED', 'PARTIALLY_REFUNDED', 'REFUNDED', 'PENDING'])
            ->when($school, fn ($q) => $q->where('school_id', $school))
            ->when($request->query('status'), fn ($q, $s) => $s === 'RECEIVED' ? $q->where(fn ($w) => $w->whereNull('cheque_status')->orWhere('cheque_status', 'RECEIVED')) : $q->where('cheque_status', $s))
            ->with('family:id,family_no,name')->orderBy('cheque_date')->limit(500)
            ->get(['id', 'family_id', 'receipt_no', 'amount', 'reference', 'cheque_date', 'bank_name', 'cheque_status', 'cheque_status_on', 'paid_at', 'status']);

        return response()->json(['data' => $rows->map(fn ($p) => array_merge($p->toArray(), ['cheque_status' => $p->cheque_status ?? 'RECEIVED', 'can_deposit' => ! $p->cheque_date || $p->cheque_date->toDateString() <= now('Asia/Dubai')->toDateString()]))]);
    }

    /** PATCH /payments/{payment}/cheque {status, on} */
    public function chequeStatus(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->method === 'CHEQUE', 404);
        abort_unless(TenantContext::current()->canAccessSchool($payment->school_id), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['RECEIVED', 'DEPOSITED', 'CLEARED', 'BOUNCED'])], 'on' => ['nullable', 'date_format:Y-m-d']]);
        $payment->forceFill(['cheque_status' => $data['status'], 'cheque_status_on' => $data['on'] ?? now('Asia/Dubai')->toDateString()])->save();

        return response()->json(['data' => $payment->only(['id', 'cheque_status', 'cheque_status_on'])]);
    }
}

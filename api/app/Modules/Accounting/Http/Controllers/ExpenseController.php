<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Expense;
use App\Modules\Accounting\Models\ExpenseCategory;
use App\Modules\Accounting\Models\LedgerAccount;
use App\Modules\Accounting\Models\Supplier;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Finance\Models\TaxRate;
use App\Support\Money\Money;
use App\Support\Numbering\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Suppliers, expense categories and expenses (bills), with their payment and receipt. */
class ExpenseController
{
    private const AMOUNT = 'regex:/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(private Ledger $ledger, private NumberSequence $numbers) {}

    private function tenant(): string
    {
        return TenantContext::current()->id();
    }

    public function suppliers(Request $request): JsonResponse
    {
        $rows = Supplier::query()->when($request->query('search'), fn ($q, $s) => $q->where('name', 'like', '%'.addcslashes($s, '%_').'%'))
            ->orderBy('name')->get();
        $owed = Expense::query()->where('status', 'UNPAID')->whereNotNull('supplier_id')->selectRaw('supplier_id, SUM(total) t')->groupBy('supplier_id')->pluck('t', 'supplier_id');
        $paid = Expense::query()->where('status', 'PAID')->whereNotNull('supplier_id')->selectRaw('supplier_id, SUM(total) t')->groupBy('supplier_id')->pluck('t', 'supplier_id');

        return response()->json(['data' => $rows->map(fn ($s) => $s->toArray() + ['owed' => Money::format(Money::toFils((string) ($owed[$s->id] ?? 0))), 'paid' => Money::format(Money::toFils((string) ($paid[$s->id] ?? 0)))])]);
    }

    private function supplierRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:150'],
            'trn' => ['nullable', 'regex:/^\d{15}$/'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:250'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        return response()->json(['data' => Supplier::query()->create($request->validate($this->supplierRules(true), ['trn.regex' => 'A TRN has 15 digits.']))], 201);
    }

    public function updateSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        $supplier->fill($request->validate($this->supplierRules(false), ['trn.regex' => 'A TRN has 15 digits.']))->save();

        return response()->json(['data' => $supplier]);
    }

    public function categories(): JsonResponse
    {
        $this->ledger->ensureChart();

        return response()->json(['data' => ExpenseCategory::query()->with('account:id,code,name_en')->orderBy('name_en')->get()]);
    }

    /** POST /expense-categories: a new category gets its own expense account unless one is picked. */
    public function storeCategory(Request $request): JsonResponse
    {
        $this->ledger->ensureChart();
        $data = $request->validate([
            'name_en' => ['required', 'string', 'max:150', Rule::unique('expense_categories', 'name_en')->where('tenant_id', $this->tenant())],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'ledger_account_id' => ['nullable', 'uuid', Rule::exists('ledger_accounts', 'id')->where('tenant_id', $this->tenant())->where('type', 'EXPENSE')],
        ]);
        $category = DB::transaction(function () use ($data) {
            $data['ledger_account_id'] ??= LedgerAccount::query()->create(['code' => $this->ledger->nextCode('EXPENSE'), 'name_en' => $data['name_en'], 'name_ar' => $data['name_ar'] ?? null, 'type' => 'EXPENSE'])->id;

            return ExpenseCategory::query()->create($data);
        });

        return response()->json(['data' => $category->load('account:id,code,name_en')], 201);
    }

    public function updateCategory(Request $request, ExpenseCategory $category): JsonResponse
    {
        $category->fill($request->validate([
            'name_en' => ['sometimes', 'string', 'max:150', Rule::unique('expense_categories', 'name_en')->where('tenant_id', $this->tenant())->ignore($category->id)],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:150'],
            'is_active' => ['sometimes', 'boolean'],
        ]))->save();

        return response()->json(['data' => $category]);
    }

    /** GET /expenses?school_id&status&supplier_id&category_id&from&to&search */
    public function index(Request $request): JsonResponse
    {
        $this->ledger->ensureChart();
        $school = Ledger::schoolFilter($request->query('school_id'));
        $base = Expense::query()->when($school, fn ($q) => $q->where('school_id', $school));
        $page = (clone $base)->with(['supplier:id,name', 'category:id,name_en,name_ar', 'bankAccount:id,name'])
            ->when($request->query('status'), fn ($q, $s) => $s === 'DUE' ? $q->where('status', 'UNPAID') : $q->where('status', $s))
            ->when($request->query('supplier_id'), fn ($q, $s) => $q->where('supplier_id', $s))
            ->when($request->query('category_id'), fn ($q, $s) => $q->where('category_id', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->where('date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('date', '<=', $d))
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w->where('expense_no', 'like', "%{$s}%")->orWhere('supplier_ref', 'like', "%{$s}%")->orWhere('description', 'like', '%'.addcslashes($s, '%_').'%')))
            ->orderByDesc('date')->orderByDesc('created_at')->paginate(min(100, (int) $request->query('per_page', 25)));

        $month = now('Asia/Dubai')->format('Y-m');
        $live = (clone $base)->where('status', '!=', 'VOID');
        $summary = [
            'month_total' => Money::format(Money::toFils((string) (clone $live)->where('date', 'like', "{$month}%")->sum('total'))),
            'month_count' => (clone $live)->where('date', 'like', "{$month}%")->count(),
            'unpaid_total' => Money::format(Money::toFils((string) (clone $base)->where('status', 'UNPAID')->sum('total'))),
            'unpaid_count' => (clone $base)->where('status', 'UNPAID')->count(),
            'due_soon' => (clone $base)->where('status', 'UNPAID')->whereNotNull('due_date')->where('due_date', '<=', now('Asia/Dubai')->addDays(7)->toDateString())->count(),
            'vat_claim' => Money::format(Money::toFils((string) (clone $live)->where('date', 'like', "{$month}%")->where('has_tax_invoice', true)->sum('tax_amount'))),
            'missing_receipts' => (clone $live)->whereNull('receipt_path')->count(),
        ];

        return response()->json(['data' => collect($page->items())->map(fn ($e) => $e->toArray() + ['has_receipt' => (bool) $e->receipt_path]), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage(), 'summary' => $summary]]);
    }

    public function show(Expense $expense): JsonResponse
    {
        $this->authorise($expense);

        return response()->json(['data' => $expense->load(['supplier', 'category:id,name_en,name_ar', 'bankAccount:id,name'])->toArray() + ['has_receipt' => (bool) $expense->receipt_path]]);
    }

    private function rules(bool $create): array
    {
        $tenant = $this->tenant();
        $req = $create ? 'required' : 'sometimes';

        return [
            'school_id' => [$req, 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'supplier_id' => ['nullable', 'uuid', Rule::exists('suppliers', 'id')->where('tenant_id', $tenant)],
            'category_id' => [$req, 'uuid', Rule::exists('expense_categories', 'id')->where('tenant_id', $tenant)],
            'date' => [$req, 'date_format:Y-m-d'],
            'supplier_ref' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:250'],
            'amount' => [$req, self::AMOUNT],
            'tax_rate_id' => ['nullable', 'uuid', Rule::exists('tax_rates', 'id')->where('tenant_id', $tenant)],
            'tax_amount' => ['nullable', self::AMOUNT],
            'has_tax_invoice' => ['sometimes', 'boolean'],
            'reverse_charge' => ['sometimes', 'boolean'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'paid_on' => ['nullable', 'date_format:Y-m-d'],
            'bank_account_id' => ['nullable', 'uuid', Rule::exists('bank_accounts', 'id')->where('tenant_id', $tenant)],
        ];
    }

    /** POST /expenses: paid now when paid_on and bank_account_id are given, otherwise a bill to pay later. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(true));
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 403);
        $this->guardLock($data['date']);
        $data = $this->priced($data);
        $paid = ! empty($data['paid_on']) && ! empty($data['bank_account_id']);
        if ($paid) {
            $this->guardLock($data['paid_on']);
        }
        if (empty($data['due_date']) && ! $paid && ! empty($data['supplier_id'])) {
            $terms = Supplier::query()->whereKey($data['supplier_id'])->value('payment_terms_days');
            $data['due_date'] = $terms !== null ? date('Y-m-d', strtotime($data['date']." +{$terms} days")) : null;
        }
        $expense = Expense::query()->create($data + [
            'expense_no' => $this->numbers->next('expense'),
            'status' => $paid ? 'PAID' : 'UNPAID',
            'created_by_id' => TenantContext::current()->user()?->id,
        ] + ($paid ? [] : ['paid_on' => null, 'bank_account_id' => null]));
        $this->ledger->sync();

        return response()->json(['data' => $expense->load(['supplier:id,name', 'category:id,name_en,name_ar'])], 201);
    }

    /** PATCH /expenses/{expense}: while the bill is not paid; a paid one can only change its wording. */
    public function update(Request $request, Expense $expense): JsonResponse
    {
        $this->authorise($expense);
        if ($expense->status === 'VOID') {
            throw ValidationException::withMessages(['status' => ['This expense was cancelled.']]);
        }
        $this->guardLock($expense->date->toDateString());
        $rules = $expense->status === 'PAID'
            ? ['supplier_ref' => ['nullable', 'string', 'max:60'], 'description' => ['nullable', 'string', 'max:250'], 'supplier_id' => $this->rules(false)['supplier_id'], 'category_id' => $this->rules(false)['category_id']]
            : collect($this->rules(false))->except(['paid_on', 'bank_account_id', 'school_id'])->all();
        $data = $request->validate($rules);
        if (isset($data['date'])) {
            $this->guardLock($data['date']);
        }
        if ($expense->status !== 'PAID' && array_intersect(array_keys($data), ['amount', 'tax_rate_id', 'tax_amount', 'reverse_charge'])) {
            $keep = array_key_exists('tax_amount', $data) || array_key_exists('tax_rate_id', $data) ? [] : ['tax_amount' => $expense->tax_amount];
            $data = $this->priced($data + $keep + $expense->only(['amount', 'tax_rate_id', 'reverse_charge']));
        }
        $expense->fill($data)->save();
        $this->ledger->sync();

        return $this->show($expense->fresh());
    }

    /** POST /expenses/{expense}/pay {paid_on, bank_account_id} */
    public function pay(Request $request, Expense $expense): JsonResponse
    {
        $this->authorise($expense);
        if ($expense->status !== 'UNPAID') {
            throw ValidationException::withMessages(['status' => ['Only a bill that is not paid yet can be paid.']]);
        }
        $data = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'bank_account_id' => ['required', 'uuid', Rule::exists('bank_accounts', 'id')->where('tenant_id', $this->tenant())],
        ]);
        $this->guardLock($data['paid_on']);
        $expense->fill($data + ['status' => 'PAID'])->save();
        $this->ledger->sync();

        return $this->show($expense->fresh());
    }

    /** POST /expenses/{expense}/void {reason} */
    public function void(Request $request, Expense $expense): JsonResponse
    {
        $this->authorise($expense);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->guardLock($expense->date->toDateString());
        if ($expense->paid_on) {
            $this->guardLock($expense->paid_on->toDateString());
        }
        $expense->fill(['status' => 'VOID', 'void_reason' => $data['reason']])->save();
        $this->ledger->sync();

        return $this->show($expense->fresh());
    }

    /** POST /expenses/{expense}/receipt (file) */
    public function uploadReceipt(Request $request, Expense $expense): JsonResponse
    {
        $this->authorise($expense);
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,heic,webp']]);
        $file = $request->file('file');
        $old = $expense->receipt_path;
        $expense->forceFill(['receipt_path' => $file->store("expense-receipts/{$this->tenant()}", 'local'), 'receipt_name' => mb_substr($file->getClientOriginalName(), 0, 200)])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return $this->show($expense->fresh());
    }

    public function receipt(Expense $expense): StreamedResponse
    {
        $this->authorise($expense);
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->download($expense->receipt_path, $expense->receipt_name ?: basename($expense->receipt_path));
    }

    /** Works out VAT and the total; a reverse-charge bill is paid without VAT. */
    private function priced(array $data): array
    {
        if (! array_key_exists('amount', $data)) {
            return $data;
        }
        $net = Money::toFils($data['amount']);
        $rate = ! empty($data['tax_rate_id']) ? TaxRate::query()->find($data['tax_rate_id']) : null;
        $tax = isset($data['tax_amount']) && $data['tax_amount'] !== null && $data['tax_amount'] !== '' ? Money::toFils($data['tax_amount']) : ($rate ? Money::percentOf($net, $rate->rate) : 0);
        $reverse = (bool) ($data['reverse_charge'] ?? false);

        return array_merge($data, ['amount' => Money::format($net), 'tax_amount' => Money::format($tax), 'total' => Money::format($reverse ? $net : $net + $tax)]);
    }

    private function authorise(Expense $expense): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($expense->school_id), 403);
    }

    private function guardLock(string $date): void
    {
        if ($this->ledger->isLocked($date)) {
            throw ValidationException::withMessages(['date' => ['The books are closed up to '.$this->ledger->lockDate().'. Pick a later date.']]);
        }
    }
}

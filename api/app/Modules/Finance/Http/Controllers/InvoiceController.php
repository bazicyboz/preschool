<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends ApiController
{
    public function __construct(private InvoiceService $invoices) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Invoice::query()->with(['student:id,student_no,first_name_en,last_name_en', 'family:id,family_no,name'])->forAllowedSchools();

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['status', 'school_id', 'student_id', 'family_id', 'academic_year_id', 'installment_label'],
            sorts: ['issue_date', 'due_date', 'invoice_no', 'total', 'balance_due'],
            searchable: ['invoice_no'], defaultSort: '-issue_date',
        ));
    }

    public function show(Invoice $invoice): ModelResource
    {
        $this->authorizeInvoice($invoice);

        return new ModelResource($invoice->load(['lines', 'allocations', 'student:id,student_no,first_name_en,last_name_en', 'family:id,family_no,name']));
    }

    /** POST /invoices: a one-off invoice with free lines (uniform, trip, late pickup...). */
    public function store(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issue' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.fee_head_id' => ['required', 'uuid', Rule::exists('fee_heads', 'id')->where('tenant_id', $tenant)],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
            'lines.*.unit_amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'lines.*.discount_amount' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ]);
        $student = Student::query()->findOrFail($data['student_id']);
        abort_unless(TenantContext::current()->canAccessSchool($student->school_id), 404);

        $invoice = $this->invoices->create([
            'school_id' => $student->school_id,
            'student_id' => $student->id,
            'family_id' => $student->family_id,
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'],
            'notes' => $data['notes'] ?? null,
        ], $data['lines'], $data['issue'] ?? false);

        return (new ModelResource($invoice->load('lines')))->response()->setStatusCode(201);
    }

    /** POST /invoice-runs: bill every student on a fee plan for one period (dry_run previews). */
    public function run(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'school_id' => ['nullable', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'label' => ['required', 'string', 'max:60'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'frequencies' => ['required', 'array', 'min:1'],
            'frequencies.*' => [Rule::in(['ONE_TIME', 'MONTHLY', 'TERM', 'ANNUAL'])],
            'installment_plan_item_id' => ['nullable', 'uuid', Rule::exists('installment_plan_items', 'id')->where('tenant_id', $tenant)],
            'issue' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);
        if (! empty($data['school_id']) && ! TenantContext::current()->canAccessSchool($data['school_id'])) {
            throw ValidationException::withMessages(['school_id' => [__('messages.school_not_allowed')]]);
        }

        $result = $this->invoices->run($data);

        return response()->json(['data' => $result], ($data['dry_run'] ?? false) ? 200 : 201);
    }

    public function issue(Invoice $invoice): ModelResource
    {
        $this->authorizeInvoice($invoice);

        return new ModelResource($this->invoices->issue($invoice)->load('lines'));
    }

    public function void(Request $request, Invoice $invoice): ModelResource
    {
        $this->authorizeInvoice($invoice);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return new ModelResource($this->invoices->void($invoice, $data['reason']));
    }

    /** GET /invoices/{id}/print: bilingual tax invoice as HTML, ready to print or render to PDF. */
    public function print(Invoice $invoice): Response
    {
        $this->authorizeInvoice($invoice);
        AuditLogger::write('EXPORT', 'Invoice', $invoice->id, $invoice->tenant_id);

        return response()->view('finance.invoice', [
            'invoice' => $invoice->load(['lines', 'student', 'family', 'billToGuardian', 'school']),
            'tenant' => Tenant::query()->find($invoice->tenant_id),
        ]);
    }

    private function authorizeInvoice(Invoice $invoice): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($invoice->school_id), 404);
    }
}

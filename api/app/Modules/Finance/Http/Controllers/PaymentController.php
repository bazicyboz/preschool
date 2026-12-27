<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Offline payments (cash, cheque, transfer, POS), receipts and refunds. */
class PaymentController extends ApiController
{
    public function __construct(private PaymentService $payments) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, Payment::query()->with('family:id,family_no,name')->forAllowedSchools(),
            filters: ['status', 'method', 'school_id', 'family_id'], sorts: ['paid_at', 'amount', 'receipt_no'],
            searchable: ['receipt_no', 'reference'], defaultSort: '-paid_at',
        ));
    }

    public function show(Payment $payment): ModelResource
    {
        $this->authorize($payment->school_id);

        return new ModelResource($payment->load(['allocations.invoice:id,invoice_no,installment_label', 'refunds']));
    }

    public function store(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'family_id' => ['nullable', 'uuid', Rule::exists('families', 'id')->where('tenant_id', $tenant)],
            'payer_guardian_id' => ['nullable', 'uuid', Rule::exists('guardians', 'id')->where('tenant_id', $tenant)],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/', 'not_in:0,0.0,0.00'],
            'method' => ['required', Rule::in(['POS_CARD', 'CASH', 'CHEQUE', 'BANK_TRANSFER'])],
            'reference' => ['nullable', 'required_if:method,CHEQUE,BANK_TRANSFER', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'required_if:method,CHEQUE', 'date'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required', 'uuid', 'distinct'],
            'allocations.*.amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ]);
        $this->authorize($data['school_id']);
        $allocations = $data['allocations'] ?? null;
        unset($data['allocations']);

        $payment = $this->payments->record($data, $allocations);

        return (new ModelResource($payment->load('allocations')))->response()->setStatusCode(201);
    }

    /** GET /payments/{id}/receipt: bilingual receipt as HTML. */
    public function receipt(Payment $payment): Response
    {
        $this->authorize($payment->school_id);
        abort_if($payment->receipt_no === null, 404);

        return response()->view('finance.receipt', [
            'payment' => $payment->load(['allocations.invoice:id,invoice_no,installment_label', 'family', 'payerGuardian', 'school']),
            'tenant' => Tenant::query()->find($payment->tenant_id),
        ]);
    }

    public function refunds(Request $request): AnonymousResourceCollection
    {
        $schoolIds = TenantContext::current()->schoolIds();

        return ModelResource::collection($this->listQuery(
            $request,
            Refund::query()->when($schoolIds !== null, fn ($q) => $q->whereIn('payment_id', Payment::query()->whereIn('school_id', $schoolIds)->select('id'))),
            filters: ['status', 'payment_id', 'invoice_id'], sorts: ['created_at', 'amount'],
        ));
    }

    public function requestRefund(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payment_id' => ['required', 'uuid'],
            'invoice_id' => ['nullable', 'uuid'],
            'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/', 'not_in:0,0.0,0.00'],
            'reason' => ['required', 'string', 'max:2000'],
            'method' => ['nullable', Rule::in(Refund::ENUMS['method'])],
        ]);
        $payment = Payment::query()->findOrFail($data['payment_id']);
        $this->authorize($payment->school_id);

        return (new ModelResource($this->payments->requestRefund($payment, $data)))->response()->setStatusCode(201);
    }

    public function decideRefund(Request $request, Refund $refund): ModelResource
    {
        $this->authorize(Payment::query()->whereKey($refund->payment_id)->value('school_id'));
        $data = $request->validate(['approve' => ['required', 'boolean']]);

        return new ModelResource($this->payments->decideRefund($refund, $data['approve']));
    }

    public function processRefund(Request $request, Refund $refund): ModelResource
    {
        $this->authorize(Payment::query()->whereKey($refund->payment_id)->value('school_id'));
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100']]);

        return new ModelResource($this->payments->processRefund($refund, $data['reference'] ?? null));
    }

    private function authorize(?string $schoolId): void
    {
        abort_unless($schoolId !== null && TenantContext::current()->canAccessSchool($schoolId), 404);
    }
}

<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\FeeStructure;
use App\Modules\Finance\Models\InstallmentPlan;
use App\Modules\Finance\Models\StudentDiscount;
use App\Modules\Finance\Models\StudentFeePlan;
use App\Modules\Finance\Models\TaxRate;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Support\Http\ModelResource;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fee setup: VAT rates, fee heads, fee structures per program and year,
 * instalment plans, discounts, and each student's fee plan and discounts.
 */
class FeeSetupController
{
    private const MONEY = 'regex:/^\d{1,10}(\.\d{1,2})?$/';

    public function taxRates(): JsonResponse
    {
        return response()->json(['data' => TaxRate::query()->orderBy('rate')->get()]);
    }

    public function storeTaxRate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('tax_rates', 'code')->where('tenant_id', $this->tenant())],
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
        ]);

        return response()->json(['data' => TaxRate::query()->create($data)], 201);
    }

    public function feeHeads(): JsonResponse
    {
        return response()->json(['data' => FeeHead::query()->with('taxRate:id,code,rate')->orderBy('code')->get()]);
    }

    public function storeFeeHead(Request $request): JsonResponse
    {
        return response()->json(['data' => FeeHead::query()->create($request->validate($this->feeHeadRules()))], 201);
    }

    public function updateFeeHead(Request $request, FeeHead $feeHead): JsonResponse
    {
        $rules = array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->feeHeadRules($feeHead));
        $feeHead->fill($request->validate($rules))->save();

        return response()->json(['data' => $feeHead]);
    }

    public function feeStructures(Request $request): JsonResponse
    {
        $query = FeeStructure::query()->with(['items.feeHead:id,code,name_en,name_ar', 'program:id,code,name_en'])->forAllowedSchools()
            ->when($request->query('academic_year_id'), fn ($q, $id) => $q->where('academic_year_id', $id))
            ->when($request->query('school_id'), fn ($q, $id) => $q->where('school_id', $id));

        return response()->json(['data' => $query->orderBy('name')->get()]);
    }

    /** POST /fee-structures with its items in one go. */
    public function storeFeeStructure(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        $data = $request->validate([
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'program_id' => ['required', 'uuid', Rule::exists('programs', 'id')->where('tenant_id', $tenant)],
            'name' => ['required', 'string', 'max:150'],
            'approved_ref' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.fee_head_id' => ['required', 'uuid', 'distinct', Rule::exists('fee_heads', 'id')->where('tenant_id', $tenant)],
            'items.*.amount' => ['required', self::MONEY],
            'items.*.frequency' => ['required', Rule::in(['ONE_TIME', 'MONTHLY', 'TERM', 'ANNUAL'])],
            'items.*.is_mandatory' => ['sometimes', 'boolean'],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 422, __('messages.school_not_allowed'));

        $structure = DB::transaction(function () use ($data) {
            $structure = FeeStructure::query()->create(collect($data)->except('items')->all() + ['currency' => 'AED']);
            foreach ($data['items'] as $item) {
                $structure->items()->create($item);
            }

            return $structure;
        });

        return response()->json(['data' => $structure->load('items')], 201);
    }

    public function installmentPlans(): JsonResponse
    {
        return response()->json(['data' => InstallmentPlan::query()->with('items')->orderBy('name')->get()]);
    }

    /** POST /installment-plans: the percentages must add up to 100. */
    public function storeInstallmentPlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:12'],
            'items.*.label' => ['required', 'string', 'max:60'],
            'items.*.percentage' => ['required', 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            'items.*.due_date' => ['required', 'date'],
        ]);
        $sum = array_sum(array_map(fn ($i) => Money::toFils((string) $i['percentage']), $data['items']));
        if ($sum !== 10000) {
            throw ValidationException::withMessages(['items' => ['The instalment percentages must add up to 100.']]);
        }

        $plan = DB::transaction(function () use ($data) {
            $plan = InstallmentPlan::query()->create(['name' => $data['name'], 'is_active' => true]);
            foreach (array_values($data['items']) as $i => $item) {
                $plan->items()->create($item + ['sequence' => $i + 1]);
            }

            return $plan;
        });

        return response()->json(['data' => $plan->load('items')], 201);
    }

    public function discounts(): JsonResponse
    {
        return response()->json(['data' => Discount::query()->orderBy('code')->get()]);
    }

    public function storeDiscount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('discounts', 'code')->where('tenant_id', $this->tenant())],
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', Rule::in(Discount::ENUMS['category'])],
            'type' => ['required', Rule::in(Discount::ENUMS['type'])],
            'value' => ['required', self::MONEY, Rule::when($request->input('type') === 'PERCENT', ['numeric', 'max:100'])],
            'fee_head_id' => ['nullable', 'uuid', Rule::exists('fee_heads', 'id')->where('tenant_id', $this->tenant())],
            'sibling_order' => ['nullable', 'integer', 'min:2'],
            'requires_approval' => ['sometimes', 'boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);

        return response()->json(['data' => Discount::query()->create($data + ['is_active' => true])], 201);
    }

    /** PUT /students/{student}/fee-plan */
    public function setFeePlan(Request $request, Student $student): JsonResponse
    {
        abort_unless(TenantContext::current()->canAccessSchool($student->school_id), 404);
        $tenant = $this->tenant();
        $data = $request->validate([
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'fee_structure_id' => ['required', 'uuid'],
            'installment_plan_id' => ['nullable', 'uuid', Rule::exists('installment_plans', 'id')->where('tenant_id', $tenant)],
            'bill_to_guardian_id' => ['nullable', 'uuid'],
        ]);
        $structure = FeeStructure::query()->findOrFail($data['fee_structure_id']);
        if ($structure->school_id !== $student->school_id || $structure->academic_year_id !== $data['academic_year_id']) {
            throw ValidationException::withMessages(['fee_structure_id' => ['Choose a fee structure for this branch and year.']]);
        }
        if (! empty($data['bill_to_guardian_id']) && ! StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $data['bill_to_guardian_id'])->exists()) {
            throw ValidationException::withMessages(['bill_to_guardian_id' => ['Choose one of the child\'s guardians.']]);
        }

        $plan = StudentFeePlan::query()->updateOrCreate(
            ['student_id' => $student->id, 'academic_year_id' => $data['academic_year_id']],
            collect($data)->except('academic_year_id')->all(),
        );

        return response()->json(['data' => $plan]);
    }

    /** POST /student-discounts: grant a discount; it waits for approval when the discount requires it. */
    public function grantDiscount(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'discount_id' => ['required', 'uuid', Rule::exists('discounts', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'override_value' => ['nullable', self::MONEY],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $student = Student::query()->findOrFail($data['student_id']);
        abort_unless(TenantContext::current()->canAccessSchool($student->school_id), 404);
        $discount = Discount::query()->findOrFail($data['discount_id']);

        $grant = StudentDiscount::query()->create($data + ['status' => $discount->requires_approval ? 'PENDING' : 'APPROVED']);

        return (new ModelResource($grant))->response()->setStatusCode(201);
    }

    /** POST /student-discounts/{id}/approve {approve: bool} */
    public function decideDiscount(Request $request, StudentDiscount $studentDiscount): ModelResource
    {
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        abort_unless($studentDiscount->status === 'PENDING', 422, 'This discount has already been decided.');
        $studentDiscount->forceFill([
            'status' => $data['approve'] ? 'APPROVED' : 'REJECTED',
            'approved_by_id' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        return new ModelResource($studentDiscount);
    }

    private function feeHeadRules(?FeeHead $head = null): array
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('fee_heads', 'code')->where('tenant_id', $this->tenant())->ignore($head?->id)],
            'name_en' => ['required', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'tax_rate_id' => ['nullable', 'uuid', Rule::exists('tax_rates', 'id')->where('tenant_id', $this->tenant())],
            'is_refundable' => ['sometimes', 'boolean'],
            'is_discountable' => ['sometimes', 'boolean'],
            'gl_account' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function tenant(): ?string
    {
        return TenantContext::current()->id();
    }
}

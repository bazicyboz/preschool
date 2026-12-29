<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Academics\Models\Program;
use App\Modules\Daycare\Models\DaycarePackage;
use App\Modules\Finance\Models\ServiceFee;
use App\Modules\Finance\Models\StudentService;
use App\Modules\Finance\Models\StudentServiceBill;
use App\Modules\Finance\Services\ServiceBilling;
use App\Modules\Students\Models\Student;
use App\Modules\Transport\Models\TransportRoute;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Service fees: a monthly and/or yearly fee for each class (school fee),
 * daycare package and bus route; each child's services with what they pay
 * and any exemption; and the monthly run that bills them.
 */
class ServiceFeeController
{
    private const MONEY = 'regex:/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(private ServiceBilling $billing) {}

    /** GET /service-fees?school_id&academic_year_id */
    public function index(Request $request): JsonResponse
    {
        [$school, $year] = $this->place($request);
        $fees = ServiceFee::query()->where('school_id', $school)->where('academic_year_id', $year)->get()->keyBy(fn ($f) => $f->service.':'.$f->ref_id);
        $row = fn (string $service, string $id, array $extra) => $extra + [
            'service' => $service, 'ref_id' => $id,
            'monthly' => $fees[$service.':'.$id]->monthly ?? null, 'yearly' => $fees[$service.':'.$id]->yearly ?? null,
        ];

        return response()->json(['data' => [
            'CLASS' => Program::query()->where('is_active', true)->orderBy('sequence')->orderBy('name_en')->get()
                ->map(fn ($p) => $row('CLASS', $p->id, ['name_en' => $p->name_en, 'name_ar' => $p->name_ar]))->all(),
            'DAYCARE' => DaycarePackage::query()->where('school_id', $school)->where('is_active', true)->orderBy('sequence')->orderBy('name_en')->get()
                ->map(fn ($p) => $row('DAYCARE', $p->id, ['name_en' => $p->name_en, 'name_ar' => $p->name_ar, 'package_price' => $p->price, 'billing' => $p->billing]))->all(),
            'TRANSPORT' => TransportRoute::query()->where('school_id', $school)->where('is_active', true)->orderBy('code')->get()
                ->map(fn ($r) => $row('TRANSPORT', $r->id, ['name_en' => trim($r->code.' '.$r->name), 'name_ar' => null]))->all(),
        ]]);
    }

    /** PUT /service-fees {school_id, academic_year_id, fees: [{service, ref_id, monthly, yearly}]} */
    public function save(Request $request): JsonResponse
    {
        [$school, $year] = $this->place($request);
        $data = $request->validate([
            'fees' => ['required', 'array', 'max:500'],
            'fees.*.service' => ['required', Rule::in(ServiceFee::SERVICES)],
            'fees.*.ref_id' => ['required', 'uuid'],
            'fees.*.monthly' => ['nullable', self::MONEY],
            'fees.*.yearly' => ['nullable', self::MONEY],
        ]);
        DB::transaction(function () use ($data, $school, $year) {
            foreach ($data['fees'] as $f) {
                $this->assertRef($f['service'], $f['ref_id'], $school);
                $key = ['school_id' => $school, 'academic_year_id' => $year, 'service' => $f['service'], 'ref_id' => $f['ref_id']];
                $values = ['monthly' => ($f['monthly'] ?? '') === '' ? null : $f['monthly'], 'yearly' => ($f['yearly'] ?? '') === '' ? null : $f['yearly']];
                $fee = ServiceFee::query()->where($key)->first();
                if ($values['monthly'] === null && $values['yearly'] === null) {
                    $fee?->delete();

                    continue;
                }
                $fee ? $fee->fill($values)->save() : ServiceFee::query()->create($key + $values);
            }
        });

        return $this->index($request);
    }

    /** GET /students/{student}/services */
    public function studentServices(Student $student): JsonResponse
    {
        $this->ensureStudent($student);

        return response()->json(['data' => $this->servicesOf($student)]);
    }

    /** POST /students/{student}/services */
    public function addService(Request $request, Student $student): JsonResponse
    {
        $this->ensureStudent($student);
        $data = $request->validate($this->rules(true));
        $this->exemptionAllowed($request, $data);
        $this->assertRef($data['service'], $data['ref_id'] ?? null, $student->school_id);
        $year = $data['academic_year_id'];
        if (($data['amount'] ?? '') === '') {
            $data['amount'] = $this->listPrice($student->school_id, $year, $data['service'], $data['ref_id'] ?? null, $data['plan']);
            if ($data['amount'] === null) {
                throw ValidationException::withMessages(['amount' => ['No fee is set for this service yet. Type the amount, or set it in Fees › Service fees.']]);
            }
        }
        StudentService::query()->create($this->clean($data) + ['student_id' => $student->id]);

        return response()->json(['data' => $this->servicesOf($student)], 201);
    }

    /** PATCH /student-services/{service} */
    public function updateService(Request $request, StudentService $service): JsonResponse
    {
        $student = Student::query()->findOrFail($service->student_id);
        $this->ensureStudent($student);
        $data = $request->validate($this->rules(false));
        $this->exemptionAllowed($request, $data, $service);
        if (array_key_exists('ref_id', $data)) {
            $this->assertRef($data['service'] ?? $service->service, $data['ref_id'], $student->school_id);
        }
        $service->fill($this->clean($data))->save();

        return response()->json(['data' => $this->servicesOf($student)]);
    }

    /** DELETE /student-services/{service}: only before it was ever billed; after that, give it an end date. */
    public function removeService(StudentService $service): JsonResponse
    {
        $student = Student::query()->findOrFail($service->student_id);
        $this->ensureStudent($student);
        if (StudentServiceBill::query()->where('student_service_id', $service->id)->exists()) {
            throw ValidationException::withMessages(['service' => ['This service has been billed. Give it an end date instead.']]);
        }
        $service->delete();

        return response()->json(['data' => $this->servicesOf($student)]);
    }

    /** GET /service-billing?school_id&month: what a run would bill. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->billingInput($request);

        return response()->json(['data' => $this->billing->run($data['school_id'], $data['month'], false)]);
    }

    /** POST /service-billing {school_id, month}: issue the invoices. */
    public function bill(Request $request): JsonResponse
    {
        $data = $this->billingInput($request);

        return response()->json(['data' => $this->billing->run($data['school_id'], $data['month'], true)]);
    }

    private function billingInput(Request $request): array
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', TenantContext::current()->id())],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 403);

        return $data;
    }

    /** @return list<array> */
    private function servicesOf(Student $student): array
    {
        $rows = StudentService::query()->where('student_id', $student->id)->orderBy('service')->orderByDesc('start_date')->get();
        $names = [
            'CLASS' => Program::query()->whereIn('id', $rows->where('service', 'CLASS')->pluck('ref_id')->filter())->get(['id', 'name_en', 'name_ar'])->keyBy('id'),
            'DAYCARE' => DaycarePackage::query()->whereIn('id', $rows->where('service', 'DAYCARE')->pluck('ref_id')->filter())->get(['id', 'name_en', 'name_ar'])->keyBy('id'),
            'TRANSPORT' => TransportRoute::query()->whereIn('id', $rows->where('service', 'TRANSPORT')->pluck('ref_id')->filter())->get(['id', 'code', 'name'])->keyBy('id'),
        ];
        $billed = StudentServiceBill::query()->whereIn('student_service_id', $rows->pluck('id'))->pluck('student_service_id')->flip();
        $today = now('Asia/Dubai')->toDateString();

        return $rows->map(function ($s) use ($names, $billed, $today) {
            $ref = $s->ref_id ? ($names[$s->service][$s->ref_id] ?? null) : null;
            $off = ServiceBilling::exemptFils($s, $today);

            return $s->toArray() + [
                'ref_name_en' => $ref ? ($s->service === 'TRANSPORT' ? trim($ref->code.' '.$ref->name) : $ref->name_en) : null,
                'ref_name_ar' => $ref && $s->service !== 'TRANSPORT' ? $ref->name_ar : null,
                'exempt_now' => Money::format($off), 'pays_now' => Money::format(Money::toFils($s->amount) - $off), 'billed' => isset($billed[$s->id]),
            ];
        })->values()->all();
    }

    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'service' => [$req, Rule::in(StudentService::ENUMS['service'])],
            'ref_id' => ['nullable', 'uuid'],
            'academic_year_id' => [$req, 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', TenantContext::current()->id())],
            'plan' => [$req, Rule::in(StudentService::ENUMS['plan'])],
            'amount' => [$create ? 'nullable' : 'sometimes', self::MONEY],
            'start_date' => [$req, 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'note' => ['nullable', 'string', 'max:200'],
            'exemption' => ['sometimes', Rule::in(StudentService::ENUMS['exemption'])],
            'exemption_value' => ['nullable', 'required_if:exemption,PERCENT,FIXED', 'numeric', 'min:0', 'max:9999999999'],
            'exemption_reason' => ['nullable', 'required_if:exemption,FULL,PERCENT,FIXED', 'string', 'max:200'],
            'exemption_from' => ['nullable', 'date'],
            'exemption_to' => ['nullable', 'date', 'after_or_equal:exemption_from'],
        ];
    }

    private function clean(array $data): array
    {
        if (($data['exemption'] ?? null) === 'NONE') {
            $data = ['exemption_value' => null, 'exemption_reason' => null, 'exemption_from' => null, 'exemption_to' => null] + $data;
        }
        if (($data['exemption'] ?? null) === 'FULL') {
            $data['exemption_value'] = null;
        }
        if (($data['exemption'] ?? null) === 'PERCENT' && (float) ($data['exemption_value'] ?? 0) > 100) {
            throw ValidationException::withMessages(['exemption_value' => ['A percent exemption can be at most 100.']]);
        }

        return $data;
    }

    /** Setting or changing an exemption needs the right to grant discounts. */
    private function exemptionAllowed(Request $request, array $data, ?StudentService $current = null): void
    {
        $touches = collect(['exemption', 'exemption_value', 'exemption_reason', 'exemption_from', 'exemption_to'])
            ->contains(fn ($k) => array_key_exists($k, $data) && (string) ($data[$k] ?? '') !== (string) ($current?->{$k} instanceof \DateTimeInterface ? $current->{$k}->format('Y-m-d') : ($current?->{$k} ?? ($k === 'exemption' ? 'NONE' : ''))));
        abort_if($touches && ! $request->user()->hasPermission('finance.discount.create'), 403, 'Only staff who can grant discounts can set an exemption.');
    }

    private function listPrice(string $school, string $year, string $service, ?string $ref, string $plan): ?string
    {
        if (! $ref) {
            return null;
        }
        $fee = ServiceFee::query()->where(['school_id' => $school, 'academic_year_id' => $year, 'service' => $service, 'ref_id' => $ref])->first();
        $amount = $plan === 'MONTHLY' ? $fee?->monthly : $fee?->yearly;
        if ($amount === null && $service === 'DAYCARE' && $plan === 'MONTHLY') {
            $package = DaycarePackage::query()->find($ref);
            $amount = $package && $package->billing === 'MONTHLY' ? $package->price : null;
        }

        return $amount;
    }

    private function assertRef(string $service, ?string $ref, string $school): void
    {
        if (! $ref) {
            return;
        }
        $ok = match ($service) {
            'CLASS' => Program::query()->whereKey($ref)->exists(),
            'DAYCARE' => DaycarePackage::query()->whereKey($ref)->where('school_id', $school)->exists(),
            'TRANSPORT' => TransportRoute::query()->whereKey($ref)->where('school_id', $school)->exists(),
        };
        if (! $ok) {
            throw ValidationException::withMessages(['ref_id' => ['This class, package or route is not in this branch.']]);
        }
    }

    /** @return array{0: string, 1: string} */
    private function place(Request $request): array
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 403);

        return [$data['school_id'], $data['academic_year_id']];
    }

    private function ensureStudent(Student $student): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($student->school_id), 404);
    }
}

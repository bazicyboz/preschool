<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\PayrollLine;
use App\Modules\Accounting\Models\PayrollRun;
use App\Modules\Accounting\Models\StaffSalary;
use App\Modules\Accounting\Services\Ledger;
use App\Modules\Accounting\Services\Payroll;
use App\Modules\Staff\Models\Staff;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Setting;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Salary setup, monthly runs, payslips and the WPS bank file. */
class PayrollController
{
    private const AMOUNT = 'regex:/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(private Payroll $payroll, private Ledger $ledger, private AccountingController $books) {}

    private function school(Request $request): string
    {
        $data = $request->validate(['school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', TenantContext::current()->id())]]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 403);

        return $data['school_id'];
    }

    /** GET/PUT /payroll/settings: the employer's WPS details. */
    public function settings(): JsonResponse
    {
        $value = Setting::query()->where('key', 'payroll.wps')->whereNull('school_id')->value('value') ?? [];

        return response()->json(['data' => ['employer_id' => $value['employer_id'] ?? null, 'employer_bank_code' => $value['employer_bank_code'] ?? null, 'employer_reference' => $value['employer_reference'] ?? null]]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employer_id' => ['nullable', 'regex:/^\d{13}$/'],
            'employer_bank_code' => ['nullable', 'regex:/^\d{9}$/'],
            'employer_reference' => ['nullable', 'string', 'max:40'],
        ], ['employer_id.regex' => 'The employer ID from MOHRE has 13 digits.', 'employer_bank_code.regex' => "Your bank's WPS routing code has 9 digits."]);
        Setting::query()->updateOrCreate(['key' => 'payroll.wps', 'school_id' => null], ['value' => $data]);

        return $this->settings();
    }

    /** GET /payroll/salaries?school_id: staff with their salary and end-of-service to date. */
    public function salaries(Request $request): JsonResponse
    {
        $school = $this->school($request);
        $salaries = StaffSalary::query()->get()->keyBy('staff_id');
        $rows = Staff::query()->where('school_id', $school)->whereIn('status', ['ACTIVE', 'ON_LEAVE'])->orderBy('first_name_en')
            ->get(['id', 'employee_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'designation', 'join_date', 'status'])
            ->map(function ($s) use ($salaries) {
                $salary = $salaries->get($s->id);

                return $s->toArray() + [
                    'salary' => $salary,
                    'monthly' => $salary ? Money::format(array_sum(array_map(fn ($k) => Money::toFils((string) $salary->{$k}), ['basic', 'housing', 'transport', 'other_allowance']))) : null,
                    'end_of_service' => $salary ? Payroll::gratuity((string) $salary->basic, $s->join_date) : null,
                ];
            });

        return response()->json(['data' => $rows, 'meta' => ['monthly_total' => Money::format($rows->sum(fn ($r) => Money::toFils($r['monthly'] ?? '0'))), 'end_of_service_total' => Money::format($rows->sum(fn ($r) => Money::toFils($r['end_of_service'] ?? '0')))]]);
    }

    /** PUT /payroll/salaries/{staff} */
    public function saveSalary(Request $request, Staff $staff): JsonResponse
    {
        abort_unless(TenantContext::current()->canAccessSchool($staff->school_id), 403);
        $data = $request->validate([
            'basic' => ['required', self::AMOUNT],
            'housing' => ['nullable', self::AMOUNT],
            'transport' => ['nullable', self::AMOUNT],
            'other_allowance' => ['nullable', self::AMOUNT],
            'pay_method' => ['required', Rule::in(StaffSalary::ENUMS['pay_method'])],
            'iban' => ['nullable', 'required_if:pay_method,BANK', 'regex:/^AE\d{21}$/'],
            'bank_routing_code' => ['nullable', 'regex:/^\d{9}$/'],
            'labour_personal_no' => ['nullable', 'regex:/^\d{14}$/'],
        ], ['iban.regex' => 'A UAE IBAN is AE followed by 21 digits.', 'iban.required_if' => 'Add the IBAN for pay by bank.', 'bank_routing_code.regex' => 'The routing code has 9 digits.', 'labour_personal_no.regex' => 'The MOHRE personal number has 14 digits.']);
        foreach (['housing', 'transport', 'other_allowance'] as $k) {
            $data[$k] = $data[$k] ?? '0';
        }
        $salary = StaffSalary::query()->updateOrCreate(['staff_id' => $staff->id], $data);

        return response()->json(['data' => $salary]);
    }

    /** GET /payroll-runs?school_id */
    public function runs(Request $request): JsonResponse
    {
        $school = $this->school($request);

        return response()->json(['data' => PayrollRun::query()->where('school_id', $school)->withCount('lines')->orderByDesc('month')->get()]);
    }

    /** POST /payroll-runs {school_id, month} */
    public function store(Request $request): JsonResponse
    {
        $school = $this->school($request);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        if (PayrollRun::query()->where('school_id', $school)->where('month', $data['month'])->exists()) {
            throw ValidationException::withMessages(['month' => ['This month already has a salary run.']]);
        }
        $this->books->guardLock(Carbon::parse("{$data['month']}-01")->endOfMonth()->toDateString());
        if (! StaffSalary::query()->whereIn('staff_id', Staff::query()->where('school_id', $school)->select('id'))->exists()) {
            throw ValidationException::withMessages(['month' => ['Set up salaries first, under Salary setup.']]);
        }

        return $this->respond($this->payroll->build($school, $data['month']), 201);
    }

    public function show(PayrollRun $run): JsonResponse
    {
        return $this->respond($run);
    }

    private function respond(PayrollRun $run, int $status = 200): JsonResponse
    {
        abort_unless(TenantContext::current()->canAccessSchool($run->school_id), 403);
        $run->load(['lines.staff:id,employee_no,first_name_en,last_name_en,first_name_ar,last_name_ar,designation']);
        $salaries = StaffSalary::query()->whereIn('staff_id', $run->lines->pluck('staff_id'))->get()->keyBy('staff_id');
        $data = $run->toArray();
        $data['lines'] = $run->lines->sortBy(fn ($l) => $l->staff?->first_name_en)->values()->map(fn ($l) => $l->toArray() + ['has_iban' => (bool) $salaries->get($l->staff_id)?->iban])->all();
        $data['by_bank'] = Money::format($run->lines->where('pay_method', 'BANK')->sum(fn ($l) => Money::toFils((string) $l->net)));
        $data['in_cash'] = Money::format($run->lines->where('pay_method', 'CASH')->sum(fn ($l) => Money::toFils((string) $l->net)));

        return response()->json(['data' => $data], $status);
    }

    /** POST /payroll-runs/{run}/refresh: rebuilds a draft from the current salaries and leave, keeping typed deductions. */
    public function refresh(PayrollRun $run): JsonResponse
    {
        $this->draft($run);

        return $this->show($this->payroll->build($run->school_id, $run->month, $run));
    }

    /** PATCH /payroll-lines/{line} {advance_deduction, other_deduction, addition, unpaid_days, note} */
    public function updateLine(Request $request, PayrollLine $line): JsonResponse
    {
        $run = PayrollRun::query()->findOrFail($line->payroll_run_id);
        $this->draft($run);
        $data = $request->validate([
            'advance_deduction' => ['sometimes', self::AMOUNT],
            'other_deduction' => ['sometimes', self::AMOUNT],
            'addition' => ['sometimes', self::AMOUNT],
            'unpaid_days' => ['sometimes', 'numeric', 'min:0', 'max:31'],
            'pay_method' => ['sometimes', Rule::in(['BANK', 'CASH'])],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        $line->setRelation('run', $run);
        $this->payroll->price($line, $data)->save();
        $this->payroll->total($run);

        return $this->show($run->fresh());
    }

    public function destroy(PayrollRun $run): JsonResponse
    {
        $this->draft($run);
        $run->lines()->delete();
        $run->delete();

        return response()->json(null, 204);
    }

    /** POST /payroll-runs/{run}/approve: locks the run and books the salary cost. */
    public function approve(PayrollRun $run): JsonResponse
    {
        $this->draft($run);
        $this->books->guardLock(Carbon::parse("{$run->month}-01")->endOfMonth()->toDateString());
        $run->forceFill(['status' => 'APPROVED', 'approved_by_id' => TenantContext::current()->user()?->id, 'approved_at' => now()])->save();
        $this->ledger->sync();
        AuditLogger::write('UPDATE', 'payroll_run', $run->id, TenantContext::current()->id(), after: ['month' => $run->month, 'net_total' => $run->net_total]);

        return $this->show($run);
    }

    /** POST /payroll-runs/{run}/paid {paid_on, bank_account_id}: records that the salaries were paid. The app sends no money. */
    public function markPaid(Request $request, PayrollRun $run): JsonResponse
    {
        abort_unless(TenantContext::current()->canAccessSchool($run->school_id), 403);
        if ($run->status !== 'APPROVED') {
            throw ValidationException::withMessages(['status' => ['Approve the run before marking it paid.']]);
        }
        $data = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'bank_account_id' => ['required', 'uuid', Rule::exists('bank_accounts', 'id')->where('tenant_id', TenantContext::current()->id())],
        ]);
        $this->books->guardLock($data['paid_on']);
        $run->forceFill($data + ['status' => 'PAID'])->save();
        $this->ledger->sync();

        return $this->show($run);
    }

    private function draft(PayrollRun $run): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($run->school_id), 403);
        if ($run->status !== 'DRAFT') {
            throw ValidationException::withMessages(['status' => ['This run is approved, so it can no longer change.']]);
        }
    }

    /** GET /payroll-lines/{line}/payslip: a printable payslip. */
    public function payslip(PayrollLine $line): Response
    {
        $run = PayrollRun::query()->findOrFail($line->payroll_run_id);
        abort_unless(TenantContext::current()->canAccessSchool($run->school_id), 403);

        return response()->view('finance.payslip', [
            'line' => $line->load('staff'), 'run' => $run, 'school' => School::query()->find($run->school_id),
            'tenant' => Tenant::query()->find($run->tenant_id), 'salary' => StaffSalary::query()->where('staff_id', $line->staff_id)->first(),
        ]);
    }

    /** GET /payroll-runs/{run}/wps: the salary file (SIF) for the bank, for staff paid by bank. */
    public function wps(PayrollRun $run): Response
    {
        abort_unless(TenantContext::current()->canAccessSchool($run->school_id), 403);
        if ($run->status === 'DRAFT') {
            throw ValidationException::withMessages(['status' => ['Approve the run first.']]);
        }
        $settings = Setting::query()->where('key', 'payroll.wps')->whereNull('school_id')->value('value') ?? [];
        if (empty($settings['employer_id']) || empty($settings['employer_bank_code'])) {
            throw ValidationException::withMessages(['settings' => ['Add the employer ID and your bank routing code under WPS details first.']]);
        }
        $start = Carbon::parse("{$run->month}-01");
        $end = $start->copy()->endOfMonth();
        $salaries = StaffSalary::query()->get()->keyBy('staff_id');
        $lines = $run->lines()->with('staff:id,first_name_en,last_name_en')->where('pay_method', 'BANK')->get();
        $missing = $lines->filter(fn ($l) => ! ($s = $salaries->get($l->staff_id)) || ! $s->iban || ! $s->bank_routing_code || ! $s->labour_personal_no);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['staff' => ['Add the IBAN, routing code and MOHRE personal number for: '.$missing->map(fn ($l) => trim($l->staff?->first_name_en.' '.$l->staff?->last_name_en))->join(', ').'.']]);
        }
        $rows = [];
        $total = 0;
        foreach ($lines as $l) {
            $s = $salaries[$l->staff_id];
            $net = Money::toFils((string) $l->net);
            $variable = min($net, Money::toFils((string) $l->addition));
            $total += $net;
            $rows[] = implode(',', ['EDR', $s->labour_personal_no, $s->bank_routing_code, $s->iban, $start->toDateString(), $end->toDateString(), (int) $start->daysInMonth,
                Money::format($net - $variable), Money::format($variable), (int) round((float) $l->unpaid_days)]);
        }
        $now = now('Asia/Dubai');
        $rows[] = implode(',', ['SCR', $settings['employer_id'], $settings['employer_bank_code'], $now->toDateString(), $now->format('Hi'), $start->format('mY'), count($lines), Money::format($total), 'AED', preg_replace('/[^\w\- ]/', '', (string) ($settings['employer_reference'] ?? ''))]);
        $name = $settings['employer_id'].$now->format('ymdHis').'.SIF';
        AuditLogger::write('EXPORT', 'payroll_run', $run->id, TenantContext::current()->id(), after: ['file' => 'wps', 'month' => $run->month, 'staff' => count($lines)]);

        return response(implode("\r\n", $rows)."\r\n", 200, ['Content-Type' => 'text/plain', 'Content-Disposition' => "attachment; filename=\"{$name}\""]);
    }
}

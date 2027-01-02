<?php

namespace App\Modules\Daycare\Services;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Daycare\Models\DaycareEnrolment;
use App\Modules\Daycare\Models\DaycareInvoice;
use App\Modules\Daycare\Models\DaycarePackage;
use App\Modules\Daycare\Models\DaycareSetting;
use App\Modules\Daycare\Models\DaycareVisit;
use App\Modules\Facility\Models\Room;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\StudentService;
use App\Modules\Finance\Models\TaxRate;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Support\Money\Money;
use App\Support\Numbering\NumberSequence;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Daycare enrolment: places a child in a room on the package's weekdays
 * without going over the room's capacity, bills the registration fee,
 * deposit and first month at once, then a monthly invoice with late
 * pick-ups and extra days taken from the sign-out times.
 */
class DaycareService
{
    public const TZ = 'Asia/Dubai';

    public function __construct(
        private InvoiceService $invoices,
        private PaymentService $payments,
        private AdmissionService $admissions,
        private NumberSequence $numbers,
    ) {}

    public function settings(string $schoolId): DaycareSetting
    {
        return DaycareSetting::query()->firstOrCreate(['school_id' => $schoolId]);
    }

    /** Weekdays (1 = Monday) a package covers, checking a part-week choice. */
    public function weekdays(DaycarePackage $package, array $chosen): array
    {
        if ($package->billing !== 'MONTHLY') {
            return [];
        }
        if (($package->days_per_week ?? 5) >= 5) {
            return [1, 2, 3, 4, 5];
        }
        $days = array_values(array_unique(array_map('intval', $chosen)));
        sort($days);
        if (count($days) !== $package->days_per_week || array_diff($days, [1, 2, 3, 4, 5])) {
            throw ValidationException::withMessages(['weekdays' => [__('messages.daycare_days', ['n' => $package->days_per_week])]]);
        }

        return $days;
    }

    /**
     * Children booked in a room on each weekday: the room's class all week,
     * plus daycare children on their own days.
     *
     * @return array{capacity: ?int, taken: array<int,int>}
     */
    public function occupancy(Room $room, ?string $onDate = null): array
    {
        $today = $onDate ?? CarbonImmutable::now(self::TZ)->toDateString();
        $daycare = DaycareEnrolment::query()->where('room_id', $room->id)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))->get(['student_id', 'weekdays']);
        $inDaycare = $daycare->pluck('student_id')->all();
        $section = $room->class_section_id ? ClassSection::query()->find($room->class_section_id) : null;
        $classOnly = $section ? Enrollment::query()->where('class_section_id', $section->id)->where('status', 'ACTIVE')->whereNotIn('student_id', $inDaycare)->count() : 0;
        $taken = [];
        foreach ([1, 2, 3, 4, 5] as $d) {
            $taken[$d] = $classOnly + $daycare->filter(fn ($e) => in_array($d, $e->weekdays ?? [], true))->count();
        }

        return ['capacity' => $room->capacity ?? $section?->capacity, 'taken' => $taken];
    }

    /** Fee heads the daycare invoices use, made the first time they are needed. */
    public function feeHead(string $code): FeeHead
    {
        $standard = TaxRate::query()->where('code', 'SR')->where('is_active', true)->first();
        [$en, $ar, $tax, $refundable, $discountable] = match ($code) {
            'DAYCARE' => ['Daycare', 'الرعاية النهارية', $standard, false, true],
            'DAYCARE_EXTRA' => ['Daycare extras', 'إضافات الرعاية النهارية', $standard, false, false],
            'DEPOSIT' => ['Security deposit', 'تأمين مسترد', null, true, false],
            'REGISTRATION' => ['Registration', 'رسوم التسجيل', $standard, false, false],
        };

        return FeeHead::query()->firstOrCreate(['code' => $code], ['name_en' => $en, 'name_ar' => $ar, 'tax_rate_id' => $tax?->id, 'is_refundable' => $refundable, 'is_discountable' => $discountable]);
    }

    /**
     * The package fee for one month, shared by the days the child is booked.
     *
     * @return array{fils: int, days: int, of: int}
     */
    public function monthFee(DaycarePackage $package, array $weekdays, CarbonImmutable $month, CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $count = fn (CarbonImmutable $a, CarbonImmutable $b) => $a->gt($b) ? 0 : collect(CarbonPeriod::create($a, $b))->filter(fn ($d) => in_array($d->dayOfWeekIso, $weekdays, true))->count();
        $of = $count($start, $end);
        $days = $count($from->gt($start) ? $from : $start, $to && $to->lt($end) ? $to : $end);
        $price = Money::toFils($package->price);

        return ['fils' => $of === 0 ? 0 : ($days === $of ? $price : (int) round($price * $days / $of)), 'days' => $days, 'of' => $of];
    }

    /** Invoice lines for a new enrolment, before anything is saved. */
    public function enrolmentLines(DaycarePackage $package, array $weekdays, string $startDate, bool $registration, bool $deposit, bool $firstMonth = true): array
    {
        $settings = $this->settings($package->school_id);
        $lines = [];
        if ($registration && Money::toFils($settings->registration_fee) > 0) {
            $lines[] = ['fee_head_id' => $this->feeHead('REGISTRATION')->id, 'description' => 'Registration fee', 'unit_amount' => $settings->registration_fee];
        }
        if ($deposit && Money::toFils($settings->deposit) > 0) {
            $lines[] = ['fee_head_id' => $this->feeHead('DEPOSIT')->id, 'description' => 'Security deposit', 'unit_amount' => $settings->deposit];
        }
        if ($package->billing === 'MONTHLY' && $firstMonth) {
            $start = CarbonImmutable::parse($startDate);
            $fee = $this->monthFee($package, $weekdays, $start, $start, null);
            if ($fee['fils'] > 0) {
                $lines[] = ['fee_head_id' => $this->feeHead('DAYCARE')->id, 'description' => $this->monthLabel($package, $start, $fee), 'unit_amount' => Money::format($fee['fils'])];
            }
        }

        return $lines;
    }

    /** Preview of lines with VAT, as the invoice will show them. */
    public function preview(array $lines): array
    {
        $rows = [];
        $total = 0;
        foreach ($lines as $line) {
            $head = FeeHead::query()->find($line['fee_head_id']);
            $rate = $head?->tax_rate_id ? TaxRate::query()->find($head->tax_rate_id) : null;
            $net = Money::toFils($line['unit_amount']) * (float) ($line['quantity'] ?? 1);
            $tax = $rate ? Money::percentOf((int) round($net), $rate->rate) : 0;
            $rows[] = ['description' => $line['description'], 'fee_head' => $head?->name_en, 'net' => Money::format((int) round($net)), 'tax_percent' => $rate?->rate ?? '0.00', 'tax' => Money::format($tax), 'total' => Money::format((int) round($net) + $tax)];
            $total += (int) round($net) + $tax;
        }

        return ['lines' => $rows, 'total' => Money::format($total)];
    }

    /**
     * Enrol a child: an accepted application, a current student or a new child.
     *
     * @return array{enrolment: DaycareEnrolment, invoice: ?Invoice, payment: mixed}
     */
    public function enrol(array $data, bool $canTakePayment): array
    {
        return DB::transaction(function () use ($data, $canTakePayment) {
            $package = DaycarePackage::query()->findOrFail($data['package_id']);
            $room = Room::query()->whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            if ($room->school_id !== $package->school_id || ! $package->is_active || ! $room->is_active) {
                throw ValidationException::withMessages(['room_id' => [__('messages.daycare_room_school')]]);
            }
            $weekdays = $this->weekdays($package, $data['weekdays'] ?? []);
            $this->ensurePlaces($room, $weekdays, $data['start_date']);
            $section = $room->class_section_id ? ClassSection::query()->find($room->class_section_id) : null;

            $student = match ($data['source']) {
                'STUDENT' => $this->currentStudent($data['student_id'], $room),
                'APPLICATION' => $this->fromApplication($data, $section),
                'NEW' => $this->newChild($data['child'], $room->school_id, $data['start_date']),
            };
            if (DaycareEnrolment::query()->where('student_id', $student->id)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $data['start_date']))->exists()) {
                throw ValidationException::withMessages(['student_id' => [__('messages.daycare_already')]]);
            }
            if ($section && $data['source'] !== 'APPLICATION' && ! Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $section->academic_year_id)->where('status', 'ACTIVE')->exists()) {
                // So the child is on the room's register and can be signed in and out.
                ClassSection::assertHasPlace($section->id, 'room_id');
                Enrollment::query()->create(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'class_section_id' => $section->id, 'start_date' => $data['start_date'], 'status' => 'ACTIVE']);
            }

            $fee = $this->unplacedFee($student->id, $data['start_date']);
            $enrolment = DaycareEnrolment::query()->create([
                'school_id' => $room->school_id, 'student_id' => $student->id, 'package_id' => $package->id, 'room_id' => $room->id,
                'application_id' => $this->applicationFor($data, $student),
                'student_service_id' => $fee?->id, 'with_class' => $this->hasOwnClass($student->id, $room),
                'weekdays' => $weekdays, 'drop_off' => $data['drop_off'] ?? $package->start_time, 'pick_up' => $data['pick_up'] ?? $package->end_time,
                'start_date' => $data['start_date'], 'status' => 'ACTIVE', 'created_by_id' => TenantContext::current()->user()?->id,
            ]);

            $lines = $this->enrolmentLines($package, $weekdays, $data['start_date'], (bool) ($data['charge_registration'] ?? true), (bool) ($data['charge_deposit'] ?? true), ! $fee);
            if ($fee) {
                $fee->forceFill(['ref_id' => $package->id])->save();
            }
            $invoice = null;
            $payment = null;
            if ($lines) {
                $invoice = $this->issue($student, $lines, 'Daycare enrolment', CarbonImmutable::now(self::TZ));
                $monthly = $package->billing === 'MONTHLY';
                DaycareInvoice::query()->create(['enrolment_id' => $enrolment->id, 'kind' => 'ENROLMENT', 'invoice_id' => $invoice->id, 'period' => $monthly ? substr($data['start_date'], 0, 7) : null]);
                if (! empty($data['payment']) && $canTakePayment) {
                    $amount = min(Money::toFils($data['payment']['amount']), Money::toFils($invoice->balance_due));
                    if ($amount > 0) {
                        $payment = $this->payments->record(array_filter([
                            'school_id' => $student->school_id, 'family_id' => $student->family_id, 'payer_guardian_id' => $invoice->bill_to_guardian_id,
                            'amount' => Money::format($amount), 'method' => $data['payment']['method'], 'reference' => $data['payment']['reference'] ?? null,
                            'cheque_date' => $data['payment']['cheque_date'] ?? null,
                        ], fn ($v) => $v !== null), [['invoice_id' => $invoice->id, 'amount' => Money::format($amount)]]);
                    }
                }
            }

            return ['enrolment' => $enrolment, 'invoice' => $invoice?->fresh(), 'payment' => $payment];
        });
    }

    /** A drop-in day or hourly visit, invoiced when it is booked. */
    public function visit(DaycareEnrolment $enrolment, string $date, ?float $hours): DaycareVisit
    {
        $package = DaycarePackage::query()->findOrFail($enrolment->package_id);
        if ($package->billing === 'MONTHLY') {
            throw ValidationException::withMessages(['date' => [__('messages.daycare_not_visits')]]);
        }
        if ($package->billing === 'PER_HOUR' && (! $hours || $hours < ($package->min_hours ?? 1))) {
            throw ValidationException::withMessages(['hours' => [__('messages.daycare_min_hours', ['n' => $package->min_hours ?? 1])]]);
        }
        $day = CarbonImmutable::parse($date);
        if ($day->dayOfWeekIso > 5 || $day->lt($enrolment->start_date) || ($enrolment->end_date && $day->gt($enrolment->end_date))) {
            throw ValidationException::withMessages(['date' => [__('messages.daycare_visit_date')]]);
        }

        return DB::transaction(function () use ($enrolment, $package, $day, $hours) {
            $room = Room::query()->whereKey($enrolment->room_id)->lockForUpdate()->firstOrFail();
            $occupancy = $this->occupancy($room, $day->toDateString());
            $visits = DaycareVisit::query()->whereDate('date', $day)->whereHas('enrolment', fn ($q) => $q->where('room_id', $room->id))->count();
            if ($occupancy['capacity'] !== null && $occupancy['taken'][$day->dayOfWeekIso] + $visits >= $occupancy['capacity']) {
                throw ValidationException::withMessages(['date' => [__('messages.daycare_room_full', ['day' => $day->format('D j M')])]]);
            }
            if (DaycareVisit::query()->where('enrolment_id', $enrolment->id)->whereDate('date', $day)->exists()) {
                throw ValidationException::withMessages(['date' => [__('messages.daycare_visit_booked')]]);
            }
            $student = Student::query()->findOrFail($enrolment->student_id);
            $line = ['fee_head_id' => $this->feeHead('DAYCARE')->id, 'description' => $package->name_en.', '.$day->format('j M Y'), 'unit_amount' => $package->price, 'quantity' => $package->billing === 'PER_HOUR' ? (string) $hours : '1'];
            $invoice = $this->issue($student, [$line], 'Daycare visit '.$day->toDateString(), CarbonImmutable::now(self::TZ));
            $visit = DaycareVisit::query()->create(['enrolment_id' => $enrolment->id, 'date' => $day->toDateString(), 'hours' => $hours, 'invoice_id' => $invoice->id]);
            DaycareInvoice::query()->create(['enrolment_id' => $enrolment->id, 'kind' => 'VISIT', 'invoice_id' => $invoice->id]);

            return $visit;
        });
    }

    /**
     * Monthly invoices for one month: the package fee for that month, plus
     * late pick-ups and extra days from the month before.
     *
     * @return array{created: int, skipped: int, total: string}
     */
    public function billMonth(string $period, ?string $schoolId = null): array
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $period, self::TZ);
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $enrolments = DaycareEnrolment::query()
            ->when($schoolId, fn ($q, $s) => $q->where('school_id', $s))
            ->whereDate('start_date', '<=', $end)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start))
            ->whereHas('package', fn ($q) => $q->where('billing', 'MONTHLY'))
            ->get();
        $summary = ['created' => 0, 'skipped' => 0, 'total' => 0];
        foreach ($enrolments as $enrolment) {
            if (! TenantContext::current()->canAccessSchool($enrolment->school_id) || DaycareInvoice::query()->where('enrolment_id', $enrolment->id)->where('period', $period)->exists()) {
                $summary['skipped']++;

                continue;
            }
            $package = DaycarePackage::query()->find($enrolment->package_id);
            $fee = $this->monthFee($package, $enrolment->weekdays, $month, CarbonImmutable::parse($enrolment->start_date), $enrolment->end_date ? CarbonImmutable::parse($enrolment->end_date) : null);
            $lines = [];
            // A place that carries the child's own daycare fee is billed with their other fees.
            if ($fee['fils'] > 0 && ! $enrolment->student_service_id) {
                $lines[] = ['fee_head_id' => $this->feeHead('DAYCARE')->id, 'description' => $this->monthLabel($package, $month, $fee), 'unit_amount' => Money::format($fee['fils'])];
            }
            $lines = [...$lines, ...$this->extras($enrolment, $package, $month->subMonthNoOverflow())];
            if (! $lines) {
                $summary['skipped']++;

                continue;
            }
            $student = Student::query()->find($enrolment->student_id);
            $issue = CarbonImmutable::now(self::TZ)->gt($start) ? CarbonImmutable::now(self::TZ) : $start;
            DB::transaction(function () use ($student, $lines, $month, $issue, $enrolment, $period, &$summary) {
                $invoice = $this->issue($student, $lines, 'Daycare '.$month->format('M Y'), $issue);
                DaycareInvoice::query()->create(['enrolment_id' => $enrolment->id, 'kind' => 'MONTHLY', 'period' => $period, 'invoice_id' => $invoice->id]);
                $summary['created']++;
                $summary['total'] += Money::toFils($invoice->total);
            });
        }
        $summary['total'] = Money::format($summary['total']);

        return $summary;
    }

    /** Late pick-ups and extra days in one month, from the sign-out times. */
    public function extras(DaycareEnrolment $enrolment, DaycarePackage $package, CarbonImmutable $month): array
    {
        $settings = $this->settings($enrolment->school_id);
        $from = max($month->startOfMonth()->toDateString(), CarbonImmutable::parse($enrolment->start_date)->toDateString());
        $to = $month->endOfMonth()->toDateString();
        if ($enrolment->end_date && $enrolment->end_date->toDateString() < $to) {
            $to = $enrolment->end_date->toDateString();
        }
        if ($from > $to) {
            return [];
        }
        $days = StudentAttendance::query()->where('student_id', $enrolment->student_id)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->whereIn('status', ['PRESENT', 'LATE', 'HALF_DAY'])->get(['date', 'check_out_at']);
        $pickUp = substr((string) ($enrolment->pick_up ?? $package->end_time), 0, 5);
        $lateFee = Money::toFils($settings->late_pickup_fee);
        $blocks = 0;
        $lateDays = 0;
        $extraDays = 0;
        foreach ($days as $day) {
            $date = CarbonImmutable::parse($day->date)->toDateString();
            // A child with a class of their own comes to school on other days too.
            if (! $enrolment->with_class && ! in_array(CarbonImmutable::parse($date)->dayOfWeekIso, $enrolment->weekdays, true)) {
                $extraDays++;
            }
            if ($day->check_out_at && $lateFee > 0) {
                $out = CarbonImmutable::parse($day->check_out_at)->setTimezone(self::TZ);
                $due = CarbonImmutable::parse($date.' '.$pickUp, self::TZ);
                $late = (int) floor($due->diffInMinutes($out, false));
                if ($late > $settings->late_pickup_grace_minutes) {
                    $blocks += (int) ceil($late / max(1, $settings->late_pickup_block_minutes));
                    $lateDays++;
                }
            }
        }
        $lines = [];
        $head = $this->feeHead('DAYCARE_EXTRA')->id;
        if ($blocks > 0) {
            $lines[] = ['fee_head_id' => $head, 'description' => "Late pick-up, {$month->format('M Y')} ({$lateDays} days, {$blocks} x {$settings->late_pickup_block_minutes} min)", 'unit_amount' => $settings->late_pickup_fee, 'quantity' => (string) $blocks];
        }
        if ($extraDays > 0 && Money::toFils($settings->extra_day_fee) > 0) {
            $lines[] = ['fee_head_id' => $head, 'description' => "Extra days, {$month->format('M Y')}", 'unit_amount' => $settings->extra_day_fee, 'quantity' => (string) $extraDays];
        }

        return $lines;
    }

    public function ensurePlaces(Room $room, array $weekdays, string $from): void
    {
        $o = $this->occupancy($room, $from);
        if ($o['capacity'] === null) {
            return;
        }
        $full = array_filter($weekdays, fn ($d) => $o['taken'][$d] >= $o['capacity']);
        if ($full) {
            $names = implode(', ', array_map(fn ($d) => CarbonImmutable::now()->startOfWeek()->addDays($d - 1)->format('l'), $full));
            throw ValidationException::withMessages(['room_id' => [__('messages.daycare_room_full', ['day' => $names])]]);
        }
    }

    private function issue(Student $student, array $lines, string $label, CarbonImmutable $issueDate): Invoice
    {
        $settings = $this->settings($student->school_id);
        $year = AcademicYear::query()->where('is_current', true)->value('id');

        return $this->invoices->create([
            'school_id' => $student->school_id, 'student_id' => $student->id, 'family_id' => $student->family_id,
            'bill_to_guardian_id' => StudentGuardian::query()->where('student_id', $student->id)->orderByDesc('is_billing_contact')->orderByDesc('is_primary')->value('guardian_id'),
            'academic_year_id' => $year, 'installment_label' => $label,
            'issue_date' => $issueDate->toDateString(), 'due_date' => $issueDate->addDays($settings->invoice_due_days)->toDateString(),
        ], $lines, true);
    }

    private function monthLabel(DaycarePackage $package, CarbonImmutable $month, array $fee): string
    {
        $label = $package->name_en.', '.$month->format('F Y');

        return $fee['days'] === $fee['of'] ? $label : "{$label} ({$fee['days']} of {$fee['of']} days)";
    }

    /**
     * Children with a daycare fee on their Fees tab but no daycare place yet,
     * for the Give daycare places step.
     */
    public function unplaced(string $schoolId): array
    {
        $today = CarbonImmutable::now(self::TZ)->toDateString();
        $services = StudentService::query()->where('service', 'DAYCARE')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            ->whereHas('student', fn ($q) => $q->where('school_id', $schoolId)->where('status', 'ACTIVE'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('daycare_enrolments')->whereColumn('daycare_enrolments.student_service_id', 'student_services.id')->where('daycare_enrolments.status', 'ACTIVE'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('daycare_enrolments')->whereColumn('daycare_enrolments.student_id', 'student_services.student_id')->where('daycare_enrolments.status', 'ACTIVE'))
            ->with(['student:id,student_no,first_name_en,last_name_en,first_name_ar,last_name_ar', 'student.activeEnrollment.classSection:id,name'])
            ->orderBy('start_date')->get();

        return $services->map(fn (StudentService $s) => [
            'student_service_id' => $s->id,
            'student' => $s->student->only(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar']),
            'class' => $s->student->activeEnrollment?->classSection?->name,
            'plan' => $s->plan, 'amount' => $s->amount, 'start_date' => $s->start_date?->toDateString(),
        ])->values()->all();
    }

    /**
     * Give daycare places to children who already pay a daycare fee. No
     * invoice is raised: their own fee stays as it is and is billed with their
     * other fees.
     *
     * @param  array<int, array{student_service_id: string, package_id: string, room_id: string, weekdays?: array<int, int>, start_date?: string|null}>  $items
     */
    public function place(array $items): array
    {
        return DB::transaction(function () use ($items) {
            $made = [];
            foreach ($items as $i => $item) {
                $fee = StudentService::query()->whereKey($item['student_service_id'])->where('service', 'DAYCARE')->lockForUpdate()->first();
                $student = $fee ? Student::query()->forAllowedSchools()->whereKey($fee->student_id)->where('status', 'ACTIVE')->first() : null;
                if (! $student) {
                    throw ValidationException::withMessages(["items.$i.student_service_id" => [__('messages.daycare_no_fee')]]);
                }
                if (DaycareEnrolment::query()->where('student_id', $student->id)->where('status', 'ACTIVE')->exists()) {
                    throw ValidationException::withMessages(["items.$i.student_service_id" => [__('messages.daycare_already')]]);
                }
                $package = DaycarePackage::query()->findOrFail($item['package_id']);
                $room = Room::query()->whereKey($item['room_id'])->lockForUpdate()->firstOrFail();
                if ($room->school_id !== $student->school_id || $package->school_id !== $student->school_id || ! $package->is_active || ! $room->is_active) {
                    throw ValidationException::withMessages(["items.$i.room_id" => [__('messages.daycare_room_school')]]);
                }
                $weekdays = $this->weekdays($package, $item['weekdays'] ?? []);
                $today = CarbonImmutable::now(self::TZ)->toDateString();
                $start = $item['start_date'] ?? max($today, $fee->start_date?->toDateString() ?? $today);
                $this->ensurePlaces($room, $weekdays, $start);
                $made[] = DaycareEnrolment::query()->create([
                    'school_id' => $student->school_id, 'student_id' => $student->id, 'package_id' => $package->id, 'room_id' => $room->id,
                    'student_service_id' => $fee->id, 'with_class' => $this->hasOwnClass($student->id, $room),
                    'weekdays' => $weekdays, 'drop_off' => $package->start_time, 'pick_up' => $package->end_time,
                    'start_date' => $start, 'status' => 'ACTIVE', 'created_by_id' => TenantContext::current()->user()?->id,
                ]);
                $fee->forceFill(['ref_id' => $package->id])->save();
            }

            return $made;
        });
    }

    /**
     * Today's daycare register: every child whose place covers today, with the
     * class they come from and their sign-in and sign-out.
     */
    public function today(string $schoolId, ?string $date = null): array
    {
        $day = CarbonImmutable::parse($date ?? CarbonImmutable::now(self::TZ)->toDateString(), self::TZ);
        $places = DaycareEnrolment::query()->where('school_id', $schoolId)->where('status', 'ACTIVE')
            ->whereDate('start_date', '<=', $day)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $day))
            ->with(['package:id,name_en,name_ar,billing,start_time,end_time', 'room:id,name_en,name_ar', 'student:id,student_no,first_name_en,last_name_en,first_name_ar,last_name_ar', 'student.activeEnrollment.classSection:id,name'])
            ->get();
        $visits = DaycareVisit::query()->whereIn('enrolment_id', $places->pluck('id'))->whereDate('date', $day)->pluck('enrolment_id')->all();
        $places = $places->filter(fn (DaycareEnrolment $e) => $e->package?->billing === 'MONTHLY'
            ? in_array($day->dayOfWeekIso, $e->weekdays ?? [], true)
            : in_array($e->id, $visits, true))->values();
        $marks = StudentAttendance::query()->whereIn('student_id', $places->pluck('student_id'))->whereDate('date', $day)->get()->keyBy('student_id');

        return $places->map(function (DaycareEnrolment $e) use ($marks) {
            $mark = $marks->get($e->student_id);

            return [
                'enrolment_id' => $e->id,
                'student' => $e->student?->only(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar']),
                'class' => $e->with_class ? $e->student?->activeEnrollment?->classSection?->name : null,
                'package' => $e->package?->only(['id', 'name_en', 'name_ar']),
                'room' => $e->room?->only(['id', 'name_en', 'name_ar']),
                'drop_off' => $e->drop_off, 'pick_up' => $e->pick_up,
                'status' => $mark?->status,
                'check_in_at' => $mark?->check_in_at?->toIso8601String(),
                'check_out_at' => $mark?->check_out_at?->toIso8601String(),
                'picked_up_by' => $mark?->picked_up_by,
            ];
        })->sortBy(fn ($r) => ($r['student']['first_name_en'] ?? '').' '.($r['student']['last_name_en'] ?? ''))->values()->all();
    }

    /** The child's daycare fee that no place carries yet. */
    private function unplacedFee(string $studentId, string $from): ?StudentService
    {
        return StudentService::query()->where('student_id', $studentId)->where('service', 'DAYCARE')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('daycare_enrolments')->whereColumn('daycare_enrolments.student_service_id', 'student_services.id')->where('daycare_enrolments.status', 'ACTIVE'))
            ->orderBy('start_date')->first();
    }

    /** Whether the child is in a class of their own, not only the daycare room's class. */
    private function hasOwnClass(string $studentId, Room $room): bool
    {
        return Enrollment::query()->where('student_id', $studentId)->where('status', 'ACTIVE')
            ->when($room->class_section_id, fn ($q, $id) => $q->where('class_section_id', '!=', $id))->exists();
    }

    private function currentStudent(string $id, Room $room): Student
    {
        $student = Student::query()->forAllowedSchools()->whereKey($id)->where('status', 'ACTIVE')->first();
        if (! $student || $student->school_id !== $room->school_id) {
            throw ValidationException::withMessages(['student_id' => [__('messages.daycare_room_school')]]);
        }

        return $student;
    }

    /** The application this daycare place comes from: the one enrolled now, or, for a child it already enrolled, that one. */
    private function applicationFor(array $data, Student $student): ?string
    {
        if ($data['source'] === 'APPLICATION') {
            return $data['application_id'];
        }
        if ($data['source'] === 'STUDENT' && ! empty($data['application_id'])) {
            return AdmissionApplication::query()->whereKey($data['application_id'])->where('student_id', $student->id)->value('id');
        }

        return null;
    }

    private function fromApplication(array $data, ?ClassSection $section): Student
    {
        $application = AdmissionApplication::query()->findOrFail($data['application_id']);
        if (! $section) {
            throw ValidationException::withMessages(['room_id' => [__('messages.daycare_room_class')]]);
        }

        $student = $this->admissions->enroll($application, $section, array_filter(['start_date' => $data['start_date'], 'guardian' => $data['guardian'] ?? null]));
        $application->forceFill(['enrol_route' => 'DAYCARE', 'enrol_services' => $application->enrol_services ?: ['DAYCARE']])->save();

        return $student;
    }

    private function newChild(array $c, string $schoolId, string $start): Student
    {
        $phone = PhoneNumber::normalize($c['parent_phone']);
        $guardian = Guardian::query()->where('phone', $phone)->first();
        $family = $guardian ? Family::query()->findOrFail($guardian->family_id)
            : Family::query()->create(['family_no' => $this->numbers->next('family'), 'name' => trim(($c['last_name_en'] ?? '') ?: $c['first_name_en']).' family']);
        if (! $guardian) {
            $parts = preg_split('/\s+/u', trim($c['parent_name']), 2);
            $guardian = Guardian::query()->create(['family_id' => $family->id, 'first_name_en' => $parts[0], 'last_name_en' => $parts[1] ?? null, 'phone' => $phone, 'email' => $c['parent_email'] ?? null, 'preferred_locale' => 'en']);
        }
        $student = Student::query()->create(array_filter([
            'school_id' => $schoolId, 'family_id' => $family->id, 'student_no' => $this->numbers->next('student'),
            'first_name_en' => $c['first_name_en'], 'last_name_en' => $c['last_name_en'] ?? null, 'first_name_ar' => $c['first_name_ar'] ?? null,
            'date_of_birth' => $c['date_of_birth'], 'gender' => $c['gender'], 'admission_date' => $start, 'status' => 'ACTIVE',
        ], fn ($v) => $v !== null));
        StudentGuardian::query()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id, 'relation' => $c['parent_relation'] ?? 'GUARDIAN', 'is_primary' => true, 'is_billing_contact' => true, 'can_pickup' => true, 'has_custody' => true, 'receives_notices' => true]);

        return $student;
    }
}

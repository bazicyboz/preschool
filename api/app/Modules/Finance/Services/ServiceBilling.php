<?php

namespace App\Modules\Finance\Services;

use App\Modules\Daycare\Models\DaycareEnrolment;
use App\Modules\Daycare\Services\DaycareService;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\StudentService;
use App\Modules\Finance\Models\StudentServiceBill;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Bills each child's services for a month: monthly services every month,
 * yearly ones once per school year. An exemption is shown as a discount on
 * the line; a fully exempt line raises no invoice. Daycare already billed
 * through a daycare enrolment is left to the daycare run.
 */
class ServiceBilling
{
    public const LABELS = ['CLASS' => 'School fee', 'DAYCARE' => 'Daycare', 'TRANSPORT' => 'Transportation'];

    public function __construct(private InvoiceService $invoices, private DaycareService $daycare) {}

    /** Fils taken off one bill of this service by its exemption, on the given day. */
    public static function exemptFils(StudentService $s, string $day): int
    {
        $amount = Money::toFils($s->amount);
        if ($s->exemption === 'NONE' || ($s->exemption_from && $s->exemption_from->toDateString() > $day) || ($s->exemption_to && $s->exemption_to->toDateString() < $day)) {
            return 0;
        }

        return match ($s->exemption) {
            'FULL' => $amount,
            'PERCENT' => min($amount, Money::percentOf($amount, (string) $s->exemption_value)),
            'FIXED' => min($amount, Money::toFils($s->exemption_value)),
            default => 0,
        };
    }

    public function feeHead(string $service): FeeHead
    {
        if ($service === 'DAYCARE') {
            return $this->daycare->feeHead('DAYCARE');
        }
        [$code, $en, $ar] = $service === 'CLASS' ? ['TUITION', 'School fee', 'الرسوم الدراسية'] : ['TRANSPORT', 'Transportation', 'المواصلات'];

        return FeeHead::query()->firstOrCreate(['code' => $code], ['name_en' => $en, 'name_ar' => $ar, 'is_refundable' => false, 'is_discountable' => true]);
    }

    /**
     * What a run for this month would bill, or bills it.
     *
     * @return array{students: int, invoices: int, lines: int, exempt: int, total: string, already: int}
     */
    public function run(string $schoolId, string $month, bool $save): array
    {
        $start = CarbonImmutable::parse($month.'-01');
        $end = $start->endOfMonth();
        $years = AcademicYear::query()->get(['id', 'start_date'])->keyBy('id');
        $services = StudentService::query()
            ->whereIn('student_id', Student::query()->where('school_id', $schoolId)->where('status', 'ACTIVE')->select('id'))
            ->where('start_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start->toDateString()))
            ->orderBy('student_id')->orderBy('service')->get();
        $inDaycare = DaycareEnrolment::query()->whereIn('student_id', $services->where('service', 'DAYCARE')->pluck('student_id'))
            ->where('start_date', '<=', $end->toDateString())->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start->toDateString()))
            ->pluck('student_id')->flip();

        $summary = ['students' => 0, 'invoices' => 0, 'lines' => 0, 'exempt' => 0, 'total' => 0, 'already' => 0];
        $byStudent = [];
        foreach ($services as $s) {
            if ($s->service === 'DAYCARE' && isset($inDaycare[$s->student_id])) {
                continue;
            }
            $yearStart = $years[$s->academic_year_id]->start_date ?? null;
            $period = $s->plan === 'MONTHLY' ? $start->format('Y-m') : 'Y'.($yearStart ? CarbonImmutable::parse($yearStart)->format('Y') : $start->format('Y'));
            if (StudentServiceBill::query()->where('student_service_id', $s->id)->where('period', $period)->exists()) {
                $summary['already']++;

                continue;
            }
            $amount = Money::toFils($s->amount);
            $off = self::exemptFils($s, $end->toDateString());
            $byStudent[$s->student_id][] = compact('s', 'period', 'amount', 'off');
        }

        foreach ($byStudent as $studentId => $items) {
            $summary['students']++;
            $lines = [];
            foreach ($items as $i) {
                $summary['lines']++;
                if ($i['off'] >= $i['amount']) {
                    $summary['exempt']++;

                    continue;
                }
                $label = self::LABELS[$i['s']->service].($i['s']->plan === 'MONTHLY' ? ', '.$start->format('F Y') : ', school year');
                $lines[] = ['fee_head_id' => $this->feeHead($i['s']->service)->id, 'description' => $i['off'] > 0 ? $label.' (exemption)' : $label,
                    'unit_amount' => Money::format($i['amount']), 'discount_amount' => Money::format($i['off'])];
                $summary['total'] += $i['amount'] - $i['off'];
            }
            if ($lines) {
                $summary['invoices']++;
            }
            if (! $save) {
                continue;
            }
            DB::transaction(function () use ($studentId, $items, $lines, $start) {
                $invoice = null;
                if ($lines) {
                    $student = Student::query()->findOrFail($studentId);
                    $due = $this->daycare->settings($student->school_id)->invoice_due_days ?? 7;
                    $invoice = $this->invoices->create([
                        'school_id' => $student->school_id, 'student_id' => $student->id, 'family_id' => $student->family_id,
                        'bill_to_guardian_id' => StudentGuardian::query()->where('student_id', $student->id)->orderByDesc('is_billing_contact')->orderByDesc('is_primary')->value('guardian_id'),
                        'academic_year_id' => $items[0]['s']->academic_year_id, 'installment_label' => 'Fees, '.$start->format('F Y'),
                        'issue_date' => $start->toDateString(), 'due_date' => $start->addDays((int) $due)->toDateString(),
                    ], $lines, true);
                }
                foreach ($items as $i) {
                    StudentServiceBill::query()->create(['student_service_id' => $i['s']->id, 'period' => $i['period'], 'invoice_id' => $invoice?->id]);
                }
            });
        }
        if ($save) {
            AuditLogger::write('CREATE', 'service_billing', null, TenantContext::current()->id(), after: ['school_id' => $schoolId, 'month' => $month, ...$summary, 'total' => Money::format($summary['total'])]);
        }
        $summary['total'] = Money::format($summary['total']);

        return $summary;
    }
}

<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\PayrollLine;
use App\Modules\Accounting\Models\PayrollRun;
use App\Modules\Accounting\Models\StaffSalary;
use App\Modules\Staff\Models\LeaveRequest;
use App\Modules\Staff\Models\Staff;
use App\Support\Money\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Monthly salary runs. Pay for a day is the monthly total divided by 30;
 * staff who joined or left during the month are paid for the days they
 * worked, and approved unpaid leave in the month is taken off.
 */
class Payroll
{
    /** Creates the month's draft run, or refreshes a draft from the salary setup and leave. */
    public function build(string $school, string $month, ?PayrollRun $run = null): PayrollRun
    {
        return DB::transaction(function () use ($school, $month, $run) {
            $run ??= PayrollRun::query()->create(['school_id' => $school, 'month' => $month, 'status' => 'DRAFT']);
            $start = Carbon::parse("{$month}-01");
            $end = $start->copy()->endOfMonth();
            $days = $start->daysInMonth;
            $salaries = StaffSalary::query()->get()->keyBy('staff_id');
            $staff = Staff::query()->where('school_id', $school)->where('join_date', '<=', $end->toDateString())
                ->where(fn ($q) => $q->whereNull('leave_date')->orWhere('leave_date', '>=', $start->toDateString()))
                ->whereIn('id', $salaries->keys())->get();
            $old = $run->lines()->get()->keyBy('staff_id');

            foreach ($staff as $person) {
                $salary = $salaries[$person->id];
                $from = max($start->toDateString(), $person->join_date->toDateString());
                $to = min($end->toDateString(), $person->leave_date?->toDateString() ?? $end->toDateString());
                $worked = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
                $unpaid = $this->unpaidDays($person->id, $from, $to);
                $line = $old->get($person->id);
                $this->price($line ?? new PayrollLine(['payroll_run_id' => $run->id, 'staff_id' => $person->id]), [
                    'basic' => $salary->basic, 'housing' => $salary->housing, 'transport' => $salary->transport, 'other_allowance' => $salary->other_allowance,
                    'days_worked' => $worked, 'unpaid_days' => $unpaid, 'pay_method' => $salary->pay_method,
                ], $days)->save();
                $old->forget($person->id);
            }
            foreach ($old as $gone) {
                $gone->delete();
            }

            return $this->total($run);
        });
    }

    /** Recomputes one line after its numbers change. */
    public function price(PayrollLine $line, array $values, ?int $daysInMonth = null): PayrollLine
    {
        $line->fill($values);
        $daysInMonth ??= Carbon::parse(($line->run?->month ?? now()->format('Y-m')).'-01')->daysInMonth;
        $monthly = array_sum(array_map(fn ($k) => Money::toFils((string) $line->{$k}), ['basic', 'housing', 'transport', 'other_allowance']));
        $worked = (float) $line->days_worked;
        $gross = $worked >= $daysInMonth ? $monthly : (int) round($monthly * $worked / 30);
        $gross = min($gross, $monthly);
        $unpaid = min($gross, (int) round($monthly * (float) $line->unpaid_days / 30));
        $deductions = $unpaid + Money::toFils((string) $line->advance_deduction) + Money::toFils((string) $line->other_deduction);
        $line->fill([
            'gross' => Money::format($gross), 'unpaid_deduction' => Money::format($unpaid),
            'net' => Money::format(max(0, $gross - $deductions + Money::toFils((string) $line->addition))),
        ]);

        return $line;
    }

    public function total(PayrollRun $run): PayrollRun
    {
        $lines = $run->lines()->get();
        $sum = fn (string $k) => $lines->sum(fn ($l) => Money::toFils((string) $l->{$k}));
        $run->forceFill([
            'gross_total' => Money::format($sum('gross') + $sum('addition')),
            'deduction_total' => Money::format($sum('unpaid_deduction') + $sum('advance_deduction') + $sum('other_deduction')),
            'net_total' => Money::format($sum('net')),
        ])->save();

        return $run;
    }

    /** Approved leave of an unpaid type that falls between two dates, in days. */
    public function unpaidDays(string $staffId, string $from, string $to): float
    {
        return (float) LeaveRequest::query()->where('staff_id', $staffId)->where('status', 'APPROVED')
            ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)->get()
            ->sum(function ($leave) use ($from, $to) {
                $start = max($leave->start_date->toDateString(), $from);
                $end = min($leave->end_date->toDateString(), $to);
                $calendar = Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1;
                $whole = $leave->start_date->diffInDays($leave->end_date) + 1;

                return $calendar >= $whole ? (float) $leave->days : round((float) $leave->days * $calendar / max(1, $whole), 1);
            });
    }

    /**
     * End-of-service to date under UAE labour law, as an estimate: 21 days of
     * basic pay a year for the first five years, 30 days after, nothing under
     * a year, and at most two years' pay.
     */
    public static function gratuity(string $basic, ?Carbon $joined, ?Carbon $at = null): string
    {
        if (! $joined) {
            return '0.00';
        }
        $years = $joined->diffInDays($at ?? now('Asia/Dubai')) / 365;
        if ($years < 1) {
            return '0.00';
        }
        $daily = Money::toFils($basic) * 12 / 365;
        $days = 21 * min($years, 5) + 30 * max(0, $years - 5);

        return Money::format((int) round(min($daily * $days, Money::toFils($basic) * 24)));
    }
}

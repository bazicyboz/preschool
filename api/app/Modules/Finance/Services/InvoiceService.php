<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\FeeStructureItem;
use App\Modules\Finance\Models\InstallmentPlanItem;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Models\StudentDiscount;
use App\Modules\Finance\Models\StudentFeePlan;
use App\Modules\Finance\Models\TaxRate;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Support\Money\Money;
use App\Support\Numbering\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds invoices from fee plans, applies approved discounts, snapshots the
 * VAT rate on every line and keeps totals, payments and status consistent.
 */
class InvoiceService
{
    public function __construct(private NumberSequence $numbers) {}

    /**
     * Invoice run for one billing period.
     *
     * @param  array{academic_year_id: string, school_id?: ?string, label: string, issue_date: string, due_date: string,
     *               frequencies: list<string>, installment_plan_item_id?: ?string, issue?: bool, dry_run?: bool}  $run
     * @return array{created: int, skipped: int, total: string, invoices: list<array>}
     */
    public function run(array $run): array
    {
        $installment = empty($run['installment_plan_item_id']) ? null : InstallmentPlanItem::query()->findOrFail($run['installment_plan_item_id']);

        $plans = StudentFeePlan::query()->where('academic_year_id', $run['academic_year_id'])
            ->whereHas('student', fn ($q) => $q->where('status', 'ACTIVE')
                ->when($run['school_id'] ?? null, fn ($w, $school) => $w->where('school_id', $school))
                ->forAllowedSchools())
            ->when($installment, fn ($q) => $q->where('installment_plan_id', $installment->installment_plan_id), fn ($q) => $q->whereNull('installment_plan_id'))
            ->get();

        $summary = ['created' => 0, 'skipped' => 0, 'total' => 0, 'invoices' => []];

        foreach ($plans as $plan) {
            $exists = Invoice::query()->where('student_id', $plan->student_id)->where('academic_year_id', $run['academic_year_id'])
                ->where('installment_label', $run['label'])->where('status', '!=', 'VOID')->exists();
            if ($exists) {
                $summary['skipped']++;

                continue;
            }

            $lines = $this->linesForPlan($plan, $run['frequencies'], $installment);
            if ($lines === []) {
                $summary['skipped']++;

                continue;
            }

            $student = Student::query()->find($plan->student_id);
            $preview = $this->totals($lines);
            $summary['total'] += $preview['total'];

            if ($run['dry_run'] ?? false) {
                $summary['invoices'][] = ['student_id' => $student->id, 'student_name' => $student->first_name_en, 'total' => Money::format($preview['total'])];
                $summary['created']++;

                continue;
            }

            $invoice = $this->create([
                'school_id' => $student->school_id,
                'student_id' => $student->id,
                'family_id' => $student->family_id,
                'bill_to_guardian_id' => $plan->bill_to_guardian_id ?? $this->billingGuardian($student->id),
                'academic_year_id' => $run['academic_year_id'],
                'installment_label' => $run['label'],
                'issue_date' => $run['issue_date'],
                'due_date' => $run['due_date'],
            ], $lines, $run['issue'] ?? false);

            $summary['invoices'][] = ['id' => $invoice->id, 'invoice_no' => $invoice->invoice_no, 'student_id' => $student->id, 'total' => $invoice->total];
            $summary['created']++;
        }

        $summary['total'] = Money::format($summary['total']);

        return $summary;
    }

    /**
     * @param  list<array{fee_head_id: string, description: string, quantity?: string|int, unit_amount: string, discount_amount?: string, discount_id?: ?string}>  $lines
     */
    public function create(array $header, array $lines, bool $issue = false): Invoice
    {
        return DB::transaction(function () use ($header, $lines, $issue) {
            $priced = array_map(fn ($line) => $this->price($line), $lines);
            $totals = $this->totals($priced);

            $invoice = Invoice::query()->create($header + [
                'invoice_no' => $this->numbers->next('invoice'),
                'currency' => 'AED',
                'subtotal' => Money::format($totals['subtotal']),
                'discount_total' => Money::format($totals['discount']),
                'tax_total' => Money::format($totals['tax']),
                'total' => Money::format($totals['total']),
                'amount_paid' => '0.00',
                'balance_due' => Money::format($totals['total']),
                'status' => 'DRAFT',
            ]);

            foreach ($priced as $i => $line) {
                $invoice->lines()->create([
                    'fee_head_id' => $line['fee_head_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_amount' => Money::format($line['unit']),
                    'discount_amount' => Money::format($line['discount']),
                    'discount_id' => $line['discount_id'],
                    'tax_rate_id' => $line['tax_rate_id'],
                    'tax_rate_percent' => $line['tax_rate_percent'],
                    'tax_amount' => Money::format($line['tax']),
                    'line_total' => Money::format($line['total']),
                    'sequence' => $i + 1,
                ]);
            }

            if ($issue) {
                $this->issue($invoice);
            }

            return $invoice;
        });
    }

    public function issue(Invoice $invoice): Invoice
    {
        if ($invoice->status !== 'DRAFT') {
            throw ValidationException::withMessages(['status' => ['Only draft invoices can be issued.']]);
        }

        $invoice->forceFill(['status' => 'ISSUED', 'issued_at' => now(), 'issued_by_id' => TenantContext::current()->user()?->id])->save();

        return $this->refreshStatus($invoice);
    }

    public function void(Invoice $invoice, string $reason): Invoice
    {
        if ($invoice->status === 'VOID') {
            throw ValidationException::withMessages(['status' => ['This invoice is already void.']]);
        }
        if (Money::toFils($invoice->amount_paid) > 0) {
            throw ValidationException::withMessages(['status' => ['Refund the payments on this invoice before voiding it.']]);
        }

        $invoice->forceFill(['status' => 'VOID', 'void_reason' => $reason, 'balance_due' => '0.00'])->save();

        return $invoice;
    }

    /** Adds (or with a negative amount, removes) paid money and recomputes balance and status. */
    public function applyPayment(Invoice $invoice, int $fils): Invoice
    {
        $paid = Money::toFils($invoice->amount_paid) + $fils;
        $invoice->forceFill([
            'amount_paid' => Money::format($paid),
            'balance_due' => Money::format(Money::toFils($invoice->total) - $paid),
        ])->save();

        return $this->refreshStatus($invoice);
    }

    public function refreshStatus(Invoice $invoice): Invoice
    {
        if (in_array($invoice->status, ['DRAFT', 'VOID'], true)) {
            return $invoice;
        }

        $paid = Money::toFils($invoice->amount_paid);
        $total = Money::toFils($invoice->total);
        $status = match (true) {
            $paid >= $total => 'PAID',
            $paid > 0 => 'PARTIALLY_PAID',
            $invoice->due_date->lt(now('Asia/Dubai')->startOfDay()) => 'OVERDUE',
            default => 'ISSUED',
        };
        if ($status !== $invoice->status) {
            $invoice->forceFill(['status' => $status])->save();
        }

        return $invoice;
    }

    /** Lines for one student's fee plan, with approved discounts applied. */
    private function linesForPlan(StudentFeePlan $plan, array $frequencies, ?InstallmentPlanItem $installment): array
    {
        $items = FeeStructureItem::query()->where('fee_structure_id', $plan->fee_structure_id)->whereIn('frequency', $frequencies)->get();
        $billedOneTime = InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->where('student_id', $plan->student_id)->where('academic_year_id', $plan->academic_year_id)->where('status', '!=', 'VOID'))
            ->pluck('fee_head_id')->all();
        $heads = FeeHead::query()->whereIn('id', $items->pluck('fee_head_id'))->get()->keyBy('id');

        $lines = [];
        foreach ($items as $item) {
            if ($item->frequency === 'ONE_TIME' && in_array($item->fee_head_id, $billedOneTime, true)) {
                continue;
            }
            $amount = Money::toFils($item->amount);
            $label = $heads[$item->fee_head_id]->name_en;
            if ($item->frequency === 'ANNUAL' && $installment) {
                $amount = Money::percentOf($amount, $installment->percentage);
                $label .= ' ('.$installment->label.')';
            }
            $lines[] = ['fee_head_id' => $item->fee_head_id, 'description' => $label, 'quantity' => '1.00', 'unit_amount' => Money::format($amount)];
        }

        return $this->applyDiscounts($plan, $lines, $heads);
    }

    private function applyDiscounts(StudentFeePlan $plan, array $lines, Collection $heads): array
    {
        $grants = StudentDiscount::query()->where('student_id', $plan->student_id)->where('academic_year_id', $plan->academic_year_id)
            ->where('status', 'APPROVED')->get();
        $discounts = Discount::query()->whereIn('id', $grants->pluck('discount_id'))->where('is_active', true)->get()->keyBy('id');

        foreach ($grants as $grant) {
            $discount = $discounts->get($grant->discount_id);
            if (! $discount) {
                continue;
            }
            $value = $grant->override_value ?? $discount->value;
            $fixedLeft = $discount->type === 'FIXED' ? Money::toFils($value) : 0;

            foreach ($lines as &$line) {
                $head = $heads[$line['fee_head_id']];
                $eligible = $discount->fee_head_id ? $discount->fee_head_id === $line['fee_head_id'] : $head->is_discountable;
                if (! $eligible) {
                    continue;
                }
                $gross = Money::toFils($line['unit_amount']);
                $already = Money::toFils($line['discount_amount'] ?? '0');
                $room = $gross - $already;
                $amount = $discount->type === 'PERCENT' ? Money::percentOf($gross, $value) : $fixedLeft;
                $amount = min($amount, $room);
                if ($amount <= 0) {
                    continue;
                }
                $line['discount_amount'] = Money::format($already + $amount);
                $line['discount_id'] ??= $discount->id;
                if ($discount->type === 'FIXED') {
                    $fixedLeft -= $amount;
                }
            }
            unset($line);
        }

        return $lines;
    }

    private function price(array $line): array
    {
        $head = FeeHead::query()->findOrFail($line['fee_head_id']);
        $rate = $head->tax_rate_id ? TaxRate::query()->find($head->tax_rate_id) : null;
        $quantity = (string) ($line['quantity'] ?? '1');
        $unit = Money::toFils($line['unit_amount']);
        $gross = (int) round($unit * (float) $quantity);
        $discount = min(Money::toFils($line['discount_amount'] ?? '0'), $gross);
        $taxable = $gross - $discount;
        $tax = $rate ? Money::percentOf($taxable, $rate->rate) : 0;

        return [
            'fee_head_id' => $head->id,
            'description' => $line['description'],
            'quantity' => number_format((float) $quantity, 2, '.', ''),
            'unit' => $unit,
            'gross' => $gross,
            'discount' => $discount,
            'discount_id' => $line['discount_id'] ?? null,
            'tax_rate_id' => $rate?->id,
            'tax_rate_percent' => $rate?->rate ?? '0.00',
            'tax' => $tax,
            'total' => $taxable + $tax,
        ];
    }

    /** @return array{subtotal: int, discount: int, tax: int, total: int} */
    private function totals(array $lines): array
    {
        $priced = isset($lines[0]['gross']) ? $lines : array_map(fn ($l) => $this->price($l), $lines);

        return [
            'subtotal' => array_sum(array_column($priced, 'gross')),
            'discount' => array_sum(array_column($priced, 'discount')),
            'tax' => array_sum(array_column($priced, 'tax')),
            'total' => array_sum(array_column($priced, 'total')),
        ];
    }

    private function billingGuardian(string $studentId): ?string
    {
        return StudentGuardian::query()->where('student_id', $studentId)
            ->orderByDesc('is_billing_contact')->orderByDesc('is_primary')->value('guardian_id');
    }
}

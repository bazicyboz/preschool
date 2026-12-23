<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentAllocation;
use App\Modules\Finance\Models\Refund;
use App\Support\Money\Money;
use App\Support\Numbering\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments and refunds. A payment is allocated across invoices (explicitly,
 * or oldest due first); a refund needs a second person to approve it and is
 * taken back off the invoice when processed.
 */
class PaymentService
{
    private const OPEN = ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE'];

    public function __construct(private NumberSequence $numbers, private InvoiceService $invoices) {}

    /** @param  list<array{invoice_id: string, amount: string}>|null  $allocations */
    public function record(array $data, ?array $allocations): Payment
    {
        return DB::transaction(function () use ($data, $allocations) {
            $amount = Money::toFils($data['amount']);
            $plan = $allocations === null ? $this->autoAllocate($data, $amount) : $this->checkAllocations($data, $allocations, $amount);

            $payment = Payment::query()->create($data + [
                'receipt_no' => $this->numbers->next('receipt'),
                'currency' => 'AED',
                'status' => 'SUCCEEDED',
                'paid_at' => $data['paid_at'] ?? now(),
                'received_by_id' => TenantContext::current()->user()?->id,
            ]);

            foreach ($plan as [$invoice, $fils]) {
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => Money::format($fils)]);
                $this->invoices->applyPayment($invoice, $fils);
            }

            return $payment;
        });
    }

    /** Completes a gateway payment whose allocations were recorded at checkout. */
    public function markSucceeded(Payment $payment, string $gatewayPaymentId): void
    {
        DB::transaction(function () use ($payment, $gatewayPaymentId) {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status !== 'PENDING') {
                return;
            }
            $payment->forceFill(['status' => 'SUCCEEDED', 'paid_at' => now(), 'gateway_payment_id' => $gatewayPaymentId,
                'receipt_no' => $this->numbers->next('receipt')])->save();

            foreach (PaymentAllocation::query()->where('payment_id', $payment->id)->get() as $allocation) {
                $invoice = Invoice::query()->whereKey($allocation->invoice_id)->lockForUpdate()->first();
                $this->invoices->applyPayment($invoice, Money::toFils($allocation->amount));
            }
        });
    }

    public function requestRefund(Payment $payment, array $data): Refund
    {
        return DB::transaction(function () use ($payment, $data) {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (! in_array($payment->status, ['SUCCEEDED', 'PARTIALLY_REFUNDED'], true)) {
                throw ValidationException::withMessages(['payment_id' => ['Only completed payments can be refunded.']]);
            }

            $amount = Money::toFils($data['amount']);
            $committed = Money::toFils((string) Refund::query()->where('payment_id', $payment->id)->where('status', '!=', 'REJECTED')->sum('amount'));
            if ($amount > Money::toFils($payment->amount) - $committed) {
                throw ValidationException::withMessages(['amount' => ['The refund is more than what is left on this payment.']]);
            }

            if (! empty($data['invoice_id'])) {
                $allocated = Money::toFils((string) PaymentAllocation::query()->where('payment_id', $payment->id)->where('invoice_id', $data['invoice_id'])->sum('amount'));
                $refunded = Money::toFils((string) Refund::query()->where('payment_id', $payment->id)->where('invoice_id', $data['invoice_id'])->where('status', '!=', 'REJECTED')->sum('amount'));
                if ($amount > $allocated - $refunded) {
                    throw ValidationException::withMessages(['amount' => ['The refund is more than this payment paid on that invoice.']]);
                }
            }

            return Refund::query()->create([
                'refund_no' => $this->numbers->next('refund'),
                'payment_id' => $payment->id,
                'invoice_id' => $data['invoice_id'] ?? null,
                'amount' => Money::format($amount),
                'reason' => $data['reason'],
                'method' => $data['method'] ?? $payment->method,
                'status' => 'REQUESTED',
                'requested_by_id' => TenantContext::current()->user()?->id,
            ]);
        });
    }

    public function decideRefund(Refund $refund, bool $approve): Refund
    {
        $userId = TenantContext::current()->user()?->id;
        if ($refund->status !== 'REQUESTED') {
            throw ValidationException::withMessages(['status' => ['This refund has already been decided.']]);
        }
        if ($refund->requested_by_id === $userId) {
            throw ValidationException::withMessages(['status' => ['Someone other than the requester has to approve a refund.']]);
        }

        $refund->forceFill(['status' => $approve ? 'APPROVED' : 'REJECTED', 'approved_by_id' => $userId, 'approved_at' => now()])->save();

        return $refund;
    }

    /** Marks an approved refund as paid out and takes it off the invoice. */
    public function processRefund(Refund $refund, ?string $reference): Refund
    {
        return DB::transaction(function () use ($refund, $reference) {
            $refund = Refund::query()->whereKey($refund->id)->lockForUpdate()->first();
            if ($refund->status !== 'APPROVED') {
                throw ValidationException::withMessages(['status' => ['Only approved refunds can be processed.']]);
            }

            $refund->forceFill(['status' => 'PROCESSED', 'processed_at' => now(), 'gateway_refund_id' => $reference])->save();

            if ($refund->invoice_id) {
                $invoice = Invoice::query()->whereKey($refund->invoice_id)->lockForUpdate()->first();
                $this->invoices->applyPayment($invoice, -Money::toFils($refund->amount));
            }

            $payment = Payment::query()->whereKey($refund->payment_id)->lockForUpdate()->first();
            $processed = Money::toFils((string) Refund::query()->where('payment_id', $payment->id)->where('status', 'PROCESSED')->sum('amount'));
            $payment->forceFill(['status' => $processed >= Money::toFils($payment->amount) ? 'REFUNDED' : 'PARTIALLY_REFUNDED'])->save();

            return $refund;
        });
    }

    /** @return list<array{0: Invoice, 1: int}> */
    private function checkAllocations(array $data, array $allocations, int $amount): array
    {
        $plan = [];
        $sum = 0;
        foreach ($allocations as $i => $row) {
            $invoice = Invoice::query()->whereKey($row['invoice_id'])->lockForUpdate()->first();
            $fils = Money::toFils($row['amount']);
            if (! $invoice || $invoice->school_id !== $data['school_id'] || ! in_array($invoice->status, self::OPEN, true)) {
                throw ValidationException::withMessages(["allocations.$i.invoice_id" => ['Choose an open invoice from this branch.']]);
            }
            if ($fils <= 0 || $fils > Money::toFils($invoice->balance_due)) {
                throw ValidationException::withMessages(["allocations.$i.amount" => ['The amount is more than the invoice balance.']]);
            }
            $sum += $fils;
            $plan[] = [$invoice, $fils];
        }
        if ($sum > $amount) {
            throw ValidationException::withMessages(['allocations' => ['The allocations add up to more than the payment.']]);
        }

        return $plan;
    }

    /** Oldest due invoice of the family first; anything left stays as credit on the payment. */
    private function autoAllocate(array $data, int $amount): array
    {
        if (empty($data['family_id'])) {
            throw ValidationException::withMessages(['family_id' => ['Give the family, or say which invoices the payment is for.']]);
        }

        $plan = [];
        $left = $amount;
        $open = Invoice::query()->where('family_id', $data['family_id'])->where('school_id', $data['school_id'])
            ->whereIn('status', self::OPEN)->orderBy('due_date')->orderBy('invoice_no')->lockForUpdate()->get();

        foreach ($open as $invoice) {
            if ($left <= 0) {
                break;
            }
            $fils = min($left, Money::toFils($invoice->balance_due));
            if ($fils > 0) {
                $plan[] = [$invoice, $fils];
                $left -= $fils;
            }
        }

        return $plan;
    }
}

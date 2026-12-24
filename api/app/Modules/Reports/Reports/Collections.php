<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Payments received in the period. */
class Collections extends Report
{
    public static function key(): string
    {
        return 'finance.collections';
    }

    public static function permission(): string
    {
        return 'finance.payment.read';
    }

    public static function title(): array
    {
        return ['en' => 'Collections', 'ar' => 'التحصيل'];
    }

    public static function rules(): array
    {
        return ['method' => ['nullable', Rule::in(['CARD_ONLINE', 'POS_CARD', 'CASH', 'CHEQUE', 'BANK_TRANSFER', 'WALLET'])]];
    }

    public function columns(): array
    {
        return [
            'date' => ['en' => 'Date', 'ar' => 'التاريخ', 'type' => 'date'],
            'receipt_no' => ['en' => 'Receipt no.', 'ar' => 'رقم الإيصال', 'type' => 'text'],
            'family' => ['en' => 'Family', 'ar' => 'العائلة', 'type' => 'text'],
            'method' => ['en' => 'Method', 'ar' => 'طريقة الدفع', 'type' => 'text'],
            'amount' => ['en' => 'Amount (AED)', 'ar' => 'المبلغ (درهم)', 'type' => 'money', 'total' => true],
            'refunded' => ['en' => 'Refunded (AED)', 'ar' => 'المسترد (درهم)', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(): array
    {
        [$start, $end] = $this->periodUtc();
        $refunds = DB::table('refunds')->where('tenant_id', $this->tenantId)->where('status', 'PROCESSED')
            ->groupBy('payment_id')->selectRaw('payment_id, SUM(amount) as n')->pluck('n', 'payment_id');
        $methods = app()->getLocale() === 'ar'
            ? ['CARD_ONLINE' => 'بطاقة عبر الإنترنت', 'POS_CARD' => 'بطاقة (جهاز نقاط البيع)', 'CASH' => 'نقداً', 'CHEQUE' => 'شيك', 'BANK_TRANSFER' => 'تحويل بنكي', 'WALLET' => 'محفظة']
            : ['CARD_ONLINE' => 'Card online', 'POS_CARD' => 'Card (POS)', 'CASH' => 'Cash', 'CHEQUE' => 'Cheque', 'BANK_TRANSFER' => 'Bank transfer', 'WALLET' => 'Wallet'];

        return $this->schools(DB::table('payments')->leftJoin('families', 'families.id', '=', 'payments.family_id')
            ->where('payments.tenant_id', $this->tenantId)->whereIn('payments.status', ['SUCCEEDED', 'PARTIALLY_REFUNDED', 'REFUNDED'])
            ->whereBetween('payments.paid_at', [$start, $end])
            ->when($this->filters['method'] ?? null, fn ($q, $m) => $q->where('payments.method', $m)), 'payments.school_id')
            ->orderBy('payments.paid_at')
            ->get(['payments.id', 'payments.paid_at', 'payments.receipt_no', 'payments.method', 'payments.amount', 'families.name'])
            ->map(fn ($p) => [
                'date' => Carbon::parse($p->paid_at, 'UTC')->setTimezone('Asia/Dubai')->toDateString(),
                'receipt_no' => $p->receipt_no,
                'family' => $p->name,
                'method' => $methods[$p->method] ?? $p->method,
                'amount' => round((float) $p->amount, 2),
                'refunded' => round((float) ($refunds[$p->id] ?? 0), 2),
            ])->all();
    }
}

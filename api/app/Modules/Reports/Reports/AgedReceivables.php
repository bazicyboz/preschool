<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What each family owes today, by how long it has been overdue. */
class AgedReceivables extends Report
{
    public static function key(): string
    {
        return 'finance.aged_receivables';
    }

    public static function permission(): string
    {
        return 'finance.invoice.read';
    }

    public static function title(): array
    {
        return ['en' => 'Aged receivables', 'ar' => 'أعمار الذمم المدينة'];
    }

    public static function usesPeriod(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            'family_no' => ['en' => 'Family no.', 'ar' => 'رقم العائلة', 'type' => 'text'],
            'family' => ['en' => 'Family', 'ar' => 'العائلة', 'type' => 'text'],
            'invoices' => ['en' => 'Open invoices', 'ar' => 'الفواتير المفتوحة', 'type' => 'int', 'total' => true],
            'not_due' => ['en' => 'Not yet due', 'ar' => 'غير مستحقة بعد', 'type' => 'money', 'total' => true],
            'd0_30' => ['en' => '1-30 days', 'ar' => '1-30 يوماً', 'type' => 'money', 'total' => true],
            'd31_60' => ['en' => '31-60 days', 'ar' => '31-60 يوماً', 'type' => 'money', 'total' => true],
            'd61_90' => ['en' => '61-90 days', 'ar' => '61-90 يوماً', 'type' => 'money', 'total' => true],
            'd90_plus' => ['en' => 'Over 90 days', 'ar' => 'أكثر من 90 يوماً', 'type' => 'money', 'total' => true],
            'total' => ['en' => 'Total due (AED)', 'ar' => 'الإجمالي المستحق (درهم)', 'type' => 'money', 'total' => true],
        ];
    }

    public function rows(): array
    {
        $today = Carbon::parse(now('Asia/Dubai')->toDateString());
        $families = [];

        $invoices = $this->schools(DB::table('invoices')->leftJoin('families', 'families.id', '=', 'invoices.family_id')
            ->where('invoices.tenant_id', $this->tenantId)->whereIn('invoices.status', ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE'])
            ->where('invoices.balance_due', '>', 0), 'invoices.school_id')
            ->orderBy('families.family_no')
            ->get(['invoices.family_id', 'invoices.due_date', 'invoices.balance_due', 'families.family_no', 'families.name']);

        foreach ($invoices as $inv) {
            $row = &$families[$inv->family_id ?? 'none'];
            $row ??= ['family_no' => $inv->family_no, 'family' => $inv->name, 'invoices' => 0, 'not_due' => 0.0, 'd0_30' => 0.0, 'd31_60' => 0.0, 'd61_90' => 0.0, 'd90_plus' => 0.0, 'total' => 0.0];
            $days = Carbon::parse($inv->due_date)->diffInDays($today, false);
            $bucket = match (true) {
                $days <= 0 => 'not_due',
                $days <= 30 => 'd0_30',
                $days <= 60 => 'd31_60',
                $days <= 90 => 'd61_90',
                default => 'd90_plus',
            };
            $amount = (float) $inv->balance_due;
            $row['invoices']++;
            $row[$bucket] = round($row[$bucket] + $amount, 2);
            $row['total'] = round($row['total'] + $amount, 2);
            unset($row);
        }

        return array_values($families);
    }
}

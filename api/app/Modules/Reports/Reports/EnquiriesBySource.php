<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Facades\DB;

/** Enquiries received in the period by source, and how many became students. */
class EnquiriesBySource extends Report
{
    public static function key(): string
    {
        return 'crm.enquiries_by_source';
    }

    public static function permission(): string
    {
        return 'crm.lead.read';
    }

    public static function title(): array
    {
        return ['en' => 'Enquiries by source', 'ar' => 'الاستفسارات حسب المصدر'];
    }

    public function columns(): array
    {
        return [
            'source' => ['en' => 'Source', 'ar' => 'المصدر', 'type' => 'text'],
            'enquiries' => ['en' => 'Enquiries', 'ar' => 'الاستفسارات', 'type' => 'int', 'total' => true],
            'open' => ['en' => 'Open', 'ar' => 'مفتوحة', 'type' => 'int', 'total' => true],
            'converted' => ['en' => 'Enrolled', 'ar' => 'مسجّلة', 'type' => 'int', 'total' => true],
            'lost' => ['en' => 'Lost', 'ar' => 'مفقودة', 'type' => 'int', 'total' => true],
            'conversion' => ['en' => 'Conversion %', 'ar' => 'نسبة التحويل %', 'type' => 'percent'],
        ];
    }

    public function rows(): array
    {
        [$start, $end] = $this->periodUtc();
        $ar = app()->getLocale() === 'ar';

        return $this->schools(DB::table('leads')->leftJoin('lead_sources', 'lead_sources.id', '=', 'leads.source_id')
            ->where('leads.tenant_id', $this->tenantId)->whereNull('leads.deleted_at')->whereBetween('leads.created_at', [$start, $end]), 'leads.school_id')
            ->groupBy('lead_sources.id', 'lead_sources.name_en', 'lead_sources.name_ar')
            ->selectRaw("lead_sources.name_en, lead_sources.name_ar, COUNT(*) as enquiries,
                SUM(leads.status = 'OPEN') as open_count, SUM(leads.status = 'CONVERTED') as converted, SUM(leads.status = 'LOST') as lost")
            ->orderByDesc('enquiries')->get()
            ->map(fn ($r) => [
                'source' => ($ar ? ($r->name_ar ?: $r->name_en) : $r->name_en) ?? ($ar ? 'غير محدد' : 'Not set'),
                'enquiries' => (int) $r->enquiries,
                'open' => (int) $r->open_count,
                'converted' => (int) $r->converted,
                'lost' => (int) $r->lost,
                'conversion' => self::pct((int) $r->converted, (int) $r->enquiries),
            ])->all();
    }
}

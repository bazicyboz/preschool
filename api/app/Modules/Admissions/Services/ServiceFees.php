<?php

namespace App\Modules\Admissions\Services;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Daycare\Models\DaycarePackage;
use App\Modules\Daycare\Services\DaycareService;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\FeeStructure;
use App\Modules\Finance\Models\FeeStructureItem;
use App\Support\Money\Money;

/**
 * The fees set for each service a child can enrol in, read from the fee
 * settings: the class's fee structure (school fee), its TRANSPORT line, and
 * the daycare packages with the daycare registration fee and deposit.
 * Nothing is invented: a service with no fee set comes back empty.
 */
class ServiceFees
{
    public function __construct(private DaycareService $daycare) {}

    /**
     * Totals by how often they are charged, for the services chosen. A daycare
     * package counts only when the branch has one, since staff pick it at enrolment.
     *
     * @param  list<string>  $services
     * @return array<string,string> frequency => amount
     */
    public static function totals(array $fees, array $services): array
    {
        $lines = [];
        foreach (['CLASS', 'TRANSPORT'] as $s) {
            if (in_array($s, $services, true)) {
                $lines = [...$lines, ...array_filter($fees[$s], fn ($l) => $l['mandatory'])];
            }
        }
        if (in_array('DAYCARE', $services, true)) {
            $lines = [...$lines, ...$fees['DAYCARE']['one_off']];
            if (count($fees['DAYCARE']['packages']) === 1) {
                $p = $fees['DAYCARE']['packages'][0];
                $lines[] = ['amount' => $p['price'], 'frequency' => ['MONTHLY' => 'MONTHLY', 'PER_DAY' => 'PER_DAY', 'PER_HOUR' => 'PER_HOUR'][$p['billing']]];
            }
        }
        $sum = [];
        foreach ($lines as $l) {
            $sum[$l['frequency']] = ($sum[$l['frequency']] ?? 0) + Money::toFils($l['amount']);
        }
        $order = ['ONE_TIME', 'ANNUAL', 'TERM', 'MONTHLY', 'PER_DAY', 'PER_HOUR'];
        uksort($sum, fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));

        return array_map(fn ($f) => Money::format($f), array_filter($sum));
    }

    public function for(AdmissionApplication $application): array
    {
        $structure = FeeStructure::query()->where('school_id', $application->school_id)->where('academic_year_id', $application->academic_year_id)
            ->where('program_id', $application->program_id)->where('is_active', true)->orderBy('name')->first();
        $items = $structure ? FeeStructureItem::query()->where('fee_structure_id', $structure->id)->get() : collect();
        $heads = FeeHead::query()->whereIn('id', $items->pluck('fee_head_id'))->get()->keyBy('id');
        $line = fn ($i) => ['name_en' => $heads[$i->fee_head_id]->name_en ?? '', 'name_ar' => $heads[$i->fee_head_id]->name_ar ?? null, 'amount' => Money::format(Money::toFils($i->amount)), 'frequency' => $i->frequency, 'mandatory' => (bool) $i->is_mandatory];
        $isTransport = fn ($i) => ($heads[$i->fee_head_id]->code ?? '') === 'TRANSPORT';

        $settings = $this->daycare->settings($application->school_id);
        $packages = DaycarePackage::query()->where('school_id', $application->school_id)->where('is_active', true)->orderBy('sequence')->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ar', 'billing', 'days_per_week', 'price']);
        $daycareOneOff = array_values(array_filter([
            Money::toFils($settings->registration_fee) > 0 ? ['name_en' => 'Registration fee', 'name_ar' => 'رسوم التسجيل', 'amount' => Money::format(Money::toFils($settings->registration_fee)), 'frequency' => 'ONE_TIME', 'mandatory' => true] : null,
            Money::toFils($settings->deposit) > 0 ? ['name_en' => 'Security deposit', 'name_ar' => 'مبلغ التأمين', 'amount' => Money::format(Money::toFils($settings->deposit)), 'frequency' => 'ONE_TIME', 'mandatory' => true] : null,
        ]));

        return [
            'currency' => $structure->currency ?? 'AED',
            'structure' => $structure?->name,
            'CLASS' => $items->reject($isTransport)->map($line)->values()->all(),
            'TRANSPORT' => $items->filter($isTransport)->map($line)->values()->all(),
            'DAYCARE' => [
                'packages' => $packages->map(fn ($p) => ['id' => $p->id, 'name_en' => $p->name_en, 'name_ar' => $p->name_ar, 'billing' => $p->billing, 'days_per_week' => $p->days_per_week, 'price' => Money::format(Money::toFils($p->price))])->all(),
                'one_off' => $daycareOneOff,
            ],
        ];
    }
}

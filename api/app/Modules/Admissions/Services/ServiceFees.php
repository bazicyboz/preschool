<?php

namespace App\Modules\Admissions\Services;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Daycare\Models\DaycarePackage;
use App\Modules\Daycare\Services\DaycareService;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\FeeStructure;
use App\Modules\Finance\Models\FeeStructureItem;
use App\Modules\Finance\Models\ServiceFee;
use App\Modules\Transport\Models\TransportRoute;
use App\Support\Money\Money;

/**
 * The fees set for each service a child can enrol in. Service fees (Fees ›
 * Service fees: a monthly and a yearly fee per class, daycare package and
 * bus route) come first; the class's fee structure and the daycare
 * registration fee and deposit are shown beside them. Nothing is invented:
 * a service with no fee set comes back empty.
 */
class ServiceFees
{
    public function __construct(private DaycareService $daycare) {}

    /**
     * Totals by how often they are charged, for the services and plans chosen.
     * A daycare package or bus route counts only when the branch has one, or
     * when the child already has one, since staff pick it at enrolment.
     *
     * @param  list<string>  $services
     * @param  array<string,string>  $plans  service => MONTHLY | YEARLY
     * @return array<string,string> frequency => amount
     */
    public static function totals(array $fees, array $services, array $plans = []): array
    {
        $lines = [];
        $pick = function (array $options, string $service) use ($plans): ?array {
            $plan = $plans[$service] ?? 'MONTHLY';
            $other = $plan === 'MONTHLY' ? 'YEARLY' : 'MONTHLY';
            $chosen = isset($options[$plan]) ? $plan : (isset($options[$other]) ? $other : null);

            return $chosen ? ['amount' => $options[$chosen], 'frequency' => $chosen === 'MONTHLY' ? 'MONTHLY' : 'ANNUAL'] : null;
        };
        if (in_array('CLASS', $services, true)) {
            $line = $pick($fees['CLASS']['options'], 'CLASS');
            $lines = [...$lines, ...($line ? [$line] : array_filter($fees['CLASS']['lines'], fn ($l) => $l['mandatory']))];
        }
        if (in_array('TRANSPORT', $services, true)) {
            $line = count($fees['TRANSPORT']['choices']) === 1 ? $pick($fees['TRANSPORT']['choices'][0]['options'], 'TRANSPORT') : null;
            $lines = [...$lines, ...($line ? [$line] : array_filter($fees['TRANSPORT']['lines'], fn ($l) => $l['mandatory']))];
        }
        if (in_array('DAYCARE', $services, true)) {
            $lines = [...$lines, ...$fees['DAYCARE']['one_off']];
            if (count($fees['DAYCARE']['choices']) === 1 && ($line = $pick($fees['DAYCARE']['choices'][0]['options'], 'DAYCARE'))) {
                $lines[] = $line;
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
        $school = $application->school_id;
        $year = $application->academic_year_id;
        $set = ServiceFee::query()->where('school_id', $school)->where('academic_year_id', $year)->get()->keyBy(fn ($f) => $f->service.':'.$f->ref_id);
        $options = fn (string $service, ?string $ref) => array_filter([
            'MONTHLY' => isset($set[$service.':'.$ref]) && $set[$service.':'.$ref]->monthly !== null ? Money::format(Money::toFils($set[$service.':'.$ref]->monthly)) : null,
            'YEARLY' => isset($set[$service.':'.$ref]) && $set[$service.':'.$ref]->yearly !== null ? Money::format(Money::toFils($set[$service.':'.$ref]->yearly)) : null,
        ]);

        $structure = FeeStructure::query()->where('school_id', $school)->where('academic_year_id', $year)
            ->where('program_id', $application->program_id)->where('is_active', true)->orderBy('name')->first();
        $items = $structure ? FeeStructureItem::query()->where('fee_structure_id', $structure->id)->get() : collect();
        $heads = FeeHead::query()->whereIn('id', $items->pluck('fee_head_id'))->get()->keyBy('id');
        $line = fn ($i) => ['name_en' => $heads[$i->fee_head_id]->name_en ?? '', 'name_ar' => $heads[$i->fee_head_id]->name_ar ?? null, 'amount' => Money::format(Money::toFils($i->amount)), 'frequency' => $i->frequency, 'mandatory' => (bool) $i->is_mandatory];
        $isTransport = fn ($i) => ($heads[$i->fee_head_id]->code ?? '') === 'TRANSPORT';

        $settings = $this->daycare->settings($school);
        $packages = DaycarePackage::query()->where('school_id', $school)->where('is_active', true)->orderBy('sequence')->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ar', 'billing', 'days_per_week', 'price']);
        $routes = TransportRoute::query()->where('school_id', $school)->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']);

        return [
            'currency' => $structure->currency ?? 'AED',
            'structure' => $structure?->name,
            'CLASS' => ['options' => $options('CLASS', $application->program_id), 'lines' => $items->reject($isTransport)->map($line)->values()->all()],
            'TRANSPORT' => [
                'choices' => $routes->map(fn ($r) => ['id' => $r->id, 'name_en' => trim($r->code.' '.$r->name), 'name_ar' => null, 'options' => $options('TRANSPORT', $r->id)])->filter(fn ($c) => $c['options'])->values()->all(),
                'lines' => $items->filter($isTransport)->map($line)->values()->all(),
            ],
            'DAYCARE' => [
                'choices' => $packages->map(function ($p) use ($options) {
                    $o = $options('DAYCARE', $p->id);
                    if (! isset($o['MONTHLY']) && $p->billing === 'MONTHLY') {
                        $o = ['MONTHLY' => Money::format(Money::toFils($p->price))] + $o;
                    }

                    return ['id' => $p->id, 'name_en' => $p->name_en, 'name_ar' => $p->name_ar, 'billing' => $p->billing, 'price' => Money::format(Money::toFils($p->price)), 'options' => $o];
                })->all(),
                'one_off' => array_values(array_filter([
                    Money::toFils($settings->registration_fee) > 0 ? ['name_en' => 'Registration fee', 'name_ar' => 'رسوم التسجيل', 'amount' => Money::format(Money::toFils($settings->registration_fee)), 'frequency' => 'ONE_TIME', 'mandatory' => true] : null,
                    Money::toFils($settings->deposit) > 0 ? ['name_en' => 'Security deposit', 'name_ar' => 'مبلغ التأمين', 'amount' => Money::format(Money::toFils($settings->deposit)), 'frequency' => 'ONE_TIME', 'mandatory' => true] : null,
                ])),
            ],
        ];
    }
}

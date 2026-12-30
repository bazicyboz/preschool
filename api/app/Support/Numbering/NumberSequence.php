<?php

namespace App\Support\Numbering;

use App\Modules\Tenancy\Models\NumberSequence as Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Issues gap-free business numbers (lead, admission, invoice, receipt...)
 * per tenant, using a row lock so concurrent requests never share a number.
 */
class NumberSequence
{
    private const DEFAULT_PREFIXES = [
        'lead' => 'LD-',
        'admission' => 'ADM-',
        'student' => 'STU-',
        'family' => 'FAM-',
        'invoice' => 'INV-',
        'receipt' => 'RCT-',
        'refund' => 'RFD-',
        'journal' => 'JV-',
        'expense' => 'EXP-',
    ];

    public function next(string $name): string
    {
        return DB::transaction(function () use ($name) {
            $sequence = Sequence::query()->where('name', $name)->lockForUpdate()->first();

            if (! $sequence) {
                Sequence::query()->create([
                    'name' => $name,
                    'prefix' => (self::DEFAULT_PREFIXES[$name] ?? strtoupper($name).'-').now()->format('Y').'-',
                    'next_value' => 1,
                    'padding' => 5,
                ]);
                $sequence = Sequence::query()->where('name', $name)->lockForUpdate()->firstOrFail();
            }

            $value = $sequence->next_value;
            $sequence->forceFill(['next_value' => $value + 1])->save();

            return $sequence->prefix.str_pad((string) $value, $sequence->padding, '0', STR_PAD_LEFT);
        });
    }
}

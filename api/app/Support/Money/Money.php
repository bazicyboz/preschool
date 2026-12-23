<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * Exact money arithmetic in fils (1/100 AED) as integers. Amounts arrive and
 * leave as DECIMAL(12,2) strings; nothing is ever computed in floating point
 * except the final rounding of a percentage.
 */
final class Money
{
    public static function toFils(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        $value = is_string($amount) ? trim($amount) : number_format((float) $amount, 2, '.', '');
        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $value, $m)) {
            throw new InvalidArgumentException("Not a money amount: $value");
        }

        $fils = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$fils : $fils;
    }

    public static function format(int $fils): string
    {
        $sign = $fils < 0 ? '-' : '';
        $fils = abs($fils);

        return $sign.intdiv($fils, 100).'.'.str_pad((string) ($fils % 100), 2, '0', STR_PAD_LEFT);
    }

    /** $percent is a DECIMAL(5,2) string such as "5.00"; rounds half up to the fils. */
    public static function percentOf(int $fils, string|int|float $percent): int
    {
        $basisPoints = self::toFils($percent); // 5.00% → 500

        return (int) round($fils * $basisPoints / 10000, 0, PHP_ROUND_HALF_UP);
    }
}

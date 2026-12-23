<?php

namespace App\Support\Phone;

/**
 * Normalizes phone numbers to E.164 for duplicate detection and OTP.
 * Local UAE formats (050 123 4567, 0501234567, 501234567) become +971501234567.
 */
class PhoneNumber
{
    public static function normalize(?string $raw, ?string $countryCode = null): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $countryCode ??= (string) config('preschool.default_country_code', '971');
        $digits = preg_replace('/\D+/', '', $raw);
        $hasPlus = str_starts_with(ltrim($raw), '+');

        if ($digits === '') {
            return null;
        }

        if (! $hasPlus) {
            if (str_starts_with($digits, '00')) {
                $digits = substr($digits, 2);
            } elseif (str_starts_with($digits, '0')) {
                $digits = $countryCode.substr($digits, 1);
            } elseif (! str_starts_with($digits, $countryCode) && strlen($digits) <= 9) {
                $digits = $countryCode.$digits;
            }
        }

        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return null;
        }

        return '+'.$digits;
    }
}

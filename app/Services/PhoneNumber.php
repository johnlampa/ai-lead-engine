<?php

namespace App\Services;

class PhoneNumber
{
    public static function normalize(?string $raw, string $countryCode): ?string
    {
        if ($raw === null) {
            return null;
        }

        $international = str_starts_with(trim($raw), '+');
        $digits = preg_replace('/\D/', '', $raw) ?? '';

        if (strlen($digits) < 7) {
            return null;
        }

        if ($international) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, $countryCode) && strlen($digits) > 10) {
            return '+'.$digits;
        }

        return '+'.$countryCode.ltrim($digits, '0');
    }
}

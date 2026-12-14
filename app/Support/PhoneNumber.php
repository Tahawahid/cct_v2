<?php

namespace App\Support;

class PhoneNumber
{
    public static function digits(?string $value): string
    {
        if ($value === null || trim($value) === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    public static function format(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $digits = self::digits($value);

        if (strlen($digits) === 10) {
            return sprintf('(%s) %s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 4));
        }

        return trim($value);
    }
}

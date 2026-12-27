<?php

namespace App\Support;

/** US Social Security numbers are written as 123-45-6789. */
final class Ssn
{
    public static function format(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);

        return strlen($digits) === 9 ? substr($digits, 0, 3).'-'.substr($digits, 3, 2).'-'.substr($digits, 5) : trim($value);
    }
}

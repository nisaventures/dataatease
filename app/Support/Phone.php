<?php

namespace App\Support;

/**
 * Phone numbers are written as +CC-123-456-1234, or 123-456-1234 when no
 * country code was given. A number that does not have a 10-digit local part
 * (too short, or a national number starting with 0) is kept as typed.
 */
final class Phone
{
    public static function format(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim($value);
        if ($text === '') {
            return '';
        }

        $ext = null;
        if (preg_match('/^(.*?\d.*?)\s*(?:,|ext\.?|extension|x|#)\s*(\d{1,6})$/i', $text, $m) && strlen(preg_replace('/\D/', '', $m[1])) >= 10) {
            [$text, $ext] = [trim($m[1]), $m[2]];
        }
        if (preg_match('/[^0-9+().\-\s\/]/', $text)) {
            return trim($value);
        }

        $plus = str_starts_with($text, '+') || str_starts_with($text, '00');
        $digits = preg_replace('/\D/', '', $text);
        if (str_starts_with($text, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) < 10 || strlen($digits) > 15 || (! $plus && strlen($digits) > 10 && str_starts_with($digits, '0'))) {
            return trim($value);
        }

        $local = substr($digits, -10);
        $code = substr($digits, 0, -10);
        $out = ($code !== '' ? '+'.$code.'-' : '').substr($local, 0, 3).'-'.substr($local, 3, 3).'-'.substr($local, 6);

        return $ext ? $out.' ext. '.$ext : $out;
    }
}

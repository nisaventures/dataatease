<?php

namespace App\Support;

/** Exact money arithmetic in whole cents (no floating-point drift, no extensions needed). */
final class Money
{
    public static function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function decimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Quantity × unit price, rounded half up to the cent. */
    public static function times(mixed $quantity, mixed $unitPrice): int
    {
        return (int) round(((float) $quantity) * self::cents($unitPrice));
    }

    public static function format(mixed $amount, string $currency = 'USD'): string
    {
        $cents = self::cents($amount);
        $symbol = $currency === 'USD' ? '$' : $currency.' ';

        return ($cents < 0 ? '-' : '').$symbol.number_format(abs($cents) / 100, 2);
    }
}

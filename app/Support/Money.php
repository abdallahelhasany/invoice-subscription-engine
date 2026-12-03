<?php

namespace App\Support;

final class Money
{
    public static function format(int $cents, ?string $currency = null): string
    {
        $currency ??= config('billing.currency');
        $symbol = match ($currency) {
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            default => $currency.' ',
        };
        $sign = $cents < 0 ? '-' : '';

        return $sign.$symbol.number_format(abs($cents) / 100, 2);
    }

    /** Integer cents of $cents * $numerator / $denominator, rounded half up, without float drift. */
    public static function ratio(int $cents, int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            return 0;
        }

        return intdiv($cents * $numerator * 2 + $denominator, $denominator * 2);
    }
}

<?php

namespace App\Support;

class Quantity
{
    /**
     * Round a quantity to the precision used by stock and sales records.
     */
    public static function round(float|int|string|null $value): float
    {
        return round((float) $value, 2);
    }

    /**
     * Format a quantity for display without unnecessary trailing zeros.
     */
    public static function format(float|int|string|null $value): string
    {
        $formatted = number_format(self::round($value), 2, '.', '');

        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }
}

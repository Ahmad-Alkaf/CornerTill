<?php

namespace App\Support;

/** Amounts of money in cents: whole numbers, so that a sum has no rounding error. */
class Money
{
    public static function cents(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /** The amount for a message, as the pages show it: 1,234.5 */
    public static function format(int $cents): string
    {
        $text = number_format($cents / 100, 2);
        return rtrim(rtrim($text, '0'), '.');
    }
}

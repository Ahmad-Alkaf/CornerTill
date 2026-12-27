<?php

namespace App\Support;

/** Amounts of money in cents: whole numbers, so that a sum has no rounding error. */
class Money
{
    public static function cents(float|int|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /** The amount for a message, as the pages show it (Num.tsx): 1,234.5 or, with a currency, $ 1,234.5 */
    public static function format(int $cents, ?string $currency = null): string
    {
        $text = rtrim(rtrim(number_format($cents / 100, 2), '0'), '.');
        $symbol = Currency::normalize($currency, null);
        return match ($symbol) {
            null, '' => $text,
            // Always left of the number, also in Arabic: an isolated left-to-right text.
            Currency::SAUDI_RIYAL_SIGN => "\u{2066}{$symbol}\u{A0}{$text}\u{2069}",
            default => "{$symbol}\u{202F}{$text}",
        };
    }
}

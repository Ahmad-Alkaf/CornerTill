<?php

namespace App\Support;

use Normalizer;

/** The name that a shop writes on a bill that is not paid yet. */
class CustomerName
{
    /** The largest number of letters. */
    public const MAX = 100;

    /** Letters that people write in more than one way. The marks (أ إ آ ؤ ئ) are removed before. */
    private const LETTERS = [
        'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ی' => 'ي', 'ک' => 'ك', 'ـ' => '',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ',' => ' ', '،' => ' ', '-' => ' ',
    ];

    /** The name to store: one line, one space between the words, no direction marks. Null: no name. */
    public static function clean(?string $name): ?string
    {
        $name = mb_scrub($name ?? '', 'UTF-8');
        // A direction mark can turn the text around the name.
        $name = preg_replace('/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $name);
        $name = trim(preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $name));
        return preg_match('/[^\p{Z}\p{C}\p{Mn}]/u', $name) ? $name : null;
    }

    /**
     * The name for a comparison and for the search. Two names with the same key are one customer.
     * The browser has the same function (nameKey() in resources/js/Utilities/customerName.ts);
     * tests/customer-names.json has the names for the tests of both.
     */
    public static function key(?string $name): string
    {
        $lower = mb_strtolower(mb_scrub($name ?? '', 'UTF-8'), 'UTF-8');
        // Without accents, Arabic vowel marks and hamza, and characters that nobody sees.
        $key = preg_replace('/[\p{Mn}\p{Cf}]/u', '', Normalizer::normalize($lower, Normalizer::FORM_KD));
        $key = trim(preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', strtr($key, self::LETTERS)));
        // A name can be only a hyphen.
        return mb_substr($key === '' ? trim($lower) : $key, 0, self::MAX);
    }
}

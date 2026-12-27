<?php

namespace App\Support;

use Normalizer;

/** The name that a shop writes on a bill that is not paid yet. */
class CustomerName
{
    /** The largest number of letters. */
    public const MAX = 100;

    /**
     * Arabic vowel marks and hamza, which many people do not write, and characters that nobody
     * sees. The marks of other scripts stay, because they can make the name of another person
     * (राज and राजू, Hùng and Hưng).
     */
    private const NOT_COMPARED = '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E4}\x{06E7}\x{06E8}\x{06EA}-\x{06ED}\x{08CA}-\x{08E1}\x{08E3}-\x{08FF}\x{034F}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}\p{Cf}]/u';

    /** Letters that people write in more than one way. The marks (أ إ آ ؤ ئ) are removed before. */
    private const LETTERS = [
        "i\u{0307}" => 'i', // İ in lower case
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
        $key = preg_replace(self::NOT_COMPARED, '', Normalizer::normalize($lower, Normalizer::FORM_KD));
        $key = Normalizer::normalize(strtr($key, self::LETTERS), Normalizer::FORM_C);
        $key = trim(preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $key));
        // A name can be only a hyphen.
        return mb_substr($key === '' ? trim($lower) : $key, 0, self::MAX);
    }
}

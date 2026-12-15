<?php

namespace App\Support;

/**
 * The amount in words in Russian («Одна тысяча рублей 00 копеек») for the
 * invoice documents: the first letter is capital, like in the classic
 * invoices. Rubles are masculine, kopecks are feminine; the words of the
 * groups follow the tail of the number (один рубль, два рубля, пять рублей).
 */
class MoneyToWords
{
    /** Index by the digit; the zero is unused (the zero is «ноль» itself). */
    private const UNITS_MASC = ['', 'один', 'два', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять'];

    private const UNITS_FEM = ['', 'одна', 'две', 'три', 'четыре', 'пять', 'шесть', 'семь', 'восемь', 'девять'];

    private const TEENS = ['десять', 'одиннадцать', 'двенадцать', 'тринадцать', 'четырнадцать', 'пятнадцать', 'шестнадцать', 'семнадцать', 'восемнадцать', 'девятнадцать'];

    private const TENS = ['', '', 'двадцать', 'тридцать', 'сорок', 'пятьдесят', 'шестьдесят', 'семьдесят', 'восемьдесят', 'девяносто'];

    private const HUNDREDS = ['', 'сто', 'двести', 'триста', 'четыреста', 'пятьсот', 'шестьсот', 'семьсот', 'восемьсот', 'девятьсот'];

    /**
     * The groups of three digits: [one, few, many, feminine]. The first entry
     * is the rubles itself, the rest are the named groups (тысяча — feminine).
     *
     * @var list<array{string, string, string, bool}>
     */
    private const GROUPS = [
        ['рубль', 'рубля', 'рублей', false],
        ['тысяча', 'тысячи', 'тысяч', true],
        ['миллион', 'миллиона', 'миллионов', false],
    ];

    /**
     * Kopecks → «Пять тысяч семьсот пятьдесят рублей 50 копеек».
     */
    public static function format(int $kopecks): string
    {
        $rubles = intdiv($kopecks, 100);
        $coins = $kopecks % 100;

        $text = self::number($rubles)
            .' '.self::forms($rubles, self::GROUPS[0])
            .' '.sprintf('%02d', $coins).' '.self::forms($coins, ['копейка', 'копейки', 'копеек']);

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    /**
     * An integer in words by the groups of three digits: 5 750 005 → «пять
     * миллионов семьсот пятьдесят тысяч пять».
     */
    private static function number(int $n): string
    {
        if ($n === 0) {
            return 'ноль';
        }

        $parts = [];

        for ($group = count(self::GROUPS) - 1; $group >= 0; $group--) {
            $value = intdiv($n, 1000 ** $group) % 1000;

            if ($value === 0) {
                continue;
            }

            // The word of the lowest group (рубль…) adds the caller — the
            // kopecks tail never follows the «рубль» of the triplet.
            $parts[] = self::triplet($value, self::GROUPS[$group][3]);

            if ($group > 0) {
                $parts[] = self::forms($value, self::GROUPS[$group]);
            }
        }

        return implode(' ', $parts);
    }

    /**
     * 705 → «семьсот пять»; 3 → «три» (feminine — «три тысячи»).
     */
    private static function triplet(int $n, bool $feminine): string
    {
        $parts = [];

        $hundred = intdiv($n, 100);
        if ($hundred > 0) {
            $parts[] = self::HUNDREDS[$hundred];
        }

        $tail = $n % 100;
        if ($tail >= 10 && $tail < 20) {
            $parts[] = self::TEENS[$tail - 10];
        } else {
            $ten = intdiv($tail, 10);
            if ($ten > 1) {
                $parts[] = self::TENS[$ten];
            }

            $unit = $tail % 10;
            if ($unit > 0) {
                $parts[] = $feminine ? self::UNITS_FEM[$unit] : self::UNITS_MASC[$unit];
            }
        }

        return implode(' ', $parts);
    }

    /**
     * The noun form by the number: 1 рубль, 2–4 рубля, 5–20 рублей (11–14 —
     * many, like 11 рублей).
     *
     * @param  array{string, string, string, bool}  $group
     */
    private static function forms(int $n, array $group): string
    {
        [$one, $few, $many] = $group;

        $tail = $n % 10;
        $tens = $n % 100;

        if ($tail === 1 && $tens !== 11) {
            return $one;
        }

        if ($tail >= 2 && $tail <= 4 && ($tens < 12 || $tens > 14)) {
            return $few;
        }

        return $many;
    }
}

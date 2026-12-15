<?php

namespace Tests\Unit;

use App\Support\MoneyToWords;
use PHPUnit\Framework\TestCase;

/**
 * The sum in words for the invoice documents: the classic forms (один рубль,
 * две тысячи, одиннадцать рублей) and the kopecks always by two digits.
 */
class MoneyToWordsTest extends TestCase
{
    public function test_formats_the_roubles_and_the_kopecks_in_words(): void
    {
        $this->assertSame('Ноль рублей 00 копеек', MoneyToWords::format(0));
        $this->assertSame('Один рубль 00 копеек', MoneyToWords::format(100));
        $this->assertSame('Две тысячи рублей 00 копеек', MoneyToWords::format(200000));
        $this->assertSame('Одна тысяча рублей 00 копеек', MoneyToWords::format(100000));
    }

    public function test_the_noun_forms_follow_the_tail_of_the_number(): void
    {
        $this->assertSame('Двадцать один рубль 05 копеек', MoneyToWords::format(2105));
        $this->assertSame('Одиннадцать рублей 11 копеек', MoneyToWords::format(1111));
        $this->assertSame('Три тысячи рублей 00 копеек', MoneyToWords::format(300000));
        $this->assertSame('Два миллиона рублей 00 копеек', MoneyToWords::format(200000000));
    }

    public function test_a_mixed_sum_like_in_the_feedback_example(): void
    {
        // 5750,50 ₽ — сумма из примера правки счёта.
        $this->assertSame('Пять тысяч семьсот пятьдесят рублей 50 копеек', MoneyToWords::format(575050));
    }
}

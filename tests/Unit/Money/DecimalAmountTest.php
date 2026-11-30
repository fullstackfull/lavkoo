<?php

namespace Tests\Unit\Money;

use App\Services\Money\DecimalAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * {@see DecimalAmount::same()} — is one amount the same money as another, whatever each one's representation?
 *
 * The cases below are the representations this platform actually produces: a `DECIMAL(16,2)` answering `"50.50"`, the
 * same column answering `"50.50000000000000000000"` once `2026_05_07_000001` has widened it, SQLite answering `50.5`
 * because it declares no scale, a cast model attribute answering the float `50.5`, and whatever an HTML form posts.
 *
 * No float arithmetic and no assumed number of decimals: the Kuwaiti dinar has three, so a comparison rounded to the
 * halala — which is what `App\Services\MyFatoorah\Money::equal()` does, correctly, for a two-decimal gateway — would
 * call 1.234 and 1.235 KWD the same money. The KWD pair below is the case that pins it.
 */
class DecimalAmountTest extends TestCase
{
    /** @return array<string, array{0: string|float|int|null, 1: string|float|int|null}> */
    public static function theSameMoney(): array
    {
        return [
            'two decimals against a float' => ['50.50', 50.5],
            'twenty decimals against two' => ['50.50000000000000000000', '50.50'],
            'twenty decimals against a short string' => ['50.50000000000000000000', '50.5'],
            'three trailing zeros' => ['50.500', '50.5'],
            'an integer against a decimal' => [300, '300.00'],
            'zero written twenty ways' => [0, '0.00000000000000000000'],
            'null is nothing' => [null, 0],
            'empty is nothing' => ['', '0.00'],
            'a leading zero' => ['050.50', '50.5'],
            'a signed amount' => ['-50.50', -50.5],
            'a fils amount against its padded self' => ['1.234', '1.2340'],
            'a tenth' => ['0.1', '0.10'],
            'an amount larger than a float prints plainly' => ['12345678901234.56', '12345678901234.5600'],
        ];
    }

    /** @return array<string, array{0: string|float|int|null, 1: string|float|int|null}> */
    public static function differentMoney(): array
    {
        return [
            'a halala apart' => ['50.50', '50.51'],
            'a fils apart, which a two-decimal comparison would miss' => ['1.234', '1.235'],
            'a sign apart' => ['50.50', '-50.50'],
            'an order of magnitude apart' => ['50.50', '505.0'],
            'nothing against something' => [null, '0.01'],
            'a twentieth decimal apart' => ['50.50000000000000000001', '50.50000000000000000002'],
        ];
    }

    #[DataProvider('theSameMoney')]
    public function test_two_spellings_of_one_amount_are_the_same_money(string|float|int|null $left, string|float|int|null $right): void
    {
        $this->assertTrue(DecimalAmount::same($left, $right));
        $this->assertTrue(DecimalAmount::same($right, $left), 'and the comparison does not depend on the order');
    }

    #[DataProvider('differentMoney')]
    public function test_two_amounts_are_not_the_same_money(string|float|int|null $left, string|float|int|null $right): void
    {
        $this->assertFalse(DecimalAmount::same($left, $right));
        $this->assertFalse(DecimalAmount::same($right, $left), 'and the comparison does not depend on the order');
    }

    /** Every amount is the same money as itself, whichever way it is written. */
    public function test_an_amount_is_the_same_money_as_itself(): void
    {
        foreach (['50.50', 50.5, 0, null, '', '-1.005', 300, '0.00000000000000000001'] as $amount) {
            $this->assertTrue(DecimalAmount::same($amount, $amount), var_export($amount, true) . ' must equal itself');
        }
    }
}

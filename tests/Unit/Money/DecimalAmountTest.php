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
            'a leading zero' => ['050.50', '50.5'],
            'a signed amount' => ['-50.50', -50.5],
            'a fils amount against its padded self' => ['1.234', '1.2340'],
            'a KWD fils as text against the float nearest it' => ['1.234', 1.234],
            'a two-decimal amount against the float nearest it' => ['40.00', 40.0],
            'a tenth as text against the float nearest it' => ['0.1', 0.1],
            'a third fils' => ['0.003', '0.0030'],
            'a negative zero is zero' => ['-0.00', 0],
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
            'nothing against nothing is still not an amount' => [null, ''],
            'a twentieth decimal apart' => ['50.50000000000000000001', '50.50000000000000000002'],
            'a KWD fils apart, as text against a float' => ['1.235', 1.234],
            'a float that is not the decimal it looks like' => ['0.3', 0.1 + 0.2],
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

    /** Every real amount is the same money as itself, whichever way it is written. */
    public function test_an_amount_is_the_same_money_as_itself(): void
    {
        foreach (['50.50', 50.5, 0, '-1.005', 300, '0.00000000000000000001', '1.234'] as $amount) {
            $this->assertTrue(DecimalAmount::same($amount, $amount), var_export($amount, true) . ' must equal itself');
        }
    }

    // ---- nothing is coerced to zero (owner's rule, 2026-11-30) -------------------------------------------------------

    /**
     * **`null` is the absence of a figure, not a zero**, and neither is an empty string or anything that is not a
     * decimal number. An amount that is not an amount equals nothing -- not even itself, because there is no amount
     * there to equal. Coercing it to `0` would let a missing value match an empty wallet.
     *
     * @return array<string, array{0: string|float|int|null}>
     */
    public static function notAmounts(): array
    {
        return [
            'null' => [null],
            'an empty string' => [''],
            'whitespace' => ['   '],
            'a word' => ['abc'],
            'a bare point' => ['.'],
            'a sign alone' => ['-'],
            'scientific notation' => ['1e5'],
            'a number with a thousands separator' => ['1,234.00'],
            'a currency code beside it' => ['40.00 SAR'],
            'two points' => ['1.2.3'],
            'NAN' => [NAN],
            'INF' => [INF],
        ];
    }

    #[DataProvider('notAmounts')]
    public function test_what_is_not_an_amount_is_never_equal_to_zero_or_to_anything(string|float|int|null $notAnAmount): void
    {
        $this->assertFalse(DecimalAmount::isAmount($notAnAmount));
        $this->assertNull(DecimalAmount::canonical($notAnAmount));

        foreach ([0, '0', '0.00', 40.0, '40.00', null, ''] as $other) {
            $this->assertFalse(DecimalAmount::same($notAnAmount, $other), 'must not equal ' . var_export($other, true));
            $this->assertFalse(DecimalAmount::same($other, $notAnAmount), 'and not in the other order either');
        }

        $this->assertFalse(DecimalAmount::same($notAnAmount, $notAnAmount), 'not even itself: there is no amount there');
    }

    /** Every spelling of zero IS an amount, and they are all the same one. */
    public function test_zero_is_an_amount(): void
    {
        foreach (['0', '0.00', '0.00000000000000000000', 0, 0.0, '-0.00', '+0', '.0'] as $zero) {
            $this->assertTrue(DecimalAmount::isAmount($zero), var_export($zero, true) . ' is an amount');
            $this->assertSame('0', DecimalAmount::canonical($zero));
            $this->assertTrue(DecimalAmount::same($zero, '0'));
        }
    }

    // ---- the float conversion the owner caught -----------------------------------------------------------------------

    /**
     * **The bug this class shipped with, pinned so it cannot come back.** The first version rendered a float with
     * `sprintf('%.20F')`, which prints the float's binary expansion: `1.23399999999999998579` for the float nearest
     * 1.234. So a Kuwaiti fils amount posted as a number never matched the same amount stored as text.
     *
     * A float is rendered by its shortest round-trip decimal now. The second assertion is the honest half: a float
     * that genuinely is not the decimal it resembles still compares unequal, because it is not the same money.
     */
    public function test_a_float_is_read_as_the_decimal_it_round_trips_to_and_not_as_its_binary_expansion(): void
    {
        $this->assertSame('1.234', DecimalAmount::canonical(1.234), 'not 1.23399999999999998579');
        $this->assertSame('1.234', sprintf('%s', DecimalAmount::canonical('1.234')));
        $this->assertTrue(DecimalAmount::same('1.234', 1.234));

        $this->assertSame('0.30000000000000004', DecimalAmount::canonical(0.1 + 0.2), 'and a float that is not the decimal says so');
        $this->assertFalse(DecimalAmount::same('0.3', 0.1 + 0.2));
    }

    /** Three decimals and two, side by side: the rule rounds to neither. */
    public function test_the_rule_rounds_to_no_number_of_decimals(): void
    {
        $this->assertTrue(DecimalAmount::same('40.00', '40'), 'two decimals: 40.00 is 40');
        $this->assertTrue(DecimalAmount::same('1.230', '1.23'), 'three: a trailing zero is not a fils');
        $this->assertFalse(DecimalAmount::same('1.234', '1.23'), 'but a fils is');
        $this->assertFalse(DecimalAmount::same('1.234', '1.2345'), 'and so is a tenth of one');
    }
}

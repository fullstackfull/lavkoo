<?php

namespace Tests\Unit\MyFatoorah;

use App\Services\MyFatoorah\Money;
use Tests\TestCase;

/**
 * Comparing two amounts, and the two figures an invoice is created from.
 *
 * This decides what a payment is charged and whether a captured payment is accepted, so "close enough" is not good enough in either
 * direction: a false mismatch flags a correct payment for a human, and a false match releases an order that was underpaid.
 *
 * **Every case here is the SHIPPED state of the switch**, which is off, and the figures are the ones this class answered before it was
 * given a currency at all -- that is the point of them. `Tests\Feature\MyFatoorah\TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest`
 * is where the switch is turned on, over the real initiation and verification paths. The currency is passed as `null` wherever a case is
 * about the arithmetic rather than about a currency, because that is what a caller with no currency recorded passes and it reads as the
 * question it is.
 *
 * It extends the application's own test case rather than a bare PHPUnit one because {@see Money::places()} reads a configuration row. That
 * is a change from when this class read none: a unit test with no container would answer whatever the process happened to have bound, and
 * an order-dependent money test is worse than no money test.
 */
class MoneyTest extends TestCase
{
    public function test_amounts_that_are_the_same_compare_equal_whatever_their_form(): void
    {
        $this->assertTrue(Money::equal('150.00', 150.0, null));
        $this->assertTrue(Money::equal('150', '150.00', null));
        $this->assertTrue(Money::equal(150, '150.000', null));
        $this->assertTrue(Money::equal('0.00', 0, null));
    }

    public function test_a_difference_of_one_halala_is_not_equal(): void
    {
        $this->assertFalse(Money::equal('150.00', '150.01', null));
        $this->assertFalse(Money::equal('150.00', '149.99', null));
    }

    /**
     * The float trap this class exists for: 1.15 is stored slightly below 1.15, so (int) (1.15 * 100) is
     * 114. Casting without rounding would read a correct payment as a halala short.
     */
    public function test_amounts_that_are_not_exact_in_binary_still_compare_correctly(): void
    {
        foreach (['1.15', '2.675', '0.07', '8.20', '1234.35', '19.99', '0.29'] as $amount) {
            $this->assertTrue(Money::equal($amount, (float) $amount, null), "{$amount} should equal itself");
        }

        $this->assertTrue(Money::equal('1.15', 1.15, null));
        $this->assertTrue(Money::equal(0.1 + 0.2, '0.30', null));
    }

    public function test_format_always_gives_two_decimals_with_no_separators(): void
    {
        $this->assertSame('150.00', Money::format('150', null));
        $this->assertSame('150.00', Money::format(150.0, null));
        $this->assertSame('1234.35', Money::format('1234.345', null));
        $this->assertSame('0.00', Money::format(null, null));
        $this->assertSame('0.00', Money::format('', null));
        // No thousands separator: the value goes into a decimal column and into an API body.
        $this->assertStringNotContainsString(',', Money::format(1234567.89, null));
    }

    public function test_a_null_amount_is_zero_rather_than_an_error(): void
    {
        $this->assertTrue(Money::equal(null, 0, null));
        $this->assertTrue(Money::equal(null, '0.00', null));
        $this->assertFalse(Money::equal(null, '0.01', null));
    }

    /**
     * The invoice is created and stored at two decimals, which is what `PaymentInitiationService` did inline before these two methods
     * existed. The 10.234 case is the four fils of every dinar basket that are not charged while the switch is off.
     */
    public function test_the_invoice_amount_is_two_decimals_as_it_always_was(): void
    {
        $this->assertSame(150.0, Money::asCharged('150.00', null));
        $this->assertSame(10.23, Money::asCharged('10.234', 'KWD'));
        $this->assertSame(10.01, Money::asCharged('10.005', 'KWD'), 'round(), half up, which is what this path has always done');

        $this->assertSame('150.00', Money::asStored(150.0, null));
        $this->assertSame('10.23', Money::asStored(Money::asCharged('10.234', 'KWD'), 'KWD'));
    }

    /**
     * The currency makes no difference while the switch is off, and that is the whole promise of shipping it off.
     *
     * A dinar is named explicitly, because it is the currency that moves when the switch is turned on; if these answers ever differ from
     * the riyal's while the row says false, the switch has stopped being a switch.
     */
    public function test_a_dinar_is_counted_in_hundredths_while_the_switch_is_off(): void
    {
        $this->assertFalse((bool) config(Money::SWITCH), 'the shipped state of this row, read rather than assumed');

        $this->assertSame(Money::TWO_PLACES, Money::places('KWD'));
        $this->assertSame(Money::TWO_PLACES, Money::places('BHD'));
        $this->assertSame(Money::TWO_PLACES, Money::places('OMR'));
        $this->assertSame(Money::TWO_PLACES, Money::places('SAR'));

        $this->assertSame('10.23', Money::format('10.234', 'KWD'), 'the third decimal an operator is not shown');
        $this->assertTrue(Money::equal('10.234', '10.23', 'KWD'), 'the four fils this check cannot see');
        $this->assertTrue(Money::equal('10.229', '10.234', 'KWD'), 'and the five fils short that read as exact');
    }

    /** An unrecorded currency is two places, so a riyal figure is never read at a dinar's scale by accident. */
    public function test_an_amount_with_no_currency_is_two_places(): void
    {
        $this->assertSame(Money::TWO_PLACES, Money::places(null));
        $this->assertSame(Money::TWO_PLACES, Money::places(''));
        $this->assertSame(Money::TWO_PLACES, Money::places('   '));
    }
}

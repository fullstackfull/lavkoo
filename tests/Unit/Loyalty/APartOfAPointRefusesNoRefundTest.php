<?php

namespace Tests\Unit\Loyalty;

use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An order gives whole points, and each of its lines records its share to the last decimal. A basket of 38 dinars gives none, and records 0.149 of one: a customer without
 * points is not to be told that they hold too few to give the goods back.
 */
class APartOfAPointRefusesNoRefundTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function everyRule(): array
    {
        return [
            'as it ships' => [WhenARefundWouldTakePointsBelowZero::ALLOW_AS_TODAY],
            'refuse' => [WhenARefundWouldTakePointsBelowZero::REFUSE],
            'clamp' => [WhenARefundWouldTakePointsBelowZero::CLAMP_TO_ZERO],
        ];
    }

    #[DataProvider('everyRule')]
    public function test_a_part_of_a_point_nobody_was_given_neither_refuses_a_refund_nor_is_owed(string $rule): void
    {
        config(['gcc.loyalty.when_a_refund_would_take_points_below_zero' => $rule]);

        $this->assertFalse(WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: 0.0, wanted: 0.149));
        $this->assertNull(WhenARefundWouldTakePointsBelowZero::debitFor(held: 0.0, debit: 0.149), 'nothing is there, so nothing is written');
        $this->assertFalse(WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: 3.0, wanted: 3.4));
        $this->assertSame(3.0, WhenARefundWouldTakePointsBelowZero::debitFor(held: 3.0, debit: 3.4));
        $this->assertSame(3.4, WhenARefundWouldTakePointsBelowZero::debitFor(held: 5.0, debit: 3.4), 'who holds enough gives back what the line recorded');
    }

    public function test_a_whole_point_that_is_missing_is_still_the_owners_rule(): void
    {
        config(['gcc.loyalty.when_a_refund_would_take_points_below_zero' => WhenARefundWouldTakePointsBelowZero::ALLOW_AS_TODAY]);
        $this->assertTrue(WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: 2.0, wanted: 3.4));
        $this->assertSame(3.4, WhenARefundWouldTakePointsBelowZero::debitFor(held: 2.0, debit: 3.4));

        config(['gcc.loyalty.when_a_refund_would_take_points_below_zero' => WhenARefundWouldTakePointsBelowZero::REFUSE]);
        $this->assertNull(WhenARefundWouldTakePointsBelowZero::debitFor(held: 2.0, debit: 3.4));
    }
}

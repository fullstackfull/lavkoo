<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\HowASumCameToBe;
use PHPUnit\Framework\TestCase;

/** Every part begins where the one before it ended, and the last line reaches exactly as high as what is left. */
final class HowASumCameToBeTest extends TestCase
{
    public function test_a_part_begins_where_the_one_before_it_ended(): void
    {
        $drawn = HowASumCameToBe::drawn(parts: ['sold' => ['amount' => 60], 'commission' => ['amount' => '40.00'], 'given' => ['amount' => 25, 'isTakenAway' => true], 'tax' => ['amount' => 0]]);

        self::assertSame(['from' => 0.0, 'tall' => 60.0, 'until' => 60.0, 'isTakenAway' => false, 'isNothing' => false], $drawn['parts']['sold']);
        self::assertSame(['from' => 60.0, 'tall' => 40.0, 'until' => 100.0, 'isTakenAway' => false, 'isNothing' => false], $drawn['parts']['commission']);
        self::assertSame(['from' => 75.0, 'tall' => 25.0, 'until' => 75.0, 'isTakenAway' => true, 'isNothing' => false], $drawn['parts']['given']);
        self::assertTrue($drawn['parts']['tax']['isNothing']);
        self::assertSame(['from' => 0.0, 'tall' => 75.0, 'until' => 75.0, 'isBelow' => false], $drawn['sum']);
    }

    public function test_a_sum_that_is_lost_hangs_below_the_ground(): void
    {
        $drawn = HowASumCameToBe::drawn(parts: ['sold' => ['amount' => 50], 'refunded' => ['amount' => 100, 'isTakenAway' => true]]);

        self::assertSame(50.0, $drawn['ground']);
        self::assertSame(['from' => 0.0, 'tall' => 50.0, 'until' => 0.0, 'isBelow' => true], $drawn['sum']);
    }

    public function test_of_nothing_nothing_is_drawn(): void
    {
        $drawn = HowASumCameToBe::drawn(parts: ['sold' => ['amount' => 0]]);

        self::assertSame(0.0, $drawn['parts']['sold']['tall']);
        self::assertSame(['from' => 0.0, 'tall' => 0.0, 'until' => 0.0, 'isBelow' => false], $drawn['sum']);
        self::assertSame([], HowASumCameToBe::drawn(parts: [])['parts']);
    }
}

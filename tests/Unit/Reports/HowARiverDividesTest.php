<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\HowARiverDivides;
use PHPUnit\Framework\TestCase;

/** What the drawing of the vendors' money says: how much of what came in is left, and that nothing is drawn that is not there. */
final class HowARiverDividesTest extends TestCase
{
    public function test_what_is_left_is_what_came_in_less_what_went_out(): void
    {
        $river = HowARiverDivides::drawn(sources: ['orders' => 60, 'shipping' => '40.0', 'tax' => 0], branches: ['commission' => 20, 'refund' => 0]);

        self::assertSame(80.0, $river['left']);
        self::assertNotNull($river['stream']);
        self::assertNotNull($river['sources']['orders']['path']);
        self::assertNull($river['sources']['tax']['path'], 'No water where nothing came from.');
        self::assertNull($river['branches']['refund']['path']);
    }

    public function test_more_can_not_leave_than_came(): void
    {
        self::assertSame(0.0, HowARiverDivides::drawn(sources: ['orders' => 10], branches: ['refund' => 30])['left']);
    }

    public function test_a_period_without_a_sale_has_no_river(): void
    {
        $river = HowARiverDivides::drawn(sources: ['orders' => 0], branches: ['refund' => 0]);

        self::assertNull($river['stream']);
        self::assertSame(0.0, $river['left']);
        self::assertSame(50.0, $river['sources']['orders']['at']);
    }
}

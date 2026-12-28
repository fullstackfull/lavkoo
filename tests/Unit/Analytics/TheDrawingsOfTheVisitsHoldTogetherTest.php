<?php

namespace Tests\Unit\Analytics;

use App\Services\Analytics\Reporting\FloorPlan;
use App\Services\Analytics\Reporting\OutOfAHundred;
use App\Services\Analytics\Reporting\VisitsAsRivers;
use App\Services\Analytics\Reporting\WaysThroughTheShop;
use App\Services\Analytics\Reporting\WhenTheShopIsBusy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The shapes the analytics pages draw: whatever is counted, nothing is lost on the way into the picture and nothing is drawn that nobody counted. */
class TheDrawingsOfTheVisitsHoldTogetherTest extends TestCase
{
    /** @param list<int> $counts */
    #[DataProvider('crowds')]
    public function test_a_hundred_people_are_always_a_hundred(array $counts): void
    {
        $people = OutOfAHundred::of($counts);

        $this->assertSame(100, array_sum($people));
        foreach ($counts as $place => $count) {
            $this->assertSame($count > 0, $people[$place] > 0, 'who was there is seen, and nobody else');
        }
    }

    public static function crowds(): array
    {
        return ['thirds' => [[1, 1, 1]], 'one of many' => [[100000, 1, 1]], 'nobody of a kind' => [[7, 0, 3]], 'only one kind' => [[42]], 'rounding up' => [[995, 2, 1, 1, 1]]];
    }

    public function test_where_nobody_came_nobody_is_drawn(): void
    {
        $this->assertSame([0, 0], OutOfAHundred::of([0, 0]));
    }

    public function test_the_rooms_fill_the_floor_and_are_as_large_as_their_visits(): void
    {
        $sizes = [4019, 2556, 1288, 705, 542, 449, 277];
        $rooms = FloorPlan::of(sizes: $sizes, wide: 2.6);

        $this->assertCount(count($sizes), $rooms);
        foreach ($rooms as $place => $room) {
            $this->assertEqualsWithDelta(100 * $sizes[$place] / array_sum($sizes), $room['w'] * $room['h'] / 100, .05);
            $this->assertLessThanOrEqual(100.05, $room['x'] + $room['w']);
            $this->assertLessThanOrEqual(100.05, $room['y'] + $room['h']);
        }
        $this->assertSame([], FloorPlan::of(sizes: [], wide: 2.6));
    }

    public function test_every_visit_of_a_river_reaches_one_mouth(): void
    {
        $rows = array_map(static fn (int $place): array => ['key' => "source-{$place}", 'sessions' => 100 - 10 * $place, 'bounce_rate' => 40, 'orders' => 5], range(0, 8));
        $drawn = VisitsAsRivers::drawn(rows: [...$rows, ['key' => 'nobody', 'sessions' => 0, 'bounce_rate' => null, 'orders' => 0]], bought: array_fill_keys(array_column($rows, 'key'), 5));
        $visits = array_sum(array_column($rows, 'sessions'));

        $this->assertCount(7, $drawn['springs'], 'the six largest, and the others together');
        $this->assertNull(end($drawn['springs'])['key']);
        $this->assertSame($visits, array_sum(array_column($drawn['springs'], 'visits')));
        $this->assertSame($visits, array_sum(array_column($drawn['mouths'], 'visits')));
        $this->assertSame($visits, array_sum(array_column($drawn['arms'], 'visits')));
        $this->assertSame(45, $drawn['mouths'][VisitsAsRivers::ORDERED]['visits']);
    }

    public function test_the_busiest_hour_is_named_and_a_quiet_week_has_none(): void
    {
        $week = array_fill(0, 7, array_fill(0, 24, 0));
        $this->assertNull(WhenTheShopIsBusy::highest($week));

        $week[4][21] = 6;
        $week[5][20] = 2;
        $this->assertSame(['day' => 4, 'hour' => 21, 'count' => 6, 'share' => 75.0], WhenTheShopIsBusy::highest($week));
    }

    #[DataProvider('pages')]
    public function test_a_page_is_told_by_its_kind(string $path, string $kind): void
    {
        $this->assertSame($kind, WaysThroughTheShop::kindOf($path));
    }

    public static function pages(): array
    {
        return array_map(static fn (string $path, string $kind): array => [$path, $kind], ['/', '/product/{slug}', '/products', '/shop-cart', '/checkout-payment', '/checkout-complete', '/blog/{slug}', '/somewhere'], ['home', 'product', 'list', 'cart', 'checkout', 'ordered', 'reading', 'other']);
    }
}

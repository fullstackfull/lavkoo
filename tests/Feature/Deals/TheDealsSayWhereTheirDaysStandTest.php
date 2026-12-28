<?php

namespace Tests\Feature\Deals;

use App\Models\FlashDeal;
use App\Services\Deals\DealCalendar;
use App\Services\Deals\DealsByTheirDays;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * The lists of the flash and the featured deals say how many run, rest, come and are over; each figure is the filter that shows exactly those
 * rows, and all rows are drawn on one strip of days (F-065). A day is a whole day, as the shop reads it: a deal still runs on the day it ends.
 */
class TheDealsSayWhereTheirDaysStandTest extends TestCase
{
    use BuildsStaffScopeWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->travelTo('2027-01-10 23:30:00');
        foreach ([
            ['LAST-DAY', '2027-01-01', '2027-01-10', 1, 'flash_deal'],
            ['FIRST-DAY', '2027-01-10', '2027-01-31', 1, 'flash_deal'],
            ['SWITCHED-OFF', '2026-12-20', '2027-01-11', 0, 'flash_deal'],
            ['IN-MARCH', '2027-03-01', '2027-03-04', 0, 'flash_deal'],
            ['TOMORROW', '2027-01-11', '2027-01-20', 1, 'flash_deal'],
            ['YESTERDAY', '2026-12-01', '2027-01-09', 1, 'flash_deal'],
            ['A-SHELF', '2027-01-01', '2027-01-10', 1, 'feature_deal'],
        ] as [$title, $start, $end, $status, $kind]) {
            FlashDeal::query()->insert(['title' => $title, 'start_date' => $start, 'end_date' => $end, 'status' => $status, 'deal_type' => $kind]);
        }
    }

    public function test_every_deal_of_a_kind_is_counted_once(): void
    {
        $this->assertSame(['running' => 2, 'resting' => 1, 'coming' => 2, 'over' => 1], DealsByTheirDays::count(kind: 'flash_deal'));
        $this->assertSame(['running' => 1, 'resting' => 0, 'coming' => 0, 'over' => 0], DealsByTheirDays::count(kind: 'feature_deal'));
    }

    public function test_a_figure_shows_exactly_the_rows_it_counted_and_each_row_says_the_same(): void
    {
        $expected = [
            DealsByTheirDays::RUNNING => ['LAST-DAY', 'FIRST-DAY'],
            DealsByTheirDays::RESTING => ['SWITCHED-OFF'],
            DealsByTheirDays::COMING => ['IN-MARCH', 'TOMORROW'],
            DealsByTheirDays::OVER => ['YESTERDAY'],
        ];

        foreach ($expected as $days => $titles) {
            $rows = DealsByTheirDays::narrow(deals: FlashDeal::query()->where('deal_type', 'flash_deal'), days: $days)->orderBy('id')->get();
            $this->assertSame($titles, $rows->pluck('title')->all());
            $this->assertSame([$days], $rows->map(static fn (FlashDeal $deal): string => DealsByTheirDays::stateOf(deal: $deal))->unique()->all());
        }
    }

    public function test_a_deal_counts_its_days_with_both_ends_and_those_that_are_over_before_today(): void
    {
        $length = static fn (string $title): array => DealsByTheirDays::lengthOf(deal: FlashDeal::query()->where('title', $title)->sole());

        $this->assertSame(['long' => 10, 'gone' => 9], $length('LAST-DAY'));
        $this->assertSame(['long' => 22, 'gone' => 0], $length('FIRST-DAY'));
        $this->assertSame(['long' => 10, 'gone' => 0], $length('TOMORROW'));
        $this->assertSame(['long' => 40, 'gone' => 40], $length('YESTERDAY'));
    }

    public function test_the_next_deal_is_the_one_that_begins_first(): void
    {
        $this->assertSame('TOMORROW', DealsByTheirDays::next(kind: 'flash_deal')?->title);
        $this->assertNull(DealsByTheirDays::next(kind: 'feature_deal'));
    }

    public function test_all_deals_are_drawn_on_one_strip_that_holds_today(): void
    {
        $deals = FlashDeal::query()->whereIn('title', ['LAST-DAY', 'FIRST-DAY'])->orderBy('id')->get();
        $calendar = DealCalendar::of(deals: $deals);

        $this->assertSame(0.0, $calendar->at(moment: Carbon::parse('2027-01-01')));
        $this->assertSame(100.0, $calendar->at(moment: Carbon::parse('2027-02-01')));
        $this->assertSame(['at' => 0.0, 'long' => round(10 / 31 * 100, 2), 'begins_before' => false, 'ends_after' => false, 'is_outside' => false], $calendar->place(deal: $deals[0]));
        $this->assertLessThanOrEqual(4, count($calendar->days()));
    }

    public function test_a_deal_that_is_far_away_leaves_the_strip_readable(): void
    {
        $deal = FlashDeal::query()->where('title', 'IN-MARCH')->first();
        $deal->start_date = '2028-01-01';
        $deal->end_date = '2028-01-04';

        $this->assertTrue(DealCalendar::of(deals: [$deal])->place(deal: $deal)['is_outside']);
    }

    public function test_a_running_deal_brings_the_products_a_customer_sees_in_it_and_the_one_that_ends_first_leads(): void
    {
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'SA');
        $this->insertStaffProduct(id: 3, country: 'SA');
        DB::table('products')->where('id', 3)->update(['status' => 0]);
        $first = FlashDeal::query()->where('title', 'LAST-DAY')->value('id');
        DB::table('flash_deal_products')->insert(array_map(static fn (int $product): array => ['flash_deal_id' => $first, 'product_id' => $product], [1, 2, 3]));

        $running = DealsByTheirDays::running(kind: 'flash_deal', products: 1);

        $this->assertSame(['LAST-DAY', 'FIRST-DAY'], $running->pluck('title')->all());
        $this->assertSame([2, 0], $running->pluck('active_products_count')->all());
        $this->assertSame([2], $running->first()->activeProducts->pluck('product_id')->all());
    }

    public function test_a_list_without_deals_has_nothing_to_say(): void
    {
        FlashDeal::query()->delete();

        $this->assertSame(['running' => 0, 'resting' => 0, 'coming' => 0, 'over' => 0], DealsByTheirDays::count(kind: 'flash_deal'));
        $this->assertCount(0, DealsByTheirDays::running(kind: 'flash_deal'));
        $this->assertLessThan(100, DealCalendar::of(deals: [])->at(moment: now()));
    }
}

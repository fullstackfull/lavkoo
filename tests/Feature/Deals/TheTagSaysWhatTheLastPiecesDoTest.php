<?php

namespace Tests\Feature\Deals;

use App\Models\Product;
use App\Models\StockClearanceProduct;
use App\Models\StockClearanceSetup;
use App\Services\Deals\DealsByTheirDays;
use App\Services\Deals\TheLastPieces;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The tag of the clearance page says when a customer meets the sale; it must say what `StockClearanceProduct::scopeCheckConfig` does. */
class TheTagSaysWhatTheLastPiecesDoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 11:00:00');
    }

    public function test_it_says_where_the_sale_stands_in_its_days_and_its_hours(): void
    {
        $this->assertSame(DealsByTheirDays::RUNNING, $this->stateOf([]));
        $this->assertSame(DealsByTheirDays::RESTING, $this->stateOf(['is_active' => 0]));
        $this->assertSame(DealsByTheirDays::COMING, $this->stateOf(['duration_start_date' => '2026-12-27 00:00:00']));
        $this->assertSame(DealsByTheirDays::OVER, $this->stateOf(['duration_end_date' => '2026-12-25 23:59:00']));
        $this->assertSame(DealsByTheirDays::RUNNING, $this->stateOf(['duration_end_date' => '2026-12-26 03:00:00']), 'The last day is a whole day.');
        $this->assertSame(DealsByTheirDays::RUNNING, $this->stateOf($this->between('10:00:00', '12:00:00')));
        $this->assertSame(TheLastPieces::ASLEEP, $this->stateOf($this->between('12:00:00', '20:00:00')));
        $this->assertSame(TheLastPieces::ASLEEP, $this->stateOf($this->between('22:00:00', '04:00:00')));
    }

    public function test_its_hours_are_a_share_of_the_day_and_hours_that_end_before_they_begin_are_none(): void
    {
        $this->assertNull(TheLastPieces::hoursOf(sale: null));
        $this->assertNull(TheLastPieces::hoursOf(sale: $this->sale([])));
        $this->assertSame(['from' => 25.0, 'long' => 50.0], TheLastPieces::hoursOf(sale: $this->sale($this->between('06:00:00', '18:00:00'))));
        $this->assertSame(0.0, TheLastPieces::hoursOf(sale: $this->sale($this->between('22:00:00', '04:00:00')))['long']);
    }

    public function test_a_piece_costs_its_price_without_the_discount_that_holds_for_it(): void
    {
        $priceOf = function (string $rule, string $kind, float $amount): float {
            $piece = (new StockClearanceProduct)->forceFill(['discount_type' => $kind, 'discount_amount' => $amount]);
            $piece->setRelation('product', (new Product)->forceFill(['unit_price' => 80]));

            return TheLastPieces::priceOf(piece: $piece, sale: $this->sale(['discount_type' => $rule]));
        };

        $this->assertEqualsWithDelta(60.0, $priceOf('product_wise', 'percentage', 25), 0.001);
        $this->assertEqualsWithDelta(55.0, $priceOf('product_wise', 'flat', 25), 0.001);
        $this->assertEqualsWithDelta(60.0, $priceOf('flat', 'percentage', 25), 0.001);
        $this->assertLessThan(0, $priceOf('product_wise', 'flat', 95));
    }

    private function stateOf(array $said): string
    {
        return TheLastPieces::stateOf(sale: $this->sale($said));
    }

    private function between(string $from, string $to): array
    {
        return ['offer_active_time' => 'specific_time', 'offer_active_range_start' => "2026-12-26 $from", 'offer_active_range_end' => "2026-12-26 $to"];
    }

    private function sale(array $said): StockClearanceSetup
    {
        return (new StockClearanceSetup)->forceFill($said + [
            'is_active' => 1,
            'discount_type' => 'product_wise',
            'offer_active_time' => 'always',
            'duration_start_date' => '2026-12-20 09:00:00',
            'duration_end_date' => '2027-01-05 09:00:00',
        ]);
    }
}

<?php

namespace Tests\Feature\Deals;

use App\Services\Deals\TheShelfOfTheLastPieces;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/** The page that orders the clearance lines up the pieces a customer can buy now, each with the figures the shop goes by, and no invented ones. */
class TheShelfShowsTheRealLastPiecesTest extends TestCase
{
    use BuildsStaffScopeWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->travelTo('2027-01-10 11:00:00');
    }

    public function test_an_empty_clearance_has_an_empty_shelf(): void
    {
        $this->assertCount(0, TheShelfOfTheLastPieces::pieces());
    }

    public function test_only_what_can_be_bought_now_stands_on_it_with_its_own_figures(): void
    {
        $running = $this->sale(['duration_end_date' => '2027-01-14']);
        $over = $this->sale(['duration_end_date' => '2027-01-09']);
        foreach ([1 => $running, 2 => $running, 3 => $over, 4 => $running] as $product => $sale) {
            $this->insertStaffProduct(id: $product, country: 'SA', extra: ['created_at' => '2027-01-03 20:00:00', 'current_stock' => $product === 2 ? 0 : 5, 'status' => (int) ($product !== 4)]);
            DB::table('stock_clearance_products')->insert(['product_id' => $product, 'setup_id' => $sale, 'added_by' => 'admin', 'is_active' => 1]);
        }
        DB::table('order_details')->insert([['order_id' => 1, 'product_id' => 1], ['order_id' => 2, 'product_id' => 1]]);
        DB::table('reviews')->insert([['product_id' => 1, 'rating' => 5], ['product_id' => 1, 'rating' => 4]]);

        $pieces = TheShelfOfTheLastPieces::pieces()->pluck('is')->keyBy('id');

        $this->assertSame([1, 2], $pieces->keys()->all(), 'A sale that is over and a product that is switched off are not in the shop.');
        $this->assertSame([7, 4, 2, 2, 4.5], array_values(array_intersect_key($pieces[1], array_flip(['days', 'left', 'orders', 'reviews', 'rating']))));
        $this->assertSame([false, true], $pieces->pluck('soldOut')->all());
    }

    private function sale(array $said): int
    {
        return DB::table('stock_clearance_setups')->insertGetId($said + ['setup_by' => 'admin', 'shop_id' => 0, 'is_active' => 1, 'offer_active_time' => 'always', 'duration_start_date' => '2027-01-01']);
    }
}

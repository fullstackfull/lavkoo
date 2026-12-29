<?php

namespace Tests\Feature\Web;

use App\Services\Theme\SectionDataResolver;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** The basket gives the discount of the clearance sale only while the sale runs, so a card of the home page may promise it only then; and a shelf asks for it once, not once for every card. */
class ASaleThatIsOverIsNotOnTheCardTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();
    }

    #[TestWith([true, 5, 1])]
    #[TestWith([true, -1, 0])]
    #[TestWith([false, 5, 0])]
    public function test_the_card_knows_the_sale_only_while_it_runs(bool $isOn, int $daysLeft, int $expected): void
    {
        $this->putOnClearance(productId: $this->firstProduct(), isOn: $isOn, daysLeft: $daysLeft);

        $product = app(SectionDataResolver::class)->pickedProducts([$this->firstProduct()], 4)->sole();

        $this->assertTrue($product->relationLoaded('clearanceSale'), 'a card would ask for it by itself, and take a sale that is over');
        $this->assertSame($expected, $product->clearanceSale === null ? 0 : 1);
        $this->assertCount($expected, app(SectionDataResolver::class)->clearanceProducts(limit: 4));
    }

    private function firstProduct(): int
    {
        return (int) DB::table('products')->where(['status' => 1])->min('id');
    }

    private function putOnClearance(int $productId, bool $isOn, int $daysLeft): void
    {
        $setup = DB::table('stock_clearance_setups')->insertGetId([
            'setup_by' => 'admin', 'is_active' => $isOn, 'duration_start_date' => now()->subDays(9)->toDateString(), 'duration_end_date' => now()->addDays($daysLeft)->toDateString(), 'offer_active_time' => 'always',
        ]);
        DB::table('stock_clearance_products')->insert(['product_id' => $productId, 'setup_id' => $setup, 'is_active' => true, 'added_by' => 'admin', 'discount_type' => 'percentage', 'discount_amount' => 20]);
    }
}

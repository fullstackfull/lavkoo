<?php

namespace Tests\Feature\Performance;

use App\Models\Shop;
use App\Traits\CacheManagerTrait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\FillsMissingTables;
use Tests\TestCase;

/** What stands under a shop on the home page is counted, and not read product by product and review by review. */
class TheShopsOfTheHomeAreCountedByTheDatabaseTest extends TestCase
{
    use BuildsProductCatalog;
    use FillsMissingTables;

    private const VENDOR = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        Schema::dropIfExists('coupons');
        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('added_by')->default('admin');
            $table->string('coupon_bearer')->default('inhouse');
            $table->boolean('status')->default(true);
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
        });
        DB::table('sellers')->insert(['id' => self::VENDOR, 'status' => 'approved']);
        DB::table('shops')->insert(['id' => 9, 'seller_id' => self::VENDOR, 'name' => 'Aloe house', 'slug' => 'aloe']);
        foreach ([1, 2, 3, 4] as $id) {
            $this->insertProduct(id: $id, name: "Cream $id", userId: self::VENDOR, addedBy: 'seller');
        }
        $this->insertProduct(id: 5, name: 'Hidden', status: 0, userId: self::VENDOR, addedBy: 'seller');
        $this->insertProduct(id: 6, name: 'Of the house', userId: 1);
        $this->insertProduct(id: 7, name: 'Of the house too', userId: 2);
        foreach ([[1, 5, 1], [1, 2, 1], [2, 4, 1], [2, 1, 0], [5, 1, 1], [6, 5, 1], [7, 3, 1]] as [$product, $stars, $status]) {
            DB::table('reviews')->insert(['product_id' => $product, 'customer_id' => 1, 'rating' => $stars, 'status' => $status]);
        }
        Cache::flush();
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'The house']), 60);
    }

    private function shops(): array
    {
        $lists = new class {
            use CacheManagerTrait;
        };

        return $this->fillMissingTables(static fn () => $lists->cacheHomePageTopVendorsList())->all();
    }

    public function test_each_shop_tells_what_its_goods_on_sale_were_given(): void
    {
        [$house, $vendor] = $this->shops();

        $this->assertSame([4, 3, 11], [(int) $vendor->products_count, $vendor->review_count, $vendor->total_rating]);
        $this->assertEqualsWithDelta(11 / 3, $vendor->average_rating, 0.0001);
        $this->assertEqualsWithDelta(200 / 3, $vendor->positive_review, 0.0001);
        $this->assertCount(3, $vendor->products);
        $this->assertNotContains('Hidden', array_column($vendor->products, 'name'));

        $this->assertSame([2, 2, 2], [$house->products_count, $house->review_count, $house->total_rating], 'whoever of the team wrote the product');
        $this->assertEqualsWithDelta(4, $house->average_rating, 0.0001);
        $this->assertEqualsCanonicalizing(['Of the house', 'Of the house too'], array_column($house->products, 'name'));
    }

    public function test_a_shop_nobody_rated_has_no_average(): void
    {
        DB::table('reviews')->delete();
        DB::table('products')->where('added_by', 'admin')->delete();
        [$house, $vendor] = $this->shops();

        $this->assertSame([0, null, 0], [$vendor->review_count, $vendor->average_rating, $vendor->positive_review]);
        $this->assertSame([0, []], [$house->products_count, $house->products]);
    }

    public function test_the_menu_of_the_panel_counts_the_goods_of_the_house(): void
    {
        if (!Schema::hasColumn('products', 'is_shipping_cost_updated')) {
            Schema::table('products', static fn ($table) => $table->boolean('is_shipping_cost_updated')->nullable());
        }
        DB::table('products')->where('id', 7)->update(['request_status' => 2, 'status' => 0]);

        $this->assertSame([2, 1, 1, 0], array_map(getAdminProductsCount(...), ['all', 'approved', 'denied', 'new-product']));
    }
}

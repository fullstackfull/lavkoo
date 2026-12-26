<?php

namespace Tests\Feature\Web;

use App\Models\Product;
use App\Services\Catalogue\PriceAfterDiscount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** The card says the price after the discount, so a list from the cheapest goes by it; it went by the price the discount is taken from. */
class AListFromTheCheapestGoesByThePriceOnTheCardTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        DB::table('categories')->insert(['id' => 10, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0]);
        // Eleven, ten and nine to pay, in that order of their numbers and in the opposite order before the discount.
        foreach ([1 => [11, 0, 'flat'], 2 => [20, 50, 'percent'], 3 => [30, 21, 'flat']] as $id => [$price, $discount, $kind]) {
            $this->insertProduct(id: $id, name: "Lamp {$id}", category: 10, subCategory: null, extra: ['product_type' => 'physical', 'unit_price' => $price, 'discount' => $discount, 'discount_type' => $kind, 'current_stock' => 5]);
        }
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_the_website_lists_them_so(): void
    {
        $this->assertSame([3, 2, 1], $this->shown('/products?sort_by=low-high'));
        $this->assertSame([1, 2, 3], $this->shown('/products?sort_by=high-low'));
    }

    public function test_the_answer_to_the_app_is_in_the_same_order(): void
    {
        $this->assertSame([3, 2, 1], PriceAfterDiscount::sort(products: Product::query(), direction: 'asc')->pluck('id')->all());
        $this->assertSame([1, 2, 3], PriceAfterDiscount::sort(products: Product::query(), direction: 'desc')->pluck('id')->all());
    }

    /** @return list<int> */
    private function shown(string $address): array
    {
        preg_match_all('/action-product-quick-view"[^>]*data-product-id="(\d+)"/', $this->get($address)->assertOk()->getContent(), $cards);

        return array_map(intval(...), $cards[1]);
    }
}

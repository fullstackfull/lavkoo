<?php

namespace Tests\Feature\Catalogue;

use App\Models\Product;
use App\Services\Catalogue\SimilarProducts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\FillsMissingTables;
use Tests\TestCase;

/** The products like a product, the nearest first, and what is bought with it: the same on the website and in the app. */
class WhatStandsBesideAProductTest extends TestCase
{
    use BuildsProductCatalog;
    use FillsMissingTables;

    private const ANOTHER_SUB_CATEGORY = 97;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->buildCatalogTables();
        if (!Schema::hasColumn('products', 'bought_together_ids')) {
            Schema::table('products', static fn ($table) => $table->text('bought_together_ids')->nullable());
        }
        Schema::dropIfExists('orders');
        Schema::create('orders', static function ($table): void {
            $table->id();
            $table->string('order_status');
        });
        Schema::dropIfExists('order_details');
        Schema::create('order_details', static function ($table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
        });
        DB::table('categories')->insert(['id' => self::CATEGORY, 'name' => 'Skincare', 'parent_id' => 0, 'position' => 0]);
        DB::table('brands')->insert([['id' => 3, 'name' => 'Aloe', 'status' => 1], ['id' => 4, 'name' => 'Rosewell', 'status' => 1]]);
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Money', 'symbol' => 'M', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => '1']);

        $this->goods(id: 1, price: 50, brand: 3);
        $this->goods(id: 2, price: 50, brand: 3, stock: 0);
        $this->goods(id: 3, price: 90, brand: 4);
        $this->goods(id: 4, price: 45, brand: 4);
        $this->goods(id: 5, price: 200, brand: 3);
        $this->goods(id: 6, price: 50, brand: 3, subCategory: self::ANOTHER_SUB_CATEGORY);
        $this->goods(id: 7, price: 60, brand: 4, extra: ['discount' => 12, 'discount_type' => 'flat']);
        $this->goods(id: 8, price: 50, brand: 3, category: 999);
    }

    private function goods(int $id, float $price, int $brand, int $stock = 5, int $category = self::CATEGORY, int $subCategory = self::SUB_CATEGORY, array $extra = []): void
    {
        $this->insertProduct(id: $id, name: "Product $id", category: $category, subCategory: $subCategory, extra: $extra + ['unit_price' => $price, 'brand_id' => $brand, 'current_stock' => $stock, 'discount' => 0, 'discount_type' => 'flat']);
    }

    private function orderOf(int $id, string $status, int ...$products): void
    {
        DB::table('orders')->insert(['id' => $id, 'order_status' => $status]);
        foreach ($products as $product) {
            DB::table('order_details')->insert(['order_id' => $id, 'product_id' => $product]);
        }
    }

    /** @return list<int> */
    private function boughtWith(string $slug): array
    {
        Cache::flush();

        return array_column($this->fillMissingTables(fn () => $this->getJson("/api/v1/products/bought-together/$slug?guest_id=1"))->assertOk()->json('products'), 'id');
    }

    private function switch(string ...$settings): void
    {
        foreach ($settings as $setting) {
            DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => '1']);
        }
    }

    public function test_the_nearest_stand_first_and_the_sold_out_last(): void
    {
        $this->assertSame([5, 7, 4, 3, 6, 2], SimilarProducts::of(product: Product::find(1))->pluck('id')->all());
    }

    public function test_the_app_is_answered_in_the_same_order(): void
    {
        $answer = $this->fillMissingTables(fn () => $this->getJson('/api/v1/products/related-products/product-1?guest_id=1'))->assertOk()->json();

        $this->assertSame([5, 7, 4, 3, 6, 2], array_column($answer, 'id'));
    }

    public function test_nothing_is_said_to_be_bought_together_while_it_is_off(): void
    {
        DB::table('products')->where('id', 1)->update(['bought_together_ids' => '4,3']);

        $this->assertSame([], $this->boughtWith('product-1'));
    }

    public function test_what_the_shop_picked_comes_in_its_order(): void
    {
        $this->switch('bought_together_status');
        DB::table('products')->where('id', 1)->update(['bought_together_ids' => '4,3']);

        $this->assertSame([4, 3], $this->boughtWith('product-1'));
        $this->assertSame([], $this->boughtWith('no-such-product'));
    }

    public function test_once_beside_each_other_or_in_an_order_that_came_to_nothing_is_not_together(): void
    {
        $this->switch('bought_together_status', 'bought_together_auto_fill');
        $this->orderOf(1, 'delivered', 1, 3, 4, 4);
        $this->orderOf(2, 'confirmed', 1, 3);
        $this->orderOf(3, 'canceled', 1, 5);
        $this->orderOf(4, 'returned', 1, 5);
        $this->orderOf(5, 'failed', 1, 5);

        $this->assertSame([3], $this->boughtWith('product-1'));
    }
}

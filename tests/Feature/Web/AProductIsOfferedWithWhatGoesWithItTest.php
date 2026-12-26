<?php

namespace Tests\Feature\Web;

use App\Models\Product;
use App\Services\Theme\ProductPairing;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** The product and its companions with one total, and the products like it under the buy box: only where the theme asks, and only what can be bought there. */
class AProductIsOfferedWithWhatGoesWithItTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        if (!Schema::hasColumn('products', 'bought_together_ids')) {
            Schema::table('products', static fn ($table) => $table->text('bought_together_ids')->nullable());
        }
        DB::table('colors')->insert([['name' => 'Rose', 'code' => '#7A1F2B'], ['name' => 'Nude', 'code' => '#C98B6B']]);
        DB::table('business_settings')->insert(['type' => 'bought_together_status', 'value' => '1']);

        $plain = ['product_type' => 'physical', 'unit_price' => 40, 'discount' => 10, 'discount_type' => 'percent', 'current_stock' => 9, 'minimum_order_qty' => 1, 'colors' => '[]', 'variation' => '[]', 'choice_options' => '[]'];
        $this->insertProduct(id: 7, name: 'Lip colour', category: self::CATEGORY, subCategory: null, extra: ['bought_together_ids' => '9,8,10,11'] + $plain);
        $this->insertProduct(id: 8, name: 'Lip liner', category: self::CATEGORY, subCategory: null, extra: [
            'colors' => '["#7A1F2B","#C98B6B"]', 'minimum_order_qty' => 2, 'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['3.5 g', '7 g']]]),
            'variation' => json_encode([['type' => 'Rose-3.5g', 'price' => 20, 'qty' => 1], ['type' => 'Rose-7g', 'price' => 30, 'qty' => 0], ['type' => 'Nude-3.5g', 'price' => 25, 'qty' => 0], ['type' => 'Nude-7g', 'price' => 35, 'qty' => 6]]),
        ] + $plain);
        $this->insertProduct(id: 9, name: 'Sold out balm', category: self::CATEGORY, subCategory: null, extra: ['current_stock' => 0] + $plain);
        $this->insertProduct(id: 10, name: 'Lip mask', category: self::CATEGORY, subCategory: null, extra: $plain);
        $this->insertProduct(id: 11, name: 'Lip oil', category: self::CATEGORY, subCategory: null, extra: $plain);
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_the_page_is_as_it_was_until_the_theme_asks(): void
    {
        $this->arrange([]);
        $page = $this->pageOf(7);

        $this->assertSame(4, substr_count($page, '<article class="bt-item'));
        $this->assertStringNotContainsString('data-lk-pair', $page);
        $this->assertStringNotContainsString('class="lk-low"', $page);
        $this->assertSame(1, substr_count($page, translate('similar_products') . '</h2>'));
    }

    public function test_two_companions_that_can_be_bought_stand_beside_it(): void
    {
        $this->arrange(['bought_together' => 'pair']);
        $page = $this->pageOf(7);

        $this->assertSame(1, substr_count($page, 'data-lk-pair>'));
        preg_match_all('/data-lk-pair-item data-id="(\d+)" data-quantity="(\d+)"/', $page, $items);
        $this->assertSame([['7', '8', '10'], ['1', '2', '1']], [$items[1], $items[2]]);
        $this->assertStringNotContainsString('bt-panel', $page);
        $this->assertStringContainsString('<option value="#C98B6B"  selected', preg_replace('/ +selected/', '  selected', $page), 'the first kind that is there for its least number is the one chosen');
        $this->assertStringNotContainsString('data-lk-bought', $page, 'what only the page itself reads is not written around it');
    }

    public function test_each_kind_tells_the_price_and_the_stock_the_page_answers(): void
    {
        [, $liner] = app(ProductPairing::class)->of(product: Product::find(7), companions: Product::whereIn('id', [8])->get());

        $this->assertSame(['color' => '#C98B6B', 'choice_1' => '7 g'], $liner['chosen']);
        $this->assertFalse($liner['told']['variants']['Rose-3.5g']['is_there'], 'one is left and two is the least');
        foreach ($liner['shades'] as $code => $name) {
            foreach (['3.5 g', '7 g'] as $option) {
                $answer = $this->post('/cart/variant_price', ['id' => 8, 'quantity' => 2, 'color' => $code, 'choice_1' => $option])->assertOk()->json();
                $this->assertSame($answer['discounted_unit_price'], $liner['told']['variants'][$name . '-' . str_replace(' ', '', $option)]['price']);
            }
        }
    }

    public function test_nothing_is_paired_with_what_cannot_be_bought(): void
    {
        $pairing = app(ProductPairing::class);

        $this->assertSame([], $pairing->of(product: Product::find(9), companions: Product::whereIn('id', [10])->get()));
        $this->assertSame([], $pairing->of(product: Product::find(7), companions: Product::whereIn('id', [9])->get()));

        $this->arrange(['bought_together' => 'pair']);
        DB::table('products')->where('id', 7)->update(['bought_together_ids' => '9']);
        $this->assertStringContainsString('bt-panel', $this->pageOf(7), 'the cards are left where there is no pair');
    }

    public function test_the_products_like_it_stand_low_under_the_buy_box(): void
    {
        $this->arrange(['related_products' => 'compact']);
        $page = $this->pageOf(7);

        $this->assertSame(1, substr_count($page, 'class="lk-low"'));
        $this->assertStringNotContainsString(translate('similar_products') . '</h2>', $page, 'and not a second time below');
        $this->assertLessThan(strpos($page, 'lk-item__shop'), strpos($page, 'class="lk-low"'));
    }

    /** @param  array<string, string>  $settings */
    private function arrange(array $settings): void
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Ivory', active: true), revision: 1, spacerHeight: 40);
        $version->sections()->create(['page' => 'shop-product', 'type' => ShopScreens::THE_PAGE, 'settings' => $settings, 'sort_order' => 1, 'is_visible' => true]);
        app(StorefrontThemeRenderer::class)->flush();
    }

    private function pageOf(int $id): string
    {
        return $this->get("/product/product-{$id}")->assertOk()->getContent();
    }
}

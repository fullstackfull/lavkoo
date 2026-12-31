<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Repositories\ProductRepository;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OpensOneOfEachPage;
use Tests\TestCase;

/**
 * An address of the shop where nothing lives answers 404, and one whose product was deleted answers 410, each with the approved page, the search and the
 * products that come nearest. It used to answer 302 to the home page, which a search engine reads as "the home page is this product now" (WEB-03).
 */
class APageThatIsNotThereSaysSoTest extends TestCase
{
    use OpensOneOfEachPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTheShopOfOneOfEach();
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->tearDownTheShopOfOneOfEach();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function missingPages(): array
    {
        return [
            'a product' => ['/product/no-such-product'],
            'a category' => ['/category/no-such-category'],
            'a brand' => ['/brand/no-such-brand'],
            'a shop' => ['/vendor-shop/no-such-shop'],
            'an article' => ['/blog/no-such-article'],
        ];
    }

    #[DataProvider('missingPages')]
    public function test_a_page_that_never_was_is_not_found_and_offers_a_way_on(string $address): void
    {
        $page = $this->get($address, ['referer' => self::HOST . '/products'])->assertNotFound();

        $this->assertStringContainsString('action="' . self::HOST . '/products" role="search"', $page->getContent());
        $this->assertStringContainsString('href="' . self::HOST . '/product/reading-lamp"', $page->getContent(), 'no product of the shop is offered');
    }

    public function test_an_address_that_was_never_one_of_the_shops_asks_nothing_of_its_shelves(): void
    {
        DB::enableQueryLog();
        $page = $this->get('/wp-login.php')->assertNotFound();

        $this->assertStringNotContainsString('lk-lone__goods', $page->getContent());
        $this->assertSame([], preg_grep('/from "products"/', array_column(DB::getQueryLog(), 'query')));
    }

    public function test_a_redirect_rule_goes_before_the_answer_that_nothing_is_there(): void
    {
        $this->aRuleOf(market: null, from: '/product/no-such-product', to: '/category/lamps');

        $this->get('/product/no-such-product')->assertStatus(301)->assertRedirect(self::HOST . '/category/lamps');
    }

    /** @return array<string, array{0: callable(int): mixed}> the panels delete through the repository and the seller's app through the model */
    public static function waysToDelete(): array
    {
        return [
            'from a panel' => [static fn (int $id): bool => app(ProductRepository::class)->delete(params: ['id' => $id])],
            'from the app of a seller' => [static fn (int $id): ?bool => Product::query()->findOrFail($id)->delete()],
        ];
    }

    #[DataProvider('waysToDelete')]
    public function test_a_deleted_product_is_gone_for_good_and_the_ones_beside_it_are_offered(callable $delete): void
    {
        $this->insertProduct(id: 2, name: 'Night lamp', category: 10, subCategory: 11, extra: ['slug' => 'night-lamp', 'unit_price' => 10, 'current_stock' => 5]);
        $this->insertProduct(id: 3, name: 'Soap', category: 99, extra: ['slug' => 'soap', 'unit_price' => 10, 'current_stock' => 5]);
        $delete(1);

        $page = $this->get('/product/reading-lamp')->assertStatus(410);

        $this->assertStringContainsString('/product/night-lamp"', $page->getContent());
        $this->assertStringNotContainsString('/product/soap"', $page->getContent(), 'a product of another department stands beside it');
        $this->assertDatabaseHas('redirects', ['from_path' => '/product/reading-lamp', 'to_path' => '/category/lamps', 'is_active' => 0]);
    }

    public function test_the_address_of_a_deleted_product_can_be_opened_as_a_road_to_its_department(): void
    {
        app(ProductRepository::class)->delete(params: ['id' => 1]);
        DB::table('redirects')->update(['is_active' => 1]);

        $this->get('/product/reading-lamp')->assertStatus(301)->assertRedirect(self::HOST . '/category/lamps');
    }

    public function test_a_product_taken_off_the_shelf_for_now_is_only_not_found(): void
    {
        DB::table('products')->update(['status' => 0]);

        $this->get('/product/reading-lamp')->assertNotFound();
    }

    /** The page is there in the market the visitor came from, so the choice of a market is not answered with a refusal. */
    public function test_whoever_chooses_a_market_without_this_product_is_led_to_that_markets_home(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.paths.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        app(StorefrontMarketRows::class)->forget();

        $this->get('/kw/product/no-such-product', ['referer' => self::HOST . '/product/no-such-product'])->assertRedirect(self::HOST . '/kw');
        $this->get('/kw/product/no-such-product')->assertNotFound();
    }
}

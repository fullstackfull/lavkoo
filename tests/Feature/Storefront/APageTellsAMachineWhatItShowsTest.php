<?php

namespace Tests\Feature\Storefront;

use App\Services\Search\ProductSearchIndexer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\ReadsTheHeadOfAPage;
use Tests\TestCase;

/** The stars, the way back, the shop itself and its sellers reach a search engine as the page shows them, and as nothing the page does not show. */
class APageTellsAMachineWhatItShowsTest extends TestCase
{
    use OpensTheWholeShop;
    use ReadsTheHeadOfAPage;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->openTheWholeShop();
        app(ProductSearchIndexer::class)->rebuild();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    public function test_the_stars_of_a_product_are_the_approved_ones_its_page_counts(): void
    {
        $review = DB::table('reviews')->where('product_id', WholeShop::PRODUCT)->first();
        DB::table('reviews')->where('product_id', WholeShop::PRODUCT)->delete();
        foreach ([[5, 1], [4, 1], [1, 0]] as $place => [$stars, $isApproved]) {
            DB::table('reviews')->insert(['id' => 900 + $place, 'rating' => $stars, 'status' => $isApproved] + (array) $review);
        }

        $told = $this->told('/product/lamp-' . WholeShop::PRODUCT, 'Product');

        $this->assertSame(['4.5', 2], [$told['aggregateRating']['ratingValue'], $told['aggregateRating']['reviewCount']]);
    }

    public function test_a_product_nobody_reviewed_tells_of_no_stars(): void
    {
        DB::table('reviews')->delete();

        $this->assertArrayNotHasKey('aggregateRating', $this->told('/product/lamp-' . WholeShop::PRODUCT, 'Product'));
    }

    public function test_the_way_back_is_told_as_the_page_draws_it(): void
    {
        $page = $this->get('/category/category-2')->assertOk();
        preg_match('~<ol class="lk-trail">(.*?)</ol>~s', $page->getContent(), $drawn);
        preg_match_all('~<(?:a|span)[^>]*>(.*?)</(?:a|span)>~s', $drawn[1], $words);
        $told = collect($this->structuredDataOf($page))->firstWhere('@type', 'BreadcrumbList')['itemListElement'];

        $this->assertSame($words[1], array_column($told, 'name'));
        $this->assertSame([1, 2, 3, 4], array_column($told, 'position'));
        $this->assertSame('http://localhost/category/category-1', $told[2]['item']);
        $this->assertArrayNotHasKey('item', $told[3], 'the page itself is the end of the way');
    }

    public function test_the_home_tells_who_the_shop_is_and_how_it_is_searched(): void
    {
        $name = DB::table('business_settings')->where('type', 'company_name')->value('value');

        $this->assertSame($name, $this->told('/', 'Organization')['name']);
        $site = $this->told('/', 'WebSite');
        $this->assertSame('http://localhost/products?data_from=search&page=1&name={search_term_string}', $site['potentialAction']['target']['urlTemplate']);
        $this->get(str_replace('{search_term_string}', 'Lamp', $site['potentialAction']['target']['urlTemplate']))->assertOk()->assertSee('Lamp ' . WholeShop::PRODUCT);
    }

    public function test_a_shop_tells_its_name_and_not_the_telephone_and_the_address_its_page_keeps_to_itself(): void
    {
        DB::table('shops')->update(['name' => 'Rose House', 'contact' => '0501234567', 'address' => 'Behind the well']);
        Cache::flush();

        $page = $this->get('/vendor-shop/shop-' . WholeShop::SHOP_ID)->assertOk();
        $store = collect($this->structuredDataOf($page))->firstWhere('@type', 'Store');

        $this->assertSame(['Rose House', 'http://localhost/vendor-shop/shop-' . WholeShop::SHOP_ID], [$store['name'], $store['url']]);
        $this->assertStringNotContainsString('0501234567', $page->getContent());
        $this->assertStringNotContainsString('Behind the well', $page->getContent());
    }

    /** @return array<string, mixed> */
    private function told(string $page, string $kind): array
    {
        Cache::flush();
        $told = collect($this->structuredDataOf($this->get($page)->assertOk()))->where('@type', $kind);
        $this->assertCount(1, $told, $kind);

        return $told->first();
    }
}

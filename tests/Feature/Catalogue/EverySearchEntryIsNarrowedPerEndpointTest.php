<?php

namespace Tests\Feature\Catalogue;

use App\Services\Search\ProductSearchService;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\FillsMissingTables;
use Tests\TestCase;

/**
 * B-312: every search entry returns only the storefront's own country's products.
 *
 * The record said what was missing exactly: "All start from Product::active(), which ends with the storefront narrowing; the tests are
 * service-level, none per endpoint". A service-level test proves the service. It does not prove that the REQUEST a customer makes reaches
 * that service rather than some other path -- and `getSearchedProducts` alone has THREE paths in sequence (the normalized index, then
 * the legacy raw LIKE, then the translated search), each a separate query start, and it falls through to the next whenever the one
 * before it returns nothing. A narrowing present in the first and missing in the third would be invisible to a service-level test and
 * would show up on a customer's screen the moment a search missed the index.
 *
 * So this class asks the ENDPOINTS, by HTTP, with the storefront header the middleware reads, over two markets holding one product each
 * with the SAME name -- so that every answer is a one-row answer and naming the wrong row is unmistakable.
 *
 * The three fall-through paths are each reached deliberately: `vitamin serum` matches through the index, `Vitamin` with the index table
 * emptied falls to the raw LIKE, and an Arabic name reaches the translated path. All three are asked in both markets.
 *
 * TEETH: each assertion names the ID of the product the market owns and the whole answer is compared, so an answer holding the other
 * market's row fails, and so does an answer holding both. The last test is the one that would catch a narrowing that exists only on the
 * first path: it empties the search index and asks the same endpoint again, in both markets.
 */
class EverySearchEntryIsNarrowedPerEndpointTest extends TestCase
{
    use BuildsProductCatalog;
    use FillsMissingTables;

    private const SAUDI_PRODUCT = 1;

    private const KUWAITI_PRODUCT = 2;

    /** What is searched for: a term both products match, so an answer that names one has CHOSEN it. */
    private const SEARCHED_FOR = 'Vitamin serum';

    private const ARABIC_SEARCHED_FOR = 'مصل فيتامين';

    /** The two products differ only in the market they belong to and in the market named in their own name. */
    private const NAMES = [
        self::SAUDI_PRODUCT => 'Vitamin serum of Saudi Arabia',
        self::KUWAITI_PRODUCT => 'Vitamin serum of Kuwait',
    ];

    private const ARABIC_NAMES = [
        self::SAUDI_PRODUCT => 'مصل فيتامين السعودية',
        self::KUWAITI_PRODUCT => 'مصل فيتامين الكويت',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->registerMySqlLocate();
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        StorefrontCatalog::flush();

        DB::table('categories')->insert(['id' => 10, 'name' => 'Serums', 'slug' => 'serums', 'parent_id' => 0, 'position' => 0]);
        foreach ([self::SAUDI_PRODUCT => 'SA', self::KUWAITI_PRODUCT => 'KW'] as $id => $country) {
            $this->insertProduct(id: $id, name: self::NAMES[$id], subCategory: null, extra: ['storefront_country' => $country]);
            DB::table('translations')->where('translationable_id', $id)->update(['value' => self::ARABIC_NAMES[$id]]);
        }
        $this->indexEveryProduct();

        $this->buildTheGuestTableTheWebsiteMints();
        // The default theme's views and view-name map, which the boot of a real installation registers from the stored theme setting.
        View::getFinder()->prependLocation(resource_path('themes/default'));
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        // `Helpers::createDefaultShop()` runs on the way to a website answer and BUILDS the in-house shop when there is none, from
        // settings this world does not carry. The row is given here so the answer under test is the search and not that.
        // A row of the website's answer carries a price.
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => '1']);
        Cache::flush();
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'The in-house shop', 'slug' => 'the-in-house-shop']);

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
    }

    /** The website gives a visitor who is not signed in a guest identity before any page answers. */
    private function buildTheGuestTableTheWebsiteMints(): void
    {
        Schema::dropIfExists('guest_users');
        Schema::create('guest_users', function ($table): void {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });
    }

    private function asStorefront(string $country): static
    {
        return $this->withHeader('X-Storefront', $country);
    }

    /** @return list<int> the ids of the products an answer lists, and of nothing else it carries. */
    private function idsIn(array $products): array
    {
        $ids = array_map(static fn (array $product): int => (int) $product['id'], $products);
        sort($ids);

        return $ids;
    }

    /** @return list<int> */
    private function idsFrom(string $country, string $uri): array
    {
        // The installation dump is not in the repository, so the few tables these endpoints touch beyond the catalogue are created
        // empty on demand. What is under test is which product each answers with, not how it reaches it.
        $answer = $this->fillMissingTables(fn () => $this->asStorefront($country)->getJson($uri));
        $answer->assertOk();

        return $this->idsIn($answer->json('products') ?? []);
    }

    public function test_the_app_search_endpoint_answers_each_market_with_its_own_product(): void
    {
        $uri = '/api/v1/products/search?name=' . urlencode(self::SEARCHED_FOR) . '&limit=10&offset=1&guest_id=7001';

        $this->assertSame([self::SAUDI_PRODUCT], $this->idsFrom(country: 'SA', uri: $uri));
        $this->assertSame([self::KUWAITI_PRODUCT], $this->idsFrom(country: 'KW', uri: $uri));
    }

    public function test_the_app_suggestion_endpoint_answers_each_market_with_its_own_product(): void
    {
        $uri = '/api/v1/products/suggestion-product?name=' . urlencode(self::SEARCHED_FOR) . '&limit=10&offset=1&guest_id=7001';

        $this->assertSame([self::SAUDI_PRODUCT], $this->idsFrom(country: 'SA', uri: $uri));
        $this->assertSame([self::KUWAITI_PRODUCT], $this->idsFrom(country: 'KW', uri: $uri));
    }

    public function test_the_website_typeahead_answers_each_market_with_its_own_product(): void
    {
        $uri = '/searched-products?name=' . urlencode(self::SEARCHED_FOR);

        $this->assertSame([self::SAUDI_PRODUCT], $this->idsInTheWebsiteAnswer(country: 'SA', uri: $uri));
        $this->assertSame([self::KUWAITI_PRODUCT], $this->idsInTheWebsiteAnswer(country: 'KW', uri: $uri));
    }

    /**
     * The website typeahead answers RENDERED HTML whose only mark of a product is its NAME, so the name is read out of the markup and
     * resolved back to the product it belongs to. That is why the two products carry different names.
     *
     * @return list<int>
     */
    private function idsInTheWebsiteAnswer(string $country, string $uri): array
    {
        $answer = $this->fillMissingTables(fn () => $this->asStorefront($country)->getJson($uri));
        $answer->assertOk();

        preg_match_all('/data-product-name="([^"]+)"/', (string) $answer->json('result'), $matches);
        $ids = [];
        foreach (array_unique($matches[1]) as $name) {
            $ids[] = (int) array_search(html_entity_decode($name, ENT_QUOTES), self::NAMES + self::ARABIC_NAMES, true);
        }
        sort($ids);

        return $ids;
    }

    /** The Arabic name reaches the translated search, the third of the typeahead's three paths. */
    public function test_the_website_typeahead_is_narrowed_on_the_translated_path(): void
    {
        $uri = '/searched-products?name=' . urlencode(self::ARABIC_SEARCHED_FOR);

        $this->assertSame([self::SAUDI_PRODUCT], $this->idsInTheWebsiteAnswer(country: 'SA', uri: $uri));
        $this->assertSame([self::KUWAITI_PRODUCT], $this->idsInTheWebsiteAnswer(country: 'KW', uri: $uri));
    }

    /**
     * The fall-through: with the search index empty the typeahead drops to the raw LIKE path, which is a separate query start.
     *
     * This is the test a service-level one cannot stand in for. A narrowing present on the index path and missing here would answer
     * correctly every time the index matched and hand over the other market's product the first time it did not.
     */
    public function test_the_website_typeahead_is_narrowed_once_the_search_index_is_empty(): void
    {
        DB::table('product_search_index')->delete();
        $this->assertSame([], app(ProductSearchService::class)->productIds(self::SEARCHED_FOR, null, 10), 'the index still answers, so the fall-through was not reached');

        $uri = '/searched-products?name=' . urlencode(self::SEARCHED_FOR);
        $this->assertSame([self::SAUDI_PRODUCT], $this->idsInTheWebsiteAnswer(country: 'SA', uri: $uri));
        $this->assertSame([self::KUWAITI_PRODUCT], $this->idsInTheWebsiteAnswer(country: 'KW', uri: $uri));
    }

    /** With the markets off, a Saudi installation searches its whole catalogue exactly as it does today. */
    public function test_with_the_markets_off_a_search_answers_the_whole_catalogue(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        StorefrontCatalog::flush();

        $this->assertSame(
            [self::SAUDI_PRODUCT, self::KUWAITI_PRODUCT],
            $this->idsInTheWebsiteAnswer(country: 'SA', uri: '/searched-products?name=' . urlencode(self::SEARCHED_FOR)),
        );
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('product_search_index');

        parent::tearDown();
    }
}

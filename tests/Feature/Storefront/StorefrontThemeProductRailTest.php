<?php

namespace Tests\Feature\Storefront;

use App\Models\ThemeSection;
use App\Services\Identity\GuestIdentifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsGuestUsersTable;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * GCC F-10: a product rail in a theme section shows only the products of the storefront that asks. A rail is the same section in every storefront, so what tells two storefronts' rails apart
 * is the catalogue each one reads: the web page draws the products of its own storefront, and the home payload tells the app to fetch them from an endpoint that answers for the storefront the app
 * names in its header. A storefront that is served the default storefront's theme still shows its own products in it, and one that sells nothing yet shows an empty rail, never another country's.
 *
 * Covered: the product_slider section type, with every source but a merchant's own collection (featured, newest, best selling, top rated, a category, a brand, picked by hand). Not covered: the
 * collection source, which needs the merchandising tables, and the other section types that draw products.
 */
class StorefrontThemeProductRailTest extends TestCase
{
    use BuildsGuestUsersTable;
    use BuildsProductCatalog;
    use BuildsStorefrontCatalog;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const BRAND = 7;

    /** The products each storefront sells, by name. No name is part of another, so a page that holds a name shows that product. */
    private const PRODUCTS_OF = [
        'SA' => ['Saudi serum', 'Saudi cream'],
        'AE' => ['Emirati serum', 'Emirati cream'],
        'KW' => ['Kuwaiti serum', 'Kuwaiti cream'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->registerMySqlLocate();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->seedStoreSettings();
        $this->giveEachStorefrontItsProducts();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function seedStoreSettings(): void
    {
        DB::table('currencies')->insert(['id' => 1, 'name' => 'USD', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        foreach (['system_default_currency' => '1', 'currency_model' => 'single_currency', 'currency_symbol_position' => 'left', 'decimal_point_settings' => '2', 'stock_limit' => '5'] as $type => $value) {
            $this->setBusinessSetting(type: $type, value: $value);
        }
        $this->setBusinessSetting(type: 'language', value: [['id' => 1, 'name' => 'english', 'code' => 'en', 'status' => 1, 'default' => true]]);
        DB::table('brands')->insert(['id' => self::BRAND, 'name' => 'Glow', 'slug' => 'glow', 'status' => 1]);
        Cache::flush();
    }

    /**
     * Two products for each storefront, with the ids 1 and 2 for the first, 3 and 4 for the second and so on, all of one brand and one category, each sold once and reviewed once, so that every
     * source of a rail finds them: the best sellings are the products that were ordered and the top rated the ones that were reviewed.
     */
    private function giveEachStorefrontItsProducts(): void
    {
        $id = 0;
        foreach (self::PRODUCTS_OF as $country => $names) {
            foreach ($names as $name) {
                $this->insertProduct(id: ++$id, name: $name, extra: ['storefront_country' => $country, 'featured' => 1, 'brand_id' => self::BRAND]);
                DB::table('order_details')->insert(['product_id' => $id, 'qty' => 2, 'delivery_status' => 'delivered']);
                DB::table('reviews')->insert(['product_id' => $id, 'customer_id' => 1, 'rating' => 5, 'status' => 1]);
            }
        }
    }

    /**
     * The Saudi theme, which is the default storefront's, and the Emirati one, each with a product rail titled with the name of its theme, so that a page says which theme drew it. Kuwait and
     * the other storefronts have no theme of their own.
     *
     * @param array<string, mixed> $source what the merchant chose the rail to show
     */
    private function giveEveryThemeTheRail(array $source): void
    {
        foreach (['Saudi' => null, 'Emirati' => 'AE'] as $name => $country) {
            $version = $this->givePublishedVersion(theme: $this->giveTheme(name: $name, country: $country, active: true), revision: 1, spacerHeight: 10);

            ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => 'product_slider', 'sort_order' => 2, 'settings' => $source + ['title' => "{$name} picks", 'limit' => 10]]);
        }
    }

    /** @return array<string, array{0: array<string, mixed>}> every way a rail can be told what to show that both the web and the app can answer here: all but a merchant's own collection, which needs the merchandising tables */
    public static function whatARailCanShow(): array
    {
        return [
            'the featured products' => [['source' => 'featured']],
            'the newest products' => [['source' => 'new_arrival']],
            'the best selling products' => [['source' => 'best_selling']],
            'the top rated products' => [['source' => 'top_rated']],
            'the products of a category' => [['source' => 'category', 'source_id' => self::CATEGORY]],
            'the products of a brand' => [['source' => 'brand', 'source_id' => self::BRAND]],
            'products picked by hand, of every storefront' => [['source' => 'manual', 'product_ids' => '1,3,5,2,4,6']],
        ];
    }

    private function webPageOf(string $country): string
    {
        $this->serveRequestFromStorefront(country: $country);

        return view('theme-sections.home')->render();
    }

    /** @return list<string> the names the app is given for the product rail of the home page: the payload says where the rail's data lives, and the app fetches it from there as the storefront it names */
    private function namesTheAppIsGivenFor(string $country): array
    {
        $storefront = ['X-Storefront' => $country];
        $rail = collect($this->getJson('/api/v1/theme/home', $storefront)->assertOk()->json('sections'))->firstWhere('type', 'product_slider');

        $this->assertSame('api', $rail['source']['kind']);
        $names = array_column($this->getJson($rail['source']['endpoint'] . '?' . http_build_query($rail['source']['params']), $storefront)->assertOk()->json('products'), 'name');
        sort($names);

        return $names;
    }

    /** @return list<string> the names of the products of every storefront but this one */
    private function productsOfTheOtherStorefronts(string $country): array
    {
        return array_merge(...array_values(array_diff_key(self::PRODUCTS_OF, [$country => true])));
    }

    // ---- the web page -------------------------------------------------------------------------------------------------------------------------

    #[DataProvider('whatARailCanShow')]
    public function test_the_rail_of_the_web_page_draws_the_products_of_the_storefront_that_asks_and_no_other(array $source): void
    {
        $this->giveEveryThemeTheRail(source: $source);

        foreach (self::PRODUCTS_OF as $country => $own) {
            $page = $this->webPageOf(country: $country);

            foreach ($own as $name) {
                $this->assertStringContainsString($name, $page, "{$country} is not shown its own product {$name}.");
            }
            foreach ($this->productsOfTheOtherStorefronts(country: $country) as $name) {
                $this->assertStringNotContainsString($name, $page, "{$country} is shown {$name}, a product of another storefront.");
            }
        }
    }

    /**
     * The gap this class's own record named, and the reason the criterion stayed CODED: "how the category and brand endpoints find the
     * asking storefront from the header, because those two routes carry no storefront middleware and the test reaches them with the
     * storefront that the home request before them left bound (disabling that lookup leaves all 17 tests green)".
     *
     * That was exactly right. `namesTheAppIsGivenFor()` asks `/api/v1/theme/home` FIRST, and the theme group carries the `storefront`
     * middleware, so by the time the rail's own endpoint is fetched a context is already bound in the container and
     * `StorefrontCatalog::contextOfUnboundRequest()` -- the lookup that reads the header on a route nothing bound -- is never reached.
     *
     * So the two endpoints are asked here with NOTHING bound before them: no theme request, no container instance, only the header. Two
     * further things are needed for that to be a real reading, and both are stated rather than arranged quietly: the lookup asks
     * `!app()->runningInConsole()` first and a PHPUnit process is a console whatever address it calls, so the flag is switched off the way
     * `BuildsStorefrontCatalog::serveAsHttpRequest` does; and the header is passed PER REQUEST, because `withHeaders()` merges into the
     * test client's default headers and would keep sending it.
     *
     * Teeth, measured: reducing `contextOfUnboundRequest()` to the default context turns both of these red while the other 17 tests of
     * this class stay green -- which is the shape the record described from the other side.
     */
    public function test_the_category_endpoint_finds_the_asking_storefront_from_the_header_with_nothing_bound_before_it(): void
    {
        $this->assertEachStorefrontIsAnsweredItsOwn('/api/v1/categories/products/' . self::CATEGORY);
    }

    public function test_the_brand_endpoint_finds_the_asking_storefront_from_the_header_with_nothing_bound_before_it(): void
    {
        $this->assertEachStorefrontIsAnsweredItsOwn('/api/v1/brands/products/' . self::BRAND);
    }

    /** Asks one of the rail's two id-bearing endpoints as each storefront in turn, with nothing having bound a context. */
    private function assertEachStorefrontIsAnsweredItsOwn(string $endpoint): void
    {
        (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

        foreach (self::PRODUCTS_OF as $country => $own) {
            $this->app->forgetInstance(\App\Services\Storefront\StorefrontContext::class);
            Cache::flush();

            $names = array_column(
                // `guest_id` because the catalogue routes sit behind apiGuestCheck, and `1` because that is the platform's own guest
                // convention -- the same value `ThemeSourceMap::api()` puts on every rail hint for the same reason.
                $this->getJson($endpoint . '?limit=10&offset=1&guest_id=1', ['X-Storefront' => $country])->assertOk()->json('products'),
                'name',
            );
            sort($names);

            $expected = $own;
            sort($expected);
            self::assertSame($expected, $names, "{$country} was not answered its own products by {$endpoint}");
        }
    }

    public function test_a_storefront_served_the_default_storefronts_theme_draws_the_rail_of_that_theme_with_its_own_products(): void
    {
        $this->giveEveryThemeTheRail(source: ['source' => 'new_arrival']);

        $kuwaitiPage = $this->webPageOf(country: 'KW');

        $this->assertStringContainsString('Saudi picks', $kuwaitiPage, 'Kuwait has no theme of its own, so it is served the Saudi one');
        $this->assertStringNotContainsString('Emirati picks', $kuwaitiPage);
        $this->assertStringContainsString('Emirati picks', $this->webPageOf(country: 'AE'));
        $this->assertStringContainsString('Kuwaiti serum', $kuwaitiPage);
        $this->assertStringNotContainsString('Saudi serum', $kuwaitiPage);
    }

    public function test_a_storefront_that_sells_nothing_yet_is_drawn_no_product_of_another_country(): void
    {
        $this->giveEveryThemeTheRail(source: ['source' => 'new_arrival']);

        $page = $this->webPageOf(country: 'QA');

        $this->assertStringContainsString('tbs-spacer', $page, 'the page of the Saudi theme is drawn');
        foreach (array_merge(...array_values(self::PRODUCTS_OF)) as $name) {
            $this->assertStringNotContainsString($name, $page);
        }
    }

    // ---- the app ------------------------------------------------------------------------------------------------------------------------------

    #[DataProvider('whatARailCanShow')]
    public function test_the_rail_the_app_is_told_to_fetch_holds_the_products_of_the_storefront_that_asks_and_no_other(array $source): void
    {
        $this->giveEveryThemeTheRail(source: $source);

        foreach (self::PRODUCTS_OF as $country => $own) {
            $names = $this->namesTheAppIsGivenFor(country: $country);

            sort($own);
            $this->assertSame($own, $names, "The rail of {$country} does not hold exactly its own products.");
        }
    }

    public function test_a_storefront_that_sells_nothing_yet_is_given_an_empty_rail_by_the_app_endpoint(): void
    {
        $this->giveEveryThemeTheRail(source: ['source' => 'new_arrival']);

        $home = $this->getJson('/api/v1/theme/home', ['X-Storefront' => 'QA'])->assertOk();

        $this->assertContains('product_slider', array_column($home->json('sections'), 'type'), 'the rail of the default storefront\'s theme is served');
        $this->assertSame([], $this->namesTheAppIsGivenFor(country: 'QA'));
    }

    /**
     * Whomever the shop asks to prove which guest they are (A2-07), the home page is handed out as it always was: the payload names no guest
     * of anybody's, only the id that stands for nobody in particular. The app fills the rail as its own guest, with its own secret; followed
     * as given, the rail is refused only where an id without a secret is nobody.
     */
    public function test_the_home_page_and_its_rail_reach_an_app_whomever_the_shop_asks_for_the_secret_of_a_guest(): void
    {
        $this->createGuestUsersTable();
        $this->giveEveryThemeTheRail(source: ['source' => 'new_arrival']);
        $guest = $this->getJson('/api/v1/get-guest-id?keeps_a_secret=1')->assertOk()->json();
        $asGiven = [GuestIdentifier::NOT_ASKED => 200, GuestIdentifier::ASKED_OF_GUESTS_WHO_HOLD_ONE => 200, GuestIdentifier::ASKED_OF_EVERY_GUEST => 401];
        $homes = [];

        foreach ($asGiven as $reading => $status) {
            config(['gcc.identity.guest_id.proof' => $reading]);
            $home = $this->getJson('/api/v1/theme/home', ['X-Storefront' => 'SA'])->assertOk();
            $source = collect($home->json('sections'))->firstWhere('type', 'product_slider')['source'];
            $rail = fn (array $caller, array $headers): TestResponse => $this->getJson(
                uri: $source['endpoint'] . '?' . http_build_query($caller + $source['params']),
                headers: $headers,
            );

            $homes[] = $home->getContent();
            $this->assertSame($status, $rail([], ['X-Storefront' => 'SA'])->getStatusCode(), $reading);
            $filled = $rail(['guest_id' => $guest['guest_id']], ['X-Storefront' => 'SA', GuestIdentifier::HEADER_OF_THE_PROOF => $guest['guest_secret']]);
            $this->assertEqualsCanonicalizing(self::PRODUCTS_OF['SA'], array_column($filled->assertOk()->json('products'), 'name'), $reading);
        }

        $this->assertCount(1, array_unique($homes));
    }
}

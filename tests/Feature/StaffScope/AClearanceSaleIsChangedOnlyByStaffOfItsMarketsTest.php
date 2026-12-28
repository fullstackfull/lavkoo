<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Storefront\StorefrontVisibility;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * a:234 on the staff's side, for the clearance sales and for the settings every deal shares: a clearance sale belongs to the set of markets
 * it runs in and is changed only by staff who work with every one of them, and a setting that orders the deals of the whole platform is
 * written only by staff who work with every market there is.
 *
 * The banners and the deals themselves are {@see APromotionIsChangedOnlyByStaffOfItsMarketsTest}'s. The requests go through the real routes,
 * the real permission check, the real controllers and repositories and the real screens; only the shell around a page is a stand-in.
 *
 * The world: four shops, each with a clearance sale of its own -- one that runs in Saudi Arabia, one in Kuwait, one that names no market and
 * so runs in all six, one in Kuwait and Saudi Arabia together -- and the sale of the in-house shop, whose markets a test gives it. Employee 70
 * holds the marketing screens; employee 1 is the master admin.
 */
class AClearanceSaleIsChangedOnlyByStaffOfItsMarketsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const SAUDI = 1;

    private const KUWAITI = 2;

    private const EVERYWHERE = 3;

    private const KUWAITI_AND_SAUDI = 4;

    private const MARKETS_OF = [
        self::SAUDI => ['SA'],
        self::KUWAITI => ['KW'],
        self::EVERYWHERE => [],
        self::KUWAITI_AND_SAUDI => ['KW', 'SA'],
    ];

    private const EVERY_MARKET = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    private const IN_HOUSE = 9;

    private const MASTER_ADMIN = 1;

    private const MARKETER = 70;

    /** A shop's id is its sale's plus this, so a door that names the shop is never answered by a sale that happens to share its id. */
    private const SHOP = 20;

    private const SALES = '/admin/deal/clearance-sale';

    private const SALES_SETUP = [
        'setup_by' => 'admin', 'discount_type' => 'flat', 'discount_amount' => 15, 'offer_active_time' => 'always',
        'clearance_sale_duration' => '01/01/2026 12:00:00 AM - 01/01/2036 12:00:00 AM',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Storage::fake('public');
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->buildTheClearanceSales();
        $this->runStaffScopeMigration();
        (require database_path('migrations/2026_12_08_100000_create_storefront_entity_visibility_table.php'))->up();
        $this->primeTaxSystemCache();
        $this->buildThePlatformsCurrency();

        $order = json_encode(['custom_sorting_status' => 0, 'sort_by' => null, 'out_of_stock_product' => null, 'temporary_close_sorting' => null]);
        DB::table('business_settings')->where('type', 'flash_deal_priority')->update(['value' => $order]);
        DB::table('business_settings')->insert([
            ['type' => 'pnc_language', 'value' => json_encode(['en'])],
            ['type' => 'feature_deal_priority', 'value' => $order],
        ]);

        $this->switchStorefronts(isOn: true);
        foreach (self::MARKETS_OF as $sale => $markets) {
            $this->runIn($sale, $markets);
        }
    }

    protected function tearDown(): void
    {
        StorefrontVisibility::flush();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the sale of a shop --------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> method, address, form; {sale} and {shop} stand for the ids */
    public static function everyDoorThatChangesTheSaleOfAShop(): array
    {
        return [
            'it is put on the home page' => ['POST', '/vendor-add', ['shopId' => '{shop}']],
            'it is hidden from the home page' => ['POST', '/update-status', ['id' => '{sale}']],
            'it is taken off the home page' => ['DELETE', '/delete-vendor/{sale}', []],
        ];
    }

    #[DataProvider('everyDoorThatChangesTheSaleOfAShop')]
    public function test_an_employee_changes_only_the_shops_sales_whose_every_market_is_theirs(string $method, string $door, array $form): void
    {
        foreach (['KW' => self::KUWAITI, 'SA' => self::SAUDI] as $country => $theirs) {
            DB::table('admin_country_scopes')->delete();
            $this->asTheMarketerOf($country);

            foreach (array_keys(self::MARKETS_OF) as $sale) {
                $this->waitingFor($door, $sale);
                $before = $this->everythingASaleIs();
                $answer = $this->through($method, $door, $form, $sale);

                if ($sale !== $theirs) {
                    $answer->assertNotFound();
                    $this->assertSame($before, $this->everythingASaleIs(), "sale {$sale} also runs outside {$country}, and was changed");

                    continue;
                }

                $this->assertContains($answer->getStatusCode(), [200, 302], 'this one is their own');
                $this->assertSame([$sale], $this->salesChangedSince($before));
            }
        }
    }

    #[DataProvider('everyDoorThatChangesTheSaleOfAShop')]
    public function test_nobody_else_is_held_to_a_market(string $method, string $door, array $form): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->assertEverySaleIsChanged($method, $door, $form);

        config(['gcc.staff.country_scopes' => false]);
        $this->giveCountries(adminId: self::MARKETER, countries: ['KW']);
        $this->signInAsStaff(adminId: self::MARKETER);
        $this->assertEverySaleIsChanged($method, $door, $form);

        $this->switchStaffScopesOn();
        $this->switchStorefronts(isOn: false);
        $this->assertEverySaleIsChanged($method, $door, $form);
    }

    /** The sale that is judged is the sale that is written: the one the address names, whatever id the body carries. */
    public function test_the_sale_taken_off_the_home_page_is_the_one_the_address_names(): void
    {
        $this->asTheMarketerOf('KW');
        $before = $this->everythingASaleIs();

        $this->delete(self::SALES . '/delete-vendor/' . self::KUWAITI, ['id' => self::SAUDI])->assertRedirect();

        $this->assertSame([self::KUWAITI], $this->salesChangedSince($before));
    }

    public function test_the_screen_of_the_shops_sales_lists_what_runs_in_the_employees_market_and_lets_them_change_what_is_theirs_alone(): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->assertSame(array_fill_keys(array_keys(self::MARKETS_OF), true), $this->salesListed());

        $this->asTheMarketerOf('KW');
        $this->assertSame([self::KUWAITI => true, self::EVERYWHERE => false, self::KUWAITI_AND_SAUDI => false], $this->salesListed());

        $this->switchStorefronts(isOn: false);
        $this->assertSame(array_fill_keys(array_keys(self::MARKETS_OF), true), $this->salesListed());
    }

    /** Putting a sale on the home page changes it, so the picker offers the ones the employee may change. */
    public function test_the_picker_of_shops_offers_only_the_sales_the_employee_may_put_on_the_home_page(): void
    {
        DB::table('stock_clearance_setups')->update(['show_in_homepage_once' => 0]);
        $every = array_map(static fn (int $sale): int => $sale + self::SHOP, array_keys(self::MARKETS_OF));
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->assertSame([$every, $every], [$this->shopsOffered(), $this->shopsFound()]);

        $this->asTheMarketerOf('KW');
        $this->assertSame([[self::KUWAITI + self::SHOP], [self::KUWAITI + self::SHOP]], [$this->shopsOffered(), $this->shopsFound()]);
    }

    // ---- the sale of the in-house shop ---------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function everyDoorThatChangesTheInHouseSale(): array
    {
        return [
            'it is switched off' => ['/status-update', ['status' => 0]],
            'its discount and its days are written' => ['/update-config', self::SALES_SETUP],
            'its search texts are written' => ['/update-seo-meta', ['meta_title' => 'Clearance', 'meta_description' => 'Everything must go']],
        ];
    }

    #[DataProvider('everyDoorThatChangesTheInHouseSale')]
    public function test_the_in_house_sale_is_changed_only_by_an_employee_whose_every_market_it_is(string $door, array $form): void
    {
        $this->asTheMarketerOf('KW');

        foreach ([[], ['SA'], ['KW', 'SA']] as $markets) {
            $this->runIn(self::IN_HOUSE, $markets);
            $before = $this->everythingASaleIs();

            $this->post(self::SALES . $door, $form)->assertNotFound();

            $this->assertSame($before, $this->everythingASaleIs(), 'the in-house sale of ' . (implode(', ', $markets) ?: 'every market') . ' was changed');
        }

        $this->runIn(self::IN_HOUSE, ['KW']);
        $before = $this->everythingASaleIs();
        $this->assertContains($this->post(self::SALES . $door, $form)->getStatusCode(), [200, 302]);
        $this->assertNotSame($before, $this->everythingASaleIs(), 'and the sale of their own market is theirs to change');
    }

    #[DataProvider('everyDoorThatChangesTheInHouseSale')]
    public function test_an_employee_of_every_market_changes_the_in_house_sale_wherever_it_runs(string $door, array $form): void
    {
        $this->asTheMarketerOf(...self::EVERY_MARKET);
        $before = $this->everythingASaleIs();

        $this->assertContains($this->post(self::SALES . $door, $form)->getStatusCode(), [200, 302]);

        $this->assertNotSame($before, $this->everythingASaleIs());
    }

    /** A sale that is not set up yet names no market, so the first one to be saved runs in all of them. */
    public function test_the_in_house_sale_is_set_up_for_the_first_time_only_by_an_employee_of_every_market(): void
    {
        DB::table('stock_clearance_setups')->where('id', self::IN_HOUSE)->delete();

        $this->asTheMarketerOf('KW');
        $this->post(self::SALES . '/update-config', self::SALES_SETUP)->assertNotFound();
        $this->assertSame(0, DB::table('stock_clearance_setups')->where('setup_by', 'admin')->count());

        $this->asTheMarketerOf(...self::EVERY_MARKET);
        $this->post(self::SALES . '/update-config', self::SALES_SETUP)->assertRedirect();
        $this->assertSame(1, DB::table('stock_clearance_setups')->where('setup_by', 'admin')->count());
    }

    public function test_the_screen_of_the_in_house_sale_disables_what_the_employee_may_not_save(): void
    {
        $this->asTheMarketerOf('KW');
        $this->assertSame(['switch' => false, 'offer' => false, 'search texts' => false], $this->inHouseControls());

        $this->runIn(self::IN_HOUSE, ['KW']);
        $this->assertSame(['switch' => true, 'offer' => true, 'search texts' => true], $this->inHouseControls());

        $this->runIn(self::IN_HOUSE, []);
        $this->switchStorefronts(isOn: false);
        $this->assertSame(['switch' => true, 'offer' => true, 'search texts' => true], $this->inHouseControls());
    }

    // ---- what every market shares --------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    public static function everySettingAllTheDealsShare(): array
    {
        $order = ['custom_sorting_status' => 1, 'sort_by' => 'a_to_z', 'out_of_stock_product' => 'hide', 'temporary_close_sorting' => 'hide'];

        return [
            'whether the home page shows the shops sales' => [self::SALES . '/update-offer-status', ['homepage-status' => 1]],
            'the order of the clearance shops and products' => [self::SALES . '/priority-setup-config', ['vendor_priorities_id' => [21]] + $order],
            'the order of the flash deals products' => ['/admin/business-settings/priority-setup/update-by-type', ['type' => 'flash_deal_priority'] + $order],
            'the order of the featured deals products' => ['/admin/business-settings/priority-setup/update-by-type', ['type' => 'feature_deal_priority'] + $order],
        ];
    }

    #[DataProvider('everySettingAllTheDealsShare')]
    public function test_a_setting_every_market_shares_is_written_only_by_an_employee_of_every_market(string $uri, array $form): void
    {
        $before = $this->settings();

        foreach ([['KW'], ['SA'], ['SA', 'AE', 'KW', 'QA', 'BH']] as $countries) {
            $this->asTheMarketerOf(...$countries);
            $this->post($uri, $form)->assertNotFound();
            $this->assertSame($before, $this->settings(), 'written by an employee of ' . implode(', ', $countries));
        }

        $this->asTheMarketerOf(...self::EVERY_MARKET);
        $this->assertContains($this->post($uri, $form)->getStatusCode(), [200, 302]);
        $this->assertNotSame($before, $this->settings());
    }

    #[DataProvider('everySettingAllTheDealsShare')]
    public function test_while_no_promotion_can_name_a_market_those_settings_are_judged_by_the_permission_alone(string $uri, array $form): void
    {
        $this->asTheMarketerOf('KW');
        $this->switchStorefronts(isOn: false);
        $before = $this->settings();

        $this->assertContains($this->post($uri, $form)->getStatusCode(), [200, 302]);

        $this->assertNotSame($before, $this->settings());
    }

    /** @return array<string, array{0: string, 1: string}> the page, and what of it writes a setting every market shares */
    public static function everyPageThatOffersOne(): array
    {
        return [
            'the button of the flash deals' => ['/admin/deal/flash', '//button[@data-bs-target="#prioritySetModal"]'],
            'the box of the flash deals' => ['/admin/deal/flash', '//form[contains(@action, "update-by-type")]'],
            'the button of the featured deals' => ['/admin/deal/feature', '//button[@data-bs-target="#prioritySetModal"]'],
            'the box of the featured deals' => ['/admin/deal/feature', '//form[contains(@action, "update-by-type")]'],
            'the tab beside the in-house sale' => [self::SALES, '//a[contains(@href, "clearance-sale/priority-setup")]'],
            'the tab beside the shops sales' => [self::SALES . '/vendor-offers', '//a[contains(@href, "clearance-sale/priority-setup")]'],
            'the home page switch of the shops sales' => [
                self::SALES . '/vendor-offers', '//input[@id="clearance-sale-vendor-offer-status" and not(@disabled)]',
            ],
        ];
    }

    #[DataProvider('everyPageThatOffersOne')]
    public function test_a_page_offers_a_setting_every_market_shares_only_to_an_employee_of_every_market(string $uri, string $control): void
    {
        $this->asTheMarketerOf('KW');
        $this->assertSame(0, $this->page($uri)->query($control)->length);

        $this->asTheMarketerOf(...self::EVERY_MARKET);
        $this->assertSame(1, $this->page($uri)->query($control)->length);

        DB::table('admin_country_scopes')->delete();
        $this->asTheMarketerOf('KW');
        $this->switchStorefronts(isOn: false);
        $this->assertSame(1, $this->page($uri)->query($control)->length);
    }

    #[DataProvider('theDealsWhoseProductsStandInAnOrder')]
    public function test_the_page_of_a_deal_opens_while_the_order_of_its_products_was_never_chosen(string $uri, string $setting, string $form): void
    {
        $this->asTheMarketerOf(...self::EVERY_MARKET);

        foreach (['', '[]', '{}'] as $kept) {
            DB::table('business_settings')->where('type', $setting)->update(['value' => $kept]);
            $this->assertSame(1, $this->page($uri)->query($form)->length, 'kept as "' . $kept . '"');
        }
    }

    /** @return array<string, array{string, string, string}> */
    public static function theDealsWhoseProductsStandInAnOrder(): array
    {
        return [
            'flash deals' => ['/admin/deal/flash', 'flash_deal_priority', '//form[contains(@action, "update-by-type")]'],
            'featured deals' => ['/admin/deal/feature', 'feature_deal_priority', '//form[contains(@action, "update-by-type")]'],
        ];
    }

    public function test_the_page_of_the_clearance_order_is_opened_only_by_an_employee_of_every_market(): void
    {
        $this->asTheMarketerOf('KW');
        $this->get(self::SALES . '/priority-setup')->assertNotFound();

        $this->asTheMarketerOf(...self::EVERY_MARKET);
        $this->get(self::SALES . '/priority-setup')->assertOk();
    }

    // ---- the world -----------------------------------------------------------------------------------------------------------------------

    /** The setups from their real migration, whose home-page list the shared world does not carry. */
    private function buildTheClearanceSales(): void
    {
        Schema::drop('stock_clearance_setups');
        (require database_path('migrations/2024_11_02_075917_create_stock_clearance_setups_table.php'))->up();
        Schema::table('stock_clearance_products', static function (Blueprint $table): void {
            $table->integer('shop_id')->nullable();
        });

        $sale = [
            'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 10, 'offer_active_time' => 'always', 'show_in_homepage' => 1,
            'show_in_homepage_once' => 1, 'duration_start_date' => '2026-01-01 00:00:00', 'duration_end_date' => '2037-01-01 00:00:00',
        ];
        DB::table('shops')->insert(['id' => 1, 'author_type' => 'admin', 'name' => 'In-house']);
        DB::table('stock_clearance_setups')->insert(['id' => self::IN_HOUSE, 'setup_by' => 'admin', 'user_id' => null, 'shop_id' => 0] + $sale);

        foreach (array_keys(self::MARKETS_OF) as $id) {
            DB::table('sellers')->insert(['id' => $id, 'status' => 'approved']);
            DB::table('shops')->insert(['id' => $id + self::SHOP, 'seller_id' => $id, 'name' => "Shop {$id}"]);
            DB::table('stock_clearance_setups')->insert(['id' => $id, 'setup_by' => 'vendor', 'user_id' => $id, 'shop_id' => $id + self::SHOP] + $sale);
        }
    }

    /** The deal pages print the price of their products. */
    private function buildThePlatformsCurrency(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
        });
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Saudi riyal', 'symbol' => 'SAR', 'code' => 'SAR']);
        DB::table('business_settings')->insert([
            ['type' => 'system_default_currency', 'value' => '1'],
            ['type' => 'currency_model', 'value' => 'single_currency'],
        ]);
    }

    private function switchStorefronts(bool $isOn): void
    {
        config(['gcc.storefronts.enabled' => $isOn] + array_fill_keys(
            array_map(static fn (string $country): string => "gcc.storefronts.countries.{$country}.active", self::EVERY_MARKET),
            true,
        ));
        StorefrontVisibility::flush();
    }

    /** @param list<string> $markets */
    private function runIn(int $sale, array $markets): void
    {
        StorefrontVisibility::set(entityType: StorefrontVisibility::CLEARANCE_SALE, entityId: $sale, countries: $markets);
    }

    private function asTheMarketerOf(string ...$countries): void
    {
        $this->switchStaffScopesOn();
        DB::table('admin_country_scopes')->delete();
        $this->giveCountries(adminId: self::MARKETER, countries: $countries);
        $this->signInAsStaff(adminId: self::MARKETER);
    }

    // ---- what a request does -------------------------------------------------------------------------------------------------------------

    /** Puts a sale where the door has something to do to it: off the home page's list for the door that adds it, on it for the others. */
    private function waitingFor(string $door, int $sale): void
    {
        DB::table('stock_clearance_setups')->where('id', $sale)
            ->update(['show_in_homepage' => 1, 'show_in_homepage_once' => $door === '/vendor-add' ? 0 : 1]);
    }

    /** @param array<string, mixed> $form */
    private function through(string $method, string $door, array $form, int $sale): TestResponse
    {
        $ids = ['{sale}' => (string) $sale, '{shop}' => (string) ($sale + self::SHOP)];

        return $this->call($method, self::SALES . strtr($door, $ids), array_map(static fn (mixed $value): mixed => $ids[$value] ?? $value, $form));
    }

    /** @param array<string, mixed> $form */
    private function assertEverySaleIsChanged(string $method, string $door, array $form): void
    {
        foreach (array_keys(self::MARKETS_OF) as $sale) {
            $this->waitingFor($door, $sale);
            $before = $this->everythingASaleIs();

            $this->assertContains($this->through($method, $door, $form, $sale)->getStatusCode(), [200, 302]);

            $this->assertSame([$sale], $this->salesChangedSince($before));
        }
    }

    /** @return array<string, array<int, array<string, mixed>>> the rows a clearance sale is made of, by their ids */
    private function everythingASaleIs(): array
    {
        return array_map(
            static fn (string $table): array => DB::table($table)->orderBy('id')->get()->keyBy('id')->map(static fn (object $row): array => (array) $row)->all(),
            ['sales' => 'stock_clearance_setups', 'search texts' => 'seo_meta_info', 'markets' => StorefrontVisibility::TABLE],
        );
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $before
     * @return list<int>
     */
    private function salesChangedSince(array $before): array
    {
        $now = $this->everythingASaleIs();

        return array_keys(array_filter($now['sales'], static fn (array $sale, int $id): bool => $sale !== $before['sales'][$id], ARRAY_FILTER_USE_BOTH));
    }

    /** @return array<string, string|null> */
    private function settings(): array
    {
        return DB::table('business_settings')->orderBy('type')->pluck('value', 'type')->all();
    }

    // ---- what a page says ----------------------------------------------------------------------------------------------------------------

    /** @return array<int, bool> the sales the vendor list shows, and whether its switch and its delete button are the employee's to use */
    private function salesListed(): array
    {
        $page = $this->page(self::SALES . '/vendor-offers');
        $sales = [];

        foreach ($page->query('//form[starts-with(@id, "vendor-status")]//input[@name="id"]') as $field) {
            /** @var DOMElement $field */
            $id = (int) $field->getAttribute('value');
            $isOpen = $page->query('//input[@id="vendor-status' . $id . '" and not(@disabled)]')->length > 0;
            $this->assertSame($isOpen, $page->query('//*[self::a or self::button][@data-id="vendor-' . $id . '"]')->length > 0, 'the switch and the delete button are for the same people');
            $sales[$id] = $isOpen;
        }

        ksort($sales);

        return $sales;
    }

    /** @return list<int> the shops the picker of the page offers */
    private function shopsOffered(): array
    {
        return $this->shopsIn($this->page(self::SALES . '/vendor-offers'));
    }

    /** @return list<int> the shops the search of the picker finds */
    private function shopsFound(): array
    {
        return $this->shopsIn($this->documentOf($this->get(self::SALES . '/vendor-search?searchValue=Shop')->assertOk()->json('result')));
    }

    /** @return list<int> */
    private function shopsIn(DOMXPath $page): array
    {
        $shops = array_map(
            static fn (DOMElement $field): int => (int) $field->getAttribute('value'),
            iterator_to_array($page->query('//input[starts-with(@id, "shop-id")]'), false),
        );
        sort($shops);

        return $shops;
    }

    /** @return array<string, bool> whether each control that saves the in-house sale is the employee's to use */
    private function inHouseControls(): array
    {
        $page = $this->page(self::SALES);

        return array_map(static function (string $form) use ($page): bool {
            $control = $page->query('//form[contains(@action, "' . $form . '")]//*[(self::input and @type="checkbox" and @name="status") or @type="submit"]');
            self::assertSame(1, $control->length, $form);

            return !$control->item(0)->hasAttribute('disabled');
        }, ['switch' => '/status-update', 'offer' => '/update-config', 'search texts' => '/update-seo-meta']);
    }

    private function page(string $uri): DOMXPath
    {
        return $this->documentOf($this->get($uri)->assertOk()->getContent());
    }

    private function documentOf(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8" ?>' . $html);

        return new DOMXPath($document);
    }
}

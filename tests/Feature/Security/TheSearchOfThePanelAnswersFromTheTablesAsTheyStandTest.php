<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Packages\AdvanceSearch\AdvanceSearch;
use App\Packages\AdvanceSearch\RowsThatHoldTheWords;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAdvancedSearchSchema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The search of the panel asks the tables at the moment somebody types: what was added a minute ago is found, a thing is found by its name in every language,
 * a long list of finds ends with the page that shows them all, and every address it offers is a page of the panel.
 */
class TheSearchOfThePanelAnswersFromTheTablesAsTheyStandTest extends TestCase
{
    use BuildsAdvancedSearchSchema;
    use BuildsFulfillmentSchema;
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const SEARCH = '/admin/v2/advanced-search';

    private const A_LANGUAGE_OF_THIS_TEST = 'probe-search';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildAdvancedSearchSchema();
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path('resources/lang/' . self::A_LANGUAGE_OF_THIS_TEST));
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_row_written_after_a_search_is_found_by_the_next_one_and_a_changed_name_is_the_one_that_finds(): void
    {
        $this->assertSame([], $this->rowsFoundBy(typed: 'quasarlynx', kind: 'users'));

        $this->aCustomer(id: 31, name: 'Quasarlynx Hollenbeck');
        $this->assertSame(['admin/customer/view/31'], $this->rowsFoundBy(typed: 'quasarlynx', kind: 'users'));

        DB::table('users')->where('id', 31)->update(['name' => 'Ondine Hollenbeck', 'f_name' => 'Ondine']);
        $this->assertSame([], $this->rowsFoundBy(typed: 'quasarlynx', kind: 'users'));
        $this->assertSame(['admin/customer/view/31'], $this->rowsFoundBy(typed: 'ondine', kind: 'users'));
    }

    public function test_no_row_is_left_in_the_cache_every_employee_shares(): void
    {
        $this->aCustomer(id: 31, name: 'Quasarlynx Hollenbeck');
        Cache::flush();
        $kept = [];
        $this->app['events']->listen(KeyWritten::class, static function ($event) use (&$kept): void {
            $kept[$event->key] = json_encode($event->value);
        });

        $this->assertSame(['admin/customer/view/31'], $this->rowsFoundBy(typed: 'quasarlynx', kind: 'users'));

        $this->assertSame([], array_keys(array_filter($kept, static fn (string $value): bool => str_contains($value, 'Quasarlynx'))));
    }

    /** @return array<string, array{0: string}> */
    public static function waysToWriteTheName(): array
    {
        return [
            'as it stands' => ['سيروم إشراقة البشرة'],
            'without the hamza and with a ha' => ['اشراقه البشره'],
            'the words the other way round' => ['البشرة سيروم'],
            'its English name' => ['radiance serum'],
        ];
    }

    #[DataProvider('waysToWriteTheName')]
    public function test_a_product_is_found_by_its_name_in_every_language_and_opens_its_file(string $typed): void
    {
        $this->insertStaffProduct(id: 71, country: 'SA', extra: ['name' => 'Radiance skin serum', 'slug' => 'radiance-skin-serum']);
        $this->insertStaffProduct(id: 72, country: 'SA', extra: ['name' => 'Shower gel', 'slug' => 'shower-gel']);
        $this->called(model: Product::class, id: 71, name: 'سيروم إشراقة البشرة');

        $this->assertSame(['admin/products/view/in-house/71'], $this->rowsFoundBy(typed: $typed, kind: 'products'));
    }

    /** @return array<string, array{0: string}> */
    public static function waysToWriteTheNumber(): array
    {
        return [
            'as it is stored' => ['+966500004101'],
            'as it is dialled at home' => ['0500004101'],
            'in groups' => ['+966 50 000 4101'],
            'in Arabic digits' => ['٠٥٠٠٠٠٤١٠١'],
            'its end' => ['4101'],
        ];
    }

    #[DataProvider('waysToWriteTheNumber')]
    public function test_a_customer_is_found_by_their_telephone_number_however_it_is_written(string $typed): void
    {
        $this->aCustomer(id: 31, name: 'Quasarlynx Hollenbeck', phone: '+966500004101');

        $this->assertSame(['admin/customer/view/31'], $this->rowsFoundBy(typed: $typed, kind: 'users'));
    }

    public function test_a_vendor_is_found_by_the_name_of_their_shop_and_carries_it(): void
    {
        DB::table('sellers')->insert(['id' => 42, 'f_name' => 'Ondine', 'l_name' => 'Vendorson', 'phone' => '+966500004201']);
        DB::table('shops')->insert(['id' => 5, 'seller_id' => 42, 'name' => 'Quasarlynx house']);
        $this->called(model: Shop::class, id: 5, name: 'بيت العطور');

        $this->assertSame(['admin/vendors/view/42'], $this->rowsFoundBy(typed: 'العطور', kind: 'sellers'));
        $found = $this->hitsOf(typed: 'quasarlynx', kind: 'sellers')[0];
        $this->assertStringContainsString('Ondine Vendorson', $found['about']);
        $this->assertStringContainsString('+966500004201', $found['about']);
    }

    public function test_an_order_is_found_by_its_number_and_says_where_it_stands_and_whose_it_is_leads_to_the_customer(): void
    {
        $this->aCustomer(id: 31, name: 'Quasarlynx Hollenbeck');
        DB::table('orders')->insert(['id' => 6201, 'customer_id' => 31, 'order_amount' => 11.11, 'order_status' => 'pending', 'order_group_id' => 'one-basket']);

        foreach (['6201', '#6201', '٦٢٠١'] as $typed) {
            $this->assertSame(['admin/orders/details/6201'], $this->rowsFoundBy(typed: $typed, kind: 'orders'), $typed);
            $this->assertSame(['admin/customer/view/31'], $this->rowsFoundBy(typed: $typed, kind: 'users'), $typed);
        }
        $this->assertSame(translate('pending') . ', ' . "SAR\u{00A0}11.11", $this->hitsOf(typed: '6201', kind: 'orders')[0]['now']);
    }

    public function test_the_account_the_till_sells_on_is_no_customer(): void
    {
        $this->aCustomer(id: 30, name: 'Quasarlynx till', email: User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT);
        $this->aCustomer(id: 31, name: 'Quasarlynx Hollenbeck');

        $this->assertSame(['admin/customer/view/31'], $this->rowsFoundBy(typed: 'quasarlynx', kind: 'users'));
    }

    public function test_the_best_rows_are_shown_and_their_list_is_opened_searched_for_the_same_words(): void
    {
        for ($id = 1; $id <= RowsThatHoldTheWords::AT_MOST + 4; $id++) {
            $this->aCustomer(id: $id, name: 'Aquasarlynx ' . $id);
        }
        $this->aCustomer(id: 90, name: 'Quasarlynx Hollenbeck');
        $this->aCustomer(id: 91, name: 'Aquasarlynx the newest');

        $hits = $this->hitsOf(typed: 'quasarlynx', kind: 'users');
        $last = array_pop($hits);

        $this->assertCount(RowsThatHoldTheWords::AT_MOST, $hits);
        $this->assertContains('admin/customer/view/90', array_column($hits, 'uri'), 'a name that begins with the word stands before the many that only hold it');
        $this->assertSame(['admin/customer/list', true], [$last['uri'], $last['is_a_list']]);
        $this->click(hit: $last, typed: 'quasarlynx')->assertRedirect(url('admin/customer/list') . '?keyword=quasarlynx&searchValue=quasarlynx');
    }

    public function test_a_few_rows_need_no_list_and_a_kind_without_pages_of_its_own_is_its_list(): void
    {
        $this->aCustomer(id: 31, name: 'Quasarlynx Hollenbeck');
        DB::table('categories')->insert(['id' => 52, 'name' => 'Quasarlynx care', 'slug' => 'quasarlynx-care', 'parent_id' => 51, 'position' => 1]);
        $this->called(model: Category::class, id: 52, name: 'عناية');

        $this->assertSame(['admin/customer/view/31'], array_column($this->hitsOf(typed: 'quasarlynx', kind: 'users'), 'uri'));
        $this->assertSame(['admin/sub-category/view'], array_column($this->hitsOf(typed: 'عناية', kind: 'categories'), 'uri'));
    }

    public function test_an_employee_of_one_country_finds_their_own_product_among_many_of_another(): void
    {
        $this->insertStaffProduct(id: 7001, country: 'KW', extra: ['name' => 'Quasarlynx of Kuwait', 'slug' => 'kw']);
        for ($id = 7002; $id <= 7002 + 3 * RowsThatHoldTheWords::AT_MOST; $id++) {
            $this->insertStaffProduct(id: $id, country: 'SA', extra: ['name' => 'Quasarlynx ' . $id, 'slug' => 'sa-' . $id]);
        }
        DB::table('admin_roles')->insert(['id' => 8, 'name' => 'Catalog', 'module_access' => json_encode(['catalog']), 'status' => 1]);
        DB::table('admins')->insert(['id' => 8, 'name' => 'Employee', 'email' => 'employee@example.test', 'admin_role_id' => 8, 'status' => 1]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 8, countries: ['KW']);

        $this->assertSame(['admin/products/view/in-house/7001'], array_column($this->hitsOf(typed: 'quasarlynx', kind: 'products', adminId: 8), 'uri'));
    }

    public function test_every_address_the_search_can_offer_is_a_page_of_the_panel(): void
    {
        $values = ['{id}' => '7', '{slug}' => 'about-us', '{panel}' => 'in-house', '{level}' => 'sub-sub-category', '{status}' => 'pending'];

        foreach ((new AdvanceSearch(type: 'admin', keyword: ''))->getModels() as $type => $kind) {
            if ($type === 'auctions') {
                continue;
            }
            foreach (array_filter([$kind['page'], $kind['list']]) as $address) {
                $route = Route::getRoutes()->match(Request::create(uri: '/' . strtr($address, $values)));

                $this->assertStringStartsWith('admin.', (string) $route->getName(), $type . ': ' . $address);
            }
        }
    }

    public function test_every_page_the_search_names_is_a_page_of_the_panel_and_has_its_own_name(): void
    {
        $menu = (new AdvanceSearch(type: 'admin', keyword: ''))->adminMenuWithRoutes();
        $index = json_decode((string) file_get_contents(public_path('json/admin/admin_formatted_routes.json')), true);
        $pages = array_filter($index, static fn (array $page): bool => !in_array($page['uri'], array_column($menu, 'uri'), true) && !str_starts_with($page['view'], 'auction::'));

        $this->assertGreaterThan(60, count($menu));
        $this->assertGreaterThan(100, count($pages));
        foreach ([...$menu, ...$pages] as $page) {
            $this->assertStringStartsWith('admin.', (string) Route::getRoutes()->match(Request::create(uri: '/' . $page['uri']))->getName(), $page['uri']);
        }
        foreach (['the menu' => $menu, 'the other pages' => $pages] as $list => $named) {
            $names = array_count_values(array_map(translate(...), array_column($named, 'page_title')));
            $this->assertSame([], array_keys(array_filter($names, static fn (int $times): bool => $times > 1)), 'two entries of ' . $list . ' are called the same');
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> what is typed, the address, the group and the name it is found under */
    public static function pagesByTheirWords(): array
    {
        return [
            'its name' => ['طلبات السحب', 'admin/vendors/withdraw-list', 'menu', 'طلبات السحب للبائعين'],
            'its name without the hamza' => ['اعدادات المتجر', 'admin/business-settings/inhouse-shop/setup', 'page', 'إعدادات المتجر'],
            'its English name' => ['withdraw method', 'admin/third-party/withdraw-method/add', 'page', 'إضافة طريقة سحب'],
        ];
    }

    #[DataProvider('pagesByTheirWords')]
    public function test_a_page_is_found_by_its_name_in_the_language_of_the_reader_and_in_english(string $typed, string $uri, string $group, string $name): void
    {
        session(['local' => 'sa']);

        $found = array_column($this->hitsOf(typed: $typed, kind: $group), 'page_title_value', 'uri');

        $this->assertArrayHasKey($uri, $found);
        $this->assertSame($name, $found[$uri]);
    }

    public function test_a_page_that_only_shows_the_word_is_listed_last_with_the_sentence_it_stands_in(): void
    {
        session(['local' => 'en']);

        $answer = $this->actingAs(Admin::query()->findOrFail(1), 'admin')->getJson(self::SEARCH . '?' . http_build_query(['keyword' => 'withdraw']))->assertOk()->json('result');

        $this->assertSame('mention', array_key_last($answer));
        foreach ($answer['mention'] as $mention) {
            $this->assertStringContainsStringIgnoringCase('withdraw', $mention['about'], $mention['uri']);
            $this->assertStringNotContainsStringIgnoringCase('withdraw', $mention['page_title_value'], $mention['uri']);
        }
    }

    public function test_a_word_the_owner_changes_on_the_screen_of_the_languages_is_the_one_that_finds_the_page(): void
    {
        File::ensureDirectoryExists(base_path('resources/lang/' . self::A_LANGUAGE_OF_THIS_TEST));
        $words = base_path('resources/lang/' . self::A_LANGUAGE_OF_THIS_TEST . '/messages.php');
        File::put($words, '<?php return ["approved_Products" => "The green shelf"];');
        File::put(base_path('resources/lang/' . self::A_LANGUAGE_OF_THIS_TEST . '/new-messages.php'), '<?php return [];');
        session(['local' => self::A_LANGUAGE_OF_THIS_TEST]);

        $this->assertSame(['The green shelf'], array_column($this->hitsOf(typed: 'green shelf', kind: 'menu'), 'page_title_value'));

        File::put($words, '<?php return ["approved_Products" => "Zephyrglass"];');
        $this->assertSame([], $this->hitsOf(typed: 'green shelf', kind: 'menu'));
        $this->assertSame(['Zephyrglass'], array_column($this->hitsOf(typed: 'zephyrglass', kind: 'menu'), 'page_title_value'));
    }

    private function aCustomer(int $id, string $name, ?string $phone = null, ?string $email = null): void
    {
        [$first, $last] = explode(' ', $name, 2);
        DB::table('users')->insert(['id' => $id, 'name' => $name, 'f_name' => $first, 'l_name' => $last, 'phone' => $phone, 'email' => $email]);
    }

    private function called(string $model, int $id, string $name): void
    {
        DB::table('translations')->insert(['translationable_type' => $model, 'translationable_id' => $id, 'locale' => 'sa', 'key' => 'name', 'value' => $name]);
    }

    /** @return list<array<string, mixed>> */
    private function hitsOf(string $typed, string $kind, int $adminId = 1): array
    {
        $answer = $this->actingAs(Admin::query()->findOrFail($adminId), 'admin')->getJson(self::SEARCH . '?' . http_build_query(['keyword' => $typed]))->assertOk();

        return $answer->json('result.' . $kind) ?? [];
    }

    /** @return list<string> */
    private function rowsFoundBy(string $typed, string $kind): array
    {
        return array_column(array_filter($this->hitsOf(typed: $typed, kind: $kind), static fn (array $hit): bool => !isset($hit['is_a_list'])), 'uri');
    }

    /** @param array<string, mixed> $hit */
    private function click(array $hit, string $typed): TestResponse
    {
        return $this->actingAs(Admin::query()->findOrFail(1), 'admin')->post('/admin/advanced-search-recent', [
            'routeName' => $hit['page_title_value'], 'routeUri' => $hit['uri'], 'routeFullUrl' => url($hit['uri']), 'searchKeyword' => $typed, 'response' => json_encode($hit),
        ]);
    }
}

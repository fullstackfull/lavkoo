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
use App\Models\Banner;
use App\Services\EntityPageBannerService;
use App\Services\Storefront\PromotionMarkets;
use App\Services\Storefront\StorefrontVisibility;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\CountsQueries;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * a:234 on the staff's side: a banner and a deal belong to the set of markets they run in, and are changed only by staff who work with every
 * one of those markets (GCC-14c, GCC-17).
 *
 * The requests go through the real routes, the real permission check, the real controllers and repositories, and the real SCREENS: only the
 * shell around a page is a stand-in. What a customer is shown of the same rows is
 * {@see \Tests\Feature\Storefront\EveryPromotionLedgerAndThemeIsReadInItsOwnMarketTest}'s.
 *
 * The world: every kind of promotion a storefront shows one of at a time -- the welcome popup, the flash deal, the featured deal -- has the
 * same four rows: one of Saudi Arabia, one of Kuwait, one that names no market and so runs in all six, one of Kuwait and Saudi Arabia
 * together. Employee 70 holds the marketing screens and works with the one country a test gives them, Kuwait where it says no other;
 * employee 1 is the master admin.
 */
class APromotionIsChangedOnlyByStaffOfItsMarketsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use CountsQueries;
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

    private const MASTER_ADMIN = 1;

    private const MARKETER = 70;

    /** The two kinds of deal are rows of one table, so a featured deal's id is the row above plus this. */
    private const FEATURED = 10;

    /** @var array<string, array<string, string|int>> what a kind is stored as, the column that says it is live, the first of its ids, and its addresses */
    private const KINDS = [
        'a welcome popup' => [
            'entity' => StorefrontVisibility::BANNER, 'table' => 'banners', 'live' => 'published', 'from' => 0,
            'list' => '/admin/banner/list', 'switch' => '/admin/banner/status', 'edit' => '/admin/banner/update/',
            'editForm' => '/admin/banner/update/', 'add' => '/admin/banner/add', 'addForm' => '/admin/banner/list',
        ],
        'a flash deal' => [
            'entity' => StorefrontVisibility::FLASH_DEAL, 'table' => 'flash_deals', 'live' => 'status', 'from' => 0,
            'list' => '/admin/deal/flash', 'switch' => '/admin/deal/status-update', 'edit' => '/admin/deal/update/',
            'editForm' => '/admin/deal/update/', 'add' => '/admin/deal/flash', 'addForm' => '/admin/deal/flash/add',
        ],
        'a featured deal' => [
            'entity' => StorefrontVisibility::FLASH_DEAL, 'table' => 'flash_deals', 'live' => 'status', 'from' => self::FEATURED,
            'list' => '/admin/deal/feature', 'switch' => '/admin/deal/feature-status', 'edit' => '/admin/deal/update/',
            'editForm' => '/admin/deal/feature-update/', 'add' => '/admin/deal/flash', 'addForm' => '/admin/deal/feature/new',
        ],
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
        $this->runStaffScopeMigration();
        (require database_path('migrations/2026_12_08_100000_create_storefront_entity_visibility_table.php'))->up();
        $this->primeTaxSystemCache();
        $this->buildThePlatformsCurrency();
        DB::table('business_settings')->insert([
            ['type' => 'pnc_language', 'value' => json_encode(['en'])],
            ['type' => 'feature_deal_priority', 'value' => json_encode([])],
        ]);
        DB::table('shops')->insert(['id' => 1, 'author_type' => 'admin', 'name' => 'In-house']);
        $this->insertStaffProduct(id: 2, country: 'KW');

        foreach (array_keys(self::MARKETS_OF) as $row) {
            $deal = ['status' => 0, 'banner' => 'a.webp', 'start_date' => '2026-01-01', 'end_date' => '2099-01-01'];

            DB::table('banners')->insert([
                'id' => $row, 'theme' => theme_root_path(), 'banner_type' => 'Popup Banner', 'photo' => 'a.webp', 'published' => 0,
            ]);
            DB::table('flash_deals')->insert([
                ['id' => $row, 'title' => "Flash {$row}", 'deal_type' => 'flash_deal'] + $deal,
                ['id' => $row + self::FEATURED, 'title' => "Featured {$row}", 'deal_type' => 'feature_deal'] + $deal,
            ]);
        }

        $this->switchStorefronts(isOn: true);
        foreach (self::KINDS as $kind) {
            foreach (self::MARKETS_OF as $row => $markets) {
                StorefrontVisibility::set(entityType: $kind['entity'], entityId: $row + $kind['from'], countries: $markets);
            }
        }
    }

    protected function tearDown(): void
    {
        StorefrontVisibility::flush();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- who may change a promotion -----------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>}> kind, method, uri with {id}, and what the form sends */
    public static function everyDoorThatOpensOrChangesAPromotion(): array
    {
        $banner = ['banner_type' => 'Popup Banner', 'resource_type' => 'custom', 'url' => 'https://shop.example.test/sale', 'title' => 'Changed'];
        $deal = ['lang' => ['en'], 'title' => ['Changed'], 'start_date' => '2026-02-01', 'end_date' => '2098-01-01'];

        return [
            'a popup is switched on' => ['a welcome popup', 'POST', '/admin/banner/status', ['id' => '{id}', 'status' => 1]],
            'a popup is deleted' => ['a welcome popup', 'POST', '/admin/banner/delete', ['id' => '{id}']],
            'a popup is opened to be edited' => ['a welcome popup', 'GET', '/admin/banner/update/{id}', []],
            'a popup is edited' => ['a welcome popup', 'POST', '/admin/banner/update/{id}', $banner],
            'a flash deal is switched on' => ['a flash deal', 'POST', '/admin/deal/status-update', ['id' => '{id}', 'status' => 1]],
            'a flash deal is opened to be edited' => ['a flash deal', 'GET', '/admin/deal/update/{id}', []],
            'a flash deal is edited' => ['a flash deal', 'POST', '/admin/deal/update/{id}', $deal + ['deal_type' => 'flash_deal']],
            'a featured deal is switched on' => ['a featured deal', 'POST', '/admin/deal/feature-status', ['id' => '{id}', 'status' => 1]],
            'a featured deal is opened to be edited' => ['a featured deal', 'GET', '/admin/deal/feature-update/{id}', []],
            'a featured deal is edited' => ['a featured deal', 'POST', '/admin/deal/update/{id}', $deal + ['deal_type' => 'feature_deal']],
            'a featured deal is marked' => ['a featured deal', 'POST', '/admin/deal/feature-update', ['id' => '{id}', 'featured' => 1]],
        ];
    }

    #[DataProvider('everyDoorThatOpensOrChangesAPromotion')]
    public function test_an_employee_opens_and_changes_only_the_promotions_whose_every_market_is_theirs(string $kind, string $method, string $uri, array $form): void
    {
        $this->asTheMarketerOf('KW');

        $this->assertThisIsTheOnlyOneTheyMayTouch(self::KUWAITI, $kind, $method, $uri, $form);
    }

    /** A promotion that names no market runs in all six, so it is no more the default market's own than it is any other's. */
    #[DataProvider('everyDoorThatOpensOrChangesAPromotion')]
    public function test_an_employee_of_the_default_market_is_held_to_it_like_any_other(string $kind, string $method, string $uri, array $form): void
    {
        $this->asTheMarketerOf('SA');

        $this->assertThisIsTheOnlyOneTheyMayTouch(self::SAUDI, $kind, $method, $uri, $form);
    }

    #[DataProvider('everyDoorThatOpensOrChangesAPromotion')]
    public function test_the_master_admin_opens_and_changes_every_one_of_them(string $kind, string $method, string $uri, array $form): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        foreach (array_keys(self::MARKETS_OF) as $row) {
            $answer = $this->through(method: $method, uri: $uri, form: $form, id: $row + self::KINDS[$kind]['from']);

            $this->assertContains($answer->getStatusCode(), [200, 302], 'row ' . $row);
        }
    }

    /** The switches as they ship: a market's assignment narrows no employee while the staff scopes are off, as it narrows no other screen. */
    #[DataProvider('everyDoorThatOpensOrChangesAPromotion')]
    public function test_while_the_staff_scopes_are_off_nobody_is_held_to_a_market(string $kind, string $method, string $uri, array $form): void
    {
        $this->giveCountries(adminId: self::MARKETER, countries: ['KW']);
        $this->signInAsStaff(adminId: self::MARKETER);

        $answer = $this->through(method: $method, uri: $uri, form: $form, id: self::SAUDI + self::KINDS[$kind]['from']);

        $this->assertContains($answer->getStatusCode(), [200, 302]);
    }

    /** A central deal may hold the goods of the markets it runs in, so an employee fills it with their own products; the deal itself stays as it is. */
    public function test_an_employee_puts_their_own_product_in_a_deal_that_runs_in_their_market_and_in_no_other(): void
    {
        $this->asTheMarketerOf('KW');

        foreach ([self::KUWAITI, self::EVERYWHERE, self::KUWAITI_AND_SAUDI, self::FEATURED + self::EVERYWHERE] as $deal) {
            $this->get('/admin/deal/add-product/' . $deal)->assertOk();
            $this->post('/admin/deal/add-product/' . $deal, ['product_id' => [2]])->assertRedirect();
            $this->assertSame([2], DB::table('flash_deal_products')->where('flash_deal_id', $deal)->pluck('product_id')->map(intval(...))->all());
        }

        foreach ([self::SAUDI, self::FEATURED + self::SAUDI] as $deal) {
            $this->get('/admin/deal/add-product/' . $deal)->assertNotFound();
            $this->post('/admin/deal/add-product/' . $deal, ['product_id' => [2]])->assertNotFound();
            $this->assertSame(0, DB::table('flash_deal_products')->where('flash_deal_id', $deal)->count());
        }
    }

    // ---- what the list of a kind shows ---------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function everyKind(): array
    {
        return array_combine(array_keys(self::KINDS), array_map(static fn (string $kind): array => [$kind], array_keys(self::KINDS)));
    }

    #[DataProvider('everyKind')]
    public function test_an_employee_is_listed_what_runs_in_their_market_and_may_change_only_what_is_theirs_alone(string $kind): void
    {
        $this->asTheMarketerOf('KW');

        $this->assertSame([
            self::KUWAITI => ['markets' => 'KW', 'may change' => true],
            self::EVERYWHERE => ['markets' => translate('every_market'), 'may change' => false],
            self::KUWAITI_AND_SAUDI => ['markets' => 'KW, SA', 'may change' => false],
        ], $this->listed($kind));
    }

    #[DataProvider('everyKind')]
    public function test_the_master_admin_is_listed_every_one_with_its_markets_named(string $kind): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->assertSame([
            self::SAUDI => ['markets' => 'SA', 'may change' => true],
            self::KUWAITI => ['markets' => 'KW', 'may change' => true],
            self::EVERYWHERE => ['markets' => translate('every_market'), 'may change' => true],
            self::KUWAITI_AND_SAUDI => ['markets' => 'KW, SA', 'may change' => true],
        ], $this->listed($kind));
    }

    #[DataProvider('everyKindOfDeal')]
    public function test_the_list_asks_no_more_for_many_live_deals_than_for_two(string $kind): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $list = fn (): DOMXPath => $this->page(self::KINDS[$kind]['list']);
        $this->liveDeals(like: $kind, from: 101, to: 102);
        $list();
        $ofTwo = $this->queriesOf($list);
        $this->liveDeals(like: $kind, from: 103, to: 112);
        $list();

        $this->assertLessThanOrEqual($ofTwo, $this->queriesOf($list));
        $this->assertCount(16, $this->listed($kind));
    }

    private function liveDeals(string $like, int $from, int $to): void
    {
        $type = (string) DB::table('flash_deals')->where('id', self::SAUDI + self::KINDS[$like]['from'])->value('deal_type');
        foreach (range($from, $to) as $deal) {
            DB::table('flash_deals')->insert(['id' => $deal, 'title' => "One more {$deal}", 'deal_type' => $type, 'status' => 1, 'banner' => 'a.webp', 'start_date' => '2026-01-01', 'end_date' => '2099-01-01']);
            StorefrontVisibility::set(entityType: StorefrontVisibility::FLASH_DEAL, entityId: $deal, countries: [$deal % 2 === 0 ? 'KW' : 'SA']);
        }
    }

    /** @return array<string, array{0: string}> */
    public static function everyKindOfDeal(): array
    {
        return ['a flash deal' => ['a flash deal'], 'a featured deal' => ['a featured deal']];
    }

    #[DataProvider('everyKind')]
    public function test_while_storefronts_are_off_the_list_names_no_market(string $kind): void
    {
        $this->switchStorefronts(isOn: false);
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->assertSame(
            array_fill_keys(array_keys(self::MARKETS_OF), ['markets' => null, 'may change' => true]),
            $this->listed($kind),
        );
    }

    // ---- one live promotion per storefront -----------------------------------------------------------------------------------------------

    #[DataProvider('everyKind')]
    public function test_a_promotion_that_goes_live_switches_off_the_live_ones_it_is_shown_beside_and_no_other(string $kind): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->live($kind, [self::SAUDI, self::EVERYWHERE, self::KUWAITI_AND_SAUDI]);

        $this->switched($kind, self::KUWAITI, isOn: true);

        $this->assertSame([self::SAUDI, self::KUWAITI], $this->liveOnesOf($kind), 'the Saudi one shares no storefront with the Kuwaiti one');

        $this->switched($kind, self::SAUDI, isOn: false);

        $this->assertSame([self::KUWAITI], $this->liveOnesOf($kind), 'switching one off touches no other');
    }

    #[DataProvider('everyKind')]
    public function test_while_storefronts_are_off_one_promotion_of_the_kind_is_live_on_the_platform(string $kind): void
    {
        $this->live($kind, [self::SAUDI, self::EVERYWHERE, self::KUWAITI_AND_SAUDI]);
        $this->switchStorefronts(isOn: false);
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->switched($kind, self::KUWAITI, isOn: true);

        $this->assertSame([self::KUWAITI], $this->liveOnesOf($kind));
    }

    #[DataProvider('everyKind')]
    public function test_an_employee_may_not_go_live_over_a_promotion_that_also_runs_elsewhere(string $kind): void
    {
        $this->asTheMarketerOf('KW');
        $this->live($kind, [self::SAUDI, self::EVERYWHERE]);

        $this->switched($kind, self::KUWAITI, isOn: true);

        $this->assertSame(
            [self::SAUDI, self::EVERYWHERE],
            $this->liveOnesOf($kind),
            'the central one is not Kuwait\'s to switch off, and two live ones in one storefront are none',
        );

        $this->live($kind, [self::SAUDI]);
        $this->switched($kind, self::KUWAITI, isOn: true);

        $this->assertSame([self::SAUDI, self::KUWAITI], $this->liveOnesOf($kind));
    }

    #[DataProvider('everyKind')]
    public function test_a_live_promotion_whose_markets_are_widened_switches_off_the_live_ones_there(string $kind): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->live($kind, [self::SAUDI, self::KUWAITI]);

        $this->edited($kind, self::KUWAITI, markets: ['KW', 'AE']);
        $this->assertSame([self::SAUDI, self::KUWAITI], $this->liveOnesOf($kind), 'the Emirates had none live');

        $this->edited($kind, self::KUWAITI, markets: ['KW', 'SA']);
        $this->assertSame([self::KUWAITI], $this->liveOnesOf($kind));
    }

    /** Only the welcome popup is shown one at a time: publishing it retires popups and no banner of any other type. */
    public function test_a_popup_that_goes_live_leaves_every_other_type_of_banner_published(): void
    {
        DB::table('banners')->insert([
            ['id' => 50, 'theme' => theme_root_path(), 'banner_type' => 'Main Banner', 'published' => 1],
            ['id' => 51, 'theme' => theme_root_path(), 'banner_type' => 'Footer Banner', 'published' => 1],
        ]);
        $this->live('a welcome popup', [self::EVERYWHERE, 50, 51]);
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->switched('a welcome popup', self::KUWAITI, isOn: true);

        $this->assertSame([self::KUWAITI, 50, 51], $this->liveOnesOf('a welcome popup'));
    }

    // ---- the market chooser of the forms -------------------------------------------------------------------------------------------------

    #[DataProvider('everyKind')]
    public function test_the_form_of_a_new_promotion_offers_the_markets_of_the_employee_and_none_is_chosen(string $kind): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->assertSame(['offered' => self::EVERY_MARKET, 'chosen' => []], $this->chooserOn(self::KINDS[$kind]['addForm']));

        $this->asTheMarketerOf('KW');
        $this->assertSame(['offered' => ['KW'], 'chosen' => []], $this->chooserOn(self::KINDS[$kind]['addForm']));
    }

    #[DataProvider('everyKind')]
    public function test_a_new_promotion_runs_in_the_markets_chosen_and_in_every_one_only_for_those_who_hold_every_one(string $kind): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $this->assertSame(['AE', 'KW'], $this->marketsOfANew($kind, chosen: ['KW', 'AE']));
        $this->assertSame([], $this->marketsOfANew($kind, chosen: ['']), 'nothing chosen is every market, which names none');

        $this->asTheMarketerOf('KW');
        $this->assertSame(['KW'], $this->marketsOfANew($kind, chosen: ['']), 'and for a Kuwait employee it is Kuwait');
        $this->assertSame(['KW'], $this->marketsOfANew($kind, chosen: ['SA', 'AE']), 'a market that is not theirs is not theirs to post either');
    }

    #[DataProvider('everyKind')]
    public function test_the_form_of_a_stored_promotion_shows_its_markets_and_stores_the_ones_chosen_instead(string $kind): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $id = self::KUWAITI_AND_SAUDI + self::KINDS[$kind]['from'];
        $entity = self::KINDS[$kind]['entity'];

        $this->assertSame(['offered' => self::EVERY_MARKET, 'chosen' => ['SA', 'KW']], $this->chooserOn(self::KINDS[$kind]['editForm'] . $id));

        $this->edited($kind, self::KUWAITI_AND_SAUDI, markets: ['AE']);
        $this->assertSame(['AE'], StorefrontVisibility::storefrontsOf($entity, $id));

        $this->edited($kind, self::KUWAITI_AND_SAUDI, markets: null);
        $this->assertSame(['AE'], StorefrontVisibility::storefrontsOf($entity, $id), 'a form without the field asks nothing about markets');

        $this->edited($kind, self::KUWAITI_AND_SAUDI, markets: ['']);
        $this->assertSame([], StorefrontVisibility::storefrontsOf($entity, $id), 'the empty choice of the chooser is every market');
    }

    #[DataProvider('everyKind')]
    public function test_a_change_of_markets_leaves_a_line_in_the_audit_trail(string $kind): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->edited($kind, self::KUWAITI, markets: ['KW', 'AE']);
        $this->edited($kind, self::KUWAITI, markets: ['AE', 'KW']);

        $lines = DB::table('audit_logs')->where('action', 'like', 'promotion.%_markets_changed')->get();
        $this->assertCount(1, $lines, 'the same markets in another order are no change');
        $this->assertSame(self::KUWAITI + self::KINDS[$kind]['from'], (int) $lines[0]->subject_id);
        $this->assertSame([['markets' => ['KW']], ['markets' => ['AE', 'KW']]], [json_decode($lines[0]->before, true), json_decode($lines[0]->after, true)]);
    }

    #[DataProvider('everyKind')]
    public function test_while_storefronts_are_off_no_form_asks_for_a_market_and_none_is_stored(string $kind): void
    {
        $this->switchStorefronts(isOn: false);
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->assertNull($this->chooserOn(self::KINDS[$kind]['addForm']));
        $this->assertNull($this->chooserOn(self::KINDS[$kind]['editForm'] . (self::KUWAITI + self::KINDS[$kind]['from'])));

        $before = DB::table(StorefrontVisibility::TABLE)->count();
        $this->marketsOfANew($kind, chosen: ['KW']);
        $this->edited($kind, self::KUWAITI, markets: ['AE']);
        $this->assertSame($before, DB::table(StorefrontVisibility::TABLE)->count());
    }

    /** No market named means every market, so an employee who holds none may not make the widest promotion there is by choosing nothing. */
    #[DataProvider('everyKind')]
    public function test_an_employee_whose_countries_grant_no_market_creates_no_promotion(string $kind): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::MARKETER, countries: ['XX']);
        $this->signInAsStaff(adminId: self::MARKETER);
        $before = DB::table(self::KINDS[$kind]['table'])->count();

        $this->post(self::KINDS[$kind]['add'], $this->aNew($kind));

        $this->assertSame($before, DB::table(self::KINDS[$kind]['table'])->count());
    }

    /** The mapping is keyed by a row's id, so a banner that is gone takes its markets with it. */
    public function test_a_deleted_banner_leaves_no_market_behind(): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->post('/admin/banner/delete', ['id' => self::KUWAITI])->assertOk();

        $this->assertSame([], StorefrontVisibility::storefrontsOf(StorefrontVisibility::BANNER, self::KUWAITI));
        $this->assertSame(['SA'], StorefrontVisibility::storefrontsOf(StorefrontVisibility::BANNER, self::SAUDI));
    }

    /** Two people, or two presses, delete the same row: the second is told that it is gone. */
    public function test_deleting_what_is_already_gone_answers_that_it_is_not_there(): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $banners = DB::table('banners')->count();

        $this->post('/admin/banner/delete', ['id' => 9999])->assertNotFound();
        $this->from('/admin/brand/list')->post('/admin/brand/delete', ['id' => 9999, 'brand_id' => 1])->assertRedirect('/admin/brand/list');
        $this->from('/admin/category/view')->post('/admin/category/delete', ['id' => 9999, 'category_id' => 1])->assertRedirect('/admin/category/view');

        $this->assertSame($banners, DB::table('banners')->count());
    }

    // ---- the other door to a banner: the form of a category or a brand -------------------------------------------------------------------

    public function test_a_page_banner_uploaded_on_a_category_form_never_rewrites_one_that_heads_the_page_elsewhere(): void
    {
        DB::table('categories')->insert(['id' => 5, 'name' => 'Care', 'position' => 0]);
        DB::table('banners')->insert([
            'id' => 60, 'theme' => theme_root_path(), 'banner_type' => 'Category Banner', 'resource_type' => 'category', 'resource_id' => 5,
            'photo' => 'central.webp', 'published' => 1,
        ]);
        $this->asTheMarketerOf('KW');
        $pageBanners = app(EntityPageBannerService::class);

        $pageBanners->sync(entity: 'category', resourceId: 5, image: UploadedFile::fake()->image('kuwait.png'));

        $this->assertSame('central.webp', DB::table('banners')->where('id', 60)->value('photo'), 'the central banner heads the page in five other markets');
        $theirs = Banner::query()->where('resource_id', 5)->where('id', '!=', 60)->sole();
        $this->assertSame(['KW'], StorefrontVisibility::storefrontsOf(StorefrontVisibility::BANNER, $theirs->id));
        $this->assertSame($theirs->id, $pageBanners->ofTheForm(entity: 'category', resourceId: 5)?->id, 'the form now holds their own');

        $pageBanners->sync(entity: 'category', resourceId: 5, image: UploadedFile::fake()->image('kuwait-two.png'));

        $this->assertSame(2, Banner::query()->where('resource_id', 5)->count(), 'their own banner is changed and not made again');
        $this->assertNotSame($theirs->photo, $theirs->fresh()->photo);
    }

    // ---- the world -----------------------------------------------------------------------------------------------------------------------

    /** The page that fills a deal prints the price of each of its products. */
    private function buildThePlatformsCurrency(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', function (Blueprint $table): void {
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

    private function asTheMarketerOf(string $country): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::MARKETER, countries: [$country]);
        $this->signInAsStaff(adminId: self::MARKETER);
    }

    /** @param array<string, mixed> $form */
    private function assertThisIsTheOnlyOneTheyMayTouch(int $theirs, string $kind, string $method, string $uri, array $form): void
    {
        foreach (array_diff(array_keys(self::MARKETS_OF), [$theirs]) as $row) {
            $before = $this->everythingAPromotionIs();

            $this->through(method: $method, uri: $uri, form: $form, id: $row + self::KINDS[$kind]['from'])->assertNotFound();

            $this->assertSame($before, $this->everythingAPromotionIs(), 'row ' . $row . ' also runs in a market that is not theirs, and was changed');
        }

        $before = $this->everythingAPromotionIs();
        $answer = $this->through(method: $method, uri: $uri, form: $form, id: $theirs + self::KINDS[$kind]['from']);

        $this->assertContains($answer->getStatusCode(), [200, 302], 'this one is their own');
        $this->assertSame($method === 'GET', $before === $this->everythingAPromotionIs(), 'a form that is sent changes the row and a page that is opened does not');
    }

    /** @param array<string, mixed> $form */
    private function through(string $method, string $uri, array $form, int $id): TestResponse
    {
        $filled = array_map(static fn (mixed $value): mixed => $value === '{id}' ? $id : $value, $form);

        return $this->call($method, str_replace('{id}', (string) $id, $uri), $filled);
    }

    /** @return array<string, list<array<string, mixed>>> the rows a promotion is made of, and its markets */
    private function everythingAPromotionIs(): array
    {
        return array_map(
            static fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all(),
            ['banners' => 'banners', 'deals' => 'flash_deals', 'markets' => StorefrontVisibility::TABLE],
        );
    }

    /** @param list<int> $rows */
    private function live(string $kind, array $rows): void
    {
        ['table' => $table, 'live' => $column, 'from' => $from] = self::KINDS[$kind];

        DB::table($table)->update([$column => 0]);
        DB::table($table)->whereIn('id', array_map(static fn (int $row): int => $row + $from, $rows))->update([$column => 1]);
    }

    /** @return list<int> */
    private function liveOnesOf(string $kind): array
    {
        ['table' => $table, 'live' => $column, 'from' => $from] = self::KINDS[$kind];

        return DB::table($table)->where($column, 1)->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id - $from)->all();
    }

    private function switched(string $kind, int $row, bool $isOn): void
    {
        $answer = $this->post(self::KINDS[$kind]['switch'], ['id' => $row + self::KINDS[$kind]['from']] + ($isOn ? ['status' => 1] : []));

        $this->assertContains($answer->getStatusCode(), [200, 302]);
    }

    /** @param list<string>|null $markets null for a form that carries no chooser */
    private function edited(string $kind, int $row, ?array $markets): void
    {
        $this->post(
            self::KINDS[$kind]['edit'] . ($row + self::KINDS[$kind]['from']),
            $this->aFormOf($kind) + ($markets === null ? [] : [PromotionMarkets::FIELD => $markets]),
        )->assertRedirect();
    }

    /** @param list<string> $chosen @return list<string> */
    private function marketsOfANew(string $kind, array $chosen): array
    {
        $this->post(self::KINDS[$kind]['add'], $this->aNew($kind) + [PromotionMarkets::FIELD => $chosen])->assertRedirect()->assertSessionHasNoErrors();

        return StorefrontVisibility::storefrontsOf(self::KINDS[$kind]['entity'], (int) DB::table(self::KINDS[$kind]['table'])->max('id'));
    }

    /** @return array<string, mixed> */
    private function aNew(string $kind): array
    {
        return $this->aFormOf($kind) + ['image' => UploadedFile::fake()->image('promotion.png', 40, 20)];
    }

    /** @return array<string, mixed> */
    private function aFormOf(string $kind): array
    {
        $deal = ['lang' => ['en'], 'title' => ['Weekend'], 'start_date' => '2026-02-01', 'end_date' => '2098-01-01'];

        return match ($kind) {
            'a welcome popup' => ['banner_type' => 'Popup Banner', 'resource_type' => 'custom', 'url' => 'https://shop.example.test/sale'],
            'a flash deal' => $deal + ['deal_type' => 'flash_deal'],
            'a featured deal' => $deal + ['deal_type' => 'feature_deal'],
        };
    }

    // ---- what a page says ----------------------------------------------------------------------------------------------------------------

    /**
     * The rows a list shows, by the row of the world, oldest first: the markets its badge names, and whether its switch and its edit link are
     * the employee's to use.
     *
     * @return array<int, array{markets: string|null, 'may change': bool}>
     */
    private function listed(string $kind): array
    {
        $page = $this->page(self::KINDS[$kind]['list']);
        $rows = [];

        foreach ($page->query('//input[@name="status" and @type="checkbox"]') as $switch) {
            /** @var DOMElement $switch */
            $row = $page->query('ancestor::*[self::tr or self::article][1]', $switch)->item(0);
            $id = (int) $page->query('.//input[@name="id"]', $row)->item(0)?->getAttribute('value');
            $canEdit = $page->query('.//a[contains(@href, "' . self::KINDS[$kind]['editForm'] . $id . '")]', $row)->length > 0;
            $this->assertSame($canEdit, !$switch->hasAttribute('disabled'), 'the switch and the edit link of one row are for the same people');
            $badge = $page->query('.//span[contains(@class, "badge-soft-secondary")]', $row)->item(0);
            // A banner names its markets in the reader's language, and their codes beside it.
            $named = $page->query('.//*[@data-markets]', $row)->item(0);
            $rows[$id - self::KINDS[$kind]['from']] = ['markets' => $named?->getAttribute('data-markets') ?? ($badge === null ? null : trim($badge->textContent)), 'may change' => $canEdit];
        }

        ksort($rows);

        return $rows;
    }

    /** @return array{offered: list<string>, chosen: list<string>}|null null for a form that asks for no market */
    private function chooserOn(string $uri): ?array
    {
        $page = $this->page($uri);
        $options = iterator_to_array($page->query('//select[@name="' . PromotionMarkets::FIELD . '[]"]/option'), false);
        $valueOf = static fn (DOMElement $option): string => $option->getAttribute('value');

        return $page->query('//select[@name="' . PromotionMarkets::FIELD . '[]"]')->length === 0 ? null : [
            'offered' => array_map($valueOf, $options),
            'chosen' => array_values(array_map($valueOf, array_filter($options, static fn (DOMElement $option): bool => $option->hasAttribute('selected')))),
        ];
    }

    private function page(string $uri): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8" ?>' . $this->get($uri)->assertOk()->getContent());

        return new DOMXPath($document);
    }
}

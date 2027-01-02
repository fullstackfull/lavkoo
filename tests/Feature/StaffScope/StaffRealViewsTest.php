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
use App\Providers\AppServiceProvider;
use App\Services\Settings\SettingsInHand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Http\Request;
use ReflectionProperty;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\StaffProbe\LayoutProbeController;
use Tests\TestCase;

/**
 * G-05's last CODED criterion: the REAL admin layout compiles for a restricted employee, and the dashboard poller
 * applies the ROLE's sections and the COUNTRY scope in the same request.
 *
 * Both halves of that criterion's gap note were about the same thing -- something that had never been executed.
 *
 * **"Tests render pages to nothing."** `StaffLayoutTest` proves the narrowing precisely, and it proves it against a
 * test-only stand-in: `tests/Support/staff-layout-views/layouts/admin/app.blade.php`, prepended so it wins over the
 * real file. That is the right choice for measuring FIGURES -- what the real sidebar prints is 1,398 lines of markup
 * and a figure read out of it would be read out of a regex over HTML. But it means the 1,398 lines were never
 * compiled with a restricted employee signed in, and three of their conditions were only ever read as source. A
 * Blade condition that has never run is a condition nobody has tried. So this suite prepends nothing: the real
 * layout, the real sidebar and the real setup guide compile, and the question asked of them is the one a stand-in
 * cannot answer -- does the page come back at all, for an employee whose role holds two modules and whose countries
 * are one.
 *
 * **"#73 and #82 never run together."** The role's sections (the security set) and the country scope (the staff
 * set) landed on different branches and no test had asked for both in one request. `getRealTimeActivities` is where
 * they meet: it asks `Helpers::module_permission_check` for each section it would report, and the reads it then
 * makes go through the repositories the country scope narrows. So an employee can be refused a figure for either of
 * two unrelated reasons, and the cases below separate them -- the same employee, the same orders, with the module
 * taken away and with the countries taken away, one at a time.
 *
 * The world is the one `StaffLayoutTest` describes and uses: employee 7 holds `orders` and `pos` and is narrowed to
 * Kuwait, employee 8 holds `pos` only, employee 1 is the master admin. Products: 1 SA, 2 KW, 3 KW, 4 AE. Orders:
 * 101 SA, 102 KW, 103 KW, 104 SA and KW, 105 without a line, 109 AE.
 */
class StaffRealViewsTest extends TestCase
{
    use BuildsStaffReportWorld;
    use BuildsStaffScopeWorld;
    use BuildsWhatACustomerSaidAndHolds;
    use RestoresLanguageFiles;

    /** Holds `orders` and `pos`, and is given Kuwait below. */
    private const EMPLOYEE_WITH_ORDERS = 7;

    /** Holds `pos` only: the same request, refused the order figure by the ROLE rather than by the country. */
    private const EMPLOYEE_WITHOUT_ORDERS = 8;

    /** Holds `people`, which is the module the customer screens ask for. */
    private const EMPLOYEE_WITH_PEOPLE = 60;

    private const MASTER_ADMIN = 1;

    /** The poller the panel calls on a timer. */
    private const POLLER = '/admin/dashboard/real-time-activities';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->withoutExceptionHandling();
        Http::preventStrayRequests();
        Event::fake();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class,
            NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        // The report world rather than the order world: it is the order world PLUS the tables the poller's other
        // two sections read -- `chattings` for the chat figure and the restock pair for the catalogue figure -- which
        // the master admin and a `people` role reach.
        $this->buildStaffReportTables();
        $this->theTablesTheRealSidebarReads();
        $this->theChromeSettingsEveryInstallationHolds();
        $this->theProductsAndOrders();

        $this->bootTheProviderTheWayAnAdminRequestBootsIt();

        // The probe SCREEN is prepended and nothing else. `staff-layout-views/` holds a stand-in for
        // `layouts/admin/app.blade.php` beside the screen, and prepending that directory is what has kept the real
        // layout from ever being compiled; `staff-real-layout-views/` holds the screen alone, so what renders
        // around it is the panel's own layout.
        View::getFinder()->prependLocation(base_path('tests/Support/staff-real-layout-views'));
        Route::get('admin/zz-real-layout-probe', [LayoutProbeController::class, 'show'])->middleware(['web', 'admin']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * `AppServiceProvider::boot()` as an ADMIN REQUEST runs it, which a PHPUnit process never does.
     *
     * Everything the panel's chrome needs is inside `if (!App::runningInConsole())` -- `web_config`, which every
     * admin template reads, and the layout composer that counts the sidebar. A console process skips the lot, which
     * is why no test had ever compiled the real layout: the first partial it reaches reads `$web_config` and there
     * is none. Stubbing that variable would mean asserting a stub, so the provider is booted again with the flag
     * the real check reads set to what an HTTP request sets it to, and the real block builds `web_config` from the
     * real tables. For a PANEL request that block is the short one: the big catalogue-and-banner half is inside
     * `if (!RequestArea::isPanel())` and is skipped, which is what makes this affordable.
     */
    private function bootTheProviderTheWayAnAdminRequestBootsIt(): void
    {
        // The one table the block reads that the staff world does not build: its meta description comes from the
        // about-us page. The block is inside a try/catch that REPORTS and carries on, so a missing table here does
        // not fail -- it silently leaves `web_config` unshared, which is exactly how this looked before the table
        // was named.
        if (!Schema::hasTable('business_pages')) {
            (require database_path('migrations/2025_03_08_201607_create_business_pages_table.php'))->up();
        }

        $this->app->instance('request', Request::create('/admin/zz-real-layout-probe'));
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

        $this->app->register(new AppServiceProvider($this->app), force: true);
    }

    /** `contacts` is read by the layout composer for its unseen-message counter and is built by no migration here. */
    private function theTablesTheRealSidebarReads(): void
    {
        Schema::dropIfExists('contacts');
        Schema::create('contacts', function ($table): void {
            $table->id();
            $table->boolean('seen')->default(false);
        });
    }

    /**
     * The branding rows the installer writes and every installation therefore has.
     *
     * The layout reads them through `web_config`, and one of its reads is NOT guarded:
     * `_firebase-script.blade.php` line 12 is `$web_config['fav_icon']['path']` while the six reads on the same
     * element are each `?? ''`. With no `company_fav_icon` row the partial is a 500 on every admin page. That is
     * unreachable on an installation, because the installer's dump writes the row -- which is also why no test had
     * ever met it: it needs the real partial to be compiled, and nothing compiled it. It was recorded as a finding
     * rather than fixed, because the charter asks for a reproducer and the owner's word before production runtime
     * code changes -- and the reproducer was this suite with this method deleted.
     *
     * **The owner answered on 2026-12-02 (owner-decisions item 15, option A) and the read is guarded**: the partial
     * now reads `$web_config['fav_icon']['path'] ?? ''`, the way its six siblings on the same element already read.
     * This method stays, because every installation DOES hold those rows and the suite should render what an
     * installation renders; what proves the guard is
     * {@see test_the_real_admin_layout_compiles_for_an_installation_with_no_branding_rows_at_all}, which takes them
     * away.
     */
    private function theChromeSettingsEveryInstallationHolds(): void
    {
        foreach (['company_name' => 'Lavkoo', 'company_fav_icon' => 'favicon.png', 'company_web_logo' => 'logo.png', 'company_mobile_logo' => 'logo.png', 'company_footer_logo' => 'logo.png'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }

        Cache::flush();
    }

    private function theProductsAndOrders(): void
    {
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');
        $this->insertStaffProduct(id: 3, country: 'KW');
        $this->insertStaffProduct(id: 4, country: 'AE');
        $this->insertStaffOrder(id: 101, products: [1]);
        $this->insertStaffOrder(id: 102, products: [2]);
        $this->insertStaffOrder(id: 103, products: [2, 3], extra: ['order_status' => 'delivered']);
        $this->insertStaffOrder(id: 104, products: [1, 2]);
        $this->insertStaffOrder(id: 105, products: []);
        $this->insertStaffOrder(id: 109, products: [4], extra: ['order_status' => 'confirmed']);
    }

    private function signInAsKuwaitEmployee(int $adminId = self::EMPLOYEE_WITH_ORDERS): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: $adminId, countries: ['KW']);
        $this->signInAsStaff(adminId: $adminId);
    }

    // ---------------------------------------------------------------- the real layout, compiled

    /**
     * The half that had never been executed: the real `layouts.admin.app` and its 1,398-line sidebar compiled with a
     * restricted employee signed in. A 200 with the layout's own markup in it is the whole claim -- the FIGURES are
     * StaffLayoutTest's, measured against a stand-in for the reason its own docblock gives.
     */
    public function test_the_real_admin_layout_compiles_for_a_restricted_employee(): void
    {
        $this->signInAsKuwaitEmployee();

        $page = $this->get('/admin/zz-real-layout-probe');

        $page->assertOk();
        $this->assertStringContainsString('[screen ', (string) $page->getContent(), 'the screen inside the real layout did not render');
        $this->assertStringContainsString('<!DOCTYPE html>', (string) $page->getContent(), 'the real layout did not render around it');
    }

    /**
     * The layout of an installation that holds NO branding rows at all, which is what owner-decisions item 15 was about.
     *
     * `_firebase-script.blade.php` is included by every admin page and read `$web_config['fav_icon']['path']` with no guard, while the six
     * reads on the same HTML element were each `?? ''`. `fav_icon` is `getWebConfig(name: 'company_fav_icon')`, which is **null** when that
     * `business_settings` row is absent -- and a null offset is a 500 on the layout of every page of the panel, for every employee, master
     * admin included. It was unreachable on an installation, because the installer's dump writes the row, and that is also why no test had
     * ever met it: finding it needs the real partial COMPILED, and until round 12 nothing compiled it.
     *
     * The owner chose option A -- `?? ''`, one character family on one line -- and this is the test that keeps it. It deletes every
     * branding row this suite seeds and asks for the page: a 200 with the layout around the screen. Without the guard this is a 500, which
     * is how the finding was measured before the method that seeds them was written.
     *
     * The other four rows go too, not only `company_fav_icon`: an installation missing one branding row is missing them for the same
     * reason, and a guard that only covered the one somebody tripped over would leave the next one to be found in production.
     */
    public function test_the_real_admin_layout_compiles_for_an_installation_with_no_branding_rows_at_all(): void
    {
        DB::table('business_settings')
            ->whereIn('type', ['company_name', 'company_fav_icon', 'company_web_logo', 'company_mobile_logo', 'company_footer_logo'])
            ->delete();
        Cache::flush();

        // `web_config` is built ONCE, by the provider, and shared into every admin template. The suite boots that provider in setUp with
        // the rows present, so deleting them afterwards changes the database and not the variable the layout reads -- which is how a first
        // version of this case passed with the guard taken out. Booting it again is what puts the absence in front of the partial.
        $this->bootTheProviderTheWayAnAdminRequestBootsIt();
        $this->signInAsKuwaitEmployee();

        $page = $this->get('/admin/zz-real-layout-probe');

        $page->assertOk('the admin layout answered an error for an installation with no branding rows: owner-decisions item 15');
        $this->assertStringContainsString('[screen ', (string) $page->getContent(), 'the screen inside the real layout did not render');
        $this->assertStringContainsString('<!DOCTYPE html>', (string) $page->getContent());
        $this->assertStringContainsString('data-favicon=""', (string) $page->getContent(), 'the guarded read did not render as the empty string the six reads beside it render');
    }

    /**
     * The real cross-border route rate screen, compiled inside the real admin layout (H1-07, the owner's item 4).
     *
     * Its own suite, `CrossBorderRouteRateScreenTest`, drives the real ROUTES and reads the view DATA through a stand-in -- the same
     * arrangement the pair screen has, and for the same reason: the real screen needs the admin shell and the installation's settings
     * rows. That leaves the real Blade uncompiled, which is exactly the hole owner-decisions item 15 came out of: `_firebase-script`
     * had been included by every admin page for as long as the panel existed and no test had ever compiled it.
     *
     * So the Blade is compiled HERE, where the real layout is what renders around a screen, with the data the controller passes. A
     * component that does not exist, a `route()` name that is not registered or a `translate()` key that is missing is a 500 on this
     * case rather than something an operator finds.
     */
    public function test_the_real_route_rate_screen_compiles_inside_the_real_admin_layout(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.countries' => [
                'SA' => ['path' => 'sa', 'currency' => 'SAR', 'active' => true],
                'KW' => ['path' => 'kw', 'currency' => 'KWD', 'active' => true],
            ],
        ]);
        Route::get('admin/zz-route-rate-screen-probe', fn () => view('admin-views.shipping.cross-border-route-rates', [
            'ready' => true,
            'charging' => false,
            'sources' => ['SA', 'KW'],
            'destinations' => ['SA', 'KW'],
            'namesOtherCountries' => false,
            'money' => ['SA' => ['currency' => null, 'decimals' => 2], 'KW' => ['currency' => 'KWD', 'decimals' => 3]],
            'rates' => [(object) [
                'id' => 1, 'source' => 'SA', 'destination' => 'KW', 'currency' => 'KWD', 'min_weight' => '0.000',
                'max_weight' => null, 'min_order_value' => '0.000', 'max_order_value' => null, 'base_cost' => '2.000',
                'per_kg_cost' => '0.250', 'free_over' => null, 'is_active' => 1,
            ]],
            'figures' => \App\Services\Shipping\CrossBorderRouteRateBook::FIGURES,
            'openEnded' => \App\Services\Shipping\CrossBorderRouteRateBook::OPEN_ENDED,
        ]))->middleware(['web', 'admin']);
        $this->signInAsKuwaitEmployee();

        $page = $this->get('/admin/zz-route-rate-screen-probe');

        $page->assertOk('the route rate screen answered an error inside the real admin layout');
        $content = (string) $page->getContent();
        $this->assertStringContainsString('<!DOCTYPE html>', $content, 'the real layout did not render around it');
        $this->assertStringContainsString('Kuwait (KWD)', $content, 'the destination does not say which money a route into it is priced in');
        $this->assertStringNotContainsString('SA — ', $content, 'the default market was offered a currency it does not have of its own');
    }

    /**
     * The channel taxonomy screen (H2-08, H2-09, H2-10) inside the REAL layout, which also compiles the REAL sidebar -- the partial this
     * screen's own entry was added to. The module's own tests render it behind the stubbed layout in `tests/Support/views`, so without
     * this nothing compiles either the page or the sidebar entry as an operator gets them, which is the hole owner-decisions item 15
     * came out of.
     */
    public function test_the_real_channel_taxonomy_screen_compiles_inside_the_real_admin_layout(): void
    {
        Route::get('admin/zz-channel-taxonomy-probe', fn () => view('admin-views.sales-channels.taxonomy', [
            'rows' => collect([(object) [
                'id' => 1, 'channel' => 'trendyol', 'market' => 'KW', 'kind' => \App\Services\SalesChannels\Listings\ChannelTaxonomyMap::PRODUCT_TYPE,
                'local_id' => '41', 'remote_id' => '1234', 'remote_label' => 'Cilt bakimi',
            ], (object) [
                'id' => 2, 'channel' => 'amazon', 'market' => '', 'kind' => \App\Services\SalesChannels\Listings\ChannelTaxonomyMap::PRODUCT_TYPE,
                'local_id' => '41', 'remote_id' => 'SKIN_CARE', 'remote_label' => null,
            ]]),
            'filters' => ['channel' => 'trendyol', 'kind' => ''],
            'channels' => \App\Enums\SalesChannels\SalesChannel::connectable(),
            'kinds' => \App\Services\SalesChannels\Listings\ChannelTaxonomyMap::KINDS,
            'markets' => ['SA', 'KW'],
            'everyMarket' => \App\Services\SalesChannels\Listings\ChannelTaxonomyMap::EVERY_MARKET,
            'isRead' => false,
            'typeLists' => [],
            'typeChoices' => [],
            'ourNames' => [\App\Services\SalesChannels\Listings\ChannelTaxonomyMap::PRODUCT_TYPE => ['41' => 'Care of the skin']],
        ]))->middleware(['web', 'admin']);
        $this->signInAsKuwaitEmployee();

        $page = $this->get('/admin/zz-channel-taxonomy-probe');

        $page->assertOk('the channel taxonomy screen answered an error inside the real admin layout');
        $content = (string) $page->getContent();
        $this->assertStringContainsString('<!DOCTYPE html>', $content, 'the real layout did not render around it');
        $this->assertStringContainsString('Cilt bakimi', $content, 'a recorded mapping is not listed');
        $this->assertStringContainsString('Care of the skin', $content, 'and what it stands for in our shop is said by its name');
        $this->assertStringContainsString(
            e(translate('channel_taxonomy_is_not_being_read')),
            $content,
            'the page has to say that nothing reads these rows yet',
        );
        $this->assertStringContainsString(
            e(translate('every_market')),
            $content,
            'a mapping with no market of its own must read as every market and not as a blank cell',
        );
    }

    public function test_the_real_admin_layout_compiles_for_the_master_admin_too(): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->get('/admin/zz-real-layout-probe')->assertOk();
    }

    /**
     * An employee narrowed to a country nothing is in: the sidebar's counters are then EMPTY, which is the state its
     * three never-executed conditions are about -- a Blade `@if` over a collection with nothing in it.
     */
    public function test_the_real_admin_layout_compiles_for_an_employee_narrowed_to_nothing(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::EMPLOYEE_WITH_ORDERS, countries: ['zz']);
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_ORDERS);

        $this->get('/admin/zz-real-layout-probe')->assertOk();
    }

    public function test_the_real_admin_layout_compiles_with_the_scope_switch_off(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_ORDERS);

        $this->get('/admin/zz-real-layout-probe')->assertOk();
    }

    /** The menu leads a shop of one country to no page about what goes from one country into another, and to every one of them once it sells in several (DEF-PORT-61). */
    public function test_the_real_menu_names_the_pages_between_countries_only_where_the_shop_sells_in_several(): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $between = ['admin.shipping.cross-border-pairs.index', 'admin.shipping.destination-permissions.index'];
        $named = fn (): array => array_values(array_filter($between, fn (string $route): bool => str_contains((string) $this->get('/admin/zz-real-layout-probe')->assertOk()->getContent(), 'href="' . route($route) . '"')));

        config(['gcc.storefronts.enabled' => false]);
        $this->assertSame([], $named());

        config(['gcc.storefronts.enabled' => true]);
        $this->assertSame($between, $named());
    }

    // ---------------------------------------------------------------- the poller, with both rules in one request

    /** @return array<string, mixed> what the poller answered */
    private function poll(): array
    {
        $response = $this->get(self::POLLER);
        $response->assertOk();

        return $response->json();
    }

    /**
     * The orders the poller counts are the UNCHECKED ones, which is every order of this world.
     *
     * TWO, not three, and the difference is worth naming: order 104 holds a Saudi line and a Kuwaiti one, and the
     * scope does not count a mixed order as the Kuwaiti employee's. That is the same figure `StaffLayoutTest`
     * measures for the same employee over the same orders (`total => 2`), so this poller and that layout agree about
     * who the employee's orders are -- which is the property worth holding, rather than a number this file chose.
     */
    private function uncheckedOrdersOfKuwait(): int
    {
        return 2;
    }

    private function uncheckedOrdersAltogether(): int
    {
        return 6;
    }

    public function test_the_poller_counts_the_orders_of_the_employees_countries_only(): void
    {
        $this->signInAsKuwaitEmployee();

        $this->assertSame($this->uncheckedOrdersOfKuwait(), $this->poll()['new_order_count']);
    }

    public function test_the_master_admin_sees_every_order_in_the_same_poller(): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->assertSame($this->uncheckedOrdersAltogether(), $this->poll()['new_order_count']);
    }

    /**
     * The same figure, refused for the OTHER of the two reasons: this employee's countries are not narrowed at all
     * and their role does not hold `orders`. A single rule could not produce both of these answers.
     */
    public function test_the_poller_gives_no_order_figure_to_an_employee_whose_role_lacks_the_section(): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITHOUT_ORDERS);

        $this->assertSame(0, $this->poll()['new_order_count'], 'a role without the orders section was given the order figure');
    }

    /** And with the countries taken away as well, so the two rules are seen not to cancel each other out. */
    public function test_the_poller_gives_no_order_figure_to_an_employee_refused_by_both_rules(): void
    {
        $this->signInAsKuwaitEmployee(adminId: self::EMPLOYEE_WITHOUT_ORDERS);

        $this->assertSame(0, $this->poll()['new_order_count']);
    }

    /**
     * An employee whose role HOLDS the section and who is narrowed to a country no order is in: the country scope's
     * own answer, uncontaminated by the role's. The pair below it is the other state, and the two are different:
     * an employee with NO scope row at all is not narrowed, which is how turning the switch on changes nothing for
     * the employees nobody has given countries to.
     */
    public function test_an_employee_narrowed_to_a_country_with_no_orders_is_counted_nothing(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::EMPLOYEE_WITH_ORDERS, countries: ['zz']);
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_ORDERS);

        $this->assertSame(0, $this->poll()['new_order_count']);
    }

    public function test_an_employee_with_no_scope_row_is_counted_every_order(): void
    {
        $this->switchStaffScopesOn();
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_ORDERS);

        $this->assertSame($this->uncheckedOrdersAltogether(), $this->poll()['new_order_count'], 'turning the switch on narrowed an employee nobody gave countries to');
    }

    public function test_with_the_scope_switch_off_the_poller_counts_every_order_for_an_employee_who_has_countries(): void
    {
        $this->giveCountries(adminId: self::EMPLOYEE_WITH_ORDERS, countries: ['KW']);
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_ORDERS);

        $this->assertSame($this->uncheckedOrdersAltogether(), $this->poll()['new_order_count'], 'the switch being off did not restore the figure the panel answers today');
    }

    /**
     * The chat section of the SAME answer follows the role and not the country, and that is deliberate rather than
     * an oversight: a conversation names no order and no country, so there is nothing to narrow it by. Pinned here
     * because it is where the two rules meet in one response -- the order figure narrowed and the chat figure not --
     * and because a change that started narrowing it is one somebody should have to make on purpose.
     *
     * The role matrix itself is `Tests\Feature\Security\AdminRealTimeActivitiesTest`'s and is not repeated.
     */
    public function test_the_chat_figure_of_the_same_answer_is_not_narrowed_while_the_order_figure_is(): void
    {
        DB::table('admin_roles')->insert(['id' => 61, 'name' => 'Orders and people', 'module_access' => json_encode(['orders', 'people']), 'status' => 1]);
        DB::table('admins')->insert(['id' => 61, 'name' => 'Orders and people', 'email' => 'sixtyone@example.test', 'admin_role_id' => 61]);
        DB::table('chattings')->insert([
            // `admin_id` 0 is what the poller's own filter asks for: a message addressed to the panel rather than to
            // one employee, which is the shape the sibling role test inserts.
            ['user_id' => 1, 'admin_id' => 0, 'seen_by_admin' => 0, 'notification_receiver' => 'admin', 'seen_notification' => 0],
            ['user_id' => 2, 'admin_id' => 0, 'seen_by_admin' => 0, 'notification_receiver' => 'admin', 'seen_notification' => 0],
        ]);
        $this->signInAsKuwaitEmployee(adminId: 61);

        $answer = $this->poll();

        $this->assertSame($this->uncheckedOrdersOfKuwait(), $answer['new_order_count'], 'the order figure of a narrowed employee was not narrowed');
        $this->assertSame(2, $answer['newMessagesExist'], 'the chat figure was narrowed by a country, which a conversation does not have');
    }

    // ---------------------------------------------------------------- the real people screen

    /**
     * A real people page, with the real layout around it, for the employee the scope narrows. The customer list is
     * the people screen the card names, and it is reached by an employee whose role holds `people`.
     */
    public function test_the_real_customer_list_compiles_for_a_restricted_employee(): void
    {
        $this->thePeopleEmployee();
        $this->signInAsKuwaitEmployee(adminId: self::EMPLOYEE_WITH_PEOPLE);

        $this->get('/admin/customer/list')->assertOk();
    }

    /** The panel tells who is written to by the newsletter, and what is open with a customer whose account somebody wanted to close. */
    public function test_the_real_customer_pages_say_who_is_written_to_and_what_keeps_an_account_open(): void
    {
        $this->artisan('migrate', ['--path' => ['database/migrations/2022_04_06_020313_create_subscriptions_table.php', 'database/migrations/2026_12_31_100000_add_storefront_country_to_subscriptions.php'], '--force' => true])->assertSuccessful();
        DB::table('business_settings')->insert(['type' => 'consent_rule_by_country', 'value' => '{}']);
        Cache::flush();
        $this->app->forgetInstance(SettingsInHand::class);
        $this->thePeopleEmployee();
        $this->signInAsKuwaitEmployee(adminId: self::EMPLOYEE_WITH_PEOPLE);

        $this->withSession(['is_open_with_a_customer' => ['id' => 1, 'name' => 'Somebody', 'matters' => ['refund', 'complaint']]])->get('/admin/customer/list')->assertOk()
            ->assertSee(translate('a_refund_is_not_decided'))->assertSee(translate('a_complaint_is_open'))->assertSee('form="k-close-all-the-same"', false);

        $this->get('/admin/customer/subscriber-list')->assertOk()->assertSee(translate('who_is_on_this_list_is_written_to_until_they_say_no'));
    }

    /**
     * The points of a customer are one figure for every market together, so a restricted employee is shown neither the figure nor the line
     * that says why it is below zero: the line alone would tell them the sign of a balance they are not shown.
     */
    public function test_the_real_customer_page_tells_a_restricted_employee_nothing_about_points_below_zero(): void
    {
        $this->buildWhatACustomerSaidAndHolds();
        $this->thePeopleEmployee();
        // The page names the in-house shop beside its orders, and every installation holds that row.
        DB::table('shops')->insert(['seller_id' => 0, 'author_type' => 'admin', 'name' => 'In-house shop']);
        DB::table('users')->where('id', 1)->update(['loyalty_point' => -20]);
        $reason = 'A refund took back more points than the customer still had. New points pay it off first.';

        $this->signInAsKuwaitEmployee(adminId: self::EMPLOYEE_WITH_PEOPLE);
        $restricted = (string) $this->get('/admin/customer/view/1')->assertOk()->getContent();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $master = (string) $this->get('/admin/customer/view/1')->assertOk()->getContent();

        $this->assertStringContainsString('Customer One', $restricted, 'the page itself is theirs to read');
        $this->assertStringNotContainsString('>-20<', $restricted);
        $this->assertStringNotContainsString($reason, $restricted);
        $this->assertStringContainsString('>-20<', $master);
        $this->assertStringContainsString($reason, $master);
    }

    /** The same figure on the loyalty report, where it is a panel of names: a restricted employee is shown the report without it. */
    public function test_the_real_loyalty_report_names_nobody_below_zero_to_a_restricted_employee(): void
    {
        $this->thePeopleEmployee();
        $this->answerNoCustomers();
        LoyaltyTables::create();
        DB::table('users')->where('id', 1)->update(['loyalty_point' => -20]);

        $this->signInAsKuwaitEmployee(adminId: self::EMPLOYEE_WITH_PEOPLE);
        // The filter beside the list names the customers of the list to both of them; the panel of names is what only the master admin reads.
        $withoutTheFilter = fn (): string => preg_replace('#<select name="customer_id".*?</select>#s', '', (string) $this->get('/admin/customer/loyalty/report')->assertOk()->getContent());
        $restricted = $withoutTheFilter();
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $master = $withoutTheFilter();

        $this->assertStringContainsString('Loyalty Point Report', $restricted, 'the report itself is theirs to read');
        foreach (['Customers with points below zero', 'Customer One', '>-20<'] as $toldToTheMasterAdminOnly) {
            $this->assertStringNotContainsString($toldToTheMasterAdminOnly, $restricted);
            $this->assertStringContainsString($toldToTheMasterAdminOnly, $master);
        }
    }

    /** @return array<string, array{0: string}> */
    public static function screensOfASettingNobodySaved(): array
    {
        return [
            'the in-house shop' => ['/admin/business-settings/inhouse-shop/setup'],
            'the steps of the vendor registration' => ['/admin/pages-and-media/vendor-registration-settings/business-process'],
            'the SMS module' => ['/admin/third-party/sms-module'],
        ];
    }

    /** The screen is where the setting is saved first, so it opens while there is none. */
    #[DataProvider('screensOfASettingNobodySaved')]
    public function test_the_screen_of_a_setting_opens_before_it_was_ever_saved(string $screen): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', static function (Blueprint $table): void {
            $table->string('id')->primary();
            foreach (['key_name', 'live_values', 'test_values', 'settings_type', 'mode', 'additional_data'] as $column) {
                $table->text($column)->nullable();
            }
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::dropIfExists('zender_settings');
        Schema::create('zender_settings', static fn (Blueprint $table) => $table->id());
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);

        $this->get($screen)->assertOk();
    }

    public function test_the_order_of_the_lists_is_saved_the_first_time_too(): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        DB::table('business_settings')->where('type', 'like', '%_priority')->delete();

        $this->withSession(['_token' => 'of-the-form'])->post('/admin/business-settings/priority-setup', ['_token' => 'of-the-form', 'brand_list_priority' => ['custom_sorting_status' => 1, 'sort_by' => 'a_to_z']])->assertRedirect();

        $this->assertEquals(['custom_sorting_status' => 1, 'sort_by' => 'a_to_z'], json_decode(DB::table('business_settings')->where('type', 'brand_list_priority')->value('value'), true));
    }

    public function test_a_logo_is_saved_in_a_shop_that_never_had_one(): void
    {
        Storage::fake('public');
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        $logos = ['company_web_logo', 'company_footer_logo', 'company_fav_icon', 'loader_gif', 'company_mobile_logo'];
        DB::table('business_settings')->whereIn('type', $logos)->delete();

        $this->withSession(['_token' => 'of-the-form'])->post('/admin/business-settings/website-setup', ['_token' => 'of-the-form'] + array_map(static fn () => UploadedFile::fake()->image('logo.png', 60, 60), array_flip($logos)))
            ->assertRedirect()->assertSessionHasNoErrors();

        foreach ([...$logos, 'company_web_logo_png'] as $logo) {
            $saved = json_decode(DB::table('business_settings')->where('type', $logo)->value('value') ?? '', true);
            Storage::disk('public')->assertExists('company/' . ($saved['image_name'] ?? "nothing for {$logo}"));
        }
    }

    public function test_a_form_that_names_nothing_is_told_so(): void
    {
        $this->signInAsStaff(adminId: self::MASTER_ADMIN);
        Schema::dropIfExists('integration_settings');
        Schema::create('integration_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->boolean('enabled')->default(false);
        });

        foreach ([
            '/admin/deal/day' => ['product_id' => 9999, 'title' => ['Deal'], 'lang' => ['en']],
            '/admin/seo-settings/error-logs/index' => ['redirect_url' => '/'],
            '/admin/integrations/manual-message/check' => ['phone' => '+96550000000'],
            '/admin/integrations/manual-message/send' => ['phone' => '+96550000000', 'conversation_id' => 1, 'message' => 'Hello'],
        ] as $form => $fields) {
            $this->withSession(['_token' => 'of-the-form'])->post($form, ['_token' => 'of-the-form'] + $fields)->assertRedirect();
            $this->assertNull(session('success'), $form);
        }

        $this->assertNotEmpty(session('error'));
        Http::assertNothingSent();
    }

    private function thePeopleEmployee(): void
    {
        DB::table('admin_roles')->insert(['id' => 60, 'name' => 'People', 'module_access' => json_encode(['people']), 'status' => 1]);
        DB::table('admins')->insert(['id' => self::EMPLOYEE_WITH_PEOPLE, 'name' => 'People', 'email' => 'sixty@example.test', 'admin_role_id' => 60]);
    }
}

<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\PlatformAdmin\PlatformMarkets;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/**
 * a:62 and a:430: an operator opens and closes one market without editing code and without touching the others.
 *
 * The configuration is the one that ships: five markets described and closed. What opens one is the panel's own three requests, made by an employee
 * whose role holds the lifecycle, and what says that it is open is what a visitor and an app are answered: a real page under the market's path, and
 * the list and the settings of the API. Every other market is asked the same questions after every step. What a market needs before it may be opened
 * (its legal texts, their review and a decision about its tax) is on record here, as it has to be for an operator; its state is written by nothing
 * but the panel.
 */
class EveryMarketIsOpenedAndStoppedFromThePanelTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontLegalDocuments;
    use OpensRealWebsitePages;

    private const CLOSED_AS_SHIPPED = ['AE', 'KW', 'QA', 'BH', 'OM'];

    private const OPERATOR = 30;

    private const CATALOGUE_EMPLOYEE = 2;

    private const REASON = 'Decision of the launch meeting';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.paths.enabled' => true,
            'gcc.storefronts.lifecycle.opens_a_market' => true,
        ]);
        $this->buildTheWebsite();
        $this->buildStaffAdminTables();
        $this->insertStaffEmployee(id: self::OPERATOR, modules: [StorefrontPermissionService::LIFECYCLE]);
        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');

        DB::table('categories')->insert(['id' => 10, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0]);
        DB::table('brands')->insert(['id' => 1, 'name' => 'Care', 'slug' => 'care', 'status' => 1]);
        foreach (['SA', ...self::CLOSED_AS_SHIPPED] as $place => $country) {
            $this->insertProduct(id: $place + 1, name: "Lamp of {$country}", category: 10, subCategory: null, extra: [
                'slug' => 'lamp-' . strtolower($country), 'unit_price' => 10, 'current_stock' => 5, 'brand_id' => 1, 'storefront_country' => $country,
            ]);
        }
        foreach (self::CLOSED_AS_SHIPPED as $country) {
            $this->publishRequiredLegalDocuments(country: $country, activated: false);
            $this->approveNoTaxFor($country);
        }
        $this->bootTheWebsite();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    protected function tearDown(): void
    {
        $this->dropTheWebsite();
        foreach (['admin_country_scopes', 'admins', 'admin_roles', 'storefront_legal_documents'] as $table) {
            Schema::dropIfExists($table);
        }
        Cache::flush();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function theMarketsThatShipClosed(): array
    {
        return array_combine(self::CLOSED_AS_SHIPPED, array_map(static fn (string $country): array => [$country], self::CLOSED_AS_SHIPPED));
    }

    #[DataProvider('theMarketsThatShipClosed')]
    public function test_one_market_is_opened_stopped_and_opened_again_from_the_panel_and_no_other_moves(string $country): void
    {
        $this->assertOnlyTheseAreOpen(['SA']);

        $this->step(country: $country, step: 'ready');
        $this->assertOnlyTheseAreOpen(['SA']);

        $this->step(country: $country, step: 'activate', words: ['reference' => 'Minutes of the launch meeting']);
        $this->assertOnlyTheseAreOpen(['SA', $country]);
        $this->assertSame([], app(StorefrontLifecycle::class)->apiPause());

        $this->step(country: $country, step: 'pause', words: ['mode' => StorefrontLifecycle::MAINTENANCE, 'message' => 'Back after the stock count.', 'until' => '2037-01-05 09:00']);
        $this->pageOf($country)->assertStatus(503)->assertSee('Back after the stock count.')->assertSee('2037-01-05 09:00')->assertDontSee("Lamp of {$country}")
            ->assertSee('name="storefront" value="SA"', false)->assertDontSee('name="storefront" value="' . $country . '"', false);
        $this->get('/' . strtolower($country) . '/contacts')->assertOk();
        $this->assertSame(StorefrontLifecycle::PAUSED, $this->stateOf($country));
        $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale($country));
        $this->assertOnlyTheseAreOpen(['SA'], besides: $country);

        $this->step(country: $country, step: 'resume');
        $this->assertOnlyTheseAreOpen(['SA', $country]);
        $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale($country));
    }

    /** Whose market is remembered has no market in the address to leave by, so the page itself offers the way out. */
    public function test_a_visitor_whose_market_went_into_maintenance_leaves_it_from_the_maintenance_page(): void
    {
        $this->open('KW');
        auth('admin')->logout();
        $this->post('/storefront', ['storefront' => 'KW'])->assertRedirect();
        $this->get('/product/lamp-kw')->assertOk();

        $this->step(country: 'KW', step: 'pause', words: ['mode' => StorefrontLifecycle::MAINTENANCE]);
        $this->get('/product/lamp-kw')->assertOk()->assertSee('Lamp of KW');
        auth('admin')->logout();

        $this->get('/product/lamp-kw')->assertStatus(503)->assertSee('name="storefront" value="SA"', false);
        $this->postJson('/cart/add', ['id' => 3, 'quantity' => 1])->assertStatus(503)->assertJsonPath('code', 'storefront_maintenance');
        $this->post('/storefront', ['storefront' => 'SA'])->assertRedirect();
        $this->get('/product/lamp-sa')->assertOk()->assertSee('Lamp of SA');
    }

    public function test_a_market_stopped_to_be_looked_at_keeps_its_pages(): void
    {
        $this->open('KW');
        $this->step(country: 'KW', step: 'pause', words: ['mode' => StorefrontLifecycle::BROWSE_ONLY]);

        $this->assertOnlyTheseAreOpen(['SA', 'KW']);
        $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale('KW'));
    }

    public function test_an_employee_without_the_permission_opens_and_stops_nothing(): void
    {
        $this->signInAsStaff(self::CATALOGUE_EMPLOYEE);
        $this->post('/admin/storefronts/KW/ready', ['reason' => self::REASON])->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf('KW'));

        $this->open('KW');
        $this->signInAsStaff(self::CATALOGUE_EMPLOYEE);
        $this->post('/admin/storefronts/KW/pause', ['reason' => self::REASON, 'mode' => StorefrontLifecycle::MAINTENANCE])->assertRedirect(route('admin.dashboard.index'));
        $this->assertOnlyTheseAreOpen(['SA', 'KW']);
    }

    public function test_an_employee_of_another_market_opens_and_stops_nothing(): void
    {
        $this->open('KW');
        $this->runStaffScopeMigration();
        $this->insertStaffEmployee(id: 31, modules: [StorefrontPermissionService::LIFECYCLE]);
        $this->giveCountryWithRole(adminId: 31, country: 'AE', roleId: self::OPERATOR);
        $this->switchCountryRolesOn();
        $this->signInAsStaff(31);

        $this->post('/admin/storefronts/QA/ready', ['reason' => self::REASON])->assertRedirect(route('admin.dashboard.index'));
        $this->post('/admin/storefronts/KW/pause', ['reason' => self::REASON, 'mode' => StorefrontLifecycle::MAINTENANCE])->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame([StorefrontLifecycle::DRAFT, StorefrontLifecycle::ACTIVE], [$this->stateOf('QA'), $this->stateOf('KW')]);
        $this->assertOnlyTheseAreOpen(['SA', 'KW']);
    }

    /** What reports on the markets reads the same answer the visitors get: the platform API, the money and the company of each, and where stock is kept. */
    public function test_every_report_of_the_markets_says_the_opened_one_is_open(): void
    {
        $this->open('KW');

        $this->assertSame(['SA', 'KW'], $this->marketsWhere(array_column(app(PlatformMarkets::class)->all(), 'active', 'code')));
        $this->assertSame(['SA', 'KW'], $this->marketsWhere(array_column(app(StorefrontCurrency::class)->report(), 'active', 'country')));
        $this->assertSame(['SA', 'KW'], $this->marketsWhere(array_column(app(LegalEntityRegistry::class)->report(), 'storefront_active', 'country')));
        $this->artisan('channels:inventory:ensure-market-locations', [])->expectsOutputToContain('KW')->doesntExpectOutputToContain('QA');
    }

    /** As it ships, the record says active and the shop goes on answering nobody there, so the page has to say both. */
    public function test_with_the_switch_off_the_page_says_that_nobody_reaches_the_market_it_calls_active(): void
    {
        config(['gcc.storefronts.lifecycle.opens_a_market' => false]);
        $this->open('KW');

        $this->assertOnlyTheseAreOpen(['SA']);
        $this->assertSame(['SA'], $this->marketsWhere(array_column(app(PlatformMarkets::class)->all(), 'active', 'code')));
        $this->assertStringContainsString('because opening a storefront from this page is switched off', $this->cardOf('KW'));
        $this->assertStringContainsString('No visitor can reach it yet', $this->cardOf('QA'));

        config(['gcc.storefronts.lifecycle.opens_a_market' => true]);
        $this->assertStringNotContainsString('data-reachable="no"', $this->cardOf('KW'));
        $this->assertStringNotContainsString('data-reachable="no"', $this->cardOf('SA'));
    }

    /** A worker lives for hours. The market opened between two of its jobs is open to the second. */
    public function test_a_queue_worker_sees_a_market_that_was_opened_after_it_started(): void
    {
        $reads = [];
        $worker = function () use (&$reads): void {
            $this->app->forgetScopedInstances();
            $reads[] = StorefrontResolver::fromConfig()->servesStorefront('KW');
        };

        $worker();
        // Written as another process would have: nothing in this one is told of it.
        DB::table('business_settings')->insert(['type' => StorefrontLifecycle::settingName('KW'), 'value' => json_encode(['state' => StorefrontLifecycle::ACTIVE])]);
        $worker();

        $this->assertSame([false, true], $reads);
    }

    private function open(string $country): void
    {
        $this->step(country: $country, step: 'ready');
        $this->step(country: $country, step: 'activate', words: ['reference' => 'Minutes of the launch meeting']);
    }

    /** @param array<string, string> $words what the form of this step asks besides the reason */
    private function step(string $country, string $step, array $words = []): void
    {
        $this->signInAsStaff(self::OPERATOR);
        $this->from(route('admin.storefronts.index'))
            ->post("/admin/storefronts/{$country}/{$step}", ['reason' => self::REASON, ...$words])
            ->assertRedirect(route('admin.storefronts.index'));
    }

    private function stateOf(string $country): string
    {
        return app(StorefrontLifecycle::class)->statusOf($country)['state'];
    }

    private function pageOf(string $country): TestResponse
    {
        auth('admin')->logout();

        return $this->get('/' . strtolower($country) . '/product/lamp-' . strtolower($country));
    }

    /**
     * Every market is asked for its page and for what the app is answered there. Open ones sell their own lamp; of a closed one there is no page, and an
     * app that names it is served the default shop.
     *
     * @param list<string> $open
     * @param string|null $besides the market that is stopped, which has its own assertions
     */
    private function assertOnlyTheseAreOpen(array $open, ?string $besides = null): void
    {
        $page = $app = [];
        foreach (array_diff(['SA', ...self::CLOSED_AS_SHIPPED], [$besides]) as $country) {
            $answer = $this->pageOf($country);
            $page[$country] = $answer->isOk() && str_contains($answer->getContent(), "Lamp of {$country}");
            $this->assertContains($answer->getStatusCode(), [200, 404], "the page of {$country}");
            $sold = $this->flushHeaders()->withHeader('X-Storefront', $country)->getJson('/api/v1/products/latest?limit=10&offset=1&guest_id=1')->assertOk()->json('products.*.name');
            $app[$country] = $sold === ["Lamp of {$country}"];
            $this->flushHeaders();
        }

        $this->assertSame($open, $this->marketsWhere($page), 'the website');
        $this->assertSame($open, $this->marketsWhere($app), 'the app');
        $this->assertSame(
            $besides === null ? $open : $this->inTheirOrder([...$open, $besides]),
            $this->getJson('/api/v1/storefronts')->assertOk()->json('storefronts.*.country'),
            'the list the app chooses from',
        );
    }

    /**
     * @param array<string, bool> $answers
     * @return list<string>
     */
    private function marketsWhere(array $answers): array
    {
        return $this->inTheirOrder(array_keys(array_filter($answers)));
    }

    /**
     * @param list<string> $countries
     * @return list<string>
     */
    private function inTheirOrder(array $countries): array
    {
        return array_values(array_intersect(['SA', ...self::CLOSED_AS_SHIPPED], $countries));
    }

    /** What the lifecycle page says about one market. */
    private function cardOf(string $country): string
    {
        $this->signInAsStaff(self::OPERATOR);
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $page = $this->get('/admin/storefronts')->assertOk()->getContent();
        $card = strstr($page, 'data-storefront="' . $country . '"');
        $this->assertNotFalse($card, "{$country} is on the page");

        return strstr(substr($card, 1), 'data-storefront="', true) ?: $card;
    }
}

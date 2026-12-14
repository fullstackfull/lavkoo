<?php

namespace Tests\Feature\StaffScope;

use App\Http\Controllers\Admin\Marketplace\PaymentRoutingController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\PaymentRoutingRule;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Staff\StaffMarketplaceRoutes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The gateway routing rules, narrowed to the markets of the employee who is reading them (GCC-14c; D2-06).
 *
 * A rule here HIDES a payment gateway, or floats one to the front, in the shop it names -- `payment_routing_rules.storefront`. Before this
 * it was the one screen of slice 5 that `ScopeMarketplaceToStaffCountries` was never registered on, so an employee restricted to Kuwait who
 * held `module:marketplace` could open it, read every market's rules, and `PUT` or `DELETE` any of them BY ID: stop Saudi Arabia taking
 * payment through a gateway, or delete the rule that stops a gateway nobody there may use. There is no product to reach it through, which is
 * why neither the product census nor the order census ever named it -- it is the first screen of this slice judged by a market the row
 * carries itself.
 *
 * The three answers this pins, which are a decision each and not an omission:
 *
 * 1. A rule of ANOTHER market is refused, exactly as a commission rule of another market's product is, and it is not listed.
 * 2. A rule that names NO market governs every shop (`PaymentRoutingRule::storefrontMatches()`), so it is SHOWN -- hiding it would leave a
 *    restricted employee reading a gateway list they cannot explain -- and it is NOT writable, which is the answer the global commission
 *    rule already gets.
 * 3. An employee may not MOVE a rule into another market: `update` is judged by the rule's own market AND by the market the form posts.
 *
 * Every refusal is asserted twice -- once for the employee of one market, once for an employee the scopes do not restrict -- because a 404
 * on its own cannot tell a guard from a URL that was never there.
 *
 * The world: rule 1 governs Kuwait, rule 2 Saudi Arabia, rule 3 names no market and so governs all six. Employee 86 holds
 * `module:marketplace` and is restricted to Kuwait; employee 87 holds the same role and no scope row, so it stands for the unrestricted
 * twin of every refusal.
 */
class APaymentRoutingRuleStaysInTheMarketItGovernsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const KUWAIT_HAND = 86;

    private const UNRESTRICTED_HAND = 87;

    private const KUWAITI_RULE = 1;

    private const SAUDI_RULE = 2;

    private const RULE_OF_EVERY_MARKET = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        View::getFinder()->prependLocation(base_path('tests/Support/staff-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildTheRoutingRulesTable();
        $this->theGatewaysThePlatformOffers(['paytabs', 'tap']);

        DB::table('payment_routing_rules')->insert([
            ['id' => self::KUWAITI_RULE, 'name' => 'no paytabs in Kuwait', 'gateway_code' => 'paytabs', 'action' => PaymentRoutingRule::ACTION_HIDE, 'storefront' => 'KW', 'priority' => 10, 'status' => PaymentRoutingRule::STATUS_ACTIVE],
            ['id' => self::SAUDI_RULE, 'name' => 'no tap in Saudi Arabia', 'gateway_code' => 'tap', 'action' => PaymentRoutingRule::ACTION_HIDE, 'storefront' => 'SA', 'priority' => 20, 'status' => PaymentRoutingRule::STATUS_ACTIVE],
            ['id' => self::RULE_OF_EVERY_MARKET, 'name' => 'prefer tap everywhere', 'gateway_code' => 'tap', 'action' => PaymentRoutingRule::ACTION_PREFER, 'storefront' => null, 'priority' => 30, 'status' => PaymentRoutingRule::STATUS_ACTIVE],
        ]);

        DB::table('admin_roles')->insert(['id' => 66, 'name' => 'Marketplace', 'module_access' => json_encode(['marketplace']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::KUWAIT_HAND, 'name' => 'Kuwait hand', 'email' => 'eightysix@example.test', 'admin_role_id' => 66],
            ['id' => self::UNRESTRICTED_HAND, 'name' => 'Every market', 'email' => 'eightyseven@example.test', 'admin_role_id' => 66],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_routing_rules');
        Schema::dropIfExists('addon_settings');
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** The real migrations, never a shape this test invented: the table, and then the market column of D2-06. */
    private function buildTheRoutingRulesTable(): void
    {
        Schema::dropIfExists('payment_routing_rules');
        (require database_path('migrations/2026_12_02_100000_create_payment_routing_rules_table.php'))->up();
        (require database_path('migrations/2026_12_31_100000_add_storefront_to_payment_routing_rules.php'))->up();
    }

    /** `addon_settings` arrives with the installed SQL dump rather than a migration, so the screen's gateway list is built here. */
    private function theGatewaysThePlatformOffers(array $gateways): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        foreach ($gateways as $key) {
            DB::table('addon_settings')->insert([
                'id' => (string) Str::uuid(),
                'key_name' => $key,
                'settings_type' => 'payment_config',
                'mode' => 'test',
                'is_active' => 1,
            ]);
        }
    }

    private function asKuwaitHand(): static
    {
        $this->switchStaffScopesOn();
        $this->ensureCountries(adminId: self::KUWAIT_HAND, countries: ['KW']);

        return $this->signInAsStaff(adminId: self::KUWAIT_HAND);
    }

    /** The same switch and the same role, no country: the employee every refusal here is measured against. */
    private function asUnrestrictedHand(): static
    {
        $this->switchStaffScopesOn();

        return $this->signInAsStaff(adminId: self::UNRESTRICTED_HAND);
    }

    /** The grant table is unique on (admin, country), and a test signs in as the same employee more than once. */
    private function ensureCountries(int $adminId, array $countries): void
    {
        $held = DB::table('admin_country_scopes')->where('admin_id', $adminId)->pluck('country')->all();

        $this->giveCountries(adminId: $adminId, countries: array_values(array_diff($countries, $held)));
    }

    /** What a rule's market is in the table itself, read with the scope out of the way, so a refusal is proved by the row not moving. */
    private function marketOf(int $id): ?string
    {
        $market = DB::table('payment_routing_rules')->where('id', $id)->value('storefront');

        return $market === null ? null : (string) $market;
    }

    private function aRuleToPost(array $overrides = []): array
    {
        return $overrides + ['name' => 'a new rule', 'gateway_code' => 'paytabs', 'action' => PaymentRoutingRule::ACTION_HIDE, 'priority' => 40];
    }

    // ---- the registry and the route table ---------------------------------------------------------------------------------------------

    public function test_the_registry_holds_a_rule_for_each_of_the_four_actions(): void
    {
        $this->assertSame(['list'], StaffMarketplaceRoutes::ruleOf(controller: PaymentRoutingController::class, method: 'index'));
        $this->assertSame(['payment_routing.posted'], StaffMarketplaceRoutes::ruleOf(controller: PaymentRoutingController::class, method: 'store'));
        $this->assertSame(['payment_routing.route:id', 'payment_routing.posted'], StaffMarketplaceRoutes::ruleOf(controller: PaymentRoutingController::class, method: 'update'));
        $this->assertSame(['payment_routing.route:id'], StaffMarketplaceRoutes::ruleOf(controller: PaymentRoutingController::class, method: 'destroy'));
    }

    /** The real route table resolves each URL to this controller, and the controller carries the middleware that reads those rules. */
    public function test_the_four_routes_are_this_controllers_and_carry_the_scope(): void
    {
        foreach ([['GET', 'admin/marketplace/payment-routing', 'index'], ['POST', 'admin/marketplace/payment-routing', 'store'], ['PUT', 'admin/marketplace/payment-routing/1', 'update'], ['DELETE', 'admin/marketplace/payment-routing/1', 'destroy']] as [$verb, $url, $method]) {
            $route = collect(Route::getRoutes()->getRoutes())->first(
                static fn ($candidate) => in_array($verb, $candidate->methods(), true) && $candidate->uri() === (str_contains($url, '/1') ? str_replace('/1', '/{id}', $url) : $url),
            );

            $this->assertNotNull($route, $verb . ' ' . $url . ' is in the route table');
            $this->assertSame(PaymentRoutingController::class, $route->getControllerClass(), $verb . ' ' . $url . ' is this controller');
            $this->assertSame($method, $route->getActionMethod(), $verb . ' ' . $url . ' is ' . $method);
        }

        $registered = array_map(
            static fn (array $middleware): string => (string) $middleware['middleware'],
            app(PaymentRoutingController::class)->getMiddleware(),
        );

        $this->assertContains(ScopeMarketplaceToStaffCountries::class, $registered, 'the controller registers the marketplace country scope itself');
    }

    // ---- the listing ------------------------------------------------------------------------------------------------------------------

    public function test_the_list_holds_the_employees_own_market_and_the_rule_that_governs_every_market(): void
    {
        $page = $this->asKuwaitHand()->get('/admin/marketplace/payment-routing');

        $page->assertOk();
        $this->assertStringContainsString('[rule:1 storefront:KW]', (string) $page->getContent());
        $this->assertStringContainsString('[rule:3 storefront:every-market]', (string) $page->getContent(), 'a rule that governs every market governs theirs, so they read it');
        $this->assertStringNotContainsString('[rule:2 ', (string) $page->getContent(), 'the Saudi rule is not on a Kuwait employee\'s list');

        $everyMarket = $this->asUnrestrictedHand()->get('/admin/marketplace/payment-routing');
        $everyMarket->assertOk();
        foreach (['[rule:1 storefront:KW]', '[rule:2 storefront:SA]', '[rule:3 storefront:every-market]'] as $shown) {
            $this->assertStringContainsString($shown, (string) $everyMarket->getContent(), 'an employee who is not restricted reads every rule');
        }
    }

    public function test_the_form_offers_only_the_markets_the_employee_works_with(): void
    {
        $page = $this->asKuwaitHand()->get('/admin/marketplace/payment-routing');

        $this->assertStringContainsString('[market-option:KW]', (string) $page->getContent());
        foreach (['SA', 'AE', 'QA', 'BH', 'OM'] as $market) {
            $this->assertStringNotContainsString('[market-option:' . $market . ']', (string) $page->getContent(), 'the form does not offer a market whose rule the guard would then refuse');
        }

        $everyMarket = $this->asUnrestrictedHand()->get('/admin/marketplace/payment-routing');
        foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $this->assertStringContainsString('[market-option:' . $market . ']', (string) $everyMarket->getContent(), 'and an unrestricted employee is offered all six');
        }
    }

    // ---- the writes -------------------------------------------------------------------------------------------------------------------

    public function test_another_markets_rule_cannot_be_rewritten_or_deleted(): void
    {
        $this->asKuwaitHand();

        $this->put('/admin/marketplace/payment-routing/' . self::SAUDI_RULE, $this->aRuleToPost(['storefront' => 'SA']))->assertNotFound();
        $this->delete('/admin/marketplace/payment-routing/' . self::SAUDI_RULE)->assertNotFound();
        $this->delete('/admin/marketplace/payment-routing/999')->assertNotFound('a rule that is not there is answered the same way');

        $this->assertSame('SA', $this->marketOf(self::SAUDI_RULE), 'the Saudi rule is still there and still Saudi');
        $this->assertSame('no tap in Saudi Arabia', DB::table('payment_routing_rules')->where('id', self::SAUDI_RULE)->value('name'));

        $this->put('/admin/marketplace/payment-routing/' . self::KUWAITI_RULE, $this->aRuleToPost(['storefront' => 'KW', 'name' => 'their own rule, renamed']))->assertRedirect();
        $this->assertSame('their own rule, renamed', DB::table('payment_routing_rules')->where('id', self::KUWAITI_RULE)->value('name'), 'their own market\'s rule still changes');

        $this->asUnrestrictedHand()->delete('/admin/marketplace/payment-routing/' . self::SAUDI_RULE)->assertRedirect();
        $this->assertSame(0, DB::table('payment_routing_rules')->where('id', self::SAUDI_RULE)->count('id'), 'and an unrestricted employee still deletes the Saudi one');
    }

    public function test_a_rule_that_governs_every_market_is_read_but_not_changed(): void
    {
        $this->asKuwaitHand();

        $this->put('/admin/marketplace/payment-routing/' . self::RULE_OF_EVERY_MARKET, $this->aRuleToPost(['storefront' => 'KW']))->assertNotFound();
        $this->delete('/admin/marketplace/payment-routing/' . self::RULE_OF_EVERY_MARKET)->assertNotFound();

        $this->assertNull($this->marketOf(self::RULE_OF_EVERY_MARKET), 'the rule of every market was not taken into one market');
        $this->assertSame('prefer tap everywhere', DB::table('payment_routing_rules')->where('id', self::RULE_OF_EVERY_MARKET)->value('name'));

        $this->asUnrestrictedHand()->delete('/admin/marketplace/payment-routing/' . self::RULE_OF_EVERY_MARKET)->assertRedirect();
        $this->assertSame(0, DB::table('payment_routing_rules')->where('id', self::RULE_OF_EVERY_MARKET)->count('id'), 'an employee who is not restricted still deletes it');
    }

    public function test_a_rule_cannot_be_moved_into_another_market(): void
    {
        $this->asKuwaitHand();

        $this->put('/admin/marketplace/payment-routing/' . self::KUWAITI_RULE, $this->aRuleToPost(['storefront' => 'SA']))->assertNotFound();
        $this->assertSame('KW', $this->marketOf(self::KUWAITI_RULE), 'their own rule did not move to Saudi Arabia');

        $this->put('/admin/marketplace/payment-routing/' . self::KUWAITI_RULE, $this->aRuleToPost())->assertNotFound('nor out of every market\'s reach by naming none');
        $this->assertSame('KW', $this->marketOf(self::KUWAITI_RULE));
    }

    public function test_a_new_rule_names_the_employees_own_market_or_is_refused(): void
    {
        $this->asKuwaitHand();

        $this->post('/admin/marketplace/payment-routing', $this->aRuleToPost(['storefront' => 'SA']))->assertNotFound();
        $this->post('/admin/marketplace/payment-routing', $this->aRuleToPost())->assertNotFound('a rule naming no market would govern all six');
        $this->assertSame(3, DB::table('payment_routing_rules')->count('id'), 'neither posted rule was written');

        $this->post('/admin/marketplace/payment-routing', $this->aRuleToPost(['storefront' => 'KW', 'name' => 'their own new rule']))->assertRedirect();
        $this->assertSame('KW', DB::table('payment_routing_rules')->where('name', 'their own new rule')->value('storefront'));

        $this->asUnrestrictedHand()->post('/admin/marketplace/payment-routing', $this->aRuleToPost(['storefront' => 'SA', 'name' => 'a Saudi rule somebody unrestricted wrote']))->assertRedirect();
        $this->assertSame('SA', DB::table('payment_routing_rules')->where('name', 'a Saudi rule somebody unrestricted wrote')->value('storefront'));
    }

    // ---- what the narrowing is not --------------------------------------------------------------------------------------------------

    /** With the switch off -- which is every installation today -- the screen behaves exactly as it did before any of this. */
    public function test_with_the_country_scopes_off_every_rule_is_read_and_written(): void
    {
        config(['gcc.staff.country_scopes' => false]);
        $this->giveCountries(adminId: self::KUWAIT_HAND, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAIT_HAND);

        $page = $this->get('/admin/marketplace/payment-routing');
        $page->assertOk();
        foreach (['[rule:1 ', '[rule:2 ', '[rule:3 '] as $shown) {
            $this->assertStringContainsString($shown, (string) $page->getContent());
        }

        $this->put('/admin/marketplace/payment-routing/' . self::SAUDI_RULE, $this->aRuleToPost(['storefront' => 'SA', 'name' => 'changed with the switch off']))->assertRedirect();
        $this->assertSame('changed with the switch off', DB::table('payment_routing_rules')->where('id', self::SAUDI_RULE)->value('name'));
    }

    /**
     * The shopper's own gateway list is NOT narrowed by this. Nothing binds a country outside the panel, so the resolver reads every rule
     * whatever the switch says -- which is the whole point of the scope asking the REQUEST rather than the table.
     *
     * `['tap', 'paytabs']` is the answer with all three rules read: rule 3 names no shop, so it floats tap to the front wherever it is
     * read, and rules 1 and 2 name one, so they act in that shop and in no shop-less caller -- which this is. A scope that had narrowed
     * the table here would have dropped rule 2 and left this answer unchanged, so the ids are asserted as well as the gateways.
     */
    public function test_the_checkout_resolver_still_reads_every_markets_rule(): void
    {
        $this->switchStaffScopesOn();

        $this->assertSame([self::KUWAITI_RULE, self::SAUDI_RULE, self::RULE_OF_EVERY_MARKET], PaymentRoutingRule::query()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $this->assertSame(['tap', 'paytabs'], app(PaymentRoutingService::class)->resolve(['paytabs', 'tap'], 0.0, 'KW'), 'the rule of every market still prefers tap, and nothing is hidden where no shop is being served');
    }
}

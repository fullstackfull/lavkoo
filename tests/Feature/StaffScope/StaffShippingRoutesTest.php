<?php

namespace Tests\Feature\StaffScope;

use App\Http\Controllers\Admin\CategoryShippingCostController;
use App\Http\Controllers\Admin\Marketplace\ShippingZoneController;
use App\Http\Controllers\Admin\Shipping\ShippingMethodController;
use App\Http\Controllers\Admin\Shipping\ShippingTypeController;
use App\Http\Middleware\ScopeShippingToStaffCountries;
use App\Models\Admin;
use App\Models\CategoryShippingCost;
use App\Models\ShippingMethod;
use App\Services\CategoryShippingCostService;
use App\Services\ShippingMethodService;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffShippingRoutes;
use App\Services\Storefront\StorefrontCategoryShippingCosts;
use App\Services\Storefront\StorefrontShippingMethods;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresCategoryShippingCostsTable;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A shipping method and a per-category shipping cost belong to a market, so changing one is an act in that market (GCC-14c slice 6; H1-14).
 *
 * Nothing narrowed these actions. An employee restricted to Kuwait could edit the Saudi store's delivery price, switch its method off or
 * delete it, and the category-cost form posted a whole list of row ids with no check at all. The money is the point: a cost is a bare number
 * typed in one market's currency, and the same figure read in another currency is a different price.
 *
 * Every route comes from the real route table and the id is put where that route's own rule says to look, so a route that moves breaks this
 * test rather than quietly stopping being covered. A row of another market is answered like a row that does not exist.
 *
 * Method 10 is Kuwaiti, 20 is Saudi, 30 names no market (which makes it the DEFAULT market's), 99 does not exist. The category costs carry
 * the same three markets under the same three ids.
 */
class StaffShippingRoutesTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresCategoryShippingCostsTable;
    use RestoresLanguageFiles;

    private const KUWAITI = 10;

    private const SAUDI = 20;

    private const NO_MARKET = 30;

    private const UNKNOWN = 99;

    /** The employee the world seeds with a role that may reach the business-settings module, which the shipping routes ask for. */
    private const STAFF = 70;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildStaffAdminTables();
        // The scope is enforced only where the products carry their country, which is what StaffCountryScope::enabled() asks.
        $this->buildStaffProductTables();
        $this->buildShippingTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('shipping_methods');
        $this->restoreCategoryShippingCostsTable();

        parent::tearDown();
    }

    private function buildShippingTables(): void
    {
        Schema::dropIfExists('shipping_methods');
        Schema::create('shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->default('admin');
            $table->string('title')->nullable();
            $table->decimal('cost', 21, 12)->nullable();
            $table->integer('duration')->nullable();
            $table->boolean('status')->default(1);
            $table->char(StorefrontShippingMethods::COLUMN, 2)->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('category_shipping_costs');
        Schema::create('category_shipping_costs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedInteger('category_id')->nullable();
            $table->decimal('cost', 21, 12)->nullable();
            $table->boolean('multiply_qty')->nullable();
            $table->char(StorefrontCategoryShippingCosts::COLUMN, 2)->nullable();
            $table->timestamps();
        });

        foreach ([self::KUWAITI => 'KW', self::SAUDI => 'SA', self::NO_MARKET => null] as $id => $market) {
            DB::table('shipping_methods')->insert([
                'id' => $id,
                'creator_id' => 0,
                'creator_type' => 'admin',
                'title' => 'Method ' . $id,
                'cost' => 15,
                'duration' => 3,
                'status' => 1,
                StorefrontShippingMethods::COLUMN => $market,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('category_shipping_costs')->insert([
                'id' => $id,
                'seller_id' => 0,
                'category_id' => $id,
                'cost' => 15,
                'multiply_qty' => 0,
                StorefrontCategoryShippingCosts::COLUMN => $market,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app(StorefrontShippingMethods::class)->forget();
    }

    /**
     * Every shipping route the middleware has a rule for, with the rule, as the real route table holds them.
     *
     * @return array<string, array{route: \Illuminate\Routing\Route, rule: string, method: string}>
     */
    private function enforcedRoutes(): array
    {
        $covered = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $controller = ltrim((string) $route->getControllerClass(), '\\');
            if (!in_array($controller, StaffShippingRoutes::controllers(), true)) {
                continue;
            }

            $rule = StaffShippingRoutes::ruleOf(controller: $controller, method: $route->getActionMethod());
            if ($rule !== null && StaffShippingRoutes::isEnforced($rule)) {
                $covered[$route->getActionMethod() . ' ' . $route->uri()] = [
                    'route' => $route,
                    'rule' => $rule,
                    'method' => array_values(array_diff($route->methods(), ['HEAD']))[0],
                ];
            }
        }

        return $covered;
    }

    /** What the middleware does with the request of a route: true when it let it through, false when it answered 404. */
    private function letsThrough(array $covered, int $row): bool
    {
        [$kind, $name] = array_pad(explode(':', $covered['rule'], 2), 2, '');
        $inPath = $kind === 'route';
        $uri = preg_replace_callback('/\{(\w+)\??\}/', static fn (array $match): string => $inPath && $match[1] === $name ? (string) $row : '1', '/' . $covered['route']->uri());
        $input = match ($kind) {
            'input' => [$name => $row],
            'inputs', 'costs' => [$name => [$row]],
            default => [],
        };

        $request = Request::create($uri, $covered['method'], $input);

        try {
            $route = Route::getRoutes()->match($request);
        } catch (NotFoundHttpException) {
            return false;
        }

        $request->setRouteResolver(static fn () => $route);
        $route->bind($request);
        $this->app->instance('request', $request);

        try {
            app(ScopeShippingToStaffCountries::class)->handle($request, static fn () => response('reached'));
        } catch (NotFoundHttpException) {
            return false;
        }

        return true;
    }

    /**
     * `new_in_one_market`: a method created by an employee of ONE country is stamped with it.
     *
     * A row written with no market becomes the DEFAULT storefront's -- the one market a restricted employee is least likely to have meant
     * and, after this scope, the one they would not be able to touch again.
     */
    public function test_a_method_created_by_an_employee_of_one_market_is_stamped_with_it(): void
    {
        $this->boundStaffHolding('KW');

        $written = app(ShippingMethodService::class)->addShippingMethodData(
            request: new Request(['title' => 'Kuwaiti express', 'duration' => '2', 'cost' => 12]),
            addedBy: 'admin',
        );

        $this->assertSame('KW', $written[StorefrontShippingMethods::COLUMN] ?? null);
    }

    /** An unrestricted employee writes what this platform has always written: no market, which is the default storefront's. */
    public function test_a_method_created_by_an_unrestricted_employee_names_no_market(): void
    {
        $this->boundStaffHolding();

        $written = app(ShippingMethodService::class)->addShippingMethodData(
            request: new Request(['title' => 'Platform wide', 'duration' => '2', 'cost' => 12]),
            addedBy: 'admin',
        );

        $this->assertArrayNotHasKey(StorefrontShippingMethods::COLUMN, $written, 'nothing is stamped, exactly as before');
    }

    /** And an employee of several markets, or of none, is told to say which rather than having one chosen for them. */
    public function test_an_employee_of_several_markets_or_of_none_may_not_create_a_shipping_rule(): void
    {
        $scope = app(StaffCountryScope::class);

        $this->boundStaffHolding('KW', 'SA');
        $this->assertSame('your_account_works_with_more_than_one_country_so_say_which_one_this_shipping_rule_is_for', $scope->whyItMayNotCreateAShippingRow());
        $this->assertNull($scope->countryOfNewShippingRow());

        $this->boundStaffHolding('ZZ');
        $this->assertSame('your_account_works_with_no_country_so_it_cannot_create_a_shipping_rule', $scope->whyItMayNotCreateAShippingRow(), 'a country the platform does not serve grants nothing');

        $this->boundStaffHolding('KW');
        $this->assertNull($scope->whyItMayNotCreateAShippingRow(), 'and one country is a market to create in');

        $this->boundStaffHolding();
        $this->assertNull($scope->whyItMayNotCreateAShippingRow(), 'as is being unrestricted');
    }

    /** Two shops of one country are one country: whoever works for it is still somebody with ONE country, and what they make belongs to its own shop. */
    public function test_an_employee_of_a_country_with_two_shops_creates_for_its_own_shop(): void
    {
        config(['gcc.storefronts.countries.XB' => ['path' => 'kw-outlet', 'currency' => 'KWD', 'active' => true, 'country' => 'KW']]);
        $this->boundStaffHolding('KW');
        $scope = app(StaffCountryScope::class);

        $this->assertSame(['KW', 'XB'], $scope->boundCountries());
        $this->assertNull($scope->whyItMayNotCreateAShippingRow());
        $this->assertSame('KW', $scope->countryOfNewShippingRow());
        $this->assertSame('KW', $scope->countryOfImportedRows(countriesAreTracked: true));
    }

    /** A row may name a role of its own (g:254). One that takes a second country away does not choose the market of a new rule: they are still told to say which. */
    public function test_a_role_that_takes_one_of_two_markets_away_does_not_make_the_other_the_only_one(): void
    {
        $scope = app(StaffCountryScope::class);
        $this->boundStaffHolding('KW', 'SA');
        $this->insertStaffRole(id: 90, modules: ['orders']);
        DB::table(StaffCountryScope::TABLE)->where(['admin_id' => self::STAFF, 'country' => 'SA'])->update([StaffCountryScope::ROLE => 90]);
        $this->switchCountryRolesOn();

        $scope->readFor(request: request(), admin: Admin::query()->findOrFail(self::STAFF), module: 'catalog');

        $this->assertSame(['KW'], $scope->boundCountries(), 'the premise: the role of Saudi Arabia holds no catalogue');
        $this->assertNull($scope->countryOfNewShippingRow());
        $this->assertSame('your_account_works_with_more_than_one_country_so_say_which_one_this_shipping_rule_is_for', $scope->whyItMayNotCreateAShippingRow());
    }

    /**
     * The LISTING half of the criterion, and the half a refusal alone does not give: a screen that shows a restricted employee the rows it
     * will not let them touch is a screen that invites the refusal.
     */
    public function test_the_listing_shows_only_the_rows_the_employee_may_touch(): void
    {
        $this->boundStaffHolding('KW');

        $this->assertSame([self::KUWAITI], ShippingMethod::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame([self::KUWAITI], CategoryShippingCost::query()->orderBy('id')->pluck('id')->all());
    }

    /** An employee of the default market sees its own rows AND the unmarked ones, which is the rule everything here follows. */
    public function test_an_employee_of_the_default_market_sees_the_unmarked_rows_too(): void
    {
        $this->boundStaffHolding('SA');

        $this->assertSame([self::SAUDI, self::NO_MARKET], ShippingMethod::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame([self::SAUDI, self::NO_MARKET], CategoryShippingCost::query()->orderBy('id')->pluck('id')->all());
    }

    /** An employee who holds a market with no rows of its own is shown none, which is the correct answer and not an accident. */
    public function test_an_employee_of_a_market_with_no_rows_is_shown_none(): void
    {
        $this->boundStaffHolding('BH');

        $this->assertSame([], ShippingMethod::query()->pluck('id')->all());
        $this->assertSame([], CategoryShippingCost::query()->pluck('id')->all());
    }

    public function test_an_unrestricted_employee_and_a_switched_off_platform_see_every_row(): void
    {
        $this->boundStaffHolding();
        $this->assertCount(3, ShippingMethod::query()->get(), 'an employee with no country is not restricted');

        config(['gcc.staff.country_scopes' => false]);
        $this->boundStaffHolding('KW');
        $this->assertCount(3, ShippingMethod::query()->get(), 'and with the switch off nothing is narrowed at all');
    }

    /**
     * The question "which categories have no cost row" is asked of the WHOLE table, not of the narrowed listing.
     *
     * Asked narrowed, it would answer that every category whose only row belongs to another market is missing one, and the screen would make
     * a second row for each -- every time an employee of another country opened it. That is the one place where narrowing a read would have
     * written data.
     */
    public function test_which_categories_have_no_cost_row_is_not_narrowed(): void
    {
        $this->boundStaffHolding('KW');

        $this->assertSame(
            [],
            app(CategoryShippingCostService::class)->categoriesWithNoCostRow(categoryIds: [self::KUWAITI, self::SAUDI, self::NO_MARKET]),
            'every one of those categories already has a row, whatever market it belongs to',
        );
        $this->assertSame([99], app(CategoryShippingCostService::class)->categoriesWithNoCostRow(categoryIds: [99]), 'and one that really has none is named');
    }

    private function staffHolding(string ...$countries): void
    {
        $this->giveCountries(self::STAFF, $countries);
        $this->signInAsStaff(self::STAFF);
    }

    /**
     * A bound request, as the middleware leaves one. The listing tests read the models directly rather than through a route, so there is no
     * middleware to do the binding: what is bound to the request is where a narrowed request's countries live, by design -- so that the next
     * request of the same process, a queue worker and a console command all start unbound.
     */
    private function boundStaffHolding(string ...$countries): void
    {
        DB::table(StaffCountryScope::TABLE)->where('admin_id', self::STAFF)->delete();
        $this->giveCountries(self::STAFF, $countries);
        $admin = Admin::query()->findOrFail(self::STAFF);
        $this->actingAs($admin, 'admin');

        $request = Request::create('/admin/business-settings/shipping-method/index');
        $this->app->instance('request', $request);
        app(StaffCountryScope::class)->bind(request: $request, admin: $admin);
    }

    /** @return array<string, array<string, string>> every routed action of each shipping controller, with its uri */
    private function routedActions(): array
    {
        $actions = [];

        foreach (StaffShippingRoutes::controllers() as $controller) {
            $actions[$controller] = [];
        }

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $controller = ltrim((string) $route->getControllerClass(), '\\');
            if (array_key_exists($controller, $actions)) {
                $actions[$controller][$route->getActionMethod()] = $route->uri();
            }
        }

        foreach ($actions as $controller => $byAction) {
            ksort($byAction);
            $actions[$controller] = $byAction;
        }

        return $actions;
    }

    public function test_every_shipping_route_has_a_rule(): void
    {
        foreach ($this->routedActions() as $controller => $byAction) {
            $without = array_values(array_diff(array_keys($byAction), array_keys(StaffShippingRoutes::rulesOf($controller))));

            $this->assertSame([], $without, "a shipping route with no rule is refused to a restricted employee rather than let through. Give it one in {$controller}:\n - " . implode("\n - ", $without));
        }
    }

    /**
     * The two rules that name no row still let a restricted employee through, which they did not.
     *
     * `list` and `new_in_one_market` were called `list_not_narrowed` and `new_not_checked` when `idsOf()` was written, and the rename did
     * not reach it: the match fell through to `default => null`, the middleware reads a null id list as "an id that cannot be an id", and
     * a restricted employee was answered 404 for the shipping-method LIST and the add form -- the two screens the registry says, in
     * writing, are narrowed somewhere else. It is pinned per rule name rather than through the screens, because the next rename will be
     * made in the table above and this is what has to notice it.
     */
    public function test_a_rule_that_names_no_row_asks_the_middleware_for_no_id(): void
    {
        foreach (['list', 'new_in_one_market', 'platform_setting', 'market_not_recorded', 'acts_in_the_source_market'] as $rule) {
            $this->assertSame(
                [],
                StaffShippingRoutes::idsOf(request: Request::create('/', 'GET'), rule: $rule),
                "'{$rule}' names no row, so it must ask for no id: a null answer is a 404 for a screen that is narrowed elsewhere",
            );
        }
    }

    public function test_no_rule_names_an_action_the_controller_no_longer_answers(): void
    {
        foreach ($this->routedActions() as $controller => $byAction) {
            $gone = array_values(array_diff(array_keys(StaffShippingRoutes::rulesOf($controller)), array_keys($byAction)));

            $this->assertSame([], $gone, "a rule for an action that is gone hides the next real one. Take it off {$controller}:\n - " . implode("\n - ", $gone));
        }
    }

    /**
     * What the shipping scope does NOT enforce, pinned one reason at a time so none of it can grow quietly and none of it can be mistaken
     * for enforcement. Three different reasons, which is why they are three different words and not one.
     */
    public function test_the_rules_that_are_not_enforced_are_the_named_ones(): void
    {
        $unenforced = [];

        foreach (StaffShippingRoutes::controllers() as $controller) {
            foreach (StaffShippingRoutes::rulesOf($controller) as $action => $rule) {
                if (!StaffShippingRoutes::isEnforced($rule)) {
                    $unenforced[class_basename($controller) . '::' . $action] = $rule;
                }
            }
        }

        $this->assertSame([
            'ShippingMethodController::index' => 'list',
            'ShippingMethodController::add' => 'new_in_one_market',
            'ShippingMethodController::updateShippingResponsibility' => 'platform_setting',
            'ShippingTypeController::addOrUpdate' => 'platform_setting',
            // H1-01: a cross-border pair has no row id -- it is keyed by two country codes -- so there is nothing for this middleware to
            // look up, and the check lives where the answer is written (CrossBorderPairs refuses a source market the employee does not
            // hold, and the screen lists only the markets they do). The middleware is registered on that controller for what it BINDS.
            'CrossBorderPairController::index' => 'acts_in_the_source_market',
            'CrossBorderPairController::record' => 'acts_in_the_source_market',
            // H1-07's rate screen, and the reason is the SUBJECT rather than the absence of an id. The list and the form name no row, like
            // the pair screen above. `switch` and `destroy` DO name one -- but this middleware judges ids against shipping METHODS
            // (`coversEveryShippingMethod`) and a route rate is not a shipping method, so handing it a rate's id would ask whether a
            // METHOD of that number is in the employee's countries, which is a guard that looks narrowed and answers about another table.
            // So the check lives where the row is read: `CrossBorderRouteRateBook` looks the rate up and refuses it unless the employee
            // holds the market it ships FROM, which is also what narrows the list and the form. Registered for what it BINDS.
            'CrossBorderRouteRateController::index' => 'acts_in_the_source_market',
            'CrossBorderRouteRateController::record' => 'acts_in_the_source_market',
            'CrossBorderRouteRateController::switch' => 'acts_in_the_source_market',
            'CrossBorderRouteRateController::destroy' => 'acts_in_the_source_market',
            'ShippingZoneController::index' => 'market_not_recorded',
            'ShippingZoneController::store' => 'market_not_recorded',
            'ShippingZoneController::toggle' => 'market_not_recorded',
            'ShippingZoneController::update' => 'market_not_recorded',
            'ShippingZoneController::destroy' => 'market_not_recorded',
        ], $unenforced, 'what the shipping scope does not yet cover changed: narrow it, or say why a new action may narrow nothing');
    }

    /** The middleware is registered by each controller, so it runs after the sign-in check and the module permission of the route. */
    public function test_every_shipping_controller_registers_the_middleware(): void
    {
        foreach ([ShippingMethodController::class, CategoryShippingCostController::class, ShippingTypeController::class, ShippingZoneController::class] as $controller) {
            $registered = array_map(
                static fn (array $entry): string => is_string($entry['middleware']) ? $entry['middleware'] : '',
                app($controller)->getMiddleware(),
            );

            $this->assertContains(ScopeShippingToStaffCountries::class, $registered, "{$controller} must register it, or its rules are never read");
        }
    }

    public function test_the_shipping_routes_the_middleware_enforces_are_the_ones_that_name_a_row(): void
    {
        $this->assertSame([
            'getUpdateView admin/business-settings/shipping-method/update/{id}',
            'update admin/business-settings/shipping-method/update/{id}',
            'updateStatus admin/business-settings/shipping-method/update-status',
            'delete admin/business-settings/shipping-method/delete',
            'add admin/business-settings/category-shipping-cost/store',
        ], array_keys($this->enforcedRoutes()), 'the shipping routes that name a row changed: give the new one a rule');
    }

    public function test_every_route_that_names_a_row_refuses_another_countrys_row(): void
    {
        $this->staffHolding('KW');

        foreach ($this->enforcedRoutes() as $name => $covered) {
            $this->assertTrue($this->letsThrough($covered, self::KUWAITI), "{$name} must allow the employee's own row");
            $this->assertFalse($this->letsThrough($covered, self::SAUDI), "{$name} must refuse another country's row");
            $this->assertFalse($this->letsThrough($covered, self::UNKNOWN), "{$name} must answer an unknown id the same way");
        }
    }

    /** A row that records no market is the DEFAULT market's, which is StorefrontMarketRows' rule and not a second one invented here. */
    public function test_a_row_with_no_market_belongs_to_the_default_market(): void
    {
        $routes = $this->enforcedRoutes();
        $method = $routes['delete admin/business-settings/shipping-method/delete'];
        $cost = $routes['add admin/business-settings/category-shipping-cost/store'];

        $this->staffHolding('KW');
        $this->assertFalse($this->letsThrough($method, self::NO_MARKET), 'a Kuwaiti employee does not hold the default market');
        $this->assertFalse($this->letsThrough($cost, self::NO_MARKET), 'and the costs follow the same rule');

        $this->staffHolding('SA');
        $this->assertTrue($this->letsThrough($method, self::NO_MARKET), 'an employee of the default market does');
        $this->assertTrue($this->letsThrough($cost, self::NO_MARKET));
    }

    /** The two tables are judged apart: a cost id is never looked up among the methods, which would let one table's ids pass for the other's. */
    public function test_a_cost_id_is_read_in_the_costs_table_and_not_among_the_methods(): void
    {
        $this->staffHolding('KW');
        DB::table('category_shipping_costs')->where('id', self::SAUDI)->update([StorefrontCategoryShippingCosts::COLUMN => 'KW']);

        $routes = $this->enforcedRoutes();

        $this->assertTrue($this->letsThrough($routes['add admin/business-settings/category-shipping-cost/store'], self::SAUDI), 'the COST row 20 is now Kuwaiti');
        $this->assertFalse($this->letsThrough($routes['delete admin/business-settings/shipping-method/delete'], self::SAUDI), 'while the METHOD of the same id is still Saudi');
    }

    /** One id out of scope in a list refuses the whole request, so a bulk form is never half-applied. */
    public function test_one_cost_of_another_market_in_the_list_refuses_the_whole_form(): void
    {
        $this->staffHolding('KW');
        $covered = $this->enforcedRoutes()['add admin/business-settings/category-shipping-cost/store'];

        $this->assertTrue($this->bulkLetsThrough($covered, [self::KUWAITI]));
        $this->assertFalse($this->bulkLetsThrough($covered, [self::KUWAITI, self::SAUDI]), 'the Saudi row must stop the form');
    }

    /** An employee restricted to nothing is not restricted: the screens answer exactly as they always did. */
    public function test_an_unrestricted_employee_reaches_every_row(): void
    {
        $this->signInAsStaff(self::STAFF);
        $routes = $this->enforcedRoutes();

        foreach ([self::KUWAITI, self::SAUDI, self::NO_MARKET, self::UNKNOWN] as $row) {
            $this->assertTrue($this->letsThrough($routes['delete admin/business-settings/shipping-method/delete'], $row));
        }
    }

    /** And with the switch off, which is how the platform ships, nothing is narrowed at all. */
    public function test_nothing_is_narrowed_while_the_switch_is_off(): void
    {
        config(['gcc.staff.country_scopes' => false]);
        $this->staffHolding('KW');
        $routes = $this->enforcedRoutes();

        foreach ([self::SAUDI, self::NO_MARKET, self::UNKNOWN] as $row) {
            $this->assertTrue($this->letsThrough($routes['delete admin/business-settings/shipping-method/delete'], $row), 'the switch is off');
        }
    }

    /**
     * Before the tables carry a market every row is the default storefront's, because that is the only market this platform has ever had
     * rows for -- so an employee of the default market reaches them and an employee of another reaches none.
     */
    public function test_before_the_column_exists_every_row_is_the_default_markets(): void
    {
        Schema::dropIfExists('shipping_methods');
        Schema::create('shipping_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        DB::table('shipping_methods')->insert([['id' => self::SAUDI, 'title' => 'Legacy']]);
        app(StorefrontShippingMethods::class)->forget();

        $covered = $this->enforcedRoutes()['delete admin/business-settings/shipping-method/delete'];

        $this->staffHolding('KW');
        $this->assertFalse($this->letsThrough($covered, self::SAUDI), 'a Kuwaiti employee holds none of the rows of a platform with one market');

        $this->staffHolding('SA');
        $this->assertTrue($this->letsThrough($covered, self::SAUDI));
        $this->assertFalse($this->letsThrough($covered, self::UNKNOWN), 'and an id that names no row is still no row');
    }

    /**
     * The admin's category-cost writer keys the row it changes by its market as well as its category.
     *
     * Without that it keyed a row by seller and category alone, which names one row per category and not one per market: the database would
     * answer with whichever of two markets' rows it reached first, so a cost typed for Kuwait could be overwritten from the Saudi screen.
     */
    public function test_the_market_of_a_cost_row_is_part_of_the_key_its_writer_changes(): void
    {
        $costs = app(StorefrontCategoryShippingCosts::class);

        $this->assertSame(['storefront_country' => 'KW'], $costs->marketKeyOf(costId: self::KUWAITI));
        $this->assertSame(['storefront_country' => 'SA'], $costs->marketKeyOf(costId: self::SAUDI));
        $this->assertSame(['storefront_country' => null], $costs->marketKeyOf(costId: self::NO_MARKET), 'a row of no market stays a row of no market');
        $this->assertSame(['storefront_country' => null], $costs->marketKeyOf(costId: self::UNKNOWN), 'an id that names no row writes the default market\'s row, as it did before there were markets');

        Schema::dropIfExists('category_shipping_costs');
        Schema::create('category_shipping_costs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedInteger('category_id')->nullable();
            $table->timestamps();
        });
        $costs->forget();

        $this->assertSame([], $costs->marketKeyOf(costId: self::KUWAITI), 'before the migration the key is the one it always was');
    }

    /**
     * And the writer really uses it: two costs of the same category in two markets, and the one the form did not name is left alone.
     *
     * This is the test the direct one above does not replace. `marketKeyOf()` answering correctly proves nothing if the controller does not
     * ask it -- taking the call out of the controller leaves every other test here green, which is how a false proof looks.
     */
    public function test_a_cost_of_another_market_is_not_overwritten_from_the_default_markets_screen(): void
    {
        DB::table('category_shipping_costs')->insert([
            ['id' => 40, 'seller_id' => 0, 'category_id' => 7, 'cost' => 15, 'multiply_qty' => 0, StorefrontCategoryShippingCosts::COLUMN => 'SA', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 41, 'seller_id' => 0, 'category_id' => 7, 'cost' => 25, 'multiply_qty' => 0, StorefrontCategoryShippingCosts::COLUMN => 'KW', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $request = Request::create('/admin/business-settings/category-shipping-cost/store', 'POST', [
            'ids' => [41],
            'category_ids' => [7],
            'cost' => [99],
        ]);
        $this->app->instance('request', $request);

        app(CategoryShippingCostController::class)->add($request);

        $this->assertSame(99.0, (float) DB::table('category_shipping_costs')->where('id', 41)->value('cost'), 'the Kuwaiti cost the form named');
        $this->assertSame(15.0, (float) DB::table('category_shipping_costs')->where('id', 40)->value('cost'), 'the Saudi cost of the same category was typed in riyals and nobody asked for it to change');
    }

    /** @param list<int> $rows */
    private function bulkLetsThrough(array $covered, array $rows): bool
    {
        [, $name] = array_pad(explode(':', $covered['rule'], 2), 2, '');
        $request = Request::create('/' . $covered['route']->uri(), $covered['method'], [$name => $rows]);

        try {
            $route = Route::getRoutes()->match($request);
        } catch (NotFoundHttpException) {
            return false;
        }

        $request->setRouteResolver(static fn () => $route);
        $route->bind($request);
        $this->app->instance('request', $request);

        try {
            app(ScopeShippingToStaffCountries::class)->handle($request, static fn () => response('reached'));
        } catch (NotFoundHttpException) {
            return false;
        }

        return true;
    }
}

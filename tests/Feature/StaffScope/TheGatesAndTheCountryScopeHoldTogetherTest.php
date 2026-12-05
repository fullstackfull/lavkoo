<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The two guards of the admin panel in ONE request: the MENU PERMISSION of the route and the COUNTRY SCOPE of the employee (M2-03).
 *
 * They were built in different pull requests -- the gates in the security set, the scopes in the GCC chain -- and the criterion they
 * answer asks that they "hold together in one tree", which until this tree there was none of. Each is thoroughly proved alone:
 * `AdminRouteGatesTest` drives the gates with a stub action and no scope, and the twenty-five files of `tests/Feature/StaffScope` drive
 * the scopes as employees who all hold the permission of the screen they are asking for. The composition is what an employee actually
 * gets, and the composition was proved by nobody.
 *
 * What the composition has to be, and what this file measures rather than assumes:
 *
 * 1. A permission the employee does not hold is a REFUSAL, not narrowed data. An employee of one market asking for a screen they may not
 *    use must be told so -- not handed that screen with their own market's rows in it, which is the shape a reader would expect from two
 *    independent filters ANDed together.
 * 2. The gate runs FIRST. `ScopeProductsToStaffCountries` is registered by the controllers themselves, so Laravel gathers it after the
 *    route's own middleware; its docblock says exactly that ("an employee who may not use a screen is told so before this ever looks at a
 *    product") and no test held it. The order is what decides what a refused caller LEARNS, so it is asserted on the real route table.
 * 3. Neither guard stands in for the other. An employee is narrowed where they may work and refused where they may not, in one session;
 *    turning the country scopes off (which is every installation today) does not open a gate, and a gate that opens does not narrow.
 *
 * The world is `BuildsStaffOrderWorld`'s: products 1 SA, 2 KW, 3 KW, 4 AE; orders 101 SA, 102 KW, 103 KW, 104 SA+KW, 105 with no line,
 * 109 AE. The employees are its own: 2 holds the catalog, 7 holds orders and the POS, 4 holds no role at all, 1 is the master admin.
 * Requests go through the real route table, the real sign-in check, the real gate, the real controllers and the real repositories; only
 * the markup is a stand-in that prints the ids the controller handed it.
 */
class TheGatesAndTheCountryScopeHoldTogetherTest extends TestCase
{
    use BuildsStaffOrderWorld;
    use RestoresLanguageFiles;

    /** A product of the employee's market, one of another market, and one that is not a product at all. */
    private const IN_SCOPE = 2;

    private const FOREIGN = 1;

    private const UNKNOWN = 991;

    /**
     * The routes that carry a country scope and ask for NO menu permission, with the reason each is right to.
     *
     * Both are the dashboard. `admin/dashboard` is where the gate SENDS a refused employee, so a permission on it would answer a refusal
     * with another refusal -- a redirect to itself. `admin/dashboard/real-time-activities` answers the widgets of several menus in one
     * request and so cannot ask for one permission on the route; it calls `module_permission_check` per widget inside the action instead
     * (`AdminRealTimeActivitiesTest`). On both, the country scope is therefore the ONLY guard, which is why both are scoped.
     */
    private const SCOPED_WITH_NO_GATE = [
        'GET admin/dashboard',
        'GET admin/dashboard/real-time-activities',
    ];

    /** The registries that name every controller a staff country scope is registered on. */
    private const SCOPE_REGISTRIES = [
        \App\Services\Staff\StaffCostRoutes::class,
        \App\Services\Staff\StaffCouponRoutes::class,
        \App\Services\Staff\StaffGatewayRoutes::class,
        \App\Services\Staff\StaffGovernanceRoutes::class,
        \App\Services\Staff\StaffIntegrationRoutes::class,
        \App\Services\Staff\StaffMarketplaceRoutes::class,
        \App\Services\Staff\StaffOrderRoutes::class,
        \App\Services\Staff\StaffProductRoutes::class,
        \App\Services\Staff\StaffPromotionRoutes::class,
        \App\Services\Staff\StaffShippingRoutes::class,
    ];

    /**
     * The floor the census must clear, so a walk that finds nothing cannot pass for a walk that finds everything in order. Measured at
     * 516 scoped routes on this tree; the floor is deliberately below it, because a route added to a scoped controller is ordinary work
     * and a route REMOVED from the registries is what this guards against.
     */
    private const SCOPED_ROUTES_AT_LEAST = 480;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Event::fake();
        View::getFinder()->prependLocation(base_path('tests/Support/staff-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffOrderTables();
        $this->primeTaxSystemCache();
        $this->insertStaffProduct(id: self::FOREIGN, country: 'SA');
        $this->insertStaffProduct(id: self::IN_SCOPE, country: 'KW');
        $this->insertStaffProduct(id: 3, country: 'KW');
        $this->insertStaffProduct(id: 4, country: 'AE');
        $this->insertStaffOrder(id: 101, products: [self::FOREIGN]);
        $this->insertStaffOrder(id: 102, products: [self::IN_SCOPE]);
        $this->insertStaffOrder(id: 103, products: [self::IN_SCOPE, 3]);
        $this->insertStaffOrder(id: 109, products: [4]);

        $this->answerNoCustomers();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** The employee is signed in with the country scopes ON and Kuwait granted to them. */
    private function asKuwaitEmployee(int $adminId): static
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: $adminId, countries: ['KW']);

        return $this->signInAsStaff(adminId: $adminId);
    }

    /** @return list<int> the ids a stand-in page printed, of the kind asked for */
    private function idsOf(TestResponse $page, string $kind): array
    {
        preg_match_all('/\[' . $kind . ':(\d+)\]/', (string) $page->getContent(), $matches);

        return array_map('intval', $matches[1]);
    }

    private function assertRefusedByTheGate(TestResponse $response, string $kind, string $who): void
    {
        $response->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame([], $this->idsOf($response, $kind), "{$who} was handed a {$kind} by a screen their role may not use");
    }

    // ---- the composition on the real route table ---------------------------------------------------------------------------------

    public function test_every_scoped_route_of_the_panel_asks_for_a_menu_permission_except_the_two_that_are_declared(): void
    {
        $controllers = [];
        foreach (self::SCOPE_REGISTRIES as $registry) {
            foreach ($registry::controllers() as $controller) {
                $controllers[ltrim($controller, '\\')] = $registry;
            }
        }

        $examined = 0;
        $withNoGate = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $controller = ltrim((string) $route->getControllerClass(), '\\');
            $registry = $controllers[$controller] ?? null;
            if ($registry === null || $registry::ruleOf(controller: $controller, method: $route->getActionMethod()) === null) {
                continue;
            }

            $examined++;
            $gated = false;
            foreach ($route->middleware() as $middleware) {
                $gated = $gated || (is_string($middleware) && str_starts_with($middleware, 'module:'));
            }
            if (!$gated) {
                $withNoGate[] = implode(',', array_values(array_diff($route->methods(), ['HEAD']))) . ' ' . $route->uri();
            }
        }

        $this->assertGreaterThanOrEqual(self::SCOPED_ROUTES_AT_LEAST, $examined, 'the walk found too few scoped routes to be the walk of this panel');
        sort($withNoGate);
        $this->assertSame(
            self::SCOPED_WITH_NO_GATE,
            $withNoGate,
            'a route that a country scope narrows and no menu permission gates: the scope is then its only guard, so it belongs on the declared list with the reason, or it needs a gate',
        );
    }

    public function test_the_menu_permission_runs_before_the_country_scope_on_the_real_route(): void
    {
        foreach (['GET /admin/products/list/in_house' => 'catalog', 'GET /admin/orders/list/all' => 'orders'] as $request => $permission) {
            [$method, $uri] = explode(' ', $request);
            $middleware = Route::getRoutes()->match(\Illuminate\Http\Request::create($uri, $method));
            $gathered = array_values(app('router')->gatherRouteMiddleware($middleware));

            $gate = null;
            $scope = null;
            foreach ($gathered as $position => $name) {
                $name = is_string($name) ? $name : '';
                if ($gate === null && str_starts_with($name, ModulePermissionMiddleware::class . ':')) {
                    $gate = $position;
                }
                if ($scope === null && preg_match('/^App\\\\Http\\\\Middleware\\\\Scope\w+ToStaffCountries$/', $name) === 1) {
                    $scope = $position;
                }
            }

            $this->assertNotNull($gate, "{$request} carries no menu permission");
            $this->assertNotNull($scope, "{$request} carries no country scope");
            $this->assertLessThan($scope, $gate, "{$request} consults the country scope before the menu permission, so a refused caller is answered by the scope");
            $this->assertSame(ModulePermissionMiddleware::class . ':' . $permission, $gathered[$gate], "{$request} asks for the wrong permission");
        }
    }

    // ---- the composition in one request ------------------------------------------------------------------------------------------

    public function test_an_employee_is_narrowed_where_they_may_work_and_refused_where_they_may_not(): void
    {
        $catalog = $this->asKuwaitEmployee(adminId: 2);
        $this->assertSame([3, self::IN_SCOPE], $this->idsOf($catalog->get('/admin/products/list/in_house'), 'product'), 'the catalog employee sees their own market');
        $this->assertRefusedByTheGate($catalog->get('/admin/orders/list/all'), kind: 'order', who: 'the catalog employee');

        $orders = $this->asKuwaitEmployee(adminId: 7);
        $this->assertSame([103, 102], $this->idsOf($orders->get('/admin/orders/list/all'), 'order'), 'the orders employee sees their own market');
        $this->assertRefusedByTheGate($orders->get('/admin/products/list/in_house'), kind: 'product', who: 'the orders employee');
    }

    public function test_a_request_the_gate_refuses_never_reads_the_scope_table(): void
    {
        $this->asKuwaitEmployee(adminId: 7);

        $read = [];
        DB::listen(static function ($query) use (&$read): void {
            if (str_contains($query->sql, StaffCountryScope::TABLE)) {
                $read[] = $query->sql;
            }
        });

        $this->get('/admin/products/list/in_house')->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame([], $read, 'the refused request still asked the database which countries the employee works with');

        $this->get('/admin/orders/list/all')->assertOk();
        $this->assertNotSame([], $read, 'the request the gate let through did not consult the scope, so the spy proves nothing about the refused one');
    }

    public function test_the_gates_refusal_says_nothing_about_the_product_the_caller_named(): void
    {
        $this->asKuwaitEmployee(adminId: 7);

        foreach (['in its own market' => self::IN_SCOPE, 'in another market' => self::FOREIGN, 'that is not a product' => self::UNKNOWN] as $what => $id) {
            $this->get('/admin/products/view/in-house/' . $id)
                ->assertRedirect(route('admin.dashboard.index'), "an employee without the catalog permission was told something about a product {$what}");
        }
    }

    public function test_the_scopes_refusal_says_nothing_either_once_the_gate_has_let_the_caller_in(): void
    {
        $this->asKuwaitEmployee(adminId: 2);

        $own = $this->get('/admin/products/view/in-house/' . self::IN_SCOPE);
        $foreign = $this->get('/admin/products/view/in-house/' . self::FOREIGN);
        $unknown = $this->get('/admin/products/view/in-house/' . self::UNKNOWN);

        // The page of one product reads `product_seos` and the review columns this world does not build, so what is asserted of the
        // employee's OWN product is that neither guard stopped it -- that the request reached the action. What the page then renders is
        // `StaffProductListScopeTest`'s and `StaffProductIdRoutesTest`'s, and both drive it.
        $this->assertNotContains($own->getStatusCode(), [302, 404], 'the employee\'s own product was refused by one of the two guards');
        $this->assertSame(404, $foreign->getStatusCode(), 'a product of another market must answer like one that does not exist');
        $this->assertSame(404, $unknown->getStatusCode());
    }

    public function test_an_employee_whose_role_was_never_set_is_refused_every_screen_and_the_refusal_cannot_be_refused_again(): void
    {
        $noRole = $this->asKuwaitEmployee(adminId: 4);

        $this->assertRefusedByTheGate($noRole->get('/admin/products/list/in_house'), kind: 'product', who: 'an employee with no role');
        $this->assertRefusedByTheGate($noRole->get('/admin/orders/list/all'), kind: 'order', who: 'an employee with no role');

        // Where the refusal SENDS them has to be a route that asks for no menu permission, or a refused employee would be refused again
        // by the answer to their refusal: a redirect to itself. The census above proves that list is exactly two routes; this is the one
        // the gate uses. The dashboard PAGE is not rendered here -- it reads most of the panel's tables -- and `StaffRealViewsTest`
        // compiles the real layout and drives the poller for a restricted employee.
        $this->assertContains(
            'GET ' . ltrim((string) route('admin.dashboard.index', [], false), '/'),
            self::SCOPED_WITH_NO_GATE,
            'the gate sends a refused employee to a route that itself asks for a permission',
        );
    }

    public function test_the_master_admin_passes_every_gate_and_is_narrowed_by_nothing(): void
    {
        $this->switchStaffScopesOn();
        $master = $this->signInAsStaff(adminId: 1);

        $this->assertSame([4, 3, self::IN_SCOPE, self::FOREIGN], $this->idsOf($master->get('/admin/products/list/in_house'), 'product'));
        $this->assertSame([109, 103, 102, 101], $this->idsOf($master->get('/admin/orders/list/all'), 'order'));
    }

    public function test_turning_the_country_scopes_off_opens_no_gate_and_the_gate_narrows_nothing(): void
    {
        $this->giveCountries(adminId: 2, countries: ['KW']);
        $this->giveCountries(adminId: 7, countries: ['KW']);
        config(['gcc.staff.country_scopes' => false]);

        $catalog = $this->signInAsStaff(adminId: 2);
        $this->assertSame(
            [4, 3, self::IN_SCOPE, self::FOREIGN],
            $this->idsOf($catalog->get('/admin/products/list/in_house'), 'product'),
            'with the switch off a granted country narrows nothing, which is what every installation does today',
        );

        $orders = $this->signInAsStaff(adminId: 7);
        $this->assertRefusedByTheGate($orders->get('/admin/products/list/in_house'), kind: 'product', who: 'the orders employee with the scopes off');
    }
}

<?php

namespace Tests\Feature\StaffScope;

use App\Models\Admin;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\DeveloperPortal\DeveloperPortalPermissionService;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\SalesChannels\Listings\RegulatedProductGate;
use App\Services\Shipping\RegulatedShippingGate;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffEveryCountryTransactions;
use App\Services\Staff\StaffMarketScreens;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Staff\StaffPermissionService;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Theme\ThemePermissionService;
use App\Utils\Helpers;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * The role of a country only ever takes away (GCC-14, g:254): whatever the rows of an employee hold, the answer with `gcc.staff.country_roles` on is within
 * the answer of today, for every employee, every country and every module, and with the setting off it is today's answer itself.
 *
 * What today's answer is, is written down here by hand ({@see ownRoleHolds()} and {@see countriesOfToday()}) and not asked of the code under test: the own role
 * is switched on and lists the module, or it is the master role; and the countries are those of the rows that have not run out, or every one of them for an
 * employee who holds no row at all.
 *
 * The rows are written straight into the table, also those no command would accept: a role that was within the employee's own on the day it was given may be
 * widened the day after, switched off or deleted, and none of that may hand anything out.
 */
class ARoleOfACountryNeverWidensWhatAnEmployeeMayDoTest extends TestCase
{
    use BuildsStaffScopeWorld;

    private const COUNTRIES = ['AE', 'KW', 'SA'];

    /** Module => a screen of a market, whose rows the scope narrows, and a screen of no country. */
    private const SCREENS = [
        'orders' => ['admin/orders/list/{status}', null],
        'reports' => ['admin/report/order', 'admin/transaction/wallet-bonus'],
        'catalog' => ['admin/products/list/{type}', 'admin/attribute/view'],
    ];

    /** The roles an employee may have of their own. The first is the master role, 99 was deleted and 13 is switched off. */
    private const OWN_ROLES = [1, 10, 11, 12, 13, 99, 14];

    /** What the row of a country may say: no row, a row with no role, one with each kind of role, and rows that have run out. */
    private const ROWS = ['no row', 'own role', 11, 12, 13, 99, 14, 'own role, run out', '12, run out'];

    /** And of the country beside it: what a second row changes is whether there is one, whether it is in force and whether it names a role. */
    private const ROWS_BESIDE_IT = ['no row', 'own role', 11, '12, run out'];

    /** @var array<int, object|null> the roles as they are stored, for the rule of today, which is asked thousands of times */
    private array $roles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        config(['gcc.storefronts.countries' => array_fill_keys(self::COUNTRIES, ['status' => 'active'])]);

        DB::table('admin_roles')->where('id', '>', 1)->delete();
        $this->insertStaffRole(id: 10, modules: ['orders', 'reports', 'catalog']);
        $this->insertStaffRole(id: 11, modules: ['orders', 'reports']);
        $this->insertStaffRole(id: 12, modules: ['orders']);
        $this->insertStaffRole(id: 13, modules: ['orders', 'reports', 'catalog'], status: 0);
        $this->insertStaffRole(id: 14, modules: []);
    }

    public function test_every_employee_country_and_module_is_within_todays_answer_and_is_todays_while_the_setting_is_off(): void
    {
        $employees = $this->everyEmployee();
        $combinations = count(self::OWN_ROLES) * count(self::ROWS) * count(self::ROWS_BESIDE_IT);
        $this->assertCount($combinations, $employees, 'the premise: every combination of an own role and what two rows say');

        $this->switchCountryRolesOn();
        config([StaffCountryScope::COUNTRY_ROLES => false]);
        [$off, $today] = $this->answersAndTodays(employees: $employees);
        $this->assertSame($today, $off, 'the setting is off: today\'s answer for every employee, country and module');

        config([StaffCountryScope::COUNTRY_ROLES => true]);
        [$on] = $this->answersAndTodays(employees: $employees);
        $given = array_filter($on, static fn (bool $may, string $question): bool => $may && !$today[$question], ARRAY_FILTER_USE_BOTH);
        $this->assertSame([], array_keys($given), 'nothing is allowed that today refuses');

        $taken = array_filter($today, static fn (bool $may, string $question): bool => $may && !$on[$question], ARRAY_FILTER_USE_BOTH);
        $this->assertNotSame([], $taken, 'and the premise of it all: the roles of the countries do take something away');
        $this->assertSame([], array_diff_key($taken, $this->whatARoleTakesAway(employees: $employees)), 'only where a role in force lacks the module');
    }

    public function test_every_screen_of_the_panel_opens_for_no_one_it_is_closed_to_today_and_lists_no_country_it_does_not_list_today(): void
    {
        $screens = array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (RegisteredRoute $route): bool => str_starts_with($route->uri(), 'admin/') && $this->modulesOf(route: $route) !== [],
        ));
        $this->assertGreaterThan(900, count($screens), 'the premise: every screen of the panel that asks for a module');

        $everything = array_values(array_unique(array_merge(...array_merge(...array_map(fn (RegisteredRoute $route): array => $this->modulesOf(route: $route), $screens)))));
        $this->insertStaffRole(id: 20, modules: $everything);
        $this->insertStaffRole(id: 21, modules: array_slice($everything, 0, intdiv(count($everything), 2)));
        $this->insertStaffRole(id: 22, modules: array_slice($everything, intdiv(count($everything), 2)));
        $ofHalves = $this->employee(id: 201, ownRole: 20, rows: ['KW' => 21, 'SA' => 22]);
        $ofAWiderRole = $this->employee(id: 202, ownRole: 21, rows: ['KW' => 20]);

        foreach ([[false, [$ofHalves]], [true, [$ofHalves, $ofAWiderRole]]] as [$setting, $employees]) {
            $this->switchCountryRolesOn();
            config([StaffCountryScope::COUNTRY_ROLES => $setting]);
            $wider = [];
            $narrower = 0;

            foreach (Admin::query()->with('role')->findMany($employees) as $admin) {
                $countries = $this->countriesOfToday(admin: $admin);
                foreach ($screens as $route) {
                    $opensToday = array_reduce(
                        $this->modulesOf(route: $route),
                        fn (bool $open, array $anyOf): bool => $open && $this->ownRoleHolds(admin: $admin, anyOf: $anyOf),
                        true,
                    );
                    [$opens, $listed] = $this->answerOf(route: $route, admin: $admin);
                    $wider = [...$wider, ...($opens && !$opensToday || !$this->isWithin($listed, $countries) ? ["{$admin->id} {$route->uri()}"] : [])];
                    $narrower += (int) ($opens !== $opensToday || $listed !== $countries);
                }
            }

            $this->assertSame([], $wider, 'wider than today with the setting ' . ($setting ? 'on' : 'off'));
            $this->assertSame($setting, $narrower > 0, 'the setting off is today\'s answer on every screen, and the setting on takes something away');
        }
    }

    public function test_no_finer_permission_and_no_clearance_is_given_that_the_own_role_does_not_give(): void
    {
        $modules = ['reports', 'system_settings', 'themes_and_addons', 'sales_channels', 'catalog'];
        $finer = [
            ...array_keys(AnalyticsPermissionService::all()), ...array_keys(MonitoringPermissionService::all()), ...array_keys(DeveloperPortalPermissionService::all()),
            ...array_keys(ThemePermissionService::all()), ...array_keys(StorefrontPermissionService::all()), ...array_keys(StaffPermissionService::all()),
        ];
        $this->insertStaffRole(id: 30, modules: [...$modules, ...$finer]);
        $this->insertStaffRole(id: 31, modules: $modules);
        $this->insertStaffRole(id: 32, modules: $finer);
        $this->insertStaffRole(id: 33, modules: [$modules[0], $modules[4], $finer[0], $finer[1], ...array_keys(StorefrontPermissionService::all())]);

        $employees = [];
        foreach ([1, 30, 31, 32, 33, 13] as $ownRole) {
            foreach (['own role', 30, 31, 32, 33, 99, 'own role, run out'] as $kuwait) {
                foreach (['no row', 'own role', 33] as $riyadh) {
                    $employees[] = $this->employee(id: 1000 + count($employees), ownRole: $ownRole, rows: ['KW' => $kuwait, 'SA' => $riyadh]);
                }
            }
        }
        $this->switchCountryRolesOn();
        $narrower = 0;

        foreach (Admin::query()->with('role')->findMany($employees) as $admin) {
            config([StaffCountryScope::COUNTRY_ROLES => false]);
            $today = $this->finerPermissionsOf(admin: $admin);
            config([StaffCountryScope::COUNTRY_ROLES => true]);
            $now = $this->finerPermissionsOf(admin: $admin);

            $given = array_diff_assoc(array_filter($now), array_filter($today));
            $this->assertSame([], array_keys($given), "employee {$admin->id} is given something the own role does not give");
            $narrower += count(array_filter($today)) - count(array_filter($now));
        }

        $this->assertGreaterThan(0, $narrower, 'the premise: the roles of the countries do take something away');
    }

    /** Any one of a list is enough, and it has to be one that both roles allow: a different one from each opens nothing. */
    public function test_two_permissions_of_which_each_role_holds_another_open_nothing(): void
    {
        $this->insertStaffRole(id: 15, modules: ['catalog']);
        $employee = Admin::query()->with('role')->findOrFail($this->employee(id: 300, ownRole: 11, rows: ['KW' => 15, 'SA' => 12]));
        $this->switchCountryRolesOn();
        $holds = static fn (string $module): Closure => static fn (array $keys): bool => in_array($module, $keys, true);

        foreach ([['reports', 'catalog', 'orders'], [$holds('reports'), $holds('catalog'), $holds('orders')]] as $permissions) {
            $this->assertSame(['SA'], app(StaffModuleAccess::class)->countriesHolding(admin: $employee, countries: ['KW', 'SA'], permissions: $permissions));
        }
    }

    /** @return array<string, bool> what the finer permissions of the panel answer for an employee, by the question */
    private function finerPermissionsOf(Admin $admin): array
    {
        $this->startRequest(route: null);
        $this->actingAs($admin, 'admin');
        RegulatedShippingGate::forget();
        $answers = [];

        foreach ([AnalyticsPermissionService::class, MonitoringPermissionService::class, DeveloperPortalPermissionService::class, ThemePermissionService::class] as $service) {
            foreach (array_keys($service::all()) as $permission) {
                $answers[$permission] = app($service)->can($permission);
            }
        }
        foreach (array_keys(StorefrontPermissionService::all()) as $permission) {
            $answers[$permission] = StorefrontPermissionService::can(permission: $permission);
            foreach ([...self::COUNTRIES, null] as $country) {
                $answers[$permission . ' ' . $country] = StorefrontPermissionService::canFor(permission: $permission, country: $country);
            }
        }
        foreach ([...self::COUNTRIES, null] as $country) {
            $answers['a clearance of a listing ' . $country] = app(RegulatedProductGate::class)->mayRecordClearance(adminId: $admin->id, market: $country);
            $answers['a clearance of a destination ' . $country] = app(RegulatedShippingGate::class)->mayRecordClearance(adminId: $admin->id, country: $country);
        }
        $answers['the scope permission'] = StaffPermissionService::can(permission: StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY);
        $answers['the transactions of every country'] = app(StaffEveryCountryTransactions::class)->granted(admin: $admin, subject: StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS);

        return $answers;
    }

    /** @return list<int> an employee for every own role and everything the rows of Kuwait and of Saudi Arabia may say */
    private function everyEmployee(): array
    {
        $employees = [];
        foreach (self::OWN_ROLES as $ownRole) {
            foreach (self::ROWS as $kuwait) {
                foreach (self::ROWS_BESIDE_IT as $riyadh) {
                    $employees[] = $this->employee(id: 1000 + count($employees), ownRole: $ownRole, rows: ['KW' => $kuwait, 'SA' => $riyadh]);
                }
            }
        }

        return $employees;
    }

    /** @param array<string, int|string> $rows by country, one of {@see ROWS} or the id of a role */
    private function employee(int $id, int $ownRole, array $rows): int
    {
        DB::table('admins')->insert(['id' => $id, 'name' => "Employee {$id}", 'email' => "employee-{$id}@example.test", 'admin_role_id' => $ownRole]);
        foreach (array_diff($rows, ['no row']) as $country => $row) {
            $this->giveCountryWithRole(
                adminId: $id,
                country: $country,
                roleId: (int) $row > 0 ? (int) $row : null,
                expiresAt: str_contains((string) $row, 'run out') ? now()->subMinute() : null,
            );
        }

        return $id;
    }

    /**
     * Whether each employee may work with each module in each country, and in a screen of no country, by the code and by the rule of today.
     *
     * @param list<int> $employees
     * @return array{0: array<string, bool>, 1: array<string, bool>}
     */
    private function answersAndTodays(array $employees): array
    {
        $answers = [];
        $todays = [];

        foreach (Admin::query()->with('role')->findMany($employees) as $admin) {
            $held = $this->countriesOfToday(admin: $admin);
            foreach (self::SCREENS as $module => [$ofAMarket, $ofNoCountry]) {
                $holds = $this->ownRoleHolds(admin: $admin, anyOf: [$module]);
                [$opens, $listed] = $this->answerOf(route: $this->screen(uri: $ofAMarket), admin: $admin);
                foreach (self::COUNTRIES as $country) {
                    $answers["{$admin->id} {$module} {$country}"] = $opens && ($listed === null || in_array($country, $listed, true));
                    $todays["{$admin->id} {$module} {$country}"] = $holds && ($held === null || in_array($country, $held, true));
                }

                if ($ofNoCountry !== null) {
                    $answers["{$admin->id} {$module} none"] = $this->answerOf(route: $this->screen(uri: $ofNoCountry), admin: $admin)[0];
                    $todays["{$admin->id} {$module} none"] = $holds;
                }
                $answers["{$admin->id} {$module} menu"] = $this->menuShows(module: $module, admin: $admin);
                $todays["{$admin->id} {$module} menu"] = $holds;
            }
        }

        return [$answers, $todays];
    }

    /**
     * The questions a role of a country in force answers no to: about its own country, and about what belongs to no country or stands in a menu, where one role is
     * enough to be asked.
     *
     * @param list<int> $employees
     * @return array<string, bool>
     */
    private function whatARoleTakesAway(array $employees): array
    {
        $inForce = DB::table('admin_country_scopes')->whereIn('admin_id', $employees)->whereNull('expires_at')->whereNotNull('admin_role_id')->get();
        $roles = DB::table('admin_roles')->get()->keyBy('id');
        $taken = [];

        foreach ($inForce as $row) {
            $role = $roles->get($row->admin_role_id);
            foreach (array_keys(self::SCREENS) as $module) {
                if ($role === null || (int) $role->status !== 1 || !in_array($module, (array) json_decode((string) $role->module_access, true), true)) {
                    foreach ([$row->country, 'none', 'menu'] as $about) {
                        $taken["{$row->admin_id} {$module} {$about}"] = true;
                    }
                }
            }
        }

        return $taken;
    }

    /** @param list<string> $anyOf the rule of today: the role is the master's, or it is switched on and lists one of these */
    private function ownRoleHolds(Admin $admin, array $anyOf): bool
    {
        $role = $this->roles[$admin->admin_role_id] ??= DB::table('admin_roles')->find($admin->admin_role_id);

        return (int) $admin->admin_role_id === 1
            || ($role !== null && (int) $role->status === 1 && array_intersect($anyOf, (array) json_decode((string) $role->module_access, true)) !== []);
    }

    /** @return list<string>|null the rule of today: every country for the master admin and for an employee with no row, and otherwise those of the rows that have not run out */
    private function countriesOfToday(Admin $admin): ?array
    {
        $rows = DB::table('admin_country_scopes')->where('admin_id', $admin->id)->orderBy('country')->get(['country', 'expires_at']);

        return (int) $admin->admin_role_id === 1 || $rows->isEmpty() ? null : $rows->whereNull('expires_at')->pluck('country')->all();
    }

    /** @return array{0: bool, 1: list<string>|null} whether the screen opens, and the countries the request is narrowed to */
    private function answerOf(RegisteredRoute $route, Admin $admin): array
    {
        $request = $this->startRequest(route: $route);
        $opens = array_reduce(
            $this->modulesOf(route: $route),
            static fn (bool $open, array $anyOf): bool => $open && app(StaffMarketScreens::class)->opens(request: $request, admin: $admin, modules: $anyOf),
            true,
        );

        return [$opens, app(StaffCountryScope::class)->bind(request: $request, admin: $admin)];
    }

    private function menuShows(string $module, Admin $admin): bool
    {
        $this->startRequest(route: null);
        $this->actingAs($admin, 'admin');

        return Helpers::module_permission_check(mod_name: $module);
    }

    /** A request of its own for every question, because what an employee's rows hold is read once for a request. */
    private function startRequest(?RegisteredRoute $route): Request
    {
        $uri = $route === null ? '/admin' : '/' . preg_replace(['/\{\w+\?\}/', '/\{\w+\}/'], ['', '1'], $route->uri());
        $request = Request::create($uri, $route?->methods()[0] ?? 'GET');
        $matched = $route ?? new RegisteredRoute(['GET'], 'admin', static fn (): string => '');
        $request->setRouteResolver(static fn (): RegisteredRoute => $matched);
        $matched->bind($request);
        $this->app->instance('request', $request);

        return $request;
    }

    private function screen(string $uri): RegisteredRoute
    {
        return collect(Route::getRoutes()->getRoutes())->first(static fn (RegisteredRoute $route): bool => $route->uri() === $uri && in_array('GET', $route->methods(), true))
            ?? $this->fail($uri . ' is no screen of the panel');
    }

    /** @return list<list<string>> */
    private function modulesOf(RegisteredRoute $route): array
    {
        $declared = array_diff(array_filter((array) $route->middleware(), 'is_string'), array_filter($route->excludedMiddleware(), 'is_string'));

        $modules = array_filter($declared, static fn (string $middleware): bool => str_starts_with($middleware, 'module:'));

        return array_values(array_map(static fn (string $module): array => explode(',', substr($module, 7)), $modules));
    }

    /**
     * @param list<string>|null $listed
     * @param list<string>|null $allowed
     */
    private function isWithin(?array $listed, ?array $allowed): bool
    {
        return $allowed === null || ($listed !== null && array_diff($listed, $allowed) === []);
    }
}

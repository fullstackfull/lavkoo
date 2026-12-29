<?php

namespace Tests\Feature\StaffScope;

use App\Models\Admin;
use App\Repositories\AdminRepository;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\DeveloperPortal\DeveloperPortalPermissionService;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\Staff\DoorsOfTheRoles;
use App\Services\Staff\EmployeeRoleModules;
use App\Services\Staff\StaffByMarket;
use App\Services\Staff\StaffCountryScope;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\CountsQueries;
use Tests\TestCase;

/**
 * The windows over the list of employees say how many people work in a market, and the doors of a role what it opens. Neither may say anything else than the rules that decide it:
 * nobody without a row is held to a market, whoever had only rows that ended works in none, and a door brings with it what the permission services say it brings.
 */
class ThePeopleOfTheHouseStandWhereTheyWorkTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCatalog;
    use CountsQueries;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();

        $this->giveCountries(adminId: 2, countries: ['SA', 'KW']);
        $this->giveCountries(adminId: 3, countries: ['SA']);
        $this->giveCountryWithRole(adminId: 5, country: 'SA', roleId: null, expiresAt: now()->subDay());
    }

    public function test_a_market_counts_whoever_the_scope_lets_work_there(): void
    {
        $byMarket = app(StaffByMarket::class);
        $scope = app(StaffCountryScope::class);
        $employees = Admin::query()->where('id', '!=', 1)->get();

        foreach ($byMarket->markets() as $market => $told) {
            $allowed = $employees->filter(static fn (Admin $admin): bool => in_array($market, $scope->countriesHeldBy(admin: $admin) ?? [], true));
            $this->assertSame($allowed->count(), $told['people'], $market);
            $this->assertEqualsCanonicalizing($allowed->modelKeys(), $byMarket->idsOf(market: $market)->pluck('admin_id')->all(), $market);
        }
        $this->assertSame(2, $byMarket->markets()['SA']['people']);
        $this->assertSame($employees->filter(static fn (Admin $admin): bool => $scope->countriesHeldBy(admin: $admin) === null)->count(), $byMarket->everywhere());
        $this->assertSame([], $byMarket->of(employees: $employees)[5], 'whose rows have all ended works nowhere');
        $this->assertNull($byMarket->of(employees: $employees)[6]);
    }

    public function test_the_markets_of_a_whole_list_are_asked_for_once(): void
    {
        $byMarket = app(StaffByMarket::class);
        $employees = Admin::query()->where('id', '!=', 1)->get();
        $byMarket->of(employees: $employees);
        $ofOne = $this->queriesOf(static fn (): array => $byMarket->of(employees: $employees->take(1)));

        $this->assertGreaterThan(3, $employees->count());
        $this->assertSame($ofOne, $this->queriesOf(static fn (): array => $byMarket->of(employees: $employees)));
    }

    public function test_the_list_of_a_market_holds_its_people(): void
    {
        $listed = static fn (string $market): array => app(AdminRepository::class)->getEmployeeListWhere(filters: ['admin_role_id' => 'all', 'market' => $market], dataLimit: 'all')->modelKeys();

        $this->assertEqualsCanonicalizing([2, 3], $listed('SA'));
        $this->assertEqualsCanonicalizing([2], $listed('KW'));
        $this->assertEqualsCanonicalizing([4, 6, 70], $listed(StaffByMarket::EVERYWHERE));
    }

    public function test_a_second_master_is_held_to_no_market(): void
    {
        DB::table('admins')->where('id', 3)->update(['admin_role_id' => 1]);

        $this->assertSame(1, app(StaffByMarket::class)->markets()['SA']['people']);
        $this->assertContains(3, app(StaffByMarket::class)->idsOf(market: StaffByMarket::EVERYWHERE)->pluck('id')->all());
    }

    public function test_everybody_works_everywhere_before_the_table_of_the_markets_is_there(): void
    {
        Schema::drop(StaffCountryScope::TABLE);
        $this->app->forgetInstance(StaffCountryScope::class);
        $byMarket = app(StaffByMarket::class);
        $employees = Admin::query()->where('id', '!=', 1)->get();

        $this->assertSame([], $byMarket->markets());
        $this->assertSame($employees->count(), $byMarket->everywhere());
        $this->assertSame([null], array_values(array_unique($byMarket->of(employees: $employees))));
        $this->assertSame([], $byMarket->rolesOf(employee: $employees->first()));
    }

    public function test_every_role_says_how_many_people_have_it_without_the_first_account(): void
    {
        $people = app(DoorsOfTheRoles::class)->people();

        $this->assertSame(2, $people[2]);
        $this->assertArrayNotHasKey(1, $people->all());
    }

    public function test_every_right_a_role_can_hold_has_its_words(): void
    {
        $told = [...array_keys(DoorsOfTheRoles::doors()), ...array_merge(...array_map(array_keys(...), array_column(DoorsOfTheRoles::behindTheDoors(), 'rights')))];

        $this->assertEqualsCanonicalizing(EmployeeRoleModules::all(), $told);
    }

    public function test_a_door_brings_what_the_permission_services_say_it_brings(): void
    {
        $answers = [
            'analytics' => AnalyticsPermissionService::class,
            'app_builder' => ThemePermissionService::class,
            'monitoring' => MonitoringPermissionService::class,
            'interface' => DeveloperPortalPermissionService::class,
        ];

        foreach ($answers as $room => $service) {
            ['door' => $door, 'given' => $given, 'rights' => $rights] = DoorsOfTheRoles::behindTheDoors()[$room];
            DB::table('admin_roles')->where('id', 4)->update(['module_access' => json_encode([$door])]);
            $this->signInAsStaff(adminId: 6);
            $brought = array_filter(array_keys($rights), static fn (string $right): bool => app($service)->can(capability: $right));

            $this->assertEqualsCanonicalizing($given, $brought, $room);
        }
    }
}

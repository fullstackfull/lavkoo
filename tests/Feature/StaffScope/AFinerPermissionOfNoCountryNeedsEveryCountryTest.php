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
use App\Jobs\RebuildProductSearchIndex;
use App\Packages\AdvanceSearch\AdvanceSearch;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\DeveloperPortal\DeveloperPortalPermissionService;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\Staff\StaffCountryScope;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * What a role may do inside a module, and the menu the header search offers, follow the roles of an employee's countries too (GCC-14, g:254).
 *
 * The monitoring and the developer screens are the platform's and no country's. Their finer permissions are asked in the controllers, after
 * the `module:` check has let the employee in, so they are asked of the same place: a permission one of the employee's countries takes away
 * is not theirs, and a role that is switched off holds none of them. (The analytics are closed to every employee who holds countries.)
 */
class AFinerPermissionOfNoCountryNeedsEveryCountryTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const EMPLOYEE = 30;

    private const WITH_THE_FINER_PERMISSIONS = 90;

    private const WITH_THE_MODULES_ALONE = 91;

    private const MODULES = ['reports', 'system_settings'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Bus::fake();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->switchCountryRolesOn();
    }

    protected function tearDown(): void
    {
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_an_action_of_the_whole_platform_needs_its_permission_in_every_country(): void
    {
        $finer = [...self::MODULES, DeveloperPortalPermissionService::SNAPSHOT, MonitoringPermissionService::SETTINGS];
        Schema::dropIfExists('api_snapshots');
        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: $finer);
        $this->insertStaffRole(id: self::WITH_THE_FINER_PERMISSIONS, modules: $finer);
        $this->insertStaffRole(id: self::WITH_THE_MODULES_ALONE, modules: self::MODULES);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::WITH_THE_FINER_PERMISSIONS);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::WITH_THE_MODULES_ALONE);
        $this->signInAsStaff(self::EMPLOYEE);

        $this->post(route('admin.monitoring.search.rebuild'))->assertRedirect(route('admin.monitoring.section', ['section' => 'search']));
        Bus::assertNotDispatched(RebuildProductSearchIndex::class);
        $this->post(route('admin.developer.snapshot'))->assertSessionHas('error', translate('you_do_not_have_permission_to_capture_an_api_snapshot'));

        DB::table(StaffCountryScope::TABLE)->where('country', 'SA')->update([StaffCountryScope::ROLE => self::WITH_THE_FINER_PERMISSIONS]);
        $this->post(route('admin.monitoring.search.rebuild'))->assertRedirect(route('admin.monitoring.section', ['section' => 'search']));
        Bus::assertDispatchedTimes(RebuildProductSearchIndex::class);
        $this->post(route('admin.developer.snapshot'))
            ->assertSessionHas('error', translate('the_snapshot_tables_are_not_installed_so_nothing_was_captured') . ' — php artisan migrate');
    }

    public function test_a_role_that_is_switched_off_holds_no_finer_permission(): void
    {
        $services = [AnalyticsPermissionService::class, MonitoringPermissionService::class, DeveloperPortalPermissionService::class, ThemePermissionService::class];
        $named = array_merge(...array_map(static fn (string $service): array => array_keys($service::all()), $services));
        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: [...self::MODULES, 'themes_and_addons', ...$named], roleStatus: 0);
        $held = function () use ($services): array {
            $this->signInAsStaff(self::EMPLOYEE);

            return array_merge(...array_map(
                static fn (string $service): array => array_values(array_filter(array_keys($service::all()), app($service)->can(...))),
                $services,
            ));
        };

        $this->assertSame([], $held());

        DB::table('admin_roles')->where('id', self::EMPLOYEE)->update(['status' => 1]);
        $this->assertSame($named, $held(), 'the premise: switched on, it holds every one of them');
    }

    /** The menu shows a screen that some country's role opens; which rows it shows is the screen's to say. A role switched off offers what asks for no permission. */
    public function test_the_menu_search_offers_the_screens_a_role_of_the_employee_opens(): void
    {
        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['orders', 'catalog', 'people']);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: 4);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: 2);

        $this->assertEqualsCanonicalizing(['', 'orders', 'catalog'], $this->modulesOfTheMenu(), 'Kuwait holds the orders, Saudi Arabia the catalogue, neither the people');

        config([StaffCountryScope::COUNTRY_ROLES => false]);
        $this->assertEqualsCanonicalizing(['', 'orders', 'catalog', 'people'], $this->modulesOfTheMenu());

        DB::table('admin_roles')->where('id', self::EMPLOYEE)->update(['status' => 0]);
        $this->assertSame([''], $this->modulesOfTheMenu());
    }

    /** @return list<string> the permissions of the menu entries the header search may offer the employee */
    private function modulesOfTheMenu(): array
    {
        $this->signInAsStaff(self::EMPLOYEE);

        return array_values(array_unique(array_column((new AdvanceSearch(type: 'admin'))->getAdminMenuWithRoutes(), 'module')));
    }
}

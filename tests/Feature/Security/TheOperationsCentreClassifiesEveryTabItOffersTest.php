<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\Analytics\Reporting\AnalyticsNavigation;
use App\Services\Monitoring\MonitoringNavigation;
use App\Services\Monitoring\MonitoringPermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Who may read each tab of the operations centre, and what happens to a tab nobody has classified.
 *
 * `MonitoringPermissionService::capabilityForTab()` is the ONE gate on this area. `MonitoringController::index` asks it
 * before it builds a panel, and `MonitoringNavigation::visibleGroups` asks it again before it advertises a tab, so the
 * controller's check is the second lock rather than the only one. The routes carry the coarse `module:system_settings`
 * and nothing finer, which is the design: the finer capabilities are this map.
 *
 * The map used to end in `default => self::VIEW`, and `monitoring_view` is in `IMPLIED_BY_MODULE` -- so a tab nobody
 * classified was readable by EVERY role that could open the area at all. `PanelRegistry` states the hazard in its own
 * words: a new section is "a panel class and an entry in MonitoringNavigation, with nothing to add in the router or the
 * controller". Nothing in that sentence is a decision about who may read it, and the comments inside the map record the
 * same escape twice -- 'webserver', then 'apis' and 'live' -- each caught by eye, one tab at a time.
 *
 * So the default is gone. Every tab is named, the view-only ones included, and an unnamed tab answers `UNCLASSIFIED`,
 * which is not in `all()` and therefore cannot be granted to anybody: it fails CLOSED, visible to the master admin who
 * can classify it and to nobody else.
 *
 * **The allowed side is asserted on the service, not over HTTP**, because a tab an employee MAY open builds its panel,
 * and the panels read monitoring tables this test does not create. The refusals are driven end to end, since a refused
 * request is answered before any panel runs.
 */
class TheOperationsCentreClassifiesEveryTabItOffersTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /**
     * The three tabs ROUND 20 moved, each with the capability it now asks for and the reason, which is in every case a
     * precedent already written into the map.
     */
    private const MOVED = [
        // ApplicationPanel states the PHP build, the SAPI, the accelerator, the memory and upload limits and the pool
        // that serves the shop: the class of fact 'webserver' was moved for.
        'application' => MonitoringPermissionService::INFRASTRUCTURE,
        // TimelinePanel lays monitoring_deployments beside the event axis, and "deployments" is this capability's own word.
        'timeline' => MonitoringPermissionService::INFRASTRUCTURE,
        // IntegrationsPanel publishes calls, failures, timeouts, client_errors, server_errors, rate_limited and the
        // latency histogram per service: the outbound twin of 'apis'.
        'integrations' => MonitoringPermissionService::ERRORS,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
    }

    public function test_every_tab_the_navigation_offers_is_classified_by_the_map_and_none_falls_through(): void
    {
        $permissions = app(MonitoringPermissionService::class);
        $tabs = array_keys(MonitoringNavigation::sections());

        $this->assertNotEmpty($tabs, 'the navigation read as empty, so this case is measuring nothing');

        $unclassified = array_values(array_filter(
            $tabs,
            static fn (string $tab): bool => $permissions->capabilityForTab($tab) === MonitoringPermissionService::UNCLASSIFIED,
        ));

        $this->assertSame([], $unclassified, "a tab of the operations centre is offered that the capability map does not "
            . "name, so who may read it was never decided. Name it in capabilityForTab() -- the view-only arm is a "
            . "decision too:\n - " . implode("\n - ", $unclassified));
    }

    public function test_every_analytics_section_is_classified_by_its_own_map_and_none_falls_through(): void
    {
        $permissions = app(AnalyticsPermissionService::class);
        $sections = array_keys(AnalyticsNavigation::sections());

        $this->assertNotEmpty($sections, 'the analytics navigation read as empty, so this case is measuring nothing');

        $unclassified = array_values(array_filter(
            $sections,
            static fn (string $section): bool => $permissions->capabilityForSection($section) === AnalyticsPermissionService::UNCLASSIFIED,
        ));

        $this->assertSame([], $unclassified, "an analytics section is offered that its capability map does not name:\n - "
            . implode("\n - ", $unclassified));
    }

    public function test_a_tab_nobody_classified_is_refused_to_every_employee_and_cannot_be_granted(): void
    {
        $permissions = app(MonitoringPermissionService::class);

        $this->assertSame(
            MonitoringPermissionService::UNCLASSIFIED,
            $permissions->capabilityForTab('a-section-that-nobody-has-classified'),
            'an unnamed tab must answer the sentinel, not the working set',
        );
        $this->assertArrayNotHasKey(
            MonitoringPermissionService::UNCLASSIFIED,
            MonitoringPermissionService::all(),
            'the sentinel must not be offered on the role screen, or an operator could grant the gap away',
        );

        $this->actingAs($this->employeeHolding(array_keys(MonitoringPermissionService::all())), 'admin');
        $this->assertFalse(
            $permissions->can(MonitoringPermissionService::UNCLASSIFIED),
            'an employee holding every capability the role screen offers still cannot read an unclassified tab',
        );

        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        $this->assertTrue(
            $permissions->can(MonitoringPermissionService::UNCLASSIFIED),
            'the master admin sees it, so the gap is visible to the person who can close it',
        );
    }

    public function test_the_analytics_sentinel_is_the_same_shape(): void
    {
        $permissions = app(AnalyticsPermissionService::class);

        $this->assertSame(AnalyticsPermissionService::UNCLASSIFIED, $permissions->capabilityForSection('invented'));
        $this->assertArrayNotHasKey(AnalyticsPermissionService::UNCLASSIFIED, AnalyticsPermissionService::all());

        $this->actingAs($this->employeeHolding(array_keys(AnalyticsPermissionService::all())), 'admin');
        $this->assertFalse($permissions->can(AnalyticsPermissionService::UNCLASSIFIED));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function theTabsThatMoved(): array
    {
        $cases = [];
        foreach (self::MOVED as $tab => $capability) {
            $cases[$tab] = [$tab, $capability];
        }

        return $cases;
    }

    #[DataProvider('theTabsThatMoved')]
    public function test_the_tab_asks_for_the_capability_its_own_data_requires(string $tab, string $capability): void
    {
        $this->assertSame($capability, app(MonitoringPermissionService::class)->capabilityForTab($tab));
    }

    public function test_the_outbound_dependency_page_asks_what_its_inbound_twin_asks(): void
    {
        $permissions = app(MonitoringPermissionService::class);

        $this->assertSame(
            $permissions->capabilityForTab('apis'),
            $permissions->capabilityForTab('integrations'),
            'the two publish the same kind of figure, so one being gated and the other not is the gate being optional',
        );
    }

    /**
     * The two pages of facts about the machine are no longer part of the working set.
     *
     * The role here holds the coarse module and nothing else, which is what every role that predates these capabilities
     * holds. `IMPLIED_BY_MODULE` gives it `monitoring_view` and `monitoring_errors`, and NOT `monitoring_infrastructure`
     * -- so this is the case where the move actually changes who reads what.
     */
    public function test_a_role_holding_only_the_coarse_module_is_refused_the_two_pages_of_machine_facts(): void
    {
        $employee = $this->employeeHolding(['system_settings']);

        foreach (['application', 'timeline'] as $tab) {
            $this->assertRefused(response: $this->open($employee, $tab), tab: $tab);
        }
    }

    public function test_the_same_role_still_opens_the_working_set_and_is_refused_the_pages_it_never_held(): void
    {
        $permissions = app(MonitoringPermissionService::class);
        $this->actingAs($this->employeeHolding(['system_settings']), 'admin');

        foreach (['overview', 'payments', 'orders', 'inventory', 'search', 'sla', 'synthetics'] as $tab) {
            $this->assertTrue($permissions->can($permissions->capabilityForTab($tab)), $tab . ' is the working set and must stay open');
        }
        foreach (['logs', 'security', 'server', 'webserver', 'deployments', 'settings'] as $tab) {
            $this->assertFalse($permissions->can($permissions->capabilityForTab($tab)), $tab . ' was never implied by the module');
        }
    }

    public function test_the_infrastructure_grant_opens_the_two_pages_that_moved(): void
    {
        $permissions = app(MonitoringPermissionService::class);
        $this->actingAs($this->employeeHolding([MonitoringPermissionService::INFRASTRUCTURE]), 'admin');

        foreach (['application', 'timeline', 'webserver'] as $tab) {
            $this->assertTrue($permissions->can($permissions->capabilityForTab($tab)), $tab . ' is what this grant is for');
        }
    }

    public function test_the_navigation_leaves_out_the_tabs_this_employee_may_not_open(): void
    {
        $permissions = app(MonitoringPermissionService::class);
        $this->actingAs($this->employeeHolding(['system_settings']), 'admin');

        $advertised = [];
        foreach (MonitoringNavigation::visibleGroups($permissions, 'overview') as $sections) {
            foreach ($sections as $section) {
                $advertised[] = $section['key'];
            }
        }

        $this->assertNotEmpty($advertised, 'the rail came back empty, so this case would pass however the map read');
        $this->assertNotContains('application', $advertised, 'a tab this employee is refused must not be advertised to them');
        $this->assertNotContains('timeline', $advertised);
        $this->assertContains('overview', $advertised, 'and the working set must still be there');
    }

    /** @param list<string> $modules */
    private function employeeHolding(array $modules): Admin
    {
        $roleId = DB::table('admin_roles')->insertGetId([
            'name' => 'Role of ' . implode(',', $modules),
            'module_access' => json_encode($modules),
            'status' => 1,
        ]);
        $adminId = DB::table('admins')->insertGetId([
            'name' => 'Employee',
            'email' => 'employee' . $roleId . '@example.test',
            'admin_role_id' => $roleId,
            'status' => 1,
        ]);

        return Admin::query()->findOrFail($adminId);
    }

    private function open(Admin $employee, string $tab): TestResponse
    {
        return $this->actingAs($employee, 'admin')->get('/admin/monitoring/' . $tab);
    }

    private function assertRefused(TestResponse $response, string $tab): void
    {
        $refused = $response->isRedirection()
            && $response->headers->get('Location') === route('admin.monitoring.section', ['section' => 'overview']);

        $this->assertTrue($refused, $tab . ' answered ' . $response->getStatusCode() . ' and went to '
            . ($response->headers->get('Location') ?? 'nowhere') . ', not the refusal back to the overview');
    }
}

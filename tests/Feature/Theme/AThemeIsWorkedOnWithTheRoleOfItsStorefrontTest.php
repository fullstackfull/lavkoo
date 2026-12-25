<?php

namespace Tests\Feature\Theme;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\Staff\StaffCountryScope;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\ThemeStorefrontSelection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A theme is worked on with the role the employee holds in ITS storefront's country (GCC-14, g:254), through the real routes.
 *
 * What an employee may do with a theme is a capability of a role, and publishing is one the module does not bring along. So an employee whose countries name
 * roles of their own publishes the theme of a storefront where the role of that country holds the publish permission, and of no other.
 *
 * The employee may do everything with themes by their own role. The role of Saudi Arabia holds the themes and does not publish, the one of the Emirates holds
 * both, and the one of Kuwait holds the orders and no theme at all.
 */
class AThemeIsWorkedOnWithTheRoleOfItsStorefrontTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const EMPLOYEE = 90;

    private const THEMES_ONLY = 91;

    private const THEMES_AND_PUBLISHING = 92;

    private const ORDERS = 4;

    /** @var array<string, ThemeVersion> country => the draft of its storefront's theme */
    private array $drafts = [];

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
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->forgetWhatTheThemeResolverLearnt();

        // A theme that names no country is the default storefront's, which is Saudi Arabia here.
        foreach (['SA' => null, 'AE' => 'AE', 'KW' => 'KW'] as $storefront => $country) {
            $this->drafts[$storefront] = $this->aDraftOf(theme: $this->giveTheme(name: "Theme of {$storefront}", country: $country, active: true));
        }

        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['themes_and_addons', ThemePermissionService::PUBLISH, 'orders']);
        $this->insertStaffRole(id: self::THEMES_ONLY, modules: ['themes_and_addons']);
        $this->insertStaffRole(id: self::THEMES_AND_PUBLISHING, modules: ['themes_and_addons', ThemePermissionService::PUBLISH]);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::THEMES_ONLY);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'AE', roleId: self::THEMES_AND_PUBLISHING);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::ORDERS);
        $this->switchCountryRolesOn();
        $this->signInAsStaff(adminId: self::EMPLOYEE);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_theme_is_published_where_the_role_of_its_storefront_publishes_and_nowhere_else(): void
    {
        $this->post('/admin/theme/version/publish', ['version_id' => $this->drafts['SA']->id])->assertRedirect();
        $this->post('/admin/theme/version/publish', ['version_id' => $this->drafts['KW']->id])->assertNotFound();
        $this->post('/admin/theme/version/publish', ['version_id' => $this->drafts['AE']->id])->assertRedirect();

        $this->assertSame(
            ['SA' => ThemeVersion::STATUS_DRAFT, 'AE' => ThemeVersion::STATUS_PUBLISHED, 'KW' => ThemeVersion::STATUS_DRAFT],
            $this->statuses(),
            'the Saudi role edits and does not publish, and the Kuwaiti one has no themes at all',
        );
    }

    public function test_what_does_not_publish_is_done_wherever_the_role_of_the_storefront_holds_the_themes(): void
    {
        foreach (['SA' => 200, 'AE' => 200, 'KW' => 404] as $storefront => $status) {
            $section = ['storefront' => $storefront, 'version_id' => $this->drafts[$storefront]->id, 'page' => 'home', 'type' => 'spacer'];
            $this->postJson('/admin/theme/builder/section/add', $section)->assertStatus($status);
        }

        $this->assertSame(['SA' => 1, 'AE' => 1, 'KW' => 0], array_map(
            static fn (ThemeVersion $draft): int => DB::table('theme_sections')->where('theme_version_id', $draft->id)->count(),
            $this->drafts,
        ));
    }

    /** The answer `can()` gives a screen for its buttons, on each request that names a theme and on one that names none. */
    public function test_the_capability_is_the_one_of_the_storefront_the_request_works_on(): void
    {
        $this->assertSame(['SA', 'AE'], array_keys(app(ThemeStorefrontSelection::class)->options()), 'Kuwait is not offered: its role holds no theme');

        $this->assertSame([true, false], $this->capabilitiesOn(uri: '/admin/theme/version/publish', input: ['version_id' => $this->drafts['SA']->id]));
        $this->assertSame([true, true], $this->capabilitiesOn(uri: '/admin/theme/version/publish', input: ['version_id' => $this->drafts['AE']->id]));
        $this->assertSame([true, true], $this->capabilitiesOn(uri: '/admin/theme/store', input: ['storefront' => 'AE']), 'the storefront the screens are set to');
        $this->assertSame([true, false], $this->capabilitiesOn(uri: '/admin/theme/store', input: ['storefront' => 'SA']));
        $this->assertSame([false, false], $this->capabilitiesOn(uri: '/admin/theme/delete', input: ['id' => 999999]), 'a theme nobody finds asks every country');
        $this->assertSame([false, false], $this->capabilitiesOn(uri: '/admin/commerce/collections/store', input: []), 'a collection dresses every storefront');
    }

    /** The form of a new theme names its storefront itself, and the screen may be set to another one meanwhile. */
    public function test_a_new_theme_asks_the_role_of_the_storefront_it_is_made_for(): void
    {
        foreach (['KW', 'AE', 'SA'] as $storefront) {
            $this->post('/admin/theme/store', ['name' => "New in {$storefront}", 'storefront' => 'AE', 'storefront_country' => $storefront]);
        }

        $this->assertSame(['New in AE' => 'AE', 'New in SA' => null], Theme::query()->where('name', 'like', 'New in%')->orderBy('id')->pluck('storefront_country', 'name')->all());
    }

    public function test_with_the_setting_off_the_own_role_answers_for_every_storefront(): void
    {
        config([StaffCountryScope::COUNTRY_ROLES => false]);

        foreach ($this->drafts as $draft) {
            $this->post('/admin/theme/version/publish', ['version_id' => $draft->id])->assertRedirect();
        }

        $this->assertSame(array_fill_keys(['SA', 'AE', 'KW'], ThemeVersion::STATUS_PUBLISHED), $this->statuses());
    }

    /**
     * Whether the signed-in employee may edit and may publish, asked from inside a request to a real address of the panel.
     *
     * @param array<string, mixed> $input
     * @return array{0: bool, 1: bool}
     */
    private function capabilitiesOn(string $uri, array $input): array
    {
        $request = request()->create($uri, 'POST', $input);
        $request->setLaravelSession(app('session.store'));
        $request->setRouteResolver(static fn () => Route::getRoutes()->match($request));
        $this->app->instance('request', $request);

        return [app(ThemePermissionService::class)->canEdit(), app(ThemePermissionService::class)->canPublish()];
    }

    private function aDraftOf(Theme $theme): ThemeVersion
    {
        return ThemeVersion::query()->create(['theme_id' => $theme->id, 'label' => "Draft of {$theme->name}", 'status' => ThemeVersion::STATUS_DRAFT, 'revision' => 1]);
    }

    /** @return array<string, string> */
    private function statuses(): array
    {
        return array_map(static fn (ThemeVersion $draft): string => (string) $draft->fresh()->status, $this->drafts);
    }
}

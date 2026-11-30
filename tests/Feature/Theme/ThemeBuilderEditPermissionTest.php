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
use App\Models\ThemeVersion;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * F-352: a builder mutation is judged by the employee's permission AND by whether the version is a draft.
 *
 * The record for this criterion was a careful reading of the code and said so: "The person's permission is enforced at the route, and no
 * test pins it for the builder... No test on any head sends a builder mutation as a role with or without the permission." Both halves are
 * sent here, against the same seventeen mutation routes, so neither rests on a reading any more.
 *
 * The two halves refuse DIFFERENTLY and that is what makes them separable in a test. The permission is enforced by the route group's
 * `module:themes_and_addons` middleware, which redirects to the dashboard (302) and never reaches a handler. The draft status is enforced
 * inside `ThemeBuilderService::isEditable`, which the handler turns into a 200 carrying `status: false` and the message
 * `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first`. A row is read before and after in both cases.
 *
 * WHAT THIS CLASS ALSO RECORDS, because it is the honest shape of the "permission" half today: there is NO role configuration, other
 * than the master admin, that passes the module gate and is then denied `theme_edit`. `ThemePermissionService::can()` answers true for
 * every capability but PUBLISH to any role holding the module, deliberately, so that a role that predates the capabilities keeps what it
 * could do. So the coarse module gate IS the edit permission today, and that is why the thirteen mutation handlers do not call
 * `canEdit()` themselves. `test_no_role_that_passes_the_module_gate_is_denied_the_edit_capability` pins that equivalence rather than
 * leaving it to be rediscovered: the day a role can hold the module WITHOUT the edit capability, that test goes red and the handlers need
 * the explicit call that PR 66 adds to `uploadMedia` alone.
 *
 * TEETH. The permission half: the same seventeen requests are sent twice, by an employee whose role holds the module and by one whose
 * role does not, and only the second is redirected -- so the 302s are the middleware's and not a broken screen's. The draft half: the
 * same request is sent against a section of a draft and against a section of a published version of the same theme, and only the second
 * is refused, with the published row read back unchanged and the draft row read back changed.
 */
class ThemeBuilderEditPermissionTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const THEME = 1;

    private const DRAFT_VERSION = 11;

    private const PUBLISHED_VERSION = 12;

    private const DRAFT_SECTION = 111;

    private const PUBLISHED_SECTION = 112;

    private const DRAFT_BLOCK = 1111;

    private const PUBLISHED_BLOCK = 1112;

    private const ROLE_WITH_THE_THEME_MODULE = 61;

    private const ROLE_WITHOUT_IT = 62;

    private const EMPLOYEE_WITH_THE_THEME_MODULE = 90;

    private const EMPLOYEE_WITHOUT_IT = 91;

    /** The refusal `fail()` carries, as `translate()` renders the key `published_versions_cannot_be_edited_duplicate_it_to_a_draft_first`. */
    private const REFUSED_BECAUSE_PUBLISHED = 'Published versions cannot be edited duplicate it to a draft first';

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

        $this->seedOneThemeWithADraftAndAPublishedVersion();
        $this->seedTwoRolesOneHoldingTheThemeModule();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /** One theme of the default storefront, so the MARKET is never what refuses anything here: a draft and a published version of it. */
    private function seedOneThemeWithADraftAndAPublishedVersion(): void
    {
        DB::table('themes')->insert(['id' => self::THEME, 'name' => 'Platform', 'slug' => 'platform', 'is_active' => true, 'storefront_country' => null]);
        DB::table('theme_versions')->insert([
            ['id' => self::DRAFT_VERSION, 'theme_id' => self::THEME, 'status' => ThemeVersion::STATUS_DRAFT, 'settings' => '{}'],
            ['id' => self::PUBLISHED_VERSION, 'theme_id' => self::THEME, 'status' => ThemeVersion::STATUS_PUBLISHED, 'settings' => '{}'],
        ]);
        DB::table('theme_sections')->insert([
            ['id' => self::DRAFT_SECTION, 'theme_version_id' => self::DRAFT_VERSION, 'page' => 'home', 'type' => 'product_slider', 'settings' => '{}', 'is_visible' => true],
            ['id' => self::PUBLISHED_SECTION, 'theme_version_id' => self::PUBLISHED_VERSION, 'page' => 'home', 'type' => 'product_slider', 'settings' => '{}', 'is_visible' => true],
        ]);
        DB::table('theme_blocks')->insert([
            ['id' => self::DRAFT_BLOCK, 'theme_section_id' => self::DRAFT_SECTION, 'type' => 'text', 'settings' => '{}', 'is_visible' => true],
            ['id' => self::PUBLISHED_BLOCK, 'theme_section_id' => self::PUBLISHED_SECTION, 'type' => 'text', 'settings' => '{}', 'is_visible' => true],
        ]);
    }

    private function seedTwoRolesOneHoldingTheThemeModule(): void
    {
        DB::table('admin_roles')->insert([
            ['id' => self::ROLE_WITH_THE_THEME_MODULE, 'name' => 'Themes', 'module_access' => json_encode(['themes_and_addons']), 'status' => 1],
            ['id' => self::ROLE_WITHOUT_IT, 'name' => 'Orders only', 'module_access' => json_encode(['order_management', 'product_management']), 'status' => 1],
        ]);
        DB::table('admins')->insert([
            ['id' => self::EMPLOYEE_WITH_THE_THEME_MODULE, 'name' => 'Theme hand', 'email' => 'ninety@example.test', 'admin_role_id' => self::ROLE_WITH_THE_THEME_MODULE],
            ['id' => self::EMPLOYEE_WITHOUT_IT, 'name' => 'Order hand', 'email' => 'ninetyone@example.test', 'admin_role_id' => self::ROLE_WITHOUT_IT],
        ]);
    }

    /**
     * Every mutation the builder offers, against the DRAFT, so that what refuses a request is the permission and nothing else.
     *
     * @return array<string, array<string, mixed>>
     */
    private function everyBuilderMutationOfTheDraft(): array
    {
        return [
            '/admin/theme/builder/section/add' => ['version_id' => self::DRAFT_VERSION, 'page' => 'home', 'type' => 'product_slider'],
            '/admin/theme/builder/section/update' => ['section_id' => self::DRAFT_SECTION, 'settings' => []],
            '/admin/theme/builder/section/reorder' => ['version_id' => self::DRAFT_VERSION, 'page' => 'home', 'order' => [self::DRAFT_SECTION]],
            '/admin/theme/builder/section/toggle' => ['section_id' => self::DRAFT_SECTION, 'visible' => false],
            '/admin/theme/builder/section/duplicate' => ['section_id' => self::DRAFT_SECTION],
            '/admin/theme/builder/section/delete' => ['section_id' => self::DRAFT_SECTION],
            '/admin/theme/builder/section/delivery-rules' => ['section_id' => self::DRAFT_SECTION],
            '/admin/theme/builder/block/add' => ['section_id' => self::DRAFT_SECTION, 'type' => 'text'],
            '/admin/theme/builder/block/update' => ['block_id' => self::DRAFT_BLOCK, 'settings' => []],
            '/admin/theme/builder/block/reorder' => ['section_id' => self::DRAFT_SECTION, 'order' => [self::DRAFT_BLOCK]],
            '/admin/theme/builder/block/toggle' => ['block_id' => self::DRAFT_BLOCK, 'visible' => false],
            '/admin/theme/builder/block/duplicate' => ['block_id' => self::DRAFT_BLOCK],
            '/admin/theme/builder/block/delete' => ['block_id' => self::DRAFT_BLOCK],
            '/admin/theme/builder/link/compose' => ['kind' => 'category', 'id' => 1],
            '/admin/theme/builder/preview/start' => ['version_id' => self::DRAFT_VERSION],
            '/admin/theme/builder/preview/link' => ['version_id' => self::DRAFT_VERSION],
            '/admin/theme/builder/media/delete' => ['id' => 1],
        ];
    }

    public function test_an_employee_whose_role_does_not_hold_the_theme_module_is_turned_away_from_every_builder_mutation(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITHOUT_IT);

        foreach ($this->everyBuilderMutationOfTheDraft() as $url => $payload) {
            $this->post($url, $payload)
                ->assertRedirect(route('admin.dashboard.index'))
                ->assertSessionMissing('theme_preview');
        }

        $this->assertSame(1, DB::table('theme_sections')->where('theme_version_id', self::DRAFT_VERSION)->count(), 'a section was added or removed');
        $this->assertSame(1, DB::table('theme_blocks')->where('theme_section_id', self::DRAFT_SECTION)->count(), 'a block was added or removed');
        $this->assertTrue((bool) DB::table('theme_sections')->where('id', self::DRAFT_SECTION)->value('is_visible'), 'the section was hidden by an employee without the module');
    }

    /** The same seventeen requests by an employee who holds the module: none is redirected, so the 302s above are the middleware's. */
    public function test_an_employee_whose_role_holds_the_theme_module_reaches_every_builder_mutation(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_THE_THEME_MODULE);

        foreach ($this->everyBuilderMutationOfTheDraft() as $url => $payload) {
            $answer = $this->post($url, $payload);

            if ($answer->getStatusCode() === 302) {
                // `preview/start` answers a redirect of its own, back to the builder. What says the module gate did not fire is WHERE to.
                $this->assertNotSame(route('admin.dashboard.index'), $answer->headers->get('Location'), $url . ' was turned away from an employee who holds the module');
                continue;
            }

            $this->assertNotSame(302, $answer->getStatusCode(), $url);
        }
    }

    public function test_a_section_of_a_published_version_cannot_be_updated_toggled_duplicated_or_deleted(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_THE_THEME_MODULE);

        foreach ([
            '/admin/theme/builder/section/update' => ['section_id' => self::PUBLISHED_SECTION, 'settings' => ['heading' => 'A heading the published version must not take']],
            '/admin/theme/builder/section/toggle' => ['section_id' => self::PUBLISHED_SECTION, 'visible' => false],
            '/admin/theme/builder/section/duplicate' => ['section_id' => self::PUBLISHED_SECTION],
            '/admin/theme/builder/section/delete' => ['section_id' => self::PUBLISHED_SECTION],
            '/admin/theme/builder/section/reorder' => ['version_id' => self::PUBLISHED_VERSION, 'page' => 'home', 'order' => [self::PUBLISHED_SECTION]],
        ] as $url => $payload) {
            $this->post($url, $payload)
                ->assertStatus(422)
                ->assertJsonPath('status', 'error')
                ->assertJsonPath('message', self::REFUSED_BECAUSE_PUBLISHED);
        }

        $published = DB::table('theme_sections')->where('id', self::PUBLISHED_SECTION)->first();
        $this->assertSame('{}', $published->settings, 'the published section took the settings');
        $this->assertTrue((bool) $published->is_visible, 'the published section was hidden');
        $this->assertSame(1, DB::table('theme_sections')->where('theme_version_id', self::PUBLISHED_VERSION)->count(), 'the published version gained or lost a section');
    }

    public function test_a_block_of_a_published_version_cannot_be_added_updated_toggled_duplicated_or_deleted(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_THE_THEME_MODULE);

        foreach ([
            '/admin/theme/builder/block/add' => ['section_id' => self::PUBLISHED_SECTION, 'type' => 'text'],
            '/admin/theme/builder/block/update' => ['block_id' => self::PUBLISHED_BLOCK, 'settings' => ['text' => 'Text the published version must not take']],
            '/admin/theme/builder/block/toggle' => ['block_id' => self::PUBLISHED_BLOCK, 'visible' => false],
            '/admin/theme/builder/block/duplicate' => ['block_id' => self::PUBLISHED_BLOCK],
            '/admin/theme/builder/block/delete' => ['block_id' => self::PUBLISHED_BLOCK],
        ] as $url => $payload) {
            // Each block handler words its own refusal ("could not be added", "could not be duplicated"), so what is asserted here is
            // the refusal itself; what the published rows below say is that nothing was written.
            $this->post($url, $payload)->assertStatus(422)->assertJsonPath('status', 'error');
        }

        $block = DB::table('theme_blocks')->where('id', self::PUBLISHED_BLOCK)->first();
        $this->assertSame('{}', $block->settings, 'the published block took the settings');
        $this->assertTrue((bool) $block->is_visible, 'the published block was hidden');
        $this->assertSame(1, DB::table('theme_blocks')->where('theme_section_id', self::PUBLISHED_SECTION)->count(), 'the published section gained or lost a block');
    }

    /** The other side of the same request: the draft takes the change, so the refusal above is the draft check and not a broken screen. */
    public function test_the_same_change_is_taken_by_the_draft(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_THE_THEME_MODULE);

        $this->post('/admin/theme/builder/section/toggle', ['section_id' => self::DRAFT_SECTION, 'visible' => false])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFalse((bool) DB::table('theme_sections')->where('id', self::DRAFT_SECTION)->value('is_visible'), 'the draft did not take the change');
    }

    public function test_the_edit_capability_is_held_by_a_role_with_the_module_and_by_nobody_signed_out(): void
    {
        $permissions = app(ThemePermissionService::class);

        $this->assertFalse($permissions->canEdit(), 'a request with no signed-in employee may edit');

        $this->signInAsStaff(adminId: self::EMPLOYEE_WITHOUT_IT);
        $this->assertFalse($permissions->canEdit(), 'a role without the theme module holds the edit capability');

        auth('admin')->logout();
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_THE_THEME_MODULE);
        $this->assertTrue($permissions->canEdit(), 'a role with the theme module does not hold the edit capability');
        $this->assertFalse($permissions->canPublish(), 'publishing came with the module, which it must never do');
    }

    /**
     * The equivalence that makes the coarse module gate the edit permission today, and the reason the handlers do not ask again.
     *
     * A role granted the module plus `theme_view` and NOT `theme_edit` still holds `theme_edit`, by the backward-compatibility branch of
     * `can()`. The day that stops being true -- the day a role can hold the module and be denied the edit -- this test goes red, and the
     * thirteen mutation handlers need the explicit `canEdit()` call that only `deleteMedia` and `previewLink` make today.
     */
    public function test_no_role_that_passes_the_module_gate_is_denied_the_edit_capability(): void
    {
        DB::table('admin_roles')->where('id', self::ROLE_WITH_THE_THEME_MODULE)
            ->update(['module_access' => json_encode(['themes_and_addons', ThemePermissionService::VIEW])]);
        $this->signInAsStaff(adminId: self::EMPLOYEE_WITH_THE_THEME_MODULE);

        $this->assertTrue(
            app(ThemePermissionService::class)->canEdit(),
            'a role can now hold the theme module and be denied the edit capability. The route gate no longer stands for the edit '
            . 'permission, so every builder mutation handler needs an explicit canEdit() call of its own.',
        );
    }
}

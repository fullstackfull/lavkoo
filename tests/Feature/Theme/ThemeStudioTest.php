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
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\LocalisedSettings;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeDelivery;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\ThemePortabilityService;
use App\Services\Theme\ViewerContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Theme Studio through its real routes: the look of a draft is saved, refused, taken back and copied by whoever may work on the themes of that market, and
 * nothing it does reaches what customers are served until somebody publishes.
 *
 * The employee works with the themes of Saudi Arabia and the Emirates and holds the orders of Kuwait.
 */
class ThemeStudioTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const EMPLOYEE = 90;

    private const THEMES = 91;

    private const ORDERS = 4;

    /** @var array<string, ThemeVersion> */
    private array $published = [];

    /** @var array<string, ThemeVersion> */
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

        foreach (['SA' => null, 'AE' => 'AE', 'KW' => 'KW'] as $storefront => $country) {
            $theme = $this->giveTheme(name: "Theme of {$storefront}", country: $country, active: true);
            $this->published[$storefront] = $this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 40);
            $this->drafts[$storefront] = app(ThemeManager::class)->createDraftFrom($this->published[$storefront]);
        }

        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['themes_and_addons', ThemePermissionService::PUBLISH, 'orders']);
        $this->insertStaffRole(id: self::THEMES, modules: ['themes_and_addons', ThemePermissionService::PUBLISH]);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::THEMES);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'AE', roleId: self::THEMES);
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

    public function test_a_look_is_saved_on_the_draft_and_the_published_theme_stays_as_it_was(): void
    {
        $before = $this->published['SA']->fresh()->getRawOriginal();

        $this->saveLook('SA', ['engine' => 'signature', 'preset' => 'forest', 'glass' => ['blur' => 9]])
            ->assertOk()
            ->assertJsonPath('look.web.preset', 'forest')
            ->assertJsonPath('look.web.glass.blur', 9)
            ->assertJsonPath('look.own.glass', ['blur' => 9])
            ->assertJsonPath('history', ['undo' => 1, 'redo' => 0]);

        $this->assertLook(['engine' => 'signature', 'preset' => 'forest', 'glass' => ['blur' => 9]], $this->drafts['SA']);
        $this->assertSame($before, $this->published['SA']->fresh()->getRawOriginal());
        $this->assertArrayNotHasKey('experience', app(ThemeManager::class)->resolveSettings($this->published['SA']->fresh()));
    }

    public function test_a_value_the_contract_does_not_know_is_refused_by_name_and_nothing_is_saved(): void
    {
        $this->saveLook('SA', [
            'engine' => 'signature', 'preset' => 'mine', 'custom_css' => 'body{}',
            'light' => ['primary' => '#000;}body{x:y'], 'glass' => ['blur' => 9000], 'app' => ['motion' => ['level' => '<script>']],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('refused', ['preset', 'custom_css', 'light.primary', 'glass.blur', 'app.motion.level']);

        $this->assertSame([], $this->lookOf($this->drafts['SA']));
    }

    public function test_a_published_version_and_another_markets_theme_are_not_repainted(): void
    {
        $look = ['engine' => 'signature', 'preset' => 'forest'];

        $this->postJson('/admin/theme/studio/look', ['version_id' => $this->published['SA']->id, 'look' => $look])->assertUnprocessable();
        foreach (['look', 'undo', 'redo', 'sections/copy'] as $action) {
            $this->postJson("/admin/theme/studio/{$action}", ['version_id' => $this->drafts['KW']->id, 'look' => $look, 'market' => 'SA', 'sections' => [1]])->assertNotFound();
        }

        $this->assertSame([], $this->lookOf($this->published['SA']));
        $this->assertSame([], $this->lookOf($this->drafts['KW']));
        $this->saveLook('AE', $look)->assertOk();
        $this->assertSame([], $this->lookOf($this->drafts['SA']), 'the look of the Emirates reached the draft of Saudi Arabia');
    }

    public function test_whoever_may_not_manage_the_styles_changes_none(): void
    {
        $this->partialMock(ThemePermissionService::class)->shouldReceive('canManageStyles')->andReturnFalse()->shouldReceive('mayWorkOnTheThemeOf')->andReturnTrue();

        $this->saveLook('SA', ['engine' => 'signature'])->assertUnprocessable();
        $this->goBackOrForth('undo', 'SA')->assertUnprocessable();

        $this->assertSame([], $this->lookOf($this->drafts['SA']));
    }

    public function test_going_back_and_forth_restores_the_look_and_the_sections_row_for_row(): void
    {
        $draft = $this->drafts['SA'];
        $section = $draft->sections()->firstOrFail();
        $rows = fn (): array => ThemeSection::query()->where('theme_version_id', $draft->id)->orderBy('id')->get()->map->getRawOriginal()->all();
        $untouched = $rows();

        $this->saveLook('SA', ['engine' => 'signature', 'preset' => 'forest'])->assertOk();
        $this->postJson('/admin/theme/builder/section/add', ['storefront' => 'SA', 'version_id' => $draft->id, 'page' => 'home', 'type' => 'hero_banner'])->assertOk();
        $this->postJson('/admin/theme/builder/section/delete', ['storefront' => 'SA', 'section_id' => $section->id])->assertOk();
        $this->assertNull(ThemeSection::query()->find($section->id));

        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', true)->assertJsonPath('history', ['undo' => 2, 'redo' => 1]);
        $this->assertNotNull(ThemeSection::query()->find($section->id), 'the section came back under another id');
        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', true);
        $this->assertSame($untouched, $rows());
        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', false)->assertJsonPath('look.engine', 'classic');
        $this->goBackOrForth('undo', 'SA')->assertUnprocessable();

        $this->goBackOrForth('redo', 'SA')->assertOk()->assertJsonPath('look.web.preset', 'forest');
        $this->saveLook('SA', ['engine' => 'signature', 'preset' => 'pure_ivory'])->assertOk()->assertJsonPath('history.redo', 0);
        $this->assertSame(40, $this->published['SA']->fresh()->sections()->firstOrFail()->settings['height'], 'the published theme lost its section');
    }

    public function test_a_change_to_another_value_is_a_step_of_its_own_and_one_drag_is_a_single_step(): void
    {
        foreach ([10, 12, 15] as $blur) {
            $this->saveLook('SA', ['engine' => 'signature', 'glass' => ['blur' => $blur]], part: 'web.glass.blur')->assertOk();
        }
        $this->saveLook('SA', ['engine' => 'signature', 'glass' => ['blur' => 15, 'opacity' => 80]], part: 'web.glass.opacity')->assertOk()->assertJsonPath('history.undo', 2);

        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('look.own.glass', ['blur' => 15]);
    }

    public function test_sections_go_to_the_draft_of_a_market_the_employee_reaches_and_to_no_other(): void
    {
        $hero = ThemeSection::query()->create(['theme_version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => 'hero_banner', 'sort_order' => 2, 'settings' => ['height' => 420]]);
        ThemeBlock::query()->create(['theme_section_id' => $hero->id, 'type' => 'slide', 'sort_order' => 1, 'is_visible' => true, 'settings' => ['title' => 'Ivory']]);
        $copy = fn (string $market) => $this->postJson('/admin/theme/studio/sections/copy', ['version_id' => $this->drafts['SA']->id, 'sections' => [$hero->id], 'market' => $market]);

        $copy('KW')->assertUnprocessable();
        $copy('AE')->assertOk();

        $copied = ThemeSection::query()->where('type', 'hero_banner')->where('id', '!=', $hero->id)->get();
        $this->assertSame([$this->drafts['AE']->id], $copied->pluck('theme_version_id')->all());
        $this->assertSame([420, 'Ivory'], [$copied[0]->settings['height'], $copied[0]->blocks()->firstOrFail()->settings['title']]);
        $this->assertSame(1, $this->published['AE']->fresh()->sections()->count());
    }

    public function test_a_market_inherits_the_look_of_the_brand_and_may_go_its_own_way(): void
    {
        $this->publishLook('SA', ['engine' => 'signature', 'preset' => 'signature_glass', 'light' => ['accent' => '#A07040']]);
        $themes = app(ThemeManager::class);

        $inherited = $themes->resolveSettings($this->drafts['AE']->fresh());
        $this->assertSame(['signature_glass', '#A07040'], [$inherited['experience']['preset'], $inherited['experience']['light']['accent']]);

        $this->saveLook('AE', ['preset' => 'soft_beauty'])->assertOk()->assertJsonPath('look.inherits', false);
        $this->assertSame('soft_beauty', $themes->resolveSettings($this->drafts['AE']->fresh())['experience']['preset']);
        $this->assertSame('signature_glass', $themes->resolveSettings($this->published['SA']->fresh())['experience']['preset']);

        $this->saveLook('AE', ['engine' => 'classic'])->assertOk();
        $this->assertArrayNotHasKey('experience', $themes->resolveSettings($this->drafts['AE']->fresh()));
    }

    /** The row says which market a theme belongs to, so a new default market takes neither the themes nor the looks of the others with it. */
    public function test_a_new_default_market_leaves_every_theme_with_its_own_market(): void
    {
        Theme::query()->whereNull('storefront_country')->update(['storefront_country' => 'SA']);
        foreach (['SA' => 'signature_glass', 'AE' => 'forest', 'KW' => 'pure_ivory'] as $market => $preset) {
            $this->publishLook($market, ['engine' => 'signature', 'preset' => $preset]);
        }
        $owned = Theme::query()->orderBy('id')->pluck('storefront_country', 'name')->all();

        config(['gcc.storefronts.default' => 'AE']);
        $this->forgetWhatTheThemeResolverLearnt();

        $this->assertSame($owned, Theme::query()->orderBy('id')->pluck('storefront_country', 'name')->all());
        foreach (['SA' => 'signature_glass', 'AE' => 'forest', 'KW' => 'pure_ivory'] as $market => $preset) {
            $this->assertSame($preset, app(ThemeManager::class)->resolveSettings($this->published[$market]->fresh())['experience']['preset'], $market);
        }
    }

    public function test_text_nobody_can_read_stops_publishing_and_the_studio_says_so_first(): void
    {
        $this->saveLook('SA', ['engine' => 'signature', 'light' => ['text' => '#F7F4EA']])->assertOk()->assertJsonPath('look.contrast.0.mode', 'light');

        $this->assertFalse(app(PublishValidator::class)->passes($this->drafts['SA']->fresh()));

        $this->saveLook('SA', ['engine' => 'signature'])->assertOk()->assertJsonPath('look.contrast', []);
        $this->assertTrue(app(PublishValidator::class)->passes($this->drafts['SA']->fresh()));
    }

    /** What an installed app reads keeps its place and its types; the look is one more key, and without it the answer is the one of before. */
    public function test_an_app_from_before_the_look_finds_everything_where_it_was(): void
    {
        $viewer = new ViewerContext(platform: ViewerContext::PLATFORM_APP);
        $delivery = app(ThemeDelivery::class);
        $classic = $delivery->previewPayload($this->drafts['SA'], 'home', $viewer)['tokens'];
        $this->assertArrayNotHasKey('experience', $classic);

        $this->saveLook('SA', ['engine' => 'signature', 'preset' => 'signature_glass'])->assertOk();
        $signature = $delivery->previewPayload($this->drafts['SA']->fresh(), 'home', $viewer)['tokens'];

        $shape = static fn (array $tokens): array => array_map(static fn (mixed $group): mixed => is_array($group) ? collect($group)->keys()->sort()->values()->all() : gettype($group), $tokens);
        $this->assertSame($shape($classic), $shape(array_diff_key($signature, ['experience' => true])));
        $this->assertSame('#053522', strtoupper($signature['colors']['primary']));
        $this->assertSame('elegant', $signature['experience']['motion']['level']);
        $this->assertArrayNotHasKey('columns_desktop', $signature['experience']['layout']);
    }

    public function test_the_look_travels_with_an_exported_theme_and_a_foreign_file_brings_only_what_the_contract_knows(): void
    {
        $portability = app(ThemePortabilityService::class);
        $this->saveLook('SA', ['engine' => 'signature', 'preset' => 'forest', 'glass' => ['blur' => 9]])->assertOk();

        $file = json_decode((string) json_encode($portability->export(version: $this->drafts['SA']->fresh())), true);
        $file['settings']['experience']['glass']['opacity'] = 'url(x)';
        $file['settings']['experience']['script'] = 'alert(1)';
        $portability->import(payload: $file, adminId: self::EMPLOYEE);

        $this->assertLook(['engine' => 'signature', 'preset' => 'forest', 'glass' => ['blur' => 9]], ThemeVersion::query()->latest('id')->firstOrFail());
    }

    /** The website keeps the visitor's language under the shop's own code, which Laravel's locale is not: `sa` is read there as `ar`. */
    public function test_a_text_written_per_language_reaches_the_visitor_who_reads_that_language(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => false],
            ['id' => 2, 'name' => 'arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => true],
        ])]);
        Cache::flush();
        LocalisedSettings::forget();
        ThemeSection::query()->create([
            'theme_version_id' => $this->published['SA']->id, 'page' => 'home', 'type' => 'category_grid', 'sort_order' => 9,
            'settings' => ['title' => 'Base', 'title_en' => 'For English', 'title_sa' => 'For Arabic'],
        ]);

        foreach (['sa' => 'For Arabic', 'en' => 'For English'] as $language => $expected) {
            session(['local' => $language]);
            app()->setLocale('ar');
            $drawn = collect(app(StorefrontThemeRenderer::class)->sectionsFor('home'))->firstWhere('type', 'category_grid');

            $this->assertSame($expected, $drawn['settings']['title']);
            $this->assertArrayNotHasKey('title_en', $drawn['settings']);
        }
    }

    public function test_the_older_settings_form_takes_neither_the_look_nor_the_classic_colours_beneath_it(): void
    {
        $this->drafts['SA']->update(['settings' => ['colors' => ['primary' => '#123456']]]);
        $this->saveLook('SA', ['engine' => 'signature', 'preset' => 'forest'])->assertOk();

        $this->assertSame('#123456', app(ThemeManager::class)->settingsWithoutTheLook($this->drafts['SA']->fresh())['colors']['primary']);
        $this->post('/admin/theme/settings/update', ['version_id' => $this->drafts['SA']->id, 'settings' => ['branding' => ['logo' => 'new.png'], 'colors' => ['primary' => '#000000']]])->assertRedirect();

        $settings = $this->drafts['SA']->fresh()->settings;
        $this->assertSame(['new.png', '#123456'], [$settings['branding']['logo'], $settings['colors']['primary']]);
        $this->assertSame(['engine' => 'signature', 'preset' => 'forest'], $settings['experience']);

        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('look.web.preset', 'forest');
        $this->assertArrayNotHasKey('branding', $this->drafts['SA']->fresh()->settings, 'a step of the settings form was not kept, so undo takes it together with something else');
    }

    public function test_a_market_live_in_colours_of_its_own_is_not_repainted_by_the_look_of_another(): void
    {
        $this->published['AE']->update(['settings' => ['colors' => ['primary' => '#AA0000']]]);
        $this->drafts['AE']->update(['settings' => ['colors' => ['primary' => '#AA0000']]]);
        $this->publishLook('SA', ['engine' => 'signature', 'preset' => 'forest']);
        $themes = app(ThemeManager::class);

        $live = $themes->resolveSettings($this->published['AE']->fresh());
        $this->assertSame('#AA0000', $live['colors']['primary']);
        $this->assertArrayNotHasKey('experience', $live);
        $this->assertSame('forest', $themes->resolveSettings($this->published['KW']->fresh())['experience']['preset'], 'a market that chose nothing no longer follows the brand');

        $this->saveLook('AE', ['engine' => 'signature'])->assertOk()->assertJsonPath('look.web.preset', 'forest')->assertJsonPath('look.to_inherit', ['engine' => 'signature']);
        $this->saveLook('AE', [])->assertOk()->assertJsonPath('look.engine', 'classic');
    }

    public function test_a_copied_section_is_shown_when_and_to_whom_the_first_one_was_and_the_copy_can_be_undone(): void
    {
        $hero = ThemeSection::query()->create([
            'theme_version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => 'hero_banner', 'sort_order' => 2, 'settings' => ['height' => 420],
            'starts_at' => '2027-02-08 00:00:00', 'ends_at' => '2027-03-09 00:00:00', 'platforms' => ['app'],
        ]);

        $this->postJson('/admin/theme/studio/sections/copy', ['version_id' => $this->drafts['SA']->id, 'sections' => [$hero->id], 'market' => 'AE'])->assertOk();

        $copy = ThemeSection::query()->where('theme_version_id', $this->drafts['AE']->id)->where('type', 'hero_banner')->firstOrFail();
        $this->assertSame([$hero->fresh()->getRawOriginal('starts_at'), $hero->fresh()->getRawOriginal('ends_at'), ['app']], [$copy->getRawOriginal('starts_at'), $copy->getRawOriginal('ends_at'), $copy->platforms]);
        $this->assertNotSame($hero->fresh()->uuid, $copy->uuid);

        $this->goBackOrForth('undo', 'AE')->assertOk()->assertJsonPath('sections_changed', true);
        $this->assertNull(ThemeSection::query()->find($copy->id));
    }

    public function test_what_a_market_changed_of_the_brand_survives_an_export(): void
    {
        $this->publishLook('SA', ['engine' => 'signature', 'preset' => 'forest']);
        $this->saveLook('AE', ['light' => ['highlight' => '#112233']])->assertOk();
        $portability = app(ThemePortabilityService::class);

        $portability->import(payload: json_decode((string) json_encode($portability->export(version: $this->drafts['AE']->fresh())), true), adminId: self::EMPLOYEE);

        $this->assertSame(['light' => ['highlight' => '#112233']], $this->lookOf(ThemeVersion::query()->latest('id')->firstOrFail()));
    }

    public function test_a_refused_change_is_no_step_and_two_additions_are_two(): void
    {
        $add = fn () => $this->postJson('/admin/theme/builder/section/add', ['storefront' => 'SA', 'version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => 'spacer'])->assertOk();
        $add();
        $add();
        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('history', ['undo' => 1, 'redo' => 1]);

        $this->saveLook('SA', ['glass' => ['blur' => 9000]])->assertUnprocessable();

        $this->goBackOrForth('redo', 'SA')->assertOk()->assertJsonPath('history', ['undo' => 2, 'redo' => 0]);
    }

    private function saveLook(string $market, array $look, string $part = ''): TestResponse
    {
        return $this->postJson('/admin/theme/studio/look', ['version_id' => $this->drafts[$market]->id, 'look' => $look, 'part' => $part]);
    }

    private function goBackOrForth(string $way, string $market): TestResponse
    {
        return $this->postJson("/admin/theme/studio/{$way}", ['version_id' => $this->drafts[$market]->id]);
    }

    private function publishLook(string $market, array $look): void
    {
        $this->published[$market]->update(['settings' => ['experience' => $look]]);
        $this->forgetWhatTheThemeResolverLearnt();
    }

    /** @return array<string, mixed> */
    /** MySQL keeps a JSON object in its own key order, so the look is compared by the names of its keys and the kind of its values. */
    private function assertLook(array $expected, ThemeVersion $version): void
    {
        $this->assertJsonStringEqualsJsonString((string) json_encode($expected), (string) json_encode($this->lookOf($version)));
    }

    private function lookOf(ThemeVersion $version): array
    {
        return $version->fresh()->settings['experience'] ?? [];
    }
}

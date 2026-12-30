<?php

namespace Tests\Feature\Theme;

use App\Http\Controllers\Admin\Settings\ThemeBuilderController;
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
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\LocalisedSettings;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeCopyToMarket;
use App\Services\Theme\ThemeDelivery;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\ThemePortabilityService;
use App\Services\Theme\ViewerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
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

        $this->saveLook('SA', ['glass' => ['blur' => 9]])
            ->assertOk()
            ->assertJsonPath('look.web.preset', 'signature_glass')
            ->assertJsonPath('look.web.glass.blur', 9)
            ->assertJsonPath('look.own', ['glass' => ['blur' => 9]])
            ->assertJsonPath('history', ['undo' => 1, 'redo' => 0]);

        $this->assertLook(['glass' => ['blur' => 9]], $this->drafts['SA']);
        $this->assertSame($before, $this->published['SA']->fresh()->getRawOriginal());
    }

    public function test_the_first_opening_of_a_theme_shows_the_page_that_was_asked_for(): void
    {
        DB::table('experience_pages')->delete();
        $request = Request::create(uri: '/admin/theme/builder', parameters: ['version' => $this->drafts['SA']->id, 'page' => 'header']);
        $request->setLaravelSession($this->app['session.store']);

        $this->assertSame('header', app(ThemeBuilderController::class)->index(request: $request)->getData()['page']);
    }

    public function test_a_value_the_contract_does_not_know_is_refused_by_name_and_nothing_is_saved(): void
    {
        $this->saveLook('SA', [
            'engine' => 'classic', 'preset' => '../forest', 'custom_css' => 'body{}',
            'light' => ['primary' => '#000;}body{x:y'], 'glass' => ['blur' => 9000], 'app' => ['motion' => ['level' => '<script>']],
        ])
            ->assertUnprocessable()
            ->assertJsonPath('refused', ['preset', 'engine', 'custom_css', 'light.primary', 'glass.blur', 'app.motion.level']);

        $this->assertSame([], $this->lookOf($this->drafts['SA']));
    }

    public function test_a_published_version_and_another_markets_theme_are_not_repainted(): void
    {
        $look = ['glass' => ['blur' => 9]];

        $this->postJson('/admin/theme/studio/look', ['version_id' => $this->published['SA']->id, 'look' => $look])->assertUnprocessable();
        foreach (['look', 'undo', 'redo', 'sections/copy'] as $action) {
            $this->postJson("/admin/theme/studio/{$action}", ['version_id' => $this->drafts['KW']->id, 'look' => $look, 'market' => 'SA', 'sections' => [1]])->assertNotFound();
        }

        $this->assertSame([], $this->lookOf($this->published['SA']));
        $this->assertSame([], $this->lookOf($this->drafts['KW']));
        $this->saveLook('AE', $look)->assertOk();
        $this->assertSame([], $this->lookOf($this->drafts['SA']), 'the look of the Emirates reached the draft of Saudi Arabia');
    }

    public function test_what_fits_a_picture_follows_the_settings_the_form_holds_and_not_those_that_are_saved(): void
    {
        $asked = fn (array $more = [], string $market = 'SA') => $this->postJson('/admin/theme/studio/pictures', $more + ['version_id' => $this->drafts[$market]->id, 'type' => 'hero_banner', 'block_type' => 'slide', 'section' => [], 'block' => []]);

        $guides = $asked()->assertOk()->json('guides');
        $this->assertSame(['image', 'image_mobile', 'image_app', 'image_2', 'image_3'], array_keys($guides));
        $this->assertStringContainsString('1920 × 630', $guides['image']);
        $this->assertStringContainsString('1920 × 900', $asked(['section' => ['height' => 600]])->json('guides.image'));
        $this->assertStringContainsString('1040 × 976', $asked(['section' => ['height' => 600, 'hero_style' => 'split']])->json('guides.image'));
        $this->assertStringNotContainsString('<script', $guides['image']);

        $this->saveLook('SA', ['layout' => ['container_width' => 1400]])->assertOk();
        $this->assertStringContainsString('1920 × 576', $asked()->json('guides.image'));

        $asked(['type' => 'no_such_part'])->assertUnprocessable();
        $asked(['block_type' => 'question'])->assertUnprocessable();
        $asked(market: 'KW')->assertNotFound();
    }

    public function test_whoever_may_not_manage_the_styles_changes_none(): void
    {
        $this->partialMock(ThemePermissionService::class)->shouldReceive('canManageStyles')->andReturnFalse()->shouldReceive('mayWorkOnTheThemeOf')->andReturnTrue();

        $this->saveLook('SA', ['glass' => ['blur' => 9]])->assertUnprocessable();
        $this->goBackOrForth('undo', 'SA')->assertUnprocessable();

        $this->assertSame([], $this->lookOf($this->drafts['SA']));
    }

    public function test_going_back_and_forth_restores_the_look_and_the_sections_row_for_row(): void
    {
        $draft = $this->drafts['SA'];
        $section = $draft->sections()->firstOrFail();
        $rows = fn (): array => ThemeSection::query()->where('theme_version_id', $draft->id)->orderBy('id')->get()->map->getRawOriginal()->all();
        $untouched = $rows();

        $this->saveLook('SA', ['glass' => ['blur' => 9]])->assertOk();
        $this->postJson('/admin/theme/builder/section/add', ['storefront' => 'SA', 'version_id' => $draft->id, 'page' => 'home', 'type' => 'hero_banner'])->assertOk();
        $this->postJson('/admin/theme/builder/section/delete', ['storefront' => 'SA', 'section_id' => $section->id])->assertOk();
        $this->assertNull(ThemeSection::query()->find($section->id));

        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', true)->assertJsonPath('history', ['undo' => 2, 'redo' => 1]);
        $this->assertNotNull(ThemeSection::query()->find($section->id), 'the section came back under another id');
        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', true);
        $this->assertSame($untouched, $rows());
        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', false)->assertJsonPath('look.own', []);
        $this->goBackOrForth('undo', 'SA')->assertUnprocessable();

        $this->goBackOrForth('redo', 'SA')->assertOk()->assertJsonPath('look.web.glass.blur', 9);
        $this->saveLook('SA', ['glass' => ['blur' => 12]])->assertOk()->assertJsonPath('history.redo', 0);
        $this->assertSame(40, $this->published['SA']->fresh()->sections()->firstOrFail()->settings['height'], 'the published theme lost its section');
    }

    public function test_a_change_to_another_value_is_a_step_of_its_own_and_one_drag_is_a_single_step(): void
    {
        foreach ([10, 12, 15] as $blur) {
            $this->saveLook('SA', ['glass' => ['blur' => $blur]], part: 'web.glass.blur')->assertOk();
        }
        $this->saveLook('SA', ['glass' => ['blur' => 15, 'opacity' => 80]], part: 'web.glass.opacity')->assertOk()->assertJsonPath('history.undo', 2);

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
        $this->publishLook('SA', ['light' => ['accent' => '#A07040'], 'glass' => ['blur' => 9]]);
        $themes = app(ThemeManager::class);

        $inherited = $themes->resolveSettings($this->drafts['AE']->fresh());
        $this->assertSame(['#A07040', 9], [$inherited['experience']['light']['accent'], $inherited['experience']['glass']['blur']]);

        $this->saveLook('AE', ['light' => ['accent' => '#112233']])->assertOk()->assertJsonPath('look.inherits', true)->assertJsonPath('look.web.glass.blur', 9);
        $this->assertSame('#112233', $themes->resolveSettings($this->drafts['AE']->fresh())['experience']['light']['accent']);
        $this->assertSame('#A07040', $themes->resolveSettings($this->published['SA']->fresh())['experience']['light']['accent']);

        $this->saveLook('AE', [])->assertOk();
        $this->assertSame('#A07040', $themes->resolveSettings($this->drafts['AE']->fresh())['experience']['light']['accent']);
    }

    /** The row says which market a theme belongs to, so a new default market takes neither the themes nor the looks of the others with it. */
    public function test_a_new_default_market_leaves_every_theme_with_its_own_market(): void
    {
        Theme::query()->whereNull('storefront_country')->update(['storefront_country' => 'SA']);
        foreach (['SA' => '#A07040', 'AE' => '#112233', 'KW' => '#445566'] as $market => $accent) {
            $this->publishLook($market, ['light' => ['accent' => $accent]]);
        }
        $owned = Theme::query()->orderBy('id')->pluck('storefront_country', 'name')->all();

        config(['gcc.storefronts.default' => 'AE']);
        $this->forgetWhatTheThemeResolverLearnt();

        $this->assertSame($owned, Theme::query()->orderBy('id')->pluck('storefront_country', 'name')->all());
        foreach (['SA' => '#A07040', 'AE' => '#112233', 'KW' => '#445566'] as $market => $accent) {
            $this->assertSame($accent, app(ThemeManager::class)->resolveSettings($this->published[$market]->fresh())['experience']['light']['accent'], $market);
        }
    }

    public function test_text_nobody_can_read_stops_publishing_and_the_studio_says_so_first(): void
    {
        $this->saveLook('SA', ['light' => ['text' => '#F7F4EA']])->assertOk()->assertJsonPath('look.contrast.0.mode', 'light');

        $this->assertFalse(app(PublishValidator::class)->passes($this->drafts['SA']->fresh()));

        $this->saveLook('SA', [])->assertOk()->assertJsonPath('look.contrast', []);
        $this->assertTrue(app(PublishValidator::class)->passes($this->drafts['SA']->fresh()));
    }

    /** The basket takes the discount of a set off the shop's own products only, so a set with a seller's product in it is not cheaper by the whole of it. */
    public function test_a_set_that_leaves_the_price_of_a_seller_as_it_is_says_so_before_publishing_and_stops_nothing(): void
    {
        $this->buildStaffPromotionTables();
        DB::table('sellers')->insert(['id' => 7, 'status' => 'approved']);
        DB::table('products')->insert(array_map(static fn (array $product): array => $product + ['unit_price' => 10], [
            ['id' => 701, 'name' => 'Own', 'added_by' => 'admin', 'user_id' => 1], ['id' => 702, 'name' => 'Own too', 'added_by' => 'admin', 'user_id' => 1], ['id' => 703, 'name' => 'Of a seller', 'added_by' => 'seller', 'user_id' => 7],
        ]));
        $draft = $this->drafts['SA'];
        $set = ThemeSection::create(['theme_version_id' => $draft->id, 'type' => 'bundle', 'page' => 'home', 'sort_order' => 99, 'is_visible' => true, 'settings' => ['product_ids' => '701,703', 'discount' => 15]]);
        $warned = fn (): bool => in_array('the_products_of_sellers_in_this_set_keep_their_own_price', array_column(app(PublishValidator::class)->inspect($draft->fresh())['warnings'], 'reason_key'), true);

        $this->assertTrue($warned());
        $this->assertTrue(app(PublishValidator::class)->passes($draft->fresh()));
        $set->update(['settings' => ['product_ids' => '701,703', 'discount' => 0]]);
        $this->assertFalse($warned());
        $set->update(['settings' => ['product_ids' => '701,702', 'discount' => 15]]);
        $this->assertFalse($warned());
    }

    /** What an installed app reads keeps its place and its types; the look is one more key. */
    public function test_an_app_from_before_the_look_finds_everything_where_it_was(): void
    {
        $viewer = new ViewerContext(platform: ViewerContext::PLATFORM_APP);
        $delivery = app(ThemeDelivery::class);
        $signature = $delivery->previewPayload($this->drafts['SA'], 'home', $viewer)['tokens'];

        $shape = static fn (array $tokens): array => array_map(static fn (array $group): array => array_map(get_debug_type(...), collect($group)->sortKeys()->all()), $tokens);
        $before = array_intersect_key(app(ThemeManager::class)->defaultSettings(), ['colors' => true, 'typography' => true, 'layout' => true]);
        $this->assertSame($shape($before), $shape(array_intersect_key($signature, $before)));
        $this->assertSame('#053522', strtoupper($signature['colors']['primary']));
        $this->assertSame('elegant', $signature['experience']['motion']['level']);
        $this->assertArrayNotHasKey('columns_desktop', $signature['experience']['layout']);
    }

    /** The page of the logos shows the site in small. It wore the two colours of that page, which the look of the site goes before, so a shop saw colours no customer sees. */
    public function test_the_shop_in_small_wears_the_look_customers_see(): void
    {
        $inSmall = static fn (): string => view('admin-views.business-settings.partials._face', ['businessSetting' => ['primary_color' => '#1b7fed', 'secondary_color' => '#000000']])->render();

        $this->publishLook('SA', ['light' => ['primary' => '#5A2036', 'accent' => '#A07040']]);
        $this->assertStringContainsString('data-k-face="look" style="--k-one: #5A2036; --k-two: #A07040"', $inSmall());

        Schema::drop('theme_versions');
        $this->forgetWhatTheThemeResolverLearnt();
        $this->assertStringContainsString('data-k-face="colours" style="--k-one: #1b7fed; --k-two: #000000"', $inSmall());
    }

    /** The site is drawn from these where its theme cannot be read, and an address left from an older shop drew it in that shop's violet. */
    public function test_where_no_theme_can_be_read_the_site_keeps_the_colours_of_its_own_look(): void
    {
        $look = ExperienceContract::defaults();
        $colours = app(ThemeManager::class)->defaultSettings()['colors'];

        $this->assertSame(
            [$look['light']['primary'], $look['light']['accent'], $look['light']['highlight'], $look['light']['background'], $look['light']['text']],
            [$colours['primary'], $colours['secondary'], $colours['accent'], $colours['background'], $colours['text']],
        );
    }

    public function test_the_example_of_a_theme_file_is_called_by_what_it_is_and_can_be_brought_in_again(): void
    {
        $example = $this->get(route('admin.theme.example'));

        $example->assertOk()->assertDownload('theme-example.json');
        $brought = app(ThemePortabilityService::class)->import(payload: json_decode($example->streamedContent(), true), storefront: 'SA');
        $this->assertGreaterThan(0, ThemeSection::where('theme_version_id', $brought['version']->id)->count());
    }

    public function test_the_look_travels_with_an_exported_theme_and_a_foreign_file_brings_only_what_the_contract_knows(): void
    {
        $portability = app(ThemePortabilityService::class);
        $this->saveLook('SA', ['glass' => ['blur' => 9]])->assertOk();

        $file = json_decode((string) json_encode($portability->export(version: $this->drafts['SA']->fresh())), true);
        $file['settings']['experience']['glass']['opacity'] = 'url(x)';
        $file['settings']['experience']['script'] = 'alert(1)';
        $file['settings']['experience'] += ['engine' => 'invented', 'preset' => 'nobody_knows_this_one'];
        $portability->import(payload: $file, adminId: self::EMPLOYEE);

        $this->assertLook(['glass' => ['blur' => 9]], ThemeVersion::query()->latest('id')->firstOrFail());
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

    public function test_the_logo_form_takes_away_nothing_else_the_draft_keeps(): void
    {
        $this->drafts['SA']->update(['settings' => ['colors' => ['primary' => '#123456']]]);
        $this->saveLook('SA', ['glass' => ['blur' => 9]])->assertOk();

        $this->post('/admin/theme/settings/update', ['version_id' => $this->drafts['SA']->id, 'settings' => ['branding' => ['logo' => 'new.png'], 'colors' => ['primary' => '#000000']]])->assertRedirect();

        $settings = $this->drafts['SA']->fresh()->settings;
        $this->assertSame(['new.png', '#123456', ['glass' => ['blur' => 9]]], [$settings['branding']['logo'], $settings['colors']['primary'], $settings['experience']]);

        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('look.web.glass.blur', 9);
        $this->assertArrayNotHasKey('branding', $this->drafts['SA']->fresh()->settings, 'a step of the logo form was not kept, so undo takes it together with something else');
    }

    /** Colours of the older form have no say any more: there is one theme, and every version is drawn in it. */
    public function test_a_version_from_before_the_look_is_drawn_in_it_and_keeps_what_it_had_stored(): void
    {
        $older = ['colors' => ['primary' => '#AA0000']];
        $this->published['SA']->update(['settings' => $older]);

        $live = app(ThemeManager::class)->resolveSettings($this->published['SA']->fresh());

        $this->assertSame(['signature', $live['experience']['light']['primary']], [$live['experience']['engine'], $live['colors']['primary']]);
        $this->assertNotSame('#AA0000', $live['colors']['primary']);
        $this->assertSame($older, $this->published['SA']->fresh()->settings);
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

    /** The table of cards holds no cascade in an installation older than the migrations, so a section takes its own cards with it and finds them again. */
    public function test_a_deleted_section_takes_its_cards_with_it_and_comes_back_with_them(): void
    {
        $faq = ThemeSection::query()->create(['theme_version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => 'faq', 'sort_order' => 2, 'settings' => []]);
        $card = ThemeBlock::query()->create(['theme_section_id' => $faq->id, 'type' => 'qa', 'sort_order' => 1, 'settings' => ['question' => 'When?']]);

        $this->postJson('/admin/theme/builder/section/delete', ['section_id' => $faq->id])->assertOk();
        $this->assertNull(ThemeBlock::query()->find($card->id));

        // What an older deletion left behind is no reason to refuse the undo.
        ThemeBlock::query()->insert(['id' => $card->id, 'theme_section_id' => $faq->id, 'type' => 'qa', 'sort_order' => 9]);
        $this->goBackOrForth('undo', 'SA')->assertOk()->assertJsonPath('sections_changed', true);

        $this->assertNotNull(ThemeSection::query()->find($faq->id));
        $this->assertSame([1, ['question' => 'When?']], [$card->fresh()->sort_order, $card->fresh()->settings]);
    }

    /** There is one theme in a market, so a design brought to it from another market or from a file is a draft of that theme and never a second one. */
    public function test_a_design_brought_to_a_market_becomes_a_draft_of_the_theme_it_has(): void
    {
        $this->saveLook('SA', ['glass' => ['blur' => 9]])->assertOk();
        $themes = Theme::query()->count();

        $copied = app(ThemeCopyToMarket::class)->copy(source: $this->drafts['SA']->fresh(), market: 'AE', adminId: self::EMPLOYEE);

        $this->assertNull($copied['refused']);
        $this->assertSame([$themes, $this->published['AE']->theme_id], [Theme::query()->count(), $copied['version']->theme_id]);
        $this->assertSame([ThemeVersion::STATUS_DRAFT, ThemeVersion::STATUS_ARCHIVED], [$copied['version']->status, $this->drafts['AE']->fresh()->status]);
        $this->assertSame(ThemeVersion::STATUS_PUBLISHED, $this->published['AE']->fresh()->status);
        $this->assertLook(['glass' => ['blur' => 9]], $copied['version']);
    }

    public function test_what_a_market_changed_of_the_brand_survives_an_export(): void
    {
        $this->publishLook('SA', ['glass' => ['blur' => 9]]);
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

    /** The rules of one section, the app it is kept for included: the last was read by nobody, so ticking it did nothing. */
    public function test_where_a_section_appears_is_kept_whole(): void
    {
        $section = $this->drafts['SA']->sections()->firstOrFail();

        $this->postJson('/admin/theme/builder/section/delivery-rules', [
            'storefront' => 'SA', 'version_id' => $this->drafts['SA']->id, 'section_id' => $section->id, 'platforms' => ['app'], 'audience' => ['guest'], 'channels' => ['customer_app'],
        ])->assertOk();

        $this->assertSame([['app'], ['guest'], ['customer_app']], [$section->fresh()->platforms, $section->fresh()->audience, $section->fresh()->channels]);
    }

    public function test_the_app_preview_leaves_what_the_app_is_sent_and_changes_nothing_a_customer_sees(): void
    {
        foreach (['footer_columns' => null, 'hero_banner' => ['app'], 'split_banner' => ['web']] as $type => $platforms) {
            ThemeSection::query()->create(['theme_version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => $type, 'sort_order' => 5, 'settings' => [], 'platforms' => $platforms]);
        }
        $drawn = function (array $query): array {
            $this->app->instance('request', Request::create('/', 'GET', $query));
            Facade::clearResolvedInstance('request');

            return collect(app(StorefrontThemeRenderer::class)->sectionsFor('home'))->pluck('type')->sort()->values()->all();
        };
        session([StorefrontThemeRenderer::PREVIEW_SESSION_KEY => $this->drafts['SA']->id]);

        $this->assertSame(['footer_columns', 'spacer', 'split_banner'], $drawn([]));
        $this->assertSame(['hero_banner', 'spacer'], $drawn([StorefrontThemeRenderer::PREVIEW_SURFACE_KEY => 'customer_app']));

        session()->forget(StorefrontThemeRenderer::PREVIEW_SESSION_KEY);
        $this->assertSame(['spacer'], $drawn([StorefrontThemeRenderer::PREVIEW_SURFACE_KEY => 'customer_app']));
    }

    /** The editor starts the preview of the draft it opens, so whoever ends one is taken to the list of the themes and not to the editor. */
    public function test_a_preview_that_is_ended_stays_ended_on_the_page_that_opens_next(): void
    {
        $this->withSession([StorefrontThemeRenderer::PREVIEW_SESSION_KEY => $this->drafts['SA']->id])
            ->get('/admin/theme/builder/preview/stop')->assertRedirect('/admin/theme');

        $this->assertNull(session(StorefrontThemeRenderer::PREVIEW_SESSION_KEY));
    }

    public function test_a_number_of_columns_chosen_for_the_app_is_the_one_its_preview_draws(): void
    {
        ThemeSection::query()->create(['theme_version_id' => $this->drafts['SA']->id, 'page' => 'home', 'type' => 'usp_strip', 'sort_order' => 5, 'settings' => ['columns' => 4, 'columns_app' => 1]]);
        session([StorefrontThemeRenderer::PREVIEW_SESSION_KEY => $this->drafts['SA']->id]);
        $drawn = function (array $query): array {
            $this->app->instance('request', Request::create('/', 'GET', $query));
            Facade::clearResolvedInstance('request');

            return collect(app(StorefrontThemeRenderer::class)->sectionsFor('home'))->firstWhere('type', 'usp_strip')['settings'];
        };

        $this->assertStringContainsString('--tb-cols-sm:1;', theme_section_breakpoint_css(settings: $drawn([StorefrontThemeRenderer::PREVIEW_SURFACE_KEY => 'customer_app']), selector: '#one'));
        $this->assertSame('', theme_section_breakpoint_css(settings: $drawn([]), selector: '#one'));
    }

    public function test_two_windows_on_two_versions_each_show_their_own_and_a_version_never_opened_is_not_shown(): void
    {
        $other = app(ThemeManager::class)->createDraftFrom($this->published['SA']);
        $unopened = app(ThemeManager::class)->createDraftFrom($this->published['SA']);
        foreach ([[$other, 'newsletter'], [$unopened, 'faq']] as [$version, $type]) {
            ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => $type, 'sort_order' => 5, 'settings' => []]);
        }
        $open = function (ThemeVersion $version): string {
            $request = Request::create(uri: '/admin/theme/builder', parameters: ['version' => $version->id]);
            $request->setLaravelSession($this->app['session.store']);

            return app(ThemeBuilderController::class)->index(request: $request)->getData()['previewUrl'];
        };
        $drawnAt = function (string $address): array {
            $this->app->instance('request', Request::create($address));
            Facade::clearResolvedInstance('request');

            return collect(app(StorefrontThemeRenderer::class)->sectionsFor('home'))->pluck('type')->sort()->values()->all();
        };
        [$first, $second] = [$open($this->drafts['SA']), $open($other)];

        $this->assertSame(['spacer'], $drawnAt($first));
        $this->assertSame(['newsletter', 'spacer'], $drawnAt($second));
        $this->assertSame(['newsletter', 'spacer'], $drawnAt('/?' . StorefrontThemeRenderer::PREVIEW_VERSION_KEY . '=' . $unopened->id));

        app(ThemeBuilderController::class)->stopPreview();
        $this->assertSame(['spacer'], $drawnAt($second));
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

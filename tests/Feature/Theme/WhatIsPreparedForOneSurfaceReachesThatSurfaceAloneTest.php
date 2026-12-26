<?php

namespace Tests\Feature\Theme;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\Localization;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Commerce\ExperienceHealth;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\BuilderReadiness;
use App\Services\Theme\Channel;
use App\Services\Theme\StorefrontThemeReadiness;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsThemePreviewWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * f:71: what is published for the website changes the website and no app, and what is published for the apps changes the apps and not the website.
 *
 * A publish that names its surface did that already. Three ways round it did not: a publish set for a later hour forgot the surface it was for,
 * an edit of a banner in a draft rewrote the row the live design draws, and the apps' older address `theme/sections` was answered with the
 * website's design. Each is driven here through the address the panel, the scheduler or the app uses, and read back from what each surface is served.
 */
class WhatIsPreparedForOneSurfaceReachesThatSurfaceAloneTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCatalog;
    use BuildsThemePreviewWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const THE_LIVE_DESIGN = 41;

    private const THE_NEW_DESIGN = 87;

    private const THE_LIVE_LINK = 'https://shop.test/live-offer';

    private const THE_NEW_LINK = 'https://shop.test/next-offer';

    private const OTHER_SURFACE = [ThemeVersion::CHANNEL_WEB => ThemeVersion::CHANNEL_APP, ThemeVersion::CHANNEL_APP => ThemeVersion::CHANNEL_WEB];

    private Theme $theme;

    private ThemeVersion $live;

    private ThemeVersion $draft;

    private int $bannerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->prepareTheWebsite();
        $this->withoutMiddleware([ActivationCheckMiddleware::class, Localization::class]);
        $this->buildStaffAdminTables();
        $this->buildCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->buildThemeWorld();
        foreach (['2027_02_05_100000_add_published_channel_to_theme_versions_table', '2027_03_09_100000_add_scheduled_channel_to_theme_versions_table'] as $migration) {
            (require database_path('migrations/' . $migration . '.php'))->up();
        }
        $this->openEveryStorefront();

        $this->bannerId = $this->giveABannerTheBuilderMade();
        $this->theme = $this->giveTheme(name: 'Platform', active: true);
        $this->live = $this->givePublishedVersion(theme: $this->theme, revision: 3, spacerHeight: self::THE_LIVE_DESIGN);
        $this->giveABannerSection($this->live);
        $this->draft = ThemeVersion::query()->create(['theme_id' => $this->theme->id, 'label' => 'Next', 'status' => ThemeVersion::STATUS_DRAFT, 'revision' => 4]);
        $this->giveSpacer(version: $this->draft, page: 'home', height: self::THE_NEW_DESIGN);
        $this->giveABannerSection($this->draft);

        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        config(['gcc.theme.publish_per_channel' => true]);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function surfaces(): array
    {
        return ['the website' => [ThemeVersion::CHANNEL_WEB], 'the apps' => [ThemeVersion::CHANNEL_APP]];
    }

    #[DataProvider('surfaces')]
    public function test_a_publish_set_for_later_reaches_the_surface_it_was_set_for_and_no_other(string $surface): void
    {
        $this->warmEverySurface();
        $this->scheduleTheDraftFor($surface);
        $this->assertSame(self::THE_LIVE_DESIGN, $this->designServedTo($surface), 'a schedule changed what is live before its hour');

        $this->travel(2)->hours();
        $this->artisan('theme:publish-due')->assertSuccessful();

        $this->assertSame(self::THE_NEW_DESIGN, $this->designServedTo($surface));
        $this->assertSame(self::THE_LIVE_DESIGN, $this->designServedTo(self::OTHER_SURFACE[$surface]), 'a design scheduled for one surface replaced the design of the other');
    }

    public function test_a_publish_set_for_later_that_names_no_surface_is_for_both(): void
    {
        $this->scheduleTheDraftFor(null);
        $this->travel(2)->hours();
        $this->artisan('theme:publish-due')->assertSuccessful();

        foreach (ThemeVersion::CHANNELS as $surface) {
            $this->assertSame(self::THE_NEW_DESIGN, $this->designServedTo($surface));
        }
    }

    public function test_a_schedule_set_again_for_both_forgets_the_surface_it_was_first_set_for(): void
    {
        $this->scheduleTheDraftFor(ThemeVersion::CHANNEL_WEB);
        $this->post(route('admin.theme.version.schedule'), ['version_id' => $this->draft->id, 'cancel' => 1])->assertRedirect();
        $this->scheduleTheDraftFor(null);

        $this->assertNull($this->draft->fresh()->scheduled_channel);
    }

    #[DataProvider('surfaces')]
    public function test_a_banner_edited_in_a_draft_waits_for_the_publish_and_reaches_its_surface_alone(string $surface): void
    {
        $this->editTheDraftsBanner(['link' => self::THE_NEW_LINK]);
        Cache::flush();

        foreach (ThemeVersion::CHANNELS as $everySurface) {
            $this->assertSame([self::THE_LIVE_LINK], $this->bannerLinksServedTo($everySurface), 'an edit of a draft nobody has published is being served');
        }

        $this->publishTheDraftFor($surface);

        $this->assertSame([self::THE_NEW_LINK], $this->bannerLinksServedTo($surface));
        $this->assertSame([self::THE_LIVE_LINK], $this->bannerLinksServedTo(self::OTHER_SURFACE[$surface]), 'a banner published for one surface changed the other');
    }

    public function test_a_second_save_of_the_open_form_keeps_the_drafts_own_banner_and_the_first_edit(): void
    {
        $this->editTheDraftsBanner(['link' => self::THE_NEW_LINK]);
        $own = (int) $this->tileOf($this->draft)->settings['banner_id'];
        $this->assertNotSame($this->bannerId, $own);

        // The form was opened before the block had a row of its own, so it goes on sending the row it was opened with.
        $this->editTheDraftsBanner(['link' => self::THE_NEW_LINK, 'title' => 'Next offer']);

        $this->assertSame($own, (int) $this->tileOf($this->draft)->settings['banner_id']);
        $this->assertSame([self::THE_NEW_LINK, 'Next offer'], [Banner::query()->find($own)->url, Banner::query()->find($own)->title]);
        $this->assertSame([self::THE_LIVE_LINK, 'Live offer'], [Banner::query()->find($this->bannerId)->url, Banner::query()->find($this->bannerId)->title]);
        $this->assertSame(2, Banner::query()->count(), 'every save of the form wrote another banner');
    }

    /** The form was opened on a tile with no banner, so it posts an empty picker each time, and the first save has already given the tile one. */
    public function test_with_the_setting_off_too_a_picture_uploaded_in_the_open_form_becomes_one_banner(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);
        Storage::fake('public')->put('theme/tile.png', 'a picture');
        $this->tileOf($this->draft)->update(['settings' => ['banner_id' => '', 'title' => '', 'link' => '', 'span' => 'small']]);

        foreach (['A new tile', 'A new tile, named again'] as $title) {
            $this->editTheDraftsBanner(changed: ['banner_id' => '', 'image' => '/storage/app/public/theme/tile.png', 'title' => $title], openedWith: '');
        }

        $linked = (int) $this->tileOf($this->draft)->settings['banner_id'];
        $this->assertSame([2, 'A new tile, named again'], [Banner::query()->count(), Banner::query()->find($linked)?->title]);
    }

    public function test_a_banner_chosen_in_the_form_is_the_banner_the_draft_draws(): void
    {
        $chosen = $this->giveABannerTheBuilderMade(title: 'Chosen offer');

        $this->editTheDraftsBanner(['banner_id' => $chosen]);

        $this->assertSame($chosen, (int) $this->tileOf($this->draft)->settings['banner_id']);
    }

    public function test_with_the_setting_off_a_schedule_and_a_banner_edit_do_what_they_always_did(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);

        $this->assertStringNotContainsString('name="publish_channel"', $this->themeScreen());
        $this->editTheDraftsBanner(['link' => self::THE_NEW_LINK]);
        $this->assertSame(self::THE_NEW_LINK, Banner::query()->find($this->bannerId)->url);
        $this->assertSame(1, Banner::query()->count());

        $this->scheduleTheDraftFor(ThemeVersion::CHANNEL_WEB);
        $this->travel(2)->hours();
        $this->artisan('theme:publish-due')->assertSuccessful();

        foreach (ThemeVersion::CHANNELS as $surface) {
            $this->assertSame(self::THE_NEW_DESIGN, $this->designServedTo($surface));
        }
        $this->assertNull($this->draft->fresh()->published_channel);
    }

    public function test_the_screen_offers_a_surface_for_both_kinds_of_publish_and_names_the_one_that_was_set(): void
    {
        $this->mock(BuilderReadiness::class)->shouldReceive('schedulerIsRunning')->andReturn(true);
        $this->assertSame(2, substr_count($this->themeScreen(), 'name="publish_channel"'), 'one form for a publish now and one for a publish later');

        $this->scheduleTheDraftFor(ThemeVersion::CHANNEL_APP);

        $this->assertStringContainsString(' · ' . e(translate('the_apps_only')), (string) preg_replace('/\s+/', ' ', $this->themeScreen()));
    }

    public function test_the_publish_of_one_surface_leaves_another_markets_theme_as_it_was(): void
    {
        $this->switchStorefrontThemesOn();
        $emirati = $this->giveTheme(name: 'Emirati', country: 'AE', active: true);
        $this->givePublishedVersion(theme: $emirati, revision: 9, spacerHeight: 55);

        $this->publishTheDraftFor(ThemeVersion::CHANNEL_WEB);

        foreach (ThemeVersion::CHANNELS as $surface) {
            $this->assertSame(55, $this->designServedTo($surface, 'AE'));
        }
        $this->assertSame([self::THE_NEW_DESIGN, self::THE_LIVE_DESIGN], [$this->designServedTo(ThemeVersion::CHANNEL_WEB, 'SA'), $this->designServedTo(ThemeVersion::CHANNEL_APP, 'SA')]);
    }

    /** F-12: a market's theme lies over the brand of the default market's, so a brand published for one surface may not colour the other there either. */
    public function test_a_market_that_inherits_the_brand_inherits_the_one_of_the_same_surface(): void
    {
        $this->switchStorefrontThemesOn();
        config(['gcc.storefronts.themes.shared_identity' => true]);
        $this->live->forceFill(['settings' => ['experience' => ['light' => ['primary' => '#111111']]]])->save();
        $this->draft->forceFill(['settings' => ['experience' => ['light' => ['primary' => '#222222']]]])->save();
        $emirati = $this->giveTheme(name: 'Emirati', country: 'AE', active: true);
        $this->givePublishedVersion(theme: $emirati, revision: 9, spacerHeight: 55);

        $this->publishTheDraftFor(ThemeVersion::CHANNEL_APP);

        $this->serveRequestFromStorefront('AE');
        $website = app(StorefrontThemeRenderer::class)->publishedGlobalSettings(manager: app(ThemeManager::class));
        $this->assertSame('#111111', $website['colors']['primary']);
        $this->assertSame('#222222', $this->appHome(storefront: 'AE')->assertOk()->json('tokens.colors.primary'));
    }

    public function test_the_checks_of_what_is_live_read_the_design_of_each_surface(): void
    {
        $this->publishTheDraftFor(ThemeVersion::CHANNEL_WEB);

        $read = \Closure::bind(fn (): array => $this->liveVersionIds(), app(ExperienceHealth::class), ExperienceHealth::class)();
        $this->assertSame([$this->draft->id, $this->live->id], $read);

        config(['gcc.storefronts.sale_gate.needs_a_theme' => true]);
        $this->assertTrue(app(StorefrontThemeReadiness::class)->isReady('SA'));

        // A market whose apps have no design of their own and none to share is not ready, though its website is.
        $this->live->forceFill(['status' => ThemeVersion::STATUS_ARCHIVED])->save();
        $this->assertFalse(app(StorefrontThemeReadiness::class)->isReady('SA'));
    }

    public function test_the_migration_adds_one_nullable_column_and_takes_it_away(): void
    {
        $migration = require database_path('migrations/2027_03_09_100000_add_scheduled_channel_to_theme_versions_table.php');
        $migration->up();
        $this->assertNull($this->live->fresh()->scheduled_channel);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('theme_versions', 'scheduled_channel'));

        // A deploy is not atomic with its migrations: a schedule set before the column exists is a schedule for both.
        $this->scheduleTheDraftFor(ThemeVersion::CHANNEL_WEB);
        $this->assertNotNull($this->draft->fresh()->publish_at);
    }

    private function giveABannerTheBuilderMade(string $title = 'Live offer'): int
    {
        return (int) DB::table('banners')->insertGetId([
            'banner_type' => 'Theme Banner', 'theme' => theme_root_path(), 'published' => 1, 'title' => $title, 'url' => self::THE_LIVE_LINK,
            'photo' => 'offer.png', 'resource_type' => 'custom', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function giveABannerSection(ThemeVersion $version): void
    {
        $section = ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => 'banner_mosaic', 'sort_order' => 2, 'settings' => []]);
        ThemeBlock::query()->create([
            'theme_section_id' => $section->id, 'type' => 'mosaic_tile', 'sort_order' => 1,
            'settings' => ['banner_id' => $this->bannerId, 'title' => 'Live offer', 'link' => self::THE_LIVE_LINK, 'span' => 'small'],
        ]);
    }

    private function tileOf(ThemeVersion $version): ThemeBlock
    {
        return ThemeBlock::query()->whereIn('theme_section_id', ThemeSection::query()->where('theme_version_id', $version->id)->select('id'))->firstOrFail();
    }

    /** What the builder posts when a field of the open form changes: every field of the form, and the banner the form was opened with. */
    private function editTheDraftsBanner(array $changed, ?string $openedWith = null): void
    {
        $this->postJson(route('admin.theme.builder.block.update'), [
            'block_id' => $this->tileOf($this->draft)->id,
            'settings' => $changed + ['banner_id' => $this->bannerId, 'title' => 'Live offer', 'link' => self::THE_LIVE_LINK, 'span' => 'small'],
            'banner_was' => $openedWith ?? (string) $this->bannerId,
        ])->assertOk();
    }

    private function scheduleTheDraftFor(?string $surface): void
    {
        $this->post(route('admin.theme.version.schedule'), array_filter([
            'version_id' => $this->draft->id, 'publish_at' => now()->addHour()->format('Y-m-d\TH:i'), 'publish_channel' => $surface,
        ]))->assertRedirect();
        $this->assertNotNull($this->draft->fresh()->publish_at, 'the schedule was refused');
    }

    private function publishTheDraftFor(string $surface): void
    {
        $this->warmEverySurface();
        $this->post(route('admin.theme.version.publish'), ['version_id' => $this->draft->id, 'publish_channel' => $surface])->assertRedirect();
        $this->assertSame(ThemeVersion::STATUS_PUBLISHED, $this->draft->fresh()->status, 'the publish was refused');
    }

    /** Every copy a surface keeps is made before a publish, so that a copy the publish forgets to drop is seen here. */
    private function warmEverySurface(): void
    {
        foreach (ThemeVersion::CHANNELS as $surface) {
            $this->designServedTo($surface);
        }
    }

    private function designServedTo(string $surface, ?string $storefront = null): int
    {
        if ($surface === ThemeVersion::CHANNEL_WEB) {
            $storefront === null ? $this->app->forgetInstance(StorefrontContext::class) : $this->serveRequestFromStorefront($storefront);

            return (int) $this->drawnSpacerHeight();
        }

        $older = $this->appSections(storefront: $storefront)->assertOk()->json('sections.0.settings.height');
        $newer = $this->appHome(storefront: $storefront, headers: ['X-UI-Channel' => Channel::CUSTOMER_APP])->assertOk()->json('sections.0.settings.height');
        $this->assertSame($newer, $older, 'the two addresses the apps read their home page from answered two designs');

        return (int) $newer;
    }

    /** @return list<string> the links of the banner tiles a surface is served */
    private function bannerLinksServedTo(string $surface): array
    {
        if ($surface === ThemeVersion::CHANNEL_WEB) {
            $this->app->forgetInstance(StorefrontContext::class);
            $served = view('theme-sections.home')->render();
        } else {
            $served = json_encode($this->appSections()->assertOk()->json(), JSON_UNESCAPED_SLASHES) . json_encode($this->appHome()->assertOk()->json(), JSON_UNESCAPED_SLASHES);
        }
        preg_match_all('#https://shop\.test/[a-z-]+#', $served, $links);

        return array_values(array_unique($links[0]));
    }

    private function themeScreen(): string
    {
        // The panel's own stand-in shell, asked for here alone: everything else in this file is drawn inside the website's.
        View::getFinder()->prependLocation(base_path('tests/Support/views'));

        return $this->get(route('admin.theme.index'))->assertOk()->getContent();
    }
}

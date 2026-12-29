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
use App\Models\Admin;
use App\Models\ThemeVersion;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * F-02 on the SCREEN: the publish form says which surface a publish is for, and the list says what is live on each.
 *
 * `ThemeManager::publish()` has taken a channel since 2026-12-01 and **nothing ever gave it one** -- the two callers in `app/`, the
 * screen and the scheduled-publish command, both called it with two arguments -- so a storefront still could not put a redesign on its
 * website and leave its apps on the design they have, which is the ordinary way a shop releases one. That is the clause this criterion
 * deferred, and these cases drive the REAL route and the REAL Blade for it rather than the service underneath, because the service was
 * already proved and was already unreachable.
 *
 * The list is part of it. With per-channel publishing a theme can have TWO published versions at once, and the screen showed the first
 * row it found -- "published #7" while #9 was also live, on the other surface. A screen that names one of two live versions is a screen
 * that misreports what the shop is serving, so both are listed, each with the surface it is live on.
 *
 * Everything here is behind `gcc.theme.publish_per_channel`, which ships OFF: the first case is the platform as it stands, where the form
 * offers no choice and a channel posted at it changes nothing.
 */
class TheThemeScreenPublishesWebAndAppApartTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const THEME = 70;

    private const LIVE_EVERYWHERE = 701;

    private const DRAFT = 702;

    /** Publishing is the one theme capability a role holding the module does not inherit, so the actor is the master admin: role 1, which the staff world seeds. */
    private const MASTER_ADMIN = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        // The admin shell reads settings this test has no database for, so the screens of this suite render inside the same stand-in shell
        // every other admin-screen test uses. `StaffRealViewsTest` is where a screen is compiled inside the REAL layout.
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildThemeWorld();
        // The column is additive and arrives with the GCC migrations, so it is applied after the tables exist -- the order a deploy has.
        (require database_path('migrations/2027_02_05_100000_add_published_channel_to_theme_versions_table.php'))->up();

        $this->seedTheThemeItsLiveVersionAndItsDraft();

        $this->actingAs(Admin::query()->findOrFail(self::MASTER_ADMIN), 'admin');
        session(['local' => 'en']);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_form_offers_no_channel_and_ignores_one_while_the_switch_is_off(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);

        $this->assertStringNotContainsString('name="publish_channel"', $this->theScreen());

        $this->publish(self::DRAFT, ThemeVersion::CHANNEL_WEB);

        $this->assertNull(
            $this->version(self::DRAFT)->published_channel,
            'a channel reached the column while the feature is off, so this publish would later read as the website\'s alone',
        );
        $this->assertSame(
            ThemeVersion::STATUS_ARCHIVED,
            $this->version(self::LIVE_EVERYWHERE)->status,
            'and it has to replace what was live everywhere, which is what publishing does today',
        );
    }

    public function test_the_form_offers_the_three_choices_once_the_switch_is_on(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);

        $screen = $this->theScreen();

        $this->assertStringContainsString('name="publish_channel"', $screen);
        $this->assertStringContainsString('<option value="">' . e(translate('the_website_and_the_apps')) . '</option>', $screen);
        $this->assertStringContainsString('<option value="web">' . e(translate('the_website_only')) . '</option>', $screen);
        $this->assertStringContainsString('<option value="app">' . e(translate('the_apps_only')) . '</option>', $screen);
    }

    public function test_a_publish_for_the_website_leaves_the_apps_on_the_version_they_have(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);

        $this->publish(self::DRAFT, ThemeVersion::CHANNEL_WEB);

        $this->assertSame(ThemeVersion::CHANNEL_WEB, $this->version(self::DRAFT)->published_channel);
        $this->assertSame(
            ThemeVersion::STATUS_PUBLISHED,
            $this->version(self::LIVE_EVERYWHERE)->status,
            'the version the apps are being served was archived by a publish for the website alone',
        );

        $themes = app(StorefrontThemeResolver::class);
        $theme = $this->version(self::DRAFT)->theme;

        $this->assertSame(
            [self::DRAFT, self::LIVE_EVERYWHERE],
            [
                $themes->versionLiveFor(ThemeVersion::CHANNEL_WEB, $theme)?->id,
                $themes->versionLiveFor(ThemeVersion::CHANNEL_APP, $theme)?->id,
            ],
            'the website and the apps are served two different versions at once, which is the whole of this criterion',
        );
    }

    public function test_the_list_names_both_live_versions_and_the_surface_each_is_live_on(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);
        $this->publish(self::DRAFT, ThemeVersion::CHANNEL_WEB);

        $screen = $this->theScreen();

        $this->assertStringContainsString(e(translate('published')) . ' #' . self::DRAFT, $screen);
        $this->assertStringContainsString(
            e(translate('published')) . ' #' . self::LIVE_EVERYWHERE,
            $screen,
            'the apps\' live version was not listed, so the screen named one of two things the shop is serving',
        );
        $this->assertStringContainsString(e(translate('the_website_only')), $screen, 'and it has to say which surface each is live on');
    }

    public function test_with_the_switch_off_the_list_is_the_one_line_it_always_was(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);

        $screen = $this->theScreen();

        $this->assertStringContainsString(e(translate('published')) . ' #' . self::LIVE_EVERYWHERE, $screen);
        $this->assertStringNotContainsString(
            e(translate('published')) . ' #' . self::DRAFT,
            $screen,
            'nothing is published for a channel, so nothing new may appear on this list',
        );
    }

    public function test_a_version_that_was_replaced_is_listed_with_the_day_it_was_published(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);
        DB::table('theme_versions')->where('id', self::LIVE_EVERYWHERE)->update(['published_at' => '2026-12-05 09:30:00']);
        $this->publish(versionId: self::DRAFT, channel: null);

        $this->assertStringContainsString('5 Dec 2026', $this->theScreen());
    }

    public function test_a_version_published_from_the_builder_stays_open_while_customers_see_another_theme(): void
    {
        $fields = ['version_id' => self::DRAFT, 'return_to_builder' => 'home'];
        $theBuilder = static fn (array $of): string => route('admin.theme.builder.index', ['page' => 'home'] + $of);

        DB::table('themes')->insert(['id' => self::THEME + 1, 'name' => 'Worn', 'slug' => 'worn', 'is_active' => true]);
        $this->version(self::DRAFT)->theme->update(['is_active' => false]);
        $this->post(route('admin.theme.version.publish'), $fields)->assertRedirect($theBuilder(['version' => self::DRAFT]));

        $this->version(self::DRAFT)->theme->update(['is_active' => true]);
        $this->post(route('admin.theme.version.publish'), $fields)->assertRedirect($theBuilder([]));
    }

    private function publish(int $versionId, ?string $channel): void
    {
        $this->post(route('admin.theme.version.publish'), array_filter([
            'version_id' => $versionId,
            'publish_channel' => $channel,
        ], static fn ($value): bool => $value !== null))->assertRedirect();
    }

    private function theScreen(): string
    {
        return $this->get(route('admin.theme.index'))->assertOk()->getContent();
    }

    private function version(int $id): ThemeVersion
    {
        return ThemeVersion::query()->findOrFail($id);
    }

    /** One theme of the default storefront -- so the market refuses nothing here -- with a version live everywhere and a draft to publish. */
    private function seedTheThemeItsLiveVersionAndItsDraft(): void
    {
        DB::table('themes')->insert(['id' => self::THEME, 'name' => 'Platform', 'slug' => 'platform', 'is_active' => true]);
        DB::table('theme_versions')->insert([
            ['id' => self::LIVE_EVERYWHERE, 'theme_id' => self::THEME, 'status' => ThemeVersion::STATUS_PUBLISHED, 'settings' => '{}'],
            ['id' => self::DRAFT, 'theme_id' => self::THEME, 'status' => ThemeVersion::STATUS_DRAFT, 'settings' => '{}'],
        ]);
    }

}

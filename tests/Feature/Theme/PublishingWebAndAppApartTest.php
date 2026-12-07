<?php

namespace Tests\Feature\Theme;

use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeManager;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/**
 * F-02: the website and the apps can be published apart — and, with the switch off, cannot, which is today's platform.
 *
 * Code-completion phase, so this drives the publishing decision and the live-version lookup, not a rendered page.
 */
class PublishingWebAndAppApartTest extends TestCase
{
    use BuildsThemeWorld;

    protected function setUp(): void
    {
        parent::setUp();

        // The theme tables are built by the fixture the rest of this directory uses, and then the column this criterion adds is applied by
        // its own migration -- the same order a deploy has: the tables first, the additive column after.
        $this->buildThemeWorld();
        (require database_path('migrations/2027_02_05_100000_add_published_channel_to_theme_versions_table.php'))->up();

        Theme::query()->create(['id' => 1, 'name' => 'A theme', 'slug' => 'a-theme', 'is_active' => true]);
    }

    private function version(string $label, string $status = ThemeVersion::STATUS_DRAFT, ?string $channel = null): ThemeVersion
    {
        return ThemeVersion::query()->create([
            'theme_id' => 1,
            'label' => $label,
            'status' => $status,
            'published_channel' => $channel,
            'settings' => [],
        ]);
    }

    public function test_with_the_switch_off_a_named_channel_is_ignored_and_a_publish_is_for_both(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);
        $live = $this->version('the design in force', ThemeVersion::STATUS_PUBLISHED);
        $next = $this->version('the redesign');

        app(ThemeManager::class)->publish($next, null, ThemeVersion::CHANNEL_WEB);

        $this->assertNull($next->refresh()->published_channel, 'a channel was recorded while the feature is off, so a later publish would read as channel-only');
        $this->assertSame(ThemeVersion::STATUS_ARCHIVED, $live->refresh()->status, 'the version that was live was not replaced, which is what publishing does today');
    }

    public function test_with_the_switch_on_a_web_publish_leaves_the_apps_on_the_design_they_have(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);
        $forTheApps = $this->version('what the apps serve', ThemeVersion::STATUS_PUBLISHED, ThemeVersion::CHANNEL_APP);
        $forBoth = $this->version('what everything served', ThemeVersion::STATUS_PUBLISHED);
        $redesign = $this->version('the redesign');

        app(ThemeManager::class)->publish($redesign, null, ThemeVersion::CHANNEL_WEB);

        $this->assertSame(ThemeVersion::CHANNEL_WEB, $redesign->refresh()->published_channel);
        $this->assertSame(ThemeVersion::STATUS_PUBLISHED, $forTheApps->refresh()->status, "the apps' own live version was archived by a publish for the website");
        $this->assertSame(ThemeVersion::STATUS_ARCHIVED, $forBoth->refresh()->status, 'the version live on both channels had to be replaced on the web side');
    }

    /**
     * The state every shop starts in: ONE design live everywhere. Publishing a redesign for the website alone used to archive it, and the
     * apps were then served NOTHING -- `versionLiveFor('app')` answered null, so the surface this feature exists to protect was the one
     * surface it emptied. The version live on both is narrowed to the other channel instead: the apps go on serving exactly what they
     * were serving, which is the sentence the criterion is written in.
     */
    public function test_from_one_design_live_everywhere_a_web_publish_leaves_the_apps_serving_it(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);
        $everywhere = $this->version('the one design', ThemeVersion::STATUS_PUBLISHED);
        $redesign = $this->version('the redesign');

        app(ThemeManager::class)->publish($redesign, null, ThemeVersion::CHANNEL_WEB);

        $themes = app(StorefrontThemeResolver::class);
        $theme = Theme::query()->findOrFail(1);

        $this->assertSame(
            [$redesign->id, $everywhere->id],
            [$themes->versionLiveFor(ThemeVersion::CHANNEL_WEB, $theme)?->id, $themes->versionLiveFor(ThemeVersion::CHANNEL_APP, $theme)?->id],
            'the apps were left with no live version by a publish that was only ever meant to change the website',
        );
        $this->assertSame(
            [ThemeVersion::STATUS_PUBLISHED, ThemeVersion::CHANNEL_APP],
            [$everywhere->refresh()->status, $everywhere->published_channel],
            'what the apps serve has to stay published, and has to say which surface it is now live on',
        );
    }

    public function test_the_live_version_of_a_channel_is_its_own_or_the_one_published_for_both(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);
        $forBoth = $this->version('everywhere', ThemeVersion::STATUS_PUBLISHED);

        $this->assertSame($forBoth->id, ThemeVersion::query()->where('theme_id', 1)->liveFor(ThemeVersion::CHANNEL_WEB)->first()?->id);
        $this->assertSame($forBoth->id, ThemeVersion::query()->where('theme_id', 1)->liveFor(ThemeVersion::CHANNEL_APP)->first()?->id);

        $web = $this->version('web only', ThemeVersion::STATUS_PUBLISHED, ThemeVersion::CHANNEL_WEB);

        $this->assertSame($web->id, ThemeVersion::query()->where('theme_id', 1)->liveFor(ThemeVersion::CHANNEL_WEB)->first()?->id, "a channel's own version must win over the one published for both");
        $this->assertSame($forBoth->id, ThemeVersion::query()->where('theme_id', 1)->liveFor(ThemeVersion::CHANNEL_APP)->first()?->id, 'the apps must still be served the version published for both');
    }
}

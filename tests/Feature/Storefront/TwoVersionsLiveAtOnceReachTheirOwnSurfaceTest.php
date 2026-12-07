<?php

namespace Tests\Feature\Storefront;

use App\Models\Theme;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Channel;
use App\Services\Theme\ThemeManager;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsThemePreviewWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * **F-02, the half the service could not prove: a rendered page and an app payload served from TWO versions at once.**
 *
 * Publishing per channel was built, and so were the two readers it was built for -- and NOTHING CALLED THEM. The website drew through
 * `StorefrontThemeRenderer::publishedVersion()` and the app payload was built by `ThemeDelivery::publishedVersion()`, and both asked the
 * same channel-blind question, so a version published for the website alone was served to the apps as well and the feature changed
 * nothing anybody could see. Each service now asks for its own channel by name, through `StorefrontThemeResolver::versionServedToTheWeb()`
 * and `...ToTheApps()`; the unreachable pair that took a storefront is gone rather than left beside them. A criterion about two surfaces
 * serving two designs is about what each surface SERVES, so these cases draw the real home page and fetch the real `api/v1/theme/home`
 * payload.
 *
 * The two surfaces are measured by the one thing that cannot be faked: the spacer height each is given. One design is live everywhere,
 * a redesign goes live on ONE surface, and each surface is then asked what it serves -- in both directions, because each surface reads
 * its own version through its own service and they fail separately.
 *
 * With `gcc.theme.publish_per_channel` off -- which is how this ships -- both surfaces ask the question they always asked, and the last
 * case holds that: a publish that names the apps goes live everywhere, exactly as it does on the platform today.
 *
 * TEETH, measured: pointing either surface at the OTHER surface's reader turns two of these cases red. Pointing one back at the
 * channel-blind `publishedVersion()` does NOT, and that is worth writing down rather than mistaking for coverage -- that query is
 * `published()->first()` with no ORDER BY, so which of two published versions it answers is undefined, and in these fixtures it happened
 * to answer the right one. An undefined answer is the defect, not the proof; what is pinned here is that each surface asks for its own
 * channel by name.
 */
class TwoVersionsLiveAtOnceReachTheirOwnSurfaceTest extends TestCase
{
    use BuildsThemePreviewWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    /** What is live everywhere as these cases begin: one design, which is the state every shop publishes from. */
    private const THE_FIRST_DESIGN = 41;

    private const THE_REDESIGN = 87;

    /** The revision the first design carries, which is what an app syncing against it must go on being told. */
    private const THE_FIRST_REVISION = 3;

    protected function setUp(): void
    {
        parent::setUp();

        // The same stand-in storefront shell the sibling surface tests draw inside: the real shell reads the installation's database for
        // its header, its currency and its rails, none of which this is about.
        $this->rememberLanguageFiles();
        $this->prepareTheWebsite();
        $this->buildThemeWorld();
        // Additive, and applied after the tables exist -- the order a deploy has.
        (require database_path('migrations/2027_02_05_100000_add_published_channel_to_theme_versions_table.php'))->up();
        $this->openEveryStorefront();
        $this->giveStorefrontTheme(
            name: 'Saudi',
            country: null,
            revision: self::THE_FIRST_REVISION,
            spacerHeight: self::THE_FIRST_DESIGN,
            page: 'offers',
            active: true,
        );
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_redesign_published_for_the_apps_alone_leaves_the_website_on_the_design_it_has(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);

        $this->publishTheRedesignFor(ThemeVersion::CHANNEL_APP);

        $this->assertSame(
            self::THE_FIRST_DESIGN,
            $this->drawnSpacerHeight(),
            'the website was drawn the version published for the apps alone, so per-channel publishing changes nothing a customer sees',
        );
        $this->assertSame(
            [self::THE_REDESIGN],
            $this->spacerHeightsTheAppIsSent(),
            'and the apps were not sent the redesign that is their own',
        );
    }

    /**
     * The other direction, and the one the criterion is written about: the redesign goes on the WEBSITE and the apps keep the design they
     * have until their release goes out.
     *
     * It is a separate case because the two surfaces fail separately. Each reads its own version through its own service, and in the case
     * above the channel-blind question happened to answer the apps' version anyway -- so only this one can tell whether the app payload
     * asks the apps' question.
     */
    public function test_a_redesign_published_for_the_website_leaves_the_apps_on_the_design_they_have(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);

        $this->publishTheRedesignFor(ThemeVersion::CHANNEL_WEB);

        $this->assertSame(self::THE_REDESIGN, $this->drawnSpacerHeight(), 'the website was not given the redesign that was published for it');
        $this->assertSame(
            [self::THE_FIRST_DESIGN],
            $this->spacerHeightsTheAppIsSent(),
            'the apps were sent a redesign published for the website, which is the whole of what this criterion forbids',
        );
        // The cheap half of the sync, which every installed app calls on every cold start and every resume. It has to answer the APPS'
        // revision: told a higher one, every phone would download a home page that is not theirs to show.
        $this->assertSame(
            self::THE_FIRST_REVISION,
            $this->getJson('/api/v1/theme/version', ['X-UI-Channel' => Channel::CUSTOMER_APP])->assertOk()->json('revision'),
            'a publish for the website alone told every installed app that its design had changed',
        );
    }

    public function test_the_two_surfaces_are_served_two_published_versions_of_the_one_theme(): void
    {
        config(['gcc.theme.publish_per_channel' => true]);

        $redesign = $this->publishTheRedesignFor(ThemeVersion::CHANNEL_WEB);

        $this->assertNotSame(
            $redesign->id,
            ThemeVersion::query()->where('theme_id', $redesign->theme_id)->liveFor(ThemeVersion::CHANNEL_APP)->value('id'),
            'one version is live on both surfaces, so there is nothing for this criterion to serve apart',
        );
        $this->assertSame(
            2,
            ThemeVersion::query()->where('theme_id', $redesign->theme_id)->where('status', ThemeVersion::STATUS_PUBLISHED)->count(),
            'a publish for one surface has to leave the other surface something published to serve',
        );
    }

    public function test_with_the_switch_off_a_publish_that_names_one_surface_goes_live_on_both(): void
    {
        config(['gcc.theme.publish_per_channel' => false]);

        $this->publishTheRedesignFor(ThemeVersion::CHANNEL_APP);

        $this->assertSame(
            self::THE_REDESIGN,
            $this->drawnSpacerHeight(),
            'the platform as it ships publishes to both surfaces, and the website was left on the version that was replaced',
        );
        $this->assertSame([self::THE_REDESIGN], $this->spacerHeightsTheAppIsSent());
    }

    /** A draft of the one theme, with a spacer of its own, put live for one surface through the real service. */
    private function publishTheRedesignFor(?string $channel): ThemeVersion
    {
        $theme = Theme::query()->firstOrFail();
        $draft = ThemeVersion::query()->create([
            'theme_id' => $theme->id,
            'label' => 'The redesign',
            'status' => ThemeVersion::STATUS_DRAFT,
            'revision' => 4,
        ]);
        ThemeSection::query()->create([
            'theme_version_id' => $draft->id,
            'page' => 'home',
            'type' => 'spacer',
            'sort_order' => 1,
            'settings' => ['height' => self::THE_REDESIGN],
        ]);

        $published = app(ThemeManager::class)->publish($draft, null, $channel);

        // Both surfaces cache a drawn page, and a publish flushes only the surface it was for -- deliberately. What is measured here is
        // what each surface RESOLVES, so neither is allowed to answer from what was warmed before the publish.
        Cache::flush();
        $this->forgetWhatTheThemeResolverLearnt();

        return $published;
    }

    /** @return list<int> the spacer heights `api/v1/theme/home` sends the customer app */
    private function spacerHeightsTheAppIsSent(): array
    {
        $payload = $this->getJson('/api/v1/theme/home', ['X-UI-Channel' => Channel::CUSTOMER_APP])->assertOk()->json();
        $sections = $payload['sections'] ?? $payload;

        return array_values(array_map(
            static fn (array $section): int => (int) ($section['settings']['height'] ?? 0),
            array_filter(is_array($sections) ? $sections : [], static fn ($section) => is_array($section) && ($section['type'] ?? null) === 'spacer'),
        ));
    }
}

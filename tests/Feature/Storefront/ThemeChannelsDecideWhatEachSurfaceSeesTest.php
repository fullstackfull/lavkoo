<?php

namespace Tests\Feature\Storefront;

use App\Models\ExperiencePage;
use App\Models\ThemeSection;
use App\Services\Theme\Channel;
use App\Services\Theme\ExperiencePageService;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsThemePreviewWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * **A section or a page made for one surface is absent from the other (F-03).**
 *
 * The theme engine serves two surfaces from one published version: the website and the customer app. A merchant restricts a section to a
 * channel, or gives a whole page a channel, and the engine has to keep that restriction in BOTH directions -- which is two different code
 * paths that nothing made agree:
 *
 *  - the WEBSITE draws through `StorefrontThemeRenderer::sectionsFor()` and `Web\ExperiencePageController`;
 *  - the APP is answered by `ThemeDelivery` through `api/v1/theme/*` and by `ExperiencePageService::servableSlugs()`.
 *
 * `ThemeChannelDeliveryTest` already measures the app's side of the section rule, and thoroughly -- including the seller app, which is
 * registered and draws nothing. What neither it nor anything else measured is the WEB side: whether a section the merchant built for the app
 * stays off the website, and whether a page the merchant built for the app is a 404 at its web address rather than an empty page that looks
 * like the shop is broken. Both criteria were CODED for exactly that reason -- "SectionVisibility and Channel::permits; no test" and
 * "ExperiencePageService::servableSlugs; no test".
 *
 * The two directions are not symmetrical in the code, and that is why both are asserted. A section is filtered by a UNION rule
 * (`Channel::permits`: no restriction means everywhere), so the failure mode is a restriction being ignored. A page is filtered by an
 * equality rule (`forChannel`: shared, or exactly this channel), so its failure mode is a page of one surface leaking into the other's list.
 *
 * ## Teeth
 *
 * Making `Channel::permits()` always true turns the two section tests red. Dropping the `servableSlugs` check from
 * `Web\ExperiencePageController::show()` turns the web page test red. Letting `ExperiencePageService::forChannel()` keep every page turns
 * the app list test red.
 */
class ThemeChannelsDecideWhatEachSurfaceSeesTest extends TestCase
{
    use BuildsThemePreviewWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const SPACER_HEIGHT = 41;

    protected function setUp(): void
    {
        parent::setUp();

        // The website's own page is drawn inside the stand-in storefront shell `prepareTheWebsite()` sets up, as `StorefrontThemePreviewWebTest`
        // draws it: the real shell reads the installation's database for its header, its currency and its rails, none of which this is about.
        $this->rememberLanguageFiles();
        $this->prepareTheWebsite();
        $this->buildThemeWorld();
        $this->openEveryStorefront();
        $this->giveStorefrontTheme(name: 'Saudi', country: null, revision: 3, spacerHeight: self::SPACER_HEIGHT, page: 'offers', active: true);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- sections ---------------------------------------------------------------------------------------------------------

    public function test_a_section_made_for_the_customer_app_is_absent_from_the_website_and_present_in_the_app(): void
    {
        $this->restrictTheHomeSectionTo([Channel::CUSTOMER_APP]);

        $this->assertNull($this->drawnSpacerHeight(), "the website drew a section the merchant built for the app");
        $this->assertSame([self::SPACER_HEIGHT], $this->spacerHeightsTheAppIsSent(), 'and the app was not sent the section that is its own');
    }

    public function test_a_section_made_for_the_website_is_drawn_there_and_absent_from_the_app(): void
    {
        $this->restrictTheHomeSectionTo([Channel::WEB]);

        $this->assertSame(self::SPACER_HEIGHT, $this->drawnSpacerHeight(), 'the website was not drawn the section that is its own');
        $this->assertSame([], $this->spacerHeightsTheAppIsSent(), 'the app was sent a section the merchant built for the website');
    }

    /** The common case has to cost nothing: a section nobody restricted belongs to every surface. */
    public function test_a_section_nobody_restricted_is_on_both(): void
    {
        $this->assertSame(self::SPACER_HEIGHT, $this->drawnSpacerHeight());
        $this->assertSame([self::SPACER_HEIGHT], $this->spacerHeightsTheAppIsSent());

        $this->restrictTheHomeSectionTo([]);

        $this->assertSame(self::SPACER_HEIGHT, $this->drawnSpacerHeight(), 'an empty restriction is no restriction');
        $this->assertSame([self::SPACER_HEIGHT], $this->spacerHeightsTheAppIsSent());
    }

    // ---- whole pages ------------------------------------------------------------------------------------------------------

    public function test_a_page_made_for_the_customer_app_is_not_served_at_its_web_address(): void
    {
        $this->givePageItsChannel(slug: 'offers', channel: Channel::CUSTOMER_APP);

        $this->get('/p/offers')->assertNotFound();
        $this->assertSame(['home', 'offers'], $this->slugsServedTo(Channel::CUSTOMER_APP), 'the page is still the app\'s own');
    }

    public function test_a_page_made_for_the_website_is_not_in_the_apps_list_of_pages(): void
    {
        $this->givePageItsChannel(slug: 'offers', channel: Channel::WEB);

        $this->assertSame(['home'], $this->slugsServedTo(Channel::CUSTOMER_APP), 'the app was offered a page the merchant built for the website');
        $this->assertSame(['home', 'offers'], $this->slugsServedTo(Channel::WEB));
        $this->get('/p/offers')->assertOk();
    }

    public function test_a_shared_page_is_served_to_both(): void
    {
        $this->assertSame(['home', 'offers'], $this->slugsServedTo(Channel::WEB));
        $this->assertSame(['home', 'offers'], $this->slugsServedTo(Channel::CUSTOMER_APP));
        $this->get('/p/offers')->assertOk();
    }

    public function test_a_theme_whose_pages_nobody_opened_the_builder_for_still_names_the_ones_every_shop_serves(): void
    {
        ExperiencePage::query()->delete();

        $this->assertSame(['footer', 'header', 'home'], $this->slugsServedTo(Channel::WEB), 'a campaign had no page to name and could not be saved');
        $this->assertSame(['footer', 'header', 'home'], $this->slugsServedTo(Channel::CUSTOMER_APP));
    }

    // ---- helpers ----------------------------------------------------------------------------------------------------------

    /** @param array<int, string> $channels */
    private function restrictTheHomeSectionTo(array $channels): void
    {
        ThemeSection::query()->where('page', 'home')->firstOrFail()->update(['channels' => $channels]);
        // Both surfaces cache a drawn page per channel, so a restriction applied after a read would otherwise be measured against what was
        // already warmed -- which is a different claim from the one this class makes.
        Cache::flush();
        $this->forgetWhatTheThemeResolverLearnt();
    }

    private function givePageItsChannel(string $slug, string $channel): void
    {
        ExperiencePage::query()->where('slug', $slug)->firstOrFail()->update(['channel' => $channel]);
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

    /** @return list<string> */
    private function slugsServedTo(string $channel): array
    {
        $slugs = app(ExperiencePageService::class)->servableSlugs(1, $channel);
        sort($slugs);

        return $slugs;
    }
}

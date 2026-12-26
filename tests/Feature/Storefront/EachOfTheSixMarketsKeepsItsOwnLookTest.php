<?php

namespace Tests\Feature\Storefront;

use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeManager;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/**
 * The six markets at once, each with a published look of its own: two values that differ in every one of them, a colour and the height of the hero on a phone.
 * Each is read where a customer meets it, in the answer the app is given and in the head of the website, and always in all six, because what leaks from one
 * market is seen in another.
 */
class EachOfTheSixMarketsKeepsItsOwnLookTest extends TestCase
{
    use BuildsThemeWorld;

    /** @var array<string, array{0: string, 1: int}> the colour and the height of the hero each market is published with */
    private const LOOKS = [
        'SA' => ['#053522', 50], 'AE' => ['#0A3A5C', 52], 'KW' => ['#4A1230', 54], 'QA' => ['#5A1A1A', 56], 'BH' => ['#1F3A1A', 58], 'OM' => ['#3A2A0A', 60],
    ];

    /** @var array<string, Theme> */
    private array $themes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();

        $manager = app(ThemeManager::class);
        foreach (self::LOOKS as $country => [$colour, $height]) {
            $theme = $manager->createTheme(
                attributes: ['name' => "Look of {$country}", 'slug' => strtolower("look-of-{$country}"), 'is_active' => false, 'is_system' => false, 'storefront_country' => $country],
                settings: $this->look(colour: $colour, height: $height),
            );
            $manager->publish(version: $theme->versions()->firstOrFail());
            $this->themes[$country] = $manager->activate(theme: $theme);
        }
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    public function test_every_market_is_served_its_own_look_on_the_website_and_in_the_app(): void
    {
        $this->assertEveryMarketIsServed(self::LOOKS);
    }

    public function test_a_draft_and_a_scheduled_look_of_one_market_reach_no_customer_of_any_market(): void
    {
        $this->draftOf(country: 'KW', colour: '#FF0000', height: 90);
        $this->draftOf(country: 'QA', colour: '#FF0000', height: 90)->update(['publish_at' => now()->addDay()]);

        $this->assertEveryMarketIsServed(self::LOOKS);
    }

    public function test_a_look_published_in_one_market_changes_that_market_and_no_other(): void
    {
        $this->assertEveryMarketIsServed(self::LOOKS);

        app(ThemeManager::class)->publish(version: $this->draftOf(country: 'BH', colour: '#112233', height: 70));

        $this->assertEveryMarketIsServed(array_merge(self::LOOKS, ['BH' => ['#112233', 70]]));
    }

    /** Only a visitor who names no market is moved, and with them the copies of the app from before there were markets, which name none either. */
    public function test_another_first_market_changes_what_a_visitor_who_names_none_is_served_and_the_look_of_no_market(): void
    {
        $this->assertSame(self::LOOKS['SA'], $this->lookOfTheApp(country: null));

        config(['gcc.storefronts.landing_country' => 'KW']);

        $this->assertSame(self::LOOKS['KW'], $this->lookOfTheApp(country: null));
        $this->assertEveryMarketIsServed(self::LOOKS);
        foreach (self::LOOKS as $country => $look) {
            $this->assertSame($country, Theme::query()->findOrFail($this->themes[$country]->id)->storefront_country);
        }
        $this->assertSame('SA', StorefrontResolver::fromConfig()->defaultCountry(), 'what names no market still belongs to the market it always belonged to');
    }

    /** What a copy of the app reads that was installed before there was a look: the groups it knows, in the market's own colour. */
    public function test_an_app_from_before_the_look_reads_the_colour_of_its_market_where_it_always_did(): void
    {
        foreach (self::LOOKS as $country => [$colour]) {
            $tokens = $this->getJson('/api/v1/theme/home', ['X-Storefront' => $country])->assertOk()->json('tokens');

            $this->assertSame($colour, $tokens['colors']['primary'], $country);
            foreach (['typography', 'layout', 'branding'] as $group) {
                $this->assertNotEmpty($tokens[$group], "{$country} {$group}");
            }
        }
    }

    /** @return array{experience: array<string, array<string, mixed>>} */
    private function look(string $colour, int $height): array
    {
        return ['experience' => ['light' => ['primary' => $colour], 'layout' => ['hero_height_mobile' => $height]]];
    }

    private function draftOf(string $country, string $colour, int $height): ThemeVersion
    {
        $draft = app(ThemeManager::class)->createDraftFrom(source: $this->themes[$country]->publishedVersion()->firstOrFail());
        $draft->update(['settings' => $this->look(colour: $colour, height: $height)]);

        return $draft;
    }

    /** @return array{0: string, 1: int} */
    private function lookOfTheApp(?string $country): array
    {
        $look = $this->getJson('/api/v1/theme/home', $country === null ? [] : ['X-Storefront' => $country])->assertOk()->json('tokens.experience');

        return [$look['light']['primary'], $look['layout']['hero_height_mobile']];
    }

    /** @return array{0: string, 1: int} */
    private function lookOfTheWebsite(string $country): array
    {
        $this->serveRequestFromStorefront(country: $country);
        $look = app(StorefrontThemeRenderer::class)->publishedGlobalSettings(manager: app(ThemeManager::class))['experience'];

        return [$look['light']['primary'], $look['layout']['hero_height_mobile']];
    }

    /** @param array<string, array{0: string, 1: int}> $looks */
    private function assertEveryMarketIsServed(array $looks): void
    {
        $this->assertSame($looks, collect($looks)->map(fn (array $look, string $country): array => $this->lookOfTheApp(country: $country))->all(), 'the app');
        $this->assertSame($looks, collect($looks)->map(fn (array $look, string $country): array => $this->lookOfTheWebsite(country: $country))->all(), 'the website');
    }
}

<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\App;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * F-05: the storefront of a request reaches the three theme endpoints the app calls, and never gets confused with the language.
 *
 * What already existed was a ROUTE-TABLE SCAN -- the theme routes declare the `storefront` middleware -- and a resolver exercised on
 * probe routes and on `/api/v1/storefronts`. The record said so in its own words: "No test requests a theme route itself with
 * X-Storefront and checks the Vary header or the bound context." A declared middleware is not a bound context: the renderer behind
 * these endpoints reads `StorefrontContext` through its own cache keys, and a scan cannot tell a context that arrived from one that
 * was ignored on the way.
 *
 * So this asks the endpoints, and it asks them the only question that can tell the difference: **two markets are given DIFFERENT
 * PUBLISHED THEMES**, and each answer is read for whose theme it is. A revision, a checksum and a spacer height tell them apart, so a
 * request answered out of the wrong market's theme fails on the figure rather than on a header.
 *
 * The three sources an API request can name a market by are each driven (`X-Storefront`, `?storefront=`, and the default when it names
 * none or names one this platform does not serve). The fourth, the path prefix, cannot be driven here and is not pretended to be: an
 * API address begins `api/v1/...` and no market's configured prefix can match it, so the path source belongs to the web routes and is
 * driven there ({@see \Tests\Feature\Catalogue\MarketPathProductPageTest}).
 */
class ThemeRoutesStorefrontTest extends TestCase
{
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const SAUDI_SPACER = 10;

    private const EMIRATI_SPACER = 20;

    /** The three endpoints the customer app calls for its theme. */
    private const ENDPOINTS = ['/api/v1/theme/version', '/api/v1/theme/home', '/api/v1/theme/sections?page=home'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->forgetWhatTheThemeResolverLearnt();

        // A theme that names no country is the DEFAULT market's, which is the shape every installation starts from.
        $this->giveStorefrontTheme(name: 'Saudi', country: null, revision: 1, spacerHeight: self::SAUDI_SPACER, page: 'offers', active: true);
        $this->giveStorefrontTheme(name: 'Emirati', country: 'AE', revision: 2, spacerHeight: self::EMIRATI_SPACER, page: 'offers', active: true);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /* ----------------------------------------------------------------------------------------- the context reaches the endpoints */

    public function test_the_header_decides_which_markets_theme_the_three_endpoints_answer(): void
    {
        self::assertSame(2, $this->revisionAnswered(['X-Storefront' => 'AE']), 'the version endpoint');
        self::assertSame(2, $this->homeRevisionAnswered(['X-Storefront' => 'AE']), 'the home endpoint');
        self::assertSame(self::EMIRATI_SPACER, $this->spacerAnswered(['X-Storefront' => 'AE']), 'the sections endpoint');

        self::assertSame(1, $this->revisionAnswered([]));
        self::assertSame(1, $this->homeRevisionAnswered([]));
        self::assertSame(self::SAUDI_SPACER, $this->spacerAnswered([]));
    }

    public function test_the_query_parameter_decides_it_too_and_beats_the_header(): void
    {
        self::assertSame(2, $this->revisionAnswered([], query: 'storefront=AE'));
        self::assertSame(self::EMIRATI_SPACER, $this->spacerAnswered([], query: 'storefront=AE'));

        // The resolver's own order, asserted where it matters rather than only on a probe route.
        self::assertSame(2, $this->revisionAnswered(['X-Storefront' => 'SA'], query: 'storefront=AE'));
    }

    public function test_a_request_that_names_no_market_or_names_one_we_do_not_serve_is_answered_the_default_markets_theme(): void
    {
        self::assertSame(1, $this->revisionAnswered([]));
        self::assertSame(1, $this->revisionAnswered(['X-Storefront' => 'ZZ']), 'a country this platform has no storefront for');
        self::assertSame(1, $this->revisionAnswered(['X-Storefront' => 'QA']), 'a configured country that is not open');
        self::assertSame(self::SAUDI_SPACER, $this->spacerAnswered(['X-Storefront' => 'ZZ']));
    }

    /** One market's theme is never served to another out of the renderer's cache, whichever order they ask in. */
    public function test_the_market_that_asks_second_is_not_answered_the_first_markets_theme(): void
    {
        self::assertSame(self::SAUDI_SPACER, $this->spacerAnswered([]));
        self::assertSame(self::EMIRATI_SPACER, $this->spacerAnswered(['X-Storefront' => 'AE']));
        self::assertSame(self::SAUDI_SPACER, $this->spacerAnswered([]), 'the Saudi answer came back out of a warm Emirati key');
    }

    /* --------------------------------------------------------------------------------------------------------------------- Vary */

    public function test_while_the_markets_are_on_each_theme_answer_says_it_varies_by_the_storefront_header_once(): void
    {
        foreach (self::ENDPOINTS as $endpoint) {
            $listed = $this->varyOf($endpoint, ['X-Storefront' => 'AE']);

            self::assertContains(StorefrontResolver::HEADER, $listed, "{$endpoint} does not say it varies by the storefront");
            self::assertCount(
                1,
                array_filter($listed, static fn (string $name): bool => strcasecmp($name, StorefrontResolver::HEADER) === 0),
                "{$endpoint} names the storefront header more than once, which is what two middlewares doing the same thing looks like",
            );
        }
    }

    /** The routes carry BOTH the resolver and the group's own Vary middleware, which is exactly the shape that could say it twice. */
    public function test_the_theme_routes_are_the_case_where_two_middlewares_could_each_add_the_header(): void
    {
        $route = app('router')->getRoutes()->getByName('api.v1.theme.version');

        self::assertNotNull($route);
        self::assertContains('storefront', $route->middleware());
        self::assertContains('storefront.vary', $route->gatherMiddleware());
    }

    public function test_while_the_markets_are_off_no_theme_answer_varies_by_the_storefront_and_every_one_is_the_platforms(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $this->forgetWhatTheThemeResolverLearnt();

        foreach (self::ENDPOINTS as $endpoint) {
            self::assertNotContains(StorefrontResolver::HEADER, $this->varyOf($endpoint, ['X-Storefront' => 'AE']), $endpoint);
        }

        self::assertSame(1, $this->revisionAnswered(['X-Storefront' => 'AE']), 'the header is not read while the markets are off');
        self::assertSame(self::SAUDI_SPACER, $this->spacerAnswered(['X-Storefront' => 'AE']));
    }

    /* ------------------------------------------------------------------------------------- the country is not the language */

    /**
     * `lang: sa` means ARABIC on these endpoints and has meant so since before the markets existed: installed app builds sent the
     * country code in the language header, and `APILocalizationMiddleware` folds `sa` to `ar` so they are not dropped out of their own
     * language. The markets must not have changed that, and the market must not be read out of it either -- the two inputs are
     * separate, and an installed app that still sends `lang: sa` is a SAUDI-SPEAKING app, not a Saudi market request.
     */
    public function test_the_language_header_still_means_a_language_and_names_no_market(): void
    {
        $this->getJson('/api/v1/theme/version', ['lang' => 'sa'])->assertOk();
        self::assertSame('ar', App::getLocale(), 'lang: sa stopped meaning Arabic');

        // And it chose no market: the answer is the default market's, which is what a request naming no market gets.
        self::assertSame(1, $this->revisionAnswered(['lang' => 'sa']));
        self::assertSame(2, $this->revisionAnswered(['lang' => 'sa', 'X-Storefront' => 'AE']), 'the market header still decides the market');
    }

    /** And the other way: naming a market says nothing about the language, so an Emirati request is not answered in Arabic. */
    public function test_the_market_header_names_no_language(): void
    {
        $before = App::getLocale();

        $this->getJson('/api/v1/theme/version', ['X-Storefront' => 'AE'])->assertOk();

        self::assertSame($before, App::getLocale(), 'the storefront header moved the locale');
    }

    /* ------------------------------------------------------------------------------------------------------------- the readings */

    /** @param array<string, string> $headers */
    private function revisionAnswered(array $headers, string $query = ''): int
    {
        return (int) $this->answer('/api/v1/theme/version', $headers, $query)['revision'];
    }

    /** @param array<string, string> $headers */
    private function homeRevisionAnswered(array $headers, string $query = ''): int
    {
        return (int) $this->answer('/api/v1/theme/home', $headers, $query)['revision'];
    }

    /** @param array<string, string> $headers */
    private function spacerAnswered(array $headers, string $query = ''): int
    {
        $sections = $this->answer('/api/v1/theme/sections?page=home', $headers, $query)['sections'];

        self::assertNotEmpty($sections, 'the sections endpoint answered no section, so it says nothing about whose theme it read');

        return (int) $sections[0]['settings']['height'];
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function answer(string $endpoint, array $headers, string $query = ''): array
    {
        $this->forgetWhatTheThemeResolverLearnt();

        // The headers are passed PER REQUEST and never through `withHeaders()`, which merges into the test client's default headers
        // and so keeps sending them for the rest of the test. A class like this one -- whose whole subject is what a request that
        // names NO market is answered -- would be green and worthless with a sticky `X-Storefront` left over from the line above.
        // Measured while writing it: with `withHeaders()`, the two tests that ask after an Emirati request were answered the EMIRATI
        // theme and both failed, which is how the trap was found rather than reasoned about.
        return $this->getJson($this->address($endpoint, $query), $headers)->assertOk()->json();
    }

    /**
     * @param  array<string, string>  $headers
     * @return list<string>
     */
    private function varyOf(string $endpoint, array $headers): array
    {
        $response = $this->getJson($this->address($endpoint), $headers)->assertOk();

        return array_values(array_filter(array_map(
            trim(...),
            explode(',', implode(',', $response->headers->all('vary'))),
        )));
    }

    private function address(string $endpoint, string $query = ''): string
    {
        if ($query === '') {
            return $endpoint;
        }

        return $endpoint . (str_contains($endpoint, '?') ? '&' : '?') . $query;
    }
}

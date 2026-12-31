<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ServeStorefrontPathPrefix;
use App\Services\Seo\StorefrontRobotsFile;
use App\Services\Storefront\StorefrontPathPrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Tests\Support\GivesTheRootItsFilesBack;
use Tests\Support\TokenStream;
use Tests\TestCase;

/**
 * The one `/robots.txt` this host serves, and the markets it has to speak for (a:445, THE FILE).
 *
 * Two things were wrong with it and one of them is live today.
 *
 * **The sitemap it advertises could not be fetched.** The file this repository ships ends `Sitemap: http://127.0.0.1:8000/sitemap.xml`, a
 * localhost address committed from somebody's dev install, so on an installation whose operator has never opened the SEO screen the sitemap
 * it names is unreachable. And an operator cannot maintain the line by hand even if they wanted to: the panel writes per-market sitemaps
 * named `sitemap-<stamp>-kw.xml`, where the stamp is `Str::slug(Carbon::now())` computed inside the generating call and recorded nowhere.
 *
 * **The panel's login is crawlable under every market's path.** `ServeStorefrontPathPrefix` takes a market's segment off the front of the
 * path and lets the router match the rest against the routes it already has -- there is no inbound list of what may be reached. The
 * `NOT_A_VISITOR_PAGE` list that the configuration's own comment describes as keeping the panel out of markets governs the paths the
 * application GENERATES, not the paths it SERVES. One case below drives the middleware to pin that asymmetry rather than argue it. So with
 * `gcc.storefronts.paths` on, `Disallow: /login/admin/` leaves the same screen open at `/ae/login/admin/`.
 *
 * Both are answered by one file that names every market's paths, since by the robots standard one host serves one robots file and the six
 * markets are prefixes on one host. The composition is a pure function of the file's text and is driven directly; `publish()` is driven once
 * against the real path, with the repository's own file put back afterwards. The panel's call site is proven structurally, by reading
 * `SiteMapController`'s tokens: `processGenerateAndDownload` crawls the site through `SitemapGenerator`, so no test calls it.
 */
final class TheRobotsFileNamesEveryMarketTest extends TestCase
{
    use GivesTheRootItsFilesBack;

    private const OPERATORS_FILE = "User-agent: *\nDisallow: /login/admin/\n";

    private const PUBLISHED = ['sitemap.xml', 'sitemap-2027-02-09-100000-ae.xml', 'sitemap-2027-02-09-100000-kw.xml'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://lavkoo.test']);
        $this->app->instance('request', Request::create('https://lavkoo.test/login/admin'));
        $this->rememberTheFilesOfTheRoot();
    }

    protected function tearDown(): void
    {
        $this->giveTheRootItsFilesBack();

        parent::tearDown();
    }

    public function test_the_platform_sitemap_is_advertised_at_this_installations_own_address(): void
    {
        $file = $this->compose(self::OPERATORS_FILE, ['sitemap.xml']);

        $this->assertContains('Sitemap: https://lavkoo.test/sitemap.xml', $this->linesOf($file));
    }

    public function test_each_published_market_sitemap_gets_a_line_of_its_own(): void
    {
        $lines = $this->linesOf($this->compose(self::OPERATORS_FILE, self::PUBLISHED));

        foreach (self::PUBLISHED as $published) {
            $this->assertContains("Sitemap: https://lavkoo.test/{$published}", $lines, "{$published} was published but is advertised nowhere");
        }
    }

    /** A sitemap is a file at the web root and no page of a market, so its address is the same one when the panel is open under a market's path. */
    public function test_a_sitemap_is_advertised_at_the_web_root_when_the_file_is_written_under_a_markets_path(): void
    {
        $this->serveMarketsUnderTheirPaths();

        $written = null;
        app(ServeStorefrontPathPrefix::class)->handle(
            Request::create('https://lavkoo.test/kw/admin/seo-settings/sitemap'),
            function () use (&$written) {
                $written = $this->linesOf($this->compose(self::OPERATORS_FILE, self::PUBLISHED));

                return response('served');
            },
        );

        $advertised = array_values(array_filter($written, static fn (string $line): bool => str_starts_with($line, 'Sitemap:')));
        $this->assertSame(array_map(static fn (string $file): string => "Sitemap: https://lavkoo.test/{$file}", self::PUBLISHED), $advertised);
    }

    public function test_a_stale_sitemap_line_is_replaced_rather_than_added_to(): void
    {
        $stale = "User-agent: *\nDisallow: /login/admin/\nSitemap: http://127.0.0.1:8000/sitemap.xml\n";

        $file = $this->compose($stale, ['sitemap.xml']);

        $this->assertStringNotContainsString('127.0.0.1', $file, 'the file still advertises a sitemap no crawler can fetch');
        $this->assertSame(1, substr_count($file, 'Sitemap:'), 'the stale line was left in place and a second one added beside it');
    }

    public function test_the_operators_own_directives_are_kept(): void
    {
        $operators = "User-agent: *\nDisallow: /login/admin/\nCrawl-delay: 10\nUser-agent: BadBot\nDisallow: /\n";

        $lines = $this->linesOf($this->compose($operators, ['sitemap.xml']));

        foreach (['User-agent: *', 'Disallow: /login/admin/', 'Crawl-delay: 10', 'User-agent: BadBot', 'Disallow: /'] as $line) {
            $this->assertContains($line, $lines, "the operator's own `{$line}` was dropped");
        }
    }

    public function test_regenerating_replaces_the_generated_lines_rather_than_stacking_a_second_block(): void
    {
        $this->serveMarketsUnderTheirPaths();

        $once = $this->compose(self::OPERATORS_FILE, self::PUBLISHED);
        $twice = $this->compose($once, self::PUBLISHED);

        $this->assertSame($once, $twice, 'generating twice does not give the file it gave once');
        $this->assertSame(1, substr_count($twice, StorefrontRobotsFile::BLOCK_OPENS));
        $this->assertStringNotContainsString('/ae/ae/', $twice, 'a mirrored path was mirrored again');
    }

    public function test_each_served_market_path_mirrors_what_the_root_disallows(): void
    {
        $this->serveMarketsUnderTheirPaths();

        $lines = $this->linesOf($this->compose(self::OPERATORS_FILE, ['sitemap.xml']));

        foreach (['sa', 'ae', 'kw'] as $path) {
            $this->assertContains("Disallow: /{$path}/login/admin/", $lines, "the panel's login is crawlable at /{$path}/login/admin/");
        }
    }

    public function test_an_operators_later_disallow_is_mirrored_too(): void
    {
        $this->serveMarketsUnderTheirPaths();

        $lines = $this->linesOf($this->compose(self::OPERATORS_FILE . "Disallow: /staff-only/\n", ['sitemap.xml']));

        $this->assertContains('Disallow: /ae/staff-only/', $lines, 'the mirrors are a fixed list rather than a reading of the file');
    }

    /**
     * A market-specific line the OPERATOR wrote is not mirrored again -- neither under its own market nor under any other.
     *
     * The generated block is stripped before the file's disallows are read, so a mirror this class wrote can never be re-read; this is the
     * case that is left, and it is a real one. An operator who wants one market locked down writes exactly this line, and turning it into
     * `/ae/ae/staff-only/` and `/kw/ae/staff-only/` would both lose their rule and publish two paths that mean nothing.
     */
    public function test_a_disallow_the_operator_wrote_under_a_market_is_not_mirrored_again(): void
    {
        $this->serveMarketsUnderTheirPaths();

        $file = $this->compose(self::OPERATORS_FILE . "Disallow: /ae/staff-only/\n", ['sitemap.xml']);

        $this->assertContains('Disallow: /ae/staff-only/', $this->linesOf($file), "the operator's own market rule was dropped");
        $this->assertStringNotContainsString('/ae/ae/', $file, 'a market path was put in front of a path that already names that market');
        $this->assertStringNotContainsString('/kw/ae/', $file, "one market's rule was republished as another market's");
    }

    public function test_with_the_market_paths_switched_off_no_market_is_disallowed(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.paths.enabled' => false]);

        $file = $this->compose(self::OPERATORS_FILE, ['sitemap.xml']);

        $this->assertStringNotContainsString('/ae/', $file, 'a market path is disallowed although no market answers under one');
        $this->assertContains('Sitemap: https://lavkoo.test/sitemap.xml', $this->linesOf($file));
    }

    /**
     * Why the mirrors exist, pinned by driving the middleware rather than argued from a comment: the prefix is taken off and the rest is
     * matched against the routes the application already has, panel included.
     */
    public function test_the_panels_login_is_served_under_a_market_path(): void
    {
        $this->serveMarketsUnderTheirPaths();

        $reached = null;
        app(ServeStorefrontPathPrefix::class)->handle(
            Request::create('https://lavkoo.test/ae/login/admin/some-token'),
            function (Request $request) use (&$reached) {
                $reached = $request->path();

                return response('served');
            },
        );

        $this->assertSame('login/admin/some-token', $reached, 'the market prefix is not stripped, so the mirrors below guard nothing');
    }

    public function test_the_file_is_rewritten_in_place_at_the_path_every_writer_uses(): void
    {
        $path = StorefrontRobotsFile::path();
        $before = File::exists($path) ? File::get($path) : null;

        try {
            File::put($path, self::OPERATORS_FILE);

            $this->assertTrue(app(StorefrontRobotsFile::class)->publish(sitemapFileNames: ['sitemap.xml']));
            $this->assertContains('Sitemap: https://lavkoo.test/sitemap.xml', $this->linesOf((string) File::get($path)));
        } finally {
            $before === null ? File::delete($path) : File::put($path, $before);
        }
    }

    public function test_a_file_that_is_not_there_is_not_invented(): void
    {
        $path = StorefrontRobotsFile::path();
        $before = File::exists($path) ? File::get($path) : null;

        try {
            File::delete($path);

            $this->assertFalse(app(StorefrontRobotsFile::class)->publish(sitemapFileNames: ['sitemap.xml']));
            $this->assertFalse(File::exists($path), 'a robots file nobody asked for was created');
        } finally {
            if ($before !== null) {
                File::put($path, $before);
            }
        }
    }

    public function test_every_writer_of_this_file_takes_its_path_from_one_place(): void
    {
        $writers = [
            'app/Http/Controllers/Admin/Settings/SEOSettingsController.php',
            'app/Traits/InstallationTrail.php',
        ];

        foreach ($writers as $writer) {
            $code = (string) file_get_contents(base_path($writer));

            $this->assertStringContainsString('StorefrontRobotsFile::path()', $code, "{$writer} does not take the robots path from the one place that defines it");
            $this->assertStringNotContainsString("public_path('robots.txt')", $code, "{$writer} still builds the robots path itself, so two writers can edit two files");
        }
    }

    /**
     * The panel's upload advertises every sitemap it published, read off `SiteMapController`'s tokens.
     *
     * Structural because `processGenerateAndDownload` crawls the whole site through `SitemapGenerator`. It is not a search for a method
     * name: it requires the call to stand inside that method and to be given the SAME variable the published per-market files were
     * collected into, so advertising a different list -- or an empty one -- is not a green test.
     */
    public function test_the_panels_upload_advertises_every_sitemap_it_published(): void
    {
        $file = base_path('app/Services/Seo/PlatformSitemap.php');
        $stream = TokenStream::of((string) file_get_contents($file), $file);
        $owner = 'App\\Services\\Seo\\PlatformSitemap::writeFiles';

        $collectedInto = null;
        $advertised = null;

        foreach ($stream->tokens as $index => $token) {
            if ($token['owner'] !== $owner) {
                continue;
            }

            if ($token['id'] === T_VARIABLE && $stream->text($index + 1) === '=' && $this->assignmentCalls($stream, $index, 'files')) {
                $collectedInto = $token['text'];
            }

            if ($stream->isArrow($index) && $stream->text($index + 1) === 'publish' && $stream->text($index + 2) === '(') {
                $arguments = array_map(
                    static fn (array $argument): string => $argument['text'],
                    array_slice($stream->tokens, $index + 3, $stream->closingParenthesis($index + 2) - $index - 3),
                );
                $advertised = implode('', $arguments);
            }
        }

        $this->assertNotNull($collectedInto, 'the per-market sitemaps are not collected into a variable, so nothing can be advertised from them');
        $this->assertNotNull($advertised, 'the upload publishes sitemaps and tells the robots file about none of them');
        $this->assertStringContainsString("'sitemap.xml'", $advertised, 'the platform sitemap is not advertised');
        $this->assertStringContainsString($collectedInto, $advertised, "the robots file is given something other than the {$collectedInto} that was actually published");
    }

    /**
     * The file this repository ships names no address that only answers on the machine it was committed from.
     *
     * Asserted over the whole file rather than over its `Sitemap:` lines alone, because the file no longer HAS one -- a loop over those
     * lines would now pass by running zero times, which is the shape of a test that cannot fail.
     */
    public function test_the_file_this_repository_ships_advertises_no_unreachable_address(): void
    {
        $shipped = (string) file_get_contents(base_path('public/robots.txt'));

        $this->assertStringContainsString('User-agent:', $shipped, 'the shipped robots file is not a robots file, so what it names proves nothing');

        foreach (['127.0.0.1', 'localhost', '::1', '0.0.0.0'] as $unreachable) {
            $this->assertStringNotContainsString($unreachable, $shipped, "the shipped robots file names {$unreachable}, which no crawler can reach");
        }
    }

    /** Whether the statement starting at an assignment calls a method, however many names stand between the variable and the arrow. */
    private function assignmentCalls(TokenStream $stream, int $index, string $method): bool
    {
        for ($at = $index + 2; $stream->id($at) !== null && $stream->text($at) !== ';'; $at++) {
            if ($stream->isArrow($at) && $stream->text($at + 1) === $method && $stream->text($at + 2) === '(') {
                return true;
            }
        }

        return false;
    }

    private function serveMarketsUnderTheirPaths(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.paths.enabled' => true,
            'gcc.storefronts.countries.AE.active' => true,
            'gcc.storefronts.countries.KW.active' => true,
        ]);

        $this->assertTrue(app(StorefrontPathPrefix::class)->isEnabled(), 'the paths switch did not take, so the cases below would prove nothing');
    }

    /** @param list<string> $sitemapFileNames */
    private function compose(string $content, array $sitemapFileNames): string
    {
        return app(StorefrontRobotsFile::class)->advertising(content: $content, sitemapFileNames: $sitemapFileNames);
    }

    /** @return list<string> */
    private function linesOf(string $file): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/', $file) ?: [])));
    }
}

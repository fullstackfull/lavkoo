<?php

namespace Tests\Feature\Storefront;

use Illuminate\Support\Env;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/**
 * The address a shared page carries: `og:url` and `twitter:url`, the value every crawler, chat app and social card reads as the page's
 * permanent name.
 *
 * The theme built those two from `{{ env('APP_URL') }}` in twenty places -- the meta partial that `layouts/front-end/app.blade.php`
 * includes on every storefront page, and nine pages that extend that same layout and push a second copy of their own. **An `env()` call in a
 * rendered view returns null on any install whose config is cached**, because `LoadEnvironmentVariables` returns early when
 * `configurationIsCached()` and the `.env` file is then never read into the process at all
 * (`vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/LoadEnvironmentVariables.php`). `php artisan config:cache` is the documented
 * production step and `php artisan optimize:clear` -- this project's own cache command -- exists because installs run cached. So the live
 * platform has been serving `<meta property="og:url" content="">` on every shared page: not the wrong address, no address.
 *
 * The replacement is `url()->current()`, which is also what the theme already did everywhere a page had a name to give: the blog, product and
 * shop partials each build their share URL from `route(...)`. Twenty reads of a dead global were the exception, not the rule, which is why the
 * census below accepts either and refuses only a value that cannot name a page.
 *
 * What is proven here by rendering, and what is not. The partial is rendered through `VIEW_FILE_NAMES`, so this drives the same file the
 * layout includes, and the third test clears `APP_URL` out of the environment repository to reproduce exactly the state a config-cached
 * install boots in. The nine pages that push their own copy are proven by the census and not by a render: each extends the layout and declares
 * its tags inside `@push('css_or_js')`, which only produces output through a full page render, and those pages need a controller's worth of
 * view data. The census is a weaker instrument than a render, and it is named as such -- but it is not a grep for a string: it reads the
 * expression inside every share-url tag in all 266 of the theme's templates and requires each one to be a call that can name a page.
 */
final class TheShareUrlNamesThePageTest extends TestCase
{
    use BuildsStorefrontCatalog;

    /** The expressions a share URL may be built from: this page's own address, or a named route's. Anything else cannot name the page being shared. */
    private const MAY_NAME_A_PAGE = ['url()->current()', 'route('];

    /** Every share-url tag the theme had when this was measured: 20 through `url()->current()` and 8 through `route(...)`. A template may be added, so the count may only grow. */
    private const SHARE_URLS_IN_THE_THEME = 28;

    /** Enough of the platform's head for the partial's fallback branches; none of it is a URL, so nothing here can stand in for the value under test. */
    private const PLATFORM_HEAD = [
        'default_meta_content' => null,
        'meta_title' => 'Lavkoo',
        'meta_description' => 'A shop',
        'web_logo' => ['path' => 'logo.png'],
    ];

    private ?string $appUrlBeforeThisTest = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::addLocation(resource_path('themes/default'));

        $this->appUrlBeforeThisTest = Env::get('APP_URL');
    }

    protected function tearDown(): void
    {
        if ($this->appUrlBeforeThisTest !== null) {
            Env::getRepository()->set('APP_URL', $this->appUrlBeforeThisTest);
        }

        parent::tearDown();
    }

    public function test_the_share_url_names_the_page_it_was_served_from(): void
    {
        $head = $this->theHeadServedAt('http://lavkoo.test/offers');

        $this->assertSame('http://lavkoo.test/offers', $this->shareUrlIn($head, 'og:url'), 'the page a crawler is told to index is not the page it was served');
        $this->assertSame('http://lavkoo.test/offers', $this->shareUrlIn($head, 'twitter:url'), 'the two share URLs of one page disagree');
    }

    public function test_a_second_page_of_the_same_shop_gets_a_share_url_of_its_own(): void
    {
        $offers = $this->shareUrlIn($this->theHeadServedAt('http://lavkoo.test/offers'), 'og:url');
        $contact = $this->shareUrlIn($this->theHeadServedAt('http://lavkoo.test/contacts'), 'og:url');

        $this->assertSame('http://lavkoo.test/offers', $offers);
        $this->assertSame('http://lavkoo.test/contacts', $contact);
        $this->assertNotSame($offers, $contact, 'every page of the shop is shared under one address, so a crawler reads them all as the same object');
    }

    /**
     * The install the defect ships on: config cached, so no `.env` was ever read and `env()` answers null for everything.
     *
     * The precondition is asserted rather than assumed. If a future dotenv made `clear()` a no-op, `env('APP_URL')` would keep answering and
     * this test would pass while proving nothing about the install it is named for.
     */
    public function test_the_share_url_survives_a_config_cached_install_that_read_no_env_file(): void
    {
        Env::getRepository()->clear('APP_URL');

        $this->assertNull(env('APP_URL'), 'the environment still answers APP_URL, so this is not the state a config-cached install boots in');

        $head = $this->theHeadServedAt('http://lavkoo.test/offers');

        $this->assertSame('http://lavkoo.test/offers', $this->shareUrlIn($head, 'og:url'), 'the shared page carries no address on a config-cached install');
        $this->assertNotSame('', $this->shareUrlIn($head, 'og:url'));
        $this->assertNotSame('', $this->shareUrlIn($head, 'twitter:url'));
    }

    /**
     * Every share URL in the theme, read as an expression rather than as text: each must be a call that can name a page.
     *
     * This is what stands behind the nine pages no test renders. It fails the moment any of the twenty goes back to reading a global, and it
     * cannot pass by finding nothing: the count it found when the twenty were fixed is pinned as a floor.
     */
    public function test_every_share_url_in_the_theme_is_built_from_the_request_or_the_router(): void
    {
        $built = [];
        $cannotNameAPage = [];

        foreach ($this->themeTemplates() as $template) {
            preg_match_all(
                '/<meta\s+(?:property|name)="(og:url|twitter:url)"\s+content="\{\{(.*?)\}\}"/',
                (string) file_get_contents($template),
                $tags,
                PREG_SET_ORDER,
            );

            foreach ($tags as [, $tag, $expression]) {
                $expression = trim($expression);
                $built[] = $expression;

                if (!array_filter(self::MAY_NAME_A_PAGE, static fn (string $call): bool => str_contains($expression, $call))) {
                    $cannotNameAPage[] = sprintf('%s %s => {{ %s }}', str_replace(resource_path('themes') . '/', '', $template), $tag, $expression);
                }
            }
        }

        $this->assertSame([], $cannotNameAPage, "these share URLs cannot name the page they are on:\n" . implode("\n", $cannotNameAPage));
        $this->assertGreaterThanOrEqual(
            self::SHARE_URLS_IN_THE_THEME,
            count($built),
            'fewer share URLs than when this was measured, so the scan is reading less of the theme than it was written against',
        );
    }

    /** @return list<string> */
    private function themeTemplates(): array
    {
        $templates = glob(resource_path('themes') . '/{,*/,*/*/,*/*/*/,*/*/*/*/,*/*/*/*/*/}*.blade.php', GLOB_BRACE) ?: [];

        $this->assertGreaterThan(200, count($templates), 'the theme scan found almost no templates, so it would pass whatever the theme says');

        return $templates;
    }

    /** The partial the storefront layout includes, rendered for a request served at one address -- the route a page's head actually takes. */
    private function theHeadServedAt(string $url): string
    {
        $this->serveAsHttpRequest($url);

        return view(VIEW_FILE_NAMES['robots_meta_content_partials'], ['web_config' => self::PLATFORM_HEAD])->render();
    }

    /** The rendered value, or null when the tag is not there at all -- which is not the same finding as an empty one. */
    private function shareUrlIn(string $head, string $tag): ?string
    {
        preg_match('/<meta\s+(?:property|name)="' . preg_quote($tag, '/') . '"\s+content="([^"]*)"/', $head, $matches);

        return $matches[1] ?? null;
    }
}

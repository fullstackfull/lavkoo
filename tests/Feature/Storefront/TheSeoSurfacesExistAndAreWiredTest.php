<?php

namespace Tests\Feature\Storefront;

use App\Services\Seo\RedirectResolverService;
use App\Services\Seo\SeoAuditService;
use App\Services\Seo\SeoMetaResolver;
use App\Services\Seo\SeoTagRenderer;
use App\Services\Seo\SeoTemplateRenderer;
use App\Services\Seo\SitemapHreflangGenerator;
use App\Services\Seo\SlugRedirectSuggester;
use App\Services\Seo\StorefrontSeo;
use App\Services\Seo\StorefrontSitemap;
use App\Services\Seo\StructuredDataBuilder;
use App\View\Composers\ProductSeoSupplementComposer;
use App\Http\Middleware\ApplySeoRedirects;
use App\View\Composers\SeoHeadComposer;
use FilesystemIterator;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A1-V2's first criterion: the SEO surfaces exist at all.
 *
 * It lives in the Storefront directory and not an Seo one of its own because that is the group CI runs on MySQL 8, MariaDB and in strict
 * mode (`CiEveryTestDirectoryRunsOnARealEngineTest` refuses a directory that only ever sees SQLite), and because A1-V2 is a storefront card.
 *
 * It had stayed CODED on a measurement rather than a doubt -- "no test names any of these classes or mentions hreflang, a sitemap, a
 * canonical tag or the redirect rules", so a whole-suite run proved nothing about them. The requirement of this card is to give the SEO
 * that EXISTS a market dimension, and a criterion that nothing holds cannot tell the difference between SEO that was removed and SEO
 * that was never market-scoped. This is the floor under it.
 *
 * Wiring is what is asserted, not output: the lesson `ProductSeoSupplementComposer`'s own docblock records is that the renderer, the
 * resolver and the schema builder were all built AND tested while a live product page carried no canonical, no hreflang and no
 * structured data, because nothing included them. So the composer must be BOUND to the view, the view must be INCLUDED by the theme,
 * and the redirect middleware must be IN the web group -- each of which is the step that was missing.
 */
class TheSeoSurfacesExistAndAreWiredTest extends TestCase
{
    private const PRODUCT_TEMPLATE = 'resources/themes/default/web-views/products/details.blade.php';

    public function test_the_seo_services_exist_and_the_container_can_build_each_one(): void
    {
        foreach ([
            SeoTagRenderer::class, StructuredDataBuilder::class, SeoMetaResolver::class, SeoTemplateRenderer::class,
            RedirectResolverService::class, SeoAuditService::class, SlugRedirectSuggester::class, SitemapHreflangGenerator::class,
            StorefrontSeo::class, StorefrontSitemap::class,
        ] as $service) {
            $this->assertInstanceOf($service, app($service), $service . ' is named by A1-V2 and the container cannot build it');
        }
    }

    public function test_the_renderer_emits_a_canonical_and_one_alternate_per_language(): void
    {
        $rendered = app(SeoTagRenderer::class)->renderCanonicalAndAlternates(
            'https://example.test/product/vitamin-c',
            ['en' => 'https://example.test/en/product/vitamin-c', 'ar' => 'https://example.test/ar/product/vitamin-c'],
        );

        $this->assertStringContainsString('rel="canonical"', $rendered);
        $this->assertStringContainsString('https://example.test/product/vitamin-c', $rendered);
        $this->assertStringContainsString('hreflang="en"', $rendered);
        $this->assertStringContainsString('hreflang="ar"', $rendered);
        $this->assertSame(3, substr_count($rendered, 'rel="alternate"'), 'one alternate per language, plus the x-default that names which one a search engine falls back to');
        $this->assertSame(1, substr_count($rendered, 'hreflang="x-default"'));
        $this->assertStringContainsString('hreflang="x-default" href="https://example.test/en/product/vitamin-c"', $rendered, 'x-default must name the FIRST alternate, which is the language the list leads with');
    }

    public function test_a_canonical_url_is_escaped_rather_than_written_into_the_head_as_given(): void
    {
        $rendered = app(SeoTagRenderer::class)->renderCanonicalAndAlternates('https://example.test/p?a=1&b="><script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringContainsString('&amp;', $rendered);
    }

    public function test_the_structured_data_builder_describes_a_product_as_a_product(): void
    {
        $schema = app(StructuredDataBuilder::class)->product(['name' => 'Vitamin C 500mg', 'description' => 'Sixty tablets.', 'url' => 'https://example.test/product/vitamin-c']);

        $this->assertSame('https://schema.org', $schema['@context'] ?? null);
        $this->assertSame('Product', $schema['@type'] ?? null);
        $this->assertSame('Vitamin C 500mg', $schema['name'] ?? null);

        $rendered = app(SeoTagRenderer::class)->renderJsonLd($schema);
        $this->assertStringContainsString('application/ld+json', $rendered);
    }

    /**
     * The step that was missing when the page carried no tags although everything that makes them existed: the composer is bound to the
     * view, and the theme's product template includes that view.
     */
    public function test_the_product_pages_seo_view_is_composed_and_the_theme_includes_it(): void
    {
        $events = app('events');
        $this->assertTrue($events->hasListeners('composing: seo.product-supplement'), 'nothing composes the product page\'s SEO view, so the page would carry no canonical and no hreflang');
        $this->assertTrue($events->hasListeners('composing: seo.head'), 'nothing composes the shared SEO head view');

        $template = (string) file_get_contents(base_path(self::PRODUCT_TEMPLATE));
        $this->assertStringContainsString('seo.product-supplement', $template, 'the theme no longer includes the SEO supplement, so the tags are built and never emitted');

        foreach ([ProductSeoSupplementComposer::class, SeoHeadComposer::class] as $composer) {
            $this->assertInstanceOf($composer, app($composer));
        }
    }

    public function test_the_redirect_middleware_is_in_the_web_group_and_not_merely_present(): void
    {
        $this->assertContains(
            ApplySeoRedirects::class,
            app('router')->getMiddlewareGroups()['web'] ?? [],
            'the SEO redirect middleware is not in the web group, so no 301 or 302 rule is ever applied',
        );
    }

    public function test_the_admin_sitemap_and_robots_surfaces_are_routable(): void
    {
        $names = collect(Route::getRoutes()->getRoutesByName())->keys();

        $this->assertNotEmpty($names->filter(static fn (string $name): bool => str_contains($name, 'sitemap'))->all(), 'no named route serves or generates a sitemap');
        $this->assertNotEmpty($names->filter(static fn (string $name): bool => str_contains($name, 'robots'))->all(), 'no named route governs robots');
    }

    /**
     * The card says in writing that `SitemapHreflangGenerator` "is on main and nothing calls it". Measured on this head: that is STALE
     * -- `StorefrontSitemap` and `StorefrontSeo` both take it as a constructor dependency, so the generator is wired into the per-market
     * sitemap and the per-market canonical. Pinned in that direction, so the day it goes back to being orphaned this fails and says so.
     */
    public function test_the_sitemap_hreflang_generator_is_used_by_the_per_market_sitemap_and_canonical(): void
    {
        $callers = [];
        foreach ([...$this->phpFilesUnder('app'), ...$this->phpFilesUnder('routes')] as $file) {
            if (str_ends_with($file, 'SitemapHreflangGenerator.php')) {
                continue;
            }
            if (str_contains((string) file_get_contents($file), 'SitemapHreflangGenerator')) {
                $callers[] = str_replace(base_path() . '/', '', $file);
            }
        }
        sort($callers);

        $this->assertSame(
            ['app/Services/Seo/StorefrontSeo.php', 'app/Services/Seo/StorefrontSitemap.php'],
            array_values(array_unique($callers)),
            'the hreflang generator\'s callers changed: A1-V2\'s card records who uses it and should be updated',
        );
    }

    /** @return list<string> */
    private function phpFilesUnder(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}

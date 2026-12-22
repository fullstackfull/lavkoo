<?php

namespace App\Services\Seo;

use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Models\RobotsMetaContent;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;

/**
 * The title, description and share image a market falls back to when the page being shown has no row of its own (A1-V2).
 *
 * `RobotsMetaContentRepository` already answers the PAGE's row in the market being served. This class answers the other half, and it exists
 * for one reason: the fallback row is not read on the page's route at all. `AppServiceProvider` reads it AT BOOT, bakes it into
 * `$web_config['default_meta_content']` and shares that array with every view -- and boot is before the `storefront` middleware, so the row
 * baked in is the default market's whichever market the request turns out to be for. The array is already built by the time a controller
 * runs, so nothing a controller or the repository does can correct it. A view composer re-dresses it when the view is RENDERED, which is
 * after the middleware; this is that correction, and the part of it worth testing without rendering anything.
 *
 * **The default market is deliberately left alone**, and the reason is not the same as {@see \App\Services\Theme\StorefrontBrand}'s. There,
 * the global settings ARE the default market's brand. Here, the row boot baked in IS the default market's row -- the boot read is narrowed
 * to it -- so dressing the default market would be the same read performed twice, under a lock-free cache, to the same answer.
 *
 * A market with no fallback row of its own keeps the one boot baked in, which is the platform's. That is the intended fallback and not a
 * gap: a market that has not been given its own words shows the platform's words, exactly as it does today.
 */
#[Singleton]
final class StorefrontPageMeta
{
    /** The `page_name` whose row is the website's fallback head, as `AppServiceProvider` and the theme partial both spell it. */
    public const FALLBACK_PAGE = 'default';

    /** The key the website's shared settings array holds it under, which is not a `robots_meta_contents` column name. */
    public const CONFIG_KEY = 'default_meta_content';

    /** @var array<string, RobotsMetaContent|null> each market's fallback row, for the life of this request */
    private array $fallback = [];

    /** Whether a market can have page words of its own at all. Nothing is read while storefronts are off. */
    public function isEnabled(): bool
    {
        return (bool) config('gcc.storefronts.enabled', false);
    }

    /**
     * The fallback row of the market in force, or null when the row boot baked in is already the right one.
     *
     * There is no `$country` parameter on purpose. Which rows this market may read is `StorefrontMarketRows`' rule, applied inside the
     * repository against the context in force, so asking for another market's row means serving in that market -- which is what
     * {@see StorefrontContext::serve()} is for, and what a request does anyway. A second way in would be a second copy of the rule.
     */
    public function fallbackRow(): ?RobotsMetaContent
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $market = $this->marketToDress();

        if ($market === null) {
            return null;
        }

        // `??=` would treat a market with NO row as nothing cached and query again -- and this is called once per view, so a page with a
        // layout and its partials would ask twenty times for the same absent row.
        if (!array_key_exists($market, $this->fallback)) {
            $this->fallback[$market] = app(RobotsMetaContentRepositoryInterface::class)
                ->getFirstWhere(params: ['page_name' => self::FALLBACK_PAGE]);
        }

        return $this->fallback[$market];
    }

    /** Whether this market shows a fallback head of its own at all: what a reader asks before it does any work. */
    public function overridesAnything(): bool
    {
        return $this->fallbackRow() !== null;
    }

    /**
     * The website's shared settings array, carrying the fallback head of the market being served.
     *
     * A market with nothing of its own gets the array back UNCHANGED, which is every market today and every market while storefronts are off.
     *
     * @param array<string, mixed> $webConfig
     * @return array<string, mixed>
     */
    public function dress(array $webConfig): array
    {
        $row = $this->fallbackRow();

        if ($row === null) {
            return $webConfig;
        }

        $webConfig[self::CONFIG_KEY] = $row;

        return $webConfig;
    }

    /** Forgets what was read, for a test that writes a row after something has already asked. */
    public function flush(): void
    {
        $this->fallback = [];
    }

    /**
     * The market whose row should replace the baked-in one: the one in force, unless it is the default market or not a configured market
     * at all. A panel and a queue see no storefront, so they read the default market here -- and get the array back untouched, which is
     * the platform's own head, the one they have always shown.
     */
    private function marketToDress(): ?string
    {
        $resolver = StorefrontResolver::fromConfig();
        $code = strtoupper(trim((string) StorefrontContext::current()->storefront));

        return $code !== $resolver->defaultCountry() && in_array($code, $resolver->configuredCountries(), true) ? $code : null;
    }
}

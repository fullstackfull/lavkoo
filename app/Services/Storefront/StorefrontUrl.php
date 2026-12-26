<?php

namespace App\Services\Storefront;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\URL;

/**
 * The address of one page in one storefront (B-17). One web domain carries the six markets under the paths recorded in
 * docs/gcc/DECISIONS.md — `/sa`, `/ae`, `/kw`, `/qa`, `/bh`, `/om` — and the path of each is the `path` of its entry in
 * config('gcc.storefronts.countries'), never a literal written anywhere else.
 *
 * Every surface that has to name a storefront's page asks this one service: the canonical link, the hreflang alternates and the
 * sitemap. Nothing else builds such a URL, so the day the prefix changes, one method changes.
 *
 * The default storefront keeps the bare address it has today, here as everywhere else in the storefront code, and while
 * storefronts are switched off every URL is returned exactly as it was given.
 *
 * The address given may already be a market's own: every link a page generates while it is served under `/kw` carries that market
 * ({@see StorefrontPathPrefix}). So a page has one address per storefront wherever it is asked from: the market it was given in is taken
 * off before the one asked for is put on, and never put in front of it.
 */
#[Singleton]
final class StorefrontUrl
{
    /**
     * The storefront form of a platform URL: the page's own address in that storefront.
     *
     * Only a market a visitor can actually reach gets a segment of its own. A market that is switched off answers nothing under its
     * path, so naming that address would publish a link to a page that does not exist; it takes the platform address, which is what a
     * country this installation does not serve has always taken.
     *
     * A URL that does not belong to this installation is left exactly as it is.
     */
    public function of(string $url, ?string $country = null): string
    {
        $resolver = StorefrontResolver::fromConfig();

        if (!$resolver->isEnabled() || !$this->isOfThisInstallation($url)) {
            return $url;
        }

        $code = strtoupper(trim((string) ($country ?? StorefrontContext::current()->storefront)));

        return $this->under(url: $url, segment: $this->hasAnAddressOfItsOwn(country: $code) ? '/' . $this->pathOf(country: $code) : '');
    }

    /** Whether the pages of this market stand under its own path: one a visitor can reach, and not the one the bare addresses belong to. */
    public function hasAnAddressOfItsOwn(string $country): bool
    {
        $resolver = StorefrontResolver::fromConfig();

        return $country !== $resolver->landingStorefront() && in_array($country, $resolver->reachableCountries(), true);
    }

    /**
     * This installation's own root, with no market in it: the scheme and the host the request came to, and the sub-directory the
     * installation is served from when it has one.
     *
     * `url('/')` is not that root while a page is served under a market's path, because the market is given back to every path the
     * application generates there, the root included.
     */
    public function root(): string
    {
        return rtrim(URL::formatRoot(URL::formatScheme()), '/');
    }

    public function isOfThisInstallation(string $url): bool
    {
        return $url === $this->root() || str_starts_with($url, $this->root() . '/');
    }

    /** The first path segment a storefront answers to, as its configuration records it. */
    public function pathOf(string $country): string
    {
        $countries = (array) config('gcc.storefronts.countries');
        $code = strtoupper(trim($country));

        return (string) ($countries[$code]['path'] ?? strtolower($code));
    }

    /** The same page with this segment straight after the root, in the place of whatever market its address names. */
    private function under(string $url, string $segment): string
    {
        $page = substr($url, strlen($this->root()));

        if ($segment !== '' && ($page === $segment || str_starts_with($page, $segment . '/') || str_starts_with($page, $segment . '?'))) {
            return $url;
        }

        $bare = $this->withoutAnyMarket(page: $page);

        return $this->root() . $segment . ($segment !== '' && $bare === '/' ? '' : $bare);
    }

    /**
     * The page behind the segment of whatever market its address begins with. A market that is switched off counts as well, because its
     * segment names no page of any other market. While no page is served under a market's path there is nothing to take off.
     */
    private function withoutAnyMarket(string $page): string
    {
        $markets = array_map(strval(...), array_keys((array) config('gcc.storefronts.countries')));

        if (
            !config('gcc.storefronts.paths.enabled')
            || preg_match('~^/([^/?#]+)(.*)$~s', $page, $parts) !== 1
            || !in_array(strtolower($parts[1]), array_map($this->pathOf(...), $markets), true)
        ) {
            return $page;
        }

        return str_starts_with($parts[2], '?') ? '/' . $parts[2] : $parts[2];
    }
}

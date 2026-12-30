<?php

namespace App\Services\Seo;

use App\Models\Redirect;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * When an entity's slug changes, the old public URL 404s and its accumulated SEO value is lost.
 * This creates the 301 that preserves it.
 *
 * Deliberately explicit (called from the places that change a slug) rather than a model observer:
 * the 6Valley product/category writers are large and partly duplicated, and a silent global hook
 * would fire in imports, seeders and bulk updates too. Callers opt in.
 */
class SlugRedirectSuggester
{
    private const TABLE = 'redirects';

    /** URL path patterns per entity type. {slug} is substituted. */
    private const PATTERNS = [
        'product'  => '/product/{slug}',
        'category' => '/products?category_id={slug}',
        'brand'    => '/brand/{slug}',
        'vendor'   => '/vendor-shop/{slug}',
        'blog'     => '/blog/{slug}',
    ];

    public function __construct(private readonly StorefrontMarketRows $markets)
    {
    }

    /**
     * Create a 301 from the old slug's path to the new one, in the market the entity belongs to.
     *
     * No-ops (returns null) when: the slug did not really change, the entity type has no known URL
     * pattern, the table is missing, or a rule for that source already exists — so it is safe to
     * call unconditionally after any save.
     *
     * `$market` is the market of the thing whose slug changed, and it matters because the rules are READ per market
     * (`ApplySeoRedirects`): `/product/x` means a different page in each storefront, so a rule made for a Kuwaiti product and left
     * unmarked is served to SAUDI shoppers -- for a product that is not theirs -- while Kuwait, whose product it was, goes on
     * answering 404. An entity that names no market, and every caller of a platform-wide thing (a brand, a category), passes null and
     * gets exactly the unmarked rule this made before; so does every installation with storefronts switched off or the column unbuilt,
     * because the stamp comes from `StorefrontMarketRows` and it answers nothing in either state.
     */
    public function suggest(string $entityType, ?string $oldSlug, ?string $newSlug, ?string $market = null): ?Redirect
    {
        $oldSlug = trim((string) $oldSlug);
        $newSlug = trim((string) $newSlug);

        if ($oldSlug === '' || $newSlug === '' || $oldSlug === $newSlug) {
            return null;
        }
        if (!isset(self::PATTERNS[$entityType])) {
            return null;
        }
        if (!Schema::hasTable('redirects')) {
            return null;
        }

        $from = str_replace('{slug}', $oldSlug, self::PATTERNS[$entityType]);
        $to   = str_replace('{slug}', $newSlug, self::PATTERNS[$entityType]);

        $stamp = $market === null ? null : $this->markets->stampFor(self::TABLE, $market);
        $rulesForThatPath = Redirect::query()->where('from_path', $from);

        if ($stamp !== null) {
            // The same market the rule would be made in, so another market's rule for the same path does not stand in for this one -- and,
            // because the unmarked rows are the default market's, an older unmarked rule still stops a second default-market rule.
            $rulesForThatPath = $this->markets->narrow($rulesForThatPath, self::TABLE, $stamp);
        }

        if ($rulesForThatPath->exists()) {
            return null; // never overwrite a rule an admin may have customized
        }

        $redirect = Redirect::create([
            'from_path'       => $from,
            'to_path'         => $to,
            'status_code'     => 301,
            'match_type'      => 'exact',
            'is_active'       => true,
            'note'            => 'Auto-created after a ' . $entityType . ' slug change',
            'created_by_type' => 'system',
        ] + ($stamp === null ? [] : [StorefrontMarketRows::COLUMN => $stamp]));

        Cache::forget(Redirect::ACTIVE_CACHE_KEY);

        return $redirect;
    }
}

<?php

namespace App\Services\Theme;

use App\Services\Markets\DayOfTheMarket;
use App\Services\Profiles\ProfilesInTheApp;
use App\Services\Theme\Components\ComponentLibrary;
use Illuminate\Support\Carbon;

/**
 * Where a section's DATA comes from, named per instance.
 *
 * A section payload carries a section's LOOK — settings, blocks, cards. Its products, categories
 * and vendors live behind the catalogue APIs, and which endpoint applies depends on what the
 * merchant chose in the builder. Spelling that mapping out is what makes the home page drivable
 * from the builder at all: the client renders the section list in order and follows each section's
 * `source`, instead of hardcoding which rail calls which endpoint.
 *
 * `kind` is one of:
 *   inline — everything needed is already in the payload (banners, text, FAQs, stats)
 *   api    — fetch `endpoint` with `params`; every endpoint named here exists in v1
 *   none   — no public API feeds this section yet; `note` says what is missing, so an absent rail
 *            reads as a known gap rather than a bug
 *
 * Extracted from the mobile sections endpoint so the versioned delivery path and the original
 * endpoint cannot drift into two different answers for the same section.
 */
class ThemeSourceMap
{
    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $blocks
     * @param  bool  $shelvesOfTheWebsite  whether this app asks for a shelf where the website reads it, rather than at the older lists that answer in another order
     * @return array<string, mixed>
     */
    public function for(string $type, array $settings, array $blocks, bool $shelvesOfTheWebsite = false): array
    {
        $source = $this->sourceOf(type: $type, settings: $settings, blocks: $blocks);
        if (!$shelvesOfTheWebsite) {
            return $source;
        }

        return match ($type) {
            'product_slider', 'editorial_collection' => $this->shelf(ContentSource::fromSettings($settings)),
            'product_tabs' => [...$source, 'tabs' => array_map(
                fn (array $block): array => $this->shelf(ContentSource::fromSettings(($block['settings'] ?? []) + ['limit' => $settings['limit'] ?? null])),
                array_values(array_filter($blocks, static fn (array $block): bool => ($block['type'] ?? null) === 'tab')),
            )],
            'category_showcase' => $this->shelf(ContentSource::scoped('category', $settings['category_id'] ?? null, $settings['limit'] ?? null)),
            'brand_showcase' => $this->shelf(ContentSource::scoped('brand', $settings['brand_id'] ?? null, $settings['limit'] ?? null)),
            'coupon_strip' => ['kind' => 'inline'],
            'flash_deal' => $this->flashDealOfTheWebsite($settings),
            'featured_deal', 'clearance_sale' => $this->promotion($type, $settings),
            default => $source,
        };
    }

    /** Products named one by one and collections already answer the same on both; every other shelf is read by the website's own query. */
    private function shelf(ContentSource $source): array
    {
        return in_array($source->kind, ['manual', 'collection'], true)
            ? $this->endpointFor($source)
            : $this->api('/api/v1/products/theme-shelf', array_filter(['source' => $source->kind, 'source_id' => $source->id, 'limit' => $source->limit]));
    }

    private function promotion(string $promotion, array $settings, ?int $dealId = null): array
    {
        return $this->api('/api/v1/products/theme-shelf', array_filter([
            'source' => $promotion, 'source_id' => $dealId, 'limit' => ContentSource::fromSettings($settings)->limit,
        ]));
    }

    /** The endpoint of the deal answers its product alone, and the website writes what the deal is called above it. */
    private function titleOfTheDealOfTheDay(): array
    {
        return array_filter(['title' => app(SectionDataResolver::class)->dealOfTheDay()['deal']->title ?? null]);
    }

    /** The deal the website counts down, to the end of its last day. */
    private function flashDealOfTheWebsite(array $settings): array
    {
        $deal = app(SectionDataResolver::class)->flashDeal(dealId: ((int) ($settings['deal_id'] ?? 0)) ?: null);

        return $deal === null
            ? ['kind' => 'none', 'note' => 'No live flash deal. Hide this section.']
            : [...$this->promotion('flash_deal', $settings, $deal['id']), 'deal_ends_at' => Carbon::createFromTimestamp($deal['end_timestamp'])->toIso8601String(), 'title' => $deal['title']];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    private function sourceOf(string $type, array $settings, array $blocks): array
    {
        return match ($type) {
            'product_slider', 'editorial_collection' => $this->products($settings),

            'product_tabs' => [
                'kind' => 'api',
                // One source per tab, in tab order — the client fetches as the shopper switches.
                'tabs' => array_map(
                    fn (array $block) => $this->products($block['settings'] ?? []),
                    array_values(array_filter($blocks, fn (array $block) => ($block['type'] ?? null) === 'tab')),
                ),
            ],

            'category_grid' => $this->api('/api/v1/categories'),
            'brand_slider', 'brand_directory' => $this->api('/api/v1/brands'),

            // The showcases are product rails scoped to one picked category/brand — their data is
            // that scope's products, not the taxonomy list.
            'category_showcase' => $this->endpointFor(
                ContentSource::scoped('category', $settings['category_id'] ?? null, $settings['limit'] ?? null),
            ),
            'brand_showcase' => $this->endpointFor(
                ContentSource::scoped('brand', $settings['brand_id'] ?? null, $settings['limit'] ?? null),
            ),

            // A bundle is exactly these products in exactly this order — and no more of them than
            // the storefront's own bundle draws.
            'bundle' => $this->endpointFor(
                ContentSource::picked($settings['product_ids'] ?? null, SectionDataResolver::BUNDLE_LIMIT),
            ),
            // The products a person or shop recommends, in the order they stand on the page.
            'identity_feature' => $this->endpointFor(ContentSource::picked(app(ProfilesInTheApp::class)->goodsOf($settings), $settings['limit'] ?? null)),
            'vendor_slider' => $this->api('/api/v1/seller/list/all'),

            // A showcase is ONE shop and what it is selling — the list of every seller answers a
            // different question entirely, and an app pointed at it drew the wrong section.
            'vendor_showcase' => $this->shopProducts($settings),

            'flash_deal' => $this->flashDealProductsHint($settings),
            // The web counts this section down to midnight; the app ticks against the same
            // moment, carried the same way the flash deal carries its end.
            'deal_of_the_day' => $this->api('/api/v1/dealsoftheday/deal-of-the-day')
                + ['deal_ends_at' => now()->endOfDay()->toIso8601String()] + $this->titleOfTheDealOfTheDay(),
            'featured_deal' => $this->api('/api/v1/deals/featured'),
            'clearance_sale' => $this->api('/api/v1/products/clearance-sale'),

            'coupon_strip' => $this->couponHint(),

            // The website remembers these by a cookie of its own; a phone remembers them itself and asks for them by their numbers.
            'recently_viewed' => ['kind' => 'device', 'endpoint' => '/api/v1/products/by-ids', 'params' => ['guest_id' => 1]],

            // What fills these is in the section itself; the newsletter also has an address its form writes to.
            'blog_posts', 'trending_searches' => ['kind' => 'inline'],
            'newsletter' => ['kind' => 'form', 'endpoint' => '/api/v1/newsletter', 'params' => []],

            // Everything else renders entirely from its own payload, beside the products it names.
            default => $this->namedProducts($type, $settings, $blocks),
        };
    }

    /**
     * The catalogue endpoint behind one product source, exactly as the storefront resolves it.
     *
     * Every endpoint named here was checked against routes/rest_api/v1/api.php — a source hint
     * that points at a route which does not exist is worse than no hint at all.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function products(array $settings): array
    {
        return $this->endpointFor(ContentSource::fromSettings($settings));
    }

    /**
     * The catalogue endpoint one source resolves to.
     *
     * Takes the source object rather than a settings bag, so the mapping from "what the merchant
     * chose" to "which route serves it" is the only thing this method knows — the reading of the
     * choice itself happens once, in {@see ContentSource}.
     *
     * @return array<string, mixed>
     */
    public function endpointFor(ContentSource $source): array
    {
        $source = app(TrendingProducts::class)->namedIn(source: $source);
        $paged = ['limit' => $source->limit, 'offset' => 1];

        return match ($source->kind) {
            'best_selling' => $this->api('/api/v1/products/best-sellings', $paged),
            'new_arrival'  => $this->api('/api/v1/products/new-arrival', $paged),
            'top_rated'    => $this->api('/api/v1/products/top-rated', $paged),

            // The picked category or brand — the builder's picker follows the source dropdown, so
            // one key serves both.
            'category' => $this->api('/api/v1/categories/products/' . (int) $source->id, $paged),
            'brand'    => $this->api('/api/v1/brands/products/' . (int) $source->id, $paged),

            'manual' => $this->api('/api/v1/products/by-ids', ['ids' => implode(',', $source->ids)]),

            // A dynamic collection (Phase 3.1). The endpoint answers in the same product-list
            // dialect as every route above, which is what lets every installed build render a
            // collection the day it is composed — the hint is new, the contract is not.
            'collection' => $this->api('/api/v1/products/theme-collection', $paged + ['id' => (int) $source->id]),

            default => $this->api('/api/v1/products/featured', $paged),
        };
    }

    /**
     * The merchant's hand-picked ids, in their order — the same normalization the storefront's
     * resolver applies, so the app and the web can never disagree about what "these products" means.
     *
     * @return array<int, int>
     */
    public function pickedIds(string|array|null $picked): array
    {
        return ContentSource::pickedIds($picked);
    }

    /**
     * The live flash deal's PRODUCTS endpoint, deal id resolved now.
     *
     * The hint used to point at /flash-deals — the deal's METADATA — with a prose note about a
     * second call no client ever made: the app fed the deal object to the product parser and
     * drew one garbage card. A hint must be callable as given, so the server does the id lookup
     * it alone can do; with no live deal the section is honestly 'none' and the app hides it.
     *
     * @return array<string, mixed>
     */
    private function flashDealProductsHint(array $settings): array
    {
        try {
            $deal = \App\Models\FlashDeal::query()
                ->where(['deal_type' => 'flash_deal', 'status' => 1])
                ->whereDate('start_date', '<=', DayOfTheMarket::today())->whereDate('end_date', '>=', DayOfTheMarket::today())
                ->when((int) ($settings['deal_id'] ?? 0) > 0,
                    fn ($query) => $query->whereKey((int) $settings['deal_id']))
                ->first(['id', 'end_date']);
        } catch (\Throwable) {
            $deal = null;
        }

        if ($deal === null) {
            return ['kind' => 'none', 'note' => 'No live flash deal. Hide this section.'];
        }

        $hint = $this->api('/api/v1/flash-deals/products/' . $deal->id, ['limit' => 24, 'offset' => 1]);
        // When the urgency ends — the number the countdown on both clients ticks against. The
        // deal's own products endpoint does not carry it, and a flash deal without a clock is
        // just a product rail wearing the wrong name.
        $hint['deal_ends_at'] = optional($deal->end_date)->toIso8601String()
            ?? (is_string($deal->end_date) ? $deal->end_date : null);

        return $hint;
    }

    /**
     * Coupons are a signed-in feature: the route is auth:api, so a guest fetch can only 401.
     * Saying 'none' to a guest is the truthful hint — the app hides the strip instead of
     * logging an error for every guest who scrolls past it.
     *
     * @return array<string, mixed>
     */
    private function couponHint(): array
    {
        $signedIn = false;
        try {
            $signedIn = auth('api')->check() || auth('customer')->check();
        } catch (\Throwable) {
        }

        if (!$signedIn) {
            return ['kind' => 'none', 'note' => 'Coupons require a signed-in customer. Hide for guests.'];
        }

        return $this->api('/api/v1/coupon/list', [], 'Send the customer token.');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    /**
     * The products of the shop a showcase is about.
     *
     * The endpoint is keyed by slug, which the section stores as an id — so the slug is looked up
     * here rather than asking every client to resolve it. A shop that has since been deleted, or a
     * section saved before one was picked, has nothing to show and says so.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function shopProducts(array $settings): array
    {
        $slug = null;
        if ((int) ($settings['shop_id'] ?? 0) > 0) {
            try {
                $slug = \App\Models\Shop::query()
                    ->whereKey((int) $settings['shop_id'])
                    ->value('slug');
            } catch (\Throwable) {
                // Describing where a section's data lives may never be the reason a page fails
                // to render — same recovery the flash-deal hint above makes.
                $slug = null;
            }
        }

        return $slug === null || $slug === ''
            ? ['kind' => 'none', 'note' => 'No shop is chosen for this showcase. Hide this section.']
            : $this->api('/api/v1/seller/' . $slug . '/products',
                ['limit' => max(1, (int) ($settings['limit'] ?? 10)), 'offset' => 1]);
    }

    private function namedProducts(string $type, array $settings, array $blocks): array
    {
        $needs = ComponentLibrary::sections()[$type]['needs'] ?? [];
        $ofCards = $needs['picks'] ?? $needs['looks_up'] ?? null;
        $ids = array_values(array_unique(array_filter(array_map(intval(...), $ofCards !== null
            ? array_map(static fn (array $block): string => (string) ($block['settings'][$ofCards] ?? ''), $blocks)
            : explode(',', (string) ($settings[$needs['products'] ?? ''] ?? ''))))));

        $endsOn = $settings[$needs['until'] ?? ''] ?? null;

        // A moment is written in the time of the shop; a phone is told which moment that is, wherever it stands.
        return ($ids === [] ? ['kind' => 'inline'] : $this->api('/api/v1/products/by-ids', ['ids' => implode(',', $ids)]))
            + (empty($endsOn) ? [] : ['ends_at' => Carbon::parse($endsOn)->toIso8601String()]);
    }

    private function api(string $endpoint, array $params = [], ?string $note = null): array
    {
        // A hint must be callable AS GIVEN. The catalogue routes sit behind apiGuestCheck, which
        // answers 401 unless the caller is a validated customer or names a guest — and a section
        // fetch made with only limit/offset was refused, leaving every product rail empty in the
        // app. guest_id=1 is the platform's own guest convention (the stock app hard-codes it in
        // every catalogue URI); a signed-in shopper's token still wins in the middleware.
        $params += ['guest_id' => 1];

        $source = ['kind' => 'api', 'endpoint' => $endpoint, 'params' => $params];

        if ($note !== null) {
            $source['note'] = $note;
        }

        return $source;
    }
}

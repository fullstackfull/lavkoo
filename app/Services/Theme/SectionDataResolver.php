<?php

namespace App\Services\Theme;

use App\Models\Banner;
use App\Services\BannerPlacementService;
use App\Services\BannerService;
use App\Services\Checkout\BundleOffers;
use App\Services\Checkout\WholeCoins;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\SocialMedia;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Marketplace\ReviewsOfShops;
use App\Services\Markets\DayOfTheMarket;
use App\Services\ProductCards\OffersInLists;
use App\Services\ProductCards\ProductCards;
use App\Services\Storefront\OrderStorefront;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wholesale\WholesalePrices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Supplies the data a themed home section renders.
 *
 * Why a service and not queries inside the blade: the storefront went down once because a section
 * blade filtered `categories.status`, a column this schema does not have. A view that queries is a
 * view that can 500 the shop. Every read here is wrapped, returns an empty collection on failure,
 * and the caller renders nothing instead of throwing.
 *
 * It also normalizes the two sources of "a banner" — theme-builder blocks and rows created in
 * Promotion -> Banners — into ONE card shape, so a merchant can add a banner in either place and
 * the same section renderers display it.
 */
class SectionDataResolver
{
    /** The sections whose products a promotion of the shop names. */
    public const PROMOTIONS = ['flash_deal', 'featured_deal', 'clearance_sale'];

    /** How many products a bundle draws — shared with the app's hint so both show one set. */
    public const BUNDLE_LIMIT = 12;

    private const A_SHELF_STANDS_FOR_SECONDS = 600;

    /** Settings of a card that travel with it only where its merchant chose them, so that every other card is sent as it always was. */
    private const ONLY_WHERE_ASKED_FOR = ['first_on_phone', 'second_link', 'second_button_text'];

    /**
     * One brand with its products — the brand half of category_showcase.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    public function brandShowcase(array $settings): ?array
    {
        $brandId = (int) ($settings['brand_id'] ?? 0);

        if ($brandId < 1 || !$this->showsBrands()) {
            return null;
        }

        $brand = $this->safely(fn () => Brand::query()->where('status', 1)->where('id', $brandId)->get())->first();

        if ($brand === null) {
            return null;
        }

        $products = $this->productsFrom(
            ContentSource::scoped('brand', $brandId, $settings['limit'] ?? null),
        );

        return $products->isEmpty() ? null : ['brand' => $brand, 'products' => $products];
    }

    /**
     * What customers actually searched for, from the analytics rollup.
     *
     * Read from analytics_daily rather than the raw events: the rollup has already excluded bots
     * and staff, which is the difference between "what customers want" and "what a crawler asked
     * for". Returns nothing at all when analytics is not installed or has not rolled up yet — the
     * section then does not render, and the builder says why.
     *
     * @return Collection<int, object>
     */
    public function trendingSearches(int $days = 30, int $limit = 10): Collection
    {
        $days = max(1, min(365, $days));
        $limit = $this->bounded($limit, 24);

        return $this->safely(function () use ($days, $limit) {
            $connection = \Illuminate\Support\Facades\DB::connection(config('analytics.connection'));

            if (!\Illuminate\Support\Facades\Schema::connection(config('analytics.connection'))->hasTable('analytics_daily')) {
                return collect();
            }

            return collect($connection->table('analytics_daily')
                ->where('dimension', 'search_term')
                ->where('date', '>=', now()->subDays($days)->toDateString())
                ->groupBy('dimension_key')
                ->selectRaw('dimension_key AS term, SUM(events) AS searches')
                ->orderByDesc('searches')
                ->orderBy('term')
                ->limit($limit)
                ->get());
        });
    }

    /**
     * The terms of a section that shows searches: the phrases its merchant wrote, what customers searched for, or the first and then the second. A phrase that was
     * written carries no number of searches, for nobody counted it.
     *
     * @param  array<int, array{settings: array<string, mixed>}>  $blocks
     * @return Collection<int, object{term: string, searches: ?int, link: ?string}>
     */
    public function searchTerms(array $settings, array $blocks): Collection
    {
        $from = $settings['terms_from'] ?? 'customers';
        $limit = $this->bounded((int) ($settings['limit'] ?? 10), 24);
        $written = $from === 'customers' ? collect() : collect($this->blocksWithContent($blocks, required: ['text']))
            ->map(static fn (array $block): object => (object) ['term' => trim($block['settings']['text']), 'searches' => null, 'link' => ($block['settings']['link'] ?? '') ?: null]);
        $searched = $from === 'written' ? collect() : $this->trendingSearches(days: (int) ($settings['days'] ?? 30), limit: $limit)
            ->map(static fn (object $term): object => (object) ['term' => $term->term, 'searches' => (int) $term->searches, 'link' => null]);

        return $written->concat($searched)->unique(static fn (object $term): string => mb_strtolower($term->term))->take($limit)->values();
    }

    /**
     * The products THIS visitor looked at, and nobody else's.
     *
     * Scoped to the visitor's own id from their own first-party cookie: this section shows a person
     * their own history, so reading anyone else's would be both wrong and a privacy failure. A
     * visitor with no cookie has no history, which is the correct answer rather than a fallback to
     * somebody else's.
     *
     * @return Collection<int, Product>
     */
    public function recentlyViewed(int $limit = 8): Collection
    {
        $limit = $this->bounded($limit, 24);

        return $this->safely(function () use ($limit) {
            $visitorId = request()->cookie(\App\Services\Telemetry\TelemetryRecorder::VISITOR_COOKIE);

            if (!is_string($visitorId) || $visitorId === '') {
                return collect();
            }

            $connection = \Illuminate\Support\Facades\DB::connection(config('analytics.connection'));

            if (!\Illuminate\Support\Facades\Schema::connection(config('analytics.connection'))->hasTable('analytics_events')) {
                return collect();
            }

            $ids = $connection->table('analytics_events')
                ->where('visitor_id', $visitorId)
                ->where('name', \App\Services\Analytics\AnalyticsEvent::PRODUCT_VIEWED)
                ->where('entity_type', 'product')
                ->orderByDesc('id')
                ->limit($limit * 3)
                ->pluck('entity_id')
                ->map(static fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->take($limit)
                ->all();

            return $ids === [] ? collect() : $this->pickedProducts($ids, $limit);
        });
    }

    /**
     * Categories for the category grid: the ones the merchant hand-picked, in the order they
     * picked them, or the top-level categories by priority when they picked none.
     */
    public function categories(int $limit, string|array|null $picked = null): Collection
    {
        $ids = ContentSource::pickedIds($picked);

        if ($ids !== []) {
            return $this->safely(fn () => Category::whereIn('id', array_slice($ids, 0, $this->bounded($limit, 24)))
                ->get(['id', 'name', 'slug', 'icon'])
                ->sortBy(fn ($category) => array_search($category->id, $ids, true))
                ->values());
        }

        return $this->safely(fn () => Category::where('position', 0)
            ->orderBy('priority')
            ->take($this->bounded($limit, 24))
            ->get(['id', 'name', 'slug', 'icon']));
    }

    /** Products for a product slider, per the section's `source` setting. */
    public function products(array $settings): Collection
    {
        return $this->productsFrom(ContentSource::fromSettings($settings, defaultLimit: 8));
    }

    /**
     * The products one source resolves to, run against the database.
     *
     * The sibling of {@see ThemeSourceMap::endpointFor()}: same source object, same choice, one
     * answered with a query for the web and the other with an endpoint for the app. Keeping the
     * two on one input is what stops a rail from showing different products on a phone.
     *
     * @return Collection<int, \App\Models\Product>
     */
    public function productsFrom(ContentSource $source): Collection
    {
        $source = app(TrendingProducts::class)->namedIn(source: $source);

        // Bounded once, where the source is read. Clamping again here is how the web and the app
        // ended up with two different ceilings for the same rail.
        $limit = $source->limit;

        if ($source->isManual()) {
            return $this->pickedProducts($source->ids, $limit);
        }

        if ($source->kind === 'collection') {
            // A merchant-defined dynamic collection. Empty — rules matching nothing, disabled,
            // deleted, or the engine switched off — stays empty: SectionReadiness already hides a
            // product section with nothing to show, and featured products under this section's
            // own heading would be the wrong content wearing the right title. A configurable
            // fallback source arrives with merchandising (Phase 3.2).
            return app(\App\Services\Commerce\CollectionResolver::class)
                ->resolve($source->id, $limit);
        }

        return $this->safely(function () use ($limit, $source) {
            $read = fn (): array => $this->standOn(source: $source, limit: $limit);
            $series = Cache::remember(storefrontCacheKey(key: CACHE_OF_THE_SHELVES), self::A_SHELF_STANDS_FOR_SECONDS, static fn (): string => Str::random(8));
            // An empty shelf is asked again each time: its first product is to stand there at once.
            $ids = rememberInTheLanguageRead(
                key: storefrontCacheKey(key: implode('|', [CACHE_OF_THE_SHELVES, $series, $source->kind, $source->id, $limit, ...(app(ProductCards::class)->standOnce() ? ['cards'] : [])])),
                keptFor: self::A_SHELF_STANDS_FOR_SECONDS,
                read: $read,
            ) ?: $read();
            // Which offer stands first is asked now: a shelf stands for minutes, and one of its offers may have sold out since.
            $ids = app(OffersInLists::class)->firstOffersOf(productIds: $ids);

            // The card shows the brand under the image; loading it here keeps a rail of ten
            // products at one query instead of eleven.
            return $ids === [] ? collect() : Product::active()->with(self::whatACardTells())->whereIn('id', $ids)->get()
                ->sortBy(static fn (Product $product): int|false => array_search($product->id, $ids, true))->values();
        });
    }

    /** @return list<int> the products of a shelf in the order they stand in: found once in some minutes, for it is asked of the whole catalogue */
    private function standOn(ContentSource $source, int $limit): array
    {
        $query = Product::active()->withoutGlobalScope('translate');

        $query = match ($source->kind) {
            'best_selling' => $query->withCount('orderDetails')->orderByDesc('order_details_count')->orderBy('id'),
            'new_arrival'  => $query->latest('id'),
            'top_rated'    => $query->withAvg('reviews', 'rating')->orderByDesc('reviews_avg_rating')->orderBy('id'),
            'category'     => $this->scopedToCategory($query, (int) $source->id)->latest('id'),
            'brand'        => $query->where('brand_id', (int) $source->id)->latest('id'),
            default        => $query->where('featured', 1)->latest('id'),
        };

        return app(OffersInLists::class)->once(products: $query)->take($limit)->get()->modelKeys();
    }

    /** What the card of a product is asked for. A price of the clearance sale is read only while the sale runs, as the basket reads it, and with one question for the whole shelf. */
    public static function whatACardTells(): array
    {
        return ['brand:id,name,slug', 'clearanceSale' => fn ($sale) => $sale->active()];
    }

    /** The products of a promotion of the shop: a flash deal by its id, the running featured deal, or what is on clearance. */
    public function productsOfPromotion(string $promotion, int $dealId, int $limit): Collection
    {
        return match ($promotion) {
            'flash_deal' => $this->flashDealProducts(dealId: $dealId, limit: $limit),
            'featured_deal' => $this->featuredDealProducts(limit: $limit),
            'clearance_sale' => $this->clearanceProducts(limit: $limit),
            default => collect(),
        };
    }

    /**
     * Product ids the signed-in customer has wishlisted, so every card on the page can draw a
     * filled or empty heart from ONE query instead of one per card.
     */
    public function wishlistedProductIds(): array
    {
        $customerId = auth('customer')->id();
        if (!$customerId) {
            return [];
        }

        return $this->safely(fn () => \App\Models\Wishlist::where('customer_id', $customerId)->pluck('product_id'))
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** The same ids for the cards of a plain list, asked for once in a visit to a page. */
    public static function wishlistOfThisVisit(): array
    {
        $visit = request()->attributes;
        if (!$visit->has('wishlisted_product_ids')) {
            $visit->set('wishlisted_product_ids', app(self::class)->wishlistedProductIds());
        }

        return $visit->get('wishlisted_product_ids');
    }

    /** Exactly these products, in the order the merchant picked them. */
    public function pickedProducts(string|array|null $picked, int $limit): Collection
    {
        $ids = ContentSource::pickedIds($picked);
        if ($ids === []) {
            return collect();
        }

        return $this->safely(fn () => Product::active()
            ->with(self::whatACardTells())
            ->whereIn('id', array_slice($ids, 0, $this->bounded($limit, 24)))
            ->get()
            ->sortBy(fn ($product) => array_search($product->id, $ids, true))
            ->values());
    }

    /**
     * A category and everything filed under it.
     *
     * Products carry their category at three levels; a merchant who picks "Skincare" means the
     * serums filed under its children too, so all three columns are matched against the category
     * and its descendants.
     */
    private function scopedToCategory(\Illuminate\Database\Eloquent\Builder $query, int $categoryId): \Illuminate\Database\Eloquent\Builder
    {
        if ($categoryId <= 0) {
            return $query;
        }

        $ids = $this->categoryWithDescendants($categoryId);

        return $query->where(fn ($scoped) => $scoped
            ->whereIn('category_id', $ids)
            ->orWhereIn('sub_category_id', $ids)
            ->orWhereIn('sub_sub_category_id', $ids));
    }

    /** @return array<int, int> the category id plus its child and grandchild ids */
    public function categoryWithDescendants(int $categoryId): array
    {
        $children = Category::where('parent_id', $categoryId)->pluck('id')->all();
        $grandChildren = $children === [] ? [] : Category::whereIn('parent_id', $children)->pluck('id')->all();

        return array_values(array_unique(array_merge([$categoryId], $children, $grandChildren)));
    }

    /**
     * Shops for a vendor section: the ones the merchant hand-picked, in their order, or the
     * highest-rated shops when they picked none.
     *
     * The in-house shop counts as a vendor here exactly as it does on the storefront's own
     * /vendors page: it has no seller record, so Shop::active() alone would silently drop the
     * marketplace's own store from a section called "our vendors".
     *
     * Ratings come from ShopService — the same source that page uses — so a shop card in the
     * theme never disagrees with the shop's own page.
     */
    public function vendors(int $limit, string|array|null $picked = null): Collection
    {
        $ids = ContentSource::pickedIds($picked);

        return $this->safely(function () use ($limit, $ids) {
            $shops = \App\Models\Shop::query()
                ->where(fn ($query) => $query
                    ->where('author_type', 'admin')
                    ->orWhereHas('seller', fn ($seller) => $seller->where('status', 'approved')->sellsInCurrentStorefront()))
                ->when(OutsideSellers::areOff(), fn ($query) => $query->where('author_type', 'admin'))
                ->when($ids !== [], fn ($query) => $query->whereIn('id', $ids), fn ($query) => $query->orderByDesc($this->averageRatingOfAShop())->orderBy('id'))
                ->with(['seller' => fn ($query) => $query->withCount('orders')])
                ->take($ids !== [] ? count($ids) : $this->bounded($limit, 24))
                ->get();
            $reviews = ReviewsOfShops::of(sellerIds: $shops->pluck('seller_id'));
            $shops = $shops->map(fn ($shop) => $this->withShopStats($shop, $reviews[$shop->seller_id] ?? ReviewsOfShops::NONE));

            return $ids !== []
                ? $shops->sortBy(fn ($shop) => array_search($shop->id, $ids, true))->values()
                : $shops->sortByDesc('average_rating')->values();
        });
    }

    /** What the reviews of a shop's own products give it, for a query over shops: the best are found before the section's few places are given away. */
    private function averageRatingOfAShop(): Builder
    {
        return Review::active()->selectRaw('avg(rating)')->whereHas('product', fn ($product) => $product->where(fn ($own) => $own
            ->where(fn ($inHouse) => $inHouse->where('added_by', 'admin')->where('shops.author_type', 'admin'))
            ->orWhere(fn ($sold) => $sold->where('added_by', 'seller')->where('shops.author_type', '!=', 'admin')->whereColumn('user_id', 'shops.seller_id'))));
    }

    /**
     * One shop presented as its own block: its cover, logo, rating and products — the vendor
     * equivalent of the category showcase, so a merchant can feature a seller on the home page.
     */
    public function vendorShowcase(array $settings): ?array
    {
        $shopId = (int) ($settings['shop_id'] ?? 0);
        if ($shopId <= 0) {
            return null;
        }

        $shop = $this->vendors(1, (string) $shopId)->first();

        return $shop
            ? ['shop' => $shop, 'products' => $this->shopProducts($shop, (int) ($settings['limit'] ?? 10))]
            : null;
    }

    /**
     * What a shop is selling right now.
     *
     * A vendor's products are filed under `added_by = seller` with the seller's id, the in-house
     * shop's under `added_by = admin` — the split 6Valley uses everywhere, and the reason a naive
     * "products of this shop" query returns nothing for the marketplace's own store.
     */
    public function shopProducts($shop, int $limit): Collection
    {
        return $this->safely(fn () => Product::active()
            ->with(self::whatACardTells())
            ->where('added_by', $shop->author_type === 'admin' ? 'admin' : 'seller')
            ->when($shop->author_type !== 'admin', fn ($query) => $query->where('user_id', $shop->seller_id))
            ->latest('id')
            ->take($this->bounded($limit, 24))
            ->get());
    }

    /** Rating, review and product counts for a shop card, from the storefront's own service. */
    private function withShopStats($shop, array $reviews)
    {
        $shop->products_count = $this->shopProducts($shop, 24)->count();

        if ($shop->author_type === 'admin' || !$shop->seller) {
            $reviews = Review::active()
                ->whereIn('product_id', Product::active()->where('added_by', 'admin')->pluck('id'));
            $shop->average_rating = $reviews->avg('rating') ?? 0;
            $shop->review_count = $reviews->count();
            $shop->is_vacation_mode_now = (bool) checkVendorAbility(type: 'inhouse', status: 'vacation_status');

            return $shop;
        }

        return \App\Services\ShopService::calculateReviews($shop, $reviews);
    }

    /** The switch of the product settings: a shop that turned its brands off shows them in no section either, as its menu and its footer already leave them out. */
    private function showsBrands(): bool
    {
        return (string) getWebConfig(name: 'product_brand') !== '0';
    }

    public function brand(int $id): ?Brand
    {
        return $id > 0 && $this->showsBrands() ? $this->safely(fn () => Brand::where('status', 1)->whereKey($id)->get(['id', 'name', 'slug', 'image', 'image_storage_type']))->first() : null;
    }

    /** The shop's own accounts, as its settings list them. */
    public function socialAccounts(): Collection
    {
        return $this->safely(fn () => SocialMedia::where('active_status', 1)->get(['name', 'link', 'icon'])->filter(fn (SocialMedia $account): bool => filled($account->link))->values());
    }

    public function brands(int $limit): Collection
    {
        return $this->showsBrands()
            ? $this->safely(fn () => Brand::where('status', 1)->orderBy('name')->take($this->bounded($limit, 24))->get(['id', 'name', 'slug', 'image']))
            : collect();
    }

    /**
     * The brands of the shop under their first letter. The Arabic article and the forms of alef do not decide where a name stands, and a name that begins with a
     * number or a sign stands under "#".
     *
     * @return Collection<string, Collection<int, Brand>>
     */
    public function brandsByLetter(int $limit): Collection
    {
        if (!$this->showsBrands()) {
            return collect();
        }

        $written = static fn (string $name): string => mb_strtoupper(strtr(preg_replace('/^ال(?=\p{Arabic}{2})/u', '', trim($name)) ?? '', ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا']));

        return $this->safely(fn () => Brand::where('status', 1)->orderBy('name')->take($this->bounded($limit, 400))->get(['id', 'name', 'slug', 'image']))
            ->sortBy(fn (Brand $brand): string => $written($brand->name), SORT_STRING)
            ->groupBy(static function (Brand $brand) use ($written): string {
                $letter = mb_substr($written($brand->name), 0, 1);

                return preg_match('/\p{L}/u', $letter) === 1 ? $letter : '#';
            })
            ->sortKeysUsing(static fn (int|string $one, int|string $other): int => [$one === '#', (string) $one] <=> [$other === '#', (string) $other]);
    }

    /**
     * Banners created in the dashboard (Promotion -> Banners), as render-ready cards.
     *
     * Matches the storefront's own filter — published, and belonging to the active folder theme —
     * so what the merchant sees listed there is what the theme shows. When nothing matches the
     * active theme (banners added before a theme switch) the theme filter is dropped rather than
     * rendering an empty section, since an orphaned banner is still a banner the merchant created.
     * A banner that points at a product the storefront of the request may not sell is not offered to it.
     */
    public function dashboardBanners(string $bannerType, int $limit): array
    {
        $rows = $this->safely(function () use ($bannerType, $limit) {
            $ofTheType = fn () => Banner::query()
                ->where('published', 1)
                ->where('banner_type', $bannerType)
                // Placement types find their page through their resource; one pointing
                // elsewhere renders an image that leads nowhere.
                ->when(
                    BannerService::REQUIRED_RESOURCE_TYPES[$bannerType] ?? null,
                    fn ($query, $resourceType) => $query->where('resource_type', $resourceType),
                );

            // The storefront narrows the read itself, so the limit counts the banners it may show and
            // a read that cannot be answered takes the section with it rather than letting another
            // country's banner through. Same ordering as BannerPlacementService — priority first, then
            // creation order — so a section shows the banners in the arrangement the merchant sees in
            // their built-in slot.
            $placement = app(BannerPlacementService::class);
            $cards = fn () => $placement->narrowToTheStorefront(banners: $ofTheType()->with(['storage', 'translations']))
                ->orderBy('priority')
                ->orderBy('id')
                ->take($this->bounded($limit, 24));

            $activeFolder = theme_root_path();
            $ofTheActiveFolder = $cards()->where('theme', $activeFolder)->get();

            if ($ofTheActiveFolder->isNotEmpty()) {
                return $ofTheActiveFolder;
            }

            // Which folder the banners come from is decided over every banner of the type, before the
            // storefront narrows them: a storefront is given the banners of a folder the theme left
            // behind only when the active folder holds none at all, and never because the ones it holds
            // happen to point at another country's products. Nothing narrows a request that is bound to
            // no storefront, so for one of those the empty read above has already answered this.
            $theActiveFolderHoldsBannersThisStorefrontMayNotSee = StorefrontCatalog::storefront() !== null
                && $ofTheType()->where('theme', $activeFolder)->exists();

            return $theActiveFolderHoldsBannersThisStorefrontMayNotSee ? $ofTheActiveFolder : $cards()->get();
        });

        return $rows->map(fn (Banner $banner) => [
            // Which banner this card came from, so a click on it is counted against the row the
            // merchant edits rather than against "a card in a section somewhere".
            'banner_id'   => (int) $banner->id,
            // photo_full_url is the storage descriptor array, not a url. The section
            // partials echo `image` straight into src, so resolve it here — echoing the
            // array fatals the whole home page the moment a theme with a banner section
            // is published.
            'image'       => getStorageImages(path: $banner->photo_full_url, type: 'banner'),
            // The merchant's phone-shaped image, where they uploaded one. Without this key the
            // apps drew the wide web image on a phone — the mobile image was set in Banner Setup
            // and honoured everywhere except the sections that read banners from the dashboard.
            'image_mobile' => $banner->mobile_photo
                ? getStorageImages(path: $banner->mobile_photo_full_url, type: 'banner')
                : null,
            'title'       => $banner->said('title'),
            'subtitle'    => $banner->said('sub_title'),
            'link'        => app(StorefrontPathPrefix::class)->linkOnThisPage(link: $banner->url),
            'button_text' => $banner->said('button_text'),
            'background'  => $banner->background_color,
            'badge'       => null,
            // Keys the slide-shaped renderers read; a dashboard banner has no per-slide styling,
            // so these carry the renderer defaults instead of being absent and fataling the view.
            'eyebrow'     => null,
            'text_color'  => null,
            'align'       => 'start',
            'overlay'     => null,
            // A grid banner already carries how wide it wants to sit; a mosaic honours it so the
            // arrangement is the same whether the banners render in their built-in slot or here.
            'span'        => ($banner->layout ?? 'full') === 'full' ? 'wide' : 'small',
        ])->all();
    }

    /**
     * Theme-builder blocks as the same card shape as dashboardBanners(), so both feed the same
     * renderers and a section can be switched between sources without touching the markup.
     */
    /**
     * The blocks of a block-driven section that carry the content that section is FOR.
     *
     * A story with no cover, a branch with no name, a comparison missing one of its two photos
     * draws nothing; keeping the empty ones out lets the renderer skip a section that would
     * otherwise open a padded band with nothing in it.
     *
     * @param  array<int, string>  $required  keys the block must all have filled
     * @param  array<int, string>  $either    keys the block must have at least one of
     */
    public function blocksWithContent(array $blocks, array $required = [], array $either = []): array
    {
        return array_values(array_filter($blocks, function ($block) use ($required, $either) {
            $settings = $block['settings'] ?? [];

            foreach ($required as $key) {
                if (empty($settings[$key])) {
                    return false;
                }
            }

            if (!$either) {
                return true;
            }

            foreach ($either as $key) {
                if (!empty($settings[$key])) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * What a visitor sees of the cards of a section, each with the banner it is tied to.
     *
     * @return array<int, array<string, mixed>>
     */
    public function blockCards(array $blocks, bool $withTargets = false): array
    {
        $cards = [];

        // Banner-backed blocks render their linked Promotion -> Banners row LIVE: the banner's
        // image/link/text win over the block's own copies, so an edit in Banner Setup shows on the
        // storefront without touching the theme. An unpublished linked banner hides its card, the
        // same way unpublishing hides a banner from its built-in slot.
        $linkedIds = array_map(fn ($block) => (int) (($block['settings']['banner_id'] ?? 0)), $blocks);
        $overrides = app(ThemeBannerLink::class)->cardOverrides($linkedIds);
        $notOffered = $this->bannersNotOfferedByTheStorefront(among: array_values(array_filter($linkedIds)));

        foreach ($blocks as $block) {
            $settings = $block['settings'] ?? [];

            $linkedId = (int) ($settings['banner_id'] ?? 0);
            $linked = $overrides[$linkedId] ?? null;
            if ($linkedId > 0 && ($linked === null || !$linked['published'] || in_array($linkedId, $notOffered, true))) {
                // Deleted or unpublished in Banner Setup -> gone from the theme too, and so is a banner of a product this storefront may not sell.
                continue;
            }
            if ($linked !== null) {
                foreach (['image', 'image_mobile', 'link', 'title', 'subtitle', 'button_text', 'background'] as $key) {
                    if (!empty($linked[$key])) {
                        $settings[$key] = $linked[$key];
                    }
                }
            }

            $cards[] = [
                // The Banner Setup row behind this block, where it has one. Carried through so a
                // click on it is counted against that row rather than being anonymous; a block
                // whose content was typed into the builder has no row and stays null.
                'banner_id'    => $linkedId > 0 ? $linkedId : null,
                'image'        => $settings['image'] ?? null,
                'image_mobile' => $settings['image_mobile'] ?? null,
                'image_dark'   => $settings['image_dark'] ?? null,
                'image_alt'    => $settings['image_alt'] ?? null,
                'eyebrow'      => $settings['eyebrow'] ?? null,
                'title'        => $settings['title'] ?? null,
                'subtitle'     => $settings['subtitle'] ?? ($settings['body'] ?? null),
                'link'         => $settings['link'] ?? null,
                'button_text'  => $settings['button_text'] ?? null,
                'badge'        => $settings['badge'] ?? null,
                'span'         => $settings['span'] ?? 'small',
                'align'        => $settings['align'] ?? 'start',
                'media_side'   => $settings['media_side'] ?? 'start',
                'text_color'   => $settings['text_color'] ?? null,
                'background'   => $settings['background'] ?? null,
                'overlay'      => $settings['overlay'] ?? null,
                'image_fit'    => $settings['image_fit'] ?? null,
                'focal_point'  => $settings['focal_point'] ?? null,
                'icon'         => $settings['icon'] ?? null,
                // Every frame of the tile, lead image first. One entry means a still tile; more
                // mean it crossfades through them in place. The linked banner's image, when there
                // is one, replaces only the LEAD frame — the extra frames are the block's own.
                'images'       => array_values(array_filter([
                    $settings['image'] ?? null,
                    $settings['image_2'] ?? null,
                    $settings['image_3'] ?? null,
                ], fn ($frame) => is_string($frame) && $frame !== '')),
                // The Banner Setup form's own resource picker, carried raw; resolveTargets() below
                // turns it (or, failing it, the link URL) into the card's structured target.
                '_resource'    => $linked !== null
                    ? ['type' => $linked['resource_type'] ?? null, 'id' => $linked['resource_id'] ?? null]
                    : null,
                ...array_filter(array_intersect_key($settings, array_flip(self::ONLY_WHERE_ASKED_FOR))),
            ];
        }

        // The web render never reads targets, so it never pays for the lookups behind them.
        $cards = $withTargets ? $this->resolveTargets($cards) : $cards;

        foreach ($cards as &$card) {
            unset($card['_resource']);
        }

        return $cards;
    }

    /**
     * What each card OPENS, structurally — so a client never reverse-engineers a URL.
     *
     * "This tile is linked to something, but to what?" was unanswerable from the API: a card
     * carried only a `link` path. The banner row knows (its resource picker stores type + id), and
     * when the tile was composed with a plain link instead, the storefront's own URL shapes are
     * unambiguous — /product/{slug}, /category/{slug}, /brand/{slug}, /vendor-shop/{slug}. Anything
     * else is honestly a `url`, and a card with no link at all says `none` rather than nothing.
     *
     * Names and slugs resolve in ONE query per entity type across the whole section, not one per
     * tile — a mosaic of ten tiles must not cost ten lookups.
     *
     * @param  array<int, array<string, mixed>>  $cards
     * @return array<int, array<string, mixed>>
     */
    private function resolveTargets(array $cards): array
    {
        $slugShapes = ['product' => 'product', 'category' => 'category', 'brand' => 'brand', 'shop' => 'vendor-shop'];
        $wantedIds = [];
        $wantedSlugs = [];

        foreach ($cards as $index => $card) {
            $resource = $card['_resource'] ?? null;

            if (is_array($resource) && in_array($resource['type'], array_keys($slugShapes), true) && (int) ($resource['id'] ?? 0) > 0) {
                $cards[$index]['target'] = ['kind' => $resource['type'], 'id' => (int) $resource['id']];
                $wantedIds[$resource['type']][] = (int) $resource['id'];
                continue;
            }

            $link = trim((string) ($card['link'] ?? ''));
            if ($link === '') {
                $cards[$index]['target'] = ['kind' => 'none'];
                continue;
            }

            $segments = array_values(array_filter(explode('/', (string) (parse_url($link, PHP_URL_PATH) ?: ''))));
            $kind = array_search($segments[0] ?? '', $slugShapes, true);

            if ($kind !== false && isset($segments[1])) {
                $slug = rawurldecode($segments[1]);
                $cards[$index]['target'] = ['kind' => $kind, 'slug' => $slug];
                $wantedSlugs[$kind][] = $slug;
                continue;
            }

            $cards[$index]['target'] = ['kind' => 'url', 'url' => $link];
        }

        $found = $this->lookupTargets($wantedIds, $wantedSlugs);

        foreach ($cards as $index => $card) {
            $target = $card['target'];
            $key = isset($target['id']) ? 'id:' . $target['id'] : (isset($target['slug']) ? 'slug:' . $target['slug'] : null);
            $row = $key !== null ? ($found[$target['kind']][$key] ?? null) : null;

            if ($row !== null) {
                $cards[$index]['target'] += ['id' => $row['id'], 'slug' => $row['slug'], 'name' => $row['name']];
            } elseif ($key !== null) {
                // A link to something that no longer exists (or was never real) must not present
                // itself as a resolvable target — the app would build a screen around a ghost.
                $cards[$index]['target'] = ['kind' => 'url', 'url' => $card['link'] ?? null];
            }
        }

        return $cards;
    }

    /**
     * One query per entity type, keyed both ways so id- and slug-shaped targets share it.
     *
     * @param  array<string, array<int, int>>  $ids
     * @param  array<string, array<int, string>>  $slugs
     * @return array<string, array<string, array{id: int, slug: ?string, name: ?string}>>
     */
    private function lookupTargets(array $ids, array $slugs): array
    {
        $models = [
            'product' => Product::class,
            'category' => Category::class,
            'brand' => Brand::class,
            'shop' => \App\Models\Shop::class,
        ];
        $found = [];

        foreach ($models as $kind => $model) {
            $wantIds = array_unique($ids[$kind] ?? []);
            $wantSlugs = array_unique($slugs[$kind] ?? []);
            if ($wantIds === [] && $wantSlugs === []) {
                continue;
            }

            // An unpublished product is a ghost the app would 404 on; the url fallback above is
            // the honest answer for it. The other types keep their own visibility rules at open.
            $rows = $this->safely(fn () => ($kind === 'product' ? Product::active() : $model::query())
                ->where(fn ($query) => $query
                    ->when($wantIds !== [], fn ($inner) => $inner->whereIn('id', $wantIds))
                    ->when($wantSlugs !== [], fn ($inner) => $inner->orWhereIn('slug', $wantSlugs)))
                ->get(['id', 'slug', 'name']));

            foreach ($rows as $row) {
                $entry = ['id' => (int) $row->id, 'slug' => $row->slug, 'name' => $row->name];
                $found[$kind]['id:' . $row->id] = $entry;
                if ($row->slug !== null) {
                    $found[$kind]['slug:' . $row->slug] = $entry;
                }
            }
        }

        return $found;
    }

    /**
     * The running flash deal, for the countdown strip: real title and REAL end date, so the
     * storefront counts down to the moment the deal actually ends (never a hardcoded timer).
     */
    public function flashDeal(?int $dealId = null, array $exclude = []): ?array
    {
        try {
            // A hand-picked deal renders whatever its ACTIVE flag says: the dashboard allows only
            // one active flash deal at a time (activating one deactivates the rest), so requiring
            // "active" would collapse every flash-deal section onto that single deal — which is
            // exactly what picking a deal is meant to avoid. An ENDED deal is still refused: a
            // countdown that reads zero is worse than no section.
            //
            // With nothing picked the section follows whichever deal is running, skipping the ones
            // already shown higher up the page so two automatic sections never repeat each other.
            $deal = \App\Models\FlashDeal::where('deal_type', 'flash_deal')
                ->when($dealId, fn ($query) => $query->where('id', $dealId))
                ->when(!$dealId, fn ($query) => $query
                    ->where('status', 1)
                    ->whereDate('start_date', '<=', DayOfTheMarket::today())
                    ->whereNotIn('id', array_filter(array_map('intval', $exclude))))
                ->whereDate('end_date', '>=', DayOfTheMarket::today())
                ->withCount('activeProducts as products_count')
                ->orderByDesc('id')
                ->first();

            if (!$deal) {
                return null;
            }

            return [
                'id'             => $deal->id,
                'title'          => $deal->title,
                // end_date is cast to a Carbon date (midnight): the deal runs to the END of that
                // day, so the countdown targets 23:59:59. Concatenating the Carbon into a string
                // produced "…00:00:00 23:59:59", which strtotime rejects — hence the explicit copy.
                'end_timestamp'  => $deal->end_date
                    ? $deal->end_date->copy()->endOfDay()->getTimestamp()
                    : null,
                'products_count' => (int) ($deal->products_count ?? 0),
                'url'            => \Illuminate\Support\Facades\Route::has('flash-deals')
                    ? route('flash-deals', ['id' => $deal->id])
                    : null,
            ];
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }

    /** The products inside a flash deal, so the section sells rather than only counting down. */
    public function flashDealProducts(int $dealId, int $limit): Collection
    {
        return $this->safely(fn () => Product::active()
            ->with(self::whatACardTells())
            ->whereIn('id', \App\Models\FlashDealProduct::where('flash_deal_id', $dealId)->pluck('product_id'))
            ->take($this->bounded($limit, 24))
            ->get());
    }

    /**
     * One category presented as its own block: the category, its page banner, its sub-categories
     * and its products — the same banner row the category page shows, so editing it in Banner
     * Setup (or on the category form) updates both places.
     */
    public function categoryShowcase(array $settings): ?array
    {
        $entrance = $this->categoryEntrance($settings);
        if ($entrance === null) {
            return null;
        }
        $products = $this->productsFrom(ContentSource::scoped('category', $entrance['category']->id, $settings['limit'] ?? null));

        return $products->isEmpty() && $entrance['banner'] === null ? null : [...$entrance, 'products' => $products];
    }

    /**
     * What stands before the products of a category: its banner and the ways into its sub-categories.
     *
     * @param  array<string, mixed>  $settings
     * @return array{category: Category, banner: array<string, mixed>|null, sub_categories: Collection<int, Category>}|null
     */
    public function categoryEntrance(array $settings): ?array
    {
        $categoryId = (int) ($settings['category_id'] ?? 0);
        if ($categoryId <= 0) {
            return null;
        }

        try {
            $category = Category::find($categoryId, ['id', 'name', 'slug', 'icon']);
            if (!$category) {
                return null;
            }

            $banner = null;
            if ($settings['banner'] ?? true) {
                $row = app(\App\Services\EntityPageBannerService::class)->current(entity: 'category', resourceId: $categoryId);
                $banner = $row && $row->published
                    ? [
                        'image'        => getStorageImages(path: $row->photo_full_url, type: 'banner'),
                        // The phone artwork the merchant uploaded with the banner, when there is
                        // one — a wide desktop banner shrunk to a phone is unreadable otherwise.
                        'image_mobile' => $row->mobile_photo
                            ? getStorageImages(path: $row->mobile_photo_full_url, type: 'banner')
                            : null,
                        'title'       => $row->said('title'),
                        'subtitle'    => $row->said('sub_title'),
                        'link'        => app(StorefrontPathPrefix::class)->linkOnThisPage(link: $row->url),
                        'button_text' => $row->said('button_text'),
                    ]
                    : null;
            }

            $subCategories = ($settings['sub_categories'] ?? true)
                ? Category::where('parent_id', $categoryId)->orderBy('priority')->take(12)->get(['id', 'name', 'slug'])
                : collect();

            return ['category' => $category, 'banner' => $banner, 'sub_categories' => $subCategories];
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }

    /**
     * Real customer voices: approved product reviews with a comment, best rated first.
     * Nothing invented — every card on the storefront is a review a customer actually left, and of something the shop of this market sells.
     */
    public function testimonials(int $limit, int $minRating = 4): Collection
    {
        return $this->safely(fn () => \App\Models\Review::query()
            ->where('status', 1)
            ->whereNull('delivery_man_id')
            ->whereHas('product', fn ($product) => $product->inCurrentStorefront())
            ->where('rating', '>=', max(1, min(5, $minRating)))
            ->whereNotNull('comment')
            ->where('comment', '!=', '')
            ->when(StorefrontCatalog::storefront() !== null, static fn ($reviews) => $reviews->whereHas('product', static fn ($product) => $product->inCurrentStorefront()))
            ->with(['customer:id,f_name,l_name', 'product:id,name,slug'])
            ->orderByDesc('rating')
            ->orderByDesc('id')
            ->take($this->bounded($limit, 12))
            ->get());
    }

    // --- Offers & Deals -------------------------------------------------------------------
    // Each of these mirrors a screen the merchant already works in (Promotion -> ...), so a
    // section is a window onto that screen rather than a second place to maintain the same data.

    /** The running "deal of the day", with the product it features. */
    public function dealOfTheDay(): ?array
    {
        try {
            $deal = \App\Models\DealOfTheDay::running()->latest('id')->first();
            $product = $deal ? Product::active()->with(self::whatACardTells())->find($deal->product_id) : null;

            return $product ? ['deal' => $deal, 'product' => $product] : null;
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }

    /** Products of the running featured deal (Promotion -> Featured deal). */
    public function featuredDealProducts(int $limit): Collection
    {
        return $this->safely(function () use ($limit) {
            $deal = \App\Models\FlashDeal::where(['deal_type' => 'feature_deal', 'status' => 1])
                ->whereDate('start_date', '<=', DayOfTheMarket::today())
                ->whereDate('end_date', '>=', DayOfTheMarket::today())
                ->latest('id')
                ->first();

            if (!$deal) {
                return collect();
            }

            return Product::active()
                ->with(self::whatACardTells())
                ->whereIn('id', \App\Models\FlashDealProduct::where('flash_deal_id', $deal->id)->pluck('product_id'))
                ->take($this->bounded($limit, 24))
                ->get();
        });
    }

    /** Products currently on clearance (Promotion -> Clearance sale). */
    public function clearanceProducts(int $limit): Collection
    {
        return $this->safely(fn () => Product::active()
            ->with(self::whatACardTells())
            ->whereIn('id', \App\Models\StockClearanceProduct::active()->pluck('product_id'))
            ->take($this->bounded($limit, 24))
            ->get());
    }

    /**
     * Coupons a customer can actually use right now: live, not expired, and not tied to one
     * specific customer — a code nobody else can redeem does not belong on the home page.
     */
    public function coupons(int $limit): Collection
    {
        return $this->safely(fn () => \App\Models\Coupon::where('status', 1)
            ->forStorefront()
            ->offeredTo(customerId: auth('customer')->id())
            ->whereDate('start_date', '<=', DayOfTheMarket::today())
            ->whereDate('expire_date', '>=', DayOfTheMarket::today())
            ->whereIn('coupon_type', ['discount_on_purchase', 'free_delivery'])
            // A coupon written for one customer is that customer's, as in the app's own list of coupons.
            ->where(static fn ($coupons) => $coupons->whereNull('customer_id')->orWhereIn('customer_id', [0, (int) auth('customer')->id()]))
            ->orderBy('expire_date')
            ->take($this->bounded($limit, 12))
            ->get());
    }

    // --- Storytelling & trust -------------------------------------------------------------

    /**
     * Live counts for the store-stats bar; every number is a real row count, and every one of them is THIS market's (F-10).
     *
     * The bar is marketing copy a visitor reads as a statement about the shop they are in, so a Kuwaiti visitor told the platform's total
     * order count is being told a figure about six countries. Products already followed the market (`Product::active()` ends with
     * `inCurrentStorefront()`); orders and customers did not.
     *
     * Brands and categories are deliberately left platform-wide: they are shared by design -- there is no country on either table and a
     * category is the same category in every market -- so a count of them is not a figure of one market's that happens to be wrong, it is a
     * figure that has no market.
     *
     * Nothing changes while storefronts are off: the resolver answers no market then, and both counts are the counts the platform has always
     * shown.
     */
    public function storeStats(): array
    {
        $market = StorefrontCatalog::storefront();

        return $this->safely(fn () => collect([
            'products'   => Product::active()->count(),
            'brands'     => Brand::where('status', 1)->count(),
            'categories' => Category::where('position', 0)->count(),
            'customers'  => $this->customersOf(market: $market),
            'orders'     => $this->ordersOf(market: $market),
        ]))->all();
    }

    /**
     * The orders this market sold. `OrderStorefront::narrow()` is the one place that rule lives, so the bar counts the same orders the
     * seller API and the panel narrow to -- including its rule that an order with no record is the default market's, which is every order
     * placed before the snapshot existed.
     */
    private function ordersOf(?string $market): int
    {
        return $market === null
            ? Order::query()->count()
            : app(OrderStorefront::class)->narrow(Order::query(), $market)->count();
    }

    /**
     * The customers this market has.
     *
     * One rule, and it is the platform's own rule about anything that records no market: what records none is the DEFAULT market's. A
     * customer account records no market -- there is one identity across the six, by design -- so every account is the default market's, and
     * `User::count()` is the right answer there and is byte for byte the answer the bar has always given. Another market has the accounts
     * that have shopped in it, which is the only thing that makes a shared account that market's.
     *
     * A figure a market has not earned is worse than a smaller one: a market that has sold nothing says so.
     *
     * **An open question for the owner rather than a coding decision:** a guest checkout records a customer id that is not an account, so a
     * market's figure counts a guest buyer as a customer, and a customer who shops in two markets is counted in both. Both are defensible
     * for a marketing bar and neither is defensible silently, so they are written here and in the card.
     */
    private function customersOf(?string $market): int
    {
        if ($market === null || $market === StorefrontResolver::fromConfig()->defaultCountry()) {
            return \App\Models\User::count();
        }

        return app(OrderStorefront::class)->narrow(Order::query(), $market)->distinct()->count('customer_id');
    }

    /** The newest published blog posts (Blog module), or an empty list when the module is off. */
    public function blogPosts(int $limit): Collection
    {
        return $this->safely(function () use ($limit) {
            if (!class_exists(\Modules\Blog\app\Models\Blog::class)) {
                return collect();
            }

            return \Modules\Blog\app\Models\Blog::active()
                ->where('is_published', 1)
                ->whereDate('publish_date', '<=', date('Y-m-d'))
                ->latest('publish_date')
                ->take($this->bounded($limit, 12))
                ->get();
        });
    }

    /**
     * A bundle: the picked products plus what the set costs, before and after its discount.
     *
     * The rules are those of the basket ({@see BundleOffers}), so the price written here is the price charged: the units the button adds, whole coins
     * on every line, and
     * the discount on a seller's product only where the set says who pays for it.
     *
     * @return array{products: Collection, total: float, discounted: float, saved: float, percent: int}|null
     */
    public function bundle(array $settings): ?array
    {
        $products = app(BundleOffers::class)->productsOf($settings);
        if ($products->count() < 2) {
            return null;
        }

        $terms = BundleOffers::termsOfASection(['settings' => $settings]);
        $percent = BundleOffers::percentOf($settings);
        $wholesale = app(WholesalePrices::class);
        $chargedFor = static function (Product $product, float $percent): float {
            $units = BundleOffers::unitsOf($product);
            $discount = $units * (float) getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $product->unit_price, quantity: $units);
            $price = $units * (float) $product->unit_price;
            $taken = WholeCoins::of(amount: ($price - $discount) * $percent / 100);

            return $price - WholeCoins::of(amount: $discount + $taken);
        };
        $total = (float) $products->sum(static fn (Product $product): float => $chargedFor($product, 0));
        $discounted = (float) $products->sum(static fn (Product $product): float => $chargedFor(
            $product, BundleOffers::isGivenOnProductsOf(seller: $product->added_by, terms: $terms) && !$wholesale->isLowered(product: $product, units: BundleOffers::unitsOf($product)) ? $percent : 0,
        ));
        $saved = $total - $discounted;

        return [
            'products'   => $products,
            'total'      => $total,
            'discounted' => $discounted,
            'saved'      => $saved,
            'percent'    => $total > 0 ? (int) floor(round($saved / $total * 100, 6)) : 0,
        ];
    }

    /**
     * The seconds left until today's shipping cut-off, or null once it has passed.
     *
     * The cut-off is a wall-clock time in the store's own timezone, so "order within 2:14" means
     * the same thing to the merchant packing the boxes and to the customer reading the page.
     */
    public function shippingCutoff(string $time): ?int
    {
        try {
            $now = now();
            $cutoff = $now->copy()->setTimeFromTimeString($time !== '' ? $time : '16:00');
            // Carbon counts FROM the receiver: read it the other way round and today's cut-off comes
            // back negative, which renders as a dead 00:00:00 clock.
            $seconds = (int) $now->diffInSeconds($cutoff, absolute: false);

            return $seconds > 0 ? $seconds : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The banners, among the given ones, that point at a product the storefront of this request may not sell. A banner belongs to no country, but the product it points at does: another storefront's
     * product is neither shown nor opened. Nothing is left out for a request that is not narrowed to a storefront, and nothing is read for it.
     *
     * Asked the other way round — which of them the storefront IS offered — so that the empty answer a failed read gives back leaves every one of them out instead of none: a card held back is a gap in
     * a section, a card let through is another country's product on the page.
     *
     * @param list<int> $among
     * @return list<int>
     */
    private function bannersNotOfferedByTheStorefront(array $among): array
    {
        if (StorefrontCatalog::storefront() === null || $among === []) {
            return [];
        }

        $offered = $this->safely(fn () => app(BannerPlacementService::class)
            ->narrowToTheStorefront(banners: Banner::query()->whereIn('id', $among))
            ->pluck('id'));

        return array_values(array_diff($among, $offered->all()));
    }

    /** Clamp a merchant-supplied count so a stray value cannot fetch the whole catalogue. */
    private function bounded(int $value, int $max): int
    {
        return max(1, min($value, $max));
    }

    /** Run a read; a broken query returns nothing rather than taking the storefront down. */
    private function safely(callable $query): Collection
    {
        try {
            $result = $query();
        } catch (\Throwable $exception) {
            report($exception);
            return collect();
        }

        return $result instanceof Collection ? $result : collect($result);
    }
}

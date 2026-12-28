<?php

namespace App\Services\Theme;

use App\Models\Brand;
use App\Models\Category;
use App\Models\ExperiencePage;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Theme\Components\ComponentLibrary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The pages the shop already has, as places a theme arranges sections around: above and below what the page itself does.
 *
 * What the page does is one locked row among those sections. It can be stood higher or lower and be given a width and a side for its column, and it cannot be
 * hidden, copied or removed. The website draws all of it; the customer app draws its own screen and stands the same sections around it.
 */
final class ShopScreens
{
    public const PREFIX = 'shop-';

    /** The locked row that stands for what the page itself does. */
    public const THE_PAGE = 'page_core';

    public const ZONE = 'screen';

    /** What a page is dressed in from outside. The rest of what is arranged is asked for while the page is written. */
    public const WORN = ['side', 'columns', 'page_width', 'page_heading'];

    /** A campaign among the products of a list. */
    private const TILE = ['tile_image', 'tile_image_alt', 'tile_title', 'tile_text', 'tile_link', 'tile_color', 'tile_position'];

    /** What the head of a list says and shows where it stands beside its picture. */
    private const HEADING = ['heading_text', 'heading_image', 'heading_image_alt', 'heading_link'];

    private const SEARCHES = 'search';

    private const ON_OFFER = ['discounted', 'featured_deal', 'flash-deals', 'clearance_sale'];

    /** Nothing here leads away from paying, and nothing here is the merchant's own code. */
    private const WHILE_PAYING = ['usp_strip', 'section_heading', 'rich_text', 'faq', 'shipping_cutoff', 'divider', 'spacer'];

    private const IN_THE_BASKET = [...self::WHILE_PAYING, 'announcement_bar', 'coupon_strip', 'product_slider', 'recently_viewed', 'bundle', 'category_grid', 'interest_tiles', 'banner_strip'];

    private const NOT_BESIDE_AN_ACCOUNT = ['custom_html'];

    /** `routes` are the addresses it is, `page` what of the page itself may be arranged, `only` and `never` the kinds of section it takes. */
    private const SCREENS = [
        'shop-products' => ['title' => 'screen_products', 'routes' => ['products', 'featured-products', 'latest-products', 'best-selling-products', 'top-rated-products', 'most-favorite-products'], 'page' => ['side', 'columns', 'page_width', 'page_heading', ...self::HEADING, 'shopper_may_change_columns', ...self::TILE]],
        'shop-category' => ['title' => 'screen_category', 'routes' => ['category-products'], 'page' => ['side', 'columns', 'page_width', 'page_heading', ...self::HEADING, 'shopper_may_change_columns', ...self::TILE]],
        'shop-categories' => ['title' => 'screen_categories', 'routes' => ['categories'], 'page' => ['page_width', 'page_heading']],
        'shop-brands' => ['title' => 'screen_brands', 'routes' => ['brands'], 'page' => ['page_width', 'page_heading']],
        'shop-brand' => ['title' => 'screen_brand', 'routes' => ['brand-products'], 'page' => ['side', 'columns', 'page_width', 'page_heading', ...self::HEADING, 'shopper_may_change_columns', ...self::TILE]],
        'shop-offers' => ['title' => 'screen_offers', 'routes' => ['discounted-products', 'featured-deal-products', 'clearance-sale-products', 'flash-deals'], 'page' => ['side', 'columns', 'page_width', 'page_heading']],
        'shop-search' => ['title' => 'screen_search', 'routes' => [], 'page' => ['side', 'columns', 'page_width', 'page_heading', ...self::HEADING, 'shopper_may_change_columns']],
        'shop-product' => ['title' => 'screen_product', 'routes' => ['product'], 'page' => ['side', 'page_width', 'bought_together', 'related_products']],
        'shop-vendors' => ['title' => 'screen_vendors', 'routes' => ['vendors', 'search-shop'], 'page' => ['side', 'page_width', 'page_heading']],
        'shop-vendor' => ['title' => 'screen_vendor', 'routes' => ['vendor-shop'], 'page' => ['side', 'columns', 'page_width']],
        'shop-cart' => ['title' => 'screen_cart', 'routes' => ['shop-cart'], 'page' => ['side', 'page_width'], 'only' => self::IN_THE_BASKET],
        'shop-checkout' => ['title' => 'screen_checkout', 'routes' => ['checkout-details', 'checkout-payment'], 'page' => ['side', 'page_width'], 'only' => self::WHILE_PAYING],
        'shop-account' => ['title' => 'screen_account', 'routes' => ['my-account', 'user-account', 'account-address', 'account-address-add', 'account-tickets', 'user-coupons'], 'page' => ['side', 'page_width'], 'never' => self::NOT_BESIDE_AN_ACCOUNT],
        'shop-wishlist' => ['title' => 'screen_wishlist', 'routes' => ['wishlists'], 'page' => ['side', 'page_width'], 'never' => self::NOT_BESIDE_AN_ACCOUNT],
        'shop-orders' => ['title' => 'screen_orders', 'routes' => ['account-oder', 'account-order-details'], 'page' => ['side', 'page_width'], 'never' => self::NOT_BESIDE_AN_ACCOUNT],
        'shop-wallet' => ['title' => 'screen_wallet', 'routes' => ['wallet'], 'page' => ['side', 'page_width'], 'never' => self::NOT_BESIDE_AN_ACCOUNT],
        'shop-loyalty' => ['title' => 'screen_loyalty', 'routes' => ['loyalty'], 'page' => ['side', 'page_width'], 'never' => self::NOT_BESIDE_AN_ACCOUNT],
        'shop-contact' => ['title' => 'screen_contact', 'routes' => ['contacts'], 'page' => ['side', 'page_width']],
        'shop-content' => ['title' => 'screen_content', 'routes' => ['business-page.view', 'helpTopic'], 'page' => ['page_width', 'page_heading']],
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::SCREENS);
    }

    public static function has(string $slug): bool
    {
        return isset(self::SCREENS[$slug]);
    }

    public static function titleOf(string $slug): string
    {
        return self::SCREENS[$slug]['title'];
    }

    /** @return list<array{id: null, slug: string, title: string, kind: string, enabled: bool, channel: string}> as the editor lists pages */
    public static function pages(): array
    {
        return array_map(static fn (string $slug): array => [
            'id' => null, 'slug' => $slug, 'title' => translate(self::titleOf(slug: $slug)), 'kind' => self::ZONE, 'enabled' => true, 'channel' => ExperiencePage::CHANNEL_SHARED,
        ], self::slugs());
    }

    /** Which of them a request is, or null for a page a theme arranges nothing around. */
    public static function ofRequest(Request $request): ?string
    {
        $route = $request->route()?->getName();
        if ($route === 'products') {
            return self::ofTheProductList(request: $request);
        }

        return $route === null ? null : array_key_first(array_filter(self::SCREENS, static fn (array $screen): bool => in_array($route, $screen['routes'], true)));
    }

    private static function ofTheProductList(Request $request): string
    {
        $from = $request->query('data_from');

        return match (true) {
            $from === self::SEARCHES || $request->filled('name') || $request->filled('product_name') || $request->filled('search') => 'shop-search',
            $request->filled('category_id') || $from === 'category' => 'shop-category',
            $request->filled('brand_id') || $from === 'brand' => 'shop-brand',
            in_array($from, self::ON_OFFER, true) || in_array($request->query('offer_type'), self::ON_OFFER, true) => 'shop-offers',
            default => 'shop-products',
        };
    }

    public static function takes(string $slug, string $type): bool
    {
        $screen = self::SCREENS[$slug];
        $pages = ComponentLibrary::sections()[$type]['pages'] ?? [];

        return in_array('home', $pages, true)
            && in_array($type, $screen['only'] ?? [$type], true)
            && !in_array($type, $screen['never'] ?? [], true);
    }

    /** @return list<string> what of the page itself may be arranged there */
    public static function arrangedBy(string $slug): array
    {
        return self::SCREENS[$slug]['page'] ?? [];
    }

    /** Whether its head can stand beside a picture: only the lists of products have one that does. */
    public static function hasAHeadBesideAPicture(string $slug): bool
    {
        return in_array('heading_image', self::arrangedBy(slug: $slug), true);
    }

    /**
     * Where the editor shows it: the page itself with something real on it, or null for one that needs a customer or a basket first. Where a section is kept for some
     * brands or departments, one of those is opened, so that it is seen.
     *
     * @return array{0: string, 1: array<string, string>}|null
     */
    public static function sampleOf(string $slug, ?int $brandId = null, ?int $departmentId = null): ?array
    {
        $sample = match ($slug) {
            'shop-product' => Product::active()
                ->when($brandId, static fn (Builder $query) => $query->orderByRaw('brand_id = ? desc', [$brandId]))
                ->when($departmentId, static fn (Builder $query) => $query->orderByRaw('(category_id = ? or sub_category_id = ? or sub_sub_category_id = ?) desc', array_fill(0, 3, $departmentId)))
                ->latest('id')->value('slug'),
            'shop-category' => Category::query()
                ->when($departmentId, static fn (Builder $query) => $query->orderByRaw('id = ? desc', [$departmentId]), static fn (Builder $query) => $query->where('position', 0))->orderBy('priority')->value('slug'),
            'shop-brand' => Brand::query()->where('status', 1)->when($brandId, static fn (Builder $query) => $query->orderByRaw('id = ? desc', [$brandId]))->orderBy('id')->value('slug'),
            'shop-vendor' => Shop::query()->where('author_type', 'admin')->value('slug'),
            default => null,
        };

        return match ($slug) {
            'shop-product', 'shop-category', 'shop-brand', 'shop-vendor' => $sample === null ? null : [self::SCREENS[$slug]['routes'][0], ['slug' => $sample]],
            'shop-products' => ['products', []],
            'shop-search' => ['products', ['data_from' => self::SEARCHES]],
            'shop-offers', 'shop-categories', 'shop-brands', 'shop-vendors', 'shop-contact' => [self::SCREENS[$slug]['routes'][0], []],
            'shop-content' => ['helpTopic', []],
            default => null,
        };
    }
}

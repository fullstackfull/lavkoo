<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\WayToTheBasket;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Carbon;
use Locale;

/** What a reader is told where the visits keep a name of their own: "(direct)", "/product/{slug}", "en_US". What nobody has a word for is told as it was kept. */
final class WordsOfTheVisits
{
    /** The kinds of page a visit walks through, and the picture each is known by. */
    public const PAGE_ICONS = [
        'home' => 'home', 'list' => 'grid', 'product' => 'bottle', 'cart' => 'orders', 'checkout' => 'card', 'ordered' => 'check-circle',
        'shop' => 'store', 'account' => 'user', 'reading' => 'file-text', 'app' => 'phone', 'other' => 'browser',
    ];

    public static function of(string $dimension, string $key): string
    {
        if (in_array($key, ['', '(not set)', 'unknown'], true)) {
            return self::ofNothing($dimension);
        }

        return match ($dimension) {
            'source' => self::ofSource($key),
            'medium' => self::ofMedium($key),
            'device' => self::ofDevice($key),
            'os', 'browser' => $key === 'Other' ? translate('another_one') : $key,
            'language' => self::ofLanguage($key),
            'country' => self::ofCountry($key),
            'new_vs_returning' => $key === 'new' ? translate('here_for_the_first_time') : translate('came_back'),
            'attribution_basis' => self::ofBasis($key),
            'path', 'landing_path' => self::ofPage($key),
            'event' => self::ofEvent($key),
            'weekday' => self::ofDay((int) $key),
            'gateway' => self::ofGateway($key),
            default => $key,
        };
    }

    /**
     * What an event was about: by its name where it has one, everything else by what it is and its number.
     *
     * @param array<string, array<int, string>> $names ThingsOfTheVisits::namesIn(), where they were looked up
     */
    public static function ofThing(?string $kind, int|string|null $id, array $names = []): ?string
    {
        if ($kind === null || $kind === '' || $id === null || $id === '') {
            return null;
        }

        return $names[$kind][(int) $id] ?? match ($kind) {
            'product' => translate('product') . ' #' . $id,
            'brand' => translate('brand') . ' #' . $id,
            'category' => translate('category') . ' #' . $id,
            'shop', 'vendor' => translate('shop') . ' #' . $id,
            'order' => translate('order') . ' #' . $id,
            'banner' => translate('banner') . ' #' . $id,
            'theme_section' => isset(WayToTheBasket::PARTS[$id]) ? translate(WayToTheBasket::PARTS[$id]) : (str_starts_with((string) $id, 'campaign-') ? translate('campaign') . ' #' . substr((string) $id, 9) : translate('section') . ' #' . $id),
            'campaign' => translate('campaign') . ' #' . $id,
            'gateway' => self::ofGateway((string) $id),
            'search_term', 'coupon' => (string) $id,
            default => null,
        };
    }

    /** Where it happened: the thing it was about, else the page, else nothing, because the address an app asks tells nobody anything. */
    public static function ofPlace(object $event, array $names = []): string
    {
        $isAPage = $event->path && self::kindOfPage($event->path) !== 'app';

        return self::ofThing(kind: $event->entity_type, id: $event->entity_id, names: $names) ?? ($isAPage ? self::of(dimension: 'path', key: $event->path) : '');
    }

    public static function ofChannel(?string $channel): string
    {
        return match ($channel) {
            'web' => translate('the_website'),
            'app' => translate('the_app'),
            'api' => translate('by_api'),
            default => (string) $channel,
        };
    }

    /** The market whose own money it is, or the only one that sells in it; none where the shop sells in one country and the money is its own. */
    public static function marketOf(?string $currencyCode): ?string
    {
        $storefronts = StorefrontResolver::fromConfig();
        $sellInIt = array_filter($storefronts->configuredCountries(), static fn (string $storefront): bool => $storefronts->currencyOf($storefront) === $currencyCode);
        $markets = array_values(array_unique(array_map($storefronts->countryOf(...), $sellInIt)));

        $home = substr((string) $currencyCode, 0, 2);

        $market = match (true) {
            in_array($home, $markets, true) => $home,
            count($markets) === 1 => $markets[0],
            default => null,
        };

        return StorefrontChoice::isTold(country: $market) ? $market : null;
    }

    /** How long ago it was; what is less than a minute old is told as that, because nobody counts its seconds. */
    public static function howLongAgo(string $moment): string
    {
        $then = Carbon::parse($moment);

        return $then->diffInSeconds(Carbon::now()) < 60 ? translate('a_moment_ago') : $then->locale(self::reader())->diffForHumans();
    }

    /** @return list<string> the seven days from Sunday, as the visits count them */
    public static function days(): array
    {
        return array_map(self::ofDay(...), range(0, 6));
    }

    public static function ofDay(int $day): string
    {
        return dateForItsReaders(Carbon::parse('2023-01-01')->addDays($day), 'l');
    }

    public static function ofHour(int $hour): string
    {
        return sprintf('%02d:00', $hour);
    }

    public static function ofKindOfPage(string $kind): string
    {
        return match ($kind) {
            'home' => translate('the_front_page'),
            'list' => translate('the_shelves'),
            'product' => translate('a_product'),
            'cart' => translate('the_basket'),
            'checkout' => translate('the_checkout'),
            'ordered' => translate('ordered_it'),
            'shop' => translate('a_shop'),
            'account' => translate('the_account_of_the_customer'),
            'reading' => translate('something_to_read'),
            'app' => translate('the_app'),
            default => translate('another_page'),
        };
    }

    /** The picture of a page: the app asks for its pages under /api. */
    public static function iconOfPage(string $path): string
    {
        return self::PAGE_ICONS[self::kindOfPage($path)];
    }

    public static function kindOfPage(string $path): string
    {
        return preg_match('#^/?api/#', $path) === 1 ? 'app' : WaysThroughTheShop::kindOf('/' . ltrim($path, '/'));
    }

    private static function ofPage(string $path): string
    {
        return match ('/' . trim($path, '/')) {
            '/' => translate('the_front_page'),
            '/api' => translate('the_app'),
            '/products' => translate('the_shelves'),
            '/product/{slug}' => translate('the_page_of_a_product'),
            '/shop-cart' => translate('the_basket'),
            '/checkout-details' => translate('checkout_address_and_shipping'),
            '/checkout-payment' => translate('checkout_payment'),
            '/checkout-complete', '/order-placed', '/order-placed-success' => translate('the_order_is_placed'),
            '/payment-fail' => translate('the_payment_failed_page'),
            '/customer/auth/login' => translate('sign_in_page'),
            '/customer/auth/sign-up' => translate('sign_up_page'),
            '/customer/auth/reset-password', '/customer/auth/recover-password' => translate('forgotten_password'),
            '/my-account', '/user-account' => translate('the_account_of_the_customer'),
            '/account-oder' => translate('the_customers_orders'),
            '/account-order-details' => translate('one_order_of_the_customer'),
            '/track-order', '/track-order/result-view' => translate('tracking_an_order'),
            '/wishlists' => translate('the_wish_list'),
            '/vendors' => translate('all_shops'),
            '/vendor-shop/{slug}' => translate('a_shop'),
            '/brands' => translate('the_brands'),
            '/flash-deals/{id}' => translate('a_flash_deal'),
            '/blog' => translate('the_blog'),
            '/blog/{slug}', '/app/blog/{slug}' => translate('an_article'),
            '/p/{slug}' => translate('a_short_link_to_a_product'),
            default => self::kindOfPage($path) === 'app' ? self::ofPageOfTheApp($path) : $path,
        };
    }

    /** The app asks for its pages under /api, by the address of what it needs there; the reader is told which page that was. */
    private static function ofPageOfTheApp(string $path): string
    {
        $asked = preg_replace('#^/?api/(v\\d+/)?#', '', $path);
        $page = match (explode('/', $asked)[0]) {
            'cart' => translate('the_basket'),
            'products', 'categories', 'brands' => translate('the_shelves'),
            'customer', 'auth' => translate('the_account_of_the_customer'),
            'seller', 'shops' => translate('a_shop'),
            'config', 'banners', 'theme' => translate('the_front_page'),
            default => $asked,
        };

        return translate('in_the_app') . ': ' . $page;
    }

    private static function ofSource(string $source): string
    {
        return match (strtolower($source)) {
            '(direct)' => translate('straight_to_the_shop'),
            'google' => 'Google',
            'bing' => 'Bing',
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'tiktok' => 'TikTok',
            'snapchat' => 'Snapchat',
            'youtube' => 'YouTube',
            'whatsapp' => 'WhatsApp',
            'telegram' => 'Telegram',
            'twitter', 'x' => 'X',
            'email' => translate('letters_by_email'),
            'print' => translate('something_printed'),
            default => $source,
        };
    }

    private static function ofMedium(string $medium): string
    {
        return match (strtolower($medium)) {
            '(none)' => translate('no_link_brought_them'),
            'organic' => translate('found_by_searching'),
            'social' => translate('social_media'),
            'referral' => translate('a_link_on_another_site'),
            'email' => translate('letters_by_email'),
            'cpc', 'ppc', 'paid', 'paidsearch' => translate('paid_ads'),
            'qr' => translate('a_code_that_was_scanned'),
            'influencer' => translate('an_influencer'),
            'story' => translate('a_story'),
            default => $medium,
        };
    }

    private static function ofDevice(string $device): string
    {
        return match ($device) {
            'mobile' => translate('a_phone'),
            'desktop' => translate('a_computer'),
            'tablet' => translate('a_tablet'),
            'app' => translate('the_app'),
            default => $device,
        };
    }

    private static function ofLanguage(string $language): string
    {
        if ($language === '*') {
            return translate('any_language');
        }

        $named = Locale::getDisplayLanguage($language, self::reader());

        return $named === '' ? $language : mb_strtoupper(mb_substr($named, 0, 1)) . mb_substr($named, 1);
    }

    private static function ofCountry(string $country): string
    {
        return in_array(strtoupper($country), array_map(strtoupper(...), StorefrontResolver::fromConfig()->configuredCountries()), true)
            ? StorefrontChoice::nameOf(country: $country)
            : (Locale::getDisplayRegion('-' . $country, self::reader()) ?: $country);
    }

    private static function ofBasis(string $basis): string
    {
        return match ($basis) {
            'campaign_link' => translate('by_a_link_of_a_campaign'),
            'utm' => translate('by_the_marks_in_the_address'),
            'click_id' => translate('by_the_number_of_an_ad'),
            'referrer' => translate('by_the_page_they_came_from'),
            'direct' => translate('nothing_told_us'),
            default => $basis,
        };
    }

    private static function ofGateway(string $gateway): string
    {
        return match ($gateway) {
            'cash_on_delivery' => translate('cash_on_delivery'),
            'offline_payment' => translate('offline_payment'),
            'wallet', 'pay_by_wallet' => translate('wallet'),
            default => ucwords(str_replace('_', ' ', $gateway)),
        };
    }

    private static function ofNothing(string $dimension): string
    {
        return match ($dimension) {
            'campaign' => translate('without_a_campaign'),
            'app_version' => translate('not_in_the_app'),
            default => translate('not_known'),
        };
    }

    private static function reader(): string
    {
        return getLanguageCode(country_code: getDefaultLanguage());
    }

    private static function ofEvent(string $event): string
    {
        return match ($event) {
            'page_viewed' => translate('page_viewed'),
            'product_viewed' => translate('product_viewed'),
            'product_list_viewed' => translate('product_list_viewed'),
            'category_viewed' => translate('category_viewed'),
            'shop_viewed' => translate('shop_viewed'),
            'brand_viewed' => translate('brand_viewed'),
            'search_performed' => translate('search_performed'),
            'search_no_results' => translate('search_no_results'),
            'cart_added' => translate('cart_added'),
            'cart_removed' => translate('cart_removed'),
            'cart_updated' => translate('cart_updated'),
            'cart_viewed' => translate('cart_viewed'),
            'wishlist_added' => translate('wishlist_added'),
            'compare_added' => translate('compare_added'),
            'checkout_started' => translate('checkout_started'),
            'checkout_address_set' => translate('checkout_address_set'),
            'checkout_shipping_set' => translate('checkout_shipping_set'),
            'checkout_payment_selected' => translate('checkout_payment_selected'),
            'coupon_applied' => translate('coupon_applied'),
            'coupon_rejected' => translate('coupon_rejected'),
            'payment_started' => translate('payment_started'),
            'payment_succeeded' => translate('payment_succeeded'),
            'payment_failed' => translate('Payment_failed'),
            'order_placed' => translate('order_placed'),
            'order_cancelled' => translate('order_cancelled'),
            'order_delivered' => translate('order_delivered'),
            'order_returned' => translate('order_returned'),
            'order_failed' => translate('order_failed'),
            'refund_requested' => translate('refund_requested'),
            'signed_up' => translate('signed_up'),
            'signed_in' => translate('signed_in'),
            'review_submitted' => translate('review_submitted'),
            'campaign_clicked' => translate('campaign_clicked'),
            'banner_clicked' => translate('banner_clicked'),
            'section_viewed' => translate('section_viewed'),
            'section_clicked' => translate('something_in_a_part_of_the_page_was_taken'),
            'payout_requested' => translate('payout_requested'),
            'kyc_submitted' => translate('kyc_submitted'),
            default => $event,
        };
    }
}

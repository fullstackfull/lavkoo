<?php

namespace App\Services\Marketing;

use App\Models\ShippingAddress;
use App\Services\Address\AddressCountry;
use App\Services\Markets\MarketRegister;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

/**
 * Which market a marketing message, or an answer about one, belongs to.
 *
 * IT IS THE MARKET OF THE SHOP THAT SPEAKS, and one shop is one market. A person agrees to be written to by a shop, so a
 * reminder about a Kuwaiti cart is the Kuwaiti shop's message whatever country the person last had something delivered
 * to: it needs the consent given to that shop, and its unsubscribe link withdraws that consent and no other. The senders
 * name the shop of what they write about (the products of a cart, the storefront a sign-up came through) and the forms
 * name the shop being served, so the writer and the reader of a decision always file it under the same key.
 *
 * WHILE STOREFRONTS ARE OFF THERE IS ONE SHOP, the home market's, and every message and every answer is its own.
 *
 * THE ADDRESS IS THE LAST FALLBACK, and only while storefronts are on: a cart whose products belong to no shop, or an
 * answer recorded where no shop is being served. A person's newest address then names the market, and the home market
 * answers for a person who has none.
 */
final class MarketingMarket
{
    /**
     * The market a subject is filed under when nothing else names one.
     *
     * A configured value that is not one of the six markets is IGNORED rather than passed on. `market` is char(2):
     * 'Saudi Arabia' in the environment was stored as 'SA' by a non-strict MySQL and then never matched again, so a
     * recorded withdrawal stopped being honoured and two clicks wrote two rows — measured on MariaDB 10.11.14 by an
     * independent review, and it raises 1406 under the strict-mode job. One typed setting is not allowed to do that.
     */
    public static function homeMarket(): string
    {
        $configured = Config::get('marketing.consent.home_market');

        return is_string($configured) && MarketingConsent::isMarket($configured) ? MarketingConsent::market($configured) : HomeCountry::code();
    }

    /**
     * The market of the shop a message or an answer is about: that shop's own key, because a yes to one shop is no yes to another of its country.
     *
     * Null, an empty value and one that names no market name no shop.
     */
    public static function ofTheShop(?string $country, ?int $customerId = null, bool $isGuest = false): string
    {
        $storefronts = StorefrontResolver::fromConfig();

        if (!$storefronts->isEnabled()) {
            return self::homeMarket();
        }

        $market = (string) StorefrontResolver::recordedStorefront(countryCode: $country);

        return MarketingConsent::isMarket($market) ? $market : self::forCustomer(customerId: $customerId, isGuest: $isGuest);
    }

    /** The market of the shop this request is served from: where a form is filled in, a box is ticked or an account is opened. */
    public static function ofTheShopBeingServed(?int $customerId = null): string
    {
        return self::ofTheShop(country: StorefrontCatalog::storefront(), customerId: $customerId);
    }

    /**
     * The market of every shop this platform has or may open, for an answer that says no to a shop it cannot name.
     *
     * @return list<string>
     */
    public static function ofEveryShop(): array
    {
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->isEnabled()
            ? [...HomeCountry::with(MarketingConsent::MARKETS), ...MarketRegister::addedCountries(), ...array_filter($storefronts->configuredCountries(), StorefrontCountry::isASecondShop(...))]
            : [self::homeMarket()];
    }

    /** The market of a customer's newest address, or the home market when they have none that names a market. */
    public static function forCustomer(?int $customerId, bool $isGuest = false): string
    {
        if (!$customerId || !Schema::hasTable('shipping_addresses')) {
            return self::homeMarket();
        }

        $countries = ShippingAddress::query()
            ->where('customer_id', $customerId)
            ->where('is_guest', $isGuest ? 1 : 0)
            ->orderByDesc('id')
            ->pluck('country');

        foreach ($countries as $country) {
            $code = AddressCountry::isoCode(is_string($country) ? $country : null);
            if ($code !== null) {
                return $code;
            }
        }

        return self::homeMarket();
    }
}

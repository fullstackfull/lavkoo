<?php

namespace App\Services\Shipping;

use App\Models\Cart;
use App\Models\ShippingAddress;
use App\Services\Checkout\BundleDiscount;
use App\Services\Marketplace\ShippingRateService;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a basket is charged for shipping to its destination (H1-08), for whichever surface is asking.
 *
 * The website put the chosen method's cost through the destination's zone rule and the REST API wrote the method's own cost with no zone
 * anywhere near it, so with `zone_wise_shipping` on the same basket going to the same address was charged one figure in a browser and
 * another in the app. A customer quoted one and charged the other has been quoted wrongly in one of them, and nothing in the platform
 * said which. One service answers both now.
 *
 * It only ever REPLACES the method's cost where a zone serves the destination: no zone, no address, or the setting off, and the method's
 * own cost stands exactly as it does today. So a shop that has never made a zone is unchanged by this, which is every shop.
 *
 * The value it rates against is the basket's own rows -- price less discount, times quantity -- because a free-over threshold is about
 * what the customer is spending on goods.
 */
final class DestinationShippingCost
{
    public function __construct(private readonly ShippingRateService $rates = new ShippingRateService())
    {
    }

    public static function isOn(): bool
    {
        return (bool) getWebConfig(name: 'zone_wise_shipping');
    }

    /**
     * The cost to write for this cart group, given the method the customer chose and the address the order is going to.
     *
     * @param int|string|null $addressId the destination address, or null while none has been chosen
     */
    public function forCartGroup(string|int $cartGroupId, float $methodCost, int|string|null $addressId, int|string|null $methodId = null): float
    {
        return $this->quoteFor($cartGroupId, $methodCost, $addressId, $methodId)['cost'];
    }

    /**
     * The cost AND the rule that produced it, as `zone:{id}` or `method:{id}`.
     *
     * The charge alone cannot be explained afterwards: a zone's rate and a method's own cost are different decisions that land in the same
     * column, and once the zones change nobody can tell which one a past order was charged under. So whichever decided it says so, and the
     * order keeps that beside the figure.
     *
     * @param int|string|null $addressId the destination address, or null while none has been chosen
     * @param int|string|null $methodId the shipping method the customer chose, for the source when no zone applies
     * @return array{cost: float, source: ?string}
     */
    public function quoteFor(string|int $cartGroupId, float $methodCost, int|string|null $addressId, int|string|null $methodId = null): array
    {
        $fromTheMethod = ['cost' => $methodCost, 'source' => $methodId === null ? null : 'method:' . $methodId];

        $address = $addressId === null || !Schema::hasTable('shipping_addresses') ? null : ShippingAddress::find($addressId);

        // The ROUTE first, where there is one. A route is more specific than a destination: Riyadh to Kuwait City and Kuwait City to
        // Riyadh are two prices, from two warehouses, in two currencies, and a zone that rates "Kuwait" cannot tell them apart. It has
        // its own switch and its own table rather than the zone setting, so a shop can price its routes without turning zones on --
        // tying it to `zone_wise_shipping` would have made it undiscoverable.
        $route = $this->crossBorderRoute(cartGroupId: $cartGroupId, address: $address);

        if ($route !== null) {
            return $route;
        }

        if (!self::isOn() || $address === null) {
            return $fromTheMethod;
        }

        $rate = $this->rates->rateFor(
            $address->country,
            $this->basketWeightInKilograms($cartGroupId),
            $this->basketValue($cartGroupId),
            $address->state,
        );

        return $rate === null
            ? $fromTheMethod
            : ['cost' => (float) $rate['cost'], 'source' => 'zone:' . $rate['zone']->id];
    }

    /**
     * The rate of this basket's own ROUTE, or null when there is nothing a route can say (H1-07).
     *
     * `CrossBorderRouteRate` was built with its table, its three decimals and its decimal arithmetic, and it had NO CALLER: a route rate
     * nobody asks is a rate nobody charges, which is the same shape as a capability register only a report consulted. This is the caller,
     * and it is here rather than at the two surfaces for the reason this whole service exists -- the website and the app must be told the
     * same figure, and two call sites are two chances to differ.
     *
     * Null for everything it cannot answer, so every caller then charges exactly what it charges today: no address, the switch off, no
     * table, a market shipping to itself, a basket whose selling market is unknown, a storefront with no currency of its own (which is
     * every default storefront, where a row typed in another currency is not an answer), or a parcel outside every band.
     *
     * **The source is the basket's selling market, with no fallback.** `StorefrontCatalog::countryOfCartGroup()` is the one reader of
     * that question, and it answers null while storefronts are off or when the group's products name no country. `CheckoutCustomsQuote`
     * falls back to the default market for the same question, deliberately, because a duty of nothing is the right answer for a domestic
     * basket -- a PRICE has no such safe default, and charging a route rate for a route the basket is not on would be charging the wrong
     * money.
     *
     * The weight and the value are handed over as TEXT at three decimals, because that is the unit a band is written in (a fils) and the
     * rate service compares with bcmath: a float would put a parcel in the wrong band at the edge.
     *
     * @return array{cost: float, source: string}|null
     */
    private function crossBorderRoute(string|int $cartGroupId, ?ShippingAddress $address): ?array
    {
        $rates = app(CrossBorderRouteRate::class);

        if ($address === null || !$rates->isEnabled()) {
            return null;
        }

        $source = StorefrontCatalog::countryOfCartGroup((string) $cartGroupId);
        $destination = DestinationCountryCode::of($address->country);

        if ($source === null || $destination === null) {
            return null;
        }

        $quote = $rates->quote(
            source: $source,
            destination: $destination,
            currency: (string) (app(StorefrontCurrency::class)->currencyCodeInForce() ?? ''),
            weight: $this->asText($this->basketWeightInKilograms($cartGroupId)),
            orderValue: $this->asText($this->basketValue($cartGroupId)),
        );

        return $quote === null ? null : ['cost' => (float) $quote['cost'], 'source' => 'route:' . $quote['rate_id']];
    }

    /** A figure as the rate service reads one: plain text at three decimals, never exponent notation. */
    private function asText(float $amount): string
    {
        return number_format($amount, 3, '.', '');
    }

    /**
     * What the basket weighs, in kilograms, out of the products' own recorded weights.
     *
     * Every caller passed 0 before this, so a zone's `per_kg_cost` was a setting the platform collected and then ignored: a shop that
     * wrote one charged the base cost and nothing else, for ever, with no sign that its rule was not being applied.
     *
     * It is dormant without being switched off, which is the honest kind of dormant here. `products.weight_grams` is null for every
     * product that exists (H1-03 added the column empty), so the weight is 0 and the cost is what it was; the first shop to record a
     * weight is a shop asking for its per-kilogram rule to apply. Grams, because a carrier's rate table is banded in grams and a float
     * weight rounds a parcel into the wrong band -- the division happens once, here, at the end.
     */
    private function basketWeightInKilograms(string|int $cartGroupId): float
    {
        if (!Schema::hasTable('carts') || !Schema::hasTable('products') || !Schema::hasColumn('products', 'weight_grams')) {
            return 0.0;
        }

        $grams = (int) DB::table('carts')
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->where('carts.cart_group_id', $cartGroupId)
            ->sum(DB::raw('COALESCE(products.weight_grams, 0) * carts.quantity'));

        return $grams / 1000;
    }

    /** What the basket is worth in goods: price less discount, times quantity, over its rows. */
    private function basketValue(string|int $cartGroupId): float
    {
        if (!Schema::hasTable('carts')) {
            return 0.0;
        }

        return (float) app(BundleDiscount::class)->addTo(lines: Cart::where('cart_group_id', $cartGroupId)->get())
            ->sum(fn ($item) => ((float) $item->price - (float) $item->discount) * (int) $item->quantity);
    }
}

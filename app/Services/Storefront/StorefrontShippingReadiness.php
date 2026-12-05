<?php

namespace App\Services\Storefront;

use App\Models\ShippingMethod;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a storefront can quote a customer of it a delivery charge (I2-12).
 *
 * The preflight asked a market about its legal texts, their independent review, its currency, its selling company, its tax, its gateway,
 * its catalogue and its theme. SHIPPING was the one prerequisite the criterion named that nothing asked, and a market can fail it in a
 * way no other check sees: the platform's decision is that local shipping rules belong to a storefront and are NEVER inherited
 * ({@see StorefrontMarketRows}), so a market with no shipping method of its own reads NONE -- deliberately, because giving it the Saudi
 * method at a Saudi price in Saudi riyals is the inheritance the decision forbids. The customer reaches the delivery step, is offered
 * nothing, and cannot finish. Legal texts published, currency decided, gateway working, catalogue full, theme rendering, and the basket
 * cannot be delivered.
 *
 * **It asks the question the CHECKOUT asks, not a count of rows.** Twice over:
 *
 *  - a delivery charge comes out of `shipping_methods` only where a shipping type says `order_wise`; where it says `product_wise` the
 *    charge is each product's or each category's own (`CartManager::updateProductShippingCost`) and the method table quotes nothing at
 *    all, so such a platform is READY whatever that table holds -- a count of rows would have refused a market for the absence of rows
 *    nothing reads;
 *  - and which methods a market is OFFERED is {@see StorefrontShippingMethods::narrow()}, the listing's own narrowing, not
 *    `marketHasOwnMethods()`. The two differ for exactly one market and it is the one that matters: a method that names no market is the
 *    DEFAULT storefront's, so the default storefront is offered the unmarked methods of today while `marketHasOwnMethods()` -- which
 *    answers a different question, whether a market may charge a method in its OWN money -- counts none of them. Reading that one here
 *    would report the only market this platform actually sells in as unable to deliver.
 *
 * **The COURIER half is deliberately not asked here, and this is the place to say so.** Whether a carrier serves a route is
 * {@see \App\Services\Fulfillment\Support\ProviderRouteSupport}, asked per shipment by the dispatcher and the checkout (H1-02), because
 * it needs the PRODUCT's own provider -- a fact a market does not have. A market whose products are delivered in house needs no carrier
 * at all, so a market-level carrier check would either pass always or refuse markets the platform serves perfectly well.
 *
 * **A market before the shipping-method migration has run is ready, and that is the Saudi platform of today.** While `shipping_methods`
 * carries no market there is one set of methods for the whole platform, so every market reads the same ones and the question has no
 * per-market answer to give; refusing then would refuse the one market that is actually selling.
 *
 * **IT ANSWERS TRUE UNTIL IT IS SWITCHED ON** (`gcc.storefronts.sale_gate.needs_shipping`, which ships false), for the reason
 * {@see StorefrontCatalogueReadiness} and {@see \App\Services\Payments\StorefrontPaymentReadiness} ship off: what "ready to sell"
 * includes beyond the legal texts is the owner's open decision on D1-16, and a market must not be refused by a prerequisite nobody has
 * been asked about. With it off this costs one config read and asks the database nothing.
 */
#[Singleton]
final class StorefrontShippingReadiness
{
    public const NOT_ASKED = 'not_asked';

    public const ONE_SET_OF_METHODS_FOR_THE_PLATFORM = 'shipping_methods_are_not_kept_per_storefront_yet_so_every_market_reads_the_one_set';

    public const CHARGED_PER_PRODUCT = 'no_shipping_type_is_order_wise_so_a_delivery_charge_comes_from_the_products_and_not_from_a_method';

    public const READY = 'ready';

    public const NO_METHOD_OF_ITS_OWN = 'no_shipping_method_of_this_storefront_is_one_a_customer_of_it_could_be_offered';

    private const SHIPPING_TYPES = 'shipping_types';

    private const ORDER_WISE = 'order_wise';

    public function __construct(private readonly StorefrontShippingMethods $methods)
    {
    }

    /** Whether this is asked of a market at all. */
    public function isAsked(): bool
    {
        return (bool) config('gcc.storefronts.sale_gate.needs_shipping', false);
    }

    public function isReady(string $country): bool
    {
        return $this->reasonFor(country: $country) !== self::NO_METHOD_OF_ITS_OWN;
    }

    /** Why this market is or is not ready, in words an operator can act on. */
    public function reasonFor(string $country): string
    {
        if (!$this->isAsked()) {
            return self::NOT_ASKED;
        }

        if (!$this->methods->applies()) {
            return self::ONE_SET_OF_METHODS_FOR_THE_PLATFORM;
        }

        if (!$this->aDeliveryChargeComesFromAMethod()) {
            return self::CHARGED_PER_PRODUCT;
        }

        return $this->aMethodIsOffered(country: $country) ? self::READY : self::NO_METHOD_OF_ITS_OWN;
    }

    /**
     * Whether a customer of this market would be offered any active shipping method.
     *
     * Without the global scopes, and that is load-bearing rather than tidy, the same way {@see StorefrontCatalogueReadiness} needs it:
     * `ShippingMethod` carries `StaffCountryShippingScope`, so an employee restricted to one market would be told that another market
     * cannot deliver at all -- and a readiness report whose answer depends on who is reading it is worse than no report.
     */
    private function aMethodIsOffered(string $country): bool
    {
        return $this->methods
            ->narrow(ShippingMethod::query()->withoutGlobalScopes(), $country)
            ->where('status', 1)
            ->exists();
    }

    /**
     * Whether anything on this platform is charged a delivery cost out of `shipping_methods`.
     *
     * Asked of EVERY shipping type and not only the administrator's, because `shipping_method` may be `sellerwise_shipping`, under which
     * each seller carries its own type: one seller quoting order-wise is enough for the method table to be what a customer is charged
     * from. A platform whose `shipping_types` table is absent, empty or holds nothing order-wise charges from the lines, which is the
     * reading `CartManager::updateProductShippingCost` gives the same state.
     */
    private function aDeliveryChargeComesFromAMethod(): bool
    {
        if (!Schema::hasTable(self::SHIPPING_TYPES)) {
            return false;
        }

        return DB::table(self::SHIPPING_TYPES)->where('shipping_type', self::ORDER_WISE)->exists();
    }
}

<?php

namespace App\Services\PlatformAdmin;

use App\Services\Marketplace\MarketShopFigures;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Services\Storefront\StorefrontShippingReadiness;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may work in ONE market, and whether the market can get a parcel to a customer (L-13): the staff and logistics half of the country drill-down.
 *
 * **Counts and switches, never a person.** A scope row names an employee or a shop's staff member, and what personal data a list of this API may show is
 * an open owner decision (L-13), so this answers HOW MANY hold a market and never who: no name, no e-mail, no id of a person. The desktop panel is where
 * an operator reads a row; a phone is where they see that a market has nobody in it.
 *
 * **A switch that is off is said, not reported as a zero.** Both scopes ship dormant: while `gcc.staff.country_scopes` or `gcc.seller.market_scopes` is
 * off, or before its table exists, a principal with no row is unrestricted and EVERY principal reaches every market. "Nobody is scoped to Kuwait" and
 * "scopes are not enforced here, so everybody reaches Kuwait" are opposite facts about a market, and a count alone cannot tell them apart -- so
 * `enforced` is in the answer beside every count, and the counts are null while nothing is recorded.
 */
#[Scoped]
final class PlatformMarketOperations
{
    /** What the answer says when the installation keeps no scope table of that kind at all, so that an absent count is never read as nobody. */
    public const NOT_RECORDED = 'not_recorded';

    /** What it says while the table is there and the switch is not: the rows exist and nothing reads them, so every principal reaches every market. */
    public const NOT_ENFORCED = 'scopes_are_not_enforced_so_every_principal_reaches_every_market';

    public function __construct(
        private readonly PlatformMarketFigures $figures,
        private readonly MarketShopFigures $shops,
        private readonly StaffCountryScope $staffScope,
        private readonly StorefrontShippingMethods $shippingMethods,
        private readonly StorefrontShippingReadiness $shippingReadiness,
    ) {
    }

    /**
     * Who may work in this market: the platform's own employees, and the shops' owners and staff.
     *
     * The employees without a scope row are in the answer because they are the ones who reach every market, which is the figure that explains a market
     * showing nobody. The master admin is never restricted whatever rows it holds, so it is among them wherever its row puts it.
     *
     * @return array<string, mixed>
     */
    public function allowedStaffOf(string $market): array
    {
        return ['admin' => $this->employeesOf(market: $market), 'seller' => $this->shopPrincipalsOf(market: $market)];
    }

    /**
     * Whether this market can deliver, and what it delivers with.
     *
     * **The readiness is the selling gate's own answer** ({@see StorefrontShippingReadiness}), never a count of rows: a platform that charges delivery
     * per product quotes nothing out of the method table and is ready whatever that table holds, and a market before the shipping migration reads the
     * one set of methods the platform has always had. Those are the two readings a count of rows gets wrong, and both are markets that deliver.
     *
     * **A method is a market's own or it is nobody's.** Local shipping rules belong to a storefront and are never inherited, so `own_methods` counts the
     * rows that NAME this market; the unmarked rows are the default storefront's and are counted for it alone.
     *
     * **Where the market's stock would ship FROM is the products' own answer**, read through `PlatformMarketFigures` so that this and the products list
     * cannot disagree about a product's source: a carrier this installation has forgotten reads as `unknown` here as it does there, and an installation
     * that records no source at all answers null rather than claiming the whole market is served in house.
     *
     * @return array<string, mixed>
     */
    public function logisticsOf(string $market): array
    {
        return [
            'delivery' => $this->deliveryOf(market: $market),
            'fulfillment_sources' => $this->figures->fulfillmentSourcesOfMarket(market: $market),
        ];
    }

    /** @return array<string, mixed> */
    private function deliveryOf(string $market): array
    {
        $keptPerMarket = $this->shippingMethods->tableCarriesAMarket();

        return [
            'methods_kept_per_market' => $keptPerMarket,
            'has_methods_of_its_own' => $keptPerMarket ? $this->shippingMethods->marketHasOwnMethods($market) : null,
            'can_quote_a_delivery_charge' => $this->shippingReadiness->isReady($market),
            'reason' => $this->shippingReadiness->reasonFor($market),
            'asked_before_a_market_may_sell' => $this->shippingReadiness->isAsked(),
        ];
    }

    /** @return array<string, mixed> */
    private function employeesOf(string $market): array
    {
        if (!Schema::hasTable(StaffCountryScope::TABLE)) {
            return ['recorded' => false, 'enforced' => false, 'scoped_to_this_market' => null, 'without_a_scope' => null, 'reason' => self::NOT_RECORDED];
        }

        $enforced = $this->staffScope->enabled();

        return [
            'recorded' => true,
            'enforced' => $enforced,
            // An employee is given a country, and works with every shop in it.
            'scoped_to_this_market' => DB::table(StaffCountryScope::TABLE)->where('country', StorefrontCountry::of($market))->distinct()->count('admin_id'),
            'without_a_scope' => DB::table('admins')
                ->whereNotIn('id', DB::table(StaffCountryScope::TABLE)->select('admin_id'))
                ->count(),
            'reason' => $enforced ? null : self::NOT_ENFORCED,
        ];
    }

    /**
     * The shops and the shop staff granted this market, counted by `MarketShopFigures`.
     *
     * Counted there and not here because the grant table and the switch that reads it are the seller world, which this area of the application may
     * not mention at all (`ReverseIsolationTest`). It hands back facts -- whether the table exists, whether the switch is on, and two counts -- and
     * what an absent table or a switched-off scope MEANS is said here, where the rest of the answer's vocabulary lives.
     *
     * @return array<string, mixed>
     */
    private function shopPrincipalsOf(string $market): array
    {
        $counted = $this->shops->principalCountsOfMarket(market: $market);

        return [
            'recorded' => $counted['recorded'],
            'enforced' => $counted['enforced'],
            'shops_granted_this_market' => $counted['accounts'],
            'staff_granted_this_market' => $counted['staff'],
            'reason' => match (true) {
                !$counted['recorded'] => self::NOT_RECORDED,
                !$counted['enforced'] => self::NOT_ENFORCED,
                default => null,
            },
        ];
    }
}

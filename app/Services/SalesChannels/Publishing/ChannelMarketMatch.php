<?php

namespace App\Services\SalesChannels\Publishing;

use App\Models\InventoryLocation;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether a marketplace listing, the product it points at and the shelf its stock comes from are all of ONE market (E11-F19; C2-05, C2-12).
 *
 * The stock pool is where this matters. A pool is keyed by a product, a variant and a location, and every linked listing of every opted-in
 * account shares it -- so without this, a Saudi Amazon account could take a share of a KUWAITI product's units and advertise them on the
 * Saudi marketplace, and a listing fed from a Kuwaiti shelf could publish those units to a Saudi channel. Neither is a mistake an operator
 * would see: the figures add up, and only the market is wrong.
 *
 * Which market each of the three belongs to is asked of the one service that already knows:
 *
 *  - the ACCOUNT's is `ChannelAccountCountry`'s, read from the account's own settings (Trendyol names its storefront, noon its country, an
 *    Amazon account its marketplaces). An account whose settings name NO country is not narrowed, which is that class's own recorded rule
 *    and today's behaviour: refusing such an account would stop every installation's publishing the day storefronts are switched on, and
 *    this is said out loud and tested rather than left as a silence. An account that sells where this platform has no catalogue at all is
 *    refused outright, because nothing of ours can be its listing.
 *  - the PRODUCT's and the LOCATION's are `StorefrontMarketRows`' -- an unmarked row is the DEFAULT storefront's, compared byte for byte --
 *    so no second copy of that rule lives here, and the product's market is READ through `marketKeyOf()` rather than with a `DB::table()`
 *    of this module's own: `StockNeverWritesPlatformTablesTest` refuses a file of this module that names a platform table or picks one at
 *    run time, and it is right to -- a module that may not WRITE the platform's stock has no business naming its tables either.
 *
 * It is dormant: with `gcc.storefronts.enabled` off, or before the market columns exist, every answer is null and nothing is refused, which
 * is the platform exactly as it is today. The first test of it asserts that.
 */
#[Singleton]
final class ChannelMarketMatch
{
    public const PRODUCT_OF_ANOTHER_MARKET = 'product_of_another_market';

    public const LOCATION_OF_ANOTHER_MARKET = 'location_of_another_market';

    public const ACCOUNT_SELLS_WHERE_WE_HAVE_NO_CATALOGUE = 'account_sells_where_we_have_no_catalogue';

    private const PRODUCTS = 'products';

    public function __construct(
        private readonly ChannelAccountCountry $accountCountry,
        private readonly InventoryLocationMarket $locationMarket,
        private readonly StorefrontMarketRows $rows,
    ) {
    }

    /**
     * Why this listing may take no stock, because of the market it or its stock belongs to.
     *
     * @return string|null null when the three agree, or when nothing here applies
     */
    public function refusal(SalesChannelAccount $account, SalesChannelProductMapping $listing, ?InventoryLocation $location): ?string
    {
        return $this->unitsRefusal($account, $listing->product_id, $location);
    }

    /**
     * The same of units named without a listing: an order line may name a product of ours that no listing of the account stands for, and its shelf by
     * the routing alone (m:758).
     */
    public function unitsRefusal(SalesChannelAccount $account, int|string|null $productId, ?InventoryLocation $location): ?string
    {
        $product = $this->productRefusal($account, $productId);
        if ($product !== null) {
            return $product;
        }

        $market = $this->marketOf($account);

        if ($market !== null && $location !== null && !$this->locationMarket->isServedIn($location, $market)) {
            return self::LOCATION_OF_ANOTHER_MARKET;
        }

        return null;
    }

    /**
     * Why this account may not carry this product at all, by market, or null when nothing here stops it.
     *
     * Asked of a product id rather than of a listing, because the question comes up before a listing exists: an administrator
     * typing a product id into the link form, and a listing draft on its way to the channel, are the same question as a stock
     * share (H2-16). The answers are the same strings, so one reason reaches every screen.
     */
    public function productRefusal(SalesChannelAccount $account, int|string|null $productId): ?string
    {
        if ($this->accountCountry->sellsWhereWeHaveNoCatalogue($account)) {
            return self::ACCOUNT_SELLS_WHERE_WE_HAVE_NO_CATALOGUE;
        }

        $market = $this->marketOf($account);
        if ($market === null || $productId === null) {
            return null;
        }

        $product = $this->rows->marketKeyOf(self::PRODUCTS, $productId);

        return $this->rows->rowIsServedIn(self::PRODUCTS, $product[StorefrontMarketRows::COLUMN] ?? null, $market)
            ? null
            : self::PRODUCT_OF_ANOTHER_MARKET;
    }

    /** @return string|null the market this account sells in, or null when it says none, or when nothing here applies */
    public function marketOf(SalesChannelAccount $account): ?string
    {
        return $this->rows->applies(self::PRODUCTS) ? $this->accountCountry->of($account) : null;
    }
}

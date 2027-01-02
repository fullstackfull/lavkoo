<?php

namespace App\Services\SalesChannels\Inventory;

use App\Models\InventoryLocation;
use App\Models\SalesChannelAccount;
use App\Services\Markets\MarketRegister;
use App\Services\Storefront\StorefrontResolver;

/**
 * Creates and finds the places stock lives. Every location is separate: Torod Point's warehouse, M5AZN's supplier stock and each Amazon
 * account's fulfilment centres never share a balance, and what a location may be shown to is part of the location.
 */
class InventoryLocationService
{
    public const TOROD_CODE = 'torod-warehouse';
    public const M5AZN_CODE = 'm5azn-supplier';
    public const OWN_CODE = 'own-warehouse';

    public function __construct(private readonly InventoryLocationMarket $market)
    {
    }

    /**
     * @return list<InventoryLocation> the three locations every installation has; safe to call again
     *
     * These three are the platform's own and are deliberately left UNMARKED (G1-05): they belong to the default storefront, which is what
     * an empty market reads as, and stamping them with whichever market an operator happened to be serving would file the one Saudi
     * warehouse as Kuwaiti.
     */
    public function ensureDefaults(): array
    {
        return [
            $this->ensure(self::TOROD_CODE, 'Torod Point warehouse', InventoryLocation::TYPE_TOROD, 'torod_point', InventoryLocation::TRUTH_PROVIDER, true, ['storefront', 'trendyol', 'amazon_fbm']),
            $this->ensure(self::M5AZN_CODE, 'M5AZN supplier stock', InventoryLocation::TYPE_M5AZN, 'm5azn', InventoryLocation::TRUTH_PROVIDER, true, ['storefront', 'trendyol', 'amazon_fbm']),
            $this->ensure(self::OWN_CODE, 'Own warehouse', InventoryLocation::TYPE_OWN, null, InventoryLocation::TRUTH_MANUAL, true, ['storefront', 'trendyol', 'amazon_fbm']),
        ];
    }

    /**
     * The own-warehouse location of ONE market, so that a second market has a shelf of its own (M2-07).
     *
     * `ensureDefaults()` makes exactly one own warehouse, which carries no market and therefore belongs to the default storefront: a
     * second market had no shelf at all and no way of getting one. This makes `own-warehouse-<market>`, stamped with that market, beside
     * the one that exists -- the default storefront's row is never touched, renamed or re-stamped, so Saudi Arabia keeps the very row it
     * has.
     *
     * **Dormant.** It returns null unless `sales_channels.inventory.own_warehouse_per_market` is on and locations can carry a market at
     * all, so an installation that has not turned it on keeps the one own warehouse it has and nothing reads a market's own. A market that was
     * added from the panel needs a shelf before it sells and has never shared one, so it gets its own whatever the switch says.
     */
    /** The market whose own warehouse the installation already has: the configured default storefront, and the resolver's own default when none is configured. */
    public function defaultCountry(): string
    {
        $configured = strtoupper(trim((string) config('gcc.storefronts.default_country')));

        return $configured !== '' ? $configured : StorefrontResolver::fromConfig()->defaultCountry();
    }

    public function ensureOwnWarehouseFor(string $market): ?InventoryLocation
    {
        $country = strtoupper(trim($market));

        if (
            !(filter_var(config('sales_channels.inventory.own_warehouse_per_market', false), FILTER_VALIDATE_BOOLEAN) || MarketRegister::added($country))
            || !$this->market->applies()
            || preg_match('/^[A-Z]{2}$/', $country) !== 1
            || $country === $this->defaultCountry()
        ) {
            return null;
        }

        return $this->ensure(
            $this->ownWarehouseCodeOf($country),
            'Own warehouse (' . $country . ')',
            InventoryLocation::TYPE_OWN,
            null,
            InventoryLocation::TRUTH_MANUAL,
            true,
            ['storefront', 'trendyol', 'amazon_fbm'],
            market: $country,
        );
    }

    /** The own warehouse made for one market beside the default storefront's, or null when nobody has made one. */
    public function ownWarehouseOf(string $market): ?InventoryLocation
    {
        return InventoryLocation::where('code', $this->ownWarehouseCodeOf($market))->first();
    }

    private function ownWarehouseCodeOf(string $market): string
    {
        return self::OWN_CODE . '-' . strtolower($market);
    }

    /** Amazon's fulfilment centres for one account. Their stock is Amazon's: it can be seen and costed, never sold from the storefront and never published as ours. */
    public function ensureFbaLocation(SalesChannelAccount $account, ?string $marketplaceId = null): InventoryLocation
    {
        return $this->ensure(
            code: 'amazon-fba-' . $account->id . ($marketplaceId === null ? '' : '-' . $marketplaceId),
            name: 'Amazon FBA - ' . $account->name,
            type: InventoryLocation::TYPE_AMAZON_FBA,
            provider: null,
            truth: InventoryLocation::TRUTH_CHANNEL,
            storefrontSellable: false,
            publishableChannels: [],
            accountId: (int) $account->id,
            marketplaceId: $marketplaceId,
            sellerId: (int) $account->seller_id,
            market: $this->market->stampForAccount($account),
        );
    }

    /** @return list<int> the FBA locations of one account (one per marketplace) */
    public function fbaLocationIds(SalesChannelAccount $account): array
    {
        return InventoryLocation::where('type', InventoryLocation::TYPE_AMAZON_FBA)->where('sales_channel_account_id', $account->id)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    /** A place a shipping company keeps our goods in. Nothing sells from it and no channel is shown it. */
    public function forCarrierPlace(string $code, string $name, ?string $country): InventoryLocation
    {
        return $this->ensure(
            code: $code,
            name: $name,
            type: InventoryLocation::TYPE_OTHER,
            provider: null,
            truth: InventoryLocation::TRUTH_PROVIDER,
            storefrontSellable: false,
            publishableChannels: [],
            market: $this->market->stampForCountry($country),
        );
    }

    public function forProvider(string $providerCode): ?InventoryLocation
    {
        return InventoryLocation::where('provider', $providerCode)->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * @param list<string> $publishableChannels
     */
    private function ensure(string $code, string $name, string $type, ?string $provider, string $truth, bool $storefrontSellable, array $publishableChannels, ?int $accountId = null, ?string $marketplaceId = null, int $sellerId = 0, ?string $market = null): InventoryLocation
    {
        return InventoryLocation::firstOrCreate(['code' => $code], [
            'name' => $name,
            'seller_id' => $sellerId,
            'type' => $type,
            'provider' => $provider,
            'sales_channel_account_id' => $accountId,
            'marketplace_id' => $marketplaceId,
            'source_of_truth' => $truth,
            'storefront_sellable' => $storefrontSellable,
            'publishable_channels' => $publishableChannels,
            'is_active' => true,
            // Null while storefronts are off or the account names no country, which leaves the column as every existing row has it.
        ] + ($market === null ? [] : [InventoryLocationMarket::COLUMN => $market]));
    }
}

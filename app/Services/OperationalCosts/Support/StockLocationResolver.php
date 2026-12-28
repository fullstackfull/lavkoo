<?php

namespace App\Services\OperationalCosts\Support;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\InventoryLocation;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use Illuminate\Support\Facades\Schema;

/**
 * Which stock location goods belong to: the one decision the sale reader and the purchase-order layers share, so that a layer is made at the place the sale will take it from.
 *
 * A provider's code names its location (Torod Point, M5AZN); a line no provider ships comes from the own warehouse; an Amazon FBA order comes from the fulfilment centre of its
 * own account. Only active locations count, and when several share a provider the first one made is used. Read once and remembered for the life of the instance.
 *
 * Each market has an own warehouse of its own once shelves and products say which market they are of: goods of the Kuwaiti store are never read from, or costed at, the default
 * storefront's shelf, and a market with no warehouse yet answers none.
 */
class StockLocationResolver
{
    private const OWN = 'own_warehouse:';

    /** @var array<string, int>|null */
    private ?array $locations = null;

    /** @var array<int, string> the market of each product asked about */
    private array $marketOfProduct = [];

    public function __construct(private readonly InventoryLocationMarket $market)
    {
    }

    /** Learns the markets of the products that will be asked about, with one question for all of them. @param iterable<int|string|null> $productIds */
    public function expect(iterable $productIds): void
    {
        if (!$this->market->sortsProducts()) {
            return;
        }
        $unknown = collect($productIds)->filter()->map(static fn (int|string $id): int => (int) $id)->unique()->reject(fn (int $id): bool => isset($this->marketOfProduct[$id]));
        $this->marketOfProduct += $this->market->marketsOfProducts($unknown->values()->all());
    }

    /** The location a sale line is read from: the provider that ships it, or the own warehouse of the product's market when none does. */
    public function forProvider(?string $provider, ?int $productId): ?int
    {
        return $this->locations()[$provider ?? self::OWN . $this->shelfOf($productId)] ?? null;
    }

    /** The fulfilment centre of one Amazon account. */
    public function forAmazonFba(?int $accountId): ?int
    {
        return $accountId === null ? null : ($this->locations()['amazon_fba:' . $accountId] ?? null);
    }

    /**
     * The pool the goods of a product are sold from: Torod Point's warehouse for a product assigned to it, its market's own warehouse for every other one. This is the assignment on the
     * product, which is also what the order's ownership snapshot is taken from (not the freshness-based control of the stock figure).
     */
    public function forProduct(?string $fulfillmentProvider, int $productId): ?int
    {
        return $this->forProvider(provider: $fulfillmentProvider === ProviderCode::TorodPoint->value ? $fulfillmentProvider : null, productId: $productId);
    }

    /**
     * True when the pool the goods of a product are sold from does not exist yet but is one of the default places the sales-channel set-up makes the first time a command or a screen of
     * the modules runs (see InventoryLocationService::ensureDefaults): a dry run of a command that makes the layers counts the place as there, because the real run makes it first.
     * The own warehouse of another market is not one of them: a person makes it.
     */
    public function isMadeByDefaults(?string $fulfillmentProvider, int $productId): bool
    {
        $isTorods = $fulfillmentProvider === ProviderCode::TorodPoint->value;
        if (!$isTorods && $this->shelfOf($productId) !== $this->shelfOf(null)) {
            return false;
        }
        $code = $isTorods ? InventoryLocationService::TOROD_CODE : InventoryLocationService::OWN_CODE;

        return Schema::hasTable('inventory_locations') && !InventoryLocation::query()->where('code', $code)->exists();
    }

    /** The market whose own warehouse holds a product: one shelf for everything while a shelf or a product cannot name its market. */
    private function shelfOf(?int $productId): string
    {
        if (!$this->market->sortsProducts()) {
            return '';
        }

        return $productId === null ? $this->market->marketNamed(null) : $this->marketOfProduct[$productId] ??= $this->market->marketOfProduct($productId);
    }

    /** @return array<string, int> location ids by provider code, 'own_warehouse:{market}' and 'amazon_fba:{account}' */
    private function locations(): array
    {
        if ($this->locations !== null) {
            return $this->locations;
        }
        $map = [];
        if (Schema::hasTable('inventory_locations')) {
            foreach (InventoryLocation::query()->active()->orderBy('id')->get() as $location) {
                if ($location->provider !== null) {
                    $map[$location->provider] ??= (int) $location->id;
                }
                if ($location->type === InventoryLocation::TYPE_OWN) {
                    $shelf = $this->market->sortsProducts() ? $this->market->marketNamed($location->getAttribute(InventoryLocationMarket::COLUMN)) : '';
                    $map[self::OWN . $shelf] ??= (int) $location->id;
                }
                if ($location->type === InventoryLocation::TYPE_AMAZON_FBA && $location->sales_channel_account_id !== null) {
                    $map['amazon_fba:' . $location->sales_channel_account_id] = (int) $location->id;
                }
            }
        }

        return $this->locations = $map;
    }
}

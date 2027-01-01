<?php

namespace App\Services\Marketplace;

use App\Models\InventoryLocation;
use App\Models\Product;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use App\Services\SalesChannels\Inventory\ReservationService;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** The units already promised out of the shelf a product's stock is, which the shop has not taken off it yet. */
final class UnitsPromisedToOrders
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly LocationStockReader $stockReader,
        private readonly InventoryLocationMarket $locationMarket,
    ) {
    }

    /** @return array<string, int> by variant, '' for a product without any */
    public function of(Product $product, bool $forWriting = false): array
    {
        if (!Schema::hasTable('inventory_reservations') || !Schema::hasTable('inventory_locations')) {
            return [];
        }

        $held = [];
        $market = strtoupper((string) ($product->getAttribute(StorefrontCatalog::COLUMN) ?: ProductCountry::defaultCountry()));
        $shelves = $this->shelves()->filter(fn (InventoryLocation $shelf): bool => $this->locationMarket->holdsProductOf(location: $shelf, productsMarket: $market));

        foreach ($shelves as $shelf) {
            $isTheShopsStock = $this->stockReader->readsPlatform(location: $shelf);
            // On a shelf that is counted by hand, a figure typed now has the units an order already took off in it.
            $promised = $this->reservations->heldOn(locationId: (int) $shelf->id, productId: (int) $product->id, snapshotAt: now(), untilApplied: $isTheShopsStock, forWriting: $forWriting);
            foreach ($promised as $variant => $units) {
                $held[(string) $variant] = ($held[(string) $variant] ?? 0) + $units;
            }
        }

        return $held;
    }

    /**
     * The same for a whole list, asked once for each shelf and not for each product.
     *
     * @param array<int, ?string> $marketOfEach the country of each product, by its number
     * @return array<int, array<string, int>> by product and variant
     */
    public function ofEach(array $marketOfEach): array
    {
        if (!Schema::hasTable('inventory_reservations') || !Schema::hasTable('inventory_locations')) {
            return [];
        }

        $held = [];
        foreach ($this->shelves() as $shelf) {
            foreach ($this->reservations->heldOnAll(locationId: (int) $shelf->id, snapshotAt: now(), untilApplied: $this->stockReader->readsPlatform(location: $shelf)) as $promise) {
                $product = (int) $promise->product_id;
                if (array_key_exists($product, $marketOfEach) && $this->locationMarket->holdsProductOf(location: $shelf, productsMarket: strtoupper($marketOfEach[$product] ?: ProductCountry::defaultCountry()))) {
                    $held[$product][(string) $promise->variant_key] = ($held[$product][(string) $promise->variant_key] ?? 0) + (int) $promise->units;
                }
            }
        }

        return $held;
    }

    /** @return Collection<int, InventoryLocation> */
    private function shelves(): Collection
    {
        return InventoryLocation::query()->where('type', InventoryLocation::TYPE_OWN)->orderBy('id')->get();
    }
}

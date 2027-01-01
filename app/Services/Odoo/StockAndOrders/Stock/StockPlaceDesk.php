<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Models\InventoryLocation;
use App\Models\InventoryLocationBalance;
use App\Models\OdooStockPlace;
use App\Services\AuditLogger;
use App\Services\Marketplace\InventoryService;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use Illuminate\Support\Facades\DB;

/**
 * Names the owner of a shelf's balance and of each stage, and opens or closes the shelf. Opening hands the balance to Odoo: from then on the store's number of the tied products is
 * Odoo's free figure and nobody types it. Closing gives the shelf back to whoever counted it before, with the figures that stood then.
 */
class StockPlaceDesk
{
    /** Orders whose goods had not left the shelf yet. */
    private const STILL_ON_THE_SHELF = ['pending', 'confirmed', 'processing'];

    private const WITH_ODOO = 'before_odoo';

    public function __construct(
        private readonly Scopes $scopes,
        private readonly PolicyBook $policies,
        private readonly LinkBook $links,
        private readonly StockPlaces $places,
        private readonly LocationStockReader $shelves,
        private readonly InventoryLocationMarket $market,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @param array<string, mixed> $values */
    public function save(int $locationId, array $values): OdooStockPlace
    {
        $place = OdooStockPlace::where('location_id', $locationId)->first() ?? new OdooStockPlace(['location_id' => $locationId]);
        if ($place->isOpen()) {
            throw new PlaceRefused('close_the_place_before_changing_it');
        }
        $scope = $this->scopes->byId(id: (int) $values['scope_id']) ?? throw new PlaceRefused('the_connection_with_odoo_is_not_known');
        $this->refuseAStrangersShelf(location: InventoryLocation::findOrFail($locationId), scope: $scope);

        $before = $place->getAttributes();
        $place->fill($values)->save();
        $this->audit->record(action: 'odoo.stock_place_saved', subject: $place, before: $before, after: $place->getAttributes());

        return $place;
    }

    public function open(OdooStockPlace $place): OdooStockPlace
    {
        $scope = $this->scopes->byId(id: $place->scope_id) ?? throw new PlaceRefused('the_connection_with_odoo_is_not_known');
        $location = InventoryLocation::findOrFail($place->location_id);
        $this->refuseAStrangersShelf(location: $location, scope: $scope);
        $this->refuseWhatIsNotDecided(place: $place, scope: $scope);

        DB::transaction(function () use ($place, $location, $scope): void {
            // One opening at a time, so that two of them cannot both find the location of Odoo free.
            OdooStockPlace::query()->orderBy('id')->lockForUpdate()->get(['id']);
            $this->refuseASharedLocation(place: $place, scope: $scope);

            $variants = $this->tiedProducts(place: $place, location: $location, scope: $scope);
            if ($variants === []) {
                throw new PlaceRefused('no_product_is_tied_to_odoo_yet');
            }
            $place->forceFill([
                'counted_by_before' => $location->source_of_truth,
                'opened_at' => now(),
                'orders_at_opening' => $this->ordersOnTheShelf(productIds: array_values(array_unique(array_column($variants, 'product_id')))),
            ])->save();
            foreach ($variants as $variant) {
                $this->handOver(place: $place, variant: $variant);
            }
            $location->forceFill(['source_of_truth' => InventoryLocation::TRUTH_ODOO])->save();
            $this->audit->record(action: 'odoo.stock_place_opened', subject: $place, after: ['products' => count($variants), 'orders_at_opening' => count($place->orders_at_opening ?? [])]);
        });
        $this->places->forget();

        return $place;
    }

    public function close(OdooStockPlace $place): void
    {
        DB::transaction(function () use ($place): void {
            InventoryLocationBalance::where('location_id', $place->location_id)->lockForUpdate()->get()->each(static function (InventoryLocationBalance $balance): void {
                $before = $balance->meta[self::WITH_ODOO] ?? null;
                $before === null ? $balance->delete() : $balance->forceFill($before)->save();
            });
            InventoryLocation::whereKey($place->location_id)->update(['source_of_truth' => $place->counted_by_before ?? InventoryLocation::TRUTH_MANUAL]);
            DB::table('odoo_counted_units')->where('place_id', $place->id)->delete();
            $place->forceFill(['opened_at' => null, 'orders_at_opening' => null])->save();
            $this->audit->record(action: 'odoo.stock_place_closed', subject: $place);
        });
        $this->places->forget();
    }

    /** A provider's warehouse and a marketplace's own centre have an owner already. */
    private function refuseAStrangersShelf(InventoryLocation $location, OdooScope $scope): void
    {
        if ($location->provider !== null || $location->isChannelOwned()) {
            throw new PlaceRefused('this_shelf_is_counted_by_a_provider_or_a_marketplace');
        }
        if ($scope->storefrontCountry !== '' && !$this->market->holdsProductOf(location: $location, productsMarket: $scope->storefrontCountry)) {
            throw new PlaceRefused('this_shelf_is_of_another_country');
        }
    }

    private function refuseWhatIsNotDecided(OdooStockPlace $place, OdooScope $scope): void
    {
        $refusal = match (true) {
            $place->balance_owner !== KeptBy::Odoo => 'say_first_that_odoo_keeps_this_balance',
            in_array(KeptBy::Undecided, [$place->hold_owner, $place->shipping_owner, $place->receiving_owner], true) => 'name_who_does_each_stage_first',
            (int) $place->longest_age_minutes < 1 => 'say_first_how_old_a_balance_may_be',
            $place->sharing === StockSharing::CentralHold && ($place->hold_owner !== KeptBy::Odoo || $place->remote_delivery_type_id === null || $place->remote_customer_location_id === null) => 'a_shared_shelf_needs_odoo_to_hold_and_an_operation_to_hold_with',
            !$this->policies->direction(scope: $scope, domain: OdooDomain::Stock)->reads() => 'reading_stock_from_odoo_is_not_switched_on',
            default => null,
        };
        if ($refusal !== null) {
            throw new PlaceRefused($refusal);
        }
    }

    /** Two shelves on one location of Odoo sell the same units. That is only safe where each of them asks Odoo before a customer pays. */
    private function refuseASharedLocation(OdooStockPlace $place, OdooScope $scope): void
    {
        $others = OdooStockPlace::query()->open()->whereKeyNot($place->id)->where('remote_location_id', $place->remote_location_id)->get()
            ->filter(function (OdooStockPlace $other) use ($scope): bool {
                $its = $this->scopes->byId(id: $other->scope_id);

                return $its === null || ($its->accountId === $scope->accountId && $its->database === $scope->database);
            });
        if ($others->isNotEmpty() && ($place->sharing !== StockSharing::CentralHold || $others->contains(static fn (OdooStockPlace $other): bool => $other->sharing !== StockSharing::CentralHold))) {
            throw new PlaceRefused('another_shelf_sells_from_this_location_of_odoo');
        }
    }

    /** @return list<array{product_id: int, variant_key: string, sku: string}> the store's own goods of this shelf that have their match in Odoo and no other open place */
    private function tiedProducts(OdooStockPlace $place, InventoryLocation $location, OdooScope $scope): array
    {
        $tied = [];
        $this->shelves->storeOwnedProducts($location)->select(['products.id', 'products.code', 'products.variation'])->orderBy('products.id')->chunkById(200, function ($products) use ($place, $location, $scope, &$tied): void {
            $elsewhere = !$location->storefront_sellable ? collect() : DB::table('inventory_location_balances as balances')
                ->join('odoo_stock_places as places', 'places.location_id', '=', 'balances.location_id')
                ->join('inventory_locations as locations', 'locations.id', '=', 'balances.location_id')
                ->whereNotNull('places.opened_at')->where('places.id', '!=', $place->id)->where('locations.storefront_sellable', true)
                ->whereIn('balances.product_id', $products->pluck('id'))->pluck('balances.product_id')->flip();
            foreach ($products as $product) {
                if (isset($elsewhere[$product->id])) {
                    continue;
                }
                $kinds = InventoryService::kindsOf(variation: $product->variation) ?: [''];
                $matched = array_filter($kinds, fn (string $kind): bool => $this->links->remoteOf(scope: $scope, local: Refs::product(id: $product->id, variant: $kind), model: Refs::PRODUCT) !== null);
                // A product with one variant left untied would keep that one's old number inside a total that Odoo sets.
                if (count($matched) === count($kinds)) {
                    foreach ($kinds as $kind) {
                        $tied[] = ['product_id' => (int) $product->id, 'variant_key' => $kind, 'sku' => (string) ($product->code ?: 'product-' . $product->id)];
                    }
                }
            }
        }, 'products.id', 'id');

        return $tied;
    }

    /** The figure that stood is kept beside the row and not sold from any more; the store's own number stays until Odoo is heard. */
    private function handOver(OdooStockPlace $place, array $variant): void
    {
        $balance = InventoryLocationBalance::where(['location_id' => $place->location_id, 'product_id' => $variant['product_id'], 'variant_key' => $variant['variant_key']])->first()
            ?? InventoryLocationBalance::where(['location_id' => $place->location_id, 'sku' => $variant['sku'], 'variant_key' => $variant['variant_key']])->whereNull('product_id')->first();
        $before = $balance === null ? null : [
            ...array_intersect_key($balance->getAttributes(), array_flip(['available', 'reserved', 'unfulfillable', 'inbound', 'total', 'quality', 'source_synced_at', 'product_id'])),
            'meta' => $balance->meta,
        ];
        $balance ??= new InventoryLocationBalance(['location_id' => $place->location_id, 'sku' => $variant['sku'], 'variant_key' => $variant['variant_key']]);
        $balance->forceFill([
            'product_id' => $variant['product_id'], 'available' => null, 'reserved' => null, 'unfulfillable' => null, 'inbound' => null, 'total' => null,
            'quality' => InventoryLocationBalance::UNKNOWN, 'source_synced_at' => null, 'meta' => $before === null ? null : [self::WITH_ODOO => $before],
        ])->save();
    }

    /** @return list<int> */
    private function ordersOnTheShelf(array $productIds): array
    {
        return DB::table('order_details as lines')->join('orders', 'orders.id', '=', 'lines.order_id')
            ->whereIn('lines.product_id', $productIds)->where('lines.is_stock_decreased', 1)->whereIn('orders.order_status', self::STILL_ON_THE_SHELF)
            ->distinct()->orderBy('orders.id')->pluck('orders.id')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}

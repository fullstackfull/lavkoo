<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

use App\Models\InventoryReservation;
use App\Models\OdooStockHold;
use App\Models\OdooStockPlace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The units we sold that Odoo's figure does not show yet. Ten on the shelf, two sold: while Odoo says ten we take two off, and once it says eight because it reserved the same two,
 * we take nothing. Which it is is never guessed from a time or from the difference of two figures: every sale is looked up by itself among what Odoo had counted when it gave the
 * figure (`odoo_counted_units`).
 */
class UnitsOdooHasNotCounted
{
    public const STORE = 'order';

    public const CHANNEL = 'channel_order';

    /** On orders of the store. The mark on the line says whether its units are off our shelf; a cancellation takes it away. */
    public function ofTheStore(OdooStockPlace $place, int $productId, string $variantKey = ''): int
    {
        $sold = $this->storeLines(place: $place)
            ->where('lines.product_id', $productId)
            ->whereRaw("coalesce(lines.variant, '') = ?", [$variantKey])
            ->whereNotExists(fn (Builder $counted) => $this->hasLeft(counted: $counted, place: $place, type: self::STORE))
            ->groupBy('lines.order_id')
            ->selectRaw('lines.order_id as sale, sum(lines.qty) as units')
            ->pluck('units', 'sale');

        return $this->lessWhatWasCounted(sold: $sold, place: $place, productId: $productId, variantKey: $variantKey, type: self::STORE);
    }

    /** On orders of the marketplaces that take their units from this shelf. A hold that names no order is of nobody Odoo could know, and is taken off whole. */
    public function ofTheChannels(OdooStockPlace $place, int $productId, string $variantKey = '', ?string $exceptReservation = null): int
    {
        $sold = $this->channelHolds(place: $place)
            ->where(['product_id' => $productId, 'variant_key' => $variantKey])
            ->when($exceptReservation !== null, static fn ($holds) => $holds->where('reservation_key', '!=', $exceptReservation))
            ->whereNotExists(fn (Builder $counted) => $this->hasLeft(counted: $counted, place: $place, type: self::CHANNEL))
            ->groupBy('external_order_mapping_id')
            ->selectRaw('coalesce(external_order_mapping_id, 0) as sale, sum(quantity) as units')
            ->pluck('units', 'sale');

        return $this->lessWhatWasCounted(sold: $sold, place: $place, productId: $productId, variantKey: $variantKey, type: self::CHANNEL);
    }

    /**
     * Units Odoo keeps for customers who are paying this minute. The store takes these off by itself for everybody but the customer (`UnitsHeldWhilePaying`), so its own figure still
     * has them: taken off here as well, the one who holds the last unit would be told that it is gone.
     */
    public function heldForPayingCustomers(OdooStockPlace $place, int $productId, string $variantKey = ''): int
    {
        return (int) DB::table('odoo_counted_units as counted')
            ->join('odoo_stock_holds as holds', 'holds.id', '=', 'counted.sale_id')
            ->where(['counted.place_id' => $place->id, 'counted.product_id' => $productId, 'counted.variant_key' => $variantKey, 'counted.sale_type' => FiguresFromOdoo::HOLD])
            ->where('holds.state', OdooStockHold::HELD)->whereNull('holds.placed_orders')->where('holds.expires_at', '>', now())
            ->sum('counted.units');
    }

    /** @return list<int> the sales with units of these products that Odoo has not let leave its shelf: the ones a new figure has to look for */
    public function salesToLookFor(OdooStockPlace $place, string $type, array $productIds): array
    {
        [$lines, $sale, $product] = $type === self::STORE
            ? [$this->storeLines(place: $place), 'lines.order_id', 'lines.product_id']
            : [$this->channelHolds(place: $place)->whereNotNull('external_order_mapping_id'), 'external_order_mapping_id', 'product_id'];

        return $lines->whereIn($product, $productIds)
            ->whereNotExists(fn (Builder $counted) => $this->hasLeft(counted: $counted, place: $place, type: $type))
            ->distinct()->pluck($sale)->map(static fn (mixed $id): int => (int) $id)->values()->all();
    }

    private function storeLines(OdooStockPlace $place): Builder
    {
        return DB::table('order_details as lines')
            ->join('orders', 'orders.id', '=', 'lines.order_id')
            ->where('lines.is_stock_decreased', 1)
            ->where(static fn (Builder $orders) => $orders->where('orders.created_at', '>=', $place->opened_at)->orWhereIn('orders.id', $place->orders_at_opening ?? []));
    }

    private function channelHolds(OdooStockPlace $place): Builder
    {
        return DB::table('inventory_reservations')
            ->where('location_id', $place->location_id)
            ->where(static fn (Builder $holds) => $holds->where('state', InventoryReservation::RESERVED)
                ->orWhere(static fn (Builder $sent) => $sent->where('state', InventoryReservation::COMMITTED)->where('committed_at', '>=', $place->opened_at)));
    }

    private function hasLeft(Builder $counted, OdooStockPlace $place, string $type): void
    {
        [$sale, $product, $variant, $units] = $type === self::STORE
            ? ['lines.order_id', 'lines.product_id', "coalesce(lines.variant, '')", 'lines.qty']
            : ['inventory_reservations.external_order_mapping_id', 'inventory_reservations.product_id', 'inventory_reservations.variant_key', 'inventory_reservations.quantity'];

        $counted->selectRaw('1')->from('odoo_counted_units as counted')
            ->where(['counted.place_id' => $place->id, 'counted.sale_type' => $type, 'counted.has_left' => true])
            ->whereColumn('counted.sale_id', $sale)->whereColumn('counted.product_id', $product)
            ->whereRaw('counted.variant_key = ' . $variant)->whereColumn('counted.units', '>=', $units);
    }

    /** @param Collection<int, mixed> $sold units by the number of the sale */
    private function lessWhatWasCounted(Collection $sold, OdooStockPlace $place, int $productId, string $variantKey, string $type): int
    {
        $counted = $sold->isEmpty() ? collect() : DB::table('odoo_counted_units')
            ->where(['place_id' => $place->id, 'product_id' => $productId, 'variant_key' => $variantKey, 'sale_type' => $type])
            ->whereIn('sale_id', $sold->keys()->all())->pluck('units', 'sale_id');

        return (int) $sold->map(static fn (mixed $units, int|string $sale): int => max(0, (int) $units - (int) ($counted[$sale] ?? 0)))->sum();
    }
}

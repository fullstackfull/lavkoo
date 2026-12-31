<?php

namespace App\Services\Marketplace;

use App\Models\OrderDetail;
use App\Models\OrderFulfillment;
use App\Models\OrderFulfillmentLine;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What lies in the parcels of a page: the products and the number of pieces of each order, the shop's own part of it where a parcel belongs to one shop, and the name of the warehouse it is packed in. */
final class ParcelsBeingPacked
{
    /**
     * @param Collection<int, OrderFulfillment> $parcels
     * @return array<int, array{pieces: int, products: list<int>, warehouse: ?string, items: list<array{name: string, variant: string, units: int}>}>
     */
    public static function of(Collection $parcels): array
    {
        if ($parcels->isEmpty()) {
            return [];
        }
        $lines = Schema::hasTable('order_details')
            ? OrderDetail::query()->withOnly([])->whereIn('order_id', $parcels->pluck('order_id')->unique())->get(['id', 'order_id', 'product_id', 'seller_id', 'qty', 'variant', 'product_details'])->groupBy('order_id')
            : collect();
        $warehouses = Schema::hasTable('warehouses') ? Warehouse::query()->whereIn('id', $parcels->pluck('warehouse_id')->filter()->unique())->pluck('name', 'id') : collect();
        $written = PartsOfAnOrder::areWritten() ? OrderFulfillmentLine::whereIn('order_fulfillment_id', $parcels->pluck('id'))->get()->groupBy('order_fulfillment_id') : collect();

        return $parcels->mapWithKeys(static function (OrderFulfillment $parcel) use ($lines, $warehouses, $written): array {
            $units = ($written[$parcel->id] ?? collect())->pluck('units', 'order_detail_id');
            $itsOwn = ($lines[$parcel->order_id] ?? collect())->filter(static fn (OrderDetail $line): bool => $parcel->seller_id === null || (int) $line->seller_id === (int) $parcel->seller_id)
                ->filter(static fn (OrderDetail $line): bool => $units->isEmpty() || $units->has($line->id));

            return [$parcel->id => [
                'pieces' => (int) ($units->isEmpty() ? $itsOwn->sum('qty') : $units->sum()),
                'products' => $itsOwn->pluck('product_id')->filter()->unique()->map(static fn (int|string $id): int => (int) $id)->values()->all(),
                'warehouse' => $warehouses[$parcel->warehouse_id] ?? null,
                'items' => $itsOwn->map(static fn (OrderDetail $line): array => [
                    'name' => PartsOfAnOrder::nameOf(line: $line), 'variant' => (string) $line->variant, 'units' => (int) ($units[$line->id] ?? $line->qty),
                ])->values()->all(),
            ]];
        })->all();
    }
}

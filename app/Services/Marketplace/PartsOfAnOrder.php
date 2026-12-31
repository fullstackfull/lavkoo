<?php

namespace App\Services\Marketplace;

use App\Models\OrderDetail;
use App\Models\OrderFulfillment;
use App\Models\OrderFulfillmentLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Which units of an order lie in which of its parcels, and which lie in none yet. */
final class PartsOfAnOrder
{
    public static function areWritten(): bool
    {
        return Schema::hasTable('order_fulfillment_lines');
    }

    /**
     * The units of every line of goods that no parcel holds. One that was stopped holds nothing, and an older one without lines holds all of its order.
     *
     * @return array<int, int> by the line of the order
     */
    public static function left(int $orderId, ?int $sellerId = null): array
    {
        $lines = self::goodsOf(orderId: $orderId, sellerId: $sellerId);
        $parcels = OrderFulfillment::withoutGlobalScopes()->where('order_id', $orderId)->where('status', '!=', OrderFulfillment::STATUS_CANCELED)->get();
        $inThem = self::areWritten() ? OrderFulfillmentLine::whereIn('order_fulfillment_id', $parcels->pluck('id'))->get() : collect();
        $holdsAll = $parcels->whereNotIn('id', $inThem->pluck('order_fulfillment_id'));

        return $lines->mapWithKeys(static fn (OrderDetail $line): array => [$line->id => $holdsAll->contains(static fn (OrderFulfillment $parcel): bool => $parcel->seller_id === null || $parcel->seller_id === (int) $line->seller_id)
            ? 0
            : max(0, (int) $line->qty - (int) $inThem->where('order_detail_id', $line->id)->sum('units'))])->all();
    }

    /** Whether every unit of the order left the house. */
    public static function allLeft(int $orderId): bool
    {
        return array_sum(self::left(orderId: $orderId)) === 0
            && !OrderFulfillment::withoutGlobalScopes()->where('order_id', $orderId)->whereNotIn('status', [OrderFulfillment::STATUS_SHIPPED, OrderFulfillment::STATUS_CANCELED])->exists();
    }

    /**
     * What a person chose of what is left. Nothing chosen is all of it.
     *
     * @param array<int|string, mixed> $chosen units by the line of the order
     * @return array<int, int>|null null when more was chosen than there is, or nothing at all
     */
    public static function chosen(array $chosen, array $left): ?array
    {
        if ($chosen === []) {
            return array_filter($left) ?: null;
        }

        $units = array_filter(array_map(intval(...), $chosen));
        foreach ($units as $lineId => $many) {
            if ($many < 0 || $many > ($left[$lineId] ?? 0)) {
                return null;
            }
        }

        return $units ?: null;
    }

    /** What the line was called when it was bought. */
    public static function nameOf(OrderDetail $line): string
    {
        return (string) (self::copyOf(line: $line)['name'] ?? '#' . $line->product_id);
    }

    /** @return array<string, mixed> the product as it was when it was bought */
    private static function copyOf(OrderDetail $line): array
    {
        return (array) json_decode((string) $line->getRawOriginal('product_details'), associative: true);
    }

    /** @return Collection<int, OrderDetail> */
    public static function goodsOf(int $orderId, ?int $sellerId = null): Collection
    {
        return OrderDetail::withoutGlobalScopes()->withOnly([])->where('order_id', $orderId)->when($sellerId !== null, static fn ($query) => $query->where('seller_id', $sellerId))
            ->get(['id', 'order_id', 'product_id', 'seller_id', 'qty', 'variant', 'product_details'])
            ->reject(static fn (OrderDetail $line): bool => (self::copyOf(line: $line)['product_type'] ?? 'physical') === 'digital');
    }
}

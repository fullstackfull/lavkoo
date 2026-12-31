<?php

namespace App\Services\Marketplace\Batches;

use App\Models\BatchMovement;
use App\Models\Order;
use App\Models\ProductBatch;
use Illuminate\Support\Collection;

/** The orders that still have units of a batch, the newest first: who has to hear of it when it is called back. Read through the order, so an employee of some countries sees those of theirs. */
final class OrdersOfABatch
{
    private const MOST = 500;

    /** @return Collection<int, array{order: Order, units: int}> */
    public static function of(ProductBatch $batch): Collection
    {
        if (!BatchesFollowTheStock::isReady()) {
            return collect();
        }

        $units = BatchMovement::where('batch_id', $batch->id)->whereNotNull('order_id')->groupBy('order_id')
            ->selectRaw('order_id, -SUM(units) as units')->havingRaw('SUM(units) < 0')->orderByDesc('order_id')->limit(self::MOST)->pluck('units', 'order_id');

        return Order::with('customer')->whereIn('id', $units->keys())->orderByDesc('id')->get()
            ->map(static fn (Order $order): array => ['order' => $order, 'units' => (int) $units[$order->id]]);
    }

    /**
     * What an order was packed from, for its packing slip.
     *
     * @return array<int, list<array{number: ?string, expiry: ?string, units: int, variant: string}>> by the product
     */
    public static function inAnOrder(int $orderId): array
    {
        if (!app(BatchesFollowTheStock::class)->isOn()) {
            return [];
        }

        return BatchMovement::with('batch')->where('order_id', $orderId)->get()->groupBy('batch_id')
            ->map(static fn (Collection $moves): array => ['batch' => $moves->first()->batch, 'units' => -(int) $moves->sum('units')])
            ->filter(static fn (array $part): bool => $part['units'] > 0 && $part['batch'] !== null && !$part['batch']->isUnnamed())
            ->groupBy(static fn (array $part): int => $part['batch']->product_id)
            ->map(static fn (Collection $parts): array => $parts->map(static fn (array $part): array => [
                'number' => $part['batch']->batch_number, 'expiry' => $part['batch']->expiry_date?->toDateString(), 'units' => $part['units'], 'variant' => $part['batch']->variant,
            ])->values()->all())->all();
    }
}

<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\ProviderFulfillment;
use Illuminate\Database\Eloquent\Builder;

/** How many parcels stand at each stop of {@see RoadOfAParcel}, and the parcels of one stop. It reads and decides nothing. */
final class ParcelsOnTheRoad
{
    /** The statuses that stand at each stop. One that needs somebody's eye stands where it came to, which its days tell. */
    private const STANDS_AT = [
        [
            FulfillmentStatus::Pending, FulfillmentStatus::Dispatching, FulfillmentStatus::DryRun, FulfillmentStatus::Held,
            FulfillmentStatus::RetryWait, FulfillmentStatus::ReconcilePending, FulfillmentStatus::Failed,
        ],
        [FulfillmentStatus::Submitted],
        [FulfillmentStatus::Processing],
        [FulfillmentStatus::InTransit],
        [FulfillmentStatus::OutForDelivery, FulfillmentStatus::PartiallyDelivered, FulfillmentStatus::DeliveryPostponed, FulfillmentStatus::DeliveryFailed],
        [FulfillmentStatus::Delivered],
    ];

    /** @param Builder<ProviderFulfillment> $parcels */
    public function standingAt(Builder $parcels, int $stop): Builder
    {
        return $parcels->where(static fn (Builder $here): Builder => $here
            ->whereIn('status', array_column(self::STANDS_AT[$stop], 'value'))
            ->when(in_array($stop, [0, 1, 3], true), static fn (Builder $either): Builder => $either->orWhere(static fn (Builder $looked): Builder => $looked
                ->where('status', FulfillmentStatus::NeedsAttention->value)
                ->when($stop === 3, static fn (Builder $sent): Builder => $sent->whereNotNull('shipped_at'), static fn (Builder $waits): Builder => $waits
                    ->whereNull('shipped_at')
                    ->whereNull('submitted_at', not: $stop === 1)))));
    }

    /**
     * @param Builder<ProviderFulfillment> $parcels
     * @return array{all: int, stops: list<int>, cancelled: int, returned: int}
     */
    public function counts(Builder $parcels): array
    {
        $found = (clone $parcels)->toBase()->groupBy('status')->selectRaw('status, count(*) as parcels')->pluck('parcels', 'status')->map(static fn (mixed $count): int => (int) $count);

        return [
            'all' => $found->sum(),
            'stops' => array_map(fn (int $stop): int => $found->has(FulfillmentStatus::NeedsAttention->value)
                ? $this->standingAt(parcels: clone $parcels, stop: $stop)->count()
                : $found->only(array_column(self::STANDS_AT[$stop], 'value'))->sum(), array_keys(self::STANDS_AT)),
            'cancelled' => $found[FulfillmentStatus::Cancelled->value] ?? 0,
            'returned' => $found[FulfillmentStatus::Returned->value] ?? 0,
        ];
    }
}

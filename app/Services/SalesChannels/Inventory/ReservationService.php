<?php

namespace App\Services\SalesChannels\Inventory;

use App\Models\InventoryReservation;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Promises units of a location's stock to open orders so that the quantity published to the channels does not sell the same unit twice.
 *
 *  - A reservation is keyed by its order line: reserving the same line again changes nothing, except that while it is still only reserved the number of units follows the
 *    line (a unit cancelled gives its place back).
 *  - RESERVED: the order is ours, the location has not been told yet. It counts against what may be published.
 *  - COMMITTED: the location accepted the order. It keeps counting only until the location reports a stock figure taken AFTER that moment,
 *    because from then on its own count already has the units off, and subtracting them again would take them off twice. Unlinking the shipment reopens it.
 *  - RELEASED: the order was cancelled or never went out, or an internal order (a store order made for it) counts the units instead. It counts for nothing; the second kind comes back
 *    when the internal order stops counting them.
 */
class ReservationService
{
    /** @param string|null $salesChannel the channel and account the order came from: which channel promised how many units of a pool is what the division's margin is worked out from */
    public function reserve(string $key, int $locationId, int $productId, string $variantKey, int $quantity, ?string $sku = null, ?int $mappingId = null, ?int $orderId = null, ?string $salesChannel = null, ?int $accountId = null): InventoryReservation
    {
        $existing = InventoryReservation::where('reservation_key', $key)->first();
        if ($existing !== null) {
            if ($existing->state === InventoryReservation::RESERVED && (int) $existing->quantity !== $quantity) {
                $existing->forceFill(['quantity' => $quantity])->save();
            }
            if ($existing->account_id === null && $accountId !== null) {
                $existing->forceFill(['sales_channel' => $salesChannel, 'account_id' => $accountId])->save();
            }

            return $existing;
        }

        $values = [
            'reservation_key' => $key,
            'location_id' => $locationId,
            'product_id' => $productId,
            'variant_key' => $variantKey,
            'sku' => $sku,
            'quantity' => $quantity,
            'state' => InventoryReservation::RESERVED,
            'external_order_mapping_id' => $mappingId,
            'order_id' => $orderId,
            'sales_channel' => $salesChannel,
            'account_id' => $accountId,
            'reserved_at' => now(),
        ];

        try {
            return InventoryReservation::create($values);
        } catch (UniqueConstraintViolationException) {
            // Another process inserted it between our look and our insert. The re-read has to LOCK, not merely select: inside a transaction a plain SELECT reads the snapshot
            // taken before that process committed, so it would find nothing and this would throw where it should simply hand back the row that exists. A locking read sees the
            // latest committed version and waits for the writer, which is exactly what is wanted. (Caller-held transactions are why this matters at all: a channel order's holds
            // are brought into line inside one, so this runs inside it. Do not weaken the read back to a plain select on the grounds that nothing else shares that transaction
            // any more — the snapshot is the caller's, not this method's, and MariaDB threw ModelNotFoundException here before the lock was added.)
            $existing = InventoryReservation::where('reservation_key', $key)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            // The other process rolled back after all, so the key is free again and this one makes the row.
            return InventoryReservation::create($values);
        }
    }

    /** @param CarbonInterface|null $at when the units left the shelf, when that is known to be earlier than now (an order first heard of after it shipped) */
    public function commit(string $key, ?CarbonInterface $at = null): ?InventoryReservation
    {
        $reservation = InventoryReservation::where('reservation_key', $key)->first();
        if ($reservation === null || $reservation->state !== InventoryReservation::RESERVED) {
            return $reservation;
        }
        $reservation->forceFill(['state' => InventoryReservation::COMMITTED, 'committed_at' => $at ?? now()])->save();

        return $reservation;
    }

    /**
     * Promises the units of an order again, from now on, when they stopped being promised without the order being done with: an order whose provider shipment was unlinked (its
     * committed units, unless it has shipped meanwhile), and an order whose internal order stopped counting them (closed, or the dispatch was reset), whose units were released only
     * because that order counted them. Any other released hold stays released.
     */
    public function reopen(string $key, bool $committedToo = true): ?InventoryReservation
    {
        $reservation = InventoryReservation::where('reservation_key', $key)->first();
        $reopens = match ($reservation?->state) {
            InventoryReservation::COMMITTED => $committedToo,
            InventoryReservation::RELEASED => $reservation->release_reason === ChannelOrderReservations::INTERNAL_ORDER_COUNTS_IT,
            default => false,
        };
        if (!$reopens) {
            return $reservation;
        }
        $reservation->forceFill(['state' => InventoryReservation::RESERVED, 'committed_at' => null, 'released_at' => null, 'release_reason' => null])->save();

        return $reservation;
    }

    public function release(string $key, string $reason): ?InventoryReservation
    {
        $reservation = InventoryReservation::where('reservation_key', $key)->first();
        if ($reservation === null) {
            return null;
        }
        if ($reservation->state === InventoryReservation::RELEASED) {
            // Units handed to an internal order that has since closed along with the channel order are free for good: they must not come back with a later reopen.
            if ($reservation->release_reason === ChannelOrderReservations::INTERNAL_ORDER_COUNTS_IT && $reason !== ChannelOrderReservations::INTERNAL_ORDER_COUNTS_IT) {
                $reservation->forceFill(['release_reason' => mb_substr($reason, 0, 120)])->save();
            }

            return $reservation;
        }
        $reservation->forceFill(['state' => InventoryReservation::RELEASED, 'released_at' => now(), 'release_reason' => mb_substr($reason, 0, 120)])->save();

        return $reservation;
    }

    /**
     * Units promised and not yet reflected in the location's own count.
     *
     * @param CarbonInterface|null $snapshotAt when the location's figure was taken
     * @param string|null $exceptKey a reservation to leave out: an order asking whether the shelf can cover IT must not be counted against itself
     * @param bool $untilApplied the figure is the storefront's own stock, read at this very moment: a count taken "after" a commit then says nothing about whether the units are off
     *                           it, so a committed reservation counts until the storefront's stock has been lowered for it (when that is switched on), however old it is
     */
    public function inFlight(int $locationId, int $productId, string $variantKey, ?CarbonInterface $snapshotAt, ?string $exceptKey = null, bool $untilApplied = false): int
    {
        $others = static fn ($query) => $query->when($exceptKey !== null, static fn ($inner) => $inner->where('reservation_key', '!=', $exceptKey));
        $reserved = (int) InventoryReservation::where('location_id', $locationId)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where('state', InventoryReservation::RESERVED)->tap($others)->sum('quantity');
        $committed = InventoryReservation::where('location_id', $locationId)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where('state', InventoryReservation::COMMITTED)->tap($others)->tap(fn ($query) => $this->notYetInTheFigure($query, $snapshotAt, $untilApplied))
            ->sum('quantity');

        return $reserved + (int) $committed;
    }

    /**
     * The same units again, for every variant of a product at once.
     *
     * @param bool $forWriting read as they are committed at this moment, for a writer that holds the product's row and is about to set the stock they are promised from
     *
     * @return array<string, int> by variant, '' for a product without any
     */
    public function heldOn(int $locationId, int $productId, ?CarbonInterface $snapshotAt, bool $untilApplied, bool $forWriting = false): array
    {
        return InventoryReservation::where('location_id', $locationId)->where('product_id', $productId)
            ->where(fn ($query) => $query->where('state', InventoryReservation::RESERVED)->orWhere(fn ($committed) => $this->notYetInTheFigure($committed->where('state', InventoryReservation::COMMITTED), $snapshotAt, $untilApplied)))
            ->when($forWriting, static fn ($query) => $query->sharedLock())->get(['variant_key', 'quantity'])->groupBy('variant_key')
            ->map(static fn ($promises): int => (int) $promises->sum('quantity'))->all();
    }

    /** The same units once more, for every product of the shelf. @return Collection<int, object{product_id: int, variant_key: string, units: int}> */
    public function heldOnAll(int $locationId, ?CarbonInterface $snapshotAt, bool $untilApplied): Collection
    {
        return InventoryReservation::where('location_id', $locationId)
            ->where(fn ($query) => $query->where('state', InventoryReservation::RESERVED)->orWhere(fn ($committed) => $this->notYetInTheFigure($committed->where('state', InventoryReservation::COMMITTED), $snapshotAt, $untilApplied)))
            ->groupBy('product_id', 'variant_key')->selectRaw('product_id, variant_key, SUM(quantity) as units')->toBase()->get();
    }

    /** @param \Illuminate\Database\Eloquent\Builder<InventoryReservation> $committed */
    private function notYetInTheFigure($committed, ?CarbonInterface $snapshotAt, bool $untilApplied): void
    {
        if (!$untilApplied) {
            $committed->when($snapshotAt !== null, static fn ($query) => $query->where('committed_at', '>', $snapshotAt));

            return;
        }
        $committed->when((bool) config('sales_channels.inventory.apply_channel_orders_to_platform_stock'), static fn ($query) => $query->whereNull('applied_to_platform_at'));
    }

    /**
     * The same units `inFlight` counts, by the channel that promised them (a reservation made before the channel was recorded is under '').
     *
     * @return array<string, int>
     */
    public function inFlightByChannel(int $locationId, int $productId, string $variantKey, ?CarbonInterface $snapshotAt, bool $untilApplied = false): array
    {
        return InventoryReservation::where('location_id', $locationId)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where(fn ($query) => $query->where('state', InventoryReservation::RESERVED)->orWhere(fn ($committed) => $this->notYetInTheFigure($committed->where('state', InventoryReservation::COMMITTED), $snapshotAt, $untilApplied)))
            ->selectRaw('sales_channel, sum(quantity) as units')->groupBy('sales_channel')->orderBy('sales_channel')->pluck('units', 'sales_channel')
            ->map(static fn ($units): int => (int) $units)->all();
    }
}

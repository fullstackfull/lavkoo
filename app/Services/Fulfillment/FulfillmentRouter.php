<?php

namespace App\Services\Fulfillment;

use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Splits one customer order into one provider fulfillment per provider.
 *
 * Reads ONLY the immutable item snapshots, never a product's current provider, and groups strictly by
 * provider — an M5AZN line can only ever land in an M5AZN fulfillment and a Torod Point line in a Torod
 * Point one. Goods of two accounts of a supplier, or of two of its services, leave in parcels of their own ({@see GoodsOfOneSupplier}). The customer still has one order, one payment and one parent reference; each fulfillment
 * gets its own reference, status, tracking and API history.
 *
 * Idempotent and safe to run concurrently: the order row is locked, the fulfillment key is unique in the
 * database, and routing an order that is already routed creates nothing.
 */
class FulfillmentRouter
{
    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly OrderEligibility $eligibility,
        private readonly FulfillmentMoney $money,
        private readonly FulfillmentQueue $queue,
        private readonly ProviderRegistry $registry,
        private readonly ShipmentAccounts $accounts,
        private readonly GoodsOfOneSupplier $split,
    ) {
    }

    /** @return list<int> ids of the fulfillments created by this call */
    public function route(int $orderId): array
    {
        $created = [];
        $dispatchable = [];

        DB::transaction(function () use ($orderId, &$created, &$dispatchable): void {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if ($order === null) {
                return;
            }

            $unrouted = ProviderFulfillmentItem::where('order_id', $orderId)
                ->where('status', ProviderFulfillmentItem::STATUS_UNROUTED)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($unrouted->isEmpty()) {
                return;
            }

            $allItems = $this->money->allItems($orderId);

            foreach ($unrouted->groupBy('provider') as $providerValue => $items) {
                $provider = $this->registry->identity((string) $providerValue);
                if ($provider === null) {
                    continue;
                }
                $parts = $this->split->of($items, $provider);
                $made = [];
                $isBusy = count($parts) === 1 && $this->hasLiveFulfillment($orderId, $provider);
                foreach ($isBusy ? [] : $parts as $part) {
                    $account = $this->accountOf($part, $provider);
                    if (!$this->eligibility->isEligible($order, $account ?? $this->connections->config($provider))
                        || (count($parts) > 1 && $this->hasLiveFulfillment($orderId, $provider, except: array_column($made, 'id'), account: $account))) {
                        continue;
                    }
                    $fulfillment = $this->create($order, $provider, $part, $allItems, $account);
                    if ($fulfillment !== null) {
                        $made[] = $fulfillment;
                    }
                }
                if (count($parts) > 1) {
                    $this->shareTheMoney($order, $provider, $made);
                }
                foreach ($made as $fulfillment) {
                    $created[] = $fulfillment->id;
                    if ($fulfillment->status === FulfillmentStatus::Pending) {
                        $dispatchable[] = $fulfillment->id;
                    }
                }
            }
        });

        // Only what can actually be sent is queued; a held fulfillment waits for its cause to be fixed.
        foreach ($dispatchable as $fulfillmentId) {
            $this->queue->dispatchFulfillment($fulfillmentId);
        }

        return $created;
    }

    /**
     * Held for a money reason that has since been resolved (a rate now exists, mixed COD was enabled,
     * the customer paid): recompute the plan and release it if it is now safe.
     */
    public function reevaluateHold(int $fulfillmentId): bool
    {
        $released = false;

        DB::transaction(function () use ($fulfillmentId, &$released): void {
            $fulfillment = ProviderFulfillment::whereKey($fulfillmentId)->lockForUpdate()->first();
            if ($fulfillment === null || $fulfillment->status !== FulfillmentStatus::Held
                || !in_array($fulfillment->hold_reason, [HoldReason::MIXED_COD_BLOCKED, HoldReason::CURRENCY_UNCONVERTIBLE], true)) {
                return;
            }

            $order = Order::whereKey($fulfillment->order_id)->lockForUpdate()->first();
            $provider = $fulfillment->providerIdentity();
            if ($order === null || $provider === null) {
                return;
            }

            $account = $this->accounts->settingsOf($fulfillment);
            if ($account === null) {
                return;
            }

            $money = $this->money->ofShipment($order, $provider, $fulfillment, $account);
            if ($money->blockedReason !== null) {
                return;
            }

            $fulfillment->forceFill([
                'status' => FulfillmentStatus::Pending,
                'hold_reason' => null,
                'last_error_code' => null,
                'last_error_message' => null,
            ] + $money->columns())->save();

            $released = true;
        });

        if ($released) {
            $this->queue->dispatchFulfillment($fulfillmentId);
        }

        return $released;
    }

    /**
     * The account these lines were placed under, or null when it cannot be used. The shipment is made all the same and held, where a person
     * sees it: an order whose account has gone must not wait where nobody looks.
     *
     * @param Collection<int, ProviderFulfillmentItem> $lines
     */
    private function accountOf(Collection $lines, ProviderIdentity $provider): ?ProviderConfig
    {
        try {
            return $this->accounts->placedUnder(lines: $lines, provider: $provider);
        } catch (ProviderUnavailableException) {
            return null;
        }
    }

    /**
     * @param Collection<int, ProviderFulfillmentItem> $items
     * @param Collection<int, ProviderFulfillmentItem> $allItems
     * @param ProviderConfig|null $account the account the shipment goes out on, null when it cannot be used
     */
    private function create(Order $order, ProviderIdentity $provider, Collection $items, Collection $allItems, ?ProviderConfig $account): ?ProviderFulfillment
    {
        $generation = self::nextGeneration($order, $provider);
        $itemIds = $items->pluck('id')->sort()->values()->all();
        $money = $this->money->assess($order, $provider, $items, $allItems, $account);
        $hold = $account === null ? HoldReason::ACCOUNT_MISSING : $money->blockedReason;
        // Named from the first moment, so a shipment that waits for something is seen on the page of its own account and of no other.
        $under = $account === null ? [] : ShipmentAccounts::stamp($account);

        try {
            $fulfillment = DB::transaction(static function () use ($order, $provider, $generation, $itemIds, $money, $hold, $under): ProviderFulfillment {
                return ProviderFulfillment::create([
                    'reference' => $order->id . '-' . $provider->referenceCode() . $generation,
                    'order_id' => $order->id,
                    'provider' => $provider->code(),
                    'generation' => $generation,
                    'idempotency_key' => hash('sha256', implode('|', ['v1', $order->id, $provider->code(), $generation, implode(',', $itemIds)])),
                    'status' => $hold === null ? FulfillmentStatus::Pending : FulfillmentStatus::Held,
                    'hold_reason' => $hold,
                    'created_by_type' => 'system',
                ] + $money->columns() + $under);
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent router created this exact fulfillment first. Nothing to do.
            return null;
        }

        ProviderFulfillmentItem::whereIn('id', $itemIds)->update([
            'provider_fulfillment_id' => $fulfillment->id,
            'status' => ProviderFulfillmentItem::STATUS_ROUTED,
        ]);

        return $fulfillment;
    }

    /**
     * The parcel of a carrier that takes the shop's own goods ({@see CarriesOwnGoods}). No line of the order changes hands, so no item row is written:
     * which units are in it is the carrier's record, and it is written by the caller in the same transaction, under the lock of the order.
     */
    public function parcelOfOwnGoods(Order $order, ProviderIdentity $provider, ProviderConfig $account, string $contents, ?int $madeBy): ProviderFulfillment
    {
        $generation = self::nextGeneration($order, $provider);

        return ProviderFulfillment::create([
            'reference' => $order->id . '-' . $provider->referenceCode() . $generation,
            'order_id' => $order->id,
            'provider' => $provider->code(),
            'generation' => $generation,
            'idempotency_key' => hash('sha256', implode('|', ['v1', $order->id, $provider->code(), $generation, $contents])),
            'status' => FulfillmentStatus::Pending,
            'created_by_type' => $madeBy === null ? 'system' : 'admin',
            'created_by' => $madeBy,
        ] + ShipmentAccounts::stamp($account));
    }

    private static function nextGeneration(Order $order, ProviderIdentity $provider): int
    {
        return (int) ProviderFulfillment::where('order_id', $order->id)->where('provider', $provider->code())->max('generation') + 1;
    }

    /**
     * What each of several parcels of one supplier is worth can only be told once all of them are there.
     *
     * @param list<ProviderFulfillment> $made
     */
    private function shareTheMoney(Order $order, ProviderIdentity $provider, array $made): void
    {
        foreach ($made as $fulfillment) {
            $account = $this->accounts->settingsOf($fulfillment);
            if ($account === null) {
                continue;
            }
            $money = $this->money->ofShipment($order, $provider, $fulfillment->unsetRelation('items'), $account);
            $fulfillment->forceFill($money->columns() + ($money->blockedReason === null
                ? ['status' => FulfillmentStatus::Pending, 'hold_reason' => null]
                : ['status' => FulfillmentStatus::Held, 'hold_reason' => $money->blockedReason]))->save();
        }
    }

    /**
     * A fulfillment for this order+provider that is not finished: new unrouted items must not start a second one. Goods that leave in several parcels are
     * asked about account by account.
     *
     * @param list<int> $except
     */
    private function hasLiveFulfillment(int $orderId, ProviderIdentity $provider, array $except = [], ?ProviderConfig $account = null): bool
    {
        return ProviderFulfillment::where('order_id', $orderId)
            ->where('provider', $provider->code())
            ->whereIn('status', FulfillmentStatus::activeValues())
            ->whereNotIn('id', $except)
            ->when($account !== null, static fn ($shipments) => ShipmentAccounts::narrow($shipments, $account->account()))
            ->exists();
    }
}

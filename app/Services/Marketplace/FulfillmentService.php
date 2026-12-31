<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\OrderFulfillment;
use App\Models\OrderFulfillmentLine;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Order fulfilment workflow — pick / pack / ship (Phase 3, Stage C).
 *
 * A forward-only state machine over an overlay record. An order may have several parcels, each with the
 * units that lie in it. `advance()` refuses to move backward or to repeat a state, and stamps the
 * packed/shipped timestamps as those points are reached. The status of the order is not touched unless
 * the shop switched {@see OrderFollowsItsParcel} on.
 */
class FulfillmentService
{
    public function __construct(private readonly ?AuditLogger $audit = null)
    {
    }

    /**
     * Opens a parcel for an order, or for the part of one shop in it. What nobody chose units for holds everything that lies in no parcel yet.
     *
     * @param array<int|string, mixed> $units how many of each line of the order
     * @return array{ok: bool, reason?: string, fulfillment?: OrderFulfillment}
     */
    public function open(int|string $orderId, int|string|null $sellerId = null, int|string|null $warehouseId = null, int|string|null $by = null, array $units = []): array
    {
        if (!Schema::hasTable('order_fulfillments')) {
            return ['ok' => false, 'reason' => 'fulfilment_unavailable'];
        }

        $fulfillment = DB::transaction(function () use ($orderId, $sellerId, $warehouseId, $by, $units): OrderFulfillment|string {
            Order::withoutGlobalScopes()->whereKey($orderId)->lockForUpdate()->first(['id']);
            $left = PartsOfAnOrder::left(orderId: (int) $orderId, sellerId: $sellerId === null ? null : (int) $sellerId);
            if (array_sum($left) === 0) {
                return $this->hasOpen(orderId: $orderId, sellerId: $sellerId) ? 'an_open_fulfilment_already_exists_for_this_order' : 'nothing_of_this_order_is_left_to_pack';
            }
            $chosen = PartsOfAnOrder::chosen(chosen: $units, left: $left);
            if ($chosen === null) {
                return 'choose_no_more_units_than_are_left_to_pack';
            }

            $parcel = OrderFulfillment::create([
                'reference' => $this->nextReference(),
                'order_id' => $orderId,
                'seller_id' => $sellerId,
                'warehouse_id' => $warehouseId,
                'status' => OrderFulfillment::STATUS_PENDING,
                'created_by' => $by,
            ]);
            if (PartsOfAnOrder::areWritten()) {
                foreach ($chosen as $lineId => $many) {
                    OrderFulfillmentLine::create(['order_fulfillment_id' => $parcel->id, 'order_detail_id' => $lineId, 'units' => $many]);
                }
            }

            return $parcel;
        });
        if (is_string($fulfillment)) {
            return ['ok' => false, 'reason' => $fulfillment];
        }

        $this->audit?->record(
            action: 'fulfilment.opened',
            subject: ['type' => 'order_fulfillment', 'id' => $fulfillment->id],
            after: ['reference' => $fulfillment->reference, 'order_id' => $orderId],
        );

        return ['ok' => true, 'fulfillment' => $fulfillment];
    }

    /**
     * Move a fulfilment forward to a later status. Forward-only: the target must sit further along the
     * flow than the current status.
     *
     * @return array{ok: bool, reason?: string, said?: string, fulfillment?: OrderFulfillment} said is the refusal of the order itself, in the words of the reader
     */
    public function advance(OrderFulfillment $fulfillment, string $toStatus, array $extra = [], int|string|null $by = null): array
    {
        if (!$fulfillment->isOpen()) {
            return ['ok' => false, 'reason' => 'fulfilment_is_already_closed'];
        }

        $fromIndex = OrderFulfillment::flowIndex($fulfillment->status);
        $toIndex = OrderFulfillment::flowIndex($toStatus);
        if ($toIndex === false || $toIndex <= $fromIndex) {
            return ['ok' => false, 'reason' => 'a_fulfilment_can_only_move_forward'];
        }

        $attributes = ['status' => $toStatus];
        if ($toStatus === OrderFulfillment::STATUS_PACKED) {
            $attributes['packed_at'] = now();
            $attributes['picked_at'] = $fulfillment->picked_at ?? now();
        }
        if ($toStatus === OrderFulfillment::STATUS_SHIPPED) {
            $attributes['shipped_at'] = now();
            $attributes['carrier'] = $extra['carrier'] ?? $fulfillment->carrier;
            $attributes['tracking_number'] = $extra['tracking_number'] ?? $fulfillment->tracking_number;
        }

        $before = $fulfillment->only(['status', 'packed_at', 'picked_at', 'shipped_at', 'carrier', 'tracking_number']);
        if (OrderFulfillment::whereKey($fulfillment->id)->where('status', $fulfillment->status)->update($attributes) === 0) {
            return ['ok' => false, 'reason' => 'a_fulfilment_can_only_move_forward'];
        }
        $fulfillment->refresh();

        if ($toStatus === OrderFulfillment::STATUS_SHIPPED && OrderFollowsItsParcel::isOn()) {
            $refusal = app(OrderFollowsItsParcel::class)->goOutWith(parcel: $fulfillment);
            if ($refusal !== null) {
                $fulfillment->update($before);

                return ['ok' => false, 'reason' => 'the_order_cannot_go_out', 'said' => $refusal];
            }
        }

        $this->audit?->record(
            action: 'fulfilment.advanced',
            subject: ['type' => 'order_fulfillment', 'id' => $fulfillment->id],
            after: ['status' => $toStatus],
        );

        return ['ok' => true, 'fulfillment' => $fulfillment];
    }

    public function assign(OrderFulfillment $fulfillment, int|string|null $userId): array
    {
        if (!$fulfillment->isOpen()) {
            return ['ok' => false, 'reason' => 'fulfilment_is_already_closed'];
        }
        $fulfillment->update(['assigned_to' => $userId]);

        return ['ok' => true, 'fulfillment' => $fulfillment];
    }

    public function cancel(OrderFulfillment $fulfillment): array
    {
        if (!$fulfillment->isOpen()) {
            return ['ok' => false, 'reason' => 'fulfilment_is_already_closed'];
        }
        $fulfillment->update(['status' => OrderFulfillment::STATUS_CANCELED]);

        $this->audit?->record(
            action: 'fulfilment.canceled',
            subject: ['type' => 'order_fulfillment', 'id' => $fulfillment->id],
        );

        return ['ok' => true, 'fulfillment' => $fulfillment];
    }

    private function hasOpen(int|string $orderId, int|string|null $sellerId): bool
    {
        return OrderFulfillment::withoutGlobalScopes()->where(['order_id' => $orderId, 'seller_id' => $sellerId])
            ->whereNotIn('status', [OrderFulfillment::STATUS_SHIPPED, OrderFulfillment::STATUS_CANCELED])->exists();
    }

    private function nextReference(): string
    {
        $prefix = 'FF-' . date('Ym') . '-';
        $last = OrderFulfillment::where('reference', 'like', $prefix . '%')->orderByDesc('id')->value('reference');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}

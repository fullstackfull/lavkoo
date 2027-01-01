<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\OrderDetail;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Support\SecretRedactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What a seller reads about the parcels of their own order: how each one stands, what holds it, its tracking and which of THEIR lines it carries.
 *
 * Never which company's account sends it, what the platform pays, our reference, a warehouse or a company's own error text, and never a parcel or a line of somebody else:
 * an item that is not a line of this seller is left out, and a parcel without one is not theirs to know of.
 */
final readonly class SellerParcels
{
    public const SETTING = 'sellers_see_their_parcels';

    public function __construct(private UnitsOfAnOrder $units)
    {
    }

    public static function areShown(): bool
    {
        return (bool) getWebConfig(name: self::SETTING) && FulfillmentSchema::ready();
    }

    /** @return list<array<string, mixed>> the parcels of one order that carry goods of this seller, the oldest first; none while the shop has not turned them on */
    public function ofOrder(int $orderId, int $sellerId): array
    {
        if (!self::areShown()) {
            return [];
        }

        $lines = OrderDetail::ofSeller(sellerId: $sellerId)->where('order_id', $orderId)->pluck('id');
        if ($lines->isEmpty()) {
            return [];
        }

        return ProviderFulfillment::query()
            ->where('order_id', $orderId)
            ->where('status', '!=', FulfillmentStatus::Cancelled->value)
            ->with('items')
            ->orderBy('id')
            ->get()
            ->map(fn (ProviderFulfillment $parcel): array => ['parcel' => $parcel, 'goods' => $this->goodsOfLines(parcel: $parcel, lines: $lines)])
            ->filter(static fn (array $one): bool => $one['goods'] !== [])
            ->values()
            ->map(fn (array $one, int $place): array => $this->parcel(parcel: $one['parcel'], number: $place + 1, goods: $one['goods']))
            ->all();
    }

    /**
     * @param list<array{order_detail_id: int, name: string, quantity: int}> $goods
     * @return array<string, mixed>
     */
    private function parcel(ProviderFulfillment $parcel, int $number, array $goods): array
    {
        $isAccepted = $parcel->status->isAcceptedByProvider();
        $isHeld = $parcel->status === FulfillmentStatus::Held;

        return [
            'number' => $number,
            'state' => $this->state(status: $parcel->status),
            'state_label' => translate($this->stateWord(status: $parcel->status)),
            'stands' => RoadOfAParcel::of(parcel: $parcel)['tone'],
            'reason' => $isHeld && $parcel->hold_reason ? translate($parcel->hold_reason) : null,
            'tracking_number' => $isAccepted ? $parcel->tracking_number : null,
            'tracking_url' => $isAccepted ? $parcel->tracking_url : null,
            'shipped_at' => $parcel->shipped_at?->toIso8601String(),
            'delivered_at' => $parcel->delivered_at?->toIso8601String(),
            'items' => $goods,
        ];
    }

    /**
     * A company that sells goods writes them as items of its parcel; the shop's own goods stand in the book of the parcels.
     *
     * @return list<array{order_detail_id: int, name: string, quantity: int}>
     */
    private function goodsOfLines(ProviderFulfillment $parcel, Collection $lines): array
    {
        $goods = $parcel->items->isEmpty() ? $this->units->of(shipment: $parcel) : $parcel->items;

        return $goods->whereIn('order_detail_id', $lines)->map(static fn (Model $line): array => [
            'order_detail_id' => (int) $line->order_detail_id,
            'name' => (string) SecretRedactor::truncate($line->name ?? $line->title, 191),
            'quantity' => $line->quantity,
        ])->values()->all();
    }

    /** What an app goes by. A booking whose answer never came is no booking yet. */
    private function state(FulfillmentStatus $status): string
    {
        return match ($status) {
            FulfillmentStatus::Held => 'held',
            FulfillmentStatus::Pending, FulfillmentStatus::Dispatching, FulfillmentStatus::DryRun, FulfillmentStatus::RetryWait, FulfillmentStatus::ReconcilePending, FulfillmentStatus::Failed => 'awaits_booking',
            FulfillmentStatus::Submitted => 'booked',
            default => $status->value,
        };
    }

    private function stateWord(FulfillmentStatus $status): string
    {
        return match ($this->state(status: $status)) {
            'awaits_booking' => 'the_booking_is_not_confirmed_yet',
            'booked' => 'the_booking_is_confirmed',
            default => 'fulfillment_status_' . $status->value,
        };
    }
}

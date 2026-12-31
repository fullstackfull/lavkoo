<?php

namespace App\Services\Refund;

use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\ReturnShipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** The requests a customer made about one line of their order, as they follow them: how many pieces, what they are worth, where the parcel back is and what the shop said. */
final class ReturnsOfACustomer
{
    public function __construct(private readonly SecondLookInWords $secondLook)
    {
    }

    /** @var array<string, string> the steps of the parcel, in the words its customer reads */
    private const STEPS = [
        ReturnShipment::STATUS_AUTHORIZED => 'the_shop_waits_for_your_parcel',
        ReturnShipment::STATUS_IN_TRANSIT => 'your_parcel_is_on_its_way_to_the_shop',
        ReturnShipment::STATUS_RECEIVED => 'your_parcel_arrived_at_the_shop',
        ReturnShipment::STATUS_RESTOCKED => 'your_parcel_arrived_at_the_shop',
        ReturnShipment::STATUS_REJECTED => 'the_shop_did_not_accept_the_parcel',
    ];

    /**
     * @param Collection<int, RefundRequest> $requests
     * @return list<array<string, mixed>>
     */
    public function of(OrderDetail $line, Collection $requests): array
    {
        $parcels = $requests->isEmpty() || !Schema::hasTable('return_shipments')
            ? new Collection()
            : ReturnShipment::query()->withoutGlobalScopes()->whereIn('refund_request_id', $requests->pluck('id'))->orderBy('id')->get()->keyBy('refund_request_id');

        return $requests->map(fn (RefundRequest $request): array => [
            'id' => $request->id,
            'status' => $request->status,
            'quantity' => $request->quantity ?? (int) $line->qty,
            'amount' => $request->amount,
            'wanted' => $request->wanted ?? ExchangeOfAReturn::THE_MONEY,
            'wanted_variant' => $request->wanted_variant,
            'exchange_order_id' => $request->exchange_order_id,
            'instructions' => $request->approved_note,
            'why_it_was_refused' => $request->rejected_note,
            'return_shipment' => $this->parcel($parcels->get($request->id)),
            'second_look' => $this->secondLook->ofTheCustomer($request),
        ])->values()->all();
    }

    /** @return array{reference: string, status: string, step: string, quantity: int, carrier: ?string, tracking_number: ?string, received_at: ?string}|null */
    private function parcel(?ReturnShipment $parcel): ?array
    {
        return $parcel === null ? null : [
            'reference' => (string) $parcel->reference,
            'status' => $parcel->status,
            'step' => translate(self::STEPS[$parcel->status] ?? $parcel->status),
            'quantity' => $parcel->qty,
            'carrier' => $parcel->carrier,
            'tracking_number' => $parcel->tracking_number,
            'received_at' => $parcel->received_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\OtoParcelUnit;
use App\Models\OtoPickupPlace;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Takes one parcel through OTO: an order there, then a shipment for it, in one of two ways and never in both.
 *
 * Each step is written down as asked before it is asked. So a step whose answer never came is known to be one, and what follows is a question,
 * `orderDetails` by our own number, and not the same step again. Only an order that is seen there counts as sent. One that is not seen stays open until
 * somebody of the shop has looked: "no such order" a minute after a lost request is not a proof that it will not appear.
 */
class OtoBooking
{
    /** OTO answers `createShipment` before the carrier did. After this long without a shipment number somebody should look. */
    private const PATIENCE_HOURS = 6;

    public function __construct(
        private readonly OtoClient $client,
        private readonly OtoOrderBody $body,
        private readonly OtoRates $rates,
        private readonly ShipmentTracker $tracker,
    ) {
    }

    public function send(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): SubmissionResult
    {
        if ($parcel->order_state === OtoParcel::NONE) {
            $price = $this->priceHolds($shipment, $parcel, $account);

            return $price ?? $this->askForTheOrder($shipment, $parcel, $account);
        }
        // Here only after somebody of the shop said that nothing was made there, or when the order stands and its shipment was refused.
        $seen = $this->look($parcel, $account);
        if ($seen->saysThereIsNoSuchOrder() && $parcel->order_state === OtoParcel::ASKED) {
            $parcel->update(['order_state' => OtoParcel::NONE, 'shipment_state' => OtoParcel::NONE]);

            return $this->askForTheOrder($shipment, $parcel, $account);
        }

        return $this->conclude($shipment, $parcel, $account, $seen, mayBookAgain: true);
    }

    /** What became of a request whose answer was lost. It asks nothing twice. */
    public function lookForIt(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): SubmissionResult
    {
        return $this->conclude($shipment, $parcel, $account, $this->look($parcel, $account), mayBookAgain: false);
    }

    public function cancel(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): CancellationResult
    {
        $seen = $this->look($parcel, $account);
        if (!$seen->ok()) {
            return $seen->saysThereIsNoSuchOrder() && $parcel->order_state === OtoParcel::MADE
                ? $this->cancelled($parcel, OtoParcel::CANCELLED)
                : CancellationResult::failed($seen->message ?? $seen->kind);
        }
        $this->learn($shipment, $parcel, $seen);
        $word = (string) $seen->text('status');
        if (OtoStatusMap::map($word)?->value === 'cancelled') {
            return $this->cancelled($parcel, OtoParcel::CANCELLED);
        }

        if (strtolower($word) !== 'shipmentcanceled' && $parcel->shipment_state === OtoParcel::MADE) {
            $answer = $this->client->ask($account->account(), OtoOperation::CancelShipment, ['orderId' => $parcel->order_number, 'shipmentId' => $parcel->shipment_number], fulfillmentId: $shipment->id);
            if (!$answer->ok()) {
                return $answer->kind === OtoAnswer::REFUSED && $answer->code !== OtoAnswer::SHIPMENT_IS_MISSING
                    ? CancellationResult::refused($answer->message ?? '')
                    : CancellationResult::failed($answer->message ?? $answer->kind);
            }
        } elseif ($parcel->shipment_state === OtoParcel::ASKED) {
            return CancellationResult::failed(translate('oto_waits_for_the_carrier_before_cancelling'));
        }

        return $this->cancelled($parcel, $this->closeOrder($parcel, $account) ? OtoParcel::CANCELLED : OtoParcel::MADE);
    }

    /** The order at OTO that no parcel of ours stands behind any more. Left open it could still be sent from OTO's own panel. */
    public function closeOrder(OtoParcel $parcel, ProviderConfig $account): bool
    {
        $answer = $this->client->ask($account->account(), OtoOperation::CancelOrder, ['orderId' => $parcel->order_number], fulfillmentId: $parcel->provider_fulfillment_id);
        $closed = $answer->ok() || $answer->saysThereIsNoSuchOrder();
        if ($closed) {
            $parcel->update(['order_state' => OtoParcel::CANCELLED]);
        }

        return $closed;
    }

    /** Another carrier for an order whose shipment the first one refused. */
    public function bookAgain(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account, OtoOffer $offer): SubmissionResult
    {
        $seen = $this->look($parcel, $account);
        if (!$seen->ok() || $seen->text('shipmentId') !== null || !OtoStatusMap::isWithoutAShipment((string) $seen->text('status'))) {
            return SubmissionResult::rejected('oto_shipment_stands', translate('oto_a_shipment_still_stands'));
        }
        if (!$parcel->step('shipment_state', OtoParcel::REFUSED, OtoParcel::NONE)) {
            return SubmissionResult::rejected('oto_not_refused', translate('oto_a_shipment_still_stands'));
        }
        $parcel->update($offer->asColumns() + ['price_to_review' => null, 'priced_at' => now(), 'price_valid_until' => $this->rates->validFrom($account)]);

        return $this->askForTheShipment($shipment, $parcel, $account);
    }

    public function status(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): ?StatusSnapshot
    {
        $asked = now();
        $seen = $this->look($parcel, $account);
        if (!$seen->ok()) {
            return null;
        }
        $this->learn($shipment, $parcel, $seen);
        $word = (string) $seen->text('status');
        if ($parcel->shipment_state === OtoParcel::ASKED && OtoStatusMap::isWithoutAShipment($word) && $shipment->submitted_at?->lt(now()->subHours(self::PATIENCE_HOURS))) {
            $parcel->step('shipment_state', OtoParcel::ASKED, OtoParcel::REFUSED);
        }
        if ($parcel->shipment_state === OtoParcel::REFUSED && OtoStatusMap::isWithoutAShipment($word)) {
            $word = OtoStatusMap::SHIPMENT_NOT_MADE;
        }

        return $word === '' ? null : new StatusSnapshot(providerStatus: $word, observedAt: $asked);
    }

    /** OTO said that a carrier refused. It is believed only where the order itself shows no shipment. */
    public function carrierRefused(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): bool
    {
        $seen = $this->look($parcel, $account);
        if (!$seen->ok()) {
            return false;
        }
        $this->learn($shipment, $parcel, $seen);

        return OtoStatusMap::isWithoutAShipment((string) $seen->text('status')) && $parcel->step('shipment_state', OtoParcel::ASKED, OtoParcel::REFUSED);
    }

    private function askForTheOrder(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): SubmissionResult
    {
        $isOneStep = $parcel->booking_way === OtoParcel::WITH_THE_ORDER;
        $body = $this->body->of($shipment, $parcel, OtoParcelUnit::where('provider_fulfillment_id', $shipment->id)->orderBy('id')->get(), Order::findOrFail($shipment->order_id));
        if (!$parcel->step('order_state', OtoParcel::NONE, OtoParcel::ASKED)) {
            return SubmissionResult::ambiguous('oto_asked_already', translate('oto_this_was_asked_already'));
        }
        if ($isOneStep) {
            $parcel->update(['shipment_state' => OtoParcel::ASKED]);
        }
        $answer = $this->client->ask($account->account(), OtoOperation::CreateOrder, $body + ($isOneStep ? ['createShipment' => true, 'deliveryOptionId' => $parcel->delivery_option_id] : []), fulfillmentId: $shipment->id);

        if ($answer->ok()) {
            $parcel->update(['order_state' => OtoParcel::MADE, 'oto_id' => $answer->text('otoId')]);

            return $isOneStep ? $this->accepted($parcel) : $this->askForTheShipment($shipment, $parcel, $account);
        }
        if ($answer->code === OtoAnswer::ORDER_EXISTS) {
            return $this->conclude($shipment, $parcel, $account, $this->look($parcel, $account), mayBookAgain: false);
        }
        if ($answer->isUnknown()) {
            return SubmissionResult::ambiguous('oto_no_answer', $answer->message ?? translate('oto_does_not_answer'));
        }
        $parcel->update(['order_state' => OtoParcel::NONE, 'shipment_state' => OtoParcel::NONE]);

        return $this->notDone($answer);
    }

    private function askForTheShipment(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): SubmissionResult
    {
        if (!$parcel->step('shipment_state', OtoParcel::NONE, OtoParcel::ASKED)) {
            return SubmissionResult::ambiguous('oto_asked_already', translate('oto_this_was_asked_already'));
        }
        $answer = $this->client->ask($account->account(), OtoOperation::CreateShipment, array_filter([
            'orderId' => $parcel->order_number, 'deliveryOptionId' => $parcel->delivery_option_id, 'packageWeight' => $parcel->weight_kg, 'packageCount' => $parcel->boxes,
            'boxLength' => $parcel->length_cm, 'boxWidth' => $parcel->width_cm, 'boxHeight' => $parcel->height_cm,
        ], static fn (mixed $value): bool => $value !== null), fulfillmentId: $shipment->id);

        if ($answer->ok() || $answer->code === OtoAnswer::SHIPMENT_EXISTS) {
            return $this->accepted($parcel);
        }
        if ($answer->isUnknown()) {
            return SubmissionResult::ambiguous('oto_no_answer', $answer->message ?? translate('oto_does_not_answer'));
        }
        $parcel->update(['shipment_state' => OtoParcel::NONE]);

        return $this->notDone($answer);
    }

    private function conclude(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account, OtoAnswer $seen, bool $mayBookAgain): SubmissionResult
    {
        if (!$seen->ok()) {
            return SubmissionResult::ambiguous('oto_not_proved', $seen->message ?? translate('oto_does_not_answer'));
        }
        if (!$this->isOurs($shipment, $parcel, $seen)) {
            return SubmissionResult::rejected('oto_number_is_taken', translate('oto_this_number_belongs_to_another_order'));
        }
        $this->learn($shipment, $parcel, $seen);
        if ($parcel->shipment_state === OtoParcel::MADE) {
            return $this->accepted($parcel);
        }
        if ($parcel->shipment_state === OtoParcel::ASKED && !$mayBookAgain) {
            return SubmissionResult::ambiguous('oto_not_proved', translate('oto_shows_the_order_and_no_shipment_yet'));
        }
        $parcel->update(['shipment_state' => OtoParcel::NONE]);

        return $this->askForTheShipment($shipment, $parcel, $account);
    }

    private function look(OtoParcel $parcel, ProviderConfig $account): OtoAnswer
    {
        return $this->client->ask($account->account(), OtoOperation::OrderDetails, ['orderId' => $parcel->order_number], fulfillmentId: $parcel->provider_fulfillment_id);
    }

    /** Two shops could share one account and count alike, so a number alone does not say whose order it is. */
    private function isOurs(ProviderFulfillment $shipment, OtoParcel $parcel, OtoAnswer $seen): bool
    {
        if ($parcel->oto_id !== null && $seen->text('id') !== null) {
            return $parcel->oto_id === $seen->text('id');
        }
        $theirs = collect($seen->rows('items'))->pluck('quantity', 'sku')->map(static fn (mixed $quantity): int => (int) $quantity)->sortKeys()->all();
        $units = OtoParcelUnit::where('provider_fulfillment_id', $shipment->id)->get();
        $ours = $units->mapWithKeys(static fn (OtoParcelUnit $unit): array => [OtoOrderBody::skuOf($unit, $units) => $unit->quantity])->sortKeys()->all();

        return strtoupper((string) $seen->text('currency')) === $shipment->currency
            && abs((float) $seen->text('amount') - (float) $shipment->total_amount) < 0.0005
            && $theirs === $ours;
    }

    /** What the order at OTO shows that we did not know yet. */
    private function learn(ProviderFulfillment $shipment, OtoParcel $parcel, OtoAnswer $seen): void
    {
        $number = $seen->text('shipmentId');
        $isCancelled = strtolower((string) $seen->text('status')) === 'shipmentcanceled';
        $parcel->update([
            'order_state' => in_array($parcel->order_state, [OtoParcel::NONE, OtoParcel::ASKED], true) ? OtoParcel::MADE : $parcel->order_state,
            'oto_id' => $parcel->oto_id ?? $seen->text('id'),
            'shipment_number' => $number ?? $parcel->shipment_number,
            'shipment_state' => match (true) {
                $isCancelled => OtoParcel::CANCELLED,
                $number !== null => OtoParcel::MADE,
                default => $parcel->shipment_state,
            },
            'facts_read_at' => now(),
        ]);
        if ($number !== null && !$isCancelled) {
            $this->tracker->learnTracking($shipment->id, $number, self::webAddress($seen->text('trackingURL')));
        }
    }

    private function accepted(OtoParcel $parcel): SubmissionResult
    {
        return SubmissionResult::accepted(
            providerReference: $parcel->order_number,
            providerInternalId: $parcel->oto_id,
            trackingNumber: $parcel->shipment_number,
            providerCost: $parcel->carrier_price,
        );
    }

    private function cancelled(OtoParcel $parcel, string $orderState): CancellationResult
    {
        $parcel->update(['order_state' => $orderState, 'shipment_state' => OtoParcel::CANCELLED]);

        return CancellationResult::requested();
    }

    /** Nothing was made there: now and for good, or only now. */
    private function notDone(OtoAnswer $answer): SubmissionResult
    {
        return in_array($answer->kind, [OtoAnswer::REFUSED, OtoAnswer::NEEDS_PLAN], true)
            ? SubmissionResult::rejected($answer->code ?? 'oto_refused', $answer->message ?? '')
            : SubmissionResult::retryable($answer->code ?? 'oto_' . $answer->kind, $answer->message ?? '');
    }

    /** A price that lapsed is asked anew before anything is bought. The same or less is taken; more waits for somebody of the shop. */
    private function priceHolds(ProviderFulfillment $shipment, OtoParcel $parcel, ProviderConfig $account): ?SubmissionResult
    {
        if ($parcel->price_to_review !== null) {
            return SubmissionResult::rejected('oto_price_changed', translate('oto_price_went_up_before_sending'));
        }
        if ($parcel->price_valid_until?->isFuture() === true) {
            return null;
        }
        $pickup = OtoPickupPlace::where('oto_account_id', $parcel->oto_account_id)->where('code', $parcel->pickup_location_code)->first();
        $quote = $this->rates->quote(account: $account, parcel: [
            'origin_city' => $pickup?->city_word, 'origin_country' => $parcel->origin_country, 'pickup_code' => $parcel->pickup_location_code, 'destination_city' => $parcel->destination_city_word,
            'destination_country' => $parcel->destination_country, 'weight_kg' => $parcel->weight_kg, 'length_cm' => $parcel->length_cm, 'width_cm' => $parcel->width_cm, 'height_cm' => $parcel->height_cm,
            'boxes' => $parcel->boxes, 'cash' => (float) $shipment->cod_amount, 'currency' => $shipment->currency,
        ], orderId: $parcel->order_id, anew: true);
        $offer = $quote === null ? null : OtoRates::offersOf($quote)->first(static fn (OtoOffer $offer): bool => $offer->optionId === $parcel->delivery_option_id && $offer->contract === $parcel->contract);
        if ($offer === null || $offer->currency !== $parcel->price_currency) {
            return $quote === null
                ? SubmissionResult::retryable('oto_gives_no_price', translate('oto_gives_no_price'))
                : SubmissionResult::rejected('oto_offer_is_gone', translate('oto_this_offer_is_gone'));
        }
        if ($offer->price > $parcel->carrier_price) {
            $parcel->update(['price_to_review' => $offer->price]);

            return SubmissionResult::rejected('oto_price_changed', translate('oto_price_went_up_before_sending'));
        }
        $parcel->update($offer->asColumns() + ['priced_at' => now(), 'price_valid_until' => $quote->valid_until]);

        return null;
    }

    private static function webAddress(?string $address): ?string
    {
        return $address !== null && preg_match('#^https://[^\s@/]+(/|$)#i', $address) === 1 ? mb_substr($address, 0, 500) : null;
    }
}

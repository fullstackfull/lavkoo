<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\DirectParcel;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Support\SoapBody;

/**
 * Books one parcel at Aramex, once.
 *
 * The contract has no search by a reference of ours, so the way to find a shipment whose answer was lost is to know its number before it is made: a number is
 * reserved first, written down here, and the shipment is made under it (`ReserveShipmentNumberRange`, then `Shipment.Number`). Then what follows a lost
 * answer is a question by that number and never a second shipment. An account that cannot reserve numbers gets its number with the answer, and there a lost
 * answer waits for a person.
 */
class AramexBooking
{
    public function __construct(
        private readonly AramexClient $client,
        private readonly AramexShipment $shipment,
        private readonly AramexRates $rates,
    ) {
    }

    public function send(DirectParcel $parcel, AramexAccount $account): SubmissionResult
    {
        if ($parcel->booking_state === DirectParcel::MADE) {
            return $this->accepted($parcel);
        }
        if ($parcel->booking_state === DirectParcel::ASKED) {
            // Here only after somebody of the shop looked at Aramex and said that nothing was made. It is looked for once more all the same.
            $seen = $this->lookForIt($parcel, $account);
            if ($seen->isAccepted() || $seen->outcome === SubmissionResult::REJECTED || !$parcel->step('booking_state', DirectParcel::ASKED, DirectParcel::NONE)) {
                return $seen;
            }
        }

        return $this->priceHolds($parcel, $account) ?? $this->reserve($parcel, $account) ?? $this->ask($parcel, $account);
    }

    /** What became of a request whose answer was lost. It makes nothing. */
    public function lookForIt(DirectParcel $parcel, AramexAccount $account): SubmissionResult
    {
        if ($parcel->booking_state === DirectParcel::MADE) {
            return $this->accepted($parcel);
        }
        if ($parcel->waybill_number === null) {
            return SubmissionResult::ambiguous('aramex_has_no_search', translate('aramex_cannot_be_asked_without_a_number'));
        }

        $seen = $this->client->ask($account, AramexOperation::Track, self::trackingOf($parcel->waybill_number), $parcel->reference, $parcel->provider_fulfillment_id);
        $found = self::resultsOf($seen, $parcel->waybill_number);
        if ($found !== []) {
            $named = collect($found)->flatMap(static fn (array $one): array => [$one['ShipmentReference1'] ?? null, $one['ShipperReference1'] ?? null])->filter()->unique();
            if ($named->isNotEmpty() && !$named->contains($parcel->reference)) {
                return SubmissionResult::rejected('aramex_number_is_taken', translate('direct_this_number_belongs_to_another'));
            }

            return $this->made($parcel, $parcel->waybill_number);
        }

        // A shipment nobody has touched yet may show no step at all. A label printed for its number shows that it stands.
        $label = $account->lets(CarrierOperation::ReadLabel) && $account->term('label_report_id') !== null ? $this->label($parcel, $account) : null;

        return $label !== null && $label->ok() && $label->text('ShipmentNumber') === $parcel->waybill_number
            ? $this->made($parcel, $parcel->waybill_number)
            : SubmissionResult::ambiguous('aramex_not_proved', translate('direct_waits_for_the_booking_to_be_confirmed'));
    }

    /** The paper of a shipment that stands. It is asked for by its number, so however often it is printed there is one shipment. */
    public function label(DirectParcel $parcel, AramexAccount $account): AramexAnswer
    {
        return $this->client->ask($account, AramexOperation::PrintLabel, [
            'ShipmentNumber' => $parcel->waybill_number,
            'ProductGroup' => $parcel->service,
            'OriginEntity' => $parcel->account_entity,
            'LabelInfo' => ['ReportID' => (int) $account->term('label_report_id'), 'ReportType' => $account->term('label_report_type')],
        ], $parcel->reference, $parcel->provider_fulfillment_id);
    }

    /** @return array<string, mixed> */
    public static function trackingOf(string $number): array
    {
        return ['Shipments' => ['string' => $number], 'GetLastTrackingUpdateOnly' => false, 'GetUpdateTimeZone' => true, 'GetReferenceNumber' => true];
    }

    /** What Aramex tells of this number and of no other. @return list<array<string, mixed>> */
    public static function resultsOf(AramexAnswer $answer, string $number): array
    {
        // `TrackingResults` is a list of pairs, a number and its steps; the name of the pair is made by their tools and is not read here.
        $pairs = $answer->ok() ? SoapBody::listed(collect((array) data_get($answer->data, 'TrackingResults'))->first()) : [];
        $mine = collect($pairs)->first(static fn (mixed $pair): bool => is_array($pair) && (string) ($pair['Key'] ?? '') === $number);

        return array_values(array_filter(SoapBody::listed(data_get($mine, 'Value.TrackingResult')), is_array(...)));
    }

    /** A number of our own for this parcel. Reserving one makes no shipment, so after a lost answer another one is asked for and the first stays unused. */
    private function reserve(DirectParcel $parcel, AramexAccount $account): ?SubmissionResult
    {
        if ($account->numberWay() !== AramexAccount::NUMBER_FIRST || $parcel->waybill_number !== null) {
            return null;
        }
        if (!$parcel->step('number_state', DirectParcel::NONE, DirectParcel::ASKED) && $parcel->number_state !== DirectParcel::ASKED) {
            return SubmissionResult::ambiguous('aramex_asked_already', translate('direct_this_was_asked_already'));
        }
        $answer = $this->client->ask($account, AramexOperation::ReserveNumber, ['Entity' => $account->entity(), 'ProductGroup' => $parcel->service, 'Count' => 1], $parcel->reference, $parcel->provider_fulfillment_id);
        $number = $answer->text('FromWaybill');
        if (!$answer->ok() || $number === null || $number !== $answer->text('ToWaybill')) {
            return $answer->kind === AramexAnswer::REFUSED
                ? SubmissionResult::rejected($answer->code ?? 'aramex_refused', $answer->message ?? translate('aramex_gives_no_number'))
                : SubmissionResult::retryable('aramex_gives_no_number', $answer->message ?? translate('aramex_gives_no_number'));
        }
        // Two workers could each hold a number here; only the one that writes first goes on with it, and both then read the same.
        DirectParcel::whereKey($parcel->id)->whereNull('waybill_number')->update(['waybill_number' => $number, 'number_state' => DirectParcel::MADE]);
        $parcel->refresh();

        return null;
    }

    private function ask(DirectParcel $parcel, AramexAccount $account): SubmissionResult
    {
        $body = $this->shipment->of($account, $parcel);
        if (!$parcel->step('booking_state', DirectParcel::NONE, DirectParcel::ASKED)) {
            return SubmissionResult::ambiguous('aramex_asked_already', translate('direct_this_was_asked_already'));
        }
        $answer = $this->client->ask($account, AramexOperation::CreateShipment, ['Shipments' => ['Shipment' => $body]], $parcel->reference, $parcel->provider_fulfillment_id);
        $made = $answer->listed('Shipments.ProcessedShipment')[0] ?? null;
        $number = is_array($made) && ($made['HasErrors'] ?? '') !== 'true' && is_scalar($made['ID'] ?? null) ? trim((string) $made['ID']) : '';
        if ($number !== '') {
            // The answer names the reference it was asked with. One that names another is not about this parcel.
            return in_array($made['Reference1'] ?? null, [null, '', $parcel->reference], true)
                ? $this->made($parcel, $number, $made)
                : SubmissionResult::ambiguous('aramex_answered_for_another', translate('direct_waits_for_the_booking_to_be_confirmed'));
        }
        if ($answer->isUnknown() || $answer->ok()) {
            return SubmissionResult::ambiguous('aramex_no_answer', $answer->message ?? translate('direct_waits_for_the_booking_to_be_confirmed'));
        }

        $parcel->step('booking_state', DirectParcel::ASKED, DirectParcel::NONE);

        return $answer->kind === AramexAnswer::REFUSED
            ? SubmissionResult::rejected($answer->code ?? 'aramex_refused', $answer->message ?? translate('direct_carrier_refused'))
            : SubmissionResult::retryable('aramex_' . $answer->kind, $answer->message ?? translate('direct_carrier_does_not_answer'));
    }

    /** @param array<string, mixed> $shown what the answer shows of the shipment */
    private function made(DirectParcel $parcel, string $number, array $shown = []): SubmissionResult
    {
        $charged = data_get($shown, 'ShipmentDetails.ChargeableWeight.Value');
        $parcel->update([
            'booking_state' => DirectParcel::MADE, 'number_state' => DirectParcel::MADE, 'waybill_number' => $number,
            'charged_kg' => is_numeric($charged) && (float) $charged > 0 ? (float) $charged : $parcel->charged_kg,
        ]);

        return $this->accepted($parcel);
    }

    /**
     * The shipment is known by our own reference, which Aramex keeps as `Reference1`, and its waybill is its number of tracking: the engine lets one reference
     * stand once for a company and a country, and two accounts in one country are each given their numbers from the beginning.
     */
    private function accepted(DirectParcel $parcel): SubmissionResult
    {
        return SubmissionResult::accepted(providerReference: $parcel->reference, trackingNumber: $parcel->waybill_number, providerCost: $parcel->price);
    }

    /** A price asked longer ago than the shop allows is asked anew before anything is bought. Less or the same is taken; more waits for somebody of the shop. */
    private function priceHolds(DirectParcel $parcel, AramexAccount $account): ?SubmissionResult
    {
        if ($parcel->price_to_review !== null) {
            return SubmissionResult::rejected('aramex_price_changed', translate('direct_price_changed'));
        }
        $minutes = max(1, $account->config->int('price_minutes', 30));
        if ($parcel->price === null || $parcel->priced_at?->gt(now()->subMinutes($minutes)) === true) {
            return null;
        }

        $body = $this->shipment->of($account, $parcel);
        $now = $this->rates->of($account, $body['Shipper']['PartyAddress'], $body['Consignee']['PartyAddress'], $body['Details'], $parcel->price_currency, $parcel->reference);
        if ($now === null || $now['price_currency'] !== $parcel->price_currency) {
            return SubmissionResult::retryable('aramex_gives_no_price', translate('direct_carrier_gives_no_price'));
        }
        if ($now['price'] > $parcel->price) {
            $parcel->update(['price_to_review' => $now['price']]);

            return SubmissionResult::rejected('aramex_price_changed', translate('direct_price_changed'));
        }
        $parcel->update($now);

        return null;
    }

    /** Somebody of the shop takes the dearer price that was seen before the parcel left. The customer is not asked for more. */
    public function acceptPrice(DirectParcel $parcel): bool
    {
        return DirectParcel::whereKey($parcel->id)->whereNotNull('price_to_review')->where('booking_state', DirectParcel::NONE)
            ->update(['price' => $parcel->price_to_review, 'price_to_review' => null, 'priced_at' => now()]) === 1;
    }
}

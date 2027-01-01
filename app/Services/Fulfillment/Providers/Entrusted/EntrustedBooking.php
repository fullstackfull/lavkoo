<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ShipmentTracker;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Takes one parcel to a company, once.
 *
 * It is written down as asked before it is asked. So a request whose answer never came is known to be one, and what follows is a question by our own number
 * and never the same request again. "Not there" a minute after a lost request is no proof that it will not appear: the parcel waits for a person then.
 */
class EntrustedBooking
{
    public function __construct(private readonly ShipmentTracker $tracker)
    {
    }

    public function send(CompanyDesk $desk, ProviderFulfillment $shipment, EntrustedParcel $parcel, ProviderConfig $account): SubmissionResult
    {
        if ($parcel->state !== EntrustedParcel::NONE) {
            // Here only after somebody of the shop said that nothing was made there. The company is asked once more before that is believed.
            $seen = $desk->look($parcel, $account);
            if ($seen->isFound()) {
                return $this->accepted($parcel, $seen->facts);
            }
            if (!$seen->isAbsent() || !$parcel->step(EntrustedParcel::ASKED, EntrustedParcel::NONE)) {
                return SubmissionResult::ambiguous('entrusted_not_proved', $seen->message ?? translate('entrusted_waits_for_the_company'));
            }
        }

        $body = $desk->bodyOf($shipment, $parcel, Order::findOrFail($shipment->order_id), $account);
        if (!$parcel->step(EntrustedParcel::NONE, EntrustedParcel::ASKED)) {
            return SubmissionResult::ambiguous('entrusted_asked_already', translate('entrusted_waits_for_the_company'));
        }
        try {
            $answer = $desk->book($shipment, $body, $account);
        } catch (ProviderUnavailableException $nothingWasSent) {
            $parcel->step(EntrustedParcel::ASKED, EntrustedParcel::NONE);
            throw $nothingWasSent;
        }

        if ($answer->ok()) {
            $facts = $desk->bookedAs($answer);

            return $facts === null
                ? SubmissionResult::ambiguous('entrusted_named_nothing', translate('entrusted_waits_for_the_company'))
                : $this->accepted($parcel, $facts);
        }
        if ($desk->saysItIsThereAlready($answer)) {
            return $this->lookForIt($desk, $parcel, $account);
        }
        if ($answer->isUnknown()) {
            return SubmissionResult::ambiguous('entrusted_no_answer', $answer->message ?? translate('entrusted_waits_for_the_company'));
        }
        $parcel->step(EntrustedParcel::ASKED, EntrustedParcel::NONE);

        return $answer->kind === CompanyAnswer::REFUSED
            ? SubmissionResult::rejected($answer->code ?? 'entrusted_refused', (string) $answer->message)
            : SubmissionResult::retryable('entrusted_' . $answer->kind, (string) $answer->message);
    }

    /** What became of a request whose answer was lost. It asks for nothing to be made. */
    public function lookForIt(CompanyDesk $desk, EntrustedParcel $parcel, ProviderConfig $account): SubmissionResult
    {
        $seen = $desk->look($parcel, $account);

        return $seen->isFound()
            ? $this->accepted($parcel, $seen->facts)
            : SubmissionResult::ambiguous('entrusted_not_proved', $seen->message ?? translate('entrusted_waits_for_the_company'));
    }

    public function cancel(CompanyDesk $desk, EntrustedParcel $parcel, ProviderConfig $account): CancellationResult
    {
        $reason = $desk->cannotCancel($parcel);
        if ($reason !== null) {
            return CancellationResult::unsupported(translate($reason));
        }
        $answer = $desk->cancel($parcel, $account);

        return match ($answer->kind) {
            CompanyAnswer::DONE => CancellationResult::requested(),
            CompanyAnswer::REFUSED => CancellationResult::refused((string) $answer->message),
            default => CancellationResult::failed($answer->message ?? $answer->kind),
        };
    }

    public function status(CompanyDesk $desk, EntrustedParcel $parcel, ProviderConfig $account): ?StatusSnapshot
    {
        $asked = now();
        $seen = $desk->look($parcel, $account);
        if (!$seen->isFound() || $seen->facts->word === null) {
            return null;
        }
        $this->learn($parcel, $seen->facts);

        return new StatusSnapshot(providerStatus: $seen->facts->word, observedAt: $asked);
    }

    /** What the company shows that was not known yet: a waybill that an order to its warehouse led to is tied to the parcel here and followed. */
    public function learn(EntrustedParcel $parcel, ParcelFacts $facts): void
    {
        $parcel->update(array_filter([
            'remote_id' => $parcel->remote_id ?? $facts->remoteId,
            'carrier_name' => $facts->carrierName === null ? null : mb_substr($facts->carrierName, 0, 120),
            'carrier_fee' => $facts->fee,
            'status_word' => $facts->word === null ? null : PiiRedactor::scrubToFit($facts->word, 160),
            'status_read_at' => $facts->word === null ? null : now(),
        ], static fn (mixed $value): bool => $value !== null) + ['state' => EntrustedParcel::MADE]);
        if ($facts->trackingNumber !== null) {
            $this->tracker->learnTracking($parcel->provider_fulfillment_id, $facts->trackingNumber, self::webAddress($facts->trackingUrl));
        }
    }

    private function accepted(EntrustedParcel $parcel, ParcelFacts $facts): SubmissionResult
    {
        $this->learn($parcel, $facts);

        return SubmissionResult::accepted(
            providerReference: $parcel->our_number,
            providerInternalId: $parcel->remote_id,
            trackingNumber: $facts->trackingNumber,
            trackingUrl: self::webAddress($facts->trackingUrl),
            providerCost: $facts->fee,
        );
    }

    private static function webAddress(?string $address): ?string
    {
        return $address !== null && preg_match('#^https://[^\s@/]+(/|$)#i', $address) === 1 ? mb_substr($address, 0, 500) : null;
    }
}

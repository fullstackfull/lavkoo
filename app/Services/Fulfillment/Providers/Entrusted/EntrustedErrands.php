<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\EntrustedErrand;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentStateMachine;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Sends a company back to the door of a customer: for goods, for an exchange, or for cash.
 *
 * {@see StepsOfAParcel} decides whether that may be asked and writes it down first, once. Here the company is asked, and an errand whose answer was lost is
 * looked for and not asked again. What comes back changes no stock and gives no money back: both wait for somebody who has the goods in hand.
 */
class EntrustedErrands
{
    private const OPERATIONS = [
        StepOfAParcel::BringBack->value => CarrierOperation::BookReturn, StepOfAParcel::Exchange->value => CarrierOperation::BookExchange, StepOfAParcel::CollectCash->value => CarrierOperation::BookParcel,
    ];

    public function __construct(
        private readonly EntrustedCompanies $companies,
        private readonly StepsOfAParcel $steps,
        private readonly FulfillmentStateMachine $machine,
    ) {
    }

    /** @return list<string> */
    public function reasonsFor(ProviderFulfillment $shipment, StepOfAParcel $kind): array
    {
        return $this->deskOf($this->accountOf(self::parcelOf($shipment->id)))->reasons($kind);
    }

    /** @throws EntrustedRefusal */
    public function mustBeAbleToTake(ProviderFulfillment $shipment, StepOfAParcel $kind): void
    {
        $parcel = self::parcelOf($shipment->id);
        $account = $this->accountOf($parcel);
        $desk = $this->deskOf($account);
        if (!in_array($kind, $desk->errands(), true)) {
            throw EntrustedRefusal::because('entrusted_company_has_no_such_errand');
        }
        $this->companies->mustBeOpen($account, self::OPERATIONS[$kind->value]);
        $refusal = $desk->cannotRun($kind, $parcel);
        if ($refusal !== null) {
            throw EntrustedRefusal::because($refusal);
        }
    }

    public function take(ProviderFulfillment $shipment, CarrierParcelStep $step): DeskAnswer
    {
        $parcel = self::parcelOf($shipment->id);
        $account = $this->accountOf($parcel);
        $desk = $this->deskOf($account);
        $errand = EntrustedErrand::create([
            'carrier_parcel_step_id' => $step->id, 'carrier_account_id' => $parcel->carrier_account_id, 'provider_fulfillment_id' => $shipment->id, 'our_number' => $parcel->our_number . '-E' . $step->id,
        ]);
        try {
            $answer = $desk->run($errand, $parcel, Order::findOrFail($step->order_id), $account);
        } catch (ProviderUnavailableException $nothingWasSent) {
            return DeskAnswer::refused($nothingWasSent->getMessage());
        }
        if ($answer->ok()) {
            $this->learn($errand, $desk->ranAs($answer), $desk);

            return self::doneAs($errand);
        }

        return $answer->isUnknown() ? DeskAnswer::unknown($answer->message ?? translate('entrusted_waits_for_the_company')) : DeskAnswer::refused($answer->message);
    }

    /** Asks the company where an errand stands, or whether one whose answer was lost is there. */
    public function refresh(EntrustedErrand $errand): void
    {
        $account = $this->accountOf(self::parcelOf($errand->provider_fulfillment_id));
        if ($errand->isRefused() || !$this->companies->isOpen($account, CarrierOperation::Track)) {
            return;
        }
        if ($errand->remote_id === null && $errand->step->external_key !== null) {
            // A person found it in the company's panel and wrote its number with the step.
            $errand->update(['remote_id' => $errand->step->external_key]);
        }
        $desk = $this->deskOf($account);
        $seen = $desk->lookForErrand($errand, $account);
        if (!$seen->isFound()) {
            return;
        }
        $this->learn($errand, $seen->facts, $desk);
        $errand->step->settled_at === null && $this->steps->learned($errand->step, self::doneAs($errand));
        if ($errand->status === FulfillmentStatus::Cancelled) {
            $this->steps->calledOff($errand->step, (string) $errand->status_word);
        }
        $errand->unsetRelation('step');
    }

    private static function parcelOf(int $fulfillmentId): EntrustedParcel
    {
        return EntrustedParcel::ofShipment($fulfillmentId) ?? throw EntrustedRefusal::because('entrusted_parcel_was_not_planned');
    }

    private function accountOf(EntrustedParcel $parcel): ProviderConfig
    {
        return $this->companies->accountOrRefuse($parcel->carrier_account_id, $parcel->service);
    }

    private function deskOf(ProviderConfig $account): CompanyDesk&RunsErrands
    {
        $desk = $this->companies->desk($account);

        return $desk instanceof RunsErrands ? $desk : throw EntrustedRefusal::because('entrusted_company_has_no_such_errand');
    }

    /** By the number that stands on its waybill, which is the one a statement names it by. */
    private static function doneAs(EntrustedErrand $errand): DeskAnswer
    {
        return DeskAnswer::done($errand->tracking_number ?? $errand->remote_id);
    }

    private function learn(EntrustedErrand $errand, ParcelFacts $facts, RunsErrands $desk): void
    {
        $status = $facts->word === null ? null : $desk->statusOfErrand($errand, $facts->word);
        $moves = $status !== null && ($errand->status === null || $this->machine->decide($errand->status, $status, $errand->status_read_at, now()) === FulfillmentStateMachine::APPLY);
        $errand->update(array_filter([
            'remote_id' => $errand->remote_id ?? $facts->remoteId,
            'tracking_number' => $errand->tracking_number ?? $facts->trackingNumber,
            'status_word' => $facts->word === null ? null : mb_substr($facts->word, 0, 160),
            'status' => $moves ? $status : null,
            'status_read_at' => $facts->word === null ? null : now(),
        ], static fn (mixed $value): bool => $value !== null));
    }
}

<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\ProvidesShippingLabel;
use App\Services\Fulfillment\Contracts\ReconcilesSubmissions;
use App\Services\Fulfillment\Contracts\ServesOneAccount;
use App\Services\Fulfillment\Contracts\TakesStepsOfAParcel;
use App\Services\Fulfillment\Depots\DeskAnswer;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Data\ReadinessReport;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Oto\OtoOrderBody;
use App\Services\Fulfillment\Providers\Oto\OtoOrderGuard;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\RequestFingerprint;
use App\Services\Fulfillment\Support\SoapBody;

/** Aramex as one of the carriers of this shop, on an account of its own and with no platform between. It speaks for one account at a time. */
class AramexAdapter implements ProvidesShippingLabel, ProviderAdapter, ReconcilesSubmissions, ServesOneAccount, TakesStepsOfAParcel
{
    /** What the engine asks a carrier about, and the operation of the account that answers it. */
    private const ABILITIES = [
        'dispatch' => CarrierOperation::BookParcel, 'places' => CarrierOperation::ReadPlaces, 'pricing' => CarrierOperation::ReadPrices, 'booking' => CarrierOperation::BookParcel,
        'printing' => CarrierOperation::ReadLabel, 'pickup' => CarrierOperation::AskPickup, 'tracking' => CarrierOperation::Track, 'returning' => CarrierOperation::BookReturn,
    ];

    private ?ProviderAccount $account = null;

    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly AramexClient $client,
        private readonly AramexBooking $booking,
        private readonly AramexShipment $shipment,
        private readonly AramexTracking $tracking,
        private readonly OtoOrderGuard $guard,
        private readonly AramexReturns $returns,
        private readonly AramexPickups $pickups,
    ) {
    }

    /** Everything is shut: nothing is sent, nothing is asked, and no road is open. @return array<string, mixed> */
    public static function defaultSettings(): array
    {
        return [
            'environment' => AramexAccount::TEST, 'dispatch_enabled' => false, 'auto_dispatch' => false, 'dry_run' => true, 'cod_supported' => false, 'cod_verified' => false,
            'pickup_places' => [], 'status_map' => [], 'number_way' => AramexAccount::NUMBER_FIRST,
        ];
    }

    public function forAccount(ProviderAccount $account): ProviderAdapter
    {
        $bound = clone $this;
        $bound->account = $account;

        return $bound;
    }

    public function code(): ProviderIdentity
    {
        return AramexAccount::identity();
    }

    public function readiness(): ReadinessReport
    {
        $account = $this->account();
        $missing = DirectSchema::ready() ? $account->missing() : ['migrations'];
        $state = static fn (bool $isOpen): string => match (true) {
            $missing !== [] => CapabilityState::NEEDS_CONFIGURATION,
            $isOpen => CapabilityState::ENABLED,
            default => CapabilityState::READY_DISABLED,
        };
        $capabilities = [];
        foreach (self::ABILITIES as $ability => $operation) {
            $capabilities[$ability] = new CapabilityState(key: $ability, state: $state($account->modeOf($operation) !== OperationMode::Closed));
        }
        // No operation of the contract does these.
        foreach (['cancel_shipment', 'notices', 'statements'] as $absent) {
            $capabilities[$absent] = new CapabilityState(key: $absent, state: CapabilityState::UNDOCUMENTED);
        }

        return new ReadinessReport(configured: $missing === [], missing: $missing, capabilities: $capabilities);
    }

    /** Asks for the states of the country the account is of: a list, with no person and no parcel in it. */
    public function testConnection(): ConnectionTestResult
    {
        $account = $this->account();
        try {
            $answer = $this->client->ask($account, AramexOperation::States, ['CountryCode' => $account->country()]);
        } catch (ProviderUnavailableException $refusal) {
            return new ConnectionTestResult(ok: false, message: $refusal->getMessage());
        }

        return new ConnectionTestResult(ok: $answer->ok(), message: $answer->ok() ? translate('direct_account_answers') : ($answer->message ?? translate('direct_carrier_does_not_answer')));
    }

    /** Judged from what is kept here, since it is asked under a lock: nothing is sent by it. */
    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        $account = $this->account();
        $parcel = self::parcelOf($fulfillment);
        $order = Order::find($fulfillment->order_id);
        $cash = (float) $fulfillment->cod_amount;
        if ($parcel === null || $order === null || $parcel->account_id !== $account->config->accountId) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('direct_this_parcel_was_not_planned'));
        }
        $missing = $account->missingForAShipment(withCash: $cash > 0, isMeasured: $parcel->length_cm !== null);
        if ($missing !== []) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, implode(', ', $missing));
        }
        // The account was asked for a price and the parcel written for it as it stood then. One that was given another entity since is another sender.
        if ([$parcel->environment, $parcel->account_entity, $parcel->account_country] !== [$account->environment(), $account->entity(), $account->country()]) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('direct_account_changed_meanwhile'));
        }
        $road = $account->road($parcel->origin_country, $parcel->destination_country);
        if (!$road->isOpen) {
            return PreflightResult::hold(HoldReason::ROUTE_UNSUPPORTED, translate('direct_this_road_is_closed'));
        }
        try {
            $account->mustTakeBookings();
            $account->mustBeInRole(CarrierRole::ofDelivery($parcel->origin_country, $parcel->destination_country));
        } catch (DirectRefusal $refusal) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, $refusal->getMessage());
        }
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate(str_replace('oto_refuses_', 'direct_refuses_', $refusal)));
        }
        if ($cash > 0 && (!$account->isInRole(CarrierRole::CashAtTheDoor) || !$road->takesCash || $parcel->origin_country !== $parcel->destination_country)) {
            return PreflightResult::hold(HoldReason::MANUAL, translate('direct_cash_is_closed'));
        }
        if ($account->place($parcel->place_code) === null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate('direct_this_place_is_not_used'));
        }

        $address = OtoOrderBody::addressOf($order);
        if (AddressSnapshot::streetLine($address) === '' || AddressSnapshot::plain($address, 'contact_person_name') === '') {
            return PreflightResult::hold(HoldReason::ADDRESS_INCOMPLETE);
        }
        $now = DestinationCountry::deliveryOf($order->id);
        if ($now !== null && $now !== $parcel->destination_country) {
            return PreflightResult::hold(HoldReason::ADDRESS_INCOMPLETE, translate('direct_order_changed_meanwhile'));
        }

        return OtoOrderBody::mobileOf($order, $parcel->destination_country) === null ? PreflightResult::hold(HoldReason::PHONE_INVALID) : PreflightResult::passed();
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        $parcel = self::parcelOf($fulfillment);
        if ($parcel === null) {
            return SubmissionResult::rejected('aramex_parcel_missing', translate('direct_this_parcel_was_not_planned'));
        }
        if ($dryRun) {
            $body = $this->shipment->of($this->account(), $parcel);

            return SubmissionResult::dryRun(['payload_hash' => RequestFingerprint::of($body), 'payload_preview' => SoapBody::forLog($body)]);
        }

        return $this->booking->send($parcel, $this->account());
    }

    public function reconcileSubmission(ProviderFulfillment $fulfillment): SubmissionResult
    {
        $parcel = self::parcelOf($fulfillment);

        return $parcel === null
            ? SubmissionResult::ambiguous('aramex_parcel_missing', translate('direct_this_parcel_was_not_planned'))
            : $this->booking->lookForIt($parcel, $this->account());
    }

    /** What is shut on the account is arranged at Aramex and written down by hand. A visit is asked for here where the place says its hours. */
    public function stepsItTakes(): array
    {
        $account = $this->account();
        $hasHours = collect((array) $account->config->get('pickup_places'))->contains(static fn (mixed $place): bool => is_array($place) && AramexPickups::hoursOf($account->place((string) ($place['code'] ?? ''))) !== null);

        return [
            ...($hasHours && $account->lets(CarrierOperation::AskPickup) ? [StepOfAParcel::Pickup] : []),
            ...($account->lets(CarrierOperation::BookReturn) ? [StepOfAParcel::BringBack] : []),
        ];
    }

    public function take(ProviderFulfillment $parcel, CarrierParcelStep $step): DeskAnswer
    {
        return match ($step->kind) {
            StepOfAParcel::Pickup => $this->pickups->take($this->account(), $parcel, $step),
            StepOfAParcel::BringBack => $this->returns->take($this->account(), $parcel, $step),
            default => DeskAnswer::refused(translate('this_company_takes_this_step_on_its_own_page')),
        };
    }

    /** The contract has no operation that cancels a shipment. Calling off the visit of the courier is another thing ({@see AramexPickups::callOff()}). */
    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        return CancellationResult::unsupported(translate('aramex_cancels_no_shipment_by_request'));
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        $parcel = self::parcelOf($fulfillment);
        $word = $parcel === null ? null : $this->tracking->read($parcel, $this->account());

        return $word === null ? null : new StatusSnapshot(providerStatus: $word, observedAt: $parcel->status_at);
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        return AramexTracking::map($this->account(), $providerStatus);
    }

    /** The paper of a parcel that is booked. Printing it again makes nothing, and its address is not kept: it opens a customer's name and door. */
    public function labelUrl(ProviderFulfillment $fulfillment): ?string
    {
        $parcel = self::parcelOf($fulfillment);
        $account = $this->account();
        if ($parcel?->booking_state !== DirectParcel::MADE || $account->term('label_report_id') === null || !$account->lets(CarrierOperation::ReadLabel)) {
            return null;
        }
        $answer = $this->booking->label($parcel, $account);
        $address = $answer->ok() ? (string) $answer->text('ShipmentLabel.LabelURL') : '';
        $parts = parse_url($address) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $isTheirs = str_ends_with('.' . $host, '.aramex.net') || str_ends_with('.' . $host, '.aramex.com');

        return ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && $isTheirs ? $address : null;
    }

    private static function parcelOf(ProviderFulfillment $fulfillment): ?DirectParcel
    {
        return DirectSchema::ready() ? DirectParcel::where('provider_fulfillment_id', $fulfillment->id)->first() : null;
    }

    private function account(): AramexAccount
    {
        $manager = $this->account === null ? $this->connections : $this->connections->forAccount($this->account);

        return new AramexAccount($manager->config(AramexAccount::identity()));
    }
}

<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\ProviderFulfillment;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\ProvidesShippingLabel;
use App\Services\Fulfillment\Contracts\ReconcilesSubmissions;
use App\Services\Fulfillment\Contracts\ServesOneAccount;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Data\ReadinessReport;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RequestFingerprint;
use App\Services\Fulfillment\Support\SecretRedactor;

/** OTO as one of the carriers of this shop: a platform that hands a parcel to the delivery company chosen for it. It speaks for one account at a time. */
class OtoAdapter implements ProvidesShippingLabel, ProviderAdapter, ReconcilesSubmissions, ServesOneAccount
{
    private const HOST = 'tryoto.com';

    private ?ProviderAccount $account = null;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoAccountCheck $check,
        private readonly OtoBooking $booking,
        private readonly OtoOrderBody $body,
        private readonly UnitsOfAnOrder $units,
        private readonly OtoOrderGuard $guard,
        private readonly OtoClient $client,
    ) {
    }

    public function forAccount(ProviderAccount $account): ProviderAdapter
    {
        $bound = clone $this;
        $bound->account = $account;

        return $bound;
    }

    public function code(): ProviderIdentity
    {
        return OtoAccounts::identity();
    }

    public function readiness(): ReadinessReport
    {
        $config = $this->account?->id === null ? null : $this->accounts->account($this->account->id);
        $missing = match (true) {
            $config === null => ['account'],
            !$config->hasSecret(OtoAccounts::REFRESH_TOKEN) => [OtoAccounts::REFRESH_TOKEN],
            default => [],
        };
        $capabilities = [];
        foreach (OtoSwitch::cases() as $switch) {
            $capabilities[$switch->value] = new CapabilityState(key: $switch->value, state: match (true) {
                $missing !== [] => CapabilityState::NEEDS_CONFIGURATION,
                $this->accounts->isOpen($config, $switch) => CapabilityState::ENABLED,
                default => CapabilityState::READY_DISABLED,
            });
        }
        $sends = $capabilities[OtoSwitch::Ordering->value]->isUsable() && $capabilities[OtoSwitch::Booking->value]->isUsable();
        $capabilities['dispatch'] = new CapabilityState(key: 'dispatch', state: match (true) {
            $missing !== [] => CapabilityState::NEEDS_CONFIGURATION,
            $sends => CapabilityState::ENABLED,
            default => CapabilityState::READY_DISABLED,
        });

        return new ReadinessReport(configured: $missing === [], missing: $missing, capabilities: $capabilities);
    }

    public function testConnection(): ConnectionTestResult
    {
        return $this->check->check($this->config());
    }

    /** Judged from what is kept here, since it is asked under a lock: nothing is sent to OTO by it. */
    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        $account = $this->config();
        $parcel = self::parcelOf($fulfillment);
        $order = Order::find($fulfillment->order_id);
        if ($parcel === null || $order === null || $parcel->oto_account_id !== $account->accountId) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('oto_this_parcel_was_not_planned'));
        }
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate($refusal));
        }
        if ($parcel->crossesABorder() && (float) $fulfillment->cod_amount > 0) {
            return PreflightResult::hold(HoldReason::MANUAL, translate('oto_no_cash_across_a_border'));
        }
        $address = OtoOrderBody::addressOf($order);
        if (AddressSnapshot::streetLine($address) === '' || AddressSnapshot::plain($address, 'contact_person_name') === '') {
            return PreflightResult::hold(HoldReason::ADDRESS_INCOMPLETE);
        }
        if (DestinationCountry::deliveryOf($order->id) !== null && DestinationCountry::deliveryOf($order->id) !== $parcel->destination_country) {
            return PreflightResult::hold(HoldReason::ADDRESS_INCOMPLETE, translate('oto_order_changed_meanwhile'));
        }

        return OtoOrderBody::mobileOf($order, $parcel->destination_country) === null ? PreflightResult::hold(HoldReason::PHONE_INVALID) : PreflightResult::passed();
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        $parcel = self::parcelOf($fulfillment);
        $order = Order::find($fulfillment->order_id);
        if ($parcel === null || $order === null) {
            return SubmissionResult::rejected('oto_parcel_missing', translate('oto_this_parcel_was_not_planned'));
        }
        if ($dryRun) {
            $body = $this->body->of($fulfillment, $parcel, $this->units->of($fulfillment), $order);

            return SubmissionResult::dryRun([
                'payload_hash' => RequestFingerprint::of($body),
                'payload_preview' => PiiRedactor::maskContactDetails(SecretRedactor::redact($body)),
            ]);
        }

        return $this->booking->send($fulfillment, $parcel, $this->config());
    }

    public function reconcileSubmission(ProviderFulfillment $fulfillment): SubmissionResult
    {
        $parcel = self::parcelOf($fulfillment);

        return $parcel === null
            ? SubmissionResult::ambiguous('oto_parcel_missing', translate('oto_this_parcel_was_not_planned'))
            : $this->booking->lookForIt($fulfillment, $parcel, $this->config());
    }

    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        $parcel = self::parcelOf($fulfillment);

        return $parcel === null ? CancellationResult::unsupported(translate('oto_this_parcel_was_not_planned')) : $this->booking->cancel($fulfillment, $parcel, $this->config());
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        $parcel = self::parcelOf($fulfillment);

        $account = $this->config();

        return $parcel === null || !$this->accounts->isOpen($account, OtoSwitch::Tracking) ? null : $this->booking->status($fulfillment, $parcel, $account);
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        return OtoStatusMap::map($providerStatus);
    }

    /** The label OTO already holds for this parcel. Asking for it makes no shipment, however often it is printed, and its address is not kept: it carries a key. */
    public function labelUrl(ProviderFulfillment $fulfillment): ?string
    {
        $parcel = self::parcelOf($fulfillment);
        if ($parcel?->shipment_state !== OtoParcel::MADE) {
            return null;
        }
        $answer = $this->client->ask($this->config()->account(), OtoOperation::Label, below: $parcel->order_number, fulfillmentId: $fulfillment->id);
        $address = $answer->ok() ? (string) $answer->text('printAWBURL') : '';
        $parts = parse_url($address) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));

        return ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && ($host === self::HOST || str_ends_with($host, '.' . self::HOST)) ? $address : null;
    }

    private static function parcelOf(ProviderFulfillment $fulfillment): ?OtoParcel
    {
        return OtoParcel::where('provider_fulfillment_id', $fulfillment->id)->first();
    }

    private function config(): ProviderConfig
    {
        $config = $this->account?->id === null ? null : $this->accounts->account($this->account->id);

        return $config ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
    }
}

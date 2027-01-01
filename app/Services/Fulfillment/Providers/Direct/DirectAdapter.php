<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\DirectAccount;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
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
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RequestFingerprint;
use App\Services\Fulfillment\Support\SecretRedactor;

/** How the shipping engine speaks to a company directly. What differs between services is the desk; what is the same for every one of them is here. */
abstract class DirectAdapter implements ProviderAdapter, ReconcilesSubmissions, ServesOneAccount
{
    private ?ProviderAccount $account = null;

    public function __construct(
        protected readonly DirectCompanies $companies,
        private readonly DirectBooking $booking,
        private readonly DirectOrderGuard $guard,
        private readonly DirectStockBook $stock,
    ) {
    }

    /** One question that changes nothing and is answered only to somebody who signed in. */
    abstract protected function ask(ProviderConfig $account): CompanyAnswer;

    abstract protected function book(): DirectAccounts;

    public function forAccount(ProviderAccount $account): ProviderAdapter
    {
        $bound = clone $this;
        $bound->account = $account;

        return $bound;
    }

    public function code(): ProviderIdentity
    {
        return $this->book()::identity();
    }

    public function readiness(): ReadinessReport
    {
        $config = $this->account?->id === null ? null : $this->book()->account($this->account->id);
        $missing = $config === null ? ['account'] : array_values(array_filter(
            $this->book()->secretsOf(DirectAccounts::serviceOf($config)),
            static fn (string $key): bool => !$config->hasSecret($key),
        ));
        $stateOf = fn (DirectSwitch $switch): string => match (true) {
            $missing !== [] => CapabilityState::NEEDS_CONFIGURATION,
            $this->book()->isOpen($config, $switch) => CapabilityState::ENABLED,
            default => CapabilityState::READY_DISABLED,
        };
        $capabilities = [];
        foreach (DirectSwitch::cases() as $switch) {
            $capabilities[$switch->value] = new CapabilityState(key: $switch->value, state: $stateOf($switch));
        }
        $capabilities['dispatch'] = new CapabilityState(key: 'dispatch', state: $stateOf(DirectSwitch::Booking));

        return new ReadinessReport(configured: $missing === [], missing: $missing, capabilities: $capabilities);
    }

    public function testConnection(): ConnectionTestResult
    {
        $account = $this->config();
        try {
            $answer = $this->ask($account);
            $result = new ConnectionTestResult(ok: $answer->ok(), message: $answer->ok() ? translate('direct_account_answers') : (string) $answer->message, httpStatus: $answer->status);
        } catch (ProviderUnavailableException $refusal) {
            $result = new ConnectionTestResult(ok: false, message: $refusal->getMessage());
        }
        DirectAccount::whereKey($account->accountId)->update(['checked_at' => now(), 'last_error_message' => $result->ok ? null : mb_substr($result->message, 0, 255)]);

        return $result;
    }

    /** Judged from what is kept here, since it is asked under a lock: nothing is sent by it. */
    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        $account = $this->config();
        $parcel = DirectParcel::ofShipment($fulfillment->id);
        $order = Order::find($fulfillment->order_id);
        if ($parcel === null || $order === null || $parcel->direct_account_id !== $account->accountId) {
            return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('direct_parcel_was_not_planned'));
        }
        $refusal = $this->guard->refusal($order);
        if ($refusal !== null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate($refusal));
        }
        if ($fulfillment->currency !== $account->string('currency')) {
            return PreflightResult::hold(HoldReason::CURRENCY_UNCONVERTIBLE, translate('direct_currency_is_another'));
        }
        $door = DirectAddress::of($order, $account->country);
        if ($door->missing() !== null) {
            return $door->mobile === null ? PreflightResult::hold(HoldReason::PHONE_INVALID) : PreflightResult::hold(HoldReason::ADDRESS_INCOMPLETE, translate($door->missing()));
        }
        $refusal = $this->companies->desk($account)->refusal($fulfillment, $parcel, $order, $account);
        if ($refusal !== null) {
            return PreflightResult::hold(HoldReason::MANUAL, translate($refusal));
        }

        return DirectAccounts::serviceOf($account) === DirectService::Fulfilment && !$this->stock->covers($account, $parcel)
            ? PreflightResult::hold(HoldReason::STOCK_UNAVAILABLE, translate('direct_stock_is_old_or_short'))
            : PreflightResult::passed();
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        $account = $this->config();
        $parcel = DirectParcel::ofShipment($fulfillment->id);
        $order = Order::find($fulfillment->order_id);
        if ($parcel === null || $order === null) {
            return SubmissionResult::rejected('direct_parcel_missing', translate('direct_parcel_was_not_planned'));
        }
        $desk = $this->companies->desk($account);
        if ($dryRun) {
            $body = $desk->bodyOf($fulfillment, $parcel, $order, $account);

            return SubmissionResult::dryRun([
                'payload_hash' => RequestFingerprint::of($body),
                'payload_preview' => PiiRedactor::maskContactDetails(SecretRedactor::redact($body)),
            ]);
        }

        return $this->booking->send($desk, $fulfillment, $parcel, $account);
    }

    public function reconcileSubmission(ProviderFulfillment $fulfillment): SubmissionResult
    {
        $account = $this->config();
        $parcel = DirectParcel::ofShipment($fulfillment->id);

        return $parcel === null
            ? SubmissionResult::ambiguous('direct_parcel_missing', translate('direct_parcel_was_not_planned'))
            : $this->booking->lookForIt($this->companies->desk($account), $parcel, $account);
    }

    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        $account = $this->config();
        $parcel = DirectParcel::ofShipment($fulfillment->id);

        return $parcel === null
            ? CancellationResult::unsupported(translate('direct_parcel_was_not_planned'))
            : $this->booking->cancel($this->companies->desk($account), $parcel, $account);
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        $account = $this->config();
        $parcel = DirectParcel::ofShipment($fulfillment->id);

        return $parcel === null || !$this->book()->isOpen($account, DirectSwitch::Tracking) ? null : $this->booking->status($this->companies->desk($account), $parcel, $account);
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        return $this->companies->desk($this->config())->statusOf($providerStatus);
    }

    private function config(): ProviderConfig
    {
        $config = $this->account?->id === null ? null : $this->book()->account($this->account->id);

        return $config ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
    }
}

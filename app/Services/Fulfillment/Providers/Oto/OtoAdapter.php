<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Contracts\ServesOneAccount;
use App\Services\Fulfillment\Data\CancellationResult;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\Data\ConnectionTestResult;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Data\ReadinessReport;
use App\Services\Fulfillment\Data\StatusSnapshot;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;

/** OTO as one of the carriers of this shop: a platform that hands a parcel to the delivery company chosen for it. It speaks for one account at a time. */
class OtoAdapter implements ProviderAdapter, ServesOneAccount
{
    private ?ProviderAccount $account = null;

    public function __construct(
        private readonly OtoAccounts $accounts,
        private readonly OtoAccountCheck $check,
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

    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY);
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        throw new ProviderUnavailableException(translate('hold_provider_not_ready'));
    }

    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        throw new ProviderUnavailableException(translate('hold_provider_not_ready'));
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        return null;
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        return null;
    }

    private function config(): ProviderConfig
    {
        $config = $this->account?->id === null ? null : $this->accounts->account($this->account->id);

        return $config ?? throw new ProviderUnavailableException(translate('provider_account_missing'));
    }
}

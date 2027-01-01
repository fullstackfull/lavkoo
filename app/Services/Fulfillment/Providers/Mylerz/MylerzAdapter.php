<?php

namespace App\Services\Fulfillment\Providers\Mylerz;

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
use App\Services\Fulfillment\Support\ProviderAccount;

/**
 * Mylerz in the shop's shipping engine: known by name, and not connected. There is no call in it. Whatever asks it to send, to cancel or to tell is answered
 * that it cannot, whichever switches are on, until the company has given its documents and a connection was written from them.
 */
class MylerzAdapter implements ProviderAdapter, ServesOneAccount
{
    /** What the company has to give before a connection can be written. Each is a word of `mylerz_ask_*`. */
    public const TO_ASK = [
        'contract', 'test_address', 'way_of_calling', 'sign_in', 'fields_of_a_parcel', 'own_reference', 'errors', 'events', 'proof_of_events', 'cities', 'services',
        'labels', 'pickup', 'cancelling', 'returns', 'prices', 'limits', 'statement_of_collection', 'file_template',
    ];

    /** What an engine could ask of a carrier, none of which is documented in public for this one. */
    private const ABILITIES = ['dispatch', 'places', 'pricing', 'booking', 'printing', 'pickup', 'tracking', 'returning', 'cancel_shipment', 'notices', 'statements'];

    /** Everything is shut. @return array<string, mixed> */
    public static function defaultSettings(): array
    {
        return ['dispatch_enabled' => false, 'auto_dispatch' => false, 'dry_run' => true, 'cod_supported' => false, 'cod_verified' => false, 'switches' => [], 'roads' => [], 'pickup_places' => []];
    }

    public function forAccount(ProviderAccount $account): ProviderAdapter
    {
        // It says the same for every account, because it says no.
        return $this;
    }

    public function code(): ProviderIdentity
    {
        return MylerzAccount::identity();
    }

    public function readiness(): ReadinessReport
    {
        $states = array_map(static fn (string $ability): CapabilityState => new CapabilityState(key: $ability, state: CapabilityState::UNDOCUMENTED, reason: translate('mylerz_is_not_connected')), self::ABILITIES);

        return new ReadinessReport(configured: false, missing: self::TO_ASK, capabilities: array_combine(self::ABILITIES, $states));
    }

    public function testConnection(): ConnectionTestResult
    {
        return new ConnectionTestResult(ok: false, message: translate('mylerz_is_not_connected'));
    }

    public function preflight(ProviderFulfillment $fulfillment): PreflightResult
    {
        return PreflightResult::hold(HoldReason::PROVIDER_NOT_READY, translate('mylerz_is_not_connected'));
    }

    public function submit(ProviderFulfillment $fulfillment, bool $dryRun): SubmissionResult
    {
        return SubmissionResult::rejected('mylerz_is_not_connected', translate('mylerz_is_not_connected'));
    }

    public function cancel(ProviderFulfillment $fulfillment): CancellationResult
    {
        return CancellationResult::unsupported(translate('mylerz_is_not_connected'));
    }

    public function fetchStatus(ProviderFulfillment $fulfillment): ?StatusSnapshot
    {
        return null;
    }

    public function mapStatus(string $providerStatus): ?FulfillmentStatus
    {
        return null;
    }
}

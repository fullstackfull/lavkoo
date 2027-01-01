<?php

namespace App\Services\Fulfillment\Readiness;

use App\Enums\Fulfillment\EventOutcome;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentEvent;
use App\Models\ProviderProductMapping;
use App\Models\ProviderSyncState;
use App\Services\Fulfillment\Decision\Accounts\VerifiedForCash;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\FieldMapDefinitions;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProductsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderSyncRecorder;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Localization\LanguageOfAFolder;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Is this provider ready to receive orders without a person approving each one?
 *
 * Read-only. Every item is derived from what really exists (settings, saved verification runs, shipments the provider
 * accepted, events it sent back), never from a flag somebody ticked, so the checklist cannot be satisfied by saying so.
 * The controlled phase is what produces the proof: orders approved one at a time, one accepted by the provider, one status
 * update received and understood.
 *
 * Items that hold automatic sending back are UNMET; items that are only worth knowing are ADVISORY. What a save does with the answer
 * (hold automatic sending off, or let the master admin go ahead on the record) is ProviderSettingsSaver's.
 *
 * The question is asked of ONE account, and only that account's settings, runs, products and shipments answer it: what the first country's account
 * has proved is no proof for the second's.
 */
class GoLiveReadiness
{
    /** A verification older than this describes a provider that may since have changed. */
    public const VERIFICATION_MAX_AGE_DAYS = 14;

    /** The sweep runs every minute; this many minutes of silence means the scheduler has stopped. */
    public const SWEEP_MAX_AGE_MINUTES = 5;

    /** A queued fulfillment job that has waited this long found no worker. */
    public const QUEUE_BACKLOG_MINUTES = 10;

    /** An inbound status counts as understood when it matched a shipment and its status was mapped. */
    private const UNDERSTOOD_OUTCOMES = [EventOutcome::APPLIED, EventOutcome::IGNORED_DUPLICATE, EventOutcome::IGNORED_STALE, EventOutcome::IGNORED_TERMINAL];

    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly ProviderRegistry $registry,
        private readonly FieldMapStore $fieldMaps,
        private readonly FieldMapDefinitions $definitions,
        private readonly ?ProviderAccount $account = null,
    ) {
    }

    /** The same checklist, bound to this one account. */
    public function forAccount(ProviderAccount $account): self
    {
        return new self(
            connections: $this->connections->forAccount($account),
            registry: $this->registry,
            fieldMaps: $this->fieldMaps->forAccount($account),
            definitions: $this->definitions,
            account: $account,
        );
    }

    /** The checklist of one account; of the platform-wide one when none is named. */
    public function report(ProviderCode $provider, ?ProviderAccount $account = null): GoLiveReport
    {
        if ($account !== null) {
            return $this->forAccount($account)->report(provider: $provider);
        }

        $config = $this->connections->config($provider);
        $readiness = $this->registry->adapter($provider, $this->account)->readiness();

        $liveSubmission = $readiness->capability('live_submission');

        return new GoLiveReport($provider, array_values(array_filter([
            $this->item('credentials_saved', $readiness->missing === [], sideBySide(array_map($this->nameOfTheField(...), $readiness->missing))),
            $this->integrationOn($provider),
            $this->item('external_writes_allowed', $this->connections->externalWritesEnabled(), 'FULFILLMENT_EXTERNAL_WRITES_ENABLED'),
            $this->verificationPassed($provider),
            $this->fieldMapsVerified($provider),
            $liveSubmission === null ? null : $this->capabilityItem('live_submission_proven', $liveSubmission, advisory: false),
            $this->productsReady($config),
            $this->capabilityItem('status_tracking_ready', $readiness->capability('status_poll'), advisory: false),
            $this->schedulerRunning(),
            $this->queueWorking(),
            $this->firstOrderAccepted($provider),
            $this->trackingReceived($provider),
            $this->noUnresolvedShipments($provider),
            $this->capabilityItem('stock_sync_running', $readiness->capability('inventory_sync'), advisory: true),
            $this->item('order_reference_named', $config->string('order_response_reference_path') !== '', advisory: true),
            $this->cashOnDelivery($config),
        ])));
    }

    private function integrationOn(ProviderCode $provider): GoLiveItem
    {
        $evidence = match (true) {
            !$this->connections->isGloballyEnabled() => 'FULFILLMENT_INTEGRATIONS_ENABLED',
            !$this->connections->config($provider)->enabled => translate('integration_enabled'),
            default => '',
        };

        return $this->item('integration_on', $this->connections->canCall($provider), $evidence);
    }

    private function verificationPassed(ProviderCode $provider): GoLiveItem
    {
        $state = RowsOfAnAccount::narrow(ProviderSyncState::where('provider', $provider->value), $this->country())
            ->where('capability', ProviderSyncRecorder::LIVE_VERIFICATION)
            ->first();
        $passedAt = $state?->last_success_at;
        $failedSince = $passedAt !== null && $state->last_failure_at?->gte($passedAt) === true;
        $fresh = $passedAt !== null && $passedAt->gt(now()->subDays(self::VERIFICATION_MAX_AGE_DAYS));

        return $this->item('live_verification_passed', $fresh && !$failedSince, match (true) {
            $passedAt === null => $state?->last_failure_at === null ? translate('never_run') : translate('it_has_never_passed'),
            $failedSince => translate('the_latest_run_failed'),
            default => str_replace(':when', $this->sinceThen($passedAt), $fresh ? translate('passed_:when') : translate('passed_last_:when')),
        });
    }

    private function fieldMapsVerified(ProviderCode $provider): GoLiveItem
    {
        $unverified = array_values(array_filter(
            array_keys(array_filter($this->definitions->for($provider), static fn (array $definition): bool => !($definition['optional'] ?? false))),
            fn (string $capability): bool => !$this->fieldMaps->get($provider, $capability)->verified,
        ));

        return $this->item('field_maps_verified', $unverified === [], sideBySide(array_map($this->nameOfTheFieldMap(...), $unverified)));
    }

    /** Products of the shops this account serves, matched in its own list. */
    private function productsReady(ProviderConfig $config): GoLiveItem
    {
        $assigned = 0;
        $mapped = 0;
        if (FulfillmentSchema::productColumnReady()) {
            $products = static fn () => ProductsOfAnAccount::narrow(DB::table('products')->where('products.fulfillment_provider', $config->provider->code()), $config);
            $matched = RowsOfAnAccount::narrow(ProviderProductMapping::where('provider', $config->provider->code()), $config->listKey())
                ->where('status', MappingStatus::Approved->value)
                ->select('product_id');
            $assigned = $products()->count();
            $mapped = $products()->whereIn('products.id', $matched)->count();
        }

        return $this->item('products_ready', $mapped > 0, str_replace([':assigned', ':mapped'], [$assigned, $mapped], translate('products_assigned_:assigned_and_with_an_approved_mapping_:mapped')));
    }

    private function schedulerRunning(): GoLiveItem
    {
        $ranAt = ProviderSyncState::forCapability(ProviderSyncRecorder::SYSTEM, ProviderSyncRecorder::SWEEP)?->last_attempt_at;

        return $this->item(
            'scheduler_running',
            $ranAt !== null && (int) $ranAt->diffInMinutes(now(), true) <= self::SWEEP_MAX_AGE_MINUTES,
            $ranAt === null ? translate('the_sweep_has_never_run') : str_replace(':when', $this->sinceThen($ranAt), translate('the_sweep_last_ran_:when')),
        );
    }

    private function queueWorking(): GoLiveItem
    {
        $connection = (string) (config('fulfillment.queue.connection') ?: config('queue.default'));
        $driver = (string) config("queue.connections.{$connection}.driver", $connection);

        return match ($driver) {
            'sync' => $this->item('queue_working', true, translate('nothing_waits_in_a_queue_the_sweep_does_the_work')),
            'database' => $this->databaseQueueWorking(),
            default => $this->item('queue_working', false, str_replace(':driver', $driver, translate('it_cannot_be_measured_on_a_queue_kept_in_:driver')), advisory: true),
        };
    }

    private function databaseQueueWorking(): GoLiveItem
    {
        if (!Schema::hasTable('jobs')) {
            return $this->item('queue_working', false, translate('the_table_of_the_waiting_jobs_is_missing'));
        }

        $waiting = DB::table('jobs')
            ->where('queue', (string) config('fulfillment.queue.name', 'fulfillment'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subMinutes(self::QUEUE_BACKLOG_MINUTES)->getTimestamp())
            ->count();

        return $this->item('queue_working', $waiting === 0, $waiting === 0 ? '' : str_replace(
            [':minutes', ':count'],
            [self::QUEUE_BACKLOG_MINUTES, $waiting],
            translate('jobs_that_have_waited_longer_than_:minutes_minutes_:count'),
        ));
    }

    private function firstOrderAccepted(ProviderCode $provider): GoLiveItem
    {
        // The event the tracker writes when a provider's answer is read as an acceptance, at dispatch or when a lookup finds the order there.
        // A reference an operator typed in to link a shipment by hand is a different event and is not proof that a request was accepted.
        $accepted = ProviderFulfillmentEvent::where('provider', $provider->value)
            ->whereIn('provider_fulfillment_id', $this->shipments($provider)->select('id'))
            ->where('event_type', 'dispatch')
            ->where('outcome', EventOutcome::APPLIED)
            ->where('outcome_note', 'accepted_by_provider')
            ->distinct()
            ->count('provider_fulfillment_id');

        return $this->item('first_order_accepted', $accepted > 0, str_replace(':count', $accepted, translate('shipments_the_provider_accepted_:count')));
    }

    private function trackingReceived(ProviderCode $provider): GoLiveItem
    {
        $latest = ProviderFulfillmentEvent::whereIn('provider_fulfillment_id', $this->shipments($provider)->select('id'))
            ->whereIn('source', ['webhook', 'poll'])
            ->whereIn('outcome', self::UNDERSTOOD_OUTCOMES)
            ->max('received_at');

        return $this->item('tracking_received', $latest !== null, $latest === null ? translate('none_yet') : str_replace(':when', $this->sinceThen(Carbon::parse($latest)), translate('the_latest_came_:when')));
    }

    private function noUnresolvedShipments(ProviderCode $provider): GoLiveItem
    {
        $unresolved = $this->shipments($provider)
            ->whereIn('status', [FulfillmentStatus::ReconcilePending->value, FulfillmentStatus::NeedsAttention->value])
            ->count();

        return $this->item('no_unresolved_shipments', $unresolved === 0, $unresolved === 0 ? '' : str_replace(':count', $unresolved, translate('shipments_that_wait_for_a_decision_:count')));
    }

    /** The shipments that went out on the account the checklist is about. */
    private function shipments(ProviderCode $provider): Builder
    {
        return ShipmentAccounts::narrow(
            ProviderFulfillment::where('provider', $provider->value),
            $this->account ?? ProviderAccount::ofCountry(provider: $provider, country: RowsOfAnAccount::PLATFORM_WIDE),
        );
    }

    private function country(): string
    {
        return $this->account?->listKey() ?? RowsOfAnAccount::PLATFORM_WIDE;
    }

    private function cashOnDelivery(ProviderConfig $config): GoLiveItem
    {
        $settled = !$config->bool('cod_supported', true) || app(VerifiedForCash::class)->isVerified($config);

        return $this->item('cod_settlement', $settled, $settled ? '' : translate('the_cash_on_delivery_settlement_is_not_verified'), advisory: true);
    }

    private function capabilityItem(string $key, ?CapabilityState $capability, bool $advisory): GoLiveItem
    {
        $isKnownToBeOff = $capability?->isUsable() === false;

        return $this->item($key, $capability?->isUsable() ?? false, $isKnownToBeOff ? $this->nameOfTheState($capability->state) : '', $advisory, $capability?->reason);
    }

    private function nameOfTheState(string $state): string
    {
        return match ($state) {
            CapabilityState::READY_DISABLED => translate('capability_state_ready_disabled'),
            CapabilityState::NEEDS_CONFIGURATION => translate('capability_state_needs_configuration'),
            CapabilityState::UNVERIFIED => translate('capability_state_unverified'),
            CapabilityState::UNDOCUMENTED => translate('capability_state_undocumented'),
            CapabilityState::NOT_USED => translate('capability_state_not_used'),
            default => $state,
        };
    }

    private function nameOfTheFieldMap(string $capability): string
    {
        return match ($capability) {
            'orders' => translate('field_map_orders'),
            'products' => translate('field_map_products'),
            'inventory' => translate('field_map_inventory'),
            'catalog' => translate('field_map_catalog'),
            default => $capability,
        };
    }

    /** The field of the settings form that is still empty, by the name it has on the form. */
    private function nameOfTheField(string $field): string
    {
        return match ($field) {
            'company_id' => translate('company_id'),
            'fulfillment_username' => translate('username'),
            'fulfillment_password' => translate('password'),
            'email' => translate('m5azn_seller_email'),
            'password' => translate('m5azn_seller_password'),
            default => $field,
        };
    }

    private function sinceThen(CarbonInterface $moment): string
    {
        return $moment->locale(LanguageOfAFolder::of(getDefaultLanguage()))->diffForHumans();
    }

    private function item(string $key, bool $met, string $evidence = '', bool $advisory = false, ?string $reasonKey = null): GoLiveItem
    {
        $status = match (true) {
            $met => GoLiveItem::MET,
            $advisory => GoLiveItem::ADVISORY,
            default => GoLiveItem::UNMET,
        };

        return new GoLiveItem($key, $status, $evidence, $met ? null : $reasonKey);
    }
}

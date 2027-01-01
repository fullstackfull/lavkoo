<?php

namespace App\Services\Fulfillment;

use App\Services\DirectSupply\ParcelsOfSuppliers;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\RoadsOfAccounts;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Enums\Fulfillment\EventOutcome;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderSyncRecorder;
use App\Services\Fulfillment\OwnGoods\WhatHoldsAParcel;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Shipping\ShippingEligibility;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one provider fulfillment to its provider, exactly once as far as the provider can tell.
 *
 * Three phases, deliberately separated:
 *
 *  1. CLAIM    — under a row lock, re-check everything (is the order still valid, is the provider on and
 *                configured, does the payload pass preflight) and flip pending → dispatching with a fresh
 *                claim token. Only one worker can win this.
 *  2. SEND     — the HTTP call, outside any database transaction.
 *  3. SETTLE   — under the lock again, record the honest outcome.
 *
 * The rule that prevents duplicates: a result that is not a definite "provider did not take it" is never
 * answered with a second send. A timeout, a dropped connection, a 5xx or a crashed worker all land in
 * `reconcile_pending`, and only reconciliation — which asks the provider — can move it on.
 *
 * The account it is judged by is the account it is sent under (`ShipmentAccounts`), and the claim writes that account on the shipment before
 * anything leaves, so no crash can leave a shipment nobody knows the account of.
 */
class ProviderOrderDispatcher
{
    /** Holds that clear themselves once the underlying setting or data is fixed; the sweep retries them. */
    public const AUTO_RELEASABLE = [
        HoldReason::PROVIDER_DISABLED,
        HoldReason::ODOO_SENDS_THE_REQUEST,
        HoldReason::EXTERNAL_WRITES_DISABLED,
        HoldReason::PROVIDER_NOT_READY,
        HoldReason::LIVE_SUBMISSION_UNPROVEN,
        HoldReason::ACKNOWLEDGEMENT_REQUIRED,
        HoldReason::MAPPING_MISSING,
        HoldReason::MAPPING_NOT_APPROVED,
        HoldReason::STOCK_UNAVAILABLE,
        HoldReason::CITY_UNMAPPED,
        HoldReason::ROUTE_UNSUPPORTED,
        HoldReason::ADDRESS_INCOMPLETE,
        HoldReason::PHONE_INVALID,
        HoldReason::GOODS_NOT_CLEARED,
        HoldReason::DECISION_IS_OF_ANOTHER_ADDRESS,
        HoldReason::STOCK_TOO_OLD,
        HoldReason::WHO_SHIPS,
    ];

    /** Holds that only a person's send answers: they are not released by a sweep, and are released by the click that approves them. */
    private const HOLDS_A_PERSON_ANSWERS = [
        HoldReason::AWAITING_APPROVAL,
        HoldReason::BEFORE_GO_LIVE,
    ];

    public const SKIPPED = 'skipped';
    public const UNAVAILABLE = 'unavailable';

    /** A person asked for the send the page described, and the dry-run setting is no longer what that page showed: nothing was claimed or sent. */
    public const MODE_CHANGED = 'mode_changed';

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly ProviderConnectionManager $connections,
        private readonly OrderEligibility $eligibility,
        private readonly ShipmentTracker $tracker,
        private readonly FulfillmentQueue $queue,
        private readonly ProviderSyncRecorder $sync,
        private readonly FulfillmentCancellation $cancellation,
        private readonly FulfillmentMoney $money,
        private readonly ShipmentAccounts $accounts,
        private readonly WhatHoldsAParcel $ownGoods,
        private readonly WhoShipsAnOrder $whoShips,
        private readonly RoadsOfAccounts $roads,
    ) {
    }

    /**
     * @param bool|null $expectDryRun what the person was told this send would be (true: nothing leaves the host); when the setting
     *                                has changed since, the send is refused instead of being something other than what was asked
     * @return string SubmissionResult::* outcome, or self::SKIPPED / self::UNAVAILABLE / self::MODE_CHANGED
     */
    public function dispatch(int $fulfillmentId, bool $manual = false, ?bool $expectDryRun = null): string
    {
        $claim = $this->claim($fulfillmentId, $manual, $expectDryRun);
        if ($claim === self::MODE_CHANGED || $claim === null) {
            return $claim ?? self::SKIPPED;
        }

        [$id, $token, $dryRun, $account] = $claim;
        $fulfillment = ProviderFulfillment::with('items')->findOrFail($id);
        $adapter = $this->registry->adapter($fulfillment->provider, $account);
        $sync = $this->sync->ofAccount($account->listKey());

        $sync->attempted($fulfillment->provider, ProviderSyncRecorder::ORDERS);

        try {
            $result = $adapter->submit($fulfillment, dryRun: $dryRun);
        } catch (ProviderUnavailableException $exception) {
            $this->tracker->unclaim($id, $token);

            return self::UNAVAILABLE;
        } catch (Throwable $exception) {
            // We cannot know whether the request left before this threw, so it is NOT safe to resend.
            Log::error('Provider adapter threw during submit; treating the outcome as unknown.', [
                'fulfillment_id' => $id,
                'exception' => $exception::class,
                'error' => PiiRedactor::scrub($exception->getMessage()),
            ]);
            $result = SubmissionResult::ambiguous('adapter_exception', $exception::class);
        }

        $this->settle($id, $token, $fulfillment->provider, $result, $sync);

        return $result->outcome;
    }

    /**
     * @return array{0:int,1:string,2:bool,3:ProviderAccount}|string|null [fulfillment id, claim token, whether this send is a dry run, the account
     *                                                                      it goes out on: all decided here, once], or MODE_CHANGED
     */
    private function claim(int $fulfillmentId, bool $manual, ?bool $expectDryRun): array|string|null
    {
        return DB::transaction(function () use ($fulfillmentId, $manual, $expectDryRun): array|string|null {
            $fulfillment = ProviderFulfillment::whereKey($fulfillmentId)->lockForUpdate()->first();
            if ($fulfillment === null || !$this->isDispatchable($fulfillment, $manual)) {
                return null;
            }

            $provider = $fulfillment->providerIdentity();
            if ($provider === null) {
                return null;
            }

            if ($fulfillment->provider_reference !== null || $fulfillment->provider_secondary_reference !== null) {
                $this->tracker->hold($fulfillment->id, HoldReason::ALREADY_WITH_PROVIDER, 'The provider already gave this shipment a reference; it is linked, never sent again.');

                return null;
            }

            $order = Order::find($fulfillment->order_id);
            if ($this->eligibility->isClosed($order)) {
                $this->tracker->cancelLocally($fulfillment->id, 'parent_order_closed');

                return null;
            }

            // The account its order was placed under. Read once here, and everything below and after it -- the adapter that judges the shipment,
            // the one that sends it, the record it keeps -- is of this one account.
            try {
                $config = $this->accounts->toSend(shipment: $fulfillment, provider: $provider);
                $adapter = $this->registry->adapter($provider, $config->account());
            } catch (ProviderUnavailableException $refusal) {
                $gone = $refusal instanceof ProviderAccountMissingException;
                $this->tracker->hold($fulfillment->id, $gone ? HoldReason::ACCOUNT_MISSING : HoldReason::PROVIDER_NOT_READY, $refusal->getMessage());

                return null;
            }

            if (!$this->eligibility->isEligible($order, $config)) {
                return null;
            }

            $leave = $this->whoShips->beforeBooking(shipment: $fulfillment, order: $order, provider: $provider, config: $config, isByAPerson: $manual);
            $hold = $this->providerHold($fulfillment, $order, $config, $adapter, $manual, isRoadAnswered: $leave?->isGiven ?? false)
                ?? $this->ownGoods->before($fulfillment, $order, $config)
                ?? $this->reassessMoney($fulfillment, $order, $provider, $config)
                ?? $leave?->hold;
            if ($hold === null) {
                $preflight = $adapter->preflight($fulfillment->loadMissing('items'));
                $hold = $preflight->ok ? null : [$preflight->holdReason, $preflight->detail];
            }
            if ($hold !== null) {
                $this->tracker->hold($fulfillment->id, $hold[0], $hold[1]);

                return null;
            }

            $dryRun = $config->bool('dry_run', true);
            if ($expectDryRun !== null && $expectDryRun !== $dryRun) {
                return self::MODE_CHANGED;
            }

            $token = (string) Str::uuid();
            $fulfillment->forceFill([
                'status' => FulfillmentStatus::Dispatching,
                'attempts' => $fulfillment->attempts + 1,
                'claim_token' => $token,
                'claimed_at' => now(),
                'last_attempt_at' => now(),
                'next_attempt_at' => null,
                'hold_reason' => null,
            ] + ShipmentAccounts::stamp($config))->save();
            if ($leave !== null && !$dryRun) {
                $this->whoShips->noteBooked($leave);
            }

            return [$fulfillment->id, $token, $dryRun, $config->account()];
        });
    }

    private function isDispatchable(ProviderFulfillment $fulfillment, bool $manual): bool
    {
        return match ($fulfillment->status) {
            FulfillmentStatus::Pending => true,
            FulfillmentStatus::RetryWait => $fulfillment->next_attempt_at === null || $fulfillment->next_attempt_at->lte(now()),
            FulfillmentStatus::Held => in_array($fulfillment->hold_reason, self::AUTO_RELEASABLE, true)
                // A person's own send is the approval, and the go-live cut-off is the one thing it overrides: a sweep that held the order
                // a moment after the release committed must not make the click do nothing.
                || ($manual && in_array($fulfillment->hold_reason, self::HOLDS_A_PERSON_ANSWERS, true)),
            FulfillmentStatus::DryRun => $manual,
            default => false,
        };
    }

    /**
     * @param bool $isRoadAnswered the owner's rules chose a company for this shipment, and its road was looked at with them
     * @return array{0:string,1:?string}|null [reason, detail] when the provider itself is not ready to receive orders
     */
    private function providerHold(ProviderFulfillment $fulfillment, ?Order $order, ProviderConfig $config, ProviderAdapter $adapter, bool $manual, bool $isRoadAnswered): ?array
    {
        if (!$this->connections->isGloballyEnabled() || !$config->enabled || !$config->bool('dispatch_enabled')) {
            return [HoldReason::PROVIDER_DISABLED, null];
        }

        if (app(ParcelsOfSuppliers::class)->odooAsksFor(parcel: $fulfillment)) {
            return [HoldReason::ODOO_SENDS_THE_REQUEST, null];
        }

        // A dry run is computed locally and sends nothing, so it is allowed on a host that may not write. A real send is not:
        // it is held (not failed, not retried in a loop) until the environment allows writes.
        if (!$this->connections->allowsSubmission($config)) {
            return [HoldReason::EXTERNAL_WRITES_DISABLED, null];
        }

        // "Send orders" is not "send them by themselves". Until an operator has verified the provider and switched automatic
        // sending on, an order that is due waits here for a person to release it, which sends that one order at once. A dry
        // run needs no approval: nothing leaves the host.
        if (!$manual && !$config->bool('dry_run', true) && !$config->bool('auto_dispatch', false)) {
            return [HoldReason::AWAITING_APPROVAL, null];
        }

        // H1-02: the destination against the roads of the account it goes out on ({@see RoadsOfAccounts}), or the routes its provider declares. A shipment to a country the carrier does not
        // cover would be sent and refused by the carrier, after the customer paid, so it is held here instead -- before the adapter is
        // asked to build anything. The destination is the market the order records (C-15's DestinationCountry), and a provider that
        // declares nothing serves the platform's own market, which is every provider today.
        // It leaves from the country the account is the account of (`ProviderStorefrontCountry`), where that company's goods are.
        $source = ProviderStorefrontCountry::ofAccount(country: $config->country, settings: $config->settings());
        // An order that records no market is the platform's own, which is every order placed before markets existed: it ships the
        // provider's domestic route, as it always has.
        // Where the parcel is actually going, which is the address the order keeps -- not the market it was sold in. Asking about the
        // market made a Saudi shop's order to Kuwait a question about SA to SA, so a carrier had to declare the market pair as well as
        // the real one before anything would move. The engine reads the address and normalises its spelling; this asks the engine, so the
        // two cannot drift. An order with no readable address falls back to its market, and then to the platform's own country.
        $destination = ShippingEligibility::deliveryCountryOf($fulfillment->order_id)
            ?? DestinationCountry::ofOrder($fulfillment->order_id)
            ?? $source;
        $closed = $isRoadAnswered ? null : $this->roads->whyClosedTo(shipment: $fulfillment, account: $config, source: $source, destination: $destination);
        if ($closed !== null) {
            return [HoldReason::ROUTE_UNSUPPORTED, $closed];
        }

        // H1-06: the engine asked again, on the order's own facts, for a shipment that has been waiting. A permission withdrawn, or a
        // carrier that stopped serving a route, must stop a parcel that has not left yet -- the decision the order was taken under is kept
        // for the record, not used as a licence to send. Silent while the cross-border switch is off, which is how the platform ships.
        $shipping = app(ShippingEligibility::class)->decideForOrder($fulfillment->order_id);
        if (!$shipping->allowed) {
            return [HoldReason::ROUTE_UNSUPPORTED, implode(' ', array_map(static fn (string $reason): string => translate($reason), $shipping->reasons))];
        }

        $readiness = $adapter->readiness();
        if (!$readiness->canUse('dispatch')) {
            return [HoldReason::PROVIDER_NOT_READY, implode(', ', $readiness->missing) ?: $readiness->capability('dispatch')?->reason];
        }

        // A provider that reports `live_submission` has something to prove before a REAL order goes to it (a rehearsal needs no such proof).
        $proof = $readiness->capability('live_submission');
        if (!$config->bool('dry_run', true) && $proof !== null && !$proof->isUsable()) {
            return [HoldReason::LIVE_SUBMISSION_UNPROVEN, null];
        }

        $goLive = $config->get('go_live_at');
        if (!$manual && !$config->bool('dry_run', true) && $goLive && $order?->created_at !== null
            && $order->created_at->lt(Carbon::parse($goLive))) {
            return [HoldReason::BEFORE_GO_LIVE, null];
        }

        return null;
    }

    /**
     * The order may have been paid, part-paid, or had its cash-collection rules changed since the shipment was routed.
     * What is sent must be what is true now: a provider told to collect cash the customer has already paid collects it twice.
     *
     * @return array{0:string,1:?string}|null [reason, detail] when the money can no longer be assigned safely
     */
    private function reassessMoney(ProviderFulfillment $fulfillment, Order $order, ProviderIdentity $provider, ProviderConfig $account): ?array
    {
        $money = $this->money->ofShipment($order, $provider, $fulfillment, $account);
        if ($money->blockedReason !== null) {
            return [$money->blockedReason, null];
        }

        if ($money->differsFrom($fulfillment)) {
            $changes = $money->changesTo($fulfillment);
            $fulfillment->forceFill($money->columns())->save();
            $this->tracker->record($fulfillment->provider, 'system', 'money', $fulfillment->id, null, null, null, null, EventOutcome::APPLIED, 'money_reassessed_before_send', $changes);
        }

        return null;
    }

    private function settle(int $id, string $token, string $provider, SubmissionResult $result, ProviderSyncRecorder $sync): void
    {
        // Acceptance is evidence the provider holds the order. It is recorded even if this worker lost
        // its claim in the meantime (recovery may have moved the row to reconcile_pending), because
        // dropping it would invite a duplicate send.
        if ($result->isAccepted()) {
            $this->tracker->recordAcceptance($id, $result);
            $sync->succeeded($provider, ProviderSyncRecorder::ORDERS);
            $this->cancellation->honourIntent($id);

            return;
        }

        $delay = null;
        $reconcile = false;

        DB::transaction(function () use ($id, $token, $result, &$delay, &$reconcile): void {
            $fulfillment = ProviderFulfillment::whereKey($id)->lockForUpdate()->first();
            if ($fulfillment === null || $fulfillment->claim_token !== $token || $fulfillment->status !== FulfillmentStatus::Dispatching) {
                Log::notice('Provider fulfillment result ignored: the claim was lost.', ['fulfillment_id' => $id, 'outcome' => $result->outcome]);

                return;
            }

            $message = (string) $result->message;
            match ($result->outcome) {
                SubmissionResult::REJECTED => $this->tracker->markFailed($id, (string) $result->errorCode, $message),
                SubmissionResult::DRY_RUN => $this->tracker->markDryRun($id, $result->meta),
                SubmissionResult::AMBIGUOUS => $this->awaitReconciliation($id, $result, $reconcile),
                default => $delay = $this->retryOrFail($fulfillment, $result),
            };
        });

        if ($result->outcome !== SubmissionResult::DRY_RUN) {
            $sync->failed($provider, ProviderSyncRecorder::ORDERS, "{$result->outcome}: {$result->errorCode} {$result->message}");
        }

        if ($delay !== null) {
            $this->queue->dispatchFulfillment($id, $delay);
        }
        if ($reconcile) {
            $this->queue->dispatchReconcile($id, 120);
        }
    }

    private function awaitReconciliation(int $id, SubmissionResult $result, bool &$reconcile): void
    {
        $this->tracker->awaitReconciliation($id, (string) $result->errorCode, (string) $result->message, now()->addMinutes(2));
        $reconcile = true;
    }

    /** @return int|null seconds until the next attempt, or null when attempts are exhausted */
    private function retryOrFail(ProviderFulfillment $fulfillment, SubmissionResult $result): ?int
    {
        if ($fulfillment->attempts >= (int) config('fulfillment.retry.max_attempts', 5)) {
            $this->tracker->markFailed($fulfillment->id, 'attempts_exhausted', "{$result->errorCode}: {$result->message}");

            return null;
        }

        $backoff = array_values((array) config('fulfillment.retry.backoff_seconds', [60, 300, 900]));
        $seconds = (int) ($backoff[min($fulfillment->attempts - 1, count($backoff) - 1)] ?? 60);
        $this->tracker->scheduleRetry($fulfillment->id, (string) $result->errorCode, (string) $result->message, now()->addSeconds($seconds));

        return $seconds;
    }
}

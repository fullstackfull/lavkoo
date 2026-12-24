<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\ReconcilesSubmissions;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\ProviderSyncRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves a submission whose outcome we do not know, by asking the provider — never by sending again.
 *
 * It can only ever prove the provider HOLDS the order (then the acceptance is recorded) or fail to find
 * it. Failing to find it is not proof it does not exist — a list may be paged, a record may be late — so
 * "not found" keeps the fulfillment in reconcile_pending, backing off, until a human decides.
 *
 * It is looked for in the orders of the account it was sent under. Another account's list says nothing about it, so when that account is gone
 * nobody is asked and a human decides at once.
 */
class ReconciliationService
{
    /** The code of a shipment no sweep looks for any more. */
    public const NEEDS_A_PERSON = 'manual_reconciliation_required';

    public function __construct(
        private readonly ShipmentAccounts $accounts,
        private readonly ShipmentTracker $tracker,
        private readonly FulfillmentQueue $queue,
        private readonly ProviderSyncRecorder $sync,
        private readonly FulfillmentCancellation $cancellation,
    ) {
    }

    public function reconcile(int $fulfillmentId): string
    {
        $fulfillment = ProviderFulfillment::with('items')->find($fulfillmentId);
        if ($fulfillment === null || $fulfillment->status !== FulfillmentStatus::ReconcilePending) {
            return 'noop';
        }

        try {
            $adapter = $this->accounts->adapterFor($fulfillment);
            $result = $adapter instanceof ReconcilesSubmissions
                ? $adapter->reconcileSubmission($fulfillment)
                : null;
        } catch (ProviderAccountMissingException $gone) {
            $this->leaveToAPerson($fulfillment, $gone->getMessage());

            return 'account_missing';
        } catch (ProviderUnavailableException) {
            return 'unavailable';
        } catch (Throwable $exception) {
            Log::warning('Reconciliation attempt failed.', ['fulfillment_id' => $fulfillmentId, 'error' => PiiRedactor::scrub($exception->getMessage())]);
            $result = null;
        }

        $this->sync->ofAccount($fulfillment->accountCountry())->reconciled($fulfillment->provider);

        if ($result !== null && $result->isAccepted()) {
            $this->tracker->recordAcceptance($fulfillment->id, $result);
            $this->cancellation->honourIntent($fulfillment->id);

            return 'accepted';
        }

        $this->backOff($fulfillment);

        return 'still_unknown';
    }

    private function leaveToAPerson(ProviderFulfillment $fulfillment, string $reason): void
    {
        DB::table('provider_fulfillments')->where('id', $fulfillment->id)->update([
            'next_attempt_at' => null,
            'last_error_code' => self::NEEDS_A_PERSON,
            'last_error_message' => $reason,
            'updated_at' => now(),
        ]);
    }

    private function backOff(ProviderFulfillment $fulfillment): void
    {
        $attempts = $fulfillment->reconcile_attempts + 1;
        $exhausted = $attempts >= (int) config('fulfillment.retry.max_reconcile_attempts', 6);

        DB::table('provider_fulfillments')->where('id', $fulfillment->id)->update([
            'reconcile_attempts' => $attempts,
            'next_attempt_at' => $exhausted ? null : now()->addMinutes(5 * $attempts),
            'last_error_code' => $exhausted ? self::NEEDS_A_PERSON : $fulfillment->last_error_code,
            'updated_at' => now(),
        ]);

        if (!$exhausted) {
            $this->queue->dispatchReconcile($fulfillment->id, 300 * $attempts);
        }
    }
}

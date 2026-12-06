<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Capture, cancel and refund of a buy-now-pay-later promise: recorded per attempt, and idempotent (D2-09, third criterion).
 *
 * **The idempotency is the unique key `(attempt_id, operation, idempotency_key)` on `bnpl_attempt_operations`, not the
 * code in this class.** That matters and is the design: a retried request, a replayed notification, a double-clicked
 * admin button and two queue workers racing all collide in the database, and the loser READS THE WINNER'S ROW rather
 * than moving money a second time. A service that checked for an existing operation and then wrote one would be
 * correct only until two processes interleaved between the two steps, which is the ordinary case under load and the
 * expensive one to be wrong about.
 *
 * Each operation is therefore three steps in this order, and the order is the point:
 *
 *   1. **claim**, by INSERTING the operation row. A duplicate key here means somebody else already asked, and this
 *      call returns their row having moved nothing;
 *   2. **ask the provider**, outside any transaction. A provider call cannot be rolled back, so it must not sit
 *      inside one -- the lesson `myfatoorah_payment_attempts` records as `settled_at`/`hook_completed_at`;
 *   3. **record the answer** and move the attempt's totals and status, in one transaction with `attempts: 3`.
 *
 * A row left at `requested` is step 2 having never come back. It is the one state that may mean the provider acted
 * while this platform does not know it, so it is queryable ({@see BnplAttemptOperation::scopeUnanswered()}) rather
 * than inferred, and a sweep asks the provider about its `idempotency_key` -- which is why that key is chosen before
 * the request is sent and is not the provider's own reference, which only exists afterwards.
 *
 * **The invariants, enforced here and asserted after every operation by the tests:**
 *
 *   captured <= authorised      a capture may not take more than was promised, in parts or at once
 *   refunded <= captured        only money that actually arrived can be sent back
 *   a cancel only before any capture, and at most once
 *
 * Every refusal is a returned {@see BnplOperationResult}, never an exception, because an operator asking to refund
 * more than was captured needs to be told so, and a refusal that arrives as a 500 is a refusal nobody recorded.
 */
final class BnplSettlement
{
    public function __construct(private readonly BnplMode $mode)
    {
    }

    /**
     * Take some or all of what was authorised.
     *
     * @param string $amount the part to take, as a decimal string in the authorised currency
     * @param string $idempotencyKey the caller's key for THIS capture; the same key never captures twice
     */
    public function capture(
        BnplPaymentAttempt $attempt,
        BnplProvider $provider,
        string $amount,
        string $idempotencyKey,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        return $this->perform(
            attempt: $attempt,
            operation: Operation::Capture,
            amount: $amount,
            idempotencyKey: $idempotencyKey,
            requestedBy: $requestedBy,
            requestedByType: $requestedByType,
            refusal: function (BnplPaymentAttempt $fresh, string $asked): ?string {
                if (!$fresh->statusEnum()->isCapturable()) {
                    return BnplOperationResult::NOT_CAPTURABLE;
                }

                return BigDecimal::of($asked)->isGreaterThan($fresh->capturableRemainder())
                    ? BnplOperationResult::MORE_THAN_AUTHORISED
                    : null;
            },
            ask: fn (): BnplProviderOutcome => $provider->capture(
                (string) $attempt->provider_reference,
                $amount,
                (string) $attempt->authorised_currency,
                $idempotencyKey,
            ),
        );
    }

    /** Give up an authorisation without taking anything. Only before any capture, and at most once. */
    public function cancel(
        BnplPaymentAttempt $attempt,
        BnplProvider $provider,
        string $idempotencyKey,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        return $this->perform(
            attempt: $attempt,
            operation: Operation::Cancel,
            amount: '0',
            idempotencyKey: $idempotencyKey,
            requestedBy: $requestedBy,
            requestedByType: $requestedByType,
            refusal: static fn (BnplPaymentAttempt $fresh): ?string => $fresh->statusEnum()->isCancellable()
                ? null
                : BnplOperationResult::NOT_CANCELLABLE,
            ask: fn (): BnplProviderOutcome => $provider->cancel((string) $attempt->provider_reference, $idempotencyKey),
        );
    }

    /** Send back some or all of what was captured. Never more than was captured, and never a cancel in disguise. */
    public function refund(
        BnplPaymentAttempt $attempt,
        BnplProvider $provider,
        string $amount,
        string $idempotencyKey,
        ?string $reason = null,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        return $this->perform(
            attempt: $attempt,
            operation: Operation::Refund,
            amount: $amount,
            idempotencyKey: $idempotencyKey,
            reason: $reason,
            requestedBy: $requestedBy,
            requestedByType: $requestedByType,
            refusal: function (BnplPaymentAttempt $fresh, string $asked): ?string {
                if (!$fresh->statusEnum()->isRefundable()) {
                    return BnplOperationResult::NOTHING_CAPTURED_TO_REFUND;
                }

                return BigDecimal::of($asked)->isGreaterThan($fresh->refundableRemainder())
                    ? BnplOperationResult::MORE_THAN_CAPTURED
                    : null;
            },
            ask: fn (): BnplProviderOutcome => $provider->refund(
                (string) $attempt->provider_reference,
                $amount,
                (string) $attempt->authorised_currency,
                $idempotencyKey,
                $reason,
            ),
        );
    }

    /**
     * The three steps of the class comment, once, for any of the three operations.
     *
     * @param \Closure(BnplPaymentAttempt, string): ?string $refusal why this operation may not happen, read against a LOCKED row
     * @param \Closure(): BnplProviderOutcome $ask the provider call, made outside every transaction
     */
    private function perform(
        BnplPaymentAttempt $attempt,
        Operation $operation,
        string $amount,
        string $idempotencyKey,
        \Closure $refusal,
        \Closure $ask,
        ?string $reason = null,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        if (!$this->mode->isOn()) {
            return BnplOperationResult::refused(BnplOperationResult::NOT_SWITCHED_ON);
        }
        if (trim($idempotencyKey) === '') {
            return BnplOperationResult::refused(BnplOperationResult::NO_IDEMPOTENCY_KEY);
        }
        if (BigDecimal::of($amount)->isNegative()) {
            return BnplOperationResult::refused(BnplOperationResult::NEGATIVE_AMOUNT);
        }
        if ($attempt->provider_reference === null) {
            return BnplOperationResult::refused(BnplOperationResult::NO_PROVIDER_REFERENCE);
        }

        // Step 1: claim, under a locked attempt row so that the refusal is read against totals nobody is moving.
        $claim = DB::transaction(function () use ($attempt, $operation, $amount, $idempotencyKey, $reason, $requestedBy, $requestedByType, $refusal): BnplOperationResult|BnplAttemptOperation {
            $fresh = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->getKey());

            $why = $refusal($fresh, $amount);
            if ($why !== null) {
                return BnplOperationResult::refused($why);
            }

            try {
                return BnplAttemptOperation::query()->create([
                    'attempt_id' => $fresh->getKey(),
                    'operation' => $operation->value,
                    'idempotency_key' => $idempotencyKey,
                    'amount' => $amount,
                    'currency' => (string) ($fresh->authorised_currency ?? $fresh->requested_currency),
                    'state' => BnplAttemptOperation::REQUESTED,
                    'reason' => $reason,
                    'requested_by' => $requestedBy,
                    'requested_by_type' => $requestedByType,
                ]);
            } catch (QueryException $exception) {
                // The unique key did its job: somebody else already asked for this exact operation.
                if (!$this->isADuplicate($exception)) {
                    throw $exception;
                }

                return BnplOperationResult::alreadyAsked(BnplAttemptOperation::query()
                    ->where('attempt_id', $fresh->getKey())
                    ->where('operation', $operation->value)
                    ->where('idempotency_key', $idempotencyKey)
                    ->firstOrFail());
            }
        }, attempts: 3);

        if ($claim instanceof BnplOperationResult) {
            return $claim;
        }

        // Step 2: ask the provider. Outside every transaction, because this cannot be rolled back.
        $outcome = $ask();

        // Step 3: record the answer and move the totals, together.
        return DB::transaction(function () use ($attempt, $claim, $operation, $outcome): BnplOperationResult {
            $fresh = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->getKey());
            $row = BnplAttemptOperation::query()->lockForUpdate()->findOrFail($claim->getKey());

            if (!$outcome->succeeded()) {
                $row->update([
                    'state' => BnplAttemptOperation::FAILED,
                    'provider_reference' => $outcome->providerReference,
                    'last_error_code' => $outcome->errorCode,
                    'last_error_message' => $outcome->errorMessage,
                ]);

                return BnplOperationResult::providerRefused($row, $outcome);
            }

            $row->update([
                'state' => BnplAttemptOperation::SUCCEEDED,
                'provider_reference' => $outcome->providerReference,
                'settled_at' => now(),
            ]);

            $this->moveTheTotals(attempt: $fresh, operation: $operation, amount: (string) $row->getRawOriginal('amount'));
            $attempt->refresh();

            return BnplOperationResult::done($row->refresh());
        }, attempts: 3);
    }

    /**
     * Add one settled operation to the attempt's running totals and move its status to what those totals say.
     *
     * The totals are moved by ARITHMETIC ON THE LOCKED ROW rather than by re-summing the operation rows, because the
     * two have to agree and one of them has to be the writer. The tests assert they agree
     * ({@see BnplPaymentAttempt::settledTotalOf()}) after every operation, which is how a drift would be caught
     * rather than assumed away.
     */
    private function moveTheTotals(BnplPaymentAttempt $attempt, Operation $operation, string $amount): void
    {
        if ($operation === Operation::Cancel) {
            $attempt->update(['status' => AttemptStatus::Cancelled->value]);

            return;
        }

        if ($operation === Operation::Refund) {
            $attempt->update([
                'refunded_amount' => (string) BigDecimal::of((string) $attempt->getRawOriginal('refunded_amount'))->plus($amount),
            ]);

            // A refund does NOT move the status. Money that was captured and sent back leaves the attempt captured:
            // what happened to it afterwards is the operation rows' story, and a status that said otherwise would
            // make a fully refunded capture indistinguishable from one that was never taken.
            return;
        }

        $captured = BigDecimal::of((string) $attempt->getRawOriginal('captured_amount'))->plus($amount);
        $authorised = BigDecimal::of((string) ($attempt->getRawOriginal('authorised_amount') ?? '0'));

        $attempt->update([
            'captured_amount' => (string) $captured,
            'status' => ($captured->isGreaterThanOrEqualTo($authorised) ? AttemptStatus::Captured : AttemptStatus::PartlyCaptured)->value,
        ]);
    }

    /** Is this the unique key refusing a second identical operation, rather than some other database error? */
    private function isADuplicate(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[1] ?? ''), ['1062', '19'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}

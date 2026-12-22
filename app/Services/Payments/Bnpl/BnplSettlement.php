<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\AuditLog;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\AuditLogger;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
 * than inferred, and {@see BnplReconciliation} asks the provider about its `idempotency_key` -- which is why that key is
 * chosen before the request is sent and is not the provider's own reference, which only exists afterwards.
 *
 * **Until it is answered such a row HOLDS its amount**, because step 2 happens outside the lock: every other operation is
 * measured against what would be left if this one went through ({@see BnplPaymentAttempt::heldTotalOf()}). Requests that
 * overlap therefore add up to no more than there is, whatever the provider ends up answering to each of them.
 *
 * **The invariants, enforced here and asserted after every operation by the tests:**
 *
 *   captured + asked for <= authorised   a capture may not take more than was promised, in parts, at once or together
 *   refunded + asked for <= captured     only money that actually arrived can be sent back
 *   a cancel only before any capture, and at most once. A capture that has no answer yet may already have taken the
 *   money, so it stops a cancel; a cancel that has no answer yet may already have given the promise up, so it stops a
 *   capture and a second cancel. Whichever was asked first is settled before the other may be asked
 *
 * Every refusal is a returned {@see BnplOperationResult}, never an exception, because an operator asking to refund
 * more than was captured needs to be told so, and a refusal that arrives as a 500 is a refusal nobody recorded.
 *
 * **Every request leaves its audit line, whoever makes it** -- a person at the order page, the refund desk, the sweep for a
 * cancelled order -- because it is written by the claim itself ({@see recordWhoAsked()}) and not by each of them.
 */
final class BnplSettlement
{
    /** The width of `bnpl_attempt_operations.idempotency_key`: a key cut to fit could make two operations one. */
    private const LONGEST_IDEMPOTENCY_KEY = 64;

    public function __construct(
        private readonly BnplMode $mode,
        private readonly StorefrontCurrency $currencies,
        private readonly SensitiveAdminAction $sensitive,
        private readonly AuditLogger $audit,
    ) {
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
            refusal: static fn (BnplPaymentAttempt $fresh): ?string => match (true) {
                !$fresh->statusEnum()->isCapturable() => BnplOperationResult::NOT_CAPTURABLE,
                $fresh->hasUnanswered(Operation::Cancel) => BnplOperationResult::CANCEL_UNANSWERED,
                BigDecimal::of($amount)->isGreaterThan($fresh->capturableRemainder()) => BnplOperationResult::MORE_THAN_AUTHORISED,
                default => null,
            },
            ask: static fn (BnplAttemptOperation $asked): BnplProviderOutcome => $provider->capture(
                (string) $attempt->provider_reference,
                (string) $asked->amount,
                (string) $asked->currency,
                $idempotencyKey,
            ),
        );
    }

    /** Give up an authorisation without taking anything. Only before any capture, answered or not, and at most once. */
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
            refusal: static fn (BnplPaymentAttempt $fresh): ?string => match (true) {
                !$fresh->statusEnum()->isCancellable() => BnplOperationResult::NOT_CANCELLABLE,
                $fresh->hasUnanswered(Operation::Capture) => BnplOperationResult::CAPTURE_UNANSWERED,
                $fresh->hasUnanswered(Operation::Cancel) => BnplOperationResult::CANCEL_UNANSWERED,
                default => null,
            },
            ask: static fn (): BnplProviderOutcome => $provider->cancel((string) $attempt->provider_reference, $idempotencyKey),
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
            refusal: static fn (BnplPaymentAttempt $fresh): ?string => match (true) {
                !$fresh->statusEnum()->isRefundable() => BnplOperationResult::NOTHING_CAPTURED_TO_REFUND,
                BigDecimal::of($amount)->isGreaterThan($fresh->refundableRemainder()) => BnplOperationResult::MORE_THAN_CAPTURED,
                default => null,
            },
            ask: static fn (BnplAttemptOperation $asked): BnplProviderOutcome => $provider->refund(
                (string) $attempt->provider_reference,
                (string) $asked->amount,
                (string) $asked->currency,
                $idempotencyKey,
                $reason,
            ),
        );
    }

    /**
     * Step 3 on its own: record what the provider says became of an operation, and move the totals when it was done.
     *
     * {@see perform()} ends here, and so does the sweep that asks about a request that never came back -- one writer, because
     * the two can meet: a slow answer arrives while the sweep is already asking. A settled operation is therefore never
     * settled again, whoever brings the second answer.
     *
     * Three readings and no fourth. The answer says it was DONE; it says NO; or it says neither, and then nothing is known,
     * so the row stays as it is and goes on holding its amount.
     */
    public function recordAnswer(BnplAttemptOperation $operation, BnplProviderOutcome $outcome): BnplOperationResult
    {
        return DB::transaction(function () use ($operation, $outcome): BnplOperationResult {
            $attempt = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($operation->attempt_id);
            $row = BnplAttemptOperation::query()->lockForUpdate()->findOrFail($operation->getKey());

            if ($row->hasSettled()) {
                return BnplOperationResult::alreadyAsked($row);
            }

            $answer = [
                'provider_reference' => $this->referenceOnlyThisRowCarries($row, $outcome->providerReference),
                'last_error_code' => $outcome->storableErrorCode(),
                'last_error_message' => $outcome->storableErrorMessage(),
            ];

            if (!$outcome->succeeded()) {
                $row->update($answer + ['state' => BnplAttemptOperation::FAILED]);

                return BnplOperationResult::providerRefused($row, $outcome);
            }

            if (!$row->operationEnum()->isDoneWhenTheAnswerIs($outcome->status)) {
                $row->update($answer);

                return BnplOperationResult::unanswered($row);
            }

            $row->update($answer + ['state' => BnplAttemptOperation::SUCCEEDED, 'settled_at' => now()]);
            $this->moveTheTotals(attempt: $attempt, operation: $row->operationEnum(), amount: (string) $row->getRawOriginal('amount'));

            return BnplOperationResult::done($row->refresh());
        }, attempts: 3);
    }

    /**
     * The three steps of the class comment, once, for any of the three operations.
     *
     * @param Closure(BnplPaymentAttempt): ?string $refusal why this operation may not happen, read against a LOCKED row
     * @param Closure(BnplAttemptOperation): BnplProviderOutcome $ask the provider call, made outside every transaction
     */
    private function perform(
        BnplPaymentAttempt $attempt,
        Operation $operation,
        string $amount,
        string $idempotencyKey,
        Closure $refusal,
        Closure $ask,
        ?string $reason = null,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        $why = $this->refusalBeforeAnythingIsRead($attempt, $operation, $amount, $idempotencyKey);
        if ($why !== null) {
            return BnplOperationResult::refused($why);
        }

        // Step 1: claim, under a locked attempt row so that the refusal is read against totals nobody is moving.
        $claim = $this->claim(attempt: $attempt, refusal: $refusal, question: [
            'operation' => $operation->value,
            'idempotency_key' => $idempotencyKey,
            'amount' => $amount,
            'state' => BnplAttemptOperation::REQUESTED,
            'reason' => $reason,
            'requested_by' => $requestedBy,
            'requested_by_type' => $requestedByType,
        ]);
        if ($claim instanceof BnplOperationResult) {
            return $claim;
        }

        // Step 2: ask the provider. Outside every transaction, because this cannot be rolled back.
        $outcome = BnplAnswer::to(static fn (): BnplProviderOutcome => $ask($claim), 'bnpl.an_operation_was_asked_and_not_answered', [
            'attempt_id' => $claim->attempt_id,
            'operation' => $claim->operation,
            'operation_id' => $claim->getKey(),
        ]);

        // Step 3: record the answer and move the totals, together. No answer changes nothing: the row says what was asked.
        $result = $outcome === null ? BnplOperationResult::unanswered($claim) : $this->recordAnswer($claim, $outcome);
        $attempt->refresh();

        return $result;
    }

    /** What stops an operation before a row is read or written, or null. */
    private function refusalBeforeAnythingIsRead(BnplPaymentAttempt $attempt, Operation $operation, string $amount, string $idempotencyKey): ?string
    {
        return match (true) {
            !$this->mode->isOn() => BnplOperationResult::NOT_SWITCHED_ON,
            trim($idempotencyKey) === '' => BnplOperationResult::NO_IDEMPOTENCY_KEY,
            strlen($idempotencyKey) > self::LONGEST_IDEMPOTENCY_KEY => BnplOperationResult::IDEMPOTENCY_KEY_TOO_LONG,
            $attempt->provider_reference === null => BnplOperationResult::NO_PROVIDER_REFERENCE,
            // A claim that is still uncommitted while the provider is asked is no claim: nobody else can see it, and a rollback
            // would take away the only record of a request the provider may have carried out.
            DB::transactionLevel() > 0 => BnplOperationResult::INSIDE_A_TRANSACTION,
            $operation === Operation::Cancel => null,
            default => $this->amountRefusal($amount, (string) ($attempt->authorised_currency ?? $attempt->requested_currency)),
        };
    }

    /** Why this is not an amount an operation can move, or null when it is one. */
    private function amountRefusal(string $amount, string $currency): ?string
    {
        if (preg_match('/^-?\d+(\.\d+)?$/D', $amount) !== 1) {
            return BnplOperationResult::UNREADABLE_AMOUNT;
        }

        $asked = BigDecimal::of($amount);

        return match (true) {
            $asked->isNegative() => BnplOperationResult::NEGATIVE_AMOUNT,
            $asked->isZero() => BnplOperationResult::NOTHING_TO_MOVE,
            $asked->stripTrailingZeros()->getScale() > $this->currencies->decimalsOf($currency) => BnplOperationResult::FINER_THAN_THE_CURRENCY,
            default => null,
        };
    }

    /**
     * Write the question down, or say why it may not be asked. A question that was asked before is answered with its own row
     * and not with a refusal, because what it finds in its way is usually its own first asking.
     *
     * @param Closure(BnplPaymentAttempt): ?string $refusal
     * @param array<string, mixed> $question the columns of the operation row, without the attempt and its currency
     */
    private function claim(BnplPaymentAttempt $attempt, Closure $refusal, array $question): BnplOperationResult|BnplAttemptOperation
    {
        return DB::transaction(function () use ($attempt, $refusal, $question): BnplOperationResult|BnplAttemptOperation {
            $fresh = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->getKey());

            $why = $refusal($fresh);
            if ($why !== null) {
                $earlier = $this->sameQuestionAskedEarlier($fresh, $question);

                return $earlier === null ? BnplOperationResult::refused($why) : BnplOperationResult::alreadyAsked($earlier);
            }

            try {
                $asked = $fresh->operations()->create($question + [
                    'currency' => (string) ($fresh->authorised_currency ?? $fresh->requested_currency),
                ]);
            } catch (QueryException $exception) {
                // The unique key did its job: somebody else already asked for this exact operation.
                $earlier = $this->isADuplicate($exception) ? $this->sameQuestionAskedEarlier($fresh, $question) : null;

                return $earlier === null ? throw $exception : BnplOperationResult::alreadyAsked($earlier);
            }

            $this->recordWhoAsked($fresh, $asked);

            return $asked;
        }, attempts: 3);
    }

    /**
     * The audit line of one request: who made it, and what had been taken and sent back when they did (G-14).
     *
     * Inside the claim, so that a request that loses it leaves no line, and one whose line is required and cannot be written is not sent
     * ({@see SensitiveAdminAction::performMoneyAction()}). What became of the request is on the operation's own row, because by the time that is
     * known there is nothing left that a missing line could take back.
     */
    private function recordWhoAsked(BnplPaymentAttempt $attempt, BnplAttemptOperation $asked): void
    {
        $this->sensitive->performMoneyAction(fn (): ?AuditLog => $this->audit->record(
            action: "order.pay_later_{$asked->operation}_asked",
            subject: ['type' => 'bnpl_payment_attempt', 'id' => $attempt->getKey()],
            before: ['status' => $attempt->status, 'captured' => $attempt->captured_amount, 'refunded' => $attempt->refunded_amount],
            after: ['asked' => $asked->amount, 'currency' => $asked->currency],
            context: [
                'provider' => $attempt->provider,
                // The orders it pays for carry this in `transaction_ref`.
                'reference' => $attempt->provider_reference,
                'operation_id' => $asked->getKey(),
                'requested_by_type' => $asked->requested_by_type,
            ],
            country: $attempt->storefront_country,
        ));
    }

    /** @param array<string, mixed> $question */
    private function sameQuestionAskedEarlier(BnplPaymentAttempt $attempt, array $question): ?BnplAttemptOperation
    {
        return $attempt->operations()
            ->where('operation', $question['operation'])
            ->where('idempotency_key', $question['idempotency_key'])
            ->first();
    }

    /**
     * The provider's reference for this operation, unless another operation already carries it.
     *
     * The column is unique so that a reference finds one row. A provider that answers two operations with one reference must not
     * stop the second from being recorded: the money has moved, and a movement without a reference is still a movement.
     */
    private function referenceOnlyThisRowCarries(BnplAttemptOperation $row, ?string $reference): ?string
    {
        if ($reference === null || $reference === $row->provider_reference) {
            return $row->provider_reference;
        }
        if (!BnplAttemptOperation::query()->where('provider_reference', $reference)->whereKeyNot($row->getKey())->exists()) {
            return $reference;
        }

        Log::warning('bnpl.a_provider_answered_two_operations_with_one_reference', ['operation_id' => $row->getKey()]);

        return $row->provider_reference;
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

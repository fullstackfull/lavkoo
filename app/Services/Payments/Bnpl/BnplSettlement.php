<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\AuditLog;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\AuditLogger;
use App\Services\Refund\MaySendBack;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\NotHandedOver;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\RefundPayout;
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
 *   refunded + asked for <= captured     only money that actually arrived can be sent back, and while refunds follow the payments they are
 *                                        of ({@see RefundPayout}) only what has not been given back of it by any other way
 *   a cancel gives up what has not been taken, at most once, and nothing is taken after it. A capture that has no
 *   answer yet may already have taken the money, so it stops a cancel; a cancel that has no answer yet may already
 *   have given the promise up, so it stops a capture and a second cancel. Whichever was asked first is settled
 *   before the other may be asked
 *
 * These are what this platform ASKS. What a provider says it DID is recorded as it says it, because the money is where the provider
 * put it: the figure it names and not the one it was asked for, and a capture or a refund it reports after saying no to it. Where
 * that takes the totals past the first two lines the attempt says so in `last_error_code`, the log says so loudly, and it stays on
 * the list of promises that need a person ({@see BnplPaymentAttempt::scopeNeedsAPerson()}) until the money is put right.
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

    /** On an operation that was done: the provider moved a figure of its own, and that is the one recorded. */
    public const MOVED_ANOTHER_AMOUNT = 'the_provider_moved_another_amount_than_was_asked';

    /** On an operation that stays open: the provider says that it was done and names no money that could be counted here. */
    public const ANSWERED_IN_NO_READABLE_MONEY = 'the_provider_answered_in_another_currency_or_in_no_readable_amount';

    /** On an operation that stays open: the provider was asked what became of it and said no, once. */
    public const SAID_NO_ONCE = 'the_provider_says_no_and_is_asked_once_more';

    /** On an attempt: the totals the provider's own answers add up to are not ones this platform would have asked for. */
    public const MORE_WAS_TAKEN = 'more_was_taken_than_was_promised';

    public const MORE_WAS_SENT_BACK = 'more_was_sent_back_than_was_taken';

    public const TAKEN_AFTER_IT_WAS_GIVEN_UP = 'money_was_taken_after_the_promise_was_given_up';

    /** The key of a capture a provider made by itself, with what it had taken in all once it was made. */
    private const TAKEN_BY_THE_PROVIDER = 'taken-by-the-provider-';

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplFigure $figure,
        private readonly RefundPayout $payout,
        private readonly MoneyGivenAnotherWay $recorded,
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
                !$fresh->statusEnum()->isCapturable() || $fresh->isOver() => BnplOperationResult::NOT_CAPTURABLE,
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

    /**
     * Give up what has not been taken of a promise: all of it, or the rest after a part was captured. At most once. Nothing that was taken moves.
     *
     * @param string|null $reason why, where the caller has something to say that is read again later
     */
    public function cancel(
        BnplPaymentAttempt $attempt,
        BnplProvider $provider,
        string $idempotencyKey,
        ?string $reason = null,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        return $this->giveUp(
            attempt: $attempt,
            provider: $provider,
            idempotencyKey: $idempotencyKey,
            isThereAnything: static fn (BnplPaymentAttempt $fresh): bool => $fresh->hasSomethingToGiveUp(),
            reason: $reason,
            requestedBy: $requestedBy,
            requestedByType: $requestedByType,
        );
    }

    /**
     * Give up a payment the customer has not finished, so that they can start another without ever holding two.
     *
     * Only while nothing is promised, which is read under the lock the promise would be recorded under: a customer who agreed a moment ago has a
     * promise, and that one is not taken away by opening a page. And while this has no answer no order is built on the attempt
     * ({@see BnplAuthorisation::claimRelease()}), because the provider may be ending it.
     */
    public function abandon(BnplPaymentAttempt $attempt, BnplProvider $provider, string $idempotencyKey, string $requestedByType): BnplOperationResult
    {
        return $this->giveUp(
            attempt: $attempt,
            provider: $provider,
            idempotencyKey: $idempotencyKey,
            isThereAnything: static fn (BnplPaymentAttempt $fresh): bool => $fresh->statusEnum()->isInFlight(),
            requestedByType: $requestedByType,
        );
    }

    /** @param Closure(BnplPaymentAttempt): bool $isThereAnything is there still what this caller wants given up, read against a LOCKED row */
    private function giveUp(
        BnplPaymentAttempt $attempt,
        BnplProvider $provider,
        string $idempotencyKey,
        Closure $isThereAnything,
        ?string $reason = null,
        ?int $requestedBy = null,
        ?string $requestedByType = null,
    ): BnplOperationResult {
        return $this->perform(
            attempt: $attempt,
            operation: Operation::Cancel,
            amount: '0',
            idempotencyKey: $idempotencyKey,
            reason: $reason,
            requestedBy: $requestedBy,
            requestedByType: $requestedByType,
            refusal: static fn (BnplPaymentAttempt $fresh): ?string => match (true) {
                !$isThereAnything($fresh) => BnplOperationResult::NOTHING_TO_GIVE_UP,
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
        ?NotHandedOver $said = null,
    ): BnplOperationResult {
        $paidFor = $requestedBy === null ? [] : $this->recorded->ordersOf(paymentId: (string) $attempt->payment_request_id);

        return $this->perform(
            attempt: $attempt,
            operation: Operation::Refund,
            amount: $amount,
            idempotencyKey: $idempotencyKey,
            reason: $reason,
            requestedBy: $requestedBy,
            requestedByType: $requestedByType,
            refusal: function (BnplPaymentAttempt $fresh) use ($amount, $idempotencyKey, $paidFor, $said): ?string {
                // First, because both may wait for whoever gives money of the same payment back, and nothing may be read before that is over.
                $judged = $this->recorded->judge(
                    paymentId: (string) $fresh->payment_request_id,
                    orderIds: $paidFor,
                    paid: (string) $fresh->getRawOriginal('captured_amount'),
                    amount: $amount,
                    said: $said,
                );
                $leftOfThePayment = $this->payout->leftToSendOf(
                    paymentId: (string) $fresh->payment_request_id,
                    currency: (string) ($fresh->authorised_currency ?? $fresh->requested_currency),
                );

                $why = match (true) {
                    !BigDecimal::of((string) $fresh->getRawOriginal('captured_amount'))->isPositive() => BnplOperationResult::NOTHING_CAPTURED_TO_REFUND,
                    BigDecimal::of($amount)->isGreaterThan($fresh->refundableRemainder()),
                    $leftOfThePayment !== null && $leftOfThePayment->plus($judged->setFree())->compareTo($amount) < 0 => BnplOperationResult::MORE_THAN_CAPTURED,
                    default => $judged->refusal,
                };
                if ($why === null && $judged->corrected !== [] && $fresh->operations()->where('idempotency_key', $idempotencyKey)->doesntExist()) {
                    $this->recorded->correct(judged: $judged);
                }

                return $why;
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

    /** Whether {@see refund()} would find this money given another way already, and what it would correct. Read without a lock: {@see refund()} asks again. */
    public function judgeTheRefund(BnplPaymentAttempt $attempt, string $amount, ?NotHandedOver $said): MaySendBack
    {
        return $this->recorded->judge(
            paymentId: (string) $attempt->payment_request_id,
            orderIds: $this->recorded->ordersOf(paymentId: (string) $attempt->payment_request_id),
            paid: (string) $attempt->getRawOriginal('captured_amount'),
            amount: $amount,
            said: $said,
        );
    }

    /**
     * Would {@see refund()} send this to the provider, as far as the attempt itself says? Read without a lock and decides nothing: it is for a caller who
     * has something to ask a person first, and {@see refund()} judges it all again.
     */
    public function wouldAskForTheRefund(BnplPaymentAttempt $attempt, string $amount, string $idempotencyKey): bool
    {
        return $this->refusalBeforeAnythingIsRead($attempt, Operation::Refund, $amount, $idempotencyKey) === null
            && BigDecimal::of($amount)->isLessThanOrEqualTo($attempt->refundableRemainder())
            && $attempt->operations()->where('idempotency_key', $idempotencyKey)->doesntExist();
    }

    /**
     * Step 3 on its own: record what the provider says became of an operation, and move the totals when it was done.
     *
     * {@see perform()} ends here, and so does the sweep that asks about a request that never came back -- one writer, because
     * the two can meet: a slow answer arrives while the sweep is already asking. A settled operation is therefore never
     * settled again, whoever brings the second answer.
     *
     * Three readings and no fourth. The answer says it was DONE; it says NO; or it says neither, and then nothing is known,
     * so the row stays as it is and goes on holding its amount. "Done" in money that cannot be counted here is the third: it is
     * known that something moved and not how much, and a guess would be a wrong total for ever.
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

            $moved = $this->amountMovedBy($row, $outcome);

            if ($moved === null) {
                return $this->leaveUncounted($row, $answer);
            }

            $row->update($this->amountToRecord($row, $moved) + $answer + ['state' => BnplAttemptOperation::SUCCEEDED, 'settled_at' => now()]);
            $this->moveTheTotals(attempt: $attempt, operation: $row->operationEnum(), amount: $moved);

            return BnplOperationResult::done($row->refresh());
        }, attempts: 3);
    }

    /**
     * What a provider answers when it is asked, some time later, what became of an operation that has no answer.
     *
     * The same as {@see recordAnswer()} but for a no. The provider was asked in time and this is not that answer: the request itself may still be
     * on its way there, and "there is no such operation" is true until it arrives. So a no gives the held amount back only when the provider says it
     * again, on the next asking, which is a quiet period later.
     */
    public function recordWhatBecameOf(BnplAttemptOperation $operation, BnplProviderOutcome $outcome): BnplOperationResult
    {
        if ($outcome->succeeded() || $operation->last_error_code === self::SAID_NO_ONCE) {
            return $this->recordAnswer($operation, $outcome);
        }

        BnplAttemptOperation::query()->whereKey($operation->getKey())->unanswered()->update([
            'last_error_code' => self::SAID_NO_ONCE,
            'last_error_message' => $outcome->storableErrorMessage(),
        ]);

        return BnplOperationResult::unanswered($operation->refresh());
    }

    /**
     * Record what a provider took of a promise without having been asked: the rest of one nobody captured in time, which it may take for the shop
     * some weeks later, or a part somebody took at the provider's own desk. Until it is on record nothing of it could ever be sent back.
     *
     * A provider names what it has taken in all, so the movement is what that is more than the total here. Not while a capture has no answer: the
     * difference may be that one's, and it has a row of its own to be recorded on.
     *
     * @param string $inAll everything the provider has taken of this promise, in the currency it was authorised in
     */
    public function recordWhatTheProviderTook(BnplPaymentAttempt $attempt, string $inAll): void
    {
        DB::transaction(function () use ($attempt, $inAll): void {
            $fresh = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->getKey());
            $taken = BigDecimal::of($inAll)->minus((string) $fresh->getRawOriginal('captured_amount'));

            if (!$taken->isPositive() || !$fresh->statusEnum()->isCapturable() || $fresh->hasUnanswered(Operation::Capture)) {
                return;
            }

            $capture = $fresh->operations()->create([
                'operation' => Operation::Capture->value,
                'idempotency_key' => self::TAKEN_BY_THE_PROVIDER . $inAll,
                'amount' => (string) $taken,
                'currency' => (string) $fresh->authorised_currency,
                'state' => BnplAttemptOperation::SUCCEEDED,
                'requested_by_type' => 'provider',
                'settled_at' => now(),
            ]);
            $this->moveTheTotals(attempt: $fresh, operation: Operation::Capture, amount: (string) $taken);

            Log::warning('bnpl.a_provider_took_money_of_a_promise_by_itself', [
                'attempt' => $fresh->external_identifier,
                'provider' => $fresh->provider,
                'amount' => $capture->amount,
                'currency' => $capture->currency,
            ]);
        }, attempts: 3);

        $attempt->refresh();
    }

    /** What the provider says this operation moved, what was asked where it names no figure, or null where what it names cannot be counted. */
    private function amountMovedBy(BnplAttemptOperation $row, BnplProviderOutcome $outcome): ?string
    {
        $asked = (string) $row->getRawOriginal('amount');

        if ($row->operationEnum() === Operation::Cancel) {
            return $asked;
        }
        if ($outcome->currency !== null && strcasecmp(trim($outcome->currency), (string) $row->currency) !== 0) {
            return null;
        }

        return match (true) {
            $outcome->amount === null => $asked,
            $this->figure->refusalFor($outcome->amount, (string) $row->currency) !== null => null,
            default => $outcome->amount,
        };
    }

    /** @return array<string, string> the columns an operation takes when the provider moved another figure than the one it was asked for */
    private function amountToRecord(BnplAttemptOperation $row, string $moved): array
    {
        if (BigDecimal::of($moved)->isEqualTo((string) $row->getRawOriginal('amount'))) {
            return [];
        }

        Log::critical('bnpl.a_provider_moved_another_amount_than_was_asked', [
            'operation_id' => $row->getKey(),
            'operation' => $row->operation,
            'asked' => $row->amount,
            'moved' => $moved,
            'currency' => $row->currency,
        ]);

        return [
            'amount' => $moved,
            'last_error_code' => self::MOVED_ANOTHER_AMOUNT,
            'last_error_message' => sprintf('Asked for %s %s. The provider moved %s.', $row->amount, $row->currency, $moved),
        ];
    }

    /** @param array<string, string|null> $answer */
    private function leaveUncounted(BnplAttemptOperation $row, array $answer): BnplOperationResult
    {
        if ($row->last_error_code !== self::ANSWERED_IN_NO_READABLE_MONEY) {
            Log::critical('bnpl.a_provider_moved_money_that_cannot_be_counted', ['operation_id' => $row->getKey(), 'operation' => $row->operation]);
        }

        $row->update([
            'last_error_code' => self::ANSWERED_IN_NO_READABLE_MONEY,
            'last_error_message' => 'The provider did this and named no amount in the currency of the promise. What it moved has to be read at the provider.',
        ] + $answer);

        return BnplOperationResult::unanswered($row);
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
            default => $this->figure->refusalFor($amount, (string) ($attempt->authorised_currency ?? $attempt->requested_currency)),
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
        $captured = BigDecimal::of((string) $attempt->getRawOriginal('captured_amount'));

        if ($operation === Operation::Cancel) {
            // After a partial capture the money that was taken is still the shop's, so the attempt stays what the money makes it: that the rest
            // was given up is on the operation row, and {@see BnplPaymentAttempt::isOver()} reads it there.
            $attempt->update($captured->isPositive() ? [] : ['status' => AttemptStatus::Cancelled->value]);

            return;
        }

        if ($operation === Operation::Refund) {
            $refunded = BigDecimal::of((string) $attempt->getRawOriginal('refunded_amount'))->plus($amount);

            // A refund does NOT move the status. Money that was captured and sent back leaves the attempt captured:
            // what happened to it afterwards is the operation rows' story, and a status that said otherwise would
            // make a fully refunded capture indistinguishable from one that was never taken.
            $attempt->update(['refunded_amount' => (string) $refunded]
                + $this->flag($attempt, $refunded->isGreaterThan($captured) ? self::MORE_WAS_SENT_BACK : null));

            return;
        }

        $captured = $captured->plus($amount);
        $authorised = BigDecimal::of((string) ($attempt->getRawOriginal('authorised_amount') ?? '0'));

        $attempt->update([
            'captured_amount' => (string) $captured,
            'status' => ($captured->isGreaterThanOrEqualTo($authorised) ? AttemptStatus::Captured : AttemptStatus::PartlyCaptured)->value,
        ] + $this->flag($attempt, match (true) {
            $captured->isGreaterThan($authorised) => self::MORE_WAS_TAKEN,
            $attempt->isOver() => self::TAKEN_AFTER_IT_WAS_GIVEN_UP,
            default => null,
        }));
    }

    /**
     * What an attempt says when the provider's own answers add up to totals this platform would never have asked for.
     *
     * @return array<string, string>
     */
    private function flag(BnplPaymentAttempt $attempt, ?string $what): array
    {
        if ($what === null) {
            return [];
        }

        Log::critical('bnpl.the_money_of_a_promise_needs_a_person', ['attempt' => $attempt->external_identifier, 'what' => $what]);

        return ['last_error_code' => $what, 'last_error_message' => 'The provider reported money it was not expected to move. Needs review.'];
    }

    /** Is this the unique key refusing a second identical operation, rather than some other database error? */
    private function isADuplicate(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[1] ?? ''), ['1062', '19'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}

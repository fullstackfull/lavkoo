<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Verifying a buy-now-pay-later promise, and releasing the order on it exactly once (D2-09, second criterion).
 *
 * The criterion in full: "a BNPL order is created only after the provider reports an AUTHORISED payment whose AMOUNT
 * AND CURRENCY MATCH the stored payment". Three obligations, and each is a separate guard here:
 *
 *  1. **only after the provider reports it** -- read server-to-server through {@see BnplProvider::read()}, never from
 *     the body of a notification. A callback is a hint that something happened and is not evidence of what; a
 *     platform that believed one would release an order for whatever amount the caller typed;
 *  2. **authorised** -- {@see AttemptStatus::mayReleaseAnOrder()}, and nothing before it. `Pending` is the provider
 *     still deciding, and an order released then is stock committed against a promise that was never made;
 *  3. **whose amount and currency match the stored payment** -- compared against the frozen `requested_amount` and
 *     `requested_currency` of the attempt row, by exact decimal. A provider answer that does not match sets
 *     {@see AttemptStatus::Mismatch} and releases nothing: the promise is real, so it can be neither ignored nor
 *     acted on, and it needs a person.
 *
 * The currency is compared as a currency and the amount by {@see BigDecimal}, which is the point of not using floats:
 * `10.234` and `10.23` are not the same promise, and on a three-decimal dinan order the difference is 99% of a dinar.
 * There is no tolerance, deliberately. A provider that authorises a different figure has done something this platform
 * did not ask for, and rounding that away is how an undercharge becomes invisible.
 *
 * **Releasing is two marks, for the reason `myfatoorah_payment_attempts` records in its own migration**: flipping
 * `payment_requests.is_paid` is a database write, but the hook creates an order, decrements stock and books a
 * shipment with a courier, and a courier call does not roll back. So `released_at` is claimed here, in a conditional
 * UPDATE under a row lock -- ten simultaneous notifications all reach it, one wins -- and `hook_completed_at` is
 * written by {@see BnplOrderRelease}, which runs the hook, once the order exists. The pair is queryable, so an
 * interrupted release is found rather than inferred.
 */
final class BnplAuthorisation
{
    /** The key of the capture a provider made together with the promise, which nobody here asked for. */
    private const CAPTURED_WITH_THE_PROMISE = 'captured-with-the-promise';

    /** The key of the end a provider put to a promise by itself. Nobody here asked for that either. */
    private const ENDED_BY_THE_PROVIDER = 'ended-by-the-provider';

    private const ANOTHER_PROMISE = 'the_answer_is_about_another_promise';

    private const PAID_ELSEWHERE = 'already_paid_elsewhere';

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplFigure $figure,
        private readonly BnplSettlement $settlement,
    ) {
    }

    /**
     * Ask about an attempt whatever it has come to: {@see verify()} while the provider still decides it, and once it has, whether what it promised
     * still stands. For whoever brings news without knowing what it is -- a notification, the sweep, a person who presses "ask again".
     *
     * A confirmed promise is not moved by a reading that is behind, so {@see verify()} leaves it alone. But a provider can end one: it lapses, the
     * provider withdraws it, the customer cancels it there. That is recorded the way every end of a promise is, as an operation, with the provider
     * named as the one who asked for it. The order is not touched: what happens to goods nobody pays for any more is a person's decision, and
     * {@see BnplOrderDesk::whyItMayNotGoOut()} keeps them from leaving meanwhile.
     *
     * It can also have taken some of the money by itself, and that is recorded as the capture it is
     * ({@see BnplSettlement::recordWhatTheProviderTook()}).
     */
    public function askAgain(BnplPaymentAttempt $attempt, BnplProvider $provider): ?BnplPaymentAttempt
    {
        if (!$this->mode->isOn() || !$this->isNoLongerTheProvidersToSay($attempt)) {
            return $this->verify($attempt, $provider);
        }
        if (!$this->mayHaveEndedAtTheProvider($attempt)) {
            return $attempt;
        }

        $outcome = $this->ask($attempt, $provider);

        if ($outcome === null) {
            return null;
        }

        if ($outcome->providerReference !== null && $outcome->providerReference !== $attempt->provider_reference) {
            return $attempt;
        }

        $taken = $this->takenSoFar($outcome);
        if ($taken !== null && strcasecmp((string) $outcome->currency, (string) $attempt->authorised_currency) === 0) {
            $this->settlement->recordWhatTheProviderTook($attempt, inAll: $taken);
        }

        return in_array($outcome->status, [AttemptStatus::Cancelled, AttemptStatus::Expired, AttemptStatus::Failed], true)
            ? $this->recordThatItEnded($attempt, $outcome)
            : $attempt;
    }

    /** Not while a capture or a cancel is out: what the provider says then may be the answer to that, and it has a row of its own to be recorded on. */
    private function mayHaveEndedAtTheProvider(BnplPaymentAttempt $attempt): bool
    {
        return $attempt->hasSomethingToGiveUp() && !$attempt->hasUnanswered(Operation::Capture) && !$attempt->hasUnanswered(Operation::Cancel);
    }

    private function recordThatItEnded(BnplPaymentAttempt $attempt, BnplProviderOutcome $outcome): BnplPaymentAttempt
    {
        DB::transaction(function () use ($attempt, $outcome): void {
            $fresh = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->getKey());

            if (!$this->mayHaveEndedAtTheProvider($fresh)) {
                return;
            }

            $fresh->operations()->create([
                'operation' => Operation::Cancel->value,
                'idempotency_key' => self::ENDED_BY_THE_PROVIDER,
                'amount' => '0',
                'currency' => (string) ($fresh->authorised_currency ?? $fresh->requested_currency),
                'state' => BnplAttemptOperation::SUCCEEDED,
                'requested_by_type' => 'provider',
                'last_error_code' => $outcome->storableErrorCode() ?? $outcome->status->value,
                'last_error_message' => $outcome->storableErrorMessage(),
                'settled_at' => now(),
            ]);

            // What was taken before the end is still the shop's, and an attempt that was captured in part stays that.
            $fresh->update(BigDecimal::of((string) $fresh->getRawOriginal('captured_amount'))->isPositive() ? [] : ['status' => $outcome->status->value]);

            Log::critical('bnpl.a_provider_ended_a_confirmed_promise', [
                'attempt' => $fresh->external_identifier,
                'provider' => $fresh->provider,
                'says' => $outcome->status->value,
                'reference' => $fresh->provider_reference,
            ]);
        }, attempts: 3);

        return $attempt->refresh();
    }

    /**
     * Ask the provider what it says about this attempt, and move the attempt to what the answer allows.
     *
     * Returns the attempt as it now stands, or null when no answer came back: nothing was learned then, nothing is written, and
     * the caller has to see to it that the question is asked again. It does NOT release the order: a caller that wants that
     * hands the attempt to {@see BnplOrderRelease::release()} afterwards, because verification is safe to repeat and releasing is
     * not, and a single method doing both could not be retried by a sweep.
     */
    public function verify(BnplPaymentAttempt $attempt, BnplProvider $provider): ?BnplPaymentAttempt
    {
        if (!$this->mode->isOn() || $this->isNoLongerTheProvidersToSay($attempt)) {
            return $attempt;
        }

        $outcome = $this->ask($attempt, $provider);

        return $outcome === null ? null : $this->recordWhatTheProviderSays($attempt, $outcome);
    }

    /** What the provider says about this attempt: asked by its own reference, or by ours where the answer that carried it was lost. */
    public function ask(BnplPaymentAttempt $attempt, BnplProvider $provider): ?BnplProviderOutcome
    {
        return BnplAnswer::to(
            question: static fn (): BnplProviderOutcome => $attempt->provider_reference === null
                ? $provider->find((string) $attempt->external_identifier)
                : $provider->read((string) $attempt->provider_reference),
            logged: 'bnpl.an_attempt_could_not_be_read',
            about: ['attempt' => $attempt->external_identifier, 'provider' => $attempt->provider],
        );
    }

    /**
     * Move the attempt to what the provider's own answer allows.
     *
     * Under a lock on the attempt, and asked again there whether the answer may still move it: two readings of one promise can be
     * on their way at once -- a notification, the customer's return, the sweep -- and the one that was sent first and comes
     * back last must not take a confirmed promise back to "still deciding".
     */
    public function recordWhatTheProviderSays(BnplPaymentAttempt $attempt, BnplProviderOutcome $outcome): BnplPaymentAttempt
    {
        DB::transaction(function () use ($attempt, $outcome): void {
            $fresh = BnplPaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->getKey());

            if ($this->isNoLongerTheProvidersToSay($fresh)) {
                return;
            }

            // The provider's name for the promise is learnt here, from its first answer about it, however late that comes. One name is one
            // promise: an answer that carries the name of another attempt's is not about this attempt.
            $isAboutAnother = $fresh->provider_reference === null && $this->isAnotherAttempts($outcome->providerReference);
            $fresh->provider_reference ??= $isAboutAnother ? null : $outcome->providerReference;

            if ($outcome->status->mayReleaseAnOrder()) {
                $mismatch = $this->mismatchIn($fresh, $outcome);
                $mismatch === null ? $this->recordThePromise($fresh, $outcome) : $this->recordTheMismatch($fresh, $outcome, $mismatch);

                return;
            }

            $this->recordThatNothingIsPromised($fresh, $isAboutAnother ? BnplProviderOutcome::failed(
                code: self::ANOTHER_PROMISE,
                message: 'The provider answered this start with a payment that belongs to another attempt.',
            ) : $outcome);
        }, attempts: 3);

        return $attempt->refresh();
    }

    private function isAnotherAttempts(?string $providerReference): bool
    {
        return $providerReference !== null && BnplPaymentAttempt::query()->where('provider_reference', $providerReference)->exists();
    }

    private function recordThatNothingIsPromised(BnplPaymentAttempt $attempt, BnplProviderOutcome $outcome): void
    {
        $attempt->update([
            // `created` is this platform's word for a row whose provider has not been called, and this provider has just answered.
            'status' => ($outcome->status === AttemptStatus::Created ? AttemptStatus::Pending : $outcome->status)->value,
            'expires_at' => $outcome->expiresAt ?? $attempt->expires_at,
            'last_error_code' => $outcome->storableErrorCode(),
            'last_error_message' => $outcome->storableErrorMessage(),
        ]);
    }

    /**
     * Why this provider answer is not this attempt's promise, or null when it is.
     *
     * The order of the checks is the order a reader needs them: a missing figure is a different problem from a wrong
     * one, and reporting "amount does not match" for an answer that carried no amount would send somebody looking
     * for a rounding error.
     */
    public function mismatchIn(BnplPaymentAttempt $attempt, BnplProviderOutcome $outcome): ?string
    {
        if ($outcome->amount === null || !is_numeric($outcome->amount)) {
            return 'the_provider_named_no_readable_amount';
        }
        if ($outcome->currency === null || trim($outcome->currency) === '') {
            return 'the_provider_named_no_currency';
        }
        if (strtoupper($outcome->currency) !== strtoupper((string) $attempt->requested_currency)) {
            return 'the_authorised_currency_is_not_the_one_requested';
        }
        if (!BigDecimal::of($outcome->amount)->isEqualTo((string) $attempt->getRawOriginal('requested_amount'))) {
            return 'the_authorised_amount_is_not_the_one_requested';
        }
        if ($outcome->providerReference !== null && $outcome->providerReference !== $attempt->provider_reference) {
            return self::ANOTHER_PROMISE;
        }
        if ($attempt->provider_reference === null) {
            // A promise nobody can name again can never be captured, given up or refunded.
            return 'the_provider_named_no_reference_for_its_promise';
        }

        $taken = $this->takenSoFar($outcome);
        if ($outcome->status->saysMoneyWasTaken() && ($taken === null || BigDecimal::of($taken)->isGreaterThan($outcome->amount))) {
            // Money was taken and nobody could say how much, so nothing of it could ever be sent back.
            return 'the_provider_took_money_and_did_not_say_how_much';
        }

        return null;
    }

    /** How much the provider says it has taken of the promise so far, or null when it took nothing or names no figure money can be counted by. */
    private function takenSoFar(BnplProviderOutcome $outcome): ?string
    {
        $taken = $outcome->capturedAmount ?? ($outcome->status === AttemptStatus::Captured ? $outcome->amount : null);

        return $taken === null || $this->figure->refusalFor($taken, (string) $outcome->currency) !== null ? null : $taken;
    }

    /**
     * May a reading of the provider still move this attempt?
     *
     * Not once the promise is confirmed: a later refusal for an attempt this platform has already confirmed is a stale notice and
     * not a reversal, because the provider's own cancel or expiry arrives as an operation with its own record. Not once the
     * promise is over: a reading that is behind the cancel would bring back a promise nobody is owed. And not once it is a
     * person's for a reason no reading takes away: money was taken with it, or its payment was paid by something else.
     */
    private function isNoLongerTheProvidersToSay(BnplPaymentAttempt $attempt): bool
    {
        return $attempt->statusEnum()->isLockedAgainstDowngrade()
            || $attempt->last_error_code === self::PAID_ELSEWHERE
            || BigDecimal::of((string) ($attempt->getRawOriginal('captured_amount') ?? '0'))->isPositive()
            || $attempt->isOver();
    }

    private function recordThePromise(BnplPaymentAttempt $attempt, BnplProviderOutcome $outcome): void
    {
        $attempt->update([
            'status' => $outcome->status->value,
            'authorised_amount' => $outcome->amount,
            'authorised_currency' => strtoupper((string) $outcome->currency),
            'authorised_at' => $attempt->authorised_at ?? now(),
            'expires_at' => $outcome->expiresAt ?? $attempt->expires_at,
            'last_error_code' => null,
            'last_error_message' => null,
        ]);

        $taken = $this->takenSoFar($outcome);

        if ($taken !== null) {
            $this->recordTheCaptureThatCameWithIt($attempt, $taken);
            // What was taken says whether anything is left, and not the word the provider used for it.
            $attempt->update(['status' => (BigDecimal::of($taken)->isEqualTo($outcome->amount) ? AttemptStatus::Captured : AttemptStatus::PartlyCaptured)->value]);
        }
    }

    /**
     * A provider that takes money together with the promise has made a capture, and it is recorded as one: what may be sent
     * back is measured against what was captured, so an attempt that only SAID captured could never be refunded.
     *
     * Once for an attempt, whoever brings the news and however often: the row is the memory, and the total moves only with it.
     */
    private function recordTheCaptureThatCameWithIt(BnplPaymentAttempt $attempt, string $taken): void
    {
        $capture = $attempt->operations()->firstOrCreate(
            ['operation' => Operation::Capture->value, 'idempotency_key' => self::CAPTURED_WITH_THE_PROMISE],
            [
                'amount' => $taken,
                'currency' => (string) $attempt->authorised_currency,
                'state' => BnplAttemptOperation::SUCCEEDED,
                'requested_by_type' => 'provider',
                'settled_at' => now(),
            ],
        );

        if ($capture->wasRecentlyCreated) {
            $attempt->update(['captured_amount' => (string) BigDecimal::of((string) $attempt->getRawOriginal('captured_amount'))->plus($taken)]);
        }
    }

    /**
     * A promise that is not the one that was asked for, and with it whatever was already taken: money the customer has lost has to be on record
     * before anybody can send it back. What was promised is not recorded as authorised, because nothing may be taken on the strength of it.
     */
    private function recordTheMismatch(BnplPaymentAttempt $attempt, BnplProviderOutcome $outcome, string $mismatch): void
    {
        $this->flagTheMismatch($attempt, $mismatch);

        $isMoneyOfThisPromise = $mismatch !== self::ANOTHER_PROMISE && $attempt->provider_reference !== null;
        $taken = $this->takenSoFar($outcome);

        if ($isMoneyOfThisPromise && $taken !== null && preg_match('/^[A-Z]{3}$/iD', (string) $outcome->currency) === 1) {
            $attempt->update(['authorised_currency' => strtoupper((string) $outcome->currency)]);
            $this->recordTheCaptureThatCameWithIt($attempt, $taken);
        }
    }

    private function flagTheMismatch(BnplPaymentAttempt $attempt, string $mismatch): void
    {
        Log::error('bnpl.authorisation_does_not_match_the_request', [
            'attempt' => $attempt->external_identifier,
            'provider' => $attempt->provider,
            'reason' => $mismatch,
        ]);

        $attempt->update([
            'status' => AttemptStatus::Mismatch->value,
            'last_error_code' => $mismatch,
            'last_error_message' => 'The provider authorised an amount or a currency this payment did not ask for. Needs review before anything is shipped.',
        ]);
    }

    /**
     * Claim the right to create this attempt's order, once, and mark the payment paid through this promise: the provider's reference
     * and the gateway go onto the payment row in the same statement, because they are what the order is stamped with and what the
     * one-order-per-payment rule looks an existing order up by ({@see \App\Services\Payments\OneOrderPerPayment}).
     *
     * @return array{claimed: bool, already: bool, reason: string}
     */
    public function claimRelease(BnplPaymentAttempt $attempt): array
    {
        if (!$this->mode->isOn()) {
            return ['claimed' => false, 'already' => false, 'reason' => BnplOperationResult::NOT_SWITCHED_ON];
        }
        if (!$attempt->statusEnum()->mayReleaseAnOrder()) {
            return ['claimed' => false, 'already' => false, 'reason' => 'only_an_authorised_promise_may_release_an_order'];
        }

        // The fast path for the case a provider makes common -- a repeated notification about an order already
        // placed -- so the repeats do not each take a row lock.
        if ($attempt->released_at !== null && $attempt->hook_completed_at !== null) {
            return ['claimed' => false, 'already' => true, 'reason' => 'this_order_has_already_been_created'];
        }

        return DB::transaction(function () use ($attempt): array {
            /** @var BnplPaymentAttempt|null $locked */
            $locked = BnplPaymentAttempt::query()->whereKey($attempt->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return ['claimed' => false, 'already' => false, 'reason' => 'the_attempt_no_longer_exists'];
            }
            if ($locked->released_at !== null) {
                return ['claimed' => false, 'already' => true, 'reason' => 'another_delivery_has_already_claimed_this_release'];
            }
            if ($locked->isOver() || $locked->hasUnanswered(Operation::Cancel)) {
                // Over, or being ended at this moment for all anybody here knows, and an order cannot be taken back.
                return ['claimed' => false, 'already' => false, 'reason' => 'the_promise_is_over_or_is_being_given_up'];
            }

            $request = DB::table('payment_requests')->where('id', $locked->payment_request_id)->lockForUpdate()->first();

            if ($request === null) {
                return ['claimed' => false, 'already' => false, 'reason' => 'the_payment_request_no_longer_exists'];
            }

            // The promise matches what was ASKED; this asks whether what was asked is still what the stored payment says.
            $requested = (string) $locked->getRawOriginal('requested_amount');
            if (!(new BnplStoredPayment($request))->isWhatWasRequested($requested, (string) $locked->requested_currency)) {
                $this->flagTheMismatch($locked, 'the_stored_payment_is_not_the_one_this_promise_was_asked_for');

                return ['claimed' => false, 'already' => false, 'reason' => 'the_stored_payment_is_not_the_one_this_promise_was_asked_for'];
            }

            /*
             * Conditional on `is_paid = 0`, which is the database guarantee rather than a check-then-act: several
             * simultaneous deliveries all reach this line, one UPDATE affects a row and the rest affect none.
             */
            $won = DB::table('payment_requests')
                ->where('id', $locked->payment_request_id)
                ->where('is_paid', 0)
                ->update([
                    'is_paid' => 1,
                    'transaction_id' => $locked->provider_reference,
                    'payment_method' => $locked->provider,
                    'updated_at' => now(),
                ]);

            if ($won === 0) {
                /*
                 * Paid by something else: another attempt at this order, or another gateway. Real money may still
                 * have been promised through THIS attempt, so it is flagged rather than dropped -- a double payment
                 * is a refund case, not a no-op.
                 */
                Log::error('bnpl.the_order_was_already_paid_by_something_else', [
                    'attempt' => $locked->external_identifier,
                    'payment_request_id' => $locked->payment_request_id,
                ]);

                $locked->update([
                    'status' => AttemptStatus::Mismatch->value,
                    'last_error_code' => self::PAID_ELSEWHERE,
                    'last_error_message' => 'This order was already paid by another payment. Needs review for a possible double charge.',
                ]);

                return ['claimed' => false, 'already' => true, 'reason' => 'this_order_was_already_paid_by_another_payment'];
            }

            $locked->update(['released_at' => now()]);

            return ['claimed' => true, 'already' => false, 'reason' => 'claimed'];
        }, attempts: 3);
    }
}

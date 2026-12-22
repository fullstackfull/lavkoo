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

    private const ANOTHER_PROMISE = 'the_answer_is_about_another_promise';

    public function __construct(private readonly BnplMode $mode)
    {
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
                $mismatch === null ? $this->recordThePromise($fresh, $outcome) : $this->flagTheMismatch($fresh, $mismatch);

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

        return null;
    }

    /**
     * May a reading of the provider still move this attempt?
     *
     * Not once the promise is confirmed: a later refusal for an attempt this platform has already confirmed is a stale notice and
     * not a reversal, because the provider's own cancel or expiry arrives as an operation with its own record. And not once this
     * platform gave the promise up itself: a reading that is behind the cancel would bring back a promise nobody is owed.
     */
    private function isNoLongerTheProvidersToSay(BnplPaymentAttempt $attempt): bool
    {
        return $attempt->statusEnum()->isLockedAgainstDowngrade()
            || ($attempt->statusEnum() === AttemptStatus::Cancelled && $attempt->operations()
                ->where('operation', Operation::Cancel->value)
                ->where('state', BnplAttemptOperation::SUCCEEDED)
                ->exists());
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

        if ($outcome->status === AttemptStatus::Captured) {
            $this->recordTheCaptureThatCameWithIt($attempt);
        }
    }

    /**
     * A provider that takes the money together with the promise has made a capture, and it is recorded as one: what may be sent
     * back is measured against what was captured, so an attempt that only SAID captured could never be refunded.
     */
    private function recordTheCaptureThatCameWithIt(BnplPaymentAttempt $attempt): void
    {
        $everything = (string) $attempt->getRawOriginal('authorised_amount');

        $attempt->operations()->create([
            'operation' => Operation::Capture->value,
            'idempotency_key' => self::CAPTURED_WITH_THE_PROMISE,
            'amount' => $everything,
            'currency' => (string) $attempt->authorised_currency,
            'state' => BnplAttemptOperation::SUCCEEDED,
            'settled_at' => now(),
        ]);
        $attempt->update(['captured_amount' => $everything]);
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
                    'last_error_code' => 'already_paid_elsewhere',
                    'last_error_message' => 'This order was already paid by another payment. Needs review for a possible double charge.',
                ]);

                return ['claimed' => false, 'already' => true, 'reason' => 'this_order_was_already_paid_by_another_payment'];
            }

            $locked->update(['released_at' => now()]);

            return ['claimed' => true, 'already' => false, 'reason' => 'claimed'];
        }, attempts: 3);
    }
}

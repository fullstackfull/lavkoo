<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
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
 * shipment with a courier, and a courier call does not roll back. So `released_at` is claimed in a conditional UPDATE
 * under a row lock -- ten simultaneous notifications all reach it, one wins -- and `hook_completed_at` records that
 * the hook finished. The pair is queryable, so an interrupted release is found rather than inferred.
 */
final class BnplAuthorisation
{
    public function __construct(private readonly BnplMode $mode)
    {
    }

    /**
     * Ask the provider what it says about this attempt, and move the attempt to what the answer allows.
     *
     * Returns the attempt as it now stands. It does NOT release the order: a caller that wants that calls
     * {@see release()} afterwards, because verification is safe to repeat and releasing is not, and a single method
     * doing both could not be retried by a sweep.
     */
    public function verify(BnplPaymentAttempt $attempt, BnplProvider $provider): BnplPaymentAttempt
    {
        if (!$this->mode->isOn() || $attempt->provider_reference === null) {
            return $attempt;
        }

        // A promise already verified is not re-read down. A later refusal for an attempt this platform has already
        // confirmed is a stale notice, not a reversal: the provider's own cancel or expiry arrives as an operation
        // with its own record.
        if ($attempt->statusEnum()->isLockedAgainstDowngrade()) {
            return $attempt;
        }

        $outcome = $provider->read((string) $attempt->provider_reference);

        if (!$outcome->status->mayReleaseAnOrder()) {
            $attempt->update([
                'status' => $outcome->status->value,
                'last_error_code' => $outcome->errorCode,
                'last_error_message' => $outcome->errorMessage,
            ]);

            return $attempt->refresh();
        }

        $mismatch = $this->mismatchIn($attempt, $outcome);

        if ($mismatch !== null) {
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

            return $attempt->refresh();
        }

        $attempt->update([
            'status' => $outcome->status->value,
            'authorised_amount' => $outcome->amount,
            'authorised_currency' => strtoupper((string) $outcome->currency),
            'authorised_at' => $attempt->authorised_at ?? now(),
            'expires_at' => $outcome->expiresAt ?? $attempt->expires_at,
            'last_error_code' => null,
            'last_error_message' => null,
        ]);

        return $attempt->refresh();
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
            return 'the_answer_is_about_another_promise';
        }

        return null;
    }

    /**
     * Claim the right to create this attempt's order, once.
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

            /*
             * Conditional on `is_paid = 0`, which is the database guarantee rather than a check-then-act: several
             * simultaneous deliveries all reach this line, one UPDATE affects a row and the rest affect none.
             */
            $won = DB::table('payment_requests')
                ->where('id', $locked->payment_request_id)
                ->where('is_paid', 0)
                ->update(['is_paid' => 1, 'updated_at' => now()]);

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

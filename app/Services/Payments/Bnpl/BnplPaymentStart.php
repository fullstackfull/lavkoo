<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentTransactionRecord;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Starts a buy-now-pay-later payment: from one stored `payment_requests` row to the provider's own page (D2-09, first and second criterion).
 *
 * **Everything is decided here, on the server, at this moment.** A checkout page offered the method some minutes ago and this address can be
 * opened again tomorrow, so whether the method may be used is asked again ({@see BnplEligibility}), about the amount and the currency of the
 * stored row, in the market that row was stamped with, and through the account it was stamped with, which must still be the one that market sells
 * through. Nothing the request carries is read. What is asked for is then frozen on the attempt, and that frozen figure is what an authorisation is
 * compared with.
 *
 * **The row comes before the call.** The attempt is written, with the identifier this platform chose for it, and only then is the provider
 * asked. A start whose answer is lost is therefore a row that the sweep can ask about by that identifier ({@see BnplReconciliation}), and
 * nobody has been given its address, so the customer may try again at once.
 *
 * **A payment may be started more than once, and only one of them is open at the provider at a time.** A customer who comes back and presses again
 * gets the page they were on, if the provider still has it; if the provider has decided meanwhile, they get the decision; and only when an earlier
 * attempt is over is there a next one, under a number and an identifier of its own. One that is still open and has no page any more is given up at
 * the provider first ({@see BnplSettlement::abandon()}): a customer who agreed to the old one in another window would owe the money twice. Should
 * two of them end in a promise all the same -- a start whose answer was lost can -- they pay for one order: the first releases it and the second is
 * flagged for a person ({@see BnplAuthorisation::claimRelease()}).
 */
final class BnplPaymentStart
{
    /** Attempts at one payment before it is refused: a customer who left the provider's page ten times goes back to the checkout. */
    public const MOST_ATTEMPTS = 10;

    public const NOT_TO_BE_PAID_THIS_WAY = 'this_payment_was_not_started_to_be_paid_later';

    public const NO_LONGER_THE_SAME = 'this_payment_was_paid_or_changed_while_it_was_being_started';

    public const TOO_MANY = 'this_payment_has_been_tried_too_many_times';

    public const NOT_ANSWERED = 'the_provider_did_not_answer_the_start';

    public const NO_ADDRESS = 'the_provider_named_no_secure_address_for_its_page';

    /** The key an open payment nobody can go back to is given up under. */
    private const OPENED_AGAIN = 'opened-again';

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplEligibility $eligibility,
        private readonly BnplAdapters $adapters,
        private readonly BnplAuthorisation $authorisation,
        private readonly BnplSettlement $settlement,
        private readonly BnplPurchaseReader $purchases,
        private readonly PaymentAccountBinding $accounts,
    ) {
    }

    public function start(PaymentRequest $payment): BnplStartResult
    {
        if (!$this->mode->concerns((string) $payment->payment_method) || $payment->attribute !== BnplMode::PAYS_FOR) {
            return $this->refuse($payment, self::NOT_TO_BE_PAID_THIS_WAY);
        }

        $earlier = $this->attemptsAt($payment);
        $decided = $earlier->first(static fn (BnplPaymentAttempt $attempt): bool => self::isDecided($attempt));
        $open = $earlier->first(static fn (BnplPaymentAttempt $attempt): bool => $attempt->provider_reference !== null && $attempt->statusEnum()->isInFlight());

        if ($decided !== null) {
            return $this->toTheReturnPageOf($decided);
        }

        $itsPage = null;

        if ($open !== null) {
            $adapter = $this->adapters->of($open);
            $outcome = $adapter === null ? null : $this->authorisation->ask($open, $adapter);

            // The customer may have agreed on that page already, and a second promise is not asked for until somebody can say.
            if ($outcome === null || self::isDecided($this->authorisation->recordWhatTheProviderSays($open, $outcome))) {
                return $this->toTheReturnPageOf($open);
            }

            $itsPage = $open->statusEnum()->isInFlight() ? $this->pageIn($outcome) : null;

            if ($open->statusEnum()->isInFlight() && $itsPage === null && !$this->isGivenUp($open, $adapter)) {
                return $this->toTheReturnPageOf($open);
            }
        }

        return $this->startFor($payment, $itsPage);
    }

    /** Asked of the provider, and true only on its word: until it says so the customer may still agree to this one. */
    private function isGivenUp(BnplPaymentAttempt $open, BnplProvider $adapter): bool
    {
        return $this->settlement->abandon($open, $adapter, self::OPENED_AGAIN, requestedByType: 'system')->isDone();
    }

    /** @param string|null $itsPage the page of an attempt that is still open at the provider, to go back to instead of asking for another */
    private function startFor(PaymentRequest $payment, ?string $itsPage): BnplStartResult
    {
        $asked = new BnplStoredPayment($payment);
        $gateway = (string) $payment->payment_method;
        $stamp = $this->accounts->of(payment: $payment);
        $market = StorefrontCountry::of((string) $stamp?->market);
        $account = $this->accounts->accountOf(payment: $payment);

        $refusal = $this->eligibility->refusalFor($gateway, $market, $asked->currency, $asked->amount)
            ?? ($account?->is($this->eligibility->accountOf($gateway, $market)) ? null : BnplEligibility::NO_ACCOUNT);

        if ($refusal !== null) {
            return $this->refuse($payment, $refusal);
        }

        $purchase = $this->purchases->of($payment, $asked);

        if (is_string($purchase)) {
            return $this->refuse($payment, $purchase);
        }

        if ($itsPage !== null) {
            return BnplStartResult::sendTo($itsPage);
        }

        // Made before the attempt is written: a row that says the provider was asked, and nobody was, is asked about for a week.
        $adapter = $this->adapters->through($gateway, $account);

        if ($adapter === null) {
            return $this->refuse($payment, BnplEligibility::NO_ADAPTER);
        }

        $attempt = $this->claimTheNextAttempt($payment, $asked, $stamp, $account);

        return is_string($attempt) ? $this->refuse($payment, $attempt) : $this->askTheProvider($payment, $attempt, $adapter, $purchase);
    }

    /**
     * The next attempt at this payment, written before anybody is asked for anything; or why there may be none.
     *
     * Under a lock on the payment's own row, which is the row the release of an order locks as well. So of two that are opened together each
     * gets a number of its own, and neither is written for a payment that was paid, or for a figure that changed, while the basket was read.
     */
    private function claimTheNextAttempt(
        PaymentRequest $payment,
        BnplStoredPayment $asked,
        PaymentTransactionRecord $stamp,
        PaymentGatewayAccount $account,
    ): BnplPaymentAttempt|string {
        return DB::transaction(function () use ($payment, $asked, $stamp, $account): BnplPaymentAttempt|string {
            $row = DB::table('payment_requests')->where('id', $payment->id)->lockForUpdate()->first();

            if ($row === null || (int) $row->is_paid === 1 || !(new BnplStoredPayment($row))->isWhatWasRequested($asked->amount, $asked->currency)) {
                return self::NO_LONGER_THE_SAME;
            }

            $number = 1 + (int) BnplPaymentAttempt::query()->where('payment_request_id', $payment->id)->max('attempt_number');

            return $number > self::MOST_ATTEMPTS ? self::TOO_MANY : BnplPaymentAttempt::query()->create([
                'provider' => strtolower((string) $payment->payment_method),
                'payment_request_id' => (string) $payment->id,
                'attempt_number' => $number,
                'external_identifier' => str_replace('-', '', (string) $payment->id) . '-' . $number,
                'storefront_country' => $stamp->market,
                'requested_amount' => $asked->amount,
                'requested_currency' => $asked->currency,
                'status' => AttemptStatus::Created->value,
                'mode' => (string) $account->environment,
                'platform' => $payment->payment_platform,
            ]);
        }, attempts: 3);
    }

    private function askTheProvider(
        PaymentRequest $payment,
        BnplPaymentAttempt $attempt,
        BnplProvider $adapter,
        BnplPurchase $purchase,
    ): BnplStartResult {
        $intent = new BnplPaymentIntent(
            paymentRequestId: (string) $payment->id,
            storefrontCountry: StorefrontCountry::of((string) $attempt->storefront_country),
            amount: (string) $attempt->requested_amount,
            currency: (string) $attempt->requested_currency,
            returnUrl: $this->returnPageOf($attempt),
            purchase: $purchase,
            isMadeInTheApp: $payment->payment_platform === 'app',
        );

        $outcome = BnplAnswer::to(
            question: static fn (): BnplProviderOutcome => $adapter->start($intent, (string) $attempt->external_identifier),
            logged: 'bnpl.a_start_was_not_answered',
            about: ['attempt' => $attempt->external_identifier, 'provider' => $attempt->provider],
        );

        if ($outcome === null) {
            return $this->refuse($payment, self::NOT_ANSWERED);
        }

        $page = $this->pageIn($outcome);
        $attempt = $this->authorisation->recordWhatTheProviderSays($attempt, $this->asAStart($outcome, $page));

        return match (true) {
            self::isDecided($attempt) => $this->toTheReturnPageOf($attempt),
            $attempt->statusEnum()->isInFlight() => BnplStartResult::sendTo((string) $page),
            default => $this->refuse($payment, (string) $attempt->last_error_code),
        };
    }

    /**
     * What the answer to a start comes to: with a page the customer is on their way to it, and an open payment without one is a payment nobody
     * could ever finish, so it is closed here and the customer may choose again.
     */
    private function asAStart(BnplProviderOutcome $outcome, ?string $page): BnplProviderOutcome
    {
        if (!$outcome->status->isInFlight()) {
            return $outcome;
        }

        return new BnplProviderOutcome(
            status: $page === null ? AttemptStatus::Failed : AttemptStatus::Redirected,
            providerReference: $outcome->providerReference,
            errorCode: $page === null ? self::NO_ADDRESS : null,
            errorMessage: $page === null ? 'The provider accepted the payment and gave no https address to send the customer to.' : null,
            expiresAt: $outcome->expiresAt,
        );
    }

    private function pageIn(BnplProviderOutcome $outcome): ?string
    {
        return str_starts_with((string) $outcome->redirectUrl, 'https://') ? $outcome->redirectUrl : null;
    }

    /** Confirmed, or confirmed for something this payment did not ask for: either way no second promise is asked for. */
    private static function isDecided(BnplPaymentAttempt $attempt): bool
    {
        return $attempt->statusEnum()->mayReleaseAnOrder() || $attempt->statusEnum() === AttemptStatus::Mismatch;
    }

    /** @return Collection<int, BnplPaymentAttempt> the attempts at this payment so far, the latest first */
    private function attemptsAt(PaymentRequest $payment): Collection
    {
        return BnplPaymentAttempt::query()->where('payment_request_id', $payment->id)->orderByDesc('attempt_number')->get();
    }

    private function toTheReturnPageOf(BnplPaymentAttempt $attempt): BnplStartResult
    {
        return BnplStartResult::sendTo($this->returnPageOf($attempt));
    }

    private function returnPageOf(BnplPaymentAttempt $attempt): string
    {
        return route('bnpl.return', ['reference' => $attempt->external_identifier]);
    }

    /** Said in the log, because the customer is only told that the payment did not go through. */
    private function refuse(PaymentRequest $payment, string $refusal): BnplStartResult
    {
        Log::warning('bnpl.a_payment_was_not_started', [
            'payment_request_id' => $payment->id,
            'provider' => $payment->payment_method,
            'reason' => $refusal,
        ]);

        return BnplStartResult::refused($refusal);
    }
}

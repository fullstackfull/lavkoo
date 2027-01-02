<?php

namespace App\Services\Payments\Bnpl\Connectors;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Payments\PaymentState;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentAttempt;
use App\Services\Payments\Bnpl\BnplAdapters;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOrderRelease;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Facades\DB;

/**
 * Where an attempt of the engine and the ledger of promises meet. One is the payment: which account, for how much, and whether its money is whole. The other
 * is the promise: what was taken of it, given up and given back. They name each other, the promise carrying the id of the attempt as its identifier.
 *
 * **Four things are kept apart.** A promise is `AUTHORISED` and releases the order. Money taken on delivery is a capture of the ledger. The attempt is
 * `COLLECTED` when all of it was taken, which is said from here and never by the word of a provider. What is paid out to the shop later is settlement and is
 * read from the provider's statement. What the customer owes the provider in instalments is none of them and is written nowhere.
 */
final class PromisesOfTheEngine
{
    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplAdapters $adapters,
        private readonly BnplAuthorisation $authorisation,
        private readonly BnplOrderRelease $release,
        private readonly PaymentAttempts $attempts,
        private readonly PaymentConnectors $connectors,
        private readonly EngineTables $tables,
        private readonly AttemptRegister $register,
    ) {
    }

    /**
     * Something was heard of an attempt. A promise is read once more, through the account it was made with, and its order is released: the same guards and
     * the same single claim as for a payment that never met the engine. Heard again it does what was left undone, and nothing twice.
     */
    public function heardOf(PaymentAttempt $attempt): void
    {
        if (!$this->mode->concerns((string) $attempt->gateway) || !$this->connectors->connector((string) $attempt->gateway) instanceof PromiseConnector) {
            return;
        }

        $promise = $this->promiseOf(attemptId: (string) $attempt->id);

        if ($attempt->state === PaymentState::AUTHORISED) {
            $this->keep(promise: $promise ?? $this->begin(attempt: $attempt));
        } elseif ($promise !== null && in_array($attempt->state, [PaymentState::CANCELLED, PaymentState::EXPIRED, PaymentState::FAILED], true)) {
            $this->ask(promise: $promise);
        }
    }

    /** All of a promise was taken: the money of its attempt is whole. Nothing for a promise that never met the engine. */
    public function wasTakenWhole(BnplPaymentAttempt $promise): void
    {
        $attempt = $this->tables->has('payment_attempts') ? PaymentAttempt::query()->find($promise->external_identifier) : null;

        if ($attempt === null || $attempt->state->isMoneyTaken()) {
            return;
        }

        $this->attempts->hear(attempt: $attempt->toAttempt(), answer: new ProviderAnswer(
            state: PaymentState::COLLECTED,
            reference: $promise->provider_reference,
            units: $this->connectors->connector($attempt->gateway)?->amount(amount: (string) $promise->authorised_amount, currency: (string) $promise->authorised_currency)->units,
            currency: $promise->authorised_currency,
            said: 'all_of_the_promise_was_taken',
        ));
    }

    private function keep(BnplPaymentAttempt $promise): void
    {
        if ($promise->hook_completed_at === null) {
            $verified = $this->ask(promise: $promise);

            if ($verified?->statusEnum()->mayReleaseAnOrder() !== true) {
                return;
            }
            $this->release->release($verified);
        }

        $this->sayThatItWasCarriedOut(promise: $promise->refresh());
    }

    private function ask(BnplPaymentAttempt $promise): ?BnplPaymentAttempt
    {
        $adapter = $this->adapters->of($promise);

        return $adapter === null ? null : $this->authorisation->askAgain($promise, $adapter);
    }

    private function begin(PaymentAttempt $attempt): BnplPaymentAttempt
    {
        return BnplPaymentAttempt::query()->createOrFirst(['external_identifier' => (string) $attempt->id], [
            'provider' => $attempt->gateway,
            'payment_request_id' => $attempt->payment_request_id,
            'attempt_number' => 1,
            'storefront_country' => StorefrontCountry::of((string) $attempt->market),
            'requested_amount' => $attempt->amount,
            'requested_currency' => $attempt->currency,
            'provider_reference' => $attempt->provider_reference,
            'status' => AttemptStatus::Pending->value,
            'mode' => $attempt->environment,
            'platform' => $attempt->channel,
        ]);
    }

    private function promiseOf(string $attemptId): ?BnplPaymentAttempt
    {
        return BnplPaymentAttempt::query()->where('external_identifier', $attemptId)->first();
    }

    /** The order stands, so the attempt is found by it and another payment for the same thing waits for nothing. */
    private function sayThatItWasCarriedOut(BnplPaymentAttempt $promise): void
    {
        if ($promise->hook_completed_at !== null) {
            $this->register->carriedOutOnAPromise(
                attemptId: (string) $promise->external_identifier,
                orderGroupId: DB::table('orders')->where('transaction_ref', $promise->provider_reference)->value('order_group_id'),
            );
        }
    }
}

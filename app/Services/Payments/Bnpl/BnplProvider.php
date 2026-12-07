<?php

namespace App\Services\Payments\Bnpl;

/**
 * What a buy-now-pay-later provider has to be able to do for this platform (D2-09).
 *
 * **Nothing implements this, deliberately, and that is the honest state of the work.** Which provider, in which
 * markets, on whose merchant account is the owner's **Q-09**, and the written per-market confirmation is **Q-33**.
 * Writing a Tabby or a Tamara adapter before those are answered would mean inventing an HTTP contract from a
 * provider's public marketing pages and then calling it an integration -- and a guessed endpoint that takes real
 * money is worse than no endpoint.
 *
 * What this interface IS for: it is the seam, and defining it is what let everything on this side of it be built,
 * driven and tested. The state machine, the attempt ledger, the per-operation idempotency, the amount-range half of
 * eligibility and the order release all sit above it and are exercised by a double in
 * `tests/Feature/Payments/Bnpl`. When Q-09 is answered, an adapter is a class that implements these five methods and
 * a configuration entry; no table, no state, no guarantee and no test above it has to change.
 *
 * Every method answers with a {@see BnplProviderOutcome} rather than throwing for a refusal. A provider saying no is
 * an ordinary answer that has to be RECORDED against the operation, and an exception is how a recorded refusal
 * becomes a lost one. A transport failure -- no answer at all -- is the one case that throws, because the operation
 * row stays `requested` and the provider may yet have acted.
 */
interface BnplProvider
{
    /** The gateway key this adapter serves, lower-case, as the capability register and the catalogue name it. */
    public function gateway(): string;

    /**
     * Start a payment: hand the provider what is being bought and for how much, and get back where to send the
     * customer. `$externalIdentifier` is this platform's idempotency key for the attempt, and the provider is
     * expected to echo it in every notification about it.
     */
    public function start(BnplPaymentIntent $intent, string $externalIdentifier): BnplProviderOutcome;

    /**
     * What the provider says about one promise, asked server-to-server and never taken from a callback's body.
     * This is the only source an authorisation may be verified from.
     */
    public function read(string $providerReference): BnplProviderOutcome;

    /**
     * Take some or all of what was authorised. `$idempotencyKey` is the operation row's own key, chosen before this
     * is called, and the provider is required to treat two calls carrying one key as one capture.
     */
    public function capture(string $providerReference, string $amount, string $currency, string $idempotencyKey): BnplProviderOutcome;

    /** Give up an authorisation without taking anything. Idempotent on `$idempotencyKey`, as capture is. */
    public function cancel(string $providerReference, string $idempotencyKey): BnplProviderOutcome;

    /** Send back some or all of what was captured. Idempotent on `$idempotencyKey`, as capture is. */
    public function refund(string $providerReference, string $amount, string $currency, string $idempotencyKey, ?string $reason = null): BnplProviderOutcome;
}

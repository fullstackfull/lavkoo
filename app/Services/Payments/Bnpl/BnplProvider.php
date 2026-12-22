<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\Operation;
use App\Models\PaymentGatewayAccount;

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
 * driven and tested. The payment start, the state machine, the attempt ledger, the per-operation idempotency,
 * eligibility, the order release and the sweep all sit above it and are exercised by a double in
 * `tests/Feature/Payments/Bnpl`. When Q-09 is answered, an adapter is a class that implements these methods, one
 * container binding ({@see BnplAdapters}) and configuration; no table, no state, no guarantee and no test above it has
 * to change.
 *
 * Five of the methods MOVE something and three only ASK. The three exist because every one of the five can be sent and
 * never answered, and the only honest way to learn what became of it is to ask the provider about a key that was
 * written down before it was sent. An adapter must never move money from inside one of the three.
 *
 * Every method answers with a {@see BnplProviderOutcome} rather than throwing for a refusal. A provider saying no is
 * an ordinary answer that has to be RECORDED against the operation, and an exception is how a recorded refusal
 * becomes a lost one. A transport failure -- no answer at all -- is the one case that throws, because the operation
 * row stays `requested` and the provider may yet have acted. How each status is read:
 *
 *   `Failed`                        the provider says no: nothing happened, and what was held for it is free again
 *   `Created`, `Redirected`,
 *   `Pending`                       it has not decided, or cannot say yet: nothing is concluded and it is asked again
 *   the status the question
 *   was after                       it happened. `Cancelled` for a cancel; `PartlyCaptured` or `Captured` for a capture
 *                                   and for a refund, which leaves the promise captured
 */
interface BnplProvider
{
    /** The gateway key this adapter serves, lower-case, as the capability register and the catalogue name it. */
    public function gateway(): string;

    /**
     * The same adapter, speaking through one company's merchant account. Each market sells through a company of its own, so a payment is
     * started, read, captured and refunded with the credentials of the account it was started against: every method below is asked of what
     * this answers. The credentials are {@see \App\Services\Payments\GatewayAccountSecrets}' to open, and are never logged.
     */
    public function through(PaymentGatewayAccount $account): self;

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
     * The same answer as {@see read()}, for a start that never came back: asked by the identifier this platform chose before
     * it called, because the provider's own reference is what the lost answer would have carried. The outcome has to name that
     * reference. `Failed` means the provider has no such payment; `Pending` means it cannot be asked this way or cannot say yet.
     */
    public function find(string $externalIdentifier): BnplProviderOutcome;

    /**
     * Take some or all of what was authorised. `$idempotencyKey` is the operation row's own key, chosen before this
     * is called, and the provider is required to treat two calls carrying one key as one capture.
     */
    public function capture(string $providerReference, string $amount, string $currency, string $idempotencyKey): BnplProviderOutcome;

    /** Give up an authorisation without taking anything. Idempotent on `$idempotencyKey`, as capture is. */
    public function cancel(string $providerReference, string $idempotencyKey): BnplProviderOutcome;

    /** Send back some or all of what was captured. Idempotent on `$idempotencyKey`, as capture is. */
    public function refund(string $providerReference, string $amount, string $currency, string $idempotencyKey, ?string $reason = null): BnplProviderOutcome;

    /**
     * What became of one capture, cancel or refund that was asked under this key and never answered. Answers what the operation
     * itself would have: `Failed` when the provider has no record of it or refused it, `Pending` when it cannot say yet.
     */
    public function readOperation(string $providerReference, Operation $operation, string $idempotencyKey): BnplProviderOutcome;
}

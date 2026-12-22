<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Log;

/**
 * Whether a customer's return from a gateway may settle their payment (D2-11).
 *
 * A return is a request made by the customer's browser. It carries whatever the browser carries, and the browser is not the gateway. So two things, in
 * this order, before anything is settled:
 *
 *   1. The return is signed, and the signature checks out against a secret only this shop and the gateway hold — the account's own secret when the
 *      payment was taken through a company account, otherwise the platform settings row, which is what every payment uses today. A gateway with NO
 *      configured secret verifies nothing: an unsigned return and a return signed with an empty key are the same thing, and that thing is refused.
 *
 *   2. When the owner has turned confirmation on, the server asks the gateway itself what became of the transaction, and settles only on the gateway's
 *      own "paid" with the amount and currency of the stored payment. A return the server cannot confirm — a timeout, an unreachable gateway, a
 *      transaction the gateway does not know — settles nothing and fails nothing.
 *
 *   3. And that answer is about THIS payment: the reference we gave the gateway when the payment started, which it reports back, is the id of the
 *      payment being settled. The signature cannot carry this, because it is the account's and not the payment's. An answer that reports no reference
 *      is not a match: the gateway is asked once more, by our own reference, and the SAME transaction has to come back.
 *
 * The refusal is the default of each step: this answers "not confirmed" unless a step positively says otherwise.
 *
 * Settling once is not this class's job and is not duplicated here: App\Services\Payments\GatewayConfirmations holds the gateway's own reference in a
 * register under a unique key, so a confirmed return that is replayed settles nothing further.
 */
#[Singleton]
final class GatewayReturnVerification
{
    public function __construct(private readonly PaymentAccountBinding $binding)
    {
    }

    /** Whether the server asks the gateway for this gateway's returns. Off by default: a return is read exactly as it is today. */
    public function confirmsWithGateway(string $gateway): bool
    {
        return (bool) config('gcc.storefronts.payment_accounts.confirm_returns')
            && app(GatewayAccountRegistry::class)->covers(gateway: $gateway);
    }

    /**
     * The secret this gateway's returns are signed with: the account's own when the payment carries one, else the platform row's.
     *
     * @param callable():?string $platformSecret what the gateway reads today, called only when there is no account secret
     */
    public function signingSecret(PaymentRequest|array|null $payment, string $name, callable $platformSecret): ?string
    {
        $account = $this->binding->accountOf(payment: $payment);

        if ($account !== null) {
            return app(GatewayAccountSecrets::class)->read(account: $account, name: $name);
        }

        $secret = $platformSecret();

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /**
     * Whether a signature over this string is the gateway's.
     *
     * Constant time, and false whenever there is no secret to compare against: a missing secret would otherwise make `hash_hmac` key the digest with an
     * empty string, which anybody can compute, so "not configured" would read as "signed by the gateway".
     */
    public function signatureHolds(string $algorithm, string $signedString, ?string $provided, ?string $secret): bool
    {
        if (!is_string($secret) || $secret === '' || !is_string($provided) || trim($provided) === '') {
            return false;
        }

        return hash_equals(hash_hmac($algorithm, $signedString, $secret), trim($provided));
    }

    /**
     * What the gateway itself says about the transaction this return names.
     *
     * Unknown while confirmation is off for this gateway, so a caller may ask unconditionally and get the answer that changes nothing.
     */
    public function confirm(PaymentRequest|array|null $payment, string $gateway, string $reference): GatewayTransactionState
    {
        if (!$this->confirmsWithGateway(gateway: $gateway)) {
            return GatewayTransactionState::unknown();
        }

        $inquiry = $this->inquiryFor(gateway: $gateway);
        $account = $this->binding->accountOf(payment: $payment);

        if ($inquiry === null || !$inquiry->canAsk(account: $account)) {
            Log::warning('gateway.return_cannot_be_confirmed', ['gateway' => $gateway, 'account' => $account?->id]);

            return GatewayTransactionState::unknown();
        }

        $state = $inquiry->transaction(account: $account, reference: $reference);

        if ($state->isUnknown() && !$state->isOpen()) {
            return $state;
        }

        if (trim((string) $state->merchantReference) === '') {
            // A transaction that is not concluded settles nothing whoever it belongs to, so whose it is need not be asked yet.
            return $state->isOpen()
                ? $state
                : $this->answerToOurReference(inquiry: $inquiry, account: $account, returned: $state, payment: $payment, gateway: $gateway);
        }

        return $this->namesThisPayment(state: $state, payment: $payment, gateway: $gateway) ? $state : GatewayTransactionState::unknown();
    }

    /**
     * Whether the payment the gateway names is THIS payment.
     *
     * The signature on a return is the ACCOUNT's, not the payment's, and the return's own identifiers are the gateway's -- Paymob's `order` is
     * Paymob's order id, never the reference we gave the intention. Two customers topping up the same amount in the same market is ordinary rather
     * than contrived, so a matching amount says nothing about whose money it is. What does is the reference WE gave the intention, which the
     * gateway's own answer reports back (`special_reference` out, `merchant_order_id` back) and which a browser cannot choose.
     *
     * A mismatch is UNKNOWN rather than refused, because what became of another payment says nothing about this one.
     */
    private function namesThisPayment(GatewayTransactionState $state, PaymentRequest|array|null $payment, string $gateway): bool
    {
        $named = trim((string) $state->merchantReference);
        $ours = $this->idOf(payment: $payment);

        if ($ours !== null && strcasecmp($named, $ours) === 0) {
            return true;
        }

        Log::warning('gateway.confirmation_names_another_payment', ['gateway' => $gateway, 'payment' => $ours, 'named' => $named]);

        return false;
    }

    /**
     * What the gateway says when it is asked by our own reference, after an answer about the returned transaction that names no payment (D2-11).
     *
     * The field is the gateway's to send, so its absence is neither "this payment's" nor "another payment's". It is a question, and there is one more
     * way to put it: the inquiry a recovery sweep settles by. Asked once. The transaction is this payment's when the same transaction comes back with
     * the same outcome, and that second answer, which IS about our reference, is the one whose amount and currency are then judged.
     *
     * Anything else leaves the payment unknown. The money may have moved, so nothing is settled and nothing is failed on it; the log names both ends
     * for a person, and the sweep asks again by the same reference.
     */
    private function answerToOurReference(
        GatewayTransactionInquiry $inquiry,
        ?PaymentGatewayAccount $account,
        GatewayTransactionState $returned,
        PaymentRequest|array|null $payment,
        string $gateway,
    ): GatewayTransactionState {
        $ours = $this->idOf(payment: $payment);
        $transaction = trim((string) $returned->reference);
        $ofOurs = $ours === null ? GatewayTransactionState::unknown() : $inquiry->transactionOfOurReference(account: $account, ourReference: $ours);

        if ($ofOurs->outcome === $returned->outcome && trim((string) $ofOurs->reference) === $transaction) {
            return $ofOurs;
        }

        Log::warning('gateway.confirmation_names_no_payment', [
            'gateway' => $gateway,
            'payment' => $ours,
            'transaction' => $transaction,
            'transaction_of_our_reference' => $ofOurs->reference,
        ]);

        return GatewayTransactionState::open(reference: $transaction);
    }

    /** This payment's own id, which is the reference the intention was created with, in either shape a caller holds the payment in. */
    private function idOf(PaymentRequest|array|null $payment): ?string
    {
        $id = is_array($payment) ? ($payment['id'] ?? null) : ($payment->id ?? null);

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }

    /** Which implementation asks this gateway, or null for a gateway nothing can ask. */
    private function inquiryFor(string $gateway): ?GatewayTransactionInquiry
    {
        $class = (array) config('gcc.storefronts.payment_accounts.inquiries', []);
        $resolved = $class[$gateway] ?? null;

        return is_string($resolved) && is_subclass_of($resolved, GatewayTransactionInquiry::class) ? app($resolved) : null;
    }
}

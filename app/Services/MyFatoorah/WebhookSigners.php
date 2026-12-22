<?php

namespace App\Services\MyFatoorah;

use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\PaymentAccountBinding;

/**
 * Whose secret a delivery at the platform-wide address was signed with, and which payments that signature may speak for.
 *
 * MyFatoorah signs a delivery with the secret of the merchant account the payment belongs to. The platform-wide address hears from more than one
 * merchant: from the platform's own, and from a company's whose payment was given no address of its own or whose address no longer answers. So a
 * signature is asked two questions and not one:
 *
 *   WHO SIGNED IT -- the platform, a company, or nobody known here? Asked before anything the body names is looked up, so a delivery nobody here
 *   can vouch for costs no read of a payment.
 *
 *   MAY THAT SIGNATURE SPEAK FOR THIS PAYMENT -- was it made with the secret of the very account that took it? A merchant is told about its own
 *   payments and about no others, so a delivery signed with one account's secret says nothing about another's, the platform's own secret included.
 *
 * Neither answer depends on whether company accounts are switched on: which merchant took a payment was settled when the payment started.
 */
final class WebhookSigners
{
    public function __construct(
        private readonly GatewayConfigRepository $platform,
        private readonly WebhookSignatureVerifier $verifier,
        private readonly GatewayAccountRegistry $accounts,
        private readonly GatewayAccountSecrets $secrets,
        private readonly PaymentAccountBinding $binding,
    ) {
    }

    /** Was this delivery signed by the platform's own merchant account? */
    public function isThePlatform(array $payload, ?string $signature): bool
    {
        $config = $this->platform->get();

        if ($this->verifier->verify($payload, $signature, $config->webhookSecret)) {
            return true;
        }

        // The signature did not check out against the active mode's secret. Try the other mode's: a
        // store that has just switched test→live can still be receiving deliveries for invoices created
        // moments earlier under the other key, and dropping those would strand real payments.
        $other = $this->platform->forMode($config->mode === 'live' ? 'test' : 'live');

        if ($other->hasWebhookSecret() && $this->verifier->verify($payload, $signature, $other->webhookSecret)) {
            return true;
        }

        return $this->signatureRequirementWaived($config->mode);
    }

    /**
     * The company account whose secret signed this delivery, whatever its status is now, or null when no company registered here did: an account
     * disabled after a payment started is still the account that payment is confirmed by.
     */
    public function companyBehind(array $payload, ?string $signature): ?PaymentGatewayAccount
    {
        return $this->accounts->everyAccountOf(gateway: GatewayConfigRepository::KEY)
            ->first(fn (PaymentGatewayAccount $account): bool => $this->isSignedBy(account: $account, payload: $payload, signature: $signature));
    }

    /**
     * Was this delivery signed by the merchant account that took this payment?
     *
     * A payment that names no company account is the platform's. One whose account holds no webhook secret is spoken for by nobody: its customer's
     * return and the reconciliation sweep confirm it, and neither rests on a signature. Nor does anybody speak for one whose account is gone, which
     * nothing confirms until that account is there again.
     */
    public function speakFor(?PaymentRequest $payment, array $payload, ?string $signature): bool
    {
        $accountId = $this->binding->of(payment: $payment)?->accountId;

        if ($accountId === null) {
            return $this->isThePlatform(payload: $payload, signature: $signature);
        }

        $account = $this->accounts->ofRecord(id: $accountId);

        return $account !== null && $this->isSignedBy(account: $account, payload: $payload, signature: $signature);
    }

    private function isSignedBy(PaymentGatewayAccount $account, array $payload, ?string $signature): bool
    {
        return $this->verifier->verify($payload, $signature, $this->secrets->webhookSecret(account: $account));
    }

    /**
     * Is the signature requirement waived for this delivery?
     *
     * Only ever in sandbox, and only for the platform's own account. The switch exists so a sandbox
     * integration can be debugged when the portal's secure key has not been set up yet; on a live account
     * it does nothing at all, however it is configured. An accepted-unsigned production webhook is an open
     * door to marking orders paid, and that must not be reachable by an environment variable.
     */
    private function signatureRequirementWaived(string $mode): bool
    {
        if ($mode === 'live') {
            return false;
        }

        return !(bool) config('myfatoorah.webhook.require_signature', true);
    }
}

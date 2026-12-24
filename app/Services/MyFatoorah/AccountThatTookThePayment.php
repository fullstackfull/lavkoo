<?php

namespace App\Services\MyFatoorah;

use App\Enums\MyFatoorah\AccountRefusal;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Container\Attributes\Singleton;

/**
 * Which merchant account a call about this payment is made through (GCC-21, D2-07, D2-15): the one the payment is stamped with.
 *
 * The one place that is decided, and every call asks it: the start of a payment (PaymentInitiationService), its verification, the lookup
 * of an invoice nobody told us about and the reconciliation sweep (PaymentVerificationService), and its refund (RefundService). So the
 * company that sold is the company that collects, and the money goes back out of the merchant account it came in on.
 *
 * **It is read off the payment's own stamp and never chosen afresh.** An account edited, disabled or left behind by its market since the
 * payment started is still the account that took the money. What the stamp froze -- the country, the environment, the gateway -- is read
 * from the stamp, and what must be current to be of any use -- the key and the webhook secret -- is read from the account's row.
 *
 * **A payment with no stamp is the platform's.** That is every payment placed while company accounts are off, every payment of a market
 * with no account of its own, and so every Saudi payment of today: it goes through the platform's one settings row, in the mode it was
 * started in, exactly as it always has.
 *
 * **Where the stamped account cannot be used the call is REFUSED, with a reason, and nothing is sent.** Its row is gone, it holds no key,
 * it is another gateway's, or no host is listed for its country. The platform's account is another company's merchant: started there the
 * sale would be collected by the wrong company, asked there the provider would answer "no such payment" about a payment that exists, and
 * refunded there the money would leave the wrong company's balance.
 */
#[Singleton]
final class AccountThatTookThePayment
{
    public function __construct(
        private readonly GatewayConfigRepository $platform,
        private readonly PaymentAccountBinding $binding,
        private readonly GatewayAccountRegistry $accounts,
        private readonly CompanyConnection $companies,
    ) {
    }

    /** The connection every later call about this attempt is made on. */
    public function connectionFor(MyFatoorahPaymentAttempt $attempt): GatewayConfig|AccountRefused
    {
        return $this->stampedConnection(payment: $attempt->paymentRequest()) ?? $this->platform->forMode((string) $attempt->mode);
    }

    /** The connection of the company account this payment is stamped with, the reason it cannot be used, or null for a payment that names none. */
    public function stampedConnection(?PaymentRequest $payment): GatewayConfig|AccountRefused|null
    {
        $stamp = $this->binding->of(payment: $payment);

        if ($stamp?->accountId === null) {
            return null;
        }

        $account = $this->accounts->ofRecord(id: $stamp->accountId);

        if ($account === null) {
            return new AccountRefused(reason: AccountRefusal::AccountGone, accountId: $stamp->accountId);
        }

        if (PaymentGatewayCatalog::canonicalKey($stamp->gateway ?? (string) $account->gateway) !== GatewayConfigRepository::KEY) {
            return new AccountRefused(reason: AccountRefusal::AnotherGateway, accountId: $stamp->accountId);
        }

        return $this->companies->of(account: $account, country: $stamp->market, environment: $stamp->environment);
    }
}

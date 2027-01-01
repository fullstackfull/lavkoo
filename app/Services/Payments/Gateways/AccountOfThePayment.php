<?php

namespace App\Services\Payments\Gateways;

use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Support\Facades\Log;

/**
 * Whose account a gateway that runs on a controller of its own is called through for one payment: from its start to the last question about it.
 *
 * The route its attempt was frozen with comes first, then the account it was stamped with. A payment with neither is the shop's own, and runs on the
 * settings of the shop as it always has. One whose account is gone, is another gateway's, or lacks a credential is refused: the settings of the shop are
 * another merchant's, which would take the money for the wrong company or answer that it knows no such payment.
 */
final class AccountOfThePayment
{
    public function __construct(
        private readonly OpensAccounts $accounts,
        private readonly PaymentAccountBinding $stamps,
        private readonly ?PaymentAttempts $attempts = null,
    ) {
    }

    /** The account of this payment, or the reason there is none to call with. */
    public function of(string $gateway, PaymentRequest $payment): AccountInUse|WhoseAccount
    {
        $attempt = $this->attempts?->ofPayment(paymentRequestId: (string) $payment->id);
        if ($attempt?->route->accountId !== null) {
            return $this->usable(account: $this->accounts->ofAttempt(attempt: $attempt), gateway: $gateway, environment: $attempt->route->environment, payment: $payment);
        }

        $stamp = $this->stamps->of(payment: $payment);
        if ($stamp?->accountId === null) {
            return WhoseAccount::TheShops;
        }

        return $this->usable(account: $this->accounts->ofRecord(id: $stamp->accountId), gateway: $gateway, environment: $stamp->environment, payment: $payment);
    }

    private function usable(?AccountInUse $account, string $gateway, ?string $environment, PaymentRequest $payment): AccountInUse|WhoseAccount
    {
        $isIts = $account !== null
            && PaymentGatewayCatalog::canonicalKey($account->gateway) === PaymentGatewayCatalog::canonicalKey($gateway)
            && in_array($environment, [null, $account->environment], true);

        if ($isIts) {
            return $account;
        }

        Log::critical('gateway.account_of_the_payment_cannot_be_used', ['gateway' => $gateway, 'payment' => $payment->id, 'account' => $account?->id]);

        return WhoseAccount::NobodysToUse;
    }
}

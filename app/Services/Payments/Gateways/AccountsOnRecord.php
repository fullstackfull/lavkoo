<?php

namespace App\Services\Payments\Gateways;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;

/** The accounts of `payment_gateway_accounts`, opened one at a time. One that lacks a credential its gateway needs is not opened at all. */
final class AccountsOnRecord implements OpensAccounts
{
    public function __construct(
        private readonly GatewayAccountRegistry $registry,
        private readonly GatewayAccountSecrets $secrets,
        private readonly MerchantAccounts $merchants,
    ) {
    }

    public function ofAttempt(Attempt $attempt): ?AccountInUse
    {
        $account = $attempt->route->accountId === null ? null : $this->ofRecord(id: $attempt->route->accountId);
        $isTheFrozenOne = $account?->gateway === $attempt->route->gateway && $account->environment === $attempt->route->environment;

        return $isTheFrozenOne ? $account : null;
    }

    public function ofRecord(int $id): ?AccountInUse
    {
        $account = $this->registry->ofRecord(id: $id);

        return $account === null ? null : $this->opened(account: $account);
    }

    private function opened(PaymentGatewayAccount $account): ?AccountInUse
    {
        $needed = GatewayAccountSecrets::neededForAPayment(gateway: (string) $account->gateway);

        return array_diff($needed, $this->secrets->namesHeld(account: $account)) === [] ? $this->merchants->open(account: $account) : null;
    }
}

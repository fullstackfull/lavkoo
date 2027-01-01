<?php

namespace App\Services\Payments\Engine\Accounts;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\Local\OpensTheAccountOfAnAttempt;
use Illuminate\Container\Attributes\Singleton;

/** Opens the accounts of `payment_gateway_accounts` one at a time. One that lacks a key its gateway needs is not opened at all. */
#[Singleton]
final class AccountsOnRecord implements OpensAccounts, OpensTheAccountOfAnAttempt
{
    public function __construct(
        private readonly MerchantAccounts $accounts,
        private readonly GatewayAccountRegistry $registry,
        private readonly EngineTables $tables,
    ) {
    }

    public function of(Attempt $attempt): ?AccountInUse
    {
        return $this->ofAttempt(attempt: $attempt);
    }

    public function ofAttempt(Attempt $attempt): ?AccountInUse
    {
        $route = $attempt->route;
        $account = $route->accountId === null ? null : $this->ofRecord(accountId: $route->accountId);
        $isTheFrozenOne = $account?->gateway === $route->gateway
            && $account->environment === $route->environment
            && ($route->externalMerchant === null || $account->externalMerchant === $route->externalMerchant);

        return $isTheFrozenOne ? $account : null;
    }

    /** Read from the table each time, and not remembered: keys that were renewed are the keys of the next call, in every process. */
    public function ofRecord(int $accountId): ?AccountInUse
    {
        return $this->opened(account: $this->tables->has('payment_gateway_accounts') ? PaymentGatewayAccount::query()->find($accountId) : null);
    }

    public function ofNotificationToken(string $gateway, string $token): ?AccountInUse
    {
        $account = $this->registry->byWebhookToken(token: $token);

        return $account?->gateway === $gateway ? $this->opened(account: $account) : null;
    }

    private function opened(?PaymentGatewayAccount $account): ?AccountInUse
    {
        return $account === null || $this->accounts->missing(account: $account) !== [] ? null : $this->accounts->open(account: $account);
    }
}

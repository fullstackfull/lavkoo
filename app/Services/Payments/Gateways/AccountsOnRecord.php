<?php

namespace App\Services\Payments\Gateways;

use App\Models\PaymentGatewayAccount;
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

    public function ofNotificationToken(string $gateway, string $token): ?AccountInUse
    {
        $account = $this->registry->byWebhookToken(token: $token);

        return $account?->gateway === $gateway ? $this->opened(account: $account) : null;
    }

    private function opened(PaymentGatewayAccount $account): ?AccountInUse
    {
        $gateway = (string) $account->gateway;
        $credentials = [];
        foreach (GatewayAccountSecrets::namesOf(gateway: $gateway) as $name) {
            $credentials[$name] = $this->secrets->read(account: $account, name: $name);
        }
        $credentials[GatewayAccountSecrets::WEBHOOK_SECRET] = $this->secrets->webhookSecret(account: $account);
        $credentials = array_filter($credentials, is_string(...));

        if (array_diff(GatewayAccountSecrets::neededForAPayment(gateway: $gateway), array_keys($credentials)) !== []) {
            return null;
        }

        return new AccountInUse(
            id: (int) $account->id,
            gateway: $gateway,
            environment: GatewayAccountRegistry::environment((string) $account->environment),
            region: null,
            externalMerchant: null,
            credentials: $credentials,
        );
    }
}

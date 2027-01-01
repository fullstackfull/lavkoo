<?php

namespace App\Services\Payments\Engine;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\CountsAsItsAccount;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\ExactAmount;
use Illuminate\Container\Attributes\Singleton;

/** An amount in the unit its provider counts in. An account is opened for it only where the coin depends on the account. */
#[Singleton]
final class CountsTheUnits
{
    public function __construct(private readonly PaymentConnectors $connectors, private readonly MerchantAccounts $accounts)
    {
    }

    /**
     * Null for a gateway without a connector, which counts on a controller of its own.
     *
     * @throws AmountNotExact
     */
    public function of(string $gateway, string $amount, string $currency, ?PaymentGatewayAccount $account): ?ExactAmount
    {
        $connector = $this->connectors->connector($gateway);

        return $connector instanceof CountsAsItsAccount && $account !== null
            ? $connector->amountFor(account: $this->accounts->open(account: $account), amount: $amount, currency: $currency)
            : $connector?->amount(amount: $amount, currency: $currency);
    }
}

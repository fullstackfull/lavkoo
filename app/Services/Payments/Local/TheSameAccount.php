<?php

namespace App\Services\Payments\Local;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;

/** Whether the account a connector was handed is the one this attempt was started through. Another one is never asked about it, whatever the settings say now. */
final class TheSameAccount
{
    /** Null where it is, else in one word what differs. */
    public static function differenceBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        $route = $attempt->route;

        return match (true) {
            $account->gateway !== $route->gateway => 'another_gateway',
            $account->id !== $route->accountId => 'another_account',
            $account->environment !== $route->environment => 'another_environment',
            $account->region !== $route->region => 'another_region',
            $account->externalMerchant !== null && $route->externalMerchant !== null && $account->externalMerchant !== $route->externalMerchant => 'another_merchant',
            default => null,
        };
    }
}

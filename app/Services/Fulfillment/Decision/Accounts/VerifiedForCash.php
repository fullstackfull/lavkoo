<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;

/**
 * Did somebody verify how this account pays out the cash it collects? For an account of a company that is set up in the centre the proof of its role
 * "cash at the door" is that verification, and there is no second answer. Torod, and the M5AZN account that stood before, keep the setting of their own page.
 */
final readonly class VerifiedForCash
{
    public function __construct(private StandingOfAccounts $standing)
    {
    }

    public function isVerified(ProviderConfig $account, ?string $service = null): bool
    {
        return self::isAskedOfTheRole($account) ? $this->standing->ofConfig($account)->isVerifiedForCash($service) : $account->bool('cod_verified');
    }

    public static function isAskedOfTheRole(ProviderConfig $account): bool
    {
        return $account->isFurther() || $account->provider->code() === OtoAccounts::CODE;
    }
}

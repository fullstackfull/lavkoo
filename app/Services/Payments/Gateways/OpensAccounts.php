<?php

namespace App\Services\Payments\Gateways;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;

/**
 * A merchant account with its credentials open. Null means that the account cannot be used, and whoever asked refuses: it is never a reason to go on
 * with the settings of the shop or with another account.
 */
interface OpensAccounts
{
    public function ofAttempt(Attempt $attempt): ?AccountInUse;

    /** Whatever its status is now: a payment is asked about and given back through the account it was started with. */
    public function ofRecord(int $id): ?AccountInUse;

    /** The account whose own notification address carries this token. */
    public function ofNotificationToken(string $gateway, string $token): ?AccountInUse;
}

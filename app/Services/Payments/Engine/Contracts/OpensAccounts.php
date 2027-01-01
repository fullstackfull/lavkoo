<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;

/**
 * A merchant account with its credentials open. Null means that it cannot be used, and whoever asked refuses: it is never a reason to go on with the
 * settings of the shop or with another account. Nothing of what was opened is written down.
 */
interface OpensAccounts
{
    /** The very account the attempt was started through, whatever became of it since. */
    public function ofAttempt(Attempt $attempt): ?AccountInUse;

    /** Whatever its status is now: a payment is asked about and given back through the account it was started with. */
    public function ofRecord(int $accountId): ?AccountInUse;

    /** The account whose own notification address carries this token. */
    public function ofNotificationToken(string $gateway, string $token): ?AccountInUse;
}

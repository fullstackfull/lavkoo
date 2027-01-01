<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ExactAmount;

/** A connector whose smallest coin differs from one account to the next, as it does between two terminals. Any other counts by its currency alone. */
interface CountsAsItsAccount
{
    /** Throws where this account has no coin for it, and the account is then not offered. */
    public function amountFor(AccountInUse $account, string $amount, string $currency): ExactAmount;
}

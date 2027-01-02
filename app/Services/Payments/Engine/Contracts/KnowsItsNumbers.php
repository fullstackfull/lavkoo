<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;

/** A connector whose accounts hold a number for each way to pay. The engine fills it in where the shop wrote none, and no client ever names it. */
interface KnowsItsNumbers
{
    /**
     * Every way this account has a number for in this currency, with the number as `integration`. What is not here cannot be paid with at this account.
     * Read from the account alone: nobody is asked.
     *
     * @return list<ChosenWay>
     */
    public function ways(AccountInUse $account, string $currency): array;
}

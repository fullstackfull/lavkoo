<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;

/** A connector that can be started with a plan the customer chose. Without it no plan is taken, because nobody could ask whether it still stands. */
interface AsksAboutPlans
{
    /**
     * Does the provider offer the plan of this attempt now, at this account and for this amount? Asked right before the start. No is an answer; throw
     * where there was none, and nothing is sent.
     */
    public function stillOffers(AccountInUse $account, Attempt $attempt): bool;
}

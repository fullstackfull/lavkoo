<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;

/** A connector whose account has to record what its terminal takes before anything may be sent through it. */
interface KnowsWhatItsTerminalTakes
{
    /** Whether the currency and the unit of the terminal are recorded as the connector needs them. */
    public function isItsTerminalRecorded(AccountInUse $account): bool;
}

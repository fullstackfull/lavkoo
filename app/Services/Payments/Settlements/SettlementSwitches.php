<?php

namespace App\Services\Payments\Settlements;

use App\Services\Platform\Policy;
use Illuminate\Support\Facades\Schema;

/** The switches of this part. Both are off as they ship: nothing is written, read or shown, and a payment never waits for either. */
final class SettlementSwitches
{
    /** What each payment is expected to bring is written down and laid beside the statements. */
    public const KEPT = 'settlements_of_gateways_are_kept';

    /** The running costs take the fee of a payment from its settlement. */
    public const COSTS = 'fees_of_payments_come_from_their_settlement';

    public function __construct(private readonly Policy $policy)
    {
    }

    public function areKept(): bool
    {
        return (bool) $this->policy->get(self::KEPT) && Schema::hasColumn('payment_settlement_items', 'programme');
    }

    public function tellTheCosts(): bool
    {
        return (bool) $this->policy->get(self::COSTS) && $this->areKept();
    }
}

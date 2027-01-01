<?php

namespace App\Services\Odoo\Channels;

use App\Enums\Odoo\MatchState;
use App\Models\ChannelPayout;
use App\Services\Odoo\Channels\Bank\WhereAPayoutStands;
use Illuminate\Support\Collection;

/** One word for a statement and its money together. It is matched only when the paper adds up, every line has its name, and the bank shows all of it. */
final class WhereASettlementStands
{
    public function __construct(private readonly WhereAPayoutStands $payouts)
    {
    }

    /** @param Collection<int, ChannelPayout> $payouts those the statement has a part in */
    public function of(SettlementFigures $figures, Collection $payouts): MatchState
    {
        if (!$figures->canBeApproved()) {
            return MatchState::Differs;
        }
        $states = array_column($this->payouts->of($payouts->where('state', 'announced')), 'state');
        $hasArrived = $figures->arrived === null || !$figures->arrived->isZero();

        return match (true) {
            $figures->open()?->isZero() === true => $figures->movements()->isZero() ? MatchState::NotApplicable : MatchState::Matched,
            $figures->closing()->isZero() && $states !== [] && array_diff(array_column($states, 'value'), [MatchState::Matched->value, MatchState::MatchedWithinRounding->value]) === [] => MatchState::MatchedWithinRounding,
            $hasArrived => MatchState::Partial,
            in_array(MatchState::NoEvidence, $states, true) => MatchState::NoEvidence,
            default => MatchState::AwaitingTransfer,
        };
    }
}

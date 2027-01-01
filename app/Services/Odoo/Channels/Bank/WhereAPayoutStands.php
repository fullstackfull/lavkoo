<?php

namespace App\Services\Odoo\Channels\Bank;

use App\Enums\Odoo\MatchState;
use App\Models\ChannelPayout;
use App\Models\ChannelStatementFile;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/** What the bank says of a payout. Where no line of the bank was read for its days, nobody says that the money arrived or that it did not. */
final class WhereAPayoutStands
{
    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /**
     * @param Collection<int, ChannelPayout> $payouts
     * @return array<int, array{state: MatchState, arrived: Money, open: Money, is_late: bool}> by the id of the payout
     */
    public function of(Collection $payouts): array
    {
        EloquentCollection::make($payouts->all())->loadMissing(['source', 'uses']);
        $read = ChannelStatementFile::query()->inForce()->where('what', 'bank')->whereIn('bank_account_id', $payouts->pluck('source.bank_account_id')->filter()->unique())
            ->whereNotNull('period_until')->get()->groupBy('bank_account_id');

        return $payouts->mapWithKeys(function (ChannelPayout $payout) use ($read): array {
            $arrived = Money::sum($payout->uses->whereNull('taken_back_at')->pluck('settled'));
            $open = Money::of($payout->amount)->minus($arrived);
            $day = ($payout->expected_on ?? $payout->announced_on)?->toDateString();
            $isLookedAt = $day !== null && $read->get($payout->source->bank_account_id, collect())
                ->contains(static fn (ChannelStatementFile $file): bool => $file->period_from->toDateString() <= $day && $file->period_until->toDateString() >= $day);

            return [$payout->id => [
                'state' => match (true) {
                    $payout->state !== 'announced' => MatchState::NotApplicable,
                    $open->isZero() => MatchState::Matched,
                    !$arrived->isZero() && $open->abs()->toScale($this->currencies->decimalsOf($payout->currency)) === Money::zero()->toScale($this->currencies->decimalsOf($payout->currency)) => MatchState::MatchedWithinRounding,
                    !$arrived->isZero() => MatchState::Partial,
                    $isLookedAt => MatchState::AwaitingTransfer,
                    default => MatchState::NoEvidence,
                },
                'arrived' => $arrived,
                'open' => $open,
                'is_late' => $open->isPositive() && $isLookedAt && $day < now()->toDateString(),
            ]];
        })->all();
    }
}

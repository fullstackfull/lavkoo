<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Models\ChannelBankUse;
use App\Models\ChannelPayoutPart;
use App\Models\ChannelStatement;
use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\SourceKind;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The settlements of one kind of payer beside what the bank shows of them. Without a row of the bank nothing here is called matched. */
final class SettlementRowsToMatch implements GivesRowsToMatch
{
    private const AT_A_TIME = 200;

    public function __construct(private readonly SourceKind $payer, private readonly FiguresOfStatements $figures)
    {
    }

    public function kind(): string
    {
        return match ($this->payer) {
            SourceKind::Marketplace => 'channel_settlements',
            SourceKind::Gateway => 'gateway_settlements',
            SourceKind::Carrier => 'carrier_settlements',
        };
    }

    public function needsSides(): array
    {
        return [$this->side(), 'bank'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        $within = [$period->from, $period->until];
        $statements = $this->of($scope)->where(static fn (Builder $either) => $either->whereBetween('period_until', $within)->orWhereIn('id', ChannelPayoutPart::query()->select('statement_id')
            ->whereIn('payout_id', ChannelBankUse::query()->standing()->select('payout_id')->whereNotNull('payout_id')->whereHas('bankLine', static fn (Builder $line) => $line->whereBetween('booked_on', $within)))));

        foreach ($statements->lazyById(self::AT_A_TIME)->chunk(self::AT_A_TIME) as $chunk) {
            yield from $this->rowsFor($chunk->collect());
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        return $local->type === 'channel_settlement' ? $this->rowsFor($this->of($scope)->whereKey($local->id)->get()) : [];
    }

    /** @return Builder<ChannelStatement> */
    private function of(OdooScope $scope): Builder
    {
        return ChannelStatement::query()->inForce()->whereHas('source', fn (Builder $source) => $source->where('kind', $this->payer->value)->where('legal_entity_id', $scope->legalEntityId)
            ->when($scope->storefrontCountry !== '', static fn (Builder $query) => $query->where('storefront_country', $scope->storefrontCountry))
            ->when($scope->channel !== '', static fn (Builder $query) => $query->where('provider', $scope->channel)));
    }

    private function side(): string
    {
        return $this->payer === SourceKind::Marketplace ? 'channel' : $this->payer->value;
    }

    /** @param Collection<int, ChannelStatement> $statements @return iterable<MatchingRow> */
    private function rowsFor(Collection $statements): iterable
    {
        $figures = $this->figures->ofAll($statements);
        $parts = ChannelPayoutPart::query()->whereIn('statement_id', $statements->pluck('id'))->whereHas('payout', static fn (Builder $payout) => $payout->inForce()->where('state', 'announced'))
            ->with(['payout.uses' => static fn ($uses) => $uses->standing()->with('bankLine')])->get()->groupBy('statement_id');

        foreach ($statements as $statement) {
            $of = $figures[$statement->id];
            $event = 'channel_settlement:' . $statement->id;
            yield new MatchingRow(
                side: $this->side(), event: $event, reference: $statement->number, currency: $statement->currency, amount: $of->payable()->toStorage(), happenedOn: ($statement->period_until ?? $statement->created_at)->toDateString(),
                figures: array_filter([
                    'fee' => $of->of(MovementGroup::Fee)->negated()->toStorage(), 'fee_tax' => $of->kind(MovementKind::FeeTax)->negated()->toStorage(), 'withheld' => $of->kind(MovementKind::TaxWithheld)->negated()->toStorage(),
                    'discount' => $of->of(MovementGroup::Discount)->toStorage(), 'held' => $of->held()->toStorage(), 'open' => $of->open()?->toStorage(),
                ], static fn (?string $figure): bool => $figure !== null),
                local: new LocalRef(type: 'channel_settlement', id: (string) $statement->id), isFinal: $of->canBeApproved(),
            );

            foreach ($parts->get($statement->id, collect()) as $part) {
                $payout = $part->payout;
                $isWhole = Money::of($part->amount)->equals($payout->amount);
                $came = Money::sum($payout->uses->pluck('settled'));
                $isShareKnown = $isWhole || $came->compareTo($payout->amount) >= 0;
                $isExchanged = $payout->uses->contains(static fn (ChannelBankUse $use): bool => $use->exchange_difference !== null);
                foreach ($payout->uses as $use) {
                    // A shared payout is divided as it was announced once all of it is there; before that the share is nobody's knowledge, and the row stays open.
                    $shareOf = static fn (Money $sum): string => ($isWhole ? $sum : $sum->times($part->amount)->dividedBy($payout->amount))->toStorage();
                    yield new MatchingRow(
                        side: 'bank', event: $event, reference: $payout->reference, currency: $payout->currency, amount: $shareOf(Money::of($use->settled)), happenedOn: $use->bankLine->booked_on->toDateString(),
                        figures: ['whole' => Money::of($use->settled)->toStorage(), 'fee' => Money::of($use->bank_fee)->toStorage()] + ($isExchanged ? ['exchange' => $shareOf($this->madeByTheExchange($use))] : []), local: new LocalRef(type: 'payout', id: (string) $payout->id, line: (string) $use->id), isFinal: $isShareKnown,
                    );
                }
            }
        }
    }

    /** In the currency of the payout, at the rate that was kept with it. */
    private function madeByTheExchange(ChannelBankUse $use): Money
    {
        return $use->exchange_difference === null || $use->rate === null ? Money::zero() : Money::of($use->exchange_difference)->dividedBy($use->rate);
    }
}

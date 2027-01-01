<?php

namespace App\Services\Odoo\Channels;

use App\Models\ChannelBankUse;
use App\Models\ChannelPayoutPart;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/** Adds up statements, many at a time. */
final class FiguresOfStatements
{
    private const ASIDE = '';

    public function of(ChannelStatement $statement): SettlementFigures
    {
        return $this->ofAll(collect([$statement]))[$statement->id];
    }

    /**
     * @param Collection<int, ChannelStatement> $statements
     * @return array<int, SettlementFigures> by the id of the statement
     */
    public function ofAll(Collection $statements): array
    {
        $ids = $statements->pluck('id')->all();
        $sums = ChannelStatementLine::query()->inForce()->whereIn('statement_id', $ids)->toBase()
            ->selectRaw("statement_id, COALESCE(kind, '') AS kind_of_line, SUM(amount) AS came_to, COUNT(*) AS lines_of_it, SUM(may_repeat) AS may_repeat")
            ->groupBy('statement_id')->groupByRaw("COALESCE(kind, '')")->get()->groupBy('statement_id');
        $parts = ChannelPayoutPart::query()->whereIn('statement_id', $ids)->whereHas('payout', static fn ($payout) => $payout->inForce()->where('state', 'announced'))->with('payout')->get()->groupBy('statement_id');
        $settled = $this->settledOf($parts->flatten(1)->pluck('payout_id')->unique()->all());

        return $statements->mapWithKeys(function (ChannelStatement $statement) use ($sums, $parts, $settled): array {
            $lines = $sums->get($statement->id, collect());
            $byKind = $lines->where('kind_of_line', '!=', self::ASIDE)->mapWithKeys(static fn (object $sum): array => [$sum->kind_of_line => Money::of((string) $sum->came_to)])->all();
            $aside = $lines->firstWhere('kind_of_line', self::ASIDE);
            $itsParts = $parts->get($statement->id, collect());

            return [$statement->id => new SettlementFigures(
                statement: $statement,
                byKind: $byKind,
                opening: Money::of(isset($byKind[MovementKind::BroughtForward->value]) ? '0' : $statement->opening_stated ?? '0'),
                aside: Money::of((string) ($aside->came_to ?? '0')),
                linesAside: (int) ($aside->lines_of_it ?? 0),
                linesThatMayRepeat: (int) $lines->sum('may_repeat'),
                announced: Money::sum($itsParts->pluck('amount')),
                arrived: $this->arrivedOf($itsParts, $settled),
            )];
        })->all();
    }

    /**
     * What a source owes over all its statements. A balance that is brought forward is counted with the first of them only: later it says once more what the
     * statement before it left open.
     *
     * @param Collection<int, ChannelStatement> $statements of one source
     * @param array<int, SettlementFigures> $figures
     */
    public function owedOver(Collection $statements, array $figures): Money
    {
        $first = $statements->sortBy(static fn (ChannelStatement $statement): string => ($statement->period_from ?? $statement->period_until ?? $statement->created_at)->toDateString() . sprintf('%020d', $statement->id))->first();

        return Money::sum($statements->map(static function (ChannelStatement $statement) use ($first, $figures): Money {
            $of = $figures[$statement->id];
            $owed = $statement->is($first) ? $of->payable() : $of->payable()->minus($of->opening)->minus($of->kind(MovementKind::BroughtForward));

            return $owed->minus($of->arrived ?? Money::zero());
        }));
    }

    /** @param list<int> $payouts @return array<int, Money> what the bank lines settled of each payout, in its own currency */
    public function settledOf(array $payouts): array
    {
        return ChannelBankUse::query()->standing()->whereIn('payout_id', $payouts)->get()->groupBy('payout_id')
            ->map(static fn (Collection $uses): Money => Money::sum($uses->pluck('settled')))->all();
    }

    /**
     * A payout of one statement, and one that arrived whole, says what came of each. Of a shared one that came in part nobody knows it.
     *
     * @param Collection<int, ChannelPayoutPart> $parts
     * @param array<int, Money> $settled
     */
    private function arrivedOf(Collection $parts, array $settled): ?Money
    {
        $arrived = Money::zero();
        foreach ($parts as $part) {
            $came = $settled[$part->payout_id] ?? Money::zero();
            if ($came->compareTo($part->payout->amount) >= 0) {
                $arrived = $arrived->plus($part->amount);
            } elseif (Money::of($part->amount)->equals($part->payout->amount)) {
                $arrived = $arrived->plus($came);
            } elseif (!$came->isZero()) {
                return null;
            }
        }

        return $arrived;
    }
}

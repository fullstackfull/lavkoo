<?php

namespace App\Services\Customer;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\LoyaltyPointTransaction;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontMarketRows;
use App\Utils\DateRangeFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The points customers were given and the points they used, a string of beads for each country: points are earned, kept and spent in the country they were earned in. A bead on
 * the string is what one column of time gave, a drop under it what was used, and the area of each is its number of points beside the largest on the page.
 *
 * The movements are read through their model, which narrows them to the countries of the employee who reads.
 */
final class PointsOnStrings
{
    /** How deep a string hangs in its middle, in the hundredths of its height. */
    private const SAG = 26;

    private const TOP = 22;

    public function __construct(private readonly StorefrontMarketRows $marketRows)
    {
    }

    /**
     * @param array{from: ?string, to: ?string, transaction_type: ?string, customer_id: mixed} $filters
     *
     * @return array{time: ?ColumnsOfTime, strings: list<array<string, mixed>>, inAll: array{given: string, used: string, left: string}}
     */
    public function of(array $filters): array
    {
        $parts = $this->parts(filters: $filters);
        $inAll = self::sums(parts: $parts);
        if ($parts->isEmpty()) {
            return ['time' => null, 'strings' => [], 'inAll' => $inAll];
        }

        $time = ColumnsOfTime::between(
            from: CarbonImmutable::parse($filters['from'] ?? $parts->min('day')),
            to: CarbonImmutable::parse($filters['to'] ?? $parts->max('day')),
        );
        $columnsOf = $parts->groupBy('market')->map(static fn (Collection $ofOneMarket): Collection => $ofOneMarket
            ->groupBy(static fn (array $part): int => $time->placeOf(day: $part['day']) ?? 0));
        $largest = $columnsOf->flatten(1)->max(static fn (Collection $ofOneColumn): float => max($ofOneColumn->sum('given'), $ofOneColumn->sum('used')));

        return ['time' => $time, 'inAll' => $inAll, 'strings' => $columnsOf
            ->map(static fn (Collection $columns, string $market): array => [
                'market' => StorefrontChoice::nameOf($market),
                ...self::sums(parts: $columns->flatten(1)),
                'beads' => $columns->sortKeys()->map(static fn (Collection $ofOneColumn, int $place): array => [
                    'at' => round(($place + .5) / count($time->columns) * 100, 2),
                    'hangs' => self::depthAt(share: ($place + .5) / count($time->columns)),
                    'given' => self::sizeOf(points: $ofOneColumn->sum('given'), largest: $largest),
                    'used' => self::sizeOf(points: $ofOneColumn->sum('used'), largest: $largest),
                    'name' => $time->wholeNameOf(place: $place),
                    'says' => self::sums(parts: $ofOneColumn),
                ])->values()->all(),
            ])->sortBy('market')->values()->all()];
    }

    /** What a movement of points is called. */
    public static function nameOf(?string $type): string
    {
        return match ($type) {
            'order_place' => translate('given_for_an_order'),
            'point_to_wallet' => translate('turned_into_wallet_money'),
            'refund_order' => translate('taken_back_with_a_return'),
            default => translateIfKnown(str_replace('_', ' ', (string) $type)),
        };
    }

    /** Points are not money: they are written without a sign, and with a decimal only where they have one. */
    public static function says(string|int|float|null $points): string
    {
        $points = round((float) $points, 2);

        return number_format($points, match (true) { $points === round($points) => 0, $points === round($points, 1) => 1, default => 2 });
    }

    /** @return Collection<int, array{day: string, market: string, given: float, used: float}> */
    private function parts(array $filters): Collection
    {
        $movements = LoyaltyPointTransaction::query();
        $market = Schema::hasColumn($movements->getModel()->getTable(), MarketBalanceKind::MARKET_COLUMN) ? [MarketBalanceKind::MARKET_COLUMN] : [];

        return $movements
            ->tap(static fn (Builder $query): Builder => DateRangeFilter::keepDays(query: $query, from: $filters['from'] ?? null, to: $filters['to'] ?? null))
            ->when(!in_array($filters['transaction_type'] ?? null, [null, '', 'all'], true), static fn (Builder $query): Builder => $query->where('transaction_type', $filters['transaction_type']))
            ->when(!in_array($filters['customer_id'] ?? null, [null, '', 'all'], true), static fn (Builder $query): Builder => $query->where('user_id', $filters['customer_id']))
            ->selectRaw('date(created_at) as day, sum(credit) as given, sum(debit) as used')
            ->addSelect($market)
            ->groupByRaw('date(created_at)')
            ->when($market !== [], static fn (Builder $query): Builder => $query->groupBy($market))
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'day' => (string) $row->day,
                // A movement that names no country is the default storefront's, as every reader of the ledgers takes it.
                'market' => StorefrontCountry::of((string) data_get($row, MarketBalanceKind::MARKET_COLUMN)) ?: $this->marketRows->defaultCountry(),
                'given' => (float) $row->given,
                'used' => (float) $row->used,
            ]);
    }

    /** @return array{given: string, used: string, left: string} */
    private static function sums(Collection $parts): array
    {
        [$given, $used] = [$parts->sum('given'), $parts->sum('used')];

        return ['given' => self::says($given), 'used' => self::says($used), 'left' => self::says($given - $used)];
    }

    private static function depthAt(float $share): float
    {
        return round(self::TOP + self::SAG * 4 * $share * (1 - $share), 2);
    }

    /** The width of a bead in the hundredths of the widest, or nothing where there were no points. */
    private static function sizeOf(float $points, float $largest): ?int
    {
        return $points > 0 && $largest > 0 ? (int) max(14, round(sqrt($points / $largest) * 100)) : null;
    }
}

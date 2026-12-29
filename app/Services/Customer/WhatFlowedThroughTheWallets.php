<?php

namespace App\Services\Customer;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletRowMoney;
use App\Utils\DateRangeFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What went into the wallets of the customers and what came out of them, told apart by the money it is printed in and by where it came from, in stacks of coins: every
 * currency has a coin of its own round worth, so that its highest stack is about a dozen coins or less. Riyals are never added to dinars.
 *
 * The movements are read through their model, which narrows them to the countries of the employee who reads.
 */
final class WhatFlowedThroughTheWallets
{
    /** What the platform laid on top of a top-up is kept beside the movement and not in it. */
    public const BONUS = 'admin_bonus';

    private const HIGHEST_STACK = 14;

    /**
     * @param array{from: ?string, to: ?string, transaction_type: ?string, customer_id: mixed} $filters
     *
     * @return array{time: ?ColumnsOfTime, moneys: list<array<string, mixed>>}
     */
    public static function of(array $filters): array
    {
        $parts = self::parts(filters: $filters);
        if ($parts->isEmpty()) {
            return ['time' => null, 'moneys' => []];
        }

        $time = ColumnsOfTime::between(
            from: CarbonImmutable::parse($filters['from'] ?? $parts->min('day')),
            to: CarbonImmutable::parse($filters['to'] ?? $parts->max('day')),
        );
        $own = getCurrencyCode();

        return ['time' => $time, 'moneys' => $parts->groupBy('currency')
            ->sortBy(static fn (Collection $ofOneMoney, string $currency): array => [$currency === $own ? 0 : 1, -$ofOneMoney->sum('movements'), $currency])
            ->map(static fn (Collection $ofOneMoney, string $currency): array => self::moneyOf(currency: $currency, parts: $ofOneMoney, time: $time))
            ->values()
            ->all()];
    }

    /** What a source of money, or what it was spent on, is called. */
    public static function nameOf(?string $source): string
    {
        return match ($source) {
            'add_fund' => translate('topped_up_by_the_customer'),
            'add_fund_by_admin' => translate('added_by_the_administration'),
            'loyalty_point' => translate('from_loyalty_points'),
            'order_refund', 'return_order_amount_by_admin' => translate('given_back_for_an_order'),
            'order_place', 'order_place_in_pos' => translate('paid_for_an_order'),
            'due_payment_for_order' => translate('paid_the_rest_of_an_order'),
            self::BONUS => translate('admin_bonus'),
            default => translateIfKnown(str_replace('_', ' ', (string) $source)),
        };
    }

    /** What a movement was written down for: the number of the refund it belongs to is kept, the words around it are read in the language of the page. */
    public static function saysOf(string $reference): string
    {
        return preg_match('/^refund_request_(\d+)$/', $reference, $request) === 1
            ? translate('refund_request') . ' ' . $request[1]
            : translateIfKnown(str_replace('_', ' ', $reference));
    }

    /** @return Collection<int, array{day: string, currency: string, source: string, came: float, went: float, movements: int}> what one day, one source and one money had */
    private static function parts(array $filters): Collection
    {
        $movements = WalletTransaction::query();
        $has = Schema::getColumnListing($movements->getModel()->getTable());
        // What WalletRowMoney reads of a movement; a movement of a time before a column existed names nothing there.
        $told = array_values(array_intersect(['transaction_type', 'currency_code', 'source_type', MarketBalanceKind::MARKET_COLUMN], $has));
        // Thousands of rows tell a few dozen things: whether a market keeps its balances itself is asked once for each of them, and is forgotten with this answer.
        $moneys = [];
        $moneyOf = static function (object $row, string $figure) use (&$moneys, $told): array {
            return $moneys[$figure . json_encode(array_map(static fn (string $column): mixed => $row->{$column}, $told))] ??= WalletRowMoney::{$figure}($row);
        };
        $bonus = in_array(self::BONUS, $has, true) ? 'sum(admin_bonus)' : '0';

        return $movements
            ->tap(static fn (Builder $query): Builder => DateRangeFilter::keepDays(query: $query, from: $filters['from'] ?? null, to: $filters['to'] ?? null))
            ->when(!in_array($filters['transaction_type'] ?? null, [null, '', 'all'], true), static fn (Builder $query): Builder => $query->where('transaction_type', $filters['transaction_type']))
            ->when(!in_array($filters['customer_id'] ?? null, [null, '', 'all'], true), static fn (Builder $query): Builder => $query->where('user_id', $filters['customer_id']))
            ->selectRaw("date(created_at) as day, sum(credit) as came, sum(debit) as went, $bonus as laid_on_top, count(*) as movements")
            ->addSelect($told)
            ->groupByRaw('date(created_at)')
            ->groupBy($told)
            ->toBase()
            ->get()
            ->flatMap(static fn (object $row): array => array_filter([
                self::part(row: $row, money: $moneyOf($row, 'of'), source: (string) $row->transaction_type, came: (float) $row->came, went: (float) $row->went, movements: (int) $row->movements),
                (float) $row->laid_on_top > 0 ? self::part(row: $row, money: $moneyOf($row, 'ofTheBalance'), source: self::BONUS, came: (float) $row->laid_on_top, went: 0.0, movements: 0) : null,
            ]));
    }

    /**
     * @param array{currency_code: ?string, currency_rate: ?int} $money
     *
     * @return array{day: string, currency: string, source: string, came: float, went: float, movements: int}
     */
    private static function part(object $row, array $money, string $source, float $came, float $went, int $movements): array
    {
        // A figure in no recorded currency is one of the platform's own money, and is counted as it is printed.
        $asPrinted = static fn (float $amount): float => $money['currency_code'] === null ? (float) usdToDefaultCurrency(amount: $amount) : $amount;

        return ['day' => (string) $row->day, 'currency' => orderCurrencyCode(order: $money), 'source' => $source, 'came' => $asPrinted($came), 'went' => $asPrinted($went), 'movements' => $movements];
    }

    /** @return array<string, mixed> */
    private static function moneyOf(string $currency, Collection $parts, ColumnsOfTime $time): array
    {
        $says = static fn (float $amount): string => orderMoney(order: ['currency_code' => $currency, 'currency_rate' => 1], amount: $amount);
        $columns = $parts->groupBy(static fn (array $part): int|string => $time->placeOf(day: $part['day']) ?? 'outside')->except('outside');
        $coin = self::roundWorth(amount: $columns->max(static fn (Collection $ofOneColumn): float => max($ofOneColumn->sum('came'), $ofOneColumn->sum('went'))) / self::HIGHEST_STACK);
        [$came, $went] = [$parts->sum('came'), $parts->sum('went')];
        $sources = static fn (string $way): array => $parts->where($way, '>', 0)->groupBy('source')
            ->map(static fn (Collection $ofOneSource): float => $ofOneSource->sum($way))->sortDesc()->map($says)->all();
        $stack = static fn (Collection $ofOneColumn, string $way): array => $ofOneColumn->where($way, '>', 0)->groupBy('source')
            ->map(static fn (Collection $ofOneSource): int => (int) round($ofOneSource->sum($way) / $coin))->sortDesc()->all();

        return [
            'currency' => $currency,
            'says' => ['came' => $says($came), 'went' => $says($went), 'left' => $says($came - $went), 'coin' => $says($coin)],
            'isShort' => round($came - $went, 3) < 0,
            'cameFrom' => $sources('came'),
            'wentTo' => $sources('went'),
            'columns' => array_map(static fn (int $place): ?array => isset($columns[$place]) ? [
                'came' => $stack($columns[$place], 'came'),
                'went' => $stack($columns[$place], 'went'),
                'says' => ['came' => $says($columns[$place]->sum('came')), 'went' => $says($columns[$place]->sum('went'))],
            ] : null, array_keys($time->columns)),
        ];
    }

    /** The next round figure above it: the worth of a coin somebody can multiply in their head. */
    private static function roundWorth(float $amount): float
    {
        if ($amount <= 0) {
            return 1.0;
        }

        $power = 10 ** floor(log10($amount));
        foreach ([1, 1.5, 2, 3, 5, 10] as $step) {
            if ($step * $power >= $amount) {
                return $step * $power;
            }
        }

        return 10 * $power;
    }
}

<?php

namespace App\Services\Reports;

use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Admin\Reports\WhatThePlatformEarnedInBlocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;

/**
 * The labelled totals above a report's table: one block per currency its rows were sold in, or the one block the screen has always shown.
 *
 * Owner-register decision §3.7 was carried out first in the summary DOCUMENTS and on the earning cards, and the order, transaction, product and
 * vendor-earning SCREENS went on adding riyals to dinars above a table whose every row says its own sale's money. The decision and its switch are
 * {@see HowATotalOverManyCurrenciesIsPrinted}'s and ship off. While it is off there is exactly one block, whose currency is null, holding the
 * figures of the same un-narrowed reads as before; a null currency makes `orderMoney()` run the expression the card held, so nothing moves and no
 * query is added.
 *
 * WHICH BLOCK A ROW BELONGS IN is decided in {@see groupsOf()}, once, for the documents and the screens alike. The code is trimmed and upper-cased
 * because the renderer reads it so. The rate is part of the key as recorded: one currency at two rates prints in two currencies and is two blocks.
 * It is decided here and not in SQL because the engines compare a code differently -- MySQL without regard to case, SQLite with it -- so a read
 * narrowed to one code at a time would count a row twice, or not at all.
 *
 * A block carries the pair the money helpers read, so its caption and its figures cannot name different money.
 */
final class TotalsInCurrencyBlocks
{
    /** What an amount is counted in, on every table that holds the money of an order. */
    private const WHAT_MONEY_IT_IS = ['currency_code', 'currency_rate'];

    public function __construct(
        private readonly HowATotalOverManyCurrenciesIsPrinted $printing,
        private readonly WhatThePlatformEarnedInBlocks $passes,
    ) {
    }

    /** Whether the totals over this table are kept apart: the decision asks for it, and the table records what its amounts are counted in. */
    public function areKeptApartIn(string $table): bool
    {
        return $this->printing->aBlockPerCurrency() && Schema::hasColumns($table, self::WHAT_MONEY_IT_IS);
    }

    /**
     * Totals that are each the sum of one column over orders of their own: the sum for whatever still reads one figure, and the blocks to print.
     *
     * @param array<string, array{orders: Builder, column: string}> $sums by the name of the total
     *
     * @return array{statistics: array<string, float|int|string>, statistics_blocks: list<array<string, mixed>>} each block as {@see block()} makes it
     */
    public function ofOrders(array $sums): array
    {
        $blocks = $this->areKeptApartIn(table: 'orders')
            ? array_values(self::sumsPerCurrency(sums: $sums))
            : [self::block(statistics: array_map(static fn (array $sum): mixed => $sum['orders']->sum($sum['column']), $sums))];

        return ['statistics' => $this->passes->summed(passes: $blocks), 'statistics_blocks' => $blocks];
    }

    /**
     * Totals over rows that have been read already, each row carrying what its money is counted in.
     *
     * @param iterable<object|array<string, mixed>> $rows
     * @param array<string, float|int|string> $statistics what the screen has always shown, by the name of the column of `$rows` it adds
     *
     * @return list<array<string, mixed>> each block as {@see block()} makes it
     */
    public function ofRows(iterable $rows, array $statistics): array
    {
        return $this->printing->aBlockPerCurrency()
            ? array_values(self::summedPerCurrency(rows: $rows, columns: array_keys($statistics)))
            : [self::block(statistics: $statistics)];
    }

    /**
     * One block: its figures, and what they are counted in. A block that names no currency prints as the screen has always printed.
     *
     * @param array<string, float|int|string> $statistics
     * @param array{currency_code: ?string, currency_rate: float|int|string|null}|null $countedIn a group of {@see groupsOf()}
     *
     * @return array{currency_code: ?string, currency_rate: float|int|string|null, statistics: array<string, float|int|string>}
     */
    public static function block(array $statistics, ?array $countedIn = null): array
    {
        return [
            'currency_code' => $countedIn['currency_code'] ?? null,
            'currency_rate' => $countedIn['currency_rate'] ?? null,
            'statistics' => $statistics,
        ];
    }

    /**
     * The same sums told apart by currency, by the key of their block: one read per sum however many currencies the orders were sold in.
     *
     * @param array<string, array{orders: Builder, column: string}> $sums by the name of the total
     *
     * @return array<string, array<string, mixed>> each block as {@see block()} makes it
     */
    public static function sumsPerCurrency(array $sums): array
    {
        $rows = [];

        foreach ($sums as $name => ['orders' => $orders, 'column' => $column]) {
            $sum = $orders->clone()->selectRaw("SUM({$column}) as {$name}");
            array_push($rows, ...self::perCurrency(query: $sum, table: 'orders')->toBase()->get()->all());
        }

        return self::summedPerCurrency(rows: $rows, columns: array_keys($sums));
    }

    /** An aggregate read told apart by what the money of one of its tables is counted in. */
    public static function perCurrency(Builder|Relation $query, string $table): Builder|Relation
    {
        $columns = array_map(static fn (string $column): string => $table . '.' . $column, self::WHAT_MONEY_IT_IS);

        return $query->addSelect($columns)->groupBy($columns);
    }

    /**
     * The rows of each block by the key of the block, in the order the blocks are printed: the recorded currencies first, in code order, and the
     * rows that record none last, so a reader meets the money the platform could name before the money it could not. The whole key is a string, so
     * it sorts the same way on every engine and every PHP build. No row at all is one block that names no currency: a period with nothing in it
     * prints zeros rather than losing its totals.
     *
     * @param iterable<object|array<string, mixed>> $rows
     *
     * @return array<string, array{currency_code: ?string, currency_rate: float|int|string|null, rows: list<object|array<string, mixed>>}>
     */
    public static function groupsOf(iterable $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $code = data_get($row, 'currency_code');
            $code = is_string($code) && trim($code) !== '' ? strtoupper(trim($code)) : null;
            $rate = data_get($row, 'currency_rate');
            $key = $code === null ? '2|' : '1|' . $code . '|' . (is_numeric($rate) ? (string) (float) $rate : '');

            $groups[$key] ??= ['currency_code' => $code, 'currency_rate' => $rate, 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }

        ksort($groups);

        return $groups ?: ['2|' => ['currency_code' => null, 'currency_rate' => null, 'rows' => []]];
    }

    /**
     * @param iterable<object|array<string, mixed>> $rows
     * @param list<string> $columns
     *
     * @return array<string, array<string, mixed>> each block as {@see block()} makes it
     */
    private static function summedPerCurrency(iterable $rows, array $columns): array
    {
        return array_map(static fn (array $group): array => self::block(
            statistics: collect($columns)
                ->mapWithKeys(static fn (string $column): array => [$column => collect($group['rows'])->sum($column)])
                ->all(),
            countedIn: $group,
        ), self::groupsOf(rows: $rows));
    }
}

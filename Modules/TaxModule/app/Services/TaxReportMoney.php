<?php

namespace Modules\TaxModule\app\Services;

use App\Models\Order;
use App\Models\OrderTransaction;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Storefront\StorefrontCurrency;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * The money of the tax reports (D1-06): what a cell of one order prints, and what a figure over many orders prints.
 *
 * These are the reports a company files with a tax authority, and every amount in them was printed in the panel's own currency: a Kuwaiti
 * order's 1.646 dinars of tax read as 6.17 riyals, and each total added the dinars to the riyals before one rate multiplied the sum.
 *
 *  - A CELL of one order prints in the money that order was sold in, and no setting decides it: {@see recordOf()} answers the row that says
 *    so and `orderMoney()` prints it. The lines its tax is broken into add up to the tax printed above them.
 *  - A FIGURE over many orders follows {@see HowATotalOverManyCurrenciesIsPrinted}. On its default there is one figure, the sum these
 *    reports have always printed, from the same reads. On a block per currency there is one figure for each currency the orders were sold in,
 *    and a tax rate is applied to each of them ({@see taxOn()}), never to a sum of several.
 *
 * Such a figure is a list of `currency_code`, `currency_rate` and `amount`: the pair `orderMoney()` reads and the amount it prints, so the
 * sign beside an amount and the decimals it is cut to come from the same record.
 */
final class TaxReportMoney
{
    public function __construct(
        private readonly HowATotalOverManyCurrenciesIsPrinted $printing,
        private readonly StorefrontCurrency $storefrontCurrency,
    ) {
    }

    /** Whether a figure over many orders is one amount for each currency they were sold in. */
    public function aFigurePerCurrency(): bool
    {
        return $this->printing->aBlockPerCurrency();
    }

    /**
     * The row that says what money an order was sold in: the transaction its settlement left or, for one older than the currency columns of
     * that table, the order itself. A tax row records no currency of its own and is read through the same two.
     */
    public function recordOf(OrderTransaction $transaction): OrderTransaction|Order|null
    {
        return $this->currencyCodeOn($transaction) !== null ? $transaction : $transaction->order;
    }

    /**
     * The currency the stored amounts of an order are in as they stand, or null for an order that names none. A record the platform does not
     * honour, at a rate other than one or in a currency it does not have, answers null too: `orderMoney()` converts those amounts like any
     * other stored one, so the name of a currency beside one of them would be a wrong amount.
     */
    public function currencyNamedBy(OrderTransaction $transaction): ?string
    {
        return $this->storefrontCurrency->withinOrderCurrency(
            order: $this->recordOf(transaction: $transaction),
            callback: fn (): ?string => $this->storefrontCurrency->currencyCodeInForce(),
        );
    }

    /**
     * The taxes of each order as its cell prints them, a line for each tax under what it was charged on.
     *
     * @param iterable<OrderTransaction> $transactions
     *
     * @return array<int, array<string, string>> transaction id => "charged on|tax name" => what the line prints
     */
    public function taxLinesOf(iterable $transactions): array
    {
        $lines = [];

        foreach ($transactions as $transaction) {
            $amounts = [];
            foreach ($transaction->orderTaxes->groupBy('tax_on')->sortKeys() as $chargedOn => $orderTaxes) {
                foreach ($orderTaxes->groupBy('tax_name') as $taxName => $sameTax) {
                    $amounts[$chargedOn . '|' . $taxName] = $sameTax->sum('tax_amount');
                }
            }
            $lines[$transaction['id']] = $this->partsThatAddUp(record: $this->recordOf(transaction: $transaction), amounts: $amounts);
        }

        return $lines;
    }

    /**
     * What each rate comes to on one column of each order, as its cell prints it.
     *
     * @param iterable<OrderTransaction> $transactions
     *
     * @return array<int, array<int, string>> transaction id => tax id => what the line prints
     */
    public function taxLinesAtEachRate(iterable $transactions, string $column, Collection $taxRates): array
    {
        $lines = [];

        foreach ($transactions as $transaction) {
            $lines[$transaction['id']] = $this->partsThatAddUp(
                record: $this->recordOf(transaction: $transaction),
                amounts: $taxRates->mapWithKeys(static fn (object $taxRate): array => [
                    $taxRate['id'] => ($transaction[$column] * $taxRate['tax_rate']) / 100,
                ])->all(),
            );
        }

        return $lines;
    }

    /**
     * What one column of the transactions comes to.
     *
     * @param Collection<int, OrderTransaction> $transactions
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}>
     */
    public function totalOf(Collection $transactions, string|Closure $column): array
    {
        return $this->figuresOf(rows: $transactions, column: $column, recordOf: fn (OrderTransaction $row): ?object => $this->recordOf($row));
    }

    /**
     * What tax rows of those transactions come to, each row in the money of the order it belongs to.
     *
     * @param Collection<int, object> $orderTaxes
     * @param Collection<int, OrderTransaction> $transactions
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}>
     */
    public function totalOfTaxes(Collection $orderTaxes, Collection $transactions): array
    {
        $transactionOf = $transactions->keyBy('order_id');

        return $this->figuresOf(
            rows: $orderTaxes,
            column: 'tax_amount',
            recordOf: fn (object $orderTax): ?object => $this->recordOf($transactionOf[$orderTax['order_id']]),
        );
    }

    /**
     * What a rate comes to on a taxable base: on each currency's own base, before anything is cut to the decimals it prints with.
     *
     * @param list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}> $base
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}>
     */
    public function taxOn(array $base, float|int $rate): array
    {
        return array_map(static fn (array $figure): array => [...$figure, 'amount' => ($rate * $figure['amount']) / 100], $base);
    }

    /**
     * Several such figures added up, each currency to itself.
     *
     * @param list<list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}>> $figures
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}>
     */
    public function added(array $figures): array
    {
        return $this->figuresOf(rows: collect($figures)->flatten(depth: 1), column: 'amount', recordOf: static fn (array $figure): array => $figure);
    }

    /**
     * The part of a figure that is the platform's own money, for a reader that takes one number and cannot be told what money it is in.
     *
     * @param list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}> $figures
     */
    public function platformsOwnPartOf(array $figures): float|int
    {
        return collect($figures)->whereIn('currency_code', [null, $this->moneyOfAnUnrecordedOrder()], strict: true)->first()['amount'] ?? 0;
    }

    /**
     * What a figure prints in the place the one amount had: that amount while there is one, and a line for each currency while there are more.
     * A figure no order is behind is one zero in the panel's own money.
     *
     * @param list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}> $figures
     */
    public function printed(array $figures): HtmlString
    {
        return new HtmlString(collect($figures ?: [$this->figure(record: null, amount: 0)])
            ->map(static fn (array $figure): string => e(orderMoney(order: $figure, amount: $figure['amount'])))
            ->implode('<br>'));
    }

    /**
     * The report of the platform as one receipt for each money it earned in: what it earned, the tax on it, and the lines both are made of.
     * An income that brought nothing in one of them stands there as a zero in that money.
     *
     * @param list<array{type: string, amount: list<array>, total_tax_percentage: float|int, total_tax_amount: list<array>, taxes: list<array{name: string, tax_rate: float|int, applicable_amount: list<array>}>}> $incomes
     *
     * @return list<array{money: ?string, income: string, tax: string, lines: list<array{type: string, income: string, rate: float|int, tax: string, taxes: list<array{name: string, rate: float|int, amount: string}>}>}>
     */
    public function receiptsOf(array $income, array $tax, array $incomes): array
    {
        $unrecorded = $this->moneyOfAnUnrecordedOrder();

        return array_map(function (array $money) use ($tax, $incomes, $unrecorded): array {
            $key = $this->keyOf(record: $money, unrecorded: $unrecorded);
            $written = function (array $figures) use ($money, $key, $unrecorded): string {
                $own = collect($figures)->first(fn (array $figure): bool => $this->keyOf(record: $figure, unrecorded: $unrecorded) === $key);

                return orderMoney(order: $own ?? $money, amount: $own['amount'] ?? 0);
            };

            return [
                'money' => $money['currency_code'],
                'income' => orderMoney(order: $money, amount: $money['amount']),
                'tax' => $written($tax),
                'lines' => array_map(static fn (array $of): array => [
                    'type' => $of['type'],
                    'income' => $written($of['amount']),
                    'rate' => $of['total_tax_percentage'],
                    'tax' => $written($of['total_tax_amount']),
                    'taxes' => array_map(static fn (array $one): array => [
                        'name' => $one['name'], 'rate' => $one['tax_rate'], 'amount' => $written($one['applicable_amount']),
                    ], $of['taxes']),
                ], $incomes),
            ];
        }, $income ?: [$this->figure(record: null, amount: 0)]);
    }

    /**
     * The parts of one order's figure, printed so that what a reader adds up is the figure printed above them.
     *
     * A printed amount is cut to the decimals of its money, so parts cut one by one can come to less than their sum cut once: 1.2345 and
     * 0.4115 dinars read 1.234 and 0.411 under a tax of 1.646. Each part prints what it adds to the running total instead: the part as it is
     * cut alone or, where the parts before it left enough over, one more of the smallest unit. An order that records no currency keeps the
     * lines it has always had.
     *
     * @param array<int|string, float|int> $amounts
     *
     * @return array<int|string, string>
     */
    private function partsThatAddUp(?object $record, array $amounts): array
    {
        if ($this->currencyCodeOn($record) === null) {
            return array_map(static fn (float|int $amount): string => orderMoney(order: $record, amount: $amount), $amounts);
        }

        return $this->storefrontCurrency->withinOrderCurrency(order: $record, callback: static function () use ($amounts): array {
            $lines = [];
            $total = $printedTotal = 0;

            foreach ($amounts as $part => $amount) {
                $total += $amount;
                $printedBefore = $printedTotal;
                $printedTotal = usdToDefaultCurrency(amount: $total);
                $lines[$part] = setCurrencySymbol(amount: $printedTotal - $printedBefore, currencyCode: getCurrencyCode());
            }

            return $lines;
        });
    }

    /**
     * The rows summed: once in all on the default reading and once per currency on the other, the codes in order and the rows that name none
     * last. No rows are no currency there, and not a zero in the panel's: that zero would stand under every total it is added to as if
     * something had been sold in riyals.
     *
     * @param Collection<int, mixed> $rows
     * @param Closure(mixed): (object|array<string, mixed>|null) $recordOf the record that names a row's money
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int}>
     */
    private function figuresOf(Collection $rows, string|Closure $column, Closure $recordOf): array
    {
        if (!$this->aFigurePerCurrency()) {
            return [$this->figure(record: null, amount: $rows->sum($column))];
        }

        $unrecorded = $this->moneyOfAnUnrecordedOrder();
        $namesItsMoney = fn (mixed $row): bool => $this->currencyCodeOn($recordOf($row)) !== null;

        return $rows->groupBy(fn (mixed $row): string => $this->keyOf(record: $recordOf($row), unrecorded: $unrecorded))
            ->sortKeys()
            ->map(fn (Collection $sameMoney): array => $this->figure(
                record: $recordOf($sameMoney->first($namesItsMoney) ?? $sameMoney->first()),
                amount: $sameMoney->sum($column),
            ))
            ->values()
            ->all();
    }

    /** @return array{currency_code: ?string, currency_rate: float|int|string|null, amount: float|int} */
    private function figure(object|array|null $record, float|int $amount): array
    {
        return ['currency_code' => $this->currencyCodeOn($record), 'currency_rate' => data_get($record, 'currency_rate'), 'amount' => $amount];
    }

    /**
     * Which figure a row belongs to, in the shape the other report documents key theirs: the code as the printer reads it, and the rate as it
     * was recorded, because a currency recorded at a rate the platform will not honour prints differently from the same one at a rate of one.
     */
    private function keyOf(object|array|null $record, ?string $unrecorded): string
    {
        $code = $this->currencyCodeOn($record);
        $rate = data_get($record, 'currency_rate');

        return match (true) {
            $code !== null => '1|' . $code . '|' . (is_numeric($rate) ? (string) (float) $rate : ''),
            $unrecorded !== null => '1|' . $unrecorded . '|1',
            default => '2|',
        };
    }

    /**
     * The currency an order that records none is held in, or null where that is not known.
     *
     * On a platform of one currency a stored amount IS the amount in that currency, so an order of before the record and one that names the
     * platform's own money are one figure: a Saudi company files one total in riyals, not one for each half of its history. A platform that
     * converts holds such an order in its base unit, and those are kept to themselves.
     */
    private function moneyOfAnUnrecordedOrder(): ?string
    {
        return getWebConfig('currency_model') === MULTI_CURRENCY ? null : strtoupper(getCurrencyCode());
    }

    /** The currency a row records, as {@see StorefrontCurrency::withinOrderCurrency()} reads it, or null where it records none. */
    private function currencyCodeOn(object|array|null $record): ?string
    {
        $code = data_get($record, 'currency_code');

        return is_string($code) && trim($code) !== '' ? strtoupper(trim($code)) : null;
    }
}

<?php

namespace App\Services\Orders\Reconciliation;

/** The other direction of an order's own rows: a settlement or a line that names an order has to find it. */
final readonly class GoneOrderJudge
{
    public function __construct(private OrderMoneyReader $reader, private OrderMoneyTally $tally, private string $baseCurrency)
    {
    }

    /** @param list<int> $orderIds orders that have transaction rows and are not there themselves */
    public function settlementsOf(array $orderIds): void
    {
        $this->report(
            kind: OrderDifference::SettlementWithoutOrder,
            rowsByOrder: $this->reader->rowsBy(table: 'order_transactions', column: 'order_id', values: $orderIds),
            amountOf: static fn (array $row): float => (float) $row['order_amount'],
        );
    }

    /** @param list<int> $orderIds orders that have lines and are not there themselves */
    public function linesOf(array $orderIds): void
    {
        $this->report(
            kind: OrderDifference::LinesWithoutOrder,
            rowsByOrder: $this->reader->rowsBy(table: 'order_details', column: 'order_id', values: $orderIds),
            amountOf: $this->amountOfALine(...),
        );
    }

    /** A line that names no order can be found from none either. They are one difference for each currency, under order 0. */
    public function linesOfNoOrder(): void
    {
        $this->report(kind: OrderDifference::LinesWithoutOrder, rowsByOrder: [0 => $this->reader->linesOfNoOrder()], amountOf: $this->amountOfALine(...));
    }

    /** @param array<string, mixed> $line */
    private function amountOfALine(array $line): float
    {
        return (float) $line['price'] * (float) $line['qty'] - (float) $line['discount'];
    }

    /**
     * Once for each order and currency, under the id of the order: the market went with the order, and no other row of the two says it.
     *
     * @param array<int|string, list<array<string, mixed>>> $rowsByOrder
     * @param callable(array<string, mixed>): float $amountOf
     */
    private function report(OrderDifference $kind, array $rowsByOrder, callable $amountOf): void
    {
        foreach ($rowsByOrder as $orderId => $rows) {
            $amounts = [];

            foreach ($rows as $row) {
                $currency = strtoupper(trim((string) ($row['currency_code'] ?? ''))) ?: $this->baseCurrency;
                $amounts[$currency] = ($amounts[$currency] ?? 0.0) + $amountOf($row);
            }

            foreach ($amounts as $currency => $amount) {
                $this->tally->file(kind: $kind, id: (string) $orderId, market: '', currency: $currency, amount: $amount);
            }
        }
    }
}

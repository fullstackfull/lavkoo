<?php

namespace App\Services\Orders\Reconciliation;

use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityCheck;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;
use App\Services\Storefront\SmallestUnit;
use Closure;

/**
 * Proves, on a restored copy and without writing, that the money of the orders is one story: what an order says it costs is what its lines add up to, what
 * was captured is what it costs, what its delivery settled is what it was sold for, and what was given back is a part of it; and that a line or a settlement
 * has an order. Every row is read, a page at a time, up to the last one that existed when the run began, and every difference is put in a class:
 *
 *   A  an order that names no currency, read in the base currency
 *   B  a row this report does not judge, and why
 *   C  rounding the platform's own arithmetic leaves
 *   D  a difference an operator explained with evidence (a file of ids)
 *   E  unexplained, under the name of its kind: the one class that blocks a migration
 */
final readonly class OrderMoneyReconciler
{
    public function __construct(private SmallestUnit $units)
    {
    }

    /** @return list<CompatibilityCheck> */
    public function checks(ReadOnlyProbe $probe, OrderReconciliationOptions $options): array
    {
        $reader = new OrderMoneyReader($probe);
        $missing = $reader->missing();

        if ($missing !== []) {
            return [new CompatibilityCheck('orders', 'the orders can be compared', CompatibilityCheck::FAIL, implode('; ', $missing))];
        }

        $baseCurrency = $reader->baseCurrency();

        if ($baseCurrency === '') {
            return [new CompatibilityCheck('orders', 'the orders can be compared', CompatibilityCheck::FAIL, 'the store names no base currency')];
        }

        $tally = new OrderMoneyTally(
            units: $this->units,
            rounding: new PlatformRounding(units: $this->units, decimalsShown: $reader->decimalsShown()),
            options: $options,
        );
        $judged = ['reader' => $reader, 'tally' => $tally, 'baseCurrency' => $baseCurrency];
        $refunds = new RefundJudge(...$judged);
        $gone = new GoneOrderJudge(...$judged);

        $this->eachPage(until: $reader->lastId('orders'), read: $this->pagesOf($reader, 'orders'), judge: (new OrderJudge(...$judged))->judge(...));
        $this->eachOrderGone(reader: $reader, table: 'order_details', judge: $gone->linesOf(...));
        $gone->linesOfNoOrder();
        $this->eachOrderGone(reader: $reader, table: 'order_transactions', judge: $gone->settlementsOf(...));
        $this->eachPayment(reader: $reader, judge: new PaymentJudge(...$judged));
        $this->eachPage(until: $reader->lastId('refund_transactions'), read: $this->pagesOf($reader, 'refund_transactions'), judge: $refunds->judge(...));
        $this->eachPage(until: $reader->lastId('refund_requests'), read: $reader->refundsGivenBackWithoutARow(...), judge: $refunds->unrecorded(...));

        return $tally->checks();
    }

    /** @return Closure(int, int): list<array<string, mixed>> */
    private function pagesOf(OrderMoneyReader $reader, string $table): Closure
    {
        return static fn (int $after, int $until): array => $reader->pageAfter(table: $table, after: $after, until: $until);
    }

    /**
     * @param callable(int, int): list<array<string, mixed>> $read
     * @param callable(list<array<string, mixed>>): void $judge
     */
    private function eachPage(int $until, callable $read, callable $judge): void
    {
        $after = 0;

        while (($rows = $read($after, $until)) !== []) {
            $judge($rows);
            $after = (int) $rows[array_key_last($rows)]['id'];
        }
    }

    /** @param callable(list<int>): void $judge */
    private function eachOrderGone(OrderMoneyReader $reader, string $table, callable $judge): void
    {
        $after = -1;

        while (($orderIds = $reader->ordersGoneAfter(table: $table, after: $after)) !== []) {
            $judge($orderIds);
            $after = $orderIds[array_key_last($orderIds)];
        }
    }

    private function eachPayment(OrderMoneyReader $reader, PaymentJudge $judge): void
    {
        $after = '';

        while (($payments = $reader->capturedPaymentsAfter($after)) !== []) {
            $judge->judge($payments);
            $after = (string) $payments[array_key_last($payments)]['id'];
        }
    }
}

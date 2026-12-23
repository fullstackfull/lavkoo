<?php

namespace App\Services\Orders\Reconciliation;

/** Holds each order against its own lines, against what was captured for it, and against the row its delivery settled. */
final readonly class OrderJudge
{
    public function __construct(private OrderMoneyReader $reader, private OrderMoneyTally $tally, private string $baseCurrency)
    {
    }

    /** @param list<array<string, mixed>> $rows one page of orders */
    public function judge(array $rows): void
    {
        $orders = array_map(fn (array $row): OrderMoney => OrderMoney::from(row: $row, baseCurrency: $this->baseCurrency), $rows);
        $ids = array_map(static fn (OrderMoney $order): int => $order->id, $orders);
        $lines = $this->reader->lineTotalsOf($ids);
        $edits = $this->reader->rowsBy(table: 'order_edit_histories', column: 'order_id', values: $ids);
        $settled = $this->reader->rowsBy(table: 'order_transactions', column: 'order_id', values: $ids);

        foreach ($orders as $order) {
            $this->tally->read($order);
            $this->againstItsLines(order: $order, lines: $lines[$order->id] ?? null);
            $this->whatIsDue(order: $order, edits: $edits[$order->id] ?? []);

            if ($order->isDelivered()) {
                $this->againstItsSettlement(order: $order, settled: $settled[$order->id] ?? [], lines: $lines[$order->id] ?? null);
            }
        }

        $this->againstTheirPayments($orders);
    }

    /** @param array<string, mixed>|null $lines */
    private function againstItsLines(OrderMoney $order, ?array $lines): void
    {
        if ($lines === null) {
            $this->tally->same(amount: $order->costs(), against: 0, currency: $order->currency)
                ? $this->tally->notJudged(reason: NotJudged::NoLines, market: $order->market, currency: $order->currency, amount: $order->costs())
                : $this->tally->differs(kind: OrderDifference::Lines, order: $order, amount: abs($order->costs()));

            return;
        }

        $goods = (float) $lines['price'] - (float) $lines['discount'] - $order->amount('discount_amount');
        // A till may take its extra discount as a percentage of the goods; every other discount is an amount.
        $extraDiscount = $order->text('extra_discount_type') === 'percent' ? $goods * $order->amount('extra_discount') / 100 : $order->amount('extra_discount');

        $this->tally->compare(
            kind: OrderDifference::Lines,
            order: $order,
            amount: $order->costs(),
            against: $goods + $this->taxOnTop(order: $order, lines: $lines) + $order->amount('shipping_cost') - $extraDiscount - $order->amount('refer_and_earn_discount'),
            figures: (int) $lines['line_count'],
        );
    }

    /** The tax added to the prices. An order from before the order kept its own tax has it on its lines only; a tax inside the price is not added again. */
    private function taxOnTop(OrderMoney $order, array $lines): float
    {
        return match (true) {
            $order->text('tax_model') === 'include' => 0.0,
            $order->amount('total_tax_amount') > 0 => $order->amount('total_tax_amount'),
            default => (float) $lines['tax'],
        };
    }

    /** @param list<array<string, mixed>> $edits the order's edits, oldest first */
    private function whatIsDue(OrderMoney $order, array $edits): void
    {
        $last = $edits === [] ? null : $edits[array_key_last($edits)];

        if ($last !== null && !$order->isCollectedOnDelivery()) {
            $leftDue = ($last['order_due_payment_status'] ?? '') === 'unpaid' ? (float) ($last['order_due_amount'] ?? 0) : 0.0;
            $leftToGiveBack = ($last['order_return_payment_status'] ?? '') === 'pending' ? (float) ($last['order_return_amount'] ?? 0) : 0.0;
            $this->tally->compare(kind: OrderDifference::Due, order: $order, amount: $order->amount('edit_due_amount'), against: $leftDue);
            $this->tally->compare(kind: OrderDifference::ToGiveBack, order: $order, amount: $order->amount('edit_return_amount'), against: $leftToGiveBack);
        }

        if (in_array($order->text('order_status'), ['canceled', 'failed', 'returned'], true)) {
            return;
        }

        $due = $order->isPaid() ? $order->amount('edit_due_amount') : $order->amount('order_amount') + $order->amount('edit_due_amount');

        if ($due > 0) {
            $this->tally->stillDue(order: $order, amount: $due);
        }
        if ($order->amount('edit_return_amount') > 0) {
            $this->tally->stillToGiveBack(order: $order, amount: $order->amount('edit_return_amount'));
        }
    }

    /**
     * @param list<array<string, mixed>> $settled
     * @param array<string, mixed>|null $lines
     */
    private function againstItsSettlement(OrderMoney $order, array $settled, ?array $lines): void
    {
        $neverHasARow = !$order->isCollectedOnDelivery() && ($order->isATillSale() || $order->isFromAMarketplace());

        if ($settled === [] && $neverHasARow) {
            return;
        }
        if (count($settled) !== 1) {
            $this->tally->differs(kind: $settled === [] ? OrderDifference::SettlementMissing : OrderDifference::SettledTwice, order: $order, amount: $order->costs());

            return;
        }

        $row = $settled[0];
        $named = strtoupper(trim((string) ($row['currency_code'] ?? '')));

        if ($named !== '' && $named !== $order->currency) {
            $this->tally->differs(kind: OrderDifference::SettledCurrency, order: $order, amount: $order->costs());

            return;
        }
        if ($row['status'] !== 'disburse') {
            $this->tally->differs(kind: OrderDifference::SettlementOpen, order: $order, amount: $order->costs());
        }

        $this->settledAmount(order: $order, settled: (float) $row['order_amount'], lines: $lines);

        if (isset($row['admin_commission'])) {
            $this->tally->compare(kind: OrderDifference::SettledCommission, order: $order, amount: (float) $row['admin_commission'], against: $order->amount('admin_commission'));
        }
        if (isset($row['tax'])) {
            $this->tally->compare(kind: OrderDifference::SettledTax, order: $order, amount: (float) $row['tax'], against: $order->amount('total_tax_amount'));
        }
    }

    /**
     * What the transaction row should hold depends on when it was written. Cash and transfers write it on delivery, and an edit rewrites it: the whole order.
     * A payment taken at checkout writes it there and then: the goods and their tax, with the shipping in a column of its own.
     *
     * @param array<string, mixed>|null $lines
     */
    private function settledAmount(OrderMoney $order, float $settled, ?array $lines): void
    {
        if ($order->isCollectedOnDelivery() || $order->amount('edited_status') > 0 || $lines === null) {
            $this->tally->compare(kind: OrderDifference::SettledAmount, order: $order, amount: $settled, against: $order->costs());

            return;
        }

        $coupon = $order->amount('discount_amount');
        $goods = (float) $lines['price'] - (float) $lines['discount'] + $order->amount('total_tax_amount') - $coupon;
        $countsTheCoupon = $coupon > 0 && $this->tally->same(amount: $settled, against: $goods + $coupon, currency: $order->currency);

        $countsTheCoupon
            ? $this->tally->differs(kind: OrderDifference::SettledWithTheCoupon, order: $order, amount: $coupon)
            : $this->tally->compare(kind: OrderDifference::SettledAmount, order: $order, amount: $settled, against: $goods, figures: (int) $lines['line_count']);
    }

    /**
     * One payment pays for every order of its checkout, so the orders are added up under the payment's reference, whatever page they are on, and are judged
     * once: with the first of them.
     *
     * @param list<OrderMoney> $orders
     */
    private function againstTheirPayments(array $orders): void
    {
        $references = array_map(static fn (OrderMoney $order): string => $order->isFromAMarketplace() ? '' : $order->text('transaction_ref'), $orders);
        $captured = $this->reader->rowsBy(table: 'payment_requests', column: 'transaction_id', values: $references, and: 'AND is_paid = 1');
        $paidTogether = $this->reader->rowsBy(table: 'orders', column: 'transaction_ref', values: array_keys($captured));

        foreach ($orders as $index => $order) {
            $payments = $captured[$references[$index]] ?? [];

            if ($payments === []) {
                $this->withoutACapturedPayment($order);

                continue;
            }

            $together = array_map(fn (array $row): OrderMoney => OrderMoney::from(row: $row, baseCurrency: $this->baseCurrency), $paidTogether[$references[$index]] ?? []);

            if (!$order->isPaid()) {
                $this->tally->differs(kind: OrderDifference::CapturedNotPaid, order: $order, amount: $order->costs());
            }
            if (($together[0]->id ?? null) === $order->id) {
                $this->againstOnePayment(orders: $together, payments: $payments);
            }
        }
    }

    private function withoutACapturedPayment(OrderMoney $order): void
    {
        if (!$order->isPaid() || $order->costs() <= 0) {
            return;
        }

        $judgedElsewhere = $order->paidWithoutAGateway();

        $judgedElsewhere === null
            ? $this->tally->differs(kind: OrderDifference::PaymentMissing, order: $order, amount: $order->amount('order_amount'))
            : $this->tally->notJudged(reason: $judgedElsewhere, market: $order->market, currency: $order->currency, amount: $order->amount('order_amount'));
    }

    /**
     * @param list<OrderMoney> $orders every order the payment paid for
     * @param list<array<string, mixed>> $payments every captured payment under the one reference
     */
    private function againstOnePayment(array $orders, array $payments): void
    {
        $first = $orders[0];
        $cost = $this->chargedAtCheckout($orders);
        $currencies = array_unique(array_map(fn (array $payment): string => strtoupper(trim((string) $payment['currency_code'])) ?: $this->baseCurrency, $payments));
        $markets = array_unique(array_filter(array_map(static fn (array $payment): string => strtoupper(trim((string) ($payment['storefront_country'] ?? ''))), $payments)));

        if ($first->market !== '' && $markets !== [] && $markets !== [$first->market]) {
            $this->tally->differs(kind: OrderDifference::PaymentMarket, order: $first, amount: $cost);
        }

        $inOneCurrency = count(array_unique(array_map(static fn (OrderMoney $order): string => $order->currency, $orders))) === 1;

        if (!$inOneCurrency || array_values($currencies) !== [$first->currency]) {
            $inOneCurrency && !$first->namesItsCurrency && count($currencies) === 1
                ? $this->tally->notJudged(reason: NotJudged::ChargedInAnotherCurrency, market: $first->market, currency: $first->currency, amount: $cost)
                : $this->tally->differs(kind: OrderDifference::PaymentCurrency, order: $first, amount: $inOneCurrency ? $cost : $first->amount('order_amount'));

            return;
        }

        $this->tally->compare(
            kind: OrderDifference::PaymentAmount,
            order: $first,
            amount: array_sum(array_map(static fn (array $payment): float => (float) $payment['payment_amount'], $payments)),
            against: $cost,
            figures: count($orders),
        );
    }

    /**
     * What the orders cost when their payment was taken. A due paid later was added to the order's total and an amount given back was taken off it, and
     * neither of the two is in the payment.
     *
     * @param list<OrderMoney> $orders
     */
    private function chargedAtCheckout(array $orders): float
    {
        $edits = $this->reader->rowsBy(table: 'order_edit_histories', column: 'order_id', values: array_map(static fn (OrderMoney $order): int => $order->id, $orders));
        $cost = 0.0;

        foreach ($orders as $order) {
            $cost += $order->amount('order_amount');

            foreach ($edits[$order->id] ?? [] as $edit) {
                $cost -= ($edit['order_due_payment_status'] ?? '') === 'paid' ? (float) ($edit['order_due_amount'] ?? 0) : 0.0;
                $cost += ($edit['order_return_payment_status'] ?? '') === 'returned' ? (float) ($edit['order_return_amount'] ?? 0) : 0.0;
            }
        }

        return $cost;
    }
}

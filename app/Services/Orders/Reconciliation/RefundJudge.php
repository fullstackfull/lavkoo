<?php

namespace App\Services\Orders\Reconciliation;

use App\Services\RefundStatusService;

/** Holds each refund against the order it belongs to, against the request that approved it, and against the way the money went back. */
final readonly class RefundJudge
{
    private const TO_THE_WALLET = 'customer_wallet';

    public function __construct(private OrderMoneyReader $reader, private OrderMoneyTally $tally, private string $baseCurrency)
    {
    }

    /** @param list<array<string, mixed>> $refunds one page of refund rows */
    public function judge(array $refunds): void
    {
        $orderIds = array_map(static fn (array $refund): int => (int) $refund['order_id'], $refunds);
        $orders = $this->reader->rowsBy(table: 'orders', column: 'id', values: $orderIds);
        $ofTheOrder = $this->reader->rowsBy(table: 'refund_transactions', column: 'order_id', values: $orderIds);
        $requestIds = array_map(static fn (array $refund): int => (int) ($refund['refund_id'] ?? 0), $refunds);
        $requests = $this->reader->rowsBy(table: 'refund_requests', column: 'id', values: $requestIds);
        $credits = $this->reader->rowsBy(
            table: 'wallet_transactions',
            column: 'reference',
            values: array_map(static fn (int $id): string => RefundStatusService::REFUND_REFERENCE_PREFIX . $id, $requestIds),
        );
        $payments = $this->reader->rowsBy(
            table: 'payment_requests',
            column: 'transaction_id',
            values: array_map(static fn (array $rows): string => trim((string) $rows[0]['transaction_ref']), array_values($orders)),
            and: 'AND is_paid = 1',
        );

        foreach ($refunds as $refund) {
            $row = $orders[$refund['order_id']][0] ?? null;

            if ($row === null) {
                $this->tally->file(
                    kind: OrderDifference::RefundWithoutOrder,
                    id: (string) $refund['order_id'],
                    market: strtoupper(trim((string) ($refund['storefront_country'] ?? ''))),
                    currency: $this->currencyNamedBy($refund) ?: $this->baseCurrency,
                    amount: (float) $refund['amount'],
                );

                continue;
            }

            $order = OrderMoney::from(row: $row, baseCurrency: $this->baseCurrency);
            $request = $requests[$refund['refund_id'] ?? 0][0] ?? null;
            $this->againstItsOrder(refund: $refund, order: $order, ofTheOrder: $ofTheOrder[$order->id]);

            if ($request !== null) {
                $this->tally->compare(kind: OrderDifference::RefundAmount, order: $order, amount: (float) $refund['amount'], against: (float) $request['amount']);
            }

            $this->againstTheWayItWentBack(
                refund: $refund,
                order: $order,
                request: $request,
                credits: $credits[RefundStatusService::REFUND_REFERENCE_PREFIX . ($refund['refund_id'] ?? 0)] ?? [],
                payments: $payments[$order->text('transaction_ref')] ?? [],
                ofTheOrder: $ofTheOrder[$order->id],
            );
        }
    }

    /** @param list<array<string, mixed>> $requests approved as given back, with no refund row */
    public function unrecorded(array $requests): void
    {
        $orders = $this->reader->rowsBy(table: 'orders', column: 'id', values: array_map(static fn (array $request): int => (int) $request['order_id'], $requests));

        foreach ($requests as $request) {
            $order = isset($orders[$request['order_id']]) ? OrderMoney::from(row: $orders[$request['order_id']][0], baseCurrency: $this->baseCurrency) : null;

            $this->tally->file(
                kind: OrderDifference::RefundUnrecorded,
                id: (string) $request['order_id'],
                market: $order?->market ?? '',
                currency: $order?->currency ?? $this->baseCurrency,
                amount: (float) $request['amount'],
            );
        }
    }

    /**
     * @param array<string, mixed> $refund
     * @param list<array<string, mixed>> $ofTheOrder every refund of the order, oldest first
     */
    private function againstItsOrder(array $refund, OrderMoney $order, array $ofTheOrder): void
    {
        if (!$order->isPaid()) {
            $this->tally->differs(kind: OrderDifference::RefundOfUnpaidOrder, order: $order, amount: (float) $refund['amount']);
        }

        $named = $this->currencyNamedBy($refund);

        if ($named !== '' && $named !== $order->currency) {
            $this->tally->differs(kind: OrderDifference::RefundCurrency, order: $order, amount: (float) $refund['amount']);

            return;
        }

        $givenBack = array_sum(array_map(static fn (array $row): float => (float) $row['amount'], $ofTheOrder));
        $isTheFirst = $ofTheOrder[0]['id'] === $refund['id'];

        if ($isTheFirst && $givenBack > $order->amount('order_amount')) {
            $this->tally->compare(kind: OrderDifference::RefundOverOrder, order: $order, amount: $givenBack, against: $order->amount('order_amount'), figures: count($ofTheOrder));
        }
    }

    /**
     * @param array<string, mixed> $refund
     * @param array<string, mixed>|null $request
     * @param list<array<string, mixed>> $credits
     * @param list<array<string, mixed>> $payments
     * @param list<array<string, mixed>> $ofTheOrder
     */
    private function againstTheWayItWentBack(array $refund, OrderMoney $order, ?array $request, array $credits, array $payments, array $ofTheOrder): void
    {
        $toThePayment = (float) ($refund['original_payment_amount'] ?? 0);
        $itsCurrency = strtoupper(trim((string) ($refund['original_payment_currency'] ?? '')));

        if ($toThePayment > 0 && !$this->thePaymentTookIt(order: $order, payments: $payments, ofTheOrder: $ofTheOrder, currency: $itsCurrency)) {
            $this->tally->differs(kind: OrderDifference::RefundOtherWay, order: $order, amount: (float) $refund['amount']);
        }
        if (($refund['payment_method'] ?? '') !== self::TO_THE_WALLET) {
            return;
        }
        if ($credits === []) {
            $this->creditedUnderNoName(request: $request, amount: (float) $refund['amount'], order: $order)
                ? $this->tally->notJudged(reason: NotJudged::UnnamedWalletRefund, market: $order->market, currency: $order->currency, amount: (float) $refund['amount'])
                : $this->tally->differs(kind: OrderDifference::RefundNotInWallet, order: $order, amount: (float) $refund['amount']);

            return;
        }

        $inTheOrdersMoney = $toThePayment > 0 && $itsCurrency === $order->currency ? $toThePayment : (float) $refund['amount'];
        $this->tally->compare(
            kind: OrderDifference::RefundNotInWallet,
            order: $order,
            amount: array_sum(array_map(static fn (array $credit): float => (float) $credit['credit'], $credits)),
            against: $inTheOrdersMoney,
        );
    }

    /**
     * Whether the payment of the order was captured, in that currency, and for at least everything given back to it. Money that no gateway took, with
     * the goods or from the wallet, is recorded by the order alone, which costs what it took.
     *
     * @param list<array<string, mixed>> $payments
     * @param list<array<string, mixed>> $ofTheOrder
     */
    private function thePaymentTookIt(OrderMoney $order, array $payments, array $ofTheOrder, string $currency): bool
    {
        $took = $order->paidWithoutAGateway() !== null && $order->currency === $currency ? $order->amount('order_amount') : 0.0;

        foreach ($payments as $payment) {
            $took += (strtoupper(trim((string) $payment['currency_code'])) ?: $this->baseCurrency) === $currency ? (float) $payment['payment_amount'] : 0.0;
        }

        $givenBack = array_sum(array_map(static fn (array $row): float => (float) ($row['original_payment_amount'] ?? 0), $ofTheOrder));

        return $took > 0 && ($givenBack <= $took || $this->tally->same(amount: $givenBack, against: $took, currency: $currency));
    }

    /**
     * Whether the customer has a refund credit of this amount that names no refund, which is how every credit was written once.
     *
     * @param array<string, mixed>|null $request
     */
    private function creditedUnderNoName(?array $request, float $amount, OrderMoney $order): bool
    {
        $credits = $this->reader->rowsBy(
            table: 'wallet_transactions',
            column: 'user_id',
            values: [(int) ($request['customer_id'] ?? $order->amount('customer_id'))],
            and: "AND transaction_type = 'order_refund' AND (reference IS NULL OR reference = 'order_refund')",
        );

        foreach (array_merge(...array_values($credits)) as $credit) {
            if ($this->tally->same(amount: (float) $credit['credit'], against: $amount, currency: $order->currency)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $refund */
    private function currencyNamedBy(array $refund): string
    {
        return strtoupper(trim((string) ($refund['currency_code'] ?? '')));
    }
}

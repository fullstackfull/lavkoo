<?php

namespace App\Services\Orders\Reconciliation;

/** The other direction: every captured payment has to have become an order, a due that was paid, or a wallet that was filled. */
final readonly class PaymentJudge
{
    private const CHECKOUT = 'digital_payment_success';

    private const DUE = 'customer_order_edit_pay_due_amount_success';

    private const WALLET = 'add_fund_to_wallet_success';

    public function __construct(private OrderMoneyReader $reader, private OrderMoneyTally $tally, private string $baseCurrency)
    {
    }

    /** @param list<array<string, mixed>> $payments one page of captured payments */
    public function judge(array $payments): void
    {
        $references = array_map(static fn (array $payment): string => trim((string) $payment['transaction_id']), $payments);
        $orders = $this->reader->rowsBy(table: 'orders', column: 'transaction_ref', values: $references);
        $dues = $this->reader->rowsBy(table: 'order_edit_histories', column: 'order_due_transaction_ref', values: $references, and: "AND order_due_payment_status = 'paid'");
        $duesOrders = $this->reader->rowsBy(table: 'orders', column: 'id', values: array_map(static fn (array $edits): int => (int) $edits[0]['order_id'], array_values($dues)));

        foreach ($payments as $index => $payment) {
            $reference = $references[$index];
            $purpose = trim((string) ($payment['success_hook'] ?? ''));
            $due = $dues[$reference][0] ?? null;

            match (true) {
                isset($orders[$reference]) => null,
                $due !== null && isset($duesOrders[$due['order_id']]) => $this->againstTheDueItPaid(payment: $payment, due: $due, order: $duesOrders[$due['order_id']][0]),
                $purpose === self::WALLET => $this->notJudged(reason: NotJudged::WalletTopUp, payment: $payment),
                in_array($purpose, [self::CHECKOUT, self::DUE], true) => $this->tally->file(
                    kind: OrderDifference::PaymentWithoutOrder,
                    id: (string) $payment['id'],
                    market: strtoupper(trim((string) ($payment['storefront_country'] ?? ''))),
                    currency: $this->currencyOf($payment),
                    amount: (float) $payment['payment_amount'],
                ),
                default => $this->notJudged(reason: NotJudged::UnknownPurpose, payment: $payment),
            };
        }
    }

    /**
     * @param array<string, mixed> $payment
     * @param array<string, mixed> $due
     * @param array<string, mixed> $order
     */
    private function againstTheDueItPaid(array $payment, array $due, array $order): void
    {
        $order = OrderMoney::from(row: $order, baseCurrency: $this->baseCurrency);

        if ($this->currencyOf($payment) !== $order->currency) {
            $order->namesItsCurrency
                ? $this->tally->differs(kind: OrderDifference::PaymentCurrency, order: $order, amount: (float) $due['order_due_amount'])
                : $this->notJudged(reason: NotJudged::ChargedInAnotherCurrency, payment: $payment);

            return;
        }

        $this->tally->compare(kind: OrderDifference::PaymentAmount, order: $order, amount: (float) $payment['payment_amount'], against: (float) $due['order_due_amount']);
    }

    /** @param array<string, mixed> $payment */
    private function notJudged(NotJudged $reason, array $payment): void
    {
        $this->tally->notJudged(
            reason: $reason,
            market: strtoupper(trim((string) ($payment['storefront_country'] ?? ''))),
            currency: $this->currencyOf($payment),
            amount: (float) $payment['payment_amount'],
        );
    }

    /** @param array<string, mixed> $payment */
    private function currencyOf(array $payment): string
    {
        return strtoupper(trim((string) $payment['currency_code'])) ?: $this->baseCurrency;
    }
}

<?php

namespace App\Services\Orders\Reconciliation;

use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;

/**
 * Reads the rows an order's money is spread over, a page at a time and through the read-only probe, on the database the operator named.
 *
 * It asks only for the columns that are there: the report has to run on a copy of a store that has not run every migration, and a column that is absent is
 * read as nothing recorded.
 */
final class OrderMoneyReader
{
    public const PAGE = 400;

    private const COLUMNS = [
        'orders' => [
            'id', 'customer_id', 'payment_status', 'order_status', 'payment_method', 'transaction_ref', 'order_type', 'order_amount', 'edit_due_amount',
            'edit_return_amount', 'edited_status', 'shipping_cost', 'discount_amount', 'extra_discount', 'extra_discount_type', 'refer_and_earn_discount',
            'total_tax_amount', 'tax_model', 'admin_commission', 'storefront_country', 'currency_code',
        ],
        'order_details' => ['id', 'order_id', 'price', 'qty', 'discount', 'currency_code'],
        'payment_requests' => ['id', 'payment_amount', 'currency_code', 'success_hook', 'additional_data', 'is_paid', 'transaction_id', 'storefront_country'],
        'order_transactions' => ['id', 'order_id', 'order_amount', 'admin_commission', 'tax', 'status', 'currency_code'],
        'order_edit_histories' => [
            'id', 'order_id', 'order_due_amount', 'order_due_payment_status', 'order_due_transaction_ref', 'order_return_amount', 'order_return_payment_status',
        ],
        'refund_transactions' => [
            'id', 'order_id', 'refund_id', 'payment_method', 'payment_status', 'amount', 'currency_code', 'storefront_country',
            'original_payment_amount', 'original_payment_currency',
        ],
        'refund_requests' => ['id', 'order_id', 'customer_id', 'status', 'amount'],
        'wallet_transactions' => ['id', 'user_id', 'credit', 'transaction_type', 'reference'],
    ];

    /** Without these there is no proof to give, whatever else is there. */
    private const NEEDED = [
        'orders' => ['id', 'payment_status', 'order_status', 'payment_method', 'transaction_ref', 'order_amount'],
        'order_details' => ['order_id', 'price', 'qty', 'discount'],
        'payment_requests' => ['id', 'payment_amount', 'currency_code', 'is_paid', 'transaction_id'],
        'order_transactions' => ['order_id', 'order_amount', 'status'],
        'refund_transactions' => ['id', 'order_id', 'amount'],
        'refund_requests' => ['id', 'order_id', 'status', 'amount'],
    ];

    /** @var array<string, list<string>> */
    private array $present = [];

    public function __construct(private readonly ReadOnlyProbe $probe)
    {
    }

    /** @return list<string> what this database lacks for the comparison to be made at all */
    public function missing(): array
    {
        $missing = [];

        foreach (self::NEEDED as $table => $columns) {
            $there = $this->probe->columns($table);
            $absent = array_filter($columns, static fn (string $column): bool => !isset($there[$column]));

            if ($there === []) {
                $missing[] = "the table {$table} does not exist";
            } elseif ($absent !== []) {
                $missing[] = "{$table} has no column " . implode(', ', $absent);
            }
        }

        return $missing;
    }

    public function lastId(string $table): int
    {
        return (int) $this->probe->select("SELECT COALESCE(MAX(id), 0) AS last_id FROM {$table}")[0]['last_id'];
    }

    /** @return list<array<string, mixed>> the next page of a table with numeric keys, up to the last row there was when the run began */
    public function pageAfter(string $table, int $after, int $until): array
    {
        return $this->probe->select("SELECT {$this->columnsOf($table)} FROM {$table} WHERE id > ? AND id <= ? ORDER BY id LIMIT " . self::PAGE, [$after, $until]);
    }

    /** @return list<array<string, mixed>> the next page of captured payments: their key is text, so they are walked in the order of the text */
    public function capturedPaymentsAfter(string $after): array
    {
        return $this->probe->select(
            "SELECT {$this->columnsOf('payment_requests')} FROM payment_requests WHERE is_paid = 1 AND id > ? ORDER BY id LIMIT " . self::PAGE,
            [$after],
        );
    }

    /**
     * @param list<int|string> $values
     * @return array<string, list<array<string, mixed>>> the rows whose column holds one of the values, by that value
     */
    public function rowsBy(string $table, string $column, array $values, string $and = ''): array
    {
        $values = array_values(array_unique(array_filter(array_map(strval(...), $values), static fn (string $value): bool => $value !== '')));

        if ($values === [] || !in_array($column, $this->presentIn($table), true)) {
            return [];
        }

        $rows = [];
        // One table of the shop was created without a key of its own, and its rows are then in no order that means anything.
        $order = in_array('id', $this->presentIn($table), true) ? 'id' : $column;

        foreach (array_chunk($values, self::PAGE) as $chunk) {
            $marks = implode(', ', array_fill(0, count($chunk), '?'));

            // As text: a reference made of digits, sent as a number, would be compared with the text column as a number, without its index.
            $rowsOfTheChunk = $this->probe->select("SELECT {$this->columnsOf($table)} FROM {$table} WHERE {$column} IN ({$marks}) {$and} ORDER BY {$order}", $chunk);

            foreach ($rowsOfTheChunk as $row) {
                $rows[(string) $row[$column]][] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param list<int> $orderIds
     * @return array<int, array<string, mixed>> what the lines of each order add up to
     */
    public function lineTotalsOf(array $orderIds): array
    {
        $there = $this->probe->columns('order_details');
        $tax = isset($there['tax']) ? 'COALESCE(SUM(' . (isset($there['tax_model']) ? "CASE WHEN tax_model = 'include' THEN 0 ELSE tax END" : 'tax') . '), 0)' : '0';
        $marks = implode(', ', array_fill(0, count($orderIds), '?'));
        $totals = [];

        $rows = $this->probe->select(
            "SELECT order_id, COUNT(*) AS line_count, COALESCE(SUM(price * qty), 0) AS price, COALESCE(SUM(discount), 0) AS discount, {$tax} AS tax
             FROM order_details WHERE order_id IN ({$marks}) GROUP BY order_id",
            $orderIds,
        );

        foreach ($rows as $row) {
            $totals[(int) $row['order_id']] = $row;
        }

        return $totals;
    }

    /** @return list<int> the next orders that rows of the table name and that are not there */
    public function ordersGoneAfter(string $table, int $after): array
    {
        $rows = $this->probe->select(
            "SELECT DISTINCT t.order_id AS order_id FROM {$table} t
             WHERE t.order_id > ? AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.id = t.order_id) ORDER BY t.order_id LIMIT " . self::PAGE,
            [$after],
        );

        return array_map(static fn (array $row): int => (int) $row['order_id'], $rows);
    }

    /** @return list<array<string, mixed>> the lines that name no order at all, as one line for each currency */
    public function linesOfNoOrder(): array
    {
        $currency = in_array('currency_code', $this->presentIn('order_details'), true) ? 'currency_code' : 'NULL';

        return $this->probe->select(
            "SELECT {$currency} AS currency_code, SUM(price * qty) AS price, 1 AS qty, SUM(discount) AS discount
             FROM order_details WHERE order_id IS NULL GROUP BY {$currency}",
        );
    }

    /** @return list<array<string, mixed>> requests that say the money was given back, with no refund row to show for it */
    public function refundsGivenBackWithoutARow(int $after, int $until): array
    {
        if (!in_array('refund_id', $this->presentIn('refund_transactions'), true)) {
            return [];
        }

        return $this->probe->select(
            "SELECT {$this->columnsOf('refund_requests')} FROM refund_requests
             WHERE status = 'refunded' AND id > ? AND id <= ? AND NOT EXISTS (SELECT 1 FROM refund_transactions t WHERE t.refund_id = refund_requests.id)
             ORDER BY id LIMIT " . self::PAGE,
            [$after, $until],
        );
    }

    /** The currency every amount without one is in, as the inspected store records it; an empty code when it records none. */
    public function baseCurrency(): string
    {
        if ($this->probe->columns('business_settings') === [] || $this->probe->columns('currencies') === []) {
            return '';
        }

        $rows = $this->probe->select(
            "SELECT c.code AS code FROM currencies c WHERE c.id = (SELECT value FROM business_settings WHERE type = 'system_default_currency' LIMIT 1)",
        );

        return strtoupper(trim((string) ($rows[0]['code'] ?? '')));
    }

    /** To how many decimals the inspected store shows money, which is what its screens cut an amount to. */
    public function decimalsShown(): int
    {
        $rows = $this->probe->columns('business_settings') === []
            ? []
            : $this->probe->select("SELECT value FROM business_settings WHERE type = 'decimal_point_settings' LIMIT 1");
        $value = trim((string) ($rows[0]['value'] ?? ''), " \"");

        return ctype_digit($value) ? (int) $value : 2;
    }

    private function columnsOf(string $table): string
    {
        return implode(', ', $this->presentIn($table));
    }

    /** @return list<string> */
    private function presentIn(string $table): array
    {
        if (!isset($this->present[$table])) {
            $there = $this->probe->columns($table);
            $this->present[$table] = array_values(array_filter(self::COLUMNS[$table], static fn (string $column): bool => isset($there[$column])));
        }

        return $this->present[$table];
    }
}

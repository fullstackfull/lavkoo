<?php

namespace Tests\Support\Concurrency;

use App\Models\Order;
use App\Traits\OrderEditManager;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in the order-edit half of the restock race
 * ({@see \Tests\Feature\Concurrency\RestockBudgetConcurrencyTest}).
 *
 * The FOURTH writer of an order line's stock, reached from the order edit screen by eight controllers. The other three
 * are raced by {@see ReturnReceiptOperations}; this one had no race at all, which is what axis-M's "no path restocks
 * more than was sold" named as its next step.
 */
final class OrderEditRestockOperations
{
    /**
     * Rebuilds an order's lines the way `Vendor\Order\OrderEditController` does: the order and its lines are loaded
     * OUTSIDE any transaction, exactly as a controller loads them from a request, then the writer runs.
     *
     * The load is before the wait on purpose. Each process holds its own stale copy of the lines while the others
     * catch up, which is the state a second edit of the same order is really in -- two people on the same screen --
     * and it is what makes a budget read before a lock observable.
     *
     * @param array{order: int, product: int, qty: int, variant?: string|null, hold_microseconds?: int} $args
     * @return array{ok: bool, edited: int}
     */
    public static function editOrderLines(array $args): array
    {
        $order = Order::with('details')->findOrFail($args['order']);
        usleep((int) ($args['hold_microseconds'] ?? 0));
        $writer = self::writer();

        // INSIDE a transaction, because that is the only shape production runs: `generateEditOrder` wraps
        // `writeEditedOrder` in `DB::transaction`, and the writer's own line lock is `lockForUpdate` -- which in
        // auto-commit releases the instant its SELECT returns, so a race measured outside a transaction would be
        // measuring a lock production does not take.
        DB::transaction(static fn () => $writer->addAndUpdateProductsInOrderDetails(
            order: $order,
            editedOrder: [[
                'product_id' => (int) $args['product'],
                'variant' => $args['variant'] ?? null,
                'qty' => (int) $args['qty'],
                'price' => 10,
                'discount' => 0,
                'seller_id' => null,
                'product_details' => null,
                'tax_model' => 'exclude',
                'delivery_status' => 'confirmed',
                'payment_status' => 'paid',
                'variation' => null,
            ]],
            taxSummary: ['applied_tax_cart_list' => []],
        ));

        return ['ok' => true, 'edited' => (int) $args['product']];
    }

    /**
     * The trait as a controller holds it.
     *
     * No schema change here on purpose: several workers run this at the same instant, and two of them adding one
     * column is `1060 Duplicate column name`. The columns the writer writes are added once, by the test, in
     * {@see \Tests\Feature\Concurrency\RestockBudgetConcurrencyTest::buildOrdersTable()}.
     */
    private static function writer(): object
    {
        return new class {
            use OrderEditManager;
        };
    }
}

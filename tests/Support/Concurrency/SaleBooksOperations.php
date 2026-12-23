<?php

namespace Tests\Support\Concurrency;

use App\Models\Order;
use App\Services\Marketplace\RefundReversalService;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use Illuminate\Support\Facades\DB;

/** What a worker process does in the races over one sale's books ({@see \Tests\Feature\Concurrency\TheBooksOfAnEditedSaleRaceTest}). */
final class SaleBooksOperations
{
    /**
     * An edit as `OrderEditManager::generateEditOrder()` saves one: the order's row held, its line changed, and the ledger asked last, in one transaction.
     *
     * @param array{order: int, edit: int, quantity: int} $args
     */
    public static function edit(array $args): int
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);

        DB::transaction(static function () use ($args): void {
            Order::query()->whereKey($args['order'])->lockForUpdate()->first();
            DB::table('order_details')->where('order_id', $args['order'])->update(['qty' => $args['quantity']]);
            app(TheLedgerFollowsAnEdit::class)->record(orderId: $args['order'], editId: $args['edit']);
        });

        return $args['quantity'];
    }

    /**
     * The ledger asked of an edit that is already saved, as a request sent twice asks it.
     *
     * @param array{order: int, edit: int} $args
     */
    public static function askAgain(array $args): bool
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);
        DB::transaction(static fn () => app(TheLedgerFollowsAnEdit::class)->record(orderId: $args['order'], editId: $args['edit']));

        return true;
    }

    /** @param array{line: int, amount: float, refund: int} $args */
    public static function refund(array $args): ?array
    {
        return app(RefundReversalService::class)
            ->reverseForOrderLine(orderDetailsId: $args['line'], refundedAmount: (float) $args['amount'], refundReference: $args['refund']);
    }
}

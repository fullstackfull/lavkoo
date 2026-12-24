<?php

namespace Tests\Support\Concurrency;

use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Refund\RefundFlows;

/**
 * The admin refund, return-amount and order-status actions, each run in its own process against the same order. Events and mail
 * are faked in the worker, so no notification leaves the process.
 */
final class RefundOperations
{
    /** Long enough for the other process to arrive at the row that is held, which is all it is for. */
    private const HOLD_MICROSECONDS = 700_000;

    private const THE_CANCELLATION_HAS_PAID = 'the_cancellation_has_paid';

    private const THE_DESK_HAS_THE_ORDER = 'the_desk_has_the_order';

    public static function markRefunded(): bool
    {
        self::silence();

        return array_key_exists('message', RefundFlows::markRefunded());
    }

    public static function returnAmountToWallet(array $args): bool
    {
        self::silence();
        RefundFlows::returnAmountToWallet(amount: (string) $args['amount']);

        return true;
    }

    public static function changeOrderStatus(array $args): bool
    {
        self::silence();
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => $args['rule'] ?? WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY]);
        RefundFlows::changeOrderStatus(status: (string) $args['status']);

        return true;
    }

    /** Cancels the order and stands still between paying its customer and committing, which is when the other request is let go. */
    public static function cancelWhileAnotherArrives(array $args): bool
    {
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'insert into `wallet_transactions`')) {
                Rendezvous::mark(self::THE_CANCELLATION_HAS_PAID);
                usleep(self::HOLD_MICROSECONDS);
            }
        });

        return self::changeOrderStatus(['status' => 'canceled'] + $args);
    }

    /** The desk marks the refund paid while a cancellation that has paid is not yet committed: false when it was refused. */
    public static function markRefundedAfterACancellation(): bool
    {
        Rendezvous::waitFor(self::THE_CANCELLATION_HAS_PAID);

        return self::markRefunded();
    }

    /** The panel moves the order on, having read it before the cancellation that has paid is committed. */
    public static function confirmAfterACancellation(array $args): bool
    {
        Rendezvous::waitFor(self::THE_CANCELLATION_HAS_PAID);

        return self::changeOrderStatus(['status' => 'confirmed'] + $args);
    }

    /** The desk has claimed the refund and holds the order, and stands still before it pays, which is when the cancellation is let go. */
    public static function markRefundedWhileACancellationArrives(): bool
    {
        DB::listen(static function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'from `orders`') && str_ends_with($query->sql, 'for update')) {
                Rendezvous::mark(self::THE_DESK_HAS_THE_ORDER);
                usleep(self::HOLD_MICROSECONDS);
            }
        });

        return self::markRefunded();
    }

    public static function cancelAfterTheDeskTookTheOrder(array $args): bool
    {
        Rendezvous::waitFor(self::THE_DESK_HAS_THE_ORDER);

        return self::changeOrderStatus(['status' => 'canceled'] + $args);
    }

    private static function silence(): void
    {
        Event::fake();
        Mail::fake();
    }
}

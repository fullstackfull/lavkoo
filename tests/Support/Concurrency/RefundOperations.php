<?php

namespace Tests\Support\Concurrency;

use App\Services\Refund\WhatACancellationGaveBack;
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

    /** Cancels the order and stands still between paying its customer and committing, which is when the desk is let go. */
    public static function cancelWhileTheDeskArrives(): bool
    {
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'insert into `wallet_transactions`')) {
                Rendezvous::mark(self::THE_CANCELLATION_HAS_PAID);
                usleep(self::HOLD_MICROSECONDS);
            }
        });

        return self::changeOrderStatus(['status' => 'canceled']);
    }

    /** What the refund desk has to know before it pays, asked while a cancellation that has paid is not yet committed. */
    public static function lookAsTheDeskAfterACancellation(): ?float
    {
        Rendezvous::waitFor(self::THE_CANCELLATION_HAS_PAID);

        return DB::transaction(static fn (): ?float => app(WhatACancellationGaveBack::class)->forTheOrderHeld(orderId: RefundFlows::ORDER_ID));
    }

    /** The desk takes the order first and stands still before it marks the refund paid, which is when the cancellation is let go. */
    public static function refundAsTheDeskWhileACancellationArrives(): ?float
    {
        return DB::transaction(static function (): ?float {
            $gaveBack = app(WhatACancellationGaveBack::class)->forTheOrderHeld(orderId: RefundFlows::ORDER_ID);
            Rendezvous::mark(self::THE_DESK_HAS_THE_ORDER);
            usleep(self::HOLD_MICROSECONDS);
            DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->update(['status' => 'refunded']);

            return $gaveBack;
        });
    }

    public static function cancelAfterTheDeskTookTheOrder(): bool
    {
        Rendezvous::waitFor(self::THE_DESK_HAS_THE_ORDER);

        return self::changeOrderStatus(['status' => 'canceled']);
    }

    private static function silence(): void
    {
        Event::fake();
        Mail::fake();
    }
}

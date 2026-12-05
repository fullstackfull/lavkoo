<?php

namespace Tests\Support\Concurrency;

use App\Events\AddFundToWalletEvent;
use App\Models\PaymentRequest;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\SettlesAConfirmedPayment;
use Illuminate\Support\Facades\Event;

/** What the wallet top-up concurrency test runs in each process. */
final class WalletTopUpOperations
{
    /**
     * Hands one confirmed payment to the top-up, as the callback of a gateway does.
     *
     * @param array{payment_request: string} $args
     */
    public static function handOver(array $args): string
    {
        Event::fake([AddFundToWalletEvent::class]);

        add_fund_to_wallet_success(PaymentRequest::findOrFail($args['payment_request']));

        return 'handed over';
    }

    /**
     * Claims one gateway reference in the confirmation register, which is the narrowest drive of its `INSERT IGNORE`.
     *
     * The register's own idempotency -- the SAME reference claimed twice -- is what `AGatewayConfirmationSettlesItsOwnPaymentTest`
     * proves. What this exists for is the other shape: several DIFFERENT references claimed at the same instant, which is distinct
     * keys into one unique index rather than a duplicate, and is what deadlocked `inventory_pools`.
     *
     * @param array{gateway: string, reference: string, payment_request: string} $args
     */
    public static function claimAReference(array $args): string
    {
        $held = app(GatewayConfirmations::class)->hold(
            gateway: $args['gateway'],
            reference: $args['reference'],
            paymentId: $args['payment_request'],
        );

        return $held ? 'held' : 'already held';
    }

    /**
     * Settles one confirmed payment through the REAL service, which is the path that matters.
     *
     * {@see claimAReference} claims the register in autocommit, and a lone `INSERT IGNORE` can only deadlock against
     * another lone one -- which needs them to insert in opposite orders and is hard to arrange with one statement each.
     * `SettlesAConfirmedPayment::settle` is different and is what production runs: the claim is made INSIDE a
     * transaction that then UPDATEs `payment_requests`, so each process holds the confirmation index's gap lock while
     * going on to take a row lock. Two of those, on two adjacent references, is the shape a cycle can close around --
     * and it is the shape `inventory_pools` deadlocked in.
     *
     * @param array{gateway: string, reference: string, payment_request: string, minor_units: int, currency: string} $args
     */
    public static function settleAConfirmedPayment(array $args): string
    {
        $settled = app(SettlesAConfirmedPayment::class)->settle(
            gateway: $args['gateway'],
            paymentId: $args['payment_request'],
            reference: $args['reference'],
            minorUnits: $args['minor_units'],
            currency: $args['currency'],
        );

        return $settled === null ? 'not settled' : 'settled';
    }
}

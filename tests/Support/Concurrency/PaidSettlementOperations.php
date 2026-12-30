<?php

namespace Tests\Support\Concurrency;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\GatewayTransactionState;
use App\Services\Payments\OneOrderPerPayment;
use App\Services\Refund\GivenBack;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\Storefront\RefundPayout;
use App\Utils\OrderManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\BuildsApiAddressSchema;

/**
 * What a worker process does in the paid-callback concurrency test: build the orders of one gateway payment through the real order writer,
 * with exactly the data the settlement hook hands it -- paid, carrying the gateway's reference and the payment's own row.
 *
 * It calls the order writer rather than the hook on purpose. The hook's first act is to read whether an order for this reference exists,
 * and that read would answer the question in the lucky orderings where one delivery finishes before the other starts. Going straight to the
 * writer leaves only one thing between two deliveries and two orders: the claim made inside the order's transaction, which is the subject.
 */
final class PaidSettlementOperations
{
    /** Long enough for the other process to have read the same order, which is all it is for. */
    private const HOLD_MICROSECONDS = 700_000;

    /**
     * @param array{customer: int, address: int, reference: string, payment: string} $args
     * @return list<int> the ids of the orders written; empty when another delivery had already written them
     */
    public static function settle(array $args): array
    {
        self::useTaxIncludedPrices();
        $customer = User::findOrFail($args['customer']);
        request()->merge(['user' => $customer]);
        request()->setUserResolver(static fn () => $customer);

        return OrderManager::generateOrder(data: [
            'is_guest' => 0, 'customer_id' => $customer->id, 'order_status' => 'confirmed', 'payment_method' => 'ssl_commerz',
            'payment_status' => 'paid', 'transaction_ref' => $args['reference'], 'payment_record_id' => $args['payment'],
            'requestObj' => request(), 'address_id' => $args['address'], 'enforce_address_rules' => false,
            'stock_policy' => 'allow_oversell',
        ]);
    }

    /**
     * The claim alone, with the order written late: long enough for the other delivery to be waiting for the payment's row when it is.
     *
     * @param array{reference: string, payment: string} $args
     */
    public static function claimAndWriteLate(array $args): bool
    {
        return DB::transaction(static function () use ($args): bool {
            $mayBuild = app(OneOrderPerPayment::class)->mayBuild(paymentId: $args['payment'], transactionRef: $args['reference'], paymentStatus: 'paid');
            if ($mayBuild) {
                usleep(self::HOLD_MICROSECONDS);
                DB::table('orders')->insert(['id' => getmypid(), 'transaction_ref' => $args['reference']]);
            }

            return $mayBuild;
        });
    }

    /**
     * The whole settlement hook, for the guest who asks to be registered while paying: the find-or-create of the customer
     * AND the order, in the order and the scope the real callback runs them in.
     *
     * The hook rather than the writer, this time, because the subject is the step the hook takes BEFORE it reaches the
     * writer. `digital_payment_place_orders` creates the customer outside and ahead of any transaction, so the claim that
     * makes one order per payment cannot answer for it.
     *
     * @param array{payment: string, reference: string, guest: int, address: int, email: string, phone: string} $args
     * @return array{orders: list<int>, customers: int} what this delivery built, and how many customers now carry that e-mail
     */
    public static function registerAndSettle(array $args): array
    {
        self::useTaxIncludedPrices();

        $payment = PaymentRequest::findOrFail($args['payment']);

        digital_payment_place_orders($payment);

        return [
            'orders' => DB::table('orders')->where('transaction_ref', $args['reference'])->pluck('id')->all(),
            'customers' => DB::table('users')->where('email', $args['email'])->count(),
        ];
    }

    /**
     * The settlement hook for a payment that kept its basket, and why it wrote no order where it did not. Two workers are given two PAYMENTS here: the
     * customer paid for one basket twice, and both gateways answer at the same moment.
     *
     * @param array{payment: string} $args
     */
    public static function settleAKeptBasket(array $args): ?string
    {
        self::useTaxIncludedPrices();

        try {
            digital_payment_place_orders(PaymentRequest::findOrFail($args['payment']));

            return null;
        } catch (PaidBasketCannotBeOrderedException $refused) {
            return $refused->reason;
        }
    }

    /**
     * One return of the customer's browser from a gateway that says it took the money.
     *
     * @param array{payment: string, reference: string} $args
     * @return string the page the customer is sent to
     */
    public static function concludeAReturn(array $args): string
    {
        self::useTaxIncludedPrices();

        return app(ConcludesAGatewayReturn::class)->pageFor(
            gateway: 'paytabs',
            payment: PaymentRequest::findOrFail($args['payment']),
            state: GatewayTransactionState::paid(reference: $args['reference'], minorUnits: 10000, currency: 'SAR', merchantReference: $args['payment']),
        );
    }

    /**
     * The hook a gateway's confirmation of an edited order's due calls. The order is read and stands still before the hook writes, which is where a
     * second confirmation of the same payment finds the due still open.
     *
     * @param array{payment: string} $args
     */
    public static function settleADue(array $args): bool
    {
        Event::fake();
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'select * from `orders`')) {
                usleep(self::HOLD_MICROSECONDS);
            }
        });

        customer_order_edit_pay_due_amount_success((array) DB::table('payment_requests')->where('id', $args['payment'])->first());

        return true;
    }

    /**
     * A refund of the desk taking its money out of an order's payments, in the transaction that would give it. It stands still with the payments read
     * and nothing written yet, which is where a second return of the same order would find the same money still there.
     *
     * @param array{refund: int, order: int, stored: int} $args
     */
    public static function takeARefundOutOfThePayments(array $args): string
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.payment_accounts.enabled' => true,
            'gcc.storefronts.refunds.from_original_payment' => true,
        ]);
        DB::listen(static function (QueryExecuted $query): void {
            if (preg_match('/^select .* from `order_payment_returns`/', $query->sql) === 1) {
                usleep(self::HOLD_MICROSECONDS);
            }
        });

        $order = DB::table('orders')->where('id', $args['order'])->first();

        return DB::transaction(static fn (): string => (string) app(RefundPayout::class)->take(
            what: GivenBack::byTheDesk($args['refund']),
            order: $order,
            stored: $args['stored'],
            by: WhatAnOrderGaveBack::INTO_THE_WALLET,
        )['amount']);
    }

    /** The tax set-up lives in the cache, which is private to each process: every worker puts in the one the test process uses. */
    private static function useTaxIncludedPrices(): void
    {
        (new class {
            use BuildsApiAddressSchema {
                useTaxIncludedPrices as public;
            }
        })->useTaxIncludedPrices();
    }
}

<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a payment covered at the moment it was taken: written here and nowhere else, whichever way the payment came in (D1-10).
 *
 * An order's amount is what the order costs NOW. An edit moves it, a due paid later is a second payment for the same order, and one payment can
 * pay for the orders of several shops. So the day an amount is given back, nothing about the order says how much of the money that was taken
 * it stands for. This is that statement, one row for each order a payment paid for: the stored amount it covered, beside the payment's own id,
 * amount and currency.
 *
 * Every way of paying arrives at one of five places, and each of them asks this inside the transaction that settles the payment:
 *
 *  - an order placed by a gateway payment, by its confirmation, its webhook or the sweep of unsettled payments, and by a promise to pay later:
 *    all of them build the order in the one writer of `App\Utils\OrderManager`;
 *  - an order placed from the wallet, in the same place, whose payment is the wallet's own debit;
 *  - the due of an edited order, paid later by a gateway (`customer_order_edit_pay_due_amount_success()`) or from the wallet
 *    (`App\Traits\OrderEditManager`);
 *  - a counter sale the wallet was debited for, at either till.
 *
 * It is written whatever `gcc.storefronts.refunds.from_original_payment` says, from the day the migration has run. It moves no money and changes
 * no figure, and it cannot be made afterwards: a record that began with the switch would leave every order paid before that day without one. It
 * is READ only by a refund that follows the original payment.
 *
 * What is never written: a row for an order whose own payment was not recorded. Its due would stand alone and say that the due is all that was
 * ever paid, so an order paid before the record existed goes on without one and keeps the answer it has.
 */
#[Singleton]
final class WhatAPaymentCovered
{
    /** The payment is a row of `payment_requests`: a card, a link, a promise to pay later. */
    public const GATEWAY = 'gateway';

    /** The payment is the wallet's own debit, a row of `wallet_transactions`. */
    public const WALLET = 'wallet';

    private const TABLE = 'order_payment_shares';

    /** The table each kind of payment is a row of, and the column that holds what was taken. */
    private const LEDGERS = [
        self::GATEWAY => ['table' => 'payment_requests', 'amount' => 'payment_amount'],
        self::WALLET => ['table' => 'wallet_transactions', 'amount' => 'debit'],
    ];

    /** The places a stored amount is kept to, which is every digit an amount of the platform has. */
    private const PLACES = 20;

    /** What twenty places and a float may differ by. */
    private const A_HAIR = 0.000001;

    private bool $isMigrated = false;

    /** Asked again for as long as the answer is no, so a worker that started before the migration writes the record once it has run. */
    public function isRecorded(): bool
    {
        return $this->isMigrated = $this->isMigrated || Schema::hasTable(self::TABLE);
    }

    /**
     * One payment paid for these orders, which is what a checkout and a till know. What it covered of each is the amount the order was written with.
     *
     * @param list<int|string> $orderIds
     * @param string $paidBy {@see GATEWAY} or {@see WALLET}
     * @param mixed $paymentId the payment's own row, when the caller was told it
     * @param mixed $reference the reference the orders carry, which finds a gateway payment nobody named
     * @param float|null $partPaid what the payment covers of the orders together, in the money they are stored in, where it is less than they cost
     */
    public function ofTheOrders(array $orderIds, string $paidBy, mixed $paymentId, mixed $reference = null, ?float $partPaid = null): void
    {
        if ($orderIds === [] || !$this->isRecorded()) {
            return;
        }

        $amounts = DB::table('orders')->whereIn('id', $orderIds)->orderBy('id')->pluck('order_amount', 'id')->all();
        $inAll = array_sum($amounts);

        $this->write(
            paidBy: $paidBy,
            payment: $this->paymentOf(paidBy: $paidBy, paymentId: $paymentId, reference: $reference),
            covered: $partPaid === null || $inAll <= 0 ? $amounts : array_map(static fn (string|float|int $amount): float => $amount * $partPaid / $inAll, $amounts),
        );
    }

    /**
     * One payment paid the due an edit had left on an order that was paid for before.
     *
     * @param string|float $due in the amounts the order is stored in
     */
    public function ofADue(int|string $orderId, string|float $due, string $paidBy, mixed $paymentId, mixed $reference = null): void
    {
        if ($this->of($orderId)->isEmpty()) {
            return;
        }

        $this->write(
            paidBy: $paidBy,
            payment: $this->paymentOf(paidBy: $paidBy, paymentId: $paymentId, reference: $reference),
            covered: [$orderId => $due],
        );
    }

    /**
     * The payments that paid for an order, the oldest first, or none where nothing was recorded.
     *
     * @return Collection<int, object>
     */
    public function of(int|string $orderId): Collection
    {
        return $this->isRecorded() ? DB::table(self::TABLE)->where('order_id', $orderId)->orderBy('id')->get() : collect();
    }

    /**
     * What was paid for an order that costs more and waits for the rest. Null for an order that is paid or that nothing was paid for. What an edit left to pay
     * is said by the edit itself and stands beside the amount of the order until it is paid; what an edit left to give back is not a part of the cost any more.
     */
    public function ofAnOrderThatCostsMore(Order $order): ?float
    {
        if ($order->payment_status === 'paid') {
            return null;
        }

        $covered = (float) $this->of($order->id)->sum('covered_amount');

        return $covered > 0 && (float) $order->order_amount - (float) $order->edit_return_amount - $covered > self::A_HAIR ? $covered : null;
    }

    /**
     * The orders one payment paid for, each with its part of it.
     *
     * @return Collection<int, object>
     */
    public function byThePayment(string $paidBy, string $paymentId): Collection
    {
        return $this->isRecorded()
            ? DB::table(self::TABLE)->where('payment_type', $paidBy)->where('payment_id', $paymentId)->orderBy('id')->get()
            : collect();
    }

    /**
     * The gateway payments of an order, read by taking its rows, so that asking does not fix what the transaction can see. Whether the record is
     * there is asked only when it did not answer: on MySQL 8 that question is a read like any other.
     *
     * @return list<string>
     */
    public function gatewayPaymentsHeldFor(int|string $orderId): array
    {
        try {
            return DB::table(self::TABLE)
                ->where('order_id', $orderId)
                ->where('payment_type', self::GATEWAY)
                ->lockForUpdate()
                ->pluck('payment_id')
                ->all();
        } catch (QueryException $failure) {
            if ($this->isRecorded()) {
                throw $failure;
            }

            return [];
        }
    }

    /**
     * Once per payment and order: the unique key answers a confirmation that arrives again, and two that arrive together.
     *
     * @param array<int|string, string|float|int|null> $covered the stored amount by the order's id, in the order of the ids
     */
    private function write(string $paidBy, ?object $payment, array $covered): void
    {
        $amounts = array_map(self::money(...), $covered);
        $inAll = Money::sum($amounts);
        $paid = self::money($payment?->{self::LEDGERS[$paidBy]['amount']});

        if (!$inAll->isPositive() || !$paid->isPositive()) {
            return;
        }

        $before = Money::zero();
        $rows = [];

        foreach ($amounts as $orderId => $amount) {
            $rows[] = [
                'order_id' => $orderId,
                'payment_type' => $paidBy,
                'payment_id' => $payment->id,
                'payment_amount' => $paid->toScale(self::PLACES),
                'payment_currency' => strtoupper(trim((string) ($payment->currency_code ?? ''))) ?: null,
                'covered_amount' => $amount->toScale(self::PLACES),
                'covered_before' => $before->toScale(self::PLACES),
                'covered_in_all' => $inAll->toScale(self::PLACES),
                'created_at' => now(),
            ];
            $before = $before->plus($amount);
        }

        DB::table(self::TABLE)->insertOrIgnore($rows);
    }

    /** The payment's own row. A gateway payment nobody named is the one PAID payment under the reference, and none when there are two. */
    private function paymentOf(string $paidBy, mixed $paymentId, mixed $reference): ?object
    {
        $table = self::LEDGERS[$paidBy]['table'];
        $isNamed = is_scalar($paymentId) && (string) $paymentId !== '';
        $reference = is_scalar($reference) ? trim((string) $reference) : '';

        if ((!$isNamed && $reference === '') || !Schema::hasTable($table)) {
            return null;
        }

        $found = DB::table($table)
            ->when($isNamed, static fn ($query) => $query->where('id', $paymentId), static fn ($query) => $query->where('transaction_id', $reference))
            ->when($paidBy === self::GATEWAY, static fn ($query) => $query->where('is_paid', 1))
            ->limit(2)
            ->get();

        return $found->count() === 1 ? $found->first() : null;
    }

    /** Exact, digit by digit, as the column holds it. */
    private static function money(string|float|int|null $amount): Money
    {
        return Money::of(DecimalAmount::canonical($amount) ?? 0);
    }
}

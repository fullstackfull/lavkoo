<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Models\PaymentRequest;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\Engine\EngineTables;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * Reads from a payment what it pays for, so that a second attempt for the same thing is known as one: an order, or the lines of a basket. Money for a
 * wallet is for nothing that could be paid twice.
 */
#[Singleton]
final class WhatIsPaidFor
{
    private const A_WALLET = 'add_funds_to_wallet';

    public function __construct(private readonly EngineTables $tables)
    {
    }

    public function orderOf(PaymentRequest $payment): ?int
    {
        $order = self::kept(payment: $payment)['order_id'] ?? null;

        return is_numeric($order) ? (int) $order : null;
    }

    public function subjectOf(PaymentRequest $payment): ?string
    {
        $order = $this->orderOf(payment: $payment);
        if ($order !== null) {
            return 'order:' . $order;
        }
        $lines = array_column(array_column($this->linesOf(payment: $payment), 'row'), 'id');

        return self::subjectOfABasket(lines: $lines);
    }

    /** @param list<int|string> $lines the numbers of its lines */
    private static function subjectOfABasket(array $lines): ?string
    {
        sort($lines);

        return $lines === [] ? null : 'basket:' . sha1(implode(',', $lines));
    }

    /** @param list<int|string> $lines the numbers of the lines of a basket @return list<string> the attempts to pay for that basket */
    public function attemptsForABasket(array $lines): array
    {
        $subject = self::subjectOfABasket(lines: array_values(array_filter($lines)));

        return $subject === null || !$this->tables->has('payment_attempts') ? [] : DB::table('payment_attempts')->where('subject', $subject)->pluck('id')->map(strval(...))->all();
    }

    /** @return list<int>|null the products, none where money is put in a wallet, null where a basket does not say what is in it, and for an order, which has lines of its own */
    public function goodsOf(PaymentRequest $payment): ?array
    {
        if ($this->orderOf(payment: $payment) !== null) {
            return null;
        }
        if ($payment->attribute === self::A_WALLET) {
            return [];
        }
        $products = array_column(array_column($this->linesOf(payment: $payment), 'row'), 'product_id');

        return $products === [] ? null : array_values(array_unique(array_map(intval(...), $products)));
    }

    /** Until when the goods of this basket are kept for who is paying. Null where nothing is held, which is never read as a hold that ended. */
    public function heldUntil(PaymentRequest $payment): ?string
    {
        $shopper = $this->shopperOf(payment: $payment);
        if ($shopper === null || !$this->tables->has('checkout_holds')) {
            return null;
        }

        return DB::table('checkout_holds')
            ->where($shopper)
            ->when($this->tables->hasColumn('checkout_holds', 'attempt_id'), static fn ($holds) => $holds->whereNull('attempt_id'))
            ->where('expires_at', '>', now())
            ->min('expires_at');
    }

    /** @return array{customer_id: int, is_guest: bool}|null */
    public function shopperOf(PaymentRequest $payment): ?array
    {
        $line = $this->linesOf(payment: $payment)[0]['row'] ?? null;

        return blank($line['customer_id'] ?? null) ? null : ['customer_id' => (int) $line['customer_id'], 'is_guest' => (bool) ($line['is_guest'] ?? false)];
    }

    /** @return list<string> the attempts of the payment an order was written for, which it names by its reference */
    public function attemptsThatWrote(int $orderId): array
    {
        $transaction = $this->tables->has('payment_attempts', 'payment_requests') ? DB::table('orders')->where('id', $orderId)->value('transaction_ref') : null;
        if (blank($transaction)) {
            return [];
        }

        return DB::table('payment_attempts')->join('payment_requests', 'payment_requests.id', '=', 'payment_attempts.payment_request_id')
            ->where('payment_requests.transaction_id', $transaction)->pluck('payment_attempts.id')->map(strval(...))->all();
    }

    /** @return list<array<string, mixed>> */
    private function linesOf(PaymentRequest $payment): array
    {
        $groups = self::kept(payment: $payment)[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]['groups'] ?? [];

        return array_merge(...array_values(array_map(static fn (array $group): array => $group['cart_list'] ?? [], is_array($groups) ? $groups : [])));
    }

    /** @return array<string, mixed> */
    private static function kept(PaymentRequest $payment): array
    {
        return json_decode((string) $payment->additional_data, true) ?: [];
    }
}

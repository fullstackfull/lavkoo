<?php

namespace App\Services\Payments;

use App\Services\Checkout\WhatTheCustomerPays;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Whether the orders a paid callback built add up to the money the gateway actually took (D2, "a settlement refuses or flags
 * an order total that differs from the amount paid").
 *
 * Nothing compared them. The settlement reads a payment, builds the orders of the cart as it finds it NOW, and marks them
 * paid -- so a basket that moved between the payment starting and the callback arriving, a price or a coupon that changed in
 * between, or a conversion that answers a different figure on the way back than it did on the way out, all produce an order
 * whose total is not what the customer was charged, and the only record either way says `payment_status = paid`. The figures
 * that were reproduced when this was recorded are 275 paid against a 375 order.
 *
 * **It never refuses.** The gateway has taken the money by the time this runs. Refusing the order would leave the
 * customer paid with nothing to show for it, which is strictly worse than a recorded discrepancy a person can reconcile
 * against a real payment -- the same judgement the settlement already makes about stock (`stock_policy` allow_oversell).
 * An order that costs more than was paid is written and waits, unpaid ({@see withoutCallingItPaidWhereLessWasPaid()}); and either way
 * this writes one critical line naming the payment, both figures, the currency and the orders, and returns. It cannot throw:
 * a check that breaks a settlement is worse than no check.
 *
 * **The comparison mirrors the charge rather than inventing one.** Under the single-currency model the payment was started
 * with the stored total and no conversion (`PaymentController::getCustomerPaymentRequest`), so the two figures are compared
 * directly. Under `multi_currency` the charge was `usdToAnotherCurrencyConverter()` of that total, so the sum is put through
 * the SAME function before it is compared; anything else would flag every legitimate order on a multi-currency store. The
 * tolerance is one minor unit of the currency in force, because that function rounds to `decimal_point_settings`.
 *
 * The orders are summed with the QUERY BUILDER and never the model: `App\Models\Order` carries `StaffCountryOrderScope`, and a
 * sum that sees fewer orders than the payment built would report a discrepancy that is not there.
 */
final class WhatWasPaidMatchesTheOrder
{
    /** Less than any coin: what a sum of binary fractions can be off by. */
    private const A_HAIR = 0.000001;

    /**
     * @param list<int|string> $orderIds the orders this settlement built
     */
    public function report(mixed $paymentId, mixed $paymentAmount, ?string $currencyCode, array $orderIds, ?BasketAPaymentStartedWith $basket = null): void
    {
        try {
            $this->compare(paymentId: $paymentId, paymentAmount: $paymentAmount, currencyCode: $currencyCode, orderIds: $orderIds, basket: $basket);
        } catch (Throwable $failure) {
            // The money has moved and the orders exist. Nothing this check can discover is worth undoing that.
            report($failure);
        }
    }

    /** The money the orders add up to, in the currency the gateway was asked for. Public so a test can read the figure rather than the log. */
    public function chargedFor(array $orderIds, ?string $currencyCode): float
    {
        $ordered = (float) DB::table('orders')->whereIn('id', $orderIds)->sum('order_amount');

        return $this->inTheMoneyOfThePayment(stored: $ordered, currencyCode: $currencyCode);
    }

    /**
     * An order that costs more than was paid for it is written, keeps its payment's reference and waits: it is neither confirmed nor called paid, so
     * nothing is sent and no file opens before the administration has settled the difference. One that costs the same or less is paid.
     *
     * Asked before the order is written. What the payment does cover goes back as `payment_taken.covers`, in the money the orders are stored in.
     *
     * @param array<string, mixed> $data what generateOrder was given
     * @param iterable<array<string, mixed>> $groups the orders that are about to be written
     * @return array<string, mixed>
     */
    public function withoutCallingItPaidWhereLessWasPaid(array $data, iterable $groups, ?BasketAPaymentStartedWith $basket): array
    {
        $taken = $data['payment_taken']['amount'] ?? null;
        if (($data['payment_status'] ?? null) !== 'paid' || !is_numeric($taken)) {
            return $data;
        }

        $total = WhatTheCustomerPays::ofTheOrders($groups);
        $owed = $basket?->inTheMoneyCharged(stored: $total) ?? $this->inTheMoneyOfThePayment(stored: $total, currencyCode: $data['payment_taken']['currency'] ?? null);
        if ($owed <= 0 || (float) $taken + self::A_HAIR >= $owed - $this->oneMinorUnit()) {
            return $data;
        }

        return ['payment_status' => 'unpaid', 'order_status' => 'pending', 'payment_taken' => ['covers' => $total * (float) $taken / $owed] + $data['payment_taken']] + $data;
    }

    /** Whether more was paid than the orders cost, by more than the converter's rounding can be off. */
    public function isTooMuch(float $paid, float $ordered): bool
    {
        return $paid - $ordered > $this->oneMinorUnit() + self::A_HAIR;
    }

    public function inTheMoneyOfThePayment(float $stored, mixed $currencyCode): float
    {
        return getWebConfig(name: 'currency_model') === 'multi_currency'
            ? (float) usdToAnotherCurrencyConverter(currencyCode: (string) $currencyCode, amount: $stored)
            : $stored;
    }

    private function compare(mixed $paymentId, mixed $paymentAmount, ?string $currencyCode, array $orderIds, ?BasketAPaymentStartedWith $basket): void
    {
        if ($orderIds === [] || !is_numeric($paymentAmount)) {
            return;
        }

        $paid = (float) $paymentAmount;
        $ordered = $basket?->inTheMoneyCharged(stored: (float) DB::table('orders')->whereIn('id', $orderIds)->sum('order_amount'))
            ?? $this->chargedFor(orderIds: $orderIds, currencyCode: $currencyCode);

        if (abs($paid - $ordered) <= $this->oneMinorUnit()) {
            return;
        }

        Log::critical('A settled payment does not match the orders it built.', [
            'payment_id' => is_scalar($paymentId) ? (string) $paymentId : null,
            'paid' => $paid,
            'orders_total' => $ordered,
            'currency' => $currencyCode,
            'order_ids' => $orderIds,
        ]);
    }

    /** One of the smallest coin of the money in force: what the converter's own rounding can move the figure by. */
    private function oneMinorUnit(): float
    {
        return 1 / (10 ** max(defaultCurrencyDecimalPoints(), 0));
    }
}

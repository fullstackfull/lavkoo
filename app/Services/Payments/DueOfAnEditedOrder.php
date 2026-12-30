<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use Illuminate\Support\Facades\DB;

/**
 * Records a gateway payment of what an edit left to pay on an order.
 *
 * The payment is for the due its customer was shown, and the order may have been edited again, or paid another way, before the gateway answered. So the
 * order is read as it is now, under its lock, and moves by the amount that was paid and by nothing else: what is still owed stays owed, and what was paid
 * beyond it stands as an amount to return, which a person gives back. A confirmation that arrives again finds the payment recorded.
 */
final readonly class DueOfAnEditedOrder
{
    /** The due the payment was started for, in the money the order is stored in. */
    public const KEPT_WITH_A_PAYMENT_AS = 'due_amount';

    /** The places a stored amount is kept to. */
    private const PLACES = 20;

    private const A_HAIR = '0.000001';

    /** The mark of a payment that was recorded, in its `additional_data`. */
    private const RECORDED = 'due_recorded_at';

    public function __construct(private WhatAPaymentCovered $covered, private MoneyHeldUntilDelivery $moneyHeld)
    {
    }

    /** @return Order|null the order the payment was recorded on now; null when it had been before, or there is no such order */
    public function recordPaid(mixed $payment): ?Order
    {
        $kept = json_decode($payment['additional_data'] ?? '{}', true) ?: [];
        if (empty($kept['order_id'])) {
            return null;
        }

        return DB::transaction(function () use ($payment, $kept): ?Order {
            $row = empty($payment['id']) ? null : DB::table('payment_requests')->where('id', $payment['id'])->lockForUpdate()->first(['id', 'additional_data']);
            $order = Order::query()->withoutGlobalScopes()->whereKey($kept['order_id'])->lockForUpdate()->first();
            if ($order === null || $this->isRecorded(row: $row, order: $order, reference: $payment['transaction_id'] ?? null)) {
                return null;
            }

            $paid = $this->amountPaid(kept: $kept, order: $order);
            $due = Money::of((string) ($order->getRawOriginal('edit_due_amount') ?? 0));
            // The due was kept as a float writes it, and the column holds twenty places.
            $paid = $due->minus($paid)->abs()->compareTo(self::A_HAIR) < 0 ? $due : $paid;
            $stillOwed = $due->minus($paid);
            $edit = OrderEditHistory::where('order_id', $order->id)->latest('id')->first();

            $isPaid = !$stillOwed->isPositive() && $this->covered->ofAnOrderThatCostsMore(order: $order) === null;

            $order->update([
                'order_amount' => Money::of((string) $order->getRawOriginal('order_amount'))->plus($paid)->toScale(self::PLACES),
                'edit_due_amount' => $stillOwed->max(Money::zero())->toScale(self::PLACES),
                ...($isPaid ? ['payment_status' => 'paid'] : []),
                ...($stillOwed->isNegative() ? ['edit_return_amount' => Money::of((string) ($order->getRawOriginal('edit_return_amount') ?? 0))->plus($stillOwed->abs())->toScale(self::PLACES)] : []),
            ]);
            $edit?->update([
                'order_due_payment_method' => $payment['payment_method'] ?? null,
                'order_due_transaction_ref' => $payment['transaction_id'] ?? '',
                'order_due_payment_note' => $kept['order_due_payment_note'] ?? '',
                ...($stillOwed->isPositive() ? ['order_due_amount' => $stillOwed->toScale(self::PLACES)] : ['order_due_payment_status' => 'paid']),
                ...($stillOwed->isNegative() ? ['order_return_amount' => $order->edit_return_amount, 'order_return_payment_status' => 'pending'] : []),
            ]);
            $this->covered->ofADue(
                orderId: $order->id,
                due: $paid->toScale(self::PLACES),
                paidBy: WhatAPaymentCovered::GATEWAY,
                paymentId: $payment['id'] ?? null,
                reference: $payment['transaction_id'] ?? null,
            );
            $this->moneyHeld->add(order: $order, amount: $paid->toScale(self::PLACES));
            if ($row !== null) {
                $now = json_decode((string) $row->additional_data, true) ?: [];
                DB::table('payment_requests')->where('id', $row->id)->update(['additional_data' => json_encode([self::RECORDED => now()->toDateTimeString()] + $now)]);
            }

            return $order;
        });
    }

    public function wasRecorded(mixed $payment): bool
    {
        $order = Order::query()->withoutGlobalScopes()->find((json_decode($payment['additional_data'] ?? '{}', true) ?: [])['order_id'] ?? null);

        return $order !== null && $this->isRecorded(row: (object) ['additional_data' => $payment['additional_data']], order: $order, reference: $payment['transaction_id'] ?? null);
    }

    /** By its own mark, or by its reference on an edit for a payment recorded before payments were marked. */
    private function isRecorded(?object $row, Order $order, mixed $reference): bool
    {
        if (isset((json_decode((string) $row?->additional_data, true) ?: [])[self::RECORDED])) {
            return true;
        }

        return !empty($reference) && OrderEditHistory::where(['order_id' => $order->id, 'order_due_transaction_ref' => $reference, 'order_due_payment_status' => 'paid'])->exists();
    }

    /**
     * The due the payment was started for. A payment started before it was kept says only what the order was to come to: the edit that asked for that
     * total names its due, and without one it is what the order has left of that total.
     *
     * @param array<string, mixed> $kept
     */
    private function amountPaid(array $kept, Order $order): Money
    {
        $due = $kept[self::KEPT_WITH_A_PAYMENT_AS] ?? OrderEditHistory::where('order_id', $order->id)
            ->where('order_due_amount', '>', 0)
            ->latest('id')
            ->get(['order_amount', 'order_due_amount'])
            ->first(static fn (OrderEditHistory $edit): bool => abs($edit->order_amount - (float) ($kept['order_amount'] ?? 0)) < 0.000001)?->order_due_amount;

        return Money::of((string) round((float) ($due ?? ($kept['order_amount'] ?? 0) - $order->order_amount), 12))->max(Money::zero());
    }
}

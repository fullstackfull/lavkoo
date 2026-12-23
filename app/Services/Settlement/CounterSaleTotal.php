<?php

namespace App\Services\Settlement;

use App\Models\Order;
use Illuminate\Support\Facades\Log;

/**
 * What a counter sale is settled at: the money that was handed over for it, and the tax inside that money.
 *
 * Both are the order's own figures wherever they can be, and there are two reasons why they cannot.
 *
 * THE TAX is not always the total's. Under several currencies the panels' tills write `total_tax_amount` in the default currency beside a
 * total in the stored unit. The lines carry the tax the till added up, in the unit of their prices, so theirs is taken where the two are
 * not the same money.
 *
 * THE TOTAL of a sale written before the tills checked their discounts is not always one the lines can have come to. A total below zero is
 * settled at nothing, and one above the lines at the lines with the tax they would have carried. What the order says stays in the log for a
 * person to look at.
 */
final readonly class CounterSaleTotal
{
    private function __construct(
        public float $paid,
        public float $tax,
    ) {
    }

    /** @param array<string, mixed> $summary what `getOrderSummary()` answers for this order */
    public static function of(Order $order, array $summary): self
    {
        $taxOfTheLines = (float) $order->details->sum('tax');
        $tax = self::areTheSameMoney($summary['total_tax'], $taxOfTheLines) ? $summary['total_tax'] : $taxOfTheLines;
        $goodsOnTheLines = max(0, $summary['subtotal'] - $summary['total_discount_on_product']);
        $goodsInTheTotal = $order->order_amount - $tax - $summary['total_shipping_cost'];

        if ($order->order_amount < 0) {
            return self::correctedTo(order: $order, paid: 0, tax: 0);
        }

        if ($goodsInTheTotal > $goodsOnTheLines && !self::areTheSameMoney($goodsInTheTotal, $goodsOnTheLines)) {
            $taxOnTheLinesGoods = $tax * $goodsOnTheLines / $goodsInTheTotal;

            return self::correctedTo(
                order: $order,
                paid: $goodsOnTheLines + $taxOnTheLinesGoods + $summary['total_shipping_cost'],
                tax: $taxOnTheLinesGoods,
            );
        }

        return new self(paid: $order->order_amount, tax: $tax);
    }

    private static function correctedTo(Order $order, float $paid, float $tax): self
    {
        Log::warning('settlement.a_counter_sale_was_not_settled_at_its_own_total', [
            'order_id' => $order->id,
            'seller_id' => $order->seller_id,
            'order_amount' => $order->order_amount,
            'settled_at' => $paid,
        ]);

        return new self(paid: $paid, tax: $tax);
    }

    /** A till cuts its total and its tax to whole minor units, each on its own, where the lines hold them unrounded: that is one figure still. */
    private static function areTheSameMoney(float $one, float $other): bool
    {
        return abs($one - $other) < max(0.01, (float) smallestUnitOfTheDefaultCurrency());
    }
}

<?php

namespace App\Services\Refund;

use App\Models\Order;
use App\Services\Storefront\StorefrontCurrency;

/**
 * What one line of a counter sale carries of the discount the cashier typed.
 *
 * The cashier takes it off the whole basket, and a refund gives back one line, so a line carries its share of it as it carries its share of the
 * coupon. The shares are settled on what the lines give back rather than each on its own: every line is cut at a running total of the money that was
 * paid, and the last one ends on that total. However many lines a sale has and in whatever order they are given back, what they give back together is
 * what the customer paid, to the coin of the order's own currency.
 */
final class TheCashiersDiscountOfALine
{
    /** A till cuts a sale at the coin its shop shows, so the parts of a sale may stand this far from what was charged for it and still be that sale. */
    private const WHAT_A_TILL_ROUNDS_AWAY = 0.01;

    /** Takes the noise of a subtraction off a figure without touching a decimal any currency has. */
    private const PLACES_OF_THE_ARITHMETIC = 8;

    public function __construct(private readonly StorefrontCurrency $currencies)
    {
    }

    /** @param float $refundableBeforeIt what the line would give back had the cashier taken nothing off */
    public function shareOf(Order $order, int|string $orderDetailsId, float $refundableBeforeIt): float
    {
        $goods = $order->details->sum(static fn (object $line): float => $line->price * $line->qty - $line->discount);
        $taken = $order->whatTheCashierTookOff(goodsAfterTheirDiscounts: (float) $goods);

        if ($taken <= 0) {
            return 0.0;
        }

        $givenBack = $this->whatEachLineGivesBack(order: $order, goods: (float) $goods, taken: $taken)[$orderDetailsId] ?? $refundableBeforeIt;

        return $refundableBeforeIt - $givenBack;
    }

    /** @return array<int|string, float> by the id of the line */
    private function whatEachLineGivesBack(Order $order, float $goods, float $taken): array
    {
        $lines = $order->details->sortBy('id');
        $whole = (float) $lines->sum(static fn (object $line): float => $line->price * $line->qty - $line->discount + $line->tax);
        if ($whole <= 0) {
            return [];
        }

        $paid = $this->paidForTheGoods(order: $order, expected: $goods + (float) $lines->sum('tax') - $order->discount_amount - $taken);
        $decimals = $this->currencies->decimalsKeptIn($order->currency_code);
        $lastLine = $lines->last()->id;
        $given = [];
        $soFar = 0.0;
        $givenSoFar = 0.0;

        foreach ($lines as $line) {
            $soFar += $line->price * $line->qty - $line->discount + $line->tax;
            $upToHere = $line->id === $lastLine ? $paid : round($paid * $soFar / $whole, $decimals);
            $given[$line->id] = round($upToHere - $givenSoFar, self::PLACES_OF_THE_ARITHMETIC);
            $givenSoFar = $upToHere;
        }

        return $given;
    }

    /** What the customer paid for the goods and their tax: the amount of the sale, unless something else than a till's rounding stands between the two. */
    private function paidForTheGoods(Order $order, float $expected): float
    {
        $charged = $order->order_amount - ($order->is_shipping_free ? 0 : $order->shipping_cost);

        return max(0.0, abs($charged - $expected) <= self::WHAT_A_TILL_ROUNDS_AWAY ? (float) $charged : $expected);
    }
}

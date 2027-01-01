<?php

namespace App\Services\Odoo\Documents\Corrections;

use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\OperationalCosts\Support\Money;

/**
 * What of each line one refund takes back, with its tax.
 *
 * The tax is the part of the tax of the line that the amount is of the line, rounded for this note alone. Odoo rounds each note by itself, so a figure that
 * made up for the rounding of an earlier note would be another than the one it comes to. All of a line takes back all of its tax.
 */
class CreditedLines
{
    /**
     * @param list<GivenMoney> $given every time money of the order was given back, the oldest first
     * @param array<string, LineTax> $taxes
     * @return list<array{line: PaidLine, quantity: int, net: Money, tax: Money, of: LineTax}>
     */
    public function of(PaidOrder $order, array $given, GivenMoney $wanted, array $taxes): array
    {
        $before = array_fill_keys(array_keys($taxes), Money::zero());
        foreach ($given as $one) {
            $amounts = $this->amountsOf(order: $order, given: $one, before: $before);
            if ($one === $wanted) {
                return $this->withTheirTax(order: $order, given: $one, amounts: $amounts, taxes: $taxes);
            }
            foreach ($amounts as $line => $amount) {
                $before[$line] = $before[$line]->plus($amount);
            }
        }

        return [];
    }

    /**
     * @param array<string, Money> $before
     * @return array<int|string, Money>
     */
    private function amountsOf(PaidOrder $order, GivenMoney $given, array $before): array
    {
        $left = [];
        foreach ($order->lines as $line) {
            $left[$line->line] = $line->paid->minus($before[$line->line]);
        }
        $unit = Money::of(1)->dividedBy(10 ** $order->decimals);
        $all = $given->line === null ? Money::sum($left) : ($left[$given->line] ?? Money::zero());

        // One unit is the rounding of the stored amount. Anything more is money of something else: delivery, a favour, another line.
        $isTheRest = $given->amount->minus($all)->abs()->compareTo($unit) <= 0;
        if ($given->line === null) {
            return $isTheRest ? $left : throw new DocumentWaits(reason: DocumentWaits::DOES_NOT_ADD_UP, about: $given->ref->id);
        }
        if (!$isTheRest && $given->amount->compareTo($all) > 0) {
            throw new DocumentWaits(reason: DocumentWaits::MORE_THAN_IS_LEFT, about: $given->line);
        }

        return [$given->line => $isTheRest ? $all : $given->amount];
    }

    /**
     * @param array<int|string, Money> $amounts
     * @param array<string, LineTax> $taxes
     * @return list<array{line: PaidLine, quantity: int, net: Money, tax: Money, of: LineTax}>
     */
    private function withTheirTax(PaidOrder $order, GivenMoney $given, array $amounts, array $taxes): array
    {
        $found = [];
        foreach ($order->lines as $line) {
            $amount = $amounts[$line->line] ?? Money::zero();
            if (!$amount->isPositive()) {
                continue;
            }
            $tax = Money::of($taxes[$line->line]->tax)->times($amount)->dividedBy($line->paid, scale: 12)->round($order->decimals);
            $found[] = [
                'line' => $line,
                'quantity' => min($line->quantity, $given->quantity ?? $line->quantity),
                'net' => $amount->minus($tax),
                'tax' => $tax,
                'of' => $taxes[$line->line],
            ];
        }

        return $found;
    }
}

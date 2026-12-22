<?php

namespace App\Services\Pos;

use App\Services\OperationalCosts\Support\Money;
use App\Utils\CartManager;
use App\Utils\OrderManager;

/**
 * The tax rows of one line of a counter sale: a row for every tax the line is charged, each holding its rate's share of the line's tax.
 *
 * Written once for the three tills. Only the panels' writer had it. The seller app's till wrote no row at all, so
 * `orders:tax-rows-reconcile` listed every taxed sale of the app among the orders without rows, and the admin's vendor tax report --
 * whose total comes from the settlement and whose breakdown comes from these rows -- showed a tax it could not name.
 */
final class TillTaxRows
{
    /**
     * @param array<string, mixed> $taxConfig what `getTaxSystemType()` answers
     * @param float|int $goods what the line comes to after its own discount and before the cart's: (price - discount) x quantity
     * @param float|int $tax the tax of the whole line, the figure the line itself records
     * @param int|null $places the decimals the sale's tax is counted at, or null for a sale whose tax is not rounded. Rounded one by one the
     *        rows of a line could miss its tax by a minor unit, so they are written over it instead ({@see Money::acrossParts()})
     */
    public static function record(
        int|string       $orderId,
        object|array     $product,
        array            $taxConfig,
        float|int        $goods,
        float|int        $tax,
        int|float|string $quantity,
        int|string|null  $sellerId,
        ?string          $sellerType,
        ?int             $places = null,
    ): void
    {
        $appliedTaxIds = CartManager::getAppliedTaxIds(product: $product, taxConfig: $taxConfig);
        $appliedTaxRate = collect($appliedTaxIds)->sum('tax_rate');
        $taxOfEachRow = array_map(
            static fn (array $taxItem): float|int => ($tax > 0 && $appliedTaxRate > 0) ? ($tax * $taxItem['tax_rate']) / $appliedTaxRate : 0,
            $appliedTaxIds,
        );
        if ($places !== null) {
            $taxOfEachRow = array_map(
                static fn (Money $share): float => $share->toFloat(),
                Money::of($tax)->acrossParts(exactParts: $taxOfEachRow, scale: $places),
            );
        }

        foreach ($appliedTaxIds as $row => $taxItem) {
            OrderManager::getAddOrderTaxDetails(
                systemTaxVat: $taxConfig['SystemTaxVat'],
                taxRate: $taxItem,
                orderId: $orderId,
                data: [
                    'tax_amount' => $taxOfEachRow[$row],
                    'before_tax_amount' => $goods,
                    'after_tax_amount' => $goods + $tax,
                    'quantity' => $quantity,
                    'seller_id' => $sellerId,
                    'seller_type' => $sellerType,
                ],
            );
        }
    }
}

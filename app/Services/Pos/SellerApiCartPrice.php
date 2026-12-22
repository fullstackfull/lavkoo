<?php

namespace App\Services\Pos;

use App\Services\CartService;
use App\Utils\CartManager;

/**
 * What a seller-API till cart COSTS, worked out from the products on the shelf and not from the figures a client posted.
 *
 * ## Why there is one
 *
 * The seller app's till is two requests. `pos/get-tax-amount` prices the cart: for every line it reads the product, takes the price
 * and the product discount off it ({@see \App\Traits\API\v3\VendorPOSManagement::getOrderDetailsAddData()}), apportions the cart's
 * coupon and extra discount across the lines, and works out the tax. `pos/place-order` then SOLD the cart -- and read every one of
 * those figures back out of the request body.
 *
 * Measured on 2026-12-21, by posting it: two units of a product whose shelf price is 100.00, with `discounted_price: 1`, were sold
 * for **2.00**. `orders.order_amount` 2, `orders.paid_amount` 2, status 200, the stock taken, the receipt printed. The same cart
 * posting a larger figure is charged the larger figure. Nothing in the sale asked the shelf what the goods cost.
 *
 * That is the defect the two PANEL tills were repaired for -- "the figure was the browser's", pinned since by
 * {@see \Tests\Feature\Pos\PosTillServerTotalTest} -- still live on the third till, which that test's `tills()` provider does not
 * reach. `DEFERRED_RISKS.md` row DR-7 (SEC-E20-04) files it as a test gap; it is not a test gap, it is the rule not holding.
 *
 * ## What this class is, and what it deliberately is not
 *
 * It is the APPORTIONING, and nothing else: given lines whose own price and product discount the caller has already read off the
 * product, it divides the cart-level coupon and extra discount across them and works out each line's tax. The per-line price stays
 * where it is, in `getOrderDetailsAddData`, because that is where a variation's and a digital variant's price is resolved and there
 * must not be a second answer to "what does this line cost".
 *
 * Both callers hand it the same thing and get the same answer, so the quote and the sale cannot disagree. The seller app does not
 * edit a priced line -- `CartController.getTaxAmount()` stores the server's own answer in `modifiedCart` and `onPlaceOrder()` posts it
 * straight back (`lavkooappseller/lib/features/pos/controllers/cart_controller.dart:861-878`) -- so recomputing takes nothing away
 * from the till: it only stops the echo being believed.
 *
 * The percentage branch of the extra discount keeps its own formula, which is per-line by algebra equal to the panel's, and the
 * amount branch and the coupon both take their share from {@see CartService::aLinesShareOfACartDiscount()}, the one owner of "a
 * line's share of a cart discount" -- which is also the one place that asks whether the cart's total is zero before dividing by it.
 */
final class SellerApiCartPrice
{
    /**
     * @param  list<array{quantity: int|float|string, price: int|float|string, discount: int|float|string, product: mixed}>  $lines
     *         one entry per cart line, in the caller's own order: the quantity, the line's own price and product discount as
     *         `getOrderDetailsAddData` answered them, and the product itself, which the tax resolver reads its rates off.
     * @return list<array{discounted_price: float, coupon_discount: float, extra_discount: float, applied_tax_amount: float}>
     *         the same lines, in the same order.
     */
    public static function apportion(
        array $lines,
        array $taxConfig,
        mixed $couponDiscountAmount,
        mixed $extraDiscount,
        mixed $extraDiscountType,
    ): array {
        $cartService = app(CartService::class);

        $discountedPrices = array_map(
            static fn (array $line): float => ((float) $line['price'] - (float) $line['discount']),
            $lines,
        );

        $cartSubtotal = 0.0;
        foreach ($lines as $index => $line) {
            $cartSubtotal += $discountedPrices[$index] * (float) $line['quantity'];
        }

        $priced = [];
        foreach ($lines as $index => $line) {
            $lineSubtotal = $discountedPrices[$index] * (float) $line['quantity'];

            $couponShare = $cartService->aLinesShareOfACartDiscount(
                cartLevelAmount: $couponDiscountAmount,
                lineSubtotal: $lineSubtotal,
                cartSubtotal: $cartSubtotal,
            );

            $extraShare = $extraDiscountType === 'percent'
                ? (($lineSubtotal - $couponShare) * (float) ($extraDiscount ?? 0)) / 100
                : $cartService->aLinesShareOfACartDiscount(
                    cartLevelAmount: $extraDiscount,
                    lineSubtotal: $lineSubtotal,
                    cartSubtotal: $cartSubtotal,
                );

            $priced[] = [
                'discounted_price' => $discountedPrices[$index],
                'coupon_discount' => $couponShare,
                'extra_discount' => $extraShare,
                'applied_tax_amount' => (float) CartManager::getAppliedTaxAmount(
                    product: $line['product'],
                    taxConfig: $taxConfig,
                    totalDiscountedPrice: $lineSubtotal,
                    appliedDiscountedAmount: $couponShare + $extraShare,
                ),
            ];
        }

        return $priced;
    }

    /**
     * What the whole cart comes to, from the priced lines: the same four terms `POSController::cartsTotalAmount()` added up, with
     * every one of them now the server's own figure.
     *
     * @param  list<array{quantity: int|float|string}>  $lines  the lines handed to {@see apportion()}, in the same order
     * @param  list<array{discounted_price: float, coupon_discount: float, extra_discount: float, applied_tax_amount: float}>  $priced
     */
    public static function total(array $lines, array $priced): float
    {
        $total = 0.0;
        foreach ($priced as $index => $line) {
            $quantity = (float) $lines[$index]['quantity'];
            $total += $line['discounted_price'] * $quantity;
            $total += $line['applied_tax_amount'] * $quantity;
            $total -= $line['coupon_discount'];
            $total -= $line['extra_discount'];
        }

        return $total;
    }
}

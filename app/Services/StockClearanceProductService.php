<?php

namespace App\Services;

/**
 * What a clearance discount must be before it is stored.
 *
 * Both of these used to do nothing at all when the shop's clearance SETUP was `flat` -- `if ($config->discount_type != 'flat')` wrapped
 * every rule -- and `getProductPriceByType()` reads the per-product row whatever the setup says: `discounted_unit_price` is
 * `unit_price - discount_amount` with no clamp anywhere in `app/Utils/currency.php` or `Helpers::getProductDiscount()`. So under a flat
 * setup a posted amount above the product's price gave the product a NEGATIVE selling price, and a posted percentage above 100 did the
 * same, with nothing between the POST and the price the shopper is charged. The setup's own type is about where the discount COMES from,
 * not about whether an amount that was sent is a sane one.
 *
 * The gating now says that: the "an amount is required" rule still belongs to a setup that asks for one per product, and every rule about
 * the SIZE of an amount applies whenever an amount was sent. For a `product_wise` setup nothing changes. The inner predicates are the ones
 * that were there, unchanged, except that `checkAddConditions` now refuses zero, which its own message
 * (`Discount_amount_can_not_be_less_than_or_equal_to_zero`) had always claimed it did while the code read `< 0`.
 */
class StockClearanceProductService
{
    public function checkConditions(object|array $request, object|array|null $product, object|array $config): array
    {
        $status = true;
        $message = 'update_successfully';

        $amountIsGiven = isset($request['discount_amount']) && $request['discount_amount'] !== null && $request['discount_amount'] !== '';

        if ($product && $config->discount_type != 'flat' && !$amountIsGiven) {
            $status = false;
            $message = 'Discount_amount_can_not_be_empty';
        } else if ($product && $amountIsGiven) {
            if ($request['discount_amount'] <= 0) {
                $status = false;
                $message = 'Discount_amount_can_not_be_less_than_zero';
            } else if (isset($request->discount_type) && $request->discount_type === 'percentage') {
                if ($request->discount_amount < 1 || $request->discount_amount > 100) {
                    $status = false;
                    $message = 'Discount_amount_for_percentage_type_must_be_between_1_and_100';
                }
            } else if (empty($product->variation) || $product->variation === '[]') {
                if (isset($request->discount_type) && $request->discount_type === 'flat' && currencyConverter(amount: $request->discount_amount) > $product->unit_price) {
                    $status = false;
                    $message = 'Discount_amount_can_not_be_greater_than_unit_price';
                }
            } else {
                $productVariation = json_decode($product->variation, true);
                $prices = array_column($productVariation, 'price');
                $lowestPrice = min($prices);
                if ($request->discount_amount > $lowestPrice) {
                    $status = false;
                    $message = 'Discount_amount_can_not_be_greater_than_any_variation_product_unit_price';
                }
            }
        }
        return [
            'status' => $status,
            'message' => translate($message),
        ];
    }

    public function checkAddConditions(object|array $request, object|array $product, object|array $config): array
    {
        $status = true;
        $message = 'product_added_successfully';

        $amount = $request['discount_amount'][$product->id] ?? null;
        $amountIsGiven = $amount !== null && $amount !== '';

        if ($config->discount_type != 'flat' && !$amountIsGiven) {
            $status = false;
            $message = 'Discount_amount_can_not_be_empty';
        } else if ($amountIsGiven) {
            if ($amount <= 0) {
                $status = false;
                $message = 'Discount_amount_can_not_be_less_than_or_equal_to_zero';
            } else if (isset($request['discount_type'][$product->id]) && $request['discount_type'][$product->id] === 'percentage') {
                if ($amount < 1 || $amount > 100) {
                    $status = false;
                    $message = 'Discount_amount_for_percentage_type_must_be_between_1_and_100';
                }
            } else if (empty($product->variation) || $product->variation === '[]') {
                if (isset($request['discount_type'][$product->id]) && $request['discount_type'][$product->id] === 'flat' && currencyConverter(amount: $amount) > $product->unit_price) {
                    $status = false;
                    $message = 'Discount_amount_can_not_be_greater_than_unit_price';
                }
            } else {
                $productVariation = json_decode($product->variation, true);
                $prices = array_column($productVariation, 'price');
                $lowestPrice = min($prices);
                if ($amount > $lowestPrice) {
                    $status = false;
                    $message = 'Discount_amount_can_not_be_greater_than_any_variation_product_unit_price';
                }
            }
        }

        return [
            'status' => $status,
            'message' => translate($message),
        ];
    }
}

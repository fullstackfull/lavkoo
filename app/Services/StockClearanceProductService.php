<?php

namespace App\Services;

use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;
use App\Contracts\Repositories\StockClearanceSetupRepositoryInterface;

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
    public function __construct(
        private readonly StockClearanceProductRepositoryInterface $stockClearanceProductRepo,
        private readonly StockClearanceSetupRepositoryInterface $stockClearanceSetupRepo,
    ) {
    }

    /**
     * A clearance row is switched off once the product it discounts no longer costs enough to carry the discount.
     *
     * This was the same twenty lines three times -- `Admin\Product\ProductController`, `Vendor\Product\ProductController` and
     * `RestAPI\v3\seller\ProductController` each declared `updateStockClearanceProduct($product)` and the three were byte-identical
     * (md5 `779832d0d3de6561587e8a42a9522294` over each method). The lowest price a shopper can reach is the product's own
     * `unit_price` or any cheaper variant, and `getProductPriceByType()` subtracts a flat `discount_amount` from it with no clamp, so a
     * row left active below that figure is the negative selling price #152 and #172 closed from the other side.
     *
     * The conditions are the ones that were there, unchanged: only a `product_wise` setup with a `flat` per-product row is judged.
     */
    public function deactivateWhenTheDiscountNowExceedsTheLowestPrice(object|array $product): void
    {
        $config = $this->stockClearanceSetupRepo->getFirstWhere(params: [
            'setup_by' => $product['added_by'] == 'admin' ? $product['added_by'] : 'vendor',
            'shop_id' => $product['added_by'] == 'admin' ? 0 : $product?->seller?->shop?->id,
        ]);
        $stockClearanceProduct = $this->stockClearanceProductRepo->getFirstWhere(params: ['product_id' => $product['id']]);

        if ($config && $config['discount_type'] == 'product_wise' && $stockClearanceProduct && $stockClearanceProduct['discount_type'] == 'flat') {
            $minimumPrice = $product['unit_price'];
            foreach ((json_decode($product['variation'], true) ?? []) as $variation) {
                if ($variation['price'] < $minimumPrice) {
                    $minimumPrice = $variation['price'];
                }
            }

            if ($minimumPrice < $stockClearanceProduct['discount_amount']) {
                $this->stockClearanceProductRepo->updateByParams(params: ['product_id' => $product['id']], data: ['is_active' => 0]);
            }
        }
    }

    public function checkConditions(object|array $request, object|array|null $product, object|array $config): array
    {
        $wrong = $product ? $this->whatIsWrongWithAPostedDiscount(
            amount: $request['discount_amount'] ?? null,
            discountType: $request['discount_type'] ?? null,
            product: $product,
            config: $config,
            notAPositiveFigure: 'Discount_amount_can_not_be_less_than_zero',
        ) : null;

        return [
            'status' => $wrong === null,
            'message' => translate($wrong ?? 'update_successfully'),
        ];
    }

    public function checkAddConditions(object|array $request, object|array $product, object|array $config): array
    {
        $wrong = $this->whatIsWrongWithAPostedDiscount(
            amount: $request['discount_amount'][$product->id] ?? null,
            discountType: $request['discount_type'][$product->id] ?? null,
            product: $product,
            config: $config,
            notAPositiveFigure: 'Discount_amount_can_not_be_less_than_or_equal_to_zero',
        );

        return [
            'status' => $wrong === null,
            'message' => translate($wrong ?? 'product_added_successfully'),
        ];
    }

    /**
     * What is wrong with the discount a clearance form posted for one product, or null when nothing is.
     *
     * This was the same twenty lines twice -- once for the screen that edits one product's discount, once for the screen that adds a page
     * of them -- differing only in how the amount is reached and in the key each path has always shown for a figure it will not take. That
     * key is a parameter so neither screen's wording changes.
     *
     * The first question is new and is the reason the rest is safe: nothing asked whether the amount WAS a number. `$amount <= 0` is false
     * for `'abc'`, because PHP 8 compares a non-numeric string with an integer by casting the INTEGER to a string and `'a'` sorts after
     * `'0'`, so a word walked past the zero refusal. It then reached `currencyConverter(float|null $amount = 0)`, which is typed, and a
     * TypeError is an `Error` and not an `Exception`, so no `catch (Exception)` in the three screens above saw it: a 500 out of the judge
     * that exists to refuse the figure. The other branches compared the word as text.
     */
    private function whatIsWrongWithAPostedDiscount(
        mixed $amount,
        mixed $discountType,
        object|array $product,
        object|array $config,
        string $notAPositiveFigure,
    ): ?string {
        if ($amount === null || $amount === '') {
            // A flat setup carries the discount itself, so a missing per-product amount is not a refusal there.
            return $config->discount_type != 'flat' ? 'Discount_amount_can_not_be_empty' : null;
        }

        if (!is_numeric($amount) || $amount <= 0) {
            return $notAPositiveFigure;
        }

        if ($discountType === 'percentage') {
            return $amount < 1 || $amount > 100 ? 'Discount_amount_for_percentage_type_must_be_between_1_and_100' : null;
        }

        if (empty($product->variation) || $product->variation === '[]') {
            return $discountType === 'flat' && currencyConverter(amount: (float) $amount) > $product->unit_price
                ? 'Discount_amount_can_not_be_greater_than_unit_price'
                : null;
        }

        $lowestPrice = min(array_column(json_decode($product->variation, true), 'price'));

        return $amount > $lowestPrice ? 'Discount_amount_can_not_be_greater_than_any_variation_product_unit_price' : null;
    }
}

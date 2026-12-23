<?php

namespace App\Services;

use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;
use App\Contracts\Repositories\StockClearanceSetupRepositoryInterface;
use App\Models\DigitalProductVariation;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Storefront\StorefrontCatalog;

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

    /**
     * Whether the discount a clearance screen posted for ONE product may be written, and what to say when it may not.
     *
     * A product that cannot be found is a refusal and not a pass. It used to be a pass: `$product ? ... : null` answered "nothing is
     * wrong" for a null product, and both callers that can reach this with one then wrote the figure with no rule applied at all. The
     * reachable state is an entry whose product has been deleted -- `Vendor\Product\ProductController::delete` clears the cart, wishlist,
     * flash-deal and deal-of-the-day rows of a deleted product and NOT its `stock_clearance_products` row, and that table has no foreign
     * key -- so `getOwnClearanceProduct()` finds the entry while the product read beside it, which demands `added_by = seller` and the
     * seller's own id, finds nothing. Measured on 2026-12-14 through the real route: `discount_type=flat, discount_amount=-500` was stored
     * on the entry and answered `status => true` with `update_successfully`
     * (VendorClearanceSaleOwnershipTest::test_an_entry_whose_product_is_gone_is_not_repriced_by_any_figure_at_all). Every rule below needs
     * the product -- the unit price, the lowest variation price -- so with no product there is nothing to judge the figure against, which
     * is the whole reason it cannot be a pass.
     *
     * The admin screen is unaffected either way: it answers 404 `product_not_found` before it reaches here. The key named below is the one
     * both of the other two callers already show for the same condition, so no wording is introduced.
     */
    public function checkConditions(object|array $request, object|array|null $product, object|array $config): array
    {
        $wrong = $product === null ? 'product_not_found' : $this->whatIsWrongWithAPostedDiscount(
            amount: $request['discount_amount'] ?? null,
            discountType: $request['discount_type'] ?? null,
            product: $product,
            config: $config,
            notAPositiveFigure: 'Discount_amount_can_not_be_less_than_zero',
        );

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
     * The discount a clearance screen posted for one product, as its row stores it.
     *
     * A percentage is itself in every market. A fixed amount is typed in the money of the product's OWN market (b:363): one screen posts the
     * products of several markets at once, so there is no one currency to put in force for the request and each amount is read product by
     * product. The three screens that write a row and the judge below all read it here, because an amount that is judged in one currency and
     * stored in another is a discount nobody compared with the price it is taken off.
     */
    public function discountAsStored(mixed $amount, mixed $discountType, object|array $product): mixed
    {
        return $discountType !== 'flat' ? $amount : withinTheMarketOf(
            market: data_get($product, StorefrontCatalog::COLUMN),
            callback: fn (): float|int => PostedProductFigures::asStored(converted: currencyConverter(amount: (float) $amount)),
        );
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
     *
     * What is compared with a price is the amount the row would hold, in both branches: a price is stored in the product's own market's
     * money, and so is every variant's.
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

        $discount = is_numeric($amount) ? $this->discountAsStored(amount: $amount, discountType: $discountType, product: $product) : 0;
        if ($discount <= 0) {
            return $notAPositiveFigure;
        }

        if ($discountType === 'percentage') {
            return $discount < 1 || $discount > 100 ? 'Discount_amount_for_percentage_type_must_be_between_1_and_100' : null;
        }

        $prices = $this->pricesOfItsVariants(product: $product);
        if ($prices === []) {
            return $discountType === 'flat' && $discount > $product->unit_price ? 'Discount_amount_can_not_be_greater_than_unit_price' : null;
        }

        return $discount > min($prices) ? 'Discount_amount_can_not_be_greater_than_any_variation_product_unit_price' : null;
    }

    /**
     * What a customer is asked for one variant of the product, or for one file where the product is digital: each is the price a discount is
     * taken off, and a file's price is a row of its own.
     *
     * @return list<float|int|string>
     */
    private function pricesOfItsVariants(object|array $product): array
    {
        return $product->product_type === 'digital'
            ? DigitalProductVariation::query()->where('product_id', $product->id)->pluck('price')->all()
            : array_column(json_decode($product->variation ?? '', true) ?? [], 'price');
    }
}

<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DigitalProductVariationRepositoryInterface;
use App\Contracts\Repositories\PasswordResetRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\StorageRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\CartService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\PasswordResetService;
use App\Traits\API\v3\VendorPOSManagement;
use App\Traits\CustomerTrait;
use App\Traits\SellerOwnedRecords;
use App\Utils\CartManager;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\TaxModule\app\Traits\VatTaxManagement;

class POSCartController extends Controller
{

    use CustomerTrait;
    use SellerOwnedRecords;
    use VatTaxManagement;
    use VendorPOSManagement;

    /**
     * @param PasswordResetRepositoryInterface $passwordResetRepo
     * @param DigitalProductVariationRepositoryInterface $digitalProductVariationRepo
     * @param ProductRepositoryInterface $productRepo
     * @param StorageRepositoryInterface $storageRepo
     * @param PasswordResetService $passwordResetService
     * @param CustomerRepositoryInterface $customerRepo
     * @param SellerMarketScope $markets
     */
    public function __construct(

        private readonly PasswordResetRepositoryInterface           $passwordResetRepo,
        private readonly DigitalProductVariationRepositoryInterface $digitalProductVariationRepo,
        private readonly ProductRepositoryInterface                 $productRepo,
        private readonly StorageRepositoryInterface                 $storageRepo,
        private readonly PasswordResetService                       $passwordResetService,
        private readonly CustomerRepositoryInterface                $customerRepo,
        private readonly SellerMarketScope                          $markets,
    )
    {
    }

    public function getTaxAmountCart(Request $request):JsonResponse
    {
        // The two cart-level figures this endpoint apportions across the lines, asked for before any of them is multiplied. Both were
        // taken straight off the request: `string * float` is a TypeError in PHP 8 -- an `Error`, which no `catch (Exception)` sees -- so
        // a word in either was a 500 out of the screen that shows a cashier the tax on a cart, and a negative figure was apportioned
        // without a word. `extra_discount_type` is the closed pair the seller app's own radio sends ('amount' by default, 'percent' when
        // the cashier picks it: lib/features/pos/controllers/coupon_discount_controller.dart), and the same pair CartService defaults to,
        // so naming them costs the app nothing. None is `required`, because a cart with no coupon and no extra discount posts neither.
        $validator = Validator::make($request->all(), [
            'cart' => 'nullable|array',
            'coupon_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'extra_discount' => ['nullable', 'numeric', 'min:0'],
            'extra_discount_type' => ['nullable', 'in:percent,amount'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if ($request['cart']) {
            $productIds = collect($request['cart'])->pluck('id')->toArray();
            // Held to the markets the token was granted (K-09). The ids are POSTED -- `collect($request['cart'])->pluck('id')` --
            // so this is the scan's question and not the shelf's: `get_product_by_barcode` asks `narrowQuery()` because a barcode is
            // a product id by another name, while `product_list` asks `narrowToTheWorkingMarket()` because a till open in Dubai must
            // not offer Riyadh's shelf. A cart line names a product the caller already holds, so the bound is the whole grant.
            // Nothing else here changes: the count check below already answers `product_not_found` when fewer rows come back than
            // ids were posted, so a line of a market this token may not read is refused rather than silently left out of the tax.
            $products = $this->markets->narrowQuery(Product::ofSeller(sellerId: $request->seller->id)->whereIn('id', $productIds))
                ->with(['digitalVariation', 'category' => function ($query) {
                    return $query->with(['taxVats' => function ($query) {
                        return $query->with(['tax'])->wherehas('tax', function ($query) {
                            return $query->where('is_active', 1);
                        });
                    }]);
                }, 'clearanceSale' => function ($query) {
                    return $query->active();
                }, 'taxVats' => function ($query) {
                    return $query->with(['tax'])->wherehas('tax', function ($query) {
                        return $query->where('is_active', 1);
                    });
                }])
                ->get();
            if ($products->count() < count(array_unique($productIds))) {
                return $this->recordNotFound(code: 'product', message: 'product_not_found');
            }

            $modifiedCart = [];

            $taxConfig = self::getTaxSystemType();

            foreach ($request['cart'] as $cartItemKey => $cartItem) {
                $product = $products->where('id', $cartItem['id'])->first();
                $getProductArray = self::getOrderDetailsAddData(cartItem: $cartItem, product: $product);
                $result = [
                    'id' => $cartItem['id'],
                    'price' => $getProductArray['price'],
                    'discounted_price' => $getProductArray['price'] - $getProductArray['productDiscount'],
                    'discount' => $getProductArray['productDiscount'],
                    'discount_type' => $product['discount_type'],
                    'quantity' => $cartItem['quantity'],
                    'variant' => $cartItem['variant'],
                    'variant_key' => $cartItem['variant_key'],
                    'digital_variation_price' => $cartItem['digital_variation_price'],
                    'variation' => $cartItem['variation'],
                    'taxVats' => $product['taxVats'],
                    'category' => $product['category'],
                ];

                $modifiedCart[] = $result;
            }

            $totalDiscountedPrice = 0;
            foreach ($modifiedCart as $cartItemKey => $cartItem) {
                $totalDiscountedPrice += $cartItem['discounted_price'] * $cartItem['quantity'];
            }

            $cartService = app(CartService::class);
            $modifiedCart = collect($modifiedCart)->map(function ($product) use ($request, $taxConfig, $totalDiscountedPrice, $cartService) {
                $productDiscountedPrice = $product['discounted_price'] * $product['quantity'];
                // One owner for a line's share of a cart-level discount, and the reason is the divisor: a cart whose discounted total is
                // zero -- a free line, a clearance discount that takes a price to nothing, a posted quantity of zero -- made both of
                // these a DivisionByZeroError. The percentage branch keeps its own formula, which is per-line by algebra equal to the
                // panel's (apportion the cart's percentage), and takes the coupon share from the same owner.
                $couponDiscount = $cartService->aLinesShareOfACartDiscount(
                    cartLevelAmount: $request['coupon_discount_amount'],
                    lineSubtotal: $productDiscountedPrice,
                    cartSubtotal: $totalDiscountedPrice,
                );
                if ($request['extra_discount_type'] == 'percent') {
                    $extraDiscount = (($productDiscountedPrice - $couponDiscount) * (float) ($request['extra_discount'] ?? 0)) / 100;
                } else {
                    $extraDiscount = $cartService->aLinesShareOfACartDiscount(
                        cartLevelAmount: $request['extra_discount'],
                        lineSubtotal: $productDiscountedPrice,
                        cartSubtotal: $totalDiscountedPrice,
                    );
                }

                $product['coupon_discount'] = $couponDiscount;
                $product['extra_discount'] = $extraDiscount;
                $appliedTaxAmount = CartManager::getAppliedTaxAmount(
                    product: $product,
                    taxConfig: $taxConfig,
                    totalDiscountedPrice: $productDiscountedPrice,
                    appliedDiscountedAmount: $couponDiscount + $extraDiscount,
                );
                $product['applied_tax_amount'] = $appliedTaxAmount;
                return $product;
            });

            $request['total_tax_amount'] = collect($modifiedCart)->sum('applied_tax_amount');
            $request['modified_cart'] = $modifiedCart;
        }

        unset($request['seller']);
        return response()->json($request->all());
    }
}

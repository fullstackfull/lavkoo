<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DigitalProductVariationRepositoryInterface;
use App\Contracts\Repositories\PasswordResetRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\StorageRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\PasswordResetService;
use App\Services\Pos\SellerApiCartPrice;
use App\Services\Pos\SellerAppCart;
use App\Services\Storefront\StorefrontCatalog;
use App\Traits\API\v3\VendorPOSManagement;
use App\Traits\CustomerTrait;
use App\Traits\SellerOwnedRecords;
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
        // The rules are the sale's as well, which reads the same three fields off the same body.
        $validator = Validator::make($request->all(), ['cart' => 'nullable|array'] + SellerApiCartPrice::POSTED_DISCOUNT_RULES);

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
                // The sale refuses such a line, and a quote of it would show a price nobody can pay.
                if (!SellerAppCart::namesAVariationOnTheShelf(line: $cartItem, product: $product)) {
                    return $this->recordNotFound(code: 'product', message: 'product_not_found');
                }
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

            // The apportioning moved out whole to {@see SellerApiCartPrice::apportion()}, statement for statement, because the SALE
            // needs the same answer and was reading it out of the request body instead (DR-7, SEC-E20-04). What it does is unchanged:
            // one owner for a line's share of a cart-level discount, because the divisor is the trap -- a cart whose discounted total
            // is zero made both shares a DivisionByZeroError -- and the percentage branch keeps its own formula, which is per-line by
            // algebra equal to the panel's.
            //
            // The coupon is the figure the app posts, and only here: it is what `coupon/check-coupon` answered and what the app's own
            // screen takes off the total this tax is added to, so another figure would quote a tax for a cart nobody is looking at.
            // Nothing is written from it. The sale works the coupon out itself (`SellerAppTillCoupon::ofASale()`).
            $priced = SellerApiCartPrice::apportion(
                lines: array_map(static fn (array $line): array => [
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    'discount' => $line['discount'],
                    'product' => $line,
                ], $modifiedCart),
                taxConfig: $taxConfig,
                couponDiscountAmount: $request['coupon_discount_amount'],
                extraDiscount: SellerApiCartPrice::extraDiscountInTheStoredUnit(
                    figure: $request['extra_discount'],
                    type: $request['extra_discount_type'],
                    market: StorefrontCatalog::soleMarketOf(products: $products),
                ),
                extraDiscountType: $request['extra_discount_type'],
            );

            $modifiedCart = collect($modifiedCart)->map(static function (array $product, int $index) use ($priced): array {
                $product['coupon_discount'] = $priced[$index]['coupon_discount'];
                $product['extra_discount'] = $priced[$index]['extra_discount'];
                $product['applied_tax_amount'] = $priced[$index]['applied_tax_amount'];

                return $product;
            })->values();

            $request['total_tax_amount'] = collect($modifiedCart)->sum('applied_tax_amount');
            $request['modified_cart'] = $modifiedCart;
        }

        unset($request['seller']);
        return response()->json($request->all());
    }
}

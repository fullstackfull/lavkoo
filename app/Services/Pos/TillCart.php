<?php

namespace App\Services\Pos;

use App\Contracts\Repositories\AuthorRepositoryInterface;
use App\Contracts\Repositories\ColorRepositoryInterface;
use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PublishingHouseRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\SessionKey;
use App\Services\CartService;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\POSService;
use App\Services\ProductService;
use App\Services\Storefront\StorefrontCatalog;
use App\Utils\OrderManager;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * What a cashier puts on the counter: the till actions that change the cart, for both panels.
 *
 * `Admin\POS\CartController::addToCart` and `Vendor\POS\CartController::addToCart` were the same 130-line method twice. The
 * differences were the panel's product scope ({@see TillProductScope}), the panel's own cart partial ({@see TillViews}), the
 * order of two keys in one JSON literal -- and one line, `$variations['color']`, which the vendor copy wrote whether a colour
 * was picked or not, so a colourless line of a seller's till carried `{"color":null}` into `order_details.variation`.
 *
 * `Pos\TheTwoTillsAddALineAlikeTest` is the characterization of what the two answered, written before the collapse and against
 * each panel's own route; `Security\VendorPosOwnershipTest` is what drives the scope at this route. The sale these lines are
 * sold by is {@see TillSaleWriter}, and what the counter comes to is {@see TillCounter}.
 *
 * The pairs that have come here since are the cashier's extra discount, the coupon, and emptying the counter and re-reading its
 * tabs. Each arrived the same way: diffed in sequence first, characterized from both panels' own routes before anything moved,
 * and each kept the answer of whichever panel was right where the two differed. What stays in the controllers is one line per
 * action naming its own panel.
 */
final class TillCart
{
    public function __construct(
        private readonly ProductRepositoryInterface  $productRepo,
        private readonly ColorRepositoryInterface    $colorRepo,
        private readonly TillCustomers               $tillCustomers,
        private readonly CouponRepositoryInterface   $couponRepo,
        private readonly AuthorRepositoryInterface   $authorRepo,
        private readonly PublishingHouseRepositoryInterface $publishingHouseRepo,
        private readonly CartService                 $cartService,
        private readonly POSService                  $POSService,
        private readonly ProductService              $productService,
        private readonly TillCounter                 $tillCounter,
    ) {
    }

    /**
     * One line onto the cart of the till's current customer: a new line, or more units on the line already there.
     *
     * @throws Throwable
     */
    public function addLine(Request $request, LedgerActor $panel): JsonResponse
    {
        $variations = [];
        $cartId = $this->cartService->ensureCartSession();
        $product = $this->productOnTheShelf(id: $request['id'], panel: $panel, relations: $this->theLinesRelations());
        if (!$product) {
            return response()->json(['message' => translate('product_not_found')], 404);
        }
        if (!SellerAppCart::namesAVariationOnTheShelf(line: $request->all(), product: $product)) {
            return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: [
                'data' => 'custom-error', 'title' => translate('product_not_found'), 'text' => $product['name'],
            ]);
        }
        $colorName = $this->colorRepo->getFirstWhere(['code' => $request['color']])->name ?? null;
        if (isset($colorName)) {
            $variations['color'] = $colorName;
        }
        $variant = $this->cartService->makeVariation(
            request: $request,
            colorName: $colorName,
            choiceOptions: json_decode($product['choice_options'])
        );
        if ($product['product_type'] == 'digital' && $request->has('variant_key')) {
            foreach ($product['digitalVariation'] as $digitalVariation) {
                if ($digitalVariation['variant_key'] == $request['variant_key']) {
                    $variant = $digitalVariation['variant_key'];
                }
            }
        }
        foreach (json_decode($product['choice_options']) as $choice) {
            $variations[$choice->title] = $request[$choice->name];
        }
        $price = $product['unit_price'];
        $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price);
        $cartData = session($cartId);
        if ($cartId && session()->has($cartId) && count($cartData) > 0) {
            foreach ($cartData as $key => $cartItem) {
                if (is_array($cartItem) && $cartItem['id'] == $request['id'] && $cartItem['variant'] == $variant) {
                    if ($variant != null) {
                        $price = $this->cartService->getVariationPrice(variation: json_decode($product['variation']), variant: $variant);
                        $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price);
                    }
                    if ($product['product_type'] == 'digital' && $request->has('variant_key')) {
                        foreach ($product['digitalVariation'] as $digitalVariation) {
                            if ($digitalVariation['variant_key'] == $request['variant_key']) {
                                $variant = $digitalVariation['variant_key'];
                                $price = $digitalVariation['price'];
                                $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price);
                            }
                        }
                    }

                    if (!self::isAQuantityATillMaySell($request['quantity']) || !self::isAQuantityATillMaySell($request['quantity_in_cart'])) {
                        return $this->theQuantityIsNotOne(cartId: $cartId, panel: $panel);
                    }

                    $currentQty = $this->cartService->checkCurrentStock(variant: $variant, variation: json_decode($product['variation']), productQty: $product['current_stock'], quantity: $request['quantity_in_cart']);
                    if ($product['product_type'] == 'physical' && $currentQty < 0) {
                        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
                        return response()->json([
                            'data' => 0,
                            'productCounts' => $this->cartService->getProductCounts(),
                            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
                        ]);
                    }
                    $cartItem = $this->cartService->addCartDataOnSession(
                        product: $product,
                        quantity: $request['quantity_in_cart'],
                        price: $price,
                        discount: $discount,
                        variant: $variant,
                        variations: $variations
                    );
                    unset($cartData[$key]);
                    $cartData[] = $cartItem;
                    session([$cartId => $cartData]);
                    $summaryData = array_merge($this->POSService->getSummaryData(), $this->whoseCounterThisIs(panel: $panel));
                    $cartItems = $this->counter(cartId: $cartId, panel: $panel);
                    return response()->json([
                        'data' => 1,
                        'inCartData' => 1,
                        'productCounts' => $this->cartService->getProductCounts(),
                        'requestQuantity' => $request['quantity_in_cart'],
                        'view' => $this->cartPartial(panel: $panel, data: compact('summaryData', 'cartItems')),
                    ]);
                }
            }
        }
        if ($variant != null) {
            $price = $this->cartService->getVariationPrice(variation: json_decode($product['variation']), variant: $variant);
            $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price);
        }

        if ($product['product_type'] == 'digital' && $request->has('variant_key')) {
            foreach ($product['digitalVariation'] as $digitalVariation) {
                if ($digitalVariation['variant_key'] == $request['variant_key']) {
                    $variant = $digitalVariation['variant_key'];
                    $price = $digitalVariation['price'];
                    $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price);
                }
            }
        }

        if (!self::isAQuantityATillMaySell($request['quantity'])) {
            return $this->theQuantityIsNotOne(cartId: $cartId, panel: $panel);
        }

        $currentQty = $this->cartService->checkCurrentStock(variant: $variant, variation: json_decode($product['variation']), productQty: $product['current_stock'], quantity: $request['quantity']);
        if ($product['product_type'] == 'physical' && $currentQty < 0) {
            $cartItems = $this->counter(cartId: $cartId, panel: $panel);
            return response()->json([
                'data' => 0,
                'productCounts' => $this->cartService->getProductCounts(),
                'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
            ]);
        }
        $sessionData = $this->cartService->addCartDataOnSession(
            product: $product,
            quantity: $request['quantity'],
            price: $price,
            discount: $discount,
            variant: $variant,
            variations: $variations
        );
        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
        return response()->json([
            'data' => $sessionData,
            'productCounts' => $this->cartService->getProductCounts(),
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ]);
    }

    /**
     * The extra discount a cashier takes off the whole counter, in percent or in money.
     *
     * The dead read this had in both panels is gone: it fetched each line's product row inside the summing loop, with its
     * clearance relation, and then used none of it -- the loop adds up what the cart itself already says. One query a line, for
     * nothing.
     *
     * The figure is now judged before anything is done with it, and the reason is what the old guard let through. It was
     * `$request['discount'] < 0 || $request['discount'] > 100` on the percentage branch and NOTHING on the money branch:
     *
     *  - `'0abc'` passed it. A non-numeric string compared with an integer is compared as TEXT in PHP 8, and `'0abc'` is neither
     *    below `'0'` nor above `'100'`, so the percentage arithmetic ran on a word -- a TypeError, which is an `Error` and not an
     *    `Exception`, so it was a 500 out of the till.
     *  - Any word at all passed on the money branch, straight into `currencyConverter(float|null $amount)` -- the same 500.
     *  - A NEGATIVE money discount passed, and the `$total < 0` guard below cannot catch it: subtracting a negative figure makes
     *    the total LARGER. It was then stored in the session, and `CartService::getCartSubtotalCalculation()` apportioned a
     *    negative share across the lines, which raises what the tax is charged on. A discount that adds.
     *
     * The two messages were also the wrong way round -- a cashier who typed 150 was told the discount could not be less than
     * zero, and one who typed -5 that it could not be more than a hundred -- so `whatIsWrongWithAPostedExtraDiscount()` owns both
     * the judgement and which sentence goes with it.
     *
     * The TYPE is normalised to the pair the form offers (`amount`, `percent`: `pos/partials/modals/_add-discount.blade.php`)
     * before it is stored, because the session's `ext_discount_type` is read back by `CartService` and by the sale writer, and
     * anything that is not `percent` has always meant money here. Storing the normalised word rather than the posted one keeps a
     * third value out of the session.
     *
     * @throws Throwable
     */
    public function applyExtraDiscount(Request $request, LedgerActor $panel): JsonResponse
    {
        $cartId = $this->cartService->ensureCartSession();
        $isPercentage = $request['type'] === 'percent';

        $refusal = $this->whatIsWrongWithAPostedExtraDiscount(figure: $request['discount'], isPercentage: $isPercentage);
        if ($refusal !== null) {
            ToastMagic::error(translate($refusal));
            return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: ['extraDiscount' => 'amount_low']);
        }

        $cart = session($cartId, collect());
        if (!$cart) {
            return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: ['extraDiscount' => 'empty', 'cart' => 'empty']);
        }

        $totalProductPrice = 0;
        $productDiscount = 0;
        $couponDiscount = $cart['coupon_discount'] ?? 0;

        foreach ($cart as $item) {
            if (is_array($item)) {
                $totalProductPrice += $item['price'] * $item['quantity'];
                $productDiscount += $item['discount'] * $item['quantity'];
            }
        }

        $counterAfterItsOwnDiscounts = $totalProductPrice - $productDiscount - $couponDiscount;
        $figure = (float) $request['discount'];
        // An amount is typed in the money the counter is shown in, which is the money of its goods: at the platform's rate a dinar typed off a
        // Kuwaiti cart took a quarter of one off it.
        $recordedFigure = $isPercentage ? $figure : withinTheMarketOf(
            market: data_get($this->counter(cartId: $cartId, panel: $panel), StorefrontCatalog::COLUMN),
            callback: static fn (): float|int => currencyConverter(amount: $figure),
        );
        $extraDiscount = $isPercentage ? ($counterAfterItsOwnDiscounts / 100) * $figure : $recordedFigure;

        if ($counterAfterItsOwnDiscounts - $extraDiscount < 0) {
            return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: ['extraDiscount' => 'amount_low']);
        }

        $cart['ext_discount'] = $recordedFigure;
        $cart['ext_discount_type'] = $isPercentage ? 'percent' : 'amount';
        session()->put($cartId, $cart);

        return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: [
            'extraDiscountAmount' => $extraDiscount,
            'extraDiscount' => 'success',
        ]);
    }

    /**
     * What is wrong with an extra discount a till posted, or null when there is nothing wrong with it.
     *
     * `please_enter_a_valid_amount` is the key both till pages already carry for a figure that is not one
     * (`#message-enter-valid-amount`), so a cashier who types a word is told the same thing by the screen and by the server. It
     * is also the only one of these three keys a translator has written text for, in five of the seven locales; the two
     * percentage sentences are among the keys with no translated text anywhere, which is the native reader's wording decision
     * and not this method's to invent.
     */
    private function whatIsWrongWithAPostedExtraDiscount(mixed $figure, bool $isPercentage): ?string
    {
        if (!is_numeric($figure)) {
            return 'please_enter_a_valid_amount';
        }

        if ($figure < 0) {
            return $isPercentage ? 'Extra_discount_can_not_be_less_than_0_percent' : 'please_enter_a_valid_amount';
        }

        return $isPercentage && $figure > 100 ? 'Extra_discount_can_not_be_more_than_100_percent' : null;
    }

    /**
     * Whether a posted quantity is a number of units a till could sell: one or more.
     *
     * The three places this is asked each asked it differently, and each let something through. `$request['quantity'] <= 0` on
     * the branch that updates a line caught a negative but not a word -- PHP 8 compares a non-numeric string with an integer as
     * TEXT, and `'abc' <= '0'` is false. `!($request['quantity'] > 0)` on the quantity update had the same hole the other way
     * round: `'abc' > '0'` is TRUE, so a word was treated as a quantity above zero. And the branch that adds a line the counter
     * does not yet hold asked NOTHING, so a negative first add was accepted onto the counter while the second add of the same
     * product was refused.
     *
     * What a word reached is typed, which is why the hole was a 500 rather than a wrong total: `CartService::checkCurrentStock()`
     * declares `int $quantity`, and `CartService::getQuantityAndUpdateTime()` works out `$productQuantity - $request['quantity']`.
     * Both are a TypeError on a word, and a TypeError is an `Error`, which no `catch (Exception)` on either path sees.
     *
     * A fractional quantity is refused with them. The till sells whole units -- `products.current_stock` is an integer, the
     * movement rows count units, and `checkCurrentStock()` takes an `int` -- so `2.5` was being silently truncated by the
     * coercion rather than meant.
     *
     * The seller app's sale asks it too (`RestAPI\v3\seller\POSController::cartRefusalResponse()`). There a physical line of fewer than one
     * unit was refused by the stock writer and a digital one by nobody, so minus one digital unit was sold for minus its price.
     */
    public static function isAQuantityATillMaySell(mixed $quantity): bool
    {
        return is_numeric($quantity) && (float) $quantity >= 1 && (float) $quantity === floor((float) $quantity);
    }

    /** The refusal both add paths make, in the shape the panels' shared `pos-script.js` reads off `data`. */
    private function theQuantityIsNotOne(string $cartId, LedgerActor $panel): JsonResponse
    {
        return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: [
            'data' => 'custom-error',
            'title' => translate('Invalid_quantity'),
            'text' => translate('Please_provide_a_valid_quantity'),
        ]);
    }

    /**
     * The counter as the till's own script expects to be given it back: the named answer plus the re-rendered cart panel.
     *
     * Four returns of `applyExtraDiscount()` were the same three lines -- read the counter, render the panel, answer -- and the
     * shared `pos-script.js` of both panels reads `data.extraDiscount` and `data.view` off every one of them.
     *
     * @param array<string, mixed> $payload
     * @throws Throwable
     */
    private function counterAnswer(string $cartId, LedgerActor $panel, array $payload): JsonResponse
    {
        $cartItems = $this->counter(cartId: $cartId, panel: $panel);

        return response()->json([
            ...$payload,
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ]);
    }

    /**
     * The coupon a cashier puts on the counter.
     *
     * The dead read is gone here too -- the summing loop fetched each line's product row and used none of it -- and the empty
     * counter is noticed before the coupon is judged, which is what the admin copy did and what the shared script both panels
     * load reads `data.coupon === "cart_empty"` for.
     *
     * @throws Throwable
     */
    public function applyCoupon(Request $request, LedgerActor $panel): JsonResponse
    {
        $cartId = $this->cartService->ensureCartSession();
        $userId = $this->cartService->getUserId();
        $filters = [
            'code' => $request['coupon_code'],
            'start_date' => now(),
            'expire_date' => now(),
            'status' => 1,
        ] + TillCouponScope::filtersOf(panel: $panel);

        $soldIn = CouponAllowance::isOn() || CampaignCoupons::isOn() ? $this->storeOfTheGoods(cart: session($cartId), panel: $panel) : null;

        if ($userId != 0) {
            // The one usage count (I1-14); see OrderManager::countCouponUses. The filters it replaces counted a stranger's guest
            // order as this customer's, counted order ROWS rather than checkouts, and read `customer_type` as a guest filter,
            // which it is not.
            $filters['limit'] = OrderManager::countCouponUses(
                customerId: $userId,
                couponCode: $request['coupon_code'],
                soldIn: $soldIn,
            );
        }

        $coupon = $this->couponRepo->getFirstWhereFilters(filters: $filters);
        $carts = session($cartId);

        if (empty($carts)) {
            $cartItems = $this->counter(cartId: $cartId, panel: $panel);
            return response()->json([
                'coupon' => 'cart_empty',
                'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
            ]);
        }

        if (!$coupon || $coupon['coupon_type'] == 'free_delivery' || $coupon['coupon_type'] == 'first_order'
            || !CampaignCoupons::mayRedeem(couponId: $coupon['id'], soldIn: $soldIn)) {
            $cartItems = $this->counter(cartId: $cartId, panel: $panel);
            return response()->json([
                'coupon' => 'coupon_invalid',
                'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
            ]);
        }

        $isTheTillsCoupon = TillCouponScope::isFor(panel: $panel, coupon: $coupon)
            && ($coupon['customer_id'] == '0' || $coupon['customer_id'] == $userId)
            && CouponsOfAGroup::mayBeUsedBy(coupon: $coupon, customerId: $userId);

        if ($isTheTillsCoupon) {
            $totalProductPrice = 0;
            $productDiscount = 0;
            foreach ($carts as $cart) {
                if (is_array($cart)) {
                    $totalProductPrice += $cart['price'] * $cart['quantity'];
                    $productDiscount += $cart['discount'] * $cart['quantity'];
                }
            }

            if ($totalProductPrice >= $coupon['min_purchase']) {
                $calculation = $this->POSService->getCouponCalculation(coupon: $coupon, totalProductPrice: $totalProductPrice, productDiscount: $productDiscount);
                $couponDiscount = $calculation['discount'];

                $extraDiscount = 0;
                if (isset($carts['ext_discount_type']) && isset($carts['ext_discount'])) {
                    if ($carts['ext_discount_type'] == 'percent') {
                        $extraDiscount = (($totalProductPrice - $productDiscount - $couponDiscount) / 100) * $carts['ext_discount'];
                    } else {
                        $extraDiscount = $carts['ext_discount'];
                    }
                }

                $total = $totalProductPrice - $productDiscount - $couponDiscount - $extraDiscount;
                if ($total < 0) {
                    $cartItems = $this->counter(cartId: $cartId, panel: $panel);
                    return response()->json([
                        'coupon' => "amount_low",
                        'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
                    ]);
                }

                $this->POSService->putCouponDataOnSession(
                    cartId: $cartId,
                    discount: $couponDiscount,
                    couponTitle: $coupon['title'],
                    couponBearer: $coupon['coupon_bearer'],
                    couponCode: $request['coupon_code'],
                );

                $cartItems = $this->counter(cartId: $cartId, panel: $panel);
                return response()->json([
                    'coupon' => 'success',
                    'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
                ]);
            }
        }

        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
        return response()->json([
            'coupon' => 'coupon_invalid',
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ]);
    }

    /**
     * Empties the counter, and answers with the cart alone.
     *
     * With the CART and not the cart SUMMARY, which is where the two copies differed: `_cart-summary` is not the cart but the
     * wrapper the till's page is built from -- the customer block, then `<div id="cart-summary">` with `_cart` inside it, then a
     * `@push` the panel's own layout consumes. And `#cart-summary` is the element both panels' scripts replace with this answer
     * (`$("#cart-summary").empty().html(data.view)`), so the admin copy put a second customer block and a second element of the
     * same id inside the one it was replacing, every time a cashier emptied the counter. The vendor copy answered with `_cart`,
     * which is what that element holds; it is what both answer now, and `Pos\TheTwoTillsClearACounterAlikeTest` measured the
     * duplication before the collapse.
     *
     * @throws Throwable
     */
    public function emptyCounter(LedgerActor $panel): JsonResponse
    {
        $cartId = $this->cartService->ensureCartSession();
        session()->forget($cartId);
        $this->cartService->getNewCartSession(cartId: $cartId);
        $cartItems = $this->counter(cartId: $cartId, panel: $panel);

        return response()->json([
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ]);
    }

    /**
     * The cart tabs re-read: the same answer, after the session's cart list has been ensured and tidied.
     *
     * @throws Throwable
     */
    public function counterTabs(LedgerActor $panel): JsonResponse
    {
        $cartId = $this->cartService->ensureCartSession();
        $this->cartService->getCartKeeper();
        $cartItems = $this->counter(cartId: $cartId, panel: $panel);

        return response()->json([
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ]);
    }

    /**
     * The quantity a cashier types against a line already on the counter.
     *
     * Two things differed between the panels besides the scope and the partial, and both are settled the vendor's way and the
     * admin's way respectively: a product id that matches no row is a 404 and not a 500 (the admin copy handed the null
     * straight to `CartService::getQuantityAndUpdateTime()`, whose `$product` is not nullable), and the cart's subtotal is
     * answered by both (`pos-script.js` writes `data.productSubtotal` into the quick view's chosen-price figure; the
     * vendor copy never sent it; since 2026-12-28 both panels load that one script).
     *
     * @throws Throwable
     */
    public function updateLineQuantity(Request $request, LedgerActor $panel): JsonResponse
    {
        $cartId = $this->cartService->ensureCartSession();

        if (!self::isAQuantityATillMaySell($request['quantity'])) {
            return $this->counterAnswer(cartId: $cartId, panel: $panel, payload: ['upQty' => 'zeroNegative']);
        }

        $product = $this->productOnTheShelf(id: $request['key'], panel: $panel, relations: $this->theClearanceRelation());
        if (!$product) {
            return $this->productNotFound();
        }

        $quantity = $this->cartService->getQuantityAndUpdateTime(request: $request, product: $product);
        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
        $answer = [
            'productSubtotal' => cartMoney(cart: $cartItems, amount: $cartItems['productSubtotal'] ?? 0),
            'productCounts' => $this->cartService->getProductCounts(),
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ];

        return response()->json(
            $product['product_type'] == 'physical' && $quantity < 0
                ? ['qty' => $quantity, 'productType' => $product['product_type']] + $answer
                : ['quantityUpdate' => 1] + $answer,
        );
    }

    /**
     * What a variant costs, for the quick view the cashier picks it in.
     *
     * The same two differences as the quantity above, settled the same way. The colour is read by its code because that is what
     * the form posts, and `CartService::getVariantData()` is the one place that prices a variant.
     *
     * @throws Throwable
     */
    public function variantPrice(Request $request, LedgerActor $panel): JsonResponse
    {
        $product = $this->productOnTheShelf(id: $request['id'], panel: $panel, relations: $this->theLinesRelations());
        if (!$product) {
            return $this->productNotFound();
        }

        $cartItems = $this->counter(cartId: $this->cartService->ensureCartSession(), panel: $panel);
        $colorName = $this->colorRepo->getFirstWhere(['code' => $request['color']])->name ?? null;
        $data = $this->cartService->getVariantData(request: $request, product: $product, colorName: $colorName);
        $data['productSubtotal'] = cartMoney(cart: $cartItems, amount: $cartItems['productSubtotal'] ?? 0);

        return response()->json($data);
    }

    /**
     * The quick view of one product on the shelf: what the cashier opens before picking a variant.
     *
     * The same two differences as the two re-pricings above, and one of them was the refusal again. The vendor copy had
     * `abort_if(!$product, 404)`; the admin copy had nothing, and handed the null to
     * `ProductService::getProductAuthorsInfo(object|array $product)`, which is not nullable, so an id matching no row was a
     * TypeError at the admin till. Both answer the vendor's 404 now, as everything else on this counter does.
     *
     * The relations are the UNION of the two lists: the vendor named `digitalProductAuthors.author` and the admin reached the
     * same rows lazily through `$product?->digitalProductAuthors`, so eager-loading them changes the number of queries and
     * not the answer.
     *
     * Neither panel's partial reads a `productSubtotal` (and neither has an `@include`), so the priced counter both copies
     * read for it was work nothing printed. What is kept is `ensureCartSession()`, which is not a read at all: it writes the
     * cart id when the session has none.
     *
     * @throws Throwable
     */
    public function quickView(Request $request, LedgerActor $panel): JsonResponse
    {
        $this->cartService->ensureCartSession();
        $product = $this->productRepo->getFirstWhereWithCount(
            params: ['id' => $request['product_id']] + TillProductScope::whereOf(panel: $panel),
            withCount: ['reviews'],
            relations: ['brand', 'category', 'rating', 'tags', 'digitalVariation', 'digitalProductAuthors.author'] + $this->theClearanceRelation(),
        );
        if (!$product) {
            return $this->productNotFound();
        }

        return response()->json([
            'success' => 1,
            'view' => view(TillViews::of(panel: $panel, view: 'pos.partials._quick-view'), [
                'product' => $product,
                'digitalProductAuthors' => $this->authorRepo->getListWhere(dataLimit: 'all'),
                'productAuthorIds' => $this->productService->getProductAuthorsInfo(product: $product)['ids'],
                'productPublishingHouseIds' => $this->productService->getProductPublishingHouseInfo(product: $product)['ids'],
                'publishingHouseRepo' => $this->publishingHouseRepo->getListWhere(dataLimit: 'all'),
            ])->render(),
        ]);
    }

    /**
     * One line off the counter: the line of the product and variant named, and no other.
     *
     * A pure twin before this, differing in the cart partial alone. The variant is part of the identity of a line -- two lines of
     * one product in different variants sit on the counter together -- so a line is kept unless BOTH match.
     *
     * @throws Throwable
     */
    public function removeLine(Request $request, LedgerActor $panel): JsonResponse
    {
        $cartId = $this->cartService->ensureCartSession();
        $cart = session()->has($cartId) ? session($cartId) : [];

        $whatIsLeft = collect(is_array($cart) ? $cart : [])
            ->filter(fn (mixed $line): bool => is_array($line))
            ->reject(fn (array $line): bool => $line['id'] == $request['id'] && $line['variant'] == $request['variant'])
            ->values()
            ->all();

        session()->put($cartId, $whatIsLeft);

        return response()->json([
            'view' => $this->cartPartial(panel: $panel, data: [
                'cartId' => $cartId,
                'cartItems' => $this->counter(cartId: $cartId, panel: $panel),
            ]),
            'productCounts' => $this->cartService->getProductCounts(),
        ]);
    }

    /**
     * The counter cleared: its tabs, its current cart and the name of it forgotten, and the cashier told.
     *
     * The one of these four that was NOT a twin. The admin copy refused an already-empty counter and flashed on success; the
     * vendor copy did neither, and cleared in silence. The admin's answer is kept, so the vendor till gains both messages.
     *
     * Its refusal missed one case, and this does not: `session()->get(null, [])` returns the WHOLE session rather than nothing,
     * so a till whose session holds no counter at all read as "there is something here" and was told its cart had been cleared.
     * Measured at the admin till before this moved: `success`, `Cart has been cleared`, with nothing on the counter and no
     * counter to clear. A counter that is not there is an empty counter.
     */
    public function clearTheCounter(LedgerActor $panel): RedirectResponse
    {
        $cartId = session(SessionKey::CURRENT_USER);
        $cart = $cartId ? session()->get($cartId, []) : [];

        if (empty($cart)) {
            ToastMagic::warning(translate('Cart is already empty'));

            return $this->backToTheTill(panel: $panel);
        }

        session()->forget(SessionKey::CART_NAME);
        session()->forget($cartId);
        session()->forget(SessionKey::CURRENT_USER);
        ToastMagic::success(translate('Cart_has_been_cleared'));

        return $this->backToTheTill(panel: $panel);
    }

    /**
     * A tab the cashier put aside, resumed: the counter moves to it and it stops being held.
     *
     * A pure twin before this, differing in the redirect's route name alone. The two `customerOnHoldStatus` calls around the
     * session write are the original order and are kept: the cart being left is marked held, the counter moves, and the cart
     * arrived at is unmarked.
     */
    public function resumeTab(Request $request, LedgerActor $panel): RedirectResponse
    {
        $this->cartService->customerOnHoldStatus(status: true);
        session()->put(SessionKey::CURRENT_USER, $request['cart_id']);
        $this->cartService->customerOnHoldStatus(status: false);

        ToastMagic::success(translate('the_sale_is_back_on_the_receipt'));

        return $this->backToTheTill(panel: $panel);
    }

    /**
     * A new tab: the counter that is open is put aside and a fresh walk-in counter is opened beside it.
     *
     * A pure twin before this, differing in the redirect's route name alone -- and carrying the one real comment of the four:
     * `session(SessionKey::CURRENT_USER)` is unset until a till has had its first cart, and `session(null)` returns the
     * SessionManager rather than null, so `count($cart)` on a fresh till was a fatal and a new tab could never be opened. No
     * current cart simply means an empty counter, and an empty counter has nothing to put aside.
     */
    public function openANewTab(LedgerActor $panel): RedirectResponse
    {
        $currentCart = session(SessionKey::CURRENT_USER);
        $cart = $currentCart ? session($currentCart) : null;
        $lines = collect(is_array($cart) ? $cart : [])->filter(fn (mixed $line): bool => is_array($line));

        if ($lines->isEmpty()) {
            ToastMagic::error(translate('Cart_is_empty'));

            return $this->backToTheTill(panel: $panel);
        }

        ToastMagic::success(translate('this_order_is_now_on_hold'));
        $this->cartService->customerOnHoldStatus(status: true);
        $this->cartService->getNewCartId();

        return $this->backToTheTill(panel: $panel);
    }

    /** The cashier, sent back to the till they are standing at. */
    private function backToTheTill(LedgerActor $panel): RedirectResponse
    {
        return redirect()->route(TillRoutes::of(panel: $panel, route: 'pos.index'));
    }

    /**
     * The customer at the counter, changed: the cart is renamed after whoever was picked, and both panels of the screen are drawn
     * again.
     *
     * The two copies of this differed in the customer header's partial, which is per panel and stays so -- and in NOTHING else,
     * because the vendor copy named `admin-views.pos.partials._cart` for the cart panel, exactly as the admin copy did. That was
     * the defect: the vendor till's own JavaScript drops this `cart_view` into `#cart-summary`, so a vendor cashier who picked a
     * customer was handed the ADMIN panel's cart -- a form posting the sale to `admin.pos.place-order`, a route a seller is not
     * admitted to, and Bootstrap 5 collapse attributes in a Bootstrap 4 page. `Pos\TheTwoTillsChangeTheCounterCustomerAlikeTest`
     * measured it (both answers were the same 18,154 bytes) and is red on the tree that measured it.
     *
     * A customer id of 0 is a walk-in, and gets a counter of its own rather than being read as customer zero -- a counter whose
     * name no held counter holds, because `UpdateSessionWhenCustomerChange()` writes the current counter's lines under the name
     * it is given, and a name already in use is a held order's goods replaced by this one's. See
     * {@see CartService::aWalkInCounterNameNoHeldCounterHolds()}.
     *
     * A customer this till may not sell to gets a walk-in's counter too, with the goods still on it: {@see TillCustomers}.
     *
     * @throws Throwable
     */
    public function changeTheCounterCustomer(Request $request, LedgerActor $panel): JsonResponse
    {
        $shop = $this->tillCustomers->shopOf(panel: $panel);
        $cartId = $request['user_id'] != 0 && $this->tillCustomers->maySellTo(customerId: $request['user_id'], sellerId: $shop)
            ? 'saved-customer-' . $request['user_id']
            : $this->cartService->aWalkInCounterNameNoHeldCounterHolds();

        $this->POSService->UpdateSessionWhenCustomerChange(cartId: $cartId);

        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
        $summaryData = array_merge($this->POSService->getSummaryData(), $this->whoseCounterThisIs(panel: $panel));

        return response()->json([
            'view' => view(TillViews::customerHeaderOf(panel: $panel), [
                'summaryData' => $summaryData,
                'cartItems' => $cartItems,
            ])->render(),
            'cart_view' => $this->cartPartial(panel: $panel, data: ['cartId' => $cartId, 'cartItems' => $cartItems]),
        ]);
    }

    /**
     * What a cashier's search box finds: the goods of the shop whose till it is, drawn in that panel's own list.
     *
     * The last product read the two panels held a copy of each. Three differences, and the third was not one:
     *
     *   1. the filter -- `['added_by' => 'in_house']` at the admin's, `['added_by' => 'seller', 'seller_id' => ...]` at the
     *      vendor's, which is {@see TillProductScope::of()} exactly;
     *   2. the partial, which is per panel and stays so: the two are different markup, not one file in two places;
     *   3. the vendor copy also filtered `'status' => 1`, which `Product::scopeActive()` already does -- both copies passed
     *      `scope: 'active'`, so that filter narrowed nothing. `Pos\TheTwoTillsSearchTheirOwnShelfAlikeTest` measures an
     *      unpublished product missing from BOTH panels' results, which is the redundancy rather than a claim about it.
     *
     * The vendor copy eager-loaded `clearanceSale` with its `active()` scope as well. Neither panel's `_search-product`
     * prints a price, a discount or a clearance sale, so that relation answered nothing and is not carried here; the quick
     * view's own clearance load IS read by its partial and stays.
     *
     * @throws Throwable
     */
    public function searchTheShelf(Request $request, LedgerActor $panel): JsonResponse
    {
        $products = $this->productRepo->getListWithScope(
            scope: 'active',
            filters: TillProductScope::of(panel: $panel) + ['keywords' => $request['name'], 'search_from' => 'pos'],
            dataLimit: 'all',
        );

        $found = [
            'count' => $products->count(),
            'result' => view(TillViews::of(panel: $panel, view: 'pos.partials._search-product'), ['products' => $products])->render(),
        ];

        return response()->json(
            $products->count() > 0 ? $found + ['id' => $products[0]->id] : $found,
        );
    }

    /**
     * What a line's product is read with: its digital variants and whatever clearance sale is running on it.
     *
     * @return array<int|string, mixed>
     */
    private function theLinesRelations(): array
    {
        return ['digitalVariation'] + $this->theClearanceRelation();
    }

    /**
     * A quantity change needs the clearance sale alone: the line and its variant are already on the counter.
     *
     * @return array<string, callable>
     */
    private function theClearanceRelation(): array
    {
        return ['clearanceSale' => function ($query) {
            return $query->active();
        }];
    }

    /** A product this panel's till may sell, or null. The scope is {@see TillProductScope}'s, and it is the whole of the difference. */
    private function productOnTheShelf(mixed $id, LedgerActor $panel, array $relations): mixed
    {
        return $this->productRepo->getFirstWhere(
            params: ['id' => $id] + TillProductScope::whereOf(panel: $panel),
            relations: $relations,
        );
    }

    /**
     * The carts a cashier has put aside, as the panel's own screen draws them.
     *
     * Written twice before this, differing in nothing but the order of three statements and the partial's namespace -- the
     * admin copy named `'admin-views.pos.partials._view-hold-orders'` and the vendor copy `POSOrder::HOLD_ORDERS[VIEW]`,
     * which is the same file under `vendor-views`. The filter is the cashier's own search box: a case-insensitive
     * `str_contains` over each held cart's customer name. The partial draws only the carts marked
     * `customerOnHold`, so the cart at the counter is never among them.
     *
     * @throws Throwable
     */
    public function heldCartsPanel(Request $request, LedgerActor $panel): JsonResponse
    {
        $cartItems = $this->heldCarts(panel: $panel);
        $totalHoldOrders = $this->POSService->getTotalHoldOrders();

        if (!empty($request['customer'])) {
            $cartItems = $this->onlyTheCartsOf(name: $request['customer'], cartItems: $cartItems);
        }

        return response()->json([
            'flag' => 'inactive',
            'totalHoldOrders' => $totalHoldOrders,
            'view' => $this->heldCartsPartial(panel: $panel, cartItems: $cartItems, totalHoldOrders: $totalHoldOrders),
        ]);
    }

    /**
     * One cart put aside, dropped, with the carts that are left drawn again.
     *
     * The other twin of the pair: `session()->remove($request['cart_id'])` and the same partial, written out once for each
     * panel. Only the named cart leaves the session -- the counter's own cart and the other held ones stay.
     *
     * @throws Throwable
     */
    public function cancelHeldCart(Request $request, LedgerActor $panel): JsonResponse
    {
        session()->remove($request['cart_id']);

        return response()->json([
            'message' => $request['cart_id'] . ' ' . translate('order_is_cancel'),
            'status' => 'success',
            'view' => $this->heldCartsPartial(
                panel: $panel,
                cartItems: $this->heldCarts(panel: $panel),
                totalHoldOrders: $this->POSService->getTotalHoldOrders(),
            ),
        ]);
    }

    /**
     * Every cart the session is holding, priced by the one counter reader.
     *
     * @return array<string, mixed>
     */
    private function heldCarts(LedgerActor $panel): array
    {
        return $this->tillCounter->heldCarts(cartNames: $this->POSService->getCartNames(), panel: $panel);
    }

    /**
     * The held carts whose customer is the one the cashier searched for.
     *
     * @param array<string, mixed> $cartItems
     * @return array<string, mixed>
     */
    private function onlyTheCartsOf(string $name, array $cartItems): array
    {
        $searchValue = strtolower($name);

        return collect($cartItems)
            ->filter(fn (array $cart): bool => str_contains(strtolower($cart['customerName']), $searchValue))
            ->all();
    }

    /**
     * The panel's own hold-carts partial, rendered.
     *
     * @param array<string, mixed> $cartItems
     * @throws Throwable
     */
    private function heldCartsPartial(LedgerActor $panel, array $cartItems, int $totalHoldOrders): string
    {
        return view(TillViews::of(panel: $panel, view: 'pos.partials._view-hold-orders'), [
            'cartItems' => $cartItems,
            'totalHoldOrders' => $totalHoldOrders,
        ])->render();
    }

    /** What a till answers for a product it may not sell, or that is not there: the vendor copies' refusal, now both panels'. */
    private function productNotFound(): JsonResponse
    {
        return response()->json(['message' => translate('product_not_found')], 404);
    }

    /** What is on the counter, from the one counter reader. */
    private function counter(string $cartId, LedgerActor $panel): array
    {
        return $this->tillCounter->cart(cartName: $cartId, panel: $panel);
    }

    /** The store of the goods on the counter, read as the sale itself reads it, or null when they name none or several. */
    private function storeOfTheGoods(mixed $cart, LedgerActor $panel): ?string
    {
        $ids = collect($cart)->filter(static fn (mixed $line): bool => is_array($line))->pluck('id')->unique()->values()->all();

        return StorefrontCatalog::soleMarketOf(products: $this->productRepo->getListWithScope(
            filters: TillProductScope::of(panel: $panel),
            whereIn: ['id' => $ids],
            dataLimit: 'all',
        ));
    }

    /** Whose counter it is, from the one customer reader. */
    private function whoseCounterThisIs(LedgerActor $panel): array
    {
        $shop = $this->tillCustomers->shopOf(panel: $panel);

        return $this->cartService->customerAtTheCounter(
            customerById: fn (string $customerId): mixed => $this->tillCustomers->withId(customerId: $customerId, sellerId: $shop),
        );
    }

    /**
     * The panel's own cart partial, rendered.
     *
     * @param array<string, mixed> $data
     * @throws Throwable
     */
    private function cartPartial(LedgerActor $panel, array $data): string
    {
        return view(TillViews::of(panel: $panel, view: 'pos.partials._cart'), $data)->render();
    }
}

<?php

namespace App\Services\Pos;

use App\Contracts\Repositories\ColorRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\SessionKey;
use App\Services\CartService;
use App\Services\POSService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\JsonResponse;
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
 */
final class TillCart
{
    public function __construct(
        private readonly ProductRepositoryInterface  $productRepo,
        private readonly ColorRepositoryInterface    $colorRepo,
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly CartService                 $cartService,
        private readonly POSService                  $POSService,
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
        $cartId = session(SessionKey::CURRENT_USER);
        $product = $this->productRepo->getFirstWhere(
            params: ['id' => $request['id']] + TillProductScope::whereOf(panel: $panel),
            relations: ['digitalVariation', 'clearanceSale' => function ($query) {
                return $query->active();
            }],
        );
        if (!$product) {
            return response()->json(['message' => translate('product_not_found')], 404);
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

                    if ($request['quantity'] <= 0 || $request['quantity_in_cart'] <= 0) {
                        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
                        return response()->json([
                            'data' => 'custom-error',
                            'title' => translate('Invalid_quantity'),
                            'text' => translate('Please_provide_a_valid_quantity'),
                            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
                        ]);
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
                    $summaryData = array_merge($this->POSService->getSummaryData(), $this->whoseCounterThisIs());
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
     * @throws Throwable
     */
    public function applyExtraDiscount(Request $request, LedgerActor $panel): JsonResponse
    {
        $cartId = session(SessionKey::CURRENT_USER);
        if ($request['type'] == 'percent' && ($request['discount'] < 0 || $request['discount'] > 100)) {
            $cartItems = $this->counter(cartId: $cartId, panel: $panel);
            $text = $request['discount'] > 0 ? 'Extra_discount_can_not_be_less_than_0_percent' :
                'Extra_discount_can_not_be_more_than_100_percent';
            ToastMagic::error(translate($text));
            return response()->json([
                'extraDiscount' => "amount_low",
                'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
            ]);
        }
        $cart = session($cartId, collect());
        if ($cart) {
            $totalProductPrice = 0;
            $productDiscount = 0;
            $couponDiscount = $cart['coupon_discount'] ?? 0;

            foreach ($cart as $item) {
                if (is_array($item)) {
                    $totalProductPrice += $item['price'] * $item['quantity'];
                    $productDiscount += $item['discount'] * $item['quantity'];
                }
            }
            if ($request['type'] == 'percent') {
                $extraDiscount = (($totalProductPrice - $productDiscount - $couponDiscount) / 100) * $request['discount'];
            } else {
                $extraDiscount = currencyConverter(amount: $request['discount']);
            }

            $total = $totalProductPrice - $productDiscount - $couponDiscount - $extraDiscount;
            if ($total < 0) {
                $cartItems = $this->counter(cartId: $cartId, panel: $panel);
                return response()->json([
                    'extraDiscount' => "amount_low",
                    'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
                ]);
            }

            $cart['ext_discount'] = $request['type'] == 'percent' ? $request['discount'] : currencyConverter(amount: $request['discount']);
            $cart['ext_discount_type'] = $request['type'];
            session()->put($cartId, $cart);
            $cartItems = $this->counter(cartId: $cartId, panel: $panel);
            return response()->json([
                'extraDiscountAmount' => $extraDiscount ?? 0,
                'extraDiscount' => "success",
                'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
            ]);
        }

        $cartItems = $this->counter(cartId: $cartId, panel: $panel);
        return response()->json([
            'extraDiscount' => "empty",
            'cart' => "empty",
            'view' => $this->cartPartial(panel: $panel, data: compact('cartId', 'cartItems')),
        ]);
    }

    /** What is on the counter, from the one counter reader. */
    private function counter(string $cartId, LedgerActor $panel): array
    {
        return $this->tillCounter->cart(cartName: $cartId, panel: $panel);
    }

    /** Whose counter it is, from the one customer reader. */
    private function whoseCounterThisIs(): array
    {
        return $this->cartService->customerAtTheCounter(
            customerById: fn (string $customerId): mixed => $this->customerRepo->getFirstWhere(params: ['id' => $customerId]),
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

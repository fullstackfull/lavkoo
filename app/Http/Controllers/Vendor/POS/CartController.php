<?php

namespace App\Http\Controllers\Vendor\POS;

use App\Contracts\Repositories\ColorRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\SessionKey;
use App\Enums\ViewPaths\Vendor\POS;
use App\Http\Controllers\BaseController;
use App\Services\CartService;
use App\Services\POSService;
use App\Services\Pos\TillCart;
use App\Services\Pos\TillCounter;
use App\Traits\CalculatorTrait;
use App\Traits\CustomerTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Throwable;

class CartController extends BaseController
{
    use CalculatorTrait;
    use CustomerTrait;

    public function __construct(
        private readonly ProductRepositoryInterface  $productRepo,
        private readonly ColorRepositoryInterface    $colorRepo,
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly CartService                 $cartService,
        private readonly POSService                  $POSService,
        private readonly TillCounter                 $tillCounter,
        private readonly TillCart                    $tillCart,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        // TODO: Implement index() method.
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function getVariantPrice(Request $request): JsonResponse
    {
        $product = $this->sellerProduct(productId: $request['id'], relations: ['digitalVariation', 'clearanceSale' => function ($query) {
            return $query->active();
        }]);
        if (!$product) {
            return $this->productNotFound();
        }
        $colorName = $this->colorRepo->getFirstWhere(['code' => $request['color']])->name ?? null;
        $data = $this->cartService->getVariantData(
            request: $request, product: $product, colorName: $colorName
        );
        return response()->json($data);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function updateQuantity(Request $request): JsonResponse
    {
        $cartId = session(SessionKey::CURRENT_USER);
        if ($request['quantity'] > 0) {
            $product = $this->sellerProduct(productId: $request['key'], relations: ['clearanceSale' => function ($query) {
                return $query->active();
            }]);
            if (!$product) {
                return $this->productNotFound();
            }
            $quantity = $this->cartService->getQuantityAndUpdateTime(request: $request, product: $product);
            $cartItems = $this->getCartData(cartName: $cartId);
            if ($product['product_type'] == 'physical' && $quantity < 0) {
                return response()->json([
                    'qty' => $quantity,
                    'productCounts' => $this->cartService->getProductCounts(),
                    'productType' => $product['product_type'],
                    'view' => view('vendor-views.pos.partials._cart', compact('cartId', 'cartItems'))->render()
                ]);
            } else {
                return response()->json([
                    'quantityUpdate' => 1,
                    'productCounts' => $this->cartService->getProductCounts(),
                    'view' => view('vendor-views.pos.partials._cart', compact('cartId', 'cartItems'))->render()
                ]);
            }
        } else {
            $cartItems = $this->getCartData(cartName: $cartId);
            return response()->json([
                'upQty' => 'zeroNegative',
                'view' => view('vendor-views.pos.partials._cart', compact('cartId', 'cartItems'))->render()
            ]);
        }
    }

    /**
     * One line onto the cart, by the one writer both tills share.
     *
     * @throws Throwable
     */
    public function addToCart(Request $request): JsonResponse
    {
        return $this->tillCart->addLine(request: $request, panel: LedgerActor::Seller);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function removeCart(Request $request): JsonResponse
    {
        $cartId = session(SessionKey::CURRENT_USER);
        $cart = session($cartId);
        $cartKeeper = [];
        if (session()->has($cartId) && count($cart) > 0) {
            foreach ($cart as $cartItem) {
                if (is_array($cartItem)) {
                    if ($cartItem['id'] != $request['id']) {
                        $cartKeeper[] = $cartItem;
                    } else {
                        if ($cartItem['variant'] != $request['variant']) {
                            $cartKeeper[] = $cartItem;
                        }
                    }
                }
            }
        }
        session()->put($cartId, $cartKeeper);
        $cartItems = $this->getCartData(cartName: $cartId);
        return response()->json([
            'view' => view('vendor-views.pos.partials._cart', compact('cartId', 'cartItems'))->render(),
            'productCounts' => $this->cartService->getProductCounts(),
        ]);
    }

    /**
     * @return RedirectResponse
     */
    public function clearSessionCartIds(): RedirectResponse
    {
        session()->forget(SessionKey::CART_NAME);
        session()->forget(session(SessionKey::CURRENT_USER));
        session()->forget(SessionKey::CURRENT_USER);
        return redirect()->route(POS::INDEX[ROUTE]);
    }

    /**
     * @return JsonResponse
     */
    public function getCartIds(): JsonResponse
    {
        $cartName = $this->cartService->ensureCartSession();
        $this->cartService->getCartKeeper();
        $getCurrentCustomerData = $this->getCustomerDataFromSessionForPOS();
        $summaryData = array_merge($this->POSService->getSummaryData(), $getCurrentCustomerData);
        $cartItems = $this->getCartData(cartName: $cartName);
        return response()->json([
            'view' => view('vendor-views.pos.partials._cart', compact('summaryData', 'cartItems'))->render(),
        ]);
    }


    public function emptyCart(): JsonResponse
    {
        $cartId = session(SessionKey::CURRENT_USER);
        session()->forget($cartId);
        $this->cartService->getNewCartSession(cartId: $cartId);
        $getCurrentCustomerData = $this->getCustomerDataFromSessionForPOS();
        $summaryData = array_merge($this->POSService->getSummaryData(), $getCurrentCustomerData);
        $cartItems = $this->getCartData(cartName: $cartId);
        return response()->json([
            'view' => view('vendor-views.pos.partials._cart', compact('summaryData', 'cartItems'))->render(),
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function changeCart(Request $request): RedirectResponse
    {
        $this->cartService->customerOnHoldStatus(status: true);
        session()->put(SessionKey::CURRENT_USER, $request['cart_id']);
        $this->cartService->customerOnHoldStatus(status: false);
        ToastMagic::success($request['cart_id'] . ' ' . translate('order_is_now_resumed'));
        return redirect()->route(POS::INDEX[ROUTE]);
    }

    /**
     * @return RedirectResponse
     * @throws \Exception
     */
    public function addNewCartId(): RedirectResponse
    {
        // `session(SessionKey::CURRENT_USER)` is unset until the first POS cart exists, and
        // `session(null)` returns the SessionManager rather than null — so `count($cart)` fataled
        // and a new cart tab could never be opened. No current cart simply means an empty cart.
        $currentCart = session(SessionKey::CURRENT_USER);
        $cart = $currentCart ? session($currentCart) : null;

        $cartItems = collect(is_array($cart) ? $cart : [])->filter(function ($cartItem) {
            return is_array($cartItem);
        });

        if (!is_array($cart) || $cartItems->count() <= 0) {
            ToastMagic::error(translate('Cart_is_empty'));
        } else {
            if (count($cart) > 0) {
                ToastMagic::success(translate('this_order_is_now_on_hold'));
            }
            $this->cartService->customerOnHoldStatus(status: true);
            $this->cartService->getNewCartId();
        }
        return redirect()->route(POS::INDEX[ROUTE]);
    }

    /**
     * The one reader, in `CartService`. Four copies in two variants, each crashing where the other was safe; see
     * `CartService::customerAtTheCounter`.
     */
    protected function getCustomerDataFromSessionForPOS(): array
    {
        return $this->cartService->customerAtTheCounter(
            customerById: fn (string $customerId): mixed => $this->customerRepo->getFirstWhere(params: ['id' => $customerId]),
        );
    }

    /** Everything a screen of this till reads, from the one counter reader: whose cart it is, and what the goods on it come to. */
    protected function getCartData(string $cartName): array
    {
        return $this->tillCounter->cart(cartName: $cartName, panel: LedgerActor::Seller);
    }

    /** The vendor panel's point of sale sells the signed-in seller's own products: another seller's and the in-house shop's are not found. */
    private function sellerProduct(mixed $productId, array $relations): ?Model
    {
        return $this->productRepo->getFirstWhere(params: ['id' => $productId, 'added_by' => 'seller', 'user_id' => auth('seller')->id()], relations: $relations);
    }

    private function productNotFound(): JsonResponse
    {
        return response()->json(['message' => translate('product_not_found')], 404);
    }
}

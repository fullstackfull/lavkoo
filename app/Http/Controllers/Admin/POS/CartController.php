<?php

namespace App\Http\Controllers\Admin\POS;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\SessionKey;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\CartService;
use App\Services\Pos\TillCart;
use App\Services\Pos\TillCounter;
use App\Traits\CalculatorTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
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

    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly CartService                 $cartService,
        private readonly TillCounter                 $tillCounter,
        private readonly TillCart                    $tillCart,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        // TODO: Implement index() method.
    }

    /** @throws Throwable */
    public function getVariantPrice(Request $request): JsonResponse
    {
        return $this->tillCart->variantPrice(request: $request, panel: LedgerActor::Admin);
    }

    /** @throws Throwable */
    public function updateQuantity(Request $request): JsonResponse
    {
        return $this->tillCart->updateLineQuantity(request: $request, panel: LedgerActor::Admin);
    }

    /**
     * One line onto the cart, by the one writer both tills share.
     *
     * @throws Throwable
     */
    public function addToCart(Request $request): JsonResponse
    {
        return $this->tillCart->addLine(request: $request, panel: LedgerActor::Admin);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Throwable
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
            'view' => view('admin-views.pos.partials._cart', compact('cartId', 'cartItems'))->render(),
            'productCounts' => $this->cartService->getProductCounts(),
        ]);
    }

    /**
     * @return RedirectResponse
     */
    public function clearSessionCartIds(): RedirectResponse
    {
        $cartId = session(SessionKey::CURRENT_USER);
        $cart = session()->get($cartId, []);
        if (empty($cart)) {
            ToastMagic::warning(translate('Cart is already empty'));
            return redirect()->route('admin.pos.index');
        }
        session()->forget(SessionKey::CART_NAME);
        session()->forget(session(SessionKey::CURRENT_USER));
        session()->forget(SessionKey::CURRENT_USER);
        ToastMagic::success(translate('Cart_has_been_cleared'));
        return redirect()->route('admin.pos.index');
    }

    /** @throws Throwable */
    public function getCartIds(): JsonResponse
    {
        return $this->tillCart->counterTabs(panel: LedgerActor::Admin);
    }

    /** @throws Throwable */
    public function emptyCart(): JsonResponse
    {
        return $this->tillCart->emptyCounter(panel: LedgerActor::Admin);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     * @throws \Exception
     */
    public function changeCart(Request $request): RedirectResponse
    {
        $this->cartService->customerOnHoldStatus(status: true);
        session()->put(SessionKey::CURRENT_USER, $request['cart_id']);
        $this->cartService->customerOnHoldStatus(status: false);
        ToastMagic::success($request['cart_id'] . ' ' . translate('order_is_now_resumed'));
        return redirect()->route('admin.pos.index');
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
        return redirect()->route('admin.pos.index');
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
        return $this->tillCounter->cart(cartName: $cartName, panel: LedgerActor::Admin);
    }

}

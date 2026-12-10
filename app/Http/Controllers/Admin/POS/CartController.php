<?php

namespace App\Http\Controllers\Admin\POS;

use App\Enums\LedgerActor;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\Pos\TillCart;
use App\Services\Pos\TillCounter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

class CartController extends BaseController
{
    public function __construct(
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
     * One line off the counter, by the one writer both tills share.
     *
     * @throws Throwable
     */
    public function removeCart(Request $request): JsonResponse
    {
        return $this->tillCart->removeLine(request: $request, panel: LedgerActor::Admin);
    }

    /** The counter cleared, by the one writer both tills share: its tabs forgotten and the cashier told. */
    public function clearSessionCartIds(): RedirectResponse
    {
        return $this->tillCart->clearTheCounter(panel: LedgerActor::Admin);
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

    /** A tab the cashier put aside, resumed, by the one writer both tills share. */
    public function changeCart(Request $request): RedirectResponse
    {
        return $this->tillCart->resumeTab(request: $request, panel: LedgerActor::Admin);
    }

    /** A new tab beside the one that is open, by the one writer both tills share. */
    public function addNewCartId(): RedirectResponse
    {
        return $this->tillCart->openANewTab(panel: LedgerActor::Admin);
    }

    /** Everything a screen of this till reads, from the one counter reader: whose cart it is, and what the goods on it come to. */
    protected function getCartData(string $cartName): array
    {
        return $this->tillCounter->cart(cartName: $cartName, panel: LedgerActor::Admin);
    }

}

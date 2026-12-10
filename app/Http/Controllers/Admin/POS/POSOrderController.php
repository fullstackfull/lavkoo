<?php

namespace App\Http\Controllers\Admin\POS;

use App\Enums\LedgerActor;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\Pos\TillCart;
use App\Services\Pos\TillSaleWriter;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

class POSOrderController extends BaseController
{

    public function __construct(
        private readonly TillSaleWriter                             $tillSaleWriter,
        private readonly TillCart                                   $tillCart,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * The receipt screen of one counter sale, which this panel already has, in one place.
     *
     * `admin-views.pos.order.order-details` has exactly one owner that can fill it:
     * {@see \App\Http\Controllers\Admin\Order\OrderController::getView}, at `admin/orders/details/{id}`, which composes the
     * twenty variables the screen reads -- `previousOrder`, `nextOrder` and `totalDelivered` among them -- and refuses an order
     * that is not there with `Order_not_found`. This method held a second, half-filled copy: it passed `order` and nothing else,
     * so the view raised `Undefined variable $previousOrder` the moment it was reached.
     *
     * It was never reached. The body was the vendor's copied whole, gate and all: it read `auth('seller')->id()`, looked a VENDOR
     * up by it and refused when `$vendor['pos_status'] == 0`. On the admin panel that id is null, no vendor row matches, and
     * `null == 0` holds -- so every reader was warned `access_denied!!` and redirected, measured as a 302 to `/`. The admin till
     * asks no such question anywhere else ({@see POSController::index} has no seller gate), and nothing in the views or the
     * panel's JavaScript posts to this route.
     *
     * So the route forwards to the screen's owner instead of keeping a copy that cannot be drawn. A reader whose employee role
     * carries `pos` but not `orders` is refused there by `module:orders`, which is the panel's own permission system answering
     * and not this method's question; `generate-invoice` is the route that chose to widen its own module list for the till.
     *
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     * @throws Exception
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        return redirect()->route('admin.orders.details', [$type]);
    }

    /**
     * The counter sale, written once for both panels by {@see TillSaleWriter}. This panel's role is the whole of what it passes: the
     * guard the cashier is signed in under, which is the ledger actor of a wallet debit, the product scope of the sale's reads and what
     * the order records as the shop it belongs to.
     */
    public function placeOrder(Request $request): JsonResponse
    {
        return $this->tillSaleWriter->place(request: $request, panel: LedgerActor::Admin);
    }

    /**
     * One cart put aside, dropped. Written once for both panels by {@see TillCart::cancelHeldCart()}: this panel's role is
     * the ledger actor, which chooses the Blade tree the carts that are left are drawn from.
     *
     * @throws Throwable
     */
    public function cancelOrder(Request $request): JsonResponse
    {
        return $this->tillCart->cancelHeldCart(request: $request, panel: LedgerActor::Admin);
    }

    /**
     * The carts a cashier has put aside, with the cashier's own search over them. Written once for both panels by
     * {@see TillCart::heldCartsPanel()}.
     *
     * @throws Throwable
     */
    public function getAllHoldOrdersView(Request $request): JsonResponse
    {
        return $this->tillCart->heldCartsPanel(request: $request, panel: LedgerActor::Admin);
    }


}
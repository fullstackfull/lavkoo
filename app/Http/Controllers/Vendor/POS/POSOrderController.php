<?php

namespace App\Http\Controllers\Vendor\POS;

use App\Enums\LedgerActor;
use App\Enums\ViewPaths\Vendor\POSOrder;
use App\Http\Controllers\BaseController;
use App\Services\POSService;
use App\Services\Pos\TillCounter;
use App\Services\Pos\TillSaleWriter;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class POSOrderController extends BaseController
{


    public function __construct(
        private readonly POSService                                 $POSService,
        private readonly TillSaleWriter                             $tillSaleWriter,
        private readonly TillCounter                                $tillCounter,
    )
    {
    }

    /**
     * The receipt screen of one counter sale, which this panel already has, in one place.
     *
     * `vendor-views.pos.order.order-details` has one owner that can fill it:
     * {@see \App\Http\Controllers\Vendor\Order\OrderController::getView}, at `vendor/orders/details/{id}`, which asks whose
     * order it is (`['id' => $id, 'seller_id' => $vendorId, 'seller_is' => 'seller']`), refuses what is not this seller's with
     * `Order_not_found`, and composes the nine variables the screen reads.
     *
     * What stood here was a `getOrderDetails()` that no route and no caller reached -- the vendor POS group registers
     * `placeOrder`, `cancelOrder` and `view-hold-orders` and no fourth action -- and that could not have drawn the screen if it
     * had been reached: it named `POSOrder::ORDER_DETAILS[VIEW]`, and {@see POSOrder} declares `ORDER_PLACE`, `CANCEL_ORDER` and
     * `HOLD_ORDERS` only, so the line was an undefined constant. It also read the order by id ALONE, where the live screen asks
     * whose it is, which is the one thing a vendor screen must not get wrong.
     *
     * `index()` is declared because {@see \App\Contracts\ControllerInterface} requires it of every controller, and it forwards
     * to the screen's owner rather than keeping a copy.
     *
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     * @throws Exception
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        return redirect()->route('vendor.orders.details', [$type]);
    }

    /**
     * The counter sale, written once for both panels by {@see TillSaleWriter}. This panel's role is the whole of what it passes: the
     * guard the cashier is signed in under, which is the ledger actor of a wallet debit, the product scope of the sale's reads and what
     * the order records as the shop it belongs to.
     */
    public function placeOrder(Request $request): JsonResponse
    {
        return $this->tillSaleWriter->place(request: $request, panel: LedgerActor::Seller);
    }

    public function cancelOrder(Request $request): JsonResponse
    {
        session()->remove($request['cart_id']);
        $totalHoldOrders = $this->POSService->getTotalHoldOrders();
        $cartNames = $this->POSService->getCartNames();
        $cartItems = $this->getHoldOrderCalculationData(cartNames: $cartNames);
        return response()->json([
            'message' => $request['cart_id'] . ' ' . translate('order_is_cancel'),
            'status' => 'success',
            'view' => view(POSOrder::CANCEL_ORDER[VIEW], compact('cartItems', 'totalHoldOrders'))->render(),
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws \Throwable
     */
    public function getAllHoldOrdersView(Request $request): JsonResponse
    {
        $cartNames = $this->POSService->getCartNames();
        $cartItems = $this->getHoldOrderCalculationData(cartNames: $cartNames);
        $totalHoldOrders = $this->POSService->getTotalHoldOrders();
        if (!empty($request['customer'])) {
            $searchValue = strtolower($request['customer']);
            $filteredItems = collect($cartItems)->filter(function ($item) use ($searchValue) {
                return str_contains(strtolower($item['customerName']), $searchValue) !== false;
            });
            $cartItems = $filteredItems->all();
        }
        return response()->json([
            'flag' => 'inactive',
            'totalHoldOrders' => $totalHoldOrders,
            'view' => view(POSOrder::HOLD_ORDERS[VIEW], compact('totalHoldOrders', 'cartItems'))->render(),
        ]);
    }

    /** The carts this till has put aside, each priced by the one counter reader. */
    protected function getHoldOrderCalculationData(array $cartNames): array
    {
        return $this->tillCounter->heldCarts(cartNames: $cartNames, panel: LedgerActor::Seller);
    }

}

<?php

namespace App\Http\Controllers\Vendor\POS;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\ViewPaths\Vendor\POSOrder;
use App\Http\Controllers\BaseController;
use App\Services\CartService;
use App\Services\POSService;
use App\Services\Pos\TillSaleWriter;
use Devrabiul\ToastMagic\Facades\ToastMagic;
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
        private readonly ProductRepositoryInterface                 $productRepo,
        private readonly CustomerRepositoryInterface                $customerRepo,
        private readonly OrderRepositoryInterface                   $orderRepo,
        private readonly VendorRepositoryInterface                  $vendorRepo,
        private readonly POSService                                 $POSService,
        private readonly TillSaleWriter                             $tillSaleWriter,
        private readonly CartService                                $cartService,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     * @throws Exception
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        return $this->getOrderDetails(id: $type);
    }

    /**
     * @param string $id
     * @return View|RedirectResponse
     * @throws Exception
     */
    public function getOrderDetails(string $id): View|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $getPOSStatus = getWebConfig('seller_pos');
        if ($vendor['pos_status'] == 0 || $getPOSStatus == 0) {
            ToastMagic::warning(translate('access_denied!!'));
            return redirect()->back();
        }
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id], relations: ['details', 'shipping', 'seller']);
        return view(POSOrder::ORDER_DETAILS[VIEW], compact('order'));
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

    /**
     * @param array $cartNames
     * @return array
     */
    protected function getHoldOrderCalculationData(array $cartNames): array
    {
        $CustomerCartData = [];
        foreach ($cartNames as $cartId) {
            $CustomerData = $this->getCustomerCartData(cartName: $cartId);
            $CartItemData = $this->calculateCartItemsData(cartName: $cartId, customerCartData: $CustomerData);
            $CustomerCartData[$cartId] = array_merge($CustomerData[$cartId], $CartItemData);
        }
        return $CustomerCartData;
    }

    protected function getCustomerCartData(string $cartName): array
    {
        return $this->cartService->customerOfTheCart(
            cartName: $cartName,
            customerById: fn (mixed $customerId): mixed => $this->customerRepo->getFirstWhere(params: ['id' => $customerId]),
        );
    }

    /**
     * The one calculator, in `CartService`. All six point-of-sale controllers held their own copy of these 67 lines; the only thing that
     * ever differed between them is the fetch below, which is the role, so the role is all that is left here.
     */
    protected function calculateCartItemsData(string $cartName, array $customerCartData): array
    {
        return $this->cartService->calculateCartItemsData(
            cartName: $cartName,
            customerCartData: $customerCartData,
            productsOfTheseIds: fn (array $ids): mixed => $this->productRepo->getListWithScope(
                filters: ['added_by' => 'seller', 'seller_id' => auth('seller')->id()],
                whereIn: ['id' => $ids],
                relations: ['clearanceSale' => fn ($query) => $query->active()],
                dataLimit: 'all',
            ),
        );
    }

}

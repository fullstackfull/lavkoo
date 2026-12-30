<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Contracts\Repositories\AuthorRepositoryInterface;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\ColorRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DeliveryCountryCodeRepositoryInterface;
use App\Contracts\Repositories\DeliveryManTransactionRepositoryInterface;
use App\Contracts\Repositories\DeliveryManWalletRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\OrderDetailsRewardsRepositoryInterface;
use App\Contracts\Repositories\OrderEditHistoryRepositoryInterface;
use App\Contracts\Repositories\OrderExpectedDeliveryHistoryRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PublishingHouseRepositoryInterface;
use App\Contracts\Repositories\ShippingAddressRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Http\Controllers\Controller;
use App\Models\OrderEditHistory;
use App\Repositories\DeliveryManRepository;
use App\Repositories\OrderTransactionRepository;
use App\Repositories\WalletTransactionRepository;
use App\Services\CartService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\OrderEditService;
use App\Services\Payments\WhoConfirmsAPayment;
use App\Services\ProductService;
use App\Traits\OrderEditManager;
use App\Traits\SellerOwnedRecords;
use App\Utils\Convert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderEditController extends Controller
{
    use OrderEditManager, SellerOwnedRecords;

    public function __construct(
        private readonly AuthorRepositoryInterface                       $authorRepo,
        private readonly OrderRepositoryInterface                        $orderRepo,
        private readonly CustomerRepositoryInterface                     $customerRepo,
        private readonly ColorRepositoryInterface                        $colorRepo,
        private readonly VendorRepositoryInterface                       $vendorRepo,
        private readonly BusinessSettingRepositoryInterface              $businessSettingRepo,
        private readonly DeliveryCountryCodeRepositoryInterface          $deliveryCountryCodeRepo,
        private readonly DeliveryZipCodeRepositoryInterface              $deliveryZipCodeRepo,
        private readonly DeliveryManRepository                           $deliveryManRepo,
        private readonly ShippingAddressRepositoryInterface              $shippingAddressRepo,
        private readonly OrderExpectedDeliveryHistoryRepositoryInterface $orderExpectedDeliveryHistoryRepo,
        private readonly OrderDetailRepositoryInterface                  $orderDetailRepo,
        private readonly WalletTransactionRepository                     $walletTransactionRepo,
        private readonly DeliveryManWalletRepositoryInterface            $deliveryManWalletRepo,
        private readonly ProductRepositoryInterface                      $productRepo,
        private readonly CartService                                     $cartService,
        private readonly ProductService                                  $productService,
        private readonly OrderEditService                                $orderEditService,
        private readonly PublishingHouseRepositoryInterface              $publishingHouseRepo,
        private readonly DeliveryManTransactionRepositoryInterface       $deliveryManTransactionRepo,
        private readonly OrderStatusHistoryRepositoryInterface           $orderStatusHistoryRepo,
        private readonly OrderTransactionRepository                      $orderTransactionRepo,
        private readonly LoyaltyPointTransactionRepositoryInterface      $loyaltyPointTransactionRepo,
        private readonly OrderDetailsRewardsRepositoryInterface          $orderDetailsRewardsRepo,
        private readonly OrderEditHistoryRepositoryInterface             $orderEditHistoryRepo,
        private readonly SellerMarketScope                               $markets,
    )
    {
    }

    public function checkEditOrderValidation(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $order = $this->ownedOrder(request: $request, relations: [
            'details.productAllStatus', 'verificationImages', 'shipping', 'seller.shop', 'offlinePayments', 'deliveryMan'
        ]);
        if (!$order) {
            return $this->recordNotFound(code: 'order', message: 'order_not_found');
        }
        if (!$this->orderEditService->areRequestedProductsAllowedOnOrder(request: $request, order: $order)) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        $colors = $this->colorRepo->getListWhereIn(whereIn: ['code' => (collect($request['products'])?->pluck('color')?->toArray() ?? [])]);
        $orderCombination = $this->orderEditService->getFormatAPIProductsForEditOrder(request: $request, order: $order, colors: $colors);
        $editOrderSummary = $this->generateEditOrderSummary(request: $request, order: $order, editedOrder: ($orderCombination['product_list'] ?? []), data: [
            'edit_by' => 'seller',
            'edited_user_id' => $seller['id'],
            'edited_user_name' => $seller['f_name'] . ' ' . $seller['l_name'],
        ]);

        return response()->json($editOrderSummary);
    }

    public function submitEditOrder(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $order = $this->ownedOrder(request: $request, relations: [
            'details.productAllStatus', 'verificationImages', 'shipping', 'seller.shop', 'offlinePayments', 'deliveryMan'
        ]);
        if (!$order) {
            return $this->recordNotFound(code: 'order', message: 'order_not_found');
        }
        if (!$this->orderEditService->areRequestedProductsAllowedOnOrder(request: $request, order: $order)) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        $colors = $this->colorRepo->getListWhereIn(whereIn: ['code' => (collect($request['products'])?->pluck('color')?->toArray() ?? [])]);

        $orderCombination = $this->orderEditService->getFormatAPIProductsForEditOrder(request: $request, order: $order, colors: $colors);

        if ($orderCombination['status'] == 'success') {
            $result = $this->generateEditOrder(request: $request, order: $order, editedOrder: ($orderCombination['product_list'] ?? []), data: [
                'edit_by' => 'seller',
                'edited_user_id' => $seller['id'],
                'edited_user_name' => $seller['f_name'] . ' ' . $seller['l_name'],
                'order_request_from' => 'app'
            ]);

            return response()->json([
                'status' => $result['status'],
                'message' => $result['message'],
                'request' => $request->all(),
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => translate('Order_Edit_Failed'),
            'errors' => $orderCombination['errors'],
            'request' => $request->all(),
        ], 403);
    }

    public function assignOrderInCOD(Request $request): JsonResponse
    {
        $order = $this->ownedOrder(request: $request);
        if (!$order) {
            return $this->recordNotFound(code: 'order', message: 'order_not_found');
        }

        if (WhoConfirmsAPayment::aTransferOfTheBalanceWaits(order: $order)) {
            $message = translate(WhoConfirmsAPayment::ONLY_THE_ADMINISTRATION);

            return response()->json(['message' => $message, 'errors' => [['code' => 'order', 'message' => $message]]], 403);
        }

        OrderEditHistory::where('order_id', $order['id'])->latest()->update([
            'order_due_payment_method' => "cash_on_delivery"
        ]);
        return response()->json([
            'status' => 'success',
            'message' => translate('Switched_to_COD_successfully'),
        ]);
    }

    /** The order of this shop that the request names, inside the markets it was granted: outside them it is not found, as the order list has it. */
    private function ownedOrder(Request $request, array $relations = []): ?Model
    {
        if (!$this->markets->mayReadOrder(orderId: (int) $request['order_id'])) {
            return null;
        }

        return $this->orderRepo->getFirstWhere(
            params: ['id' => $request['order_id'], 'seller_id' => $request->seller['id'], 'seller_is' => 'seller'],
            relations: $relations,
        );
    }

}

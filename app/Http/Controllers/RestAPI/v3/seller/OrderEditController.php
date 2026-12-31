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
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Repositories\DeliveryManRepository;
use App\Repositories\OrderTransactionRepository;
use App\Repositories\WalletTransactionRepository;
use App\Services\CartService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\OrderEditService;
use App\Services\Orders\SettlingAnEditedOrder;
use App\Services\Orders\TheDifferenceIsNotSettled;
use App\Services\Payments\WhoConfirmsAPayment;
use App\Services\ProductService;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Traits\OrderEditManager;
use App\Traits\SellerOwnedRecords;
use App\Utils\Convert;
use App\Utils\Helpers;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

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
        private readonly SettlingAnEditedOrder                           $settling,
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
            $message = WhoConfirmsAPayment::waitForTheAdministration();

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

    /** What the last edit left over goes back to the customer, by the same service as in the panel. */
    public function returnAmountToCustomer(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), SettlingAnEditedOrder::RETURN_RULES);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        return $this->settled(
            request: $request,
            relations: ['latestEditHistory'],
            settle: fn (Order $order) => $this->settling->giveBack(order: $order, asked: $validator->validated(), seller: $request->seller),
            done: 'Amount_returned_successfully',
            failed: 'Failed_to_return_amount_',
        );
    }

    /** The shop received the cash of the order, or of what an edit added to it. */
    public function markDueAmountAsPaid(Request $request): JsonResponse
    {
        return $this->settled(
            request: $request,
            relations: ['latestEditHistory'],
            settle: fn (Order $order) => $this->settling->receive(order: $order, seller: $request->seller),
            done: 'Mark_as_paid_successfully',
            failed: 'something_went_wrong',
        );
    }

    /** @param Closure(Order): void $settle */
    private function settled(Request $request, array $relations, Closure $settle, string $done, string $failed): JsonResponse
    {
        $order = $this->ownedOrder(request: $request, relations: $relations);
        if (!$order) {
            return $this->recordNotFound(code: 'order', message: 'order_not_found');
        }

        try {
            $settle($order);
        } catch (TheDifferenceIsNotSettled|ThePaymentsCannotGiveThisBack $refusal) {
            return $this->refused(message: $refusal->getMessage(), status: 403);
        } catch (Throwable $exception) {
            report($exception);

            return $this->refused(message: translate($failed), status: 500);
        }

        return response()->json(['status' => 'success', 'message' => translate($done)]);
    }

    private function refused(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message, 'errors' => [['code' => 'order', 'message' => $message]]], $status);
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

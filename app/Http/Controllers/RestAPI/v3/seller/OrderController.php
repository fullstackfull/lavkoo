<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Enums\Address\AddressChannel;
use App\Enums\LedgerActor;
use App\Services\DigitalFileAddressService;
use App\Services\DigitalProductFileService;
use App\Services\OrderAddressUpdateService;
use App\Services\Fulfillment\SellerHeldShipments;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Referral\ReferralRewardService;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Events\OrderStatusEvent;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\Referral\WhatAReferralRewardPays;
use App\Services\SellerInvoiceService;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\OrderStorefront;
use App\Http\Requests\API\v3\DigitalProductFileUploadAfterSell;
use App\Models\BusinessSetting;
use App\Models\DeliveryMan;
use App\Models\DeliveryZipCode;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderEditHistory;
use App\Models\ReferralCustomer;
use App\Traits\CommonTrait;
use App\Models\User;
use App\Traits\ProductTrait;
use App\Utils\BackEndHelper;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\Marketplace\SellerOrderBreakdownService;
use App\Services\Marketplace\SellerOrderTimelineService;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Loyalty\DeliveryEarnFacts;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhatPointsAreCountedFrom;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Services\DeliveryManWalletService;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\RefundClaims;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Payments\DeliveryMoneyFacts;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;


class OrderController extends Controller
{
    use CommonTrait;
    use ProductTrait;

    public function __construct(
        private DeliveryZipCode                   $delivery_zip_code,
        private Order                             $order,
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly OrderAddressUpdateService $addressUpdates,
        private readonly DigitalProductFileService $digitalFiles,
        private readonly DigitalFileAddressService $digitalFileAddresses,
        private readonly ReferralRewardService $referralRewards,
        private readonly OrderStorefront $orderStorefront,
        private readonly SellerMarketScope $sellerMarkets,
        private readonly CancellationRefund $cancellationRefund,
    )
    {
    }

    public function list(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $status = $request->status;

        $dateType = $request['date_type'];
        $paymentPaidStatus = json_decode($request['payment_status'] ?? '', true);
        $orderStatus = json_decode($request['order_current_status'] ?? '', true);

        $filters = [
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['start_date'],
            'to' => $request['end_date'],
            'delivery_man_id' => $request['delivery_man_id'],
            'customer_id' => $request['customer_id'],
            'seller_id' => $seller['id'],
            'seller_is' => 'seller',
            'whereIn_order_status' => $orderStatus,
        ];
        $orderAmountSettlement = json_decode($request['order_amount_settlement'] ?? '');

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }

        // The market this list is of: the one the request names in its body, and otherwise the one the seller app is working in
        // (A1-06). The app names its market in the `X-Storefront` header, which this filter never read, so a seller working in
        // Dubai was answered every market of their grant and the header they sent changed nothing. The working market has
        // already been checked against the grant by the `seller_market` middleware, and the grant below bounds it either way,
        // so naming a market can only narrow this list and never widen it.
        $storefront = $this->orderStorefront->requestedBy(request: $request) ?? $this->sellerMarkets->workingMarket();
        if ($storefront !== null) {
            $filters['storefront_country'] = $storefront;
        }

        // A seller granted markets never sees an order outside them, whatever the list asks for (K-09). The grant comes from the
        // rows the middleware resolved, never from the request, so the filter above can only narrow inside it.
        $grant = $this->sellerMarkets->boundGrant();
        if ($grant !== null) {
            $filters['storefront_grant'] = $grant;
        }

        $filterWhereIn = [];
        if (!empty($paymentPaidStatus)) {
            $filterWhereIn['payment_status'] = $paymentPaidStatus;
        }

        $orderTypes = json_decode($request['order_types'] ?? '', true);
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
        }

        $orders = $this->orderRepo->getListWhereIn(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('search_value') ?: null,
            filters: $filters,
            whereIn: $filterWhereIn,
            relations: ['customer', 'shipping', 'deliveryMan', 'orderDetails', 'offlinePayments'],
            dataLimit: $request['limit'],
            offset: $request['offset'],
            servedBySeller: (int) $seller['id'],
        );
        app(CustomersASellerMayServe::class)->leaveGuestsWithoutACustomer(orders: $orders, sellerId: (int) $seller['id']);

        $orders?->map(function ($data) {
            if (isset($data['offlinePayments'])) {
                $data['offlinePayments']->payment_info = $data->offlinePayments->payment_info;
            }

            $totalTaxAmount = 0;
            $totalProductPrice = 0;
            $totalProductDiscount = 0;
            if (isset($data['orderDetails']) && count($data['orderDetails']) > 0) {
                $totalTaxAmount = $data['orderDetails']->sum('tax');
                $totalProductPrice = $data['orderDetails']->sum('price');
                $totalProductDiscount = $data['orderDetails']->sum('discount');
            }
            $data['total_tax_amount'] = $totalTaxAmount;
            $data['total_product_price'] = $totalProductPrice;
            $data['total_product_discount'] = $totalProductDiscount;
            return $data;
        });

        $this->orderStorefront->label(orders: $orders->items());

        return response()->json([
            'total_size' => $orders->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'orders' => $orders->items()
        ], 200);
    }

    #[ApiDoc(
        summary: "The seller's own invoice for one of their orders",
        description: 'The same document the vendor panel prints, returned as an array of byte values '
            . 'for a client that saves the file itself. Scoped to the seller who is asking: an invoice '
            . "carries a customer's name, address and phone, so an order that is not theirs is not found.",
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function invoice(Request $request, $id, SellerInvoiceService $invoices): JsonResponse
    {
        $order = $this->sellerMarkets->mayReadOrder($id)
            ? $invoices->orderFor(orderId: $id, sellerId: $request->seller->id)
            : null;

        if (!$order) {
            return response()->json(['errors' => [
                ['code' => 'order', 'message' => translate('order_not_found')],
            ]], 404);
        }

        return response()->json($invoices->bytes($order, $request->seller->id), 200);
    }

    #[ApiDoc(
        summary: 'Why a shipment of this order has not left',
        description: 'The held shipments of one of the seller\'s own orders, oldest first, each with the '
            . 'reason it is held in the language the request asks for. A shipment can be held for '
            . "something the seller can act on — a product with no permission to reach the order's "
            . 'destination, a regulated product with no licence on file, an address no carrier serves — '
            . 'and until this existed nothing told them: the reason was written by the dispatcher and '
            . 'read only by the admin panel, so a seller watching an order that never moved could not '
            . 'find out why. The reason and nothing else: not the carrier, which is the platform\'s '
            . 'arrangement and not the seller\'s, and not the provider\'s own error text. An order that '
            . "is not this seller's answers 404, and an order with nothing held answers an empty list.",
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function shipmentHolds(Request $request, $id, SellerHeldShipments $holds): JsonResponse
    {
        $isTheirs = $this->sellerMarkets->mayReadOrder($id)
            && OrderDetail::ofSeller(sellerId: $request->seller->id)->where('order_id', $id)->exists();

        if (!$isTheirs) {
            // Either no such order, or one belonging to another seller. Both are the same answer from here.
            return response()->json(['errors' => [
                ['code' => 'order', 'message' => translate('order_not_found')],
            ]], 404);
        }

        return response()->json(['holds' => $holds->ofOrder($id)], 200);
    }

    #[ApiDoc(
        summary: 'What one order is worth, and how it got here',
        description: 'Two things the seller app has never been able to show. The money side: what the '
            . 'lines sold for, the commission that was actually charged with the rule that charged it, '
            . 'who bears shipping, what the seller receives, and when a pending earning becomes '
            . 'withdrawable. The history side: every recorded event on the order, oldest first, with '
            . 'who caused it — plus the processing deadline while the order still waits on the seller. '
            . 'Where an earning has not been recorded yet the answer says so rather than estimating a '
            . 'figure a seller would read as what they will be paid. An order that is not this '
            . "seller's answers 404.",
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function breakdown(
        Request $request,
        $id,
        SellerOrderBreakdownService $breakdowns,
        SellerOrderTimelineService $timelines,
    ): JsonResponse {
        $sellerId = $request->seller->id;
        $breakdown = $this->sellerMarkets->mayReadOrder($id)
            ? $breakdowns->breakdownFor(orderId: $id, sellerId: $sellerId)
            : null;

        if ($breakdown === null) {
            // Either no such order, or one belonging to another seller. Both are the same answer
            // from here.
            return response()->json(['errors' => [
                ['code' => 'order', 'message' => translate('order_not_found')],
            ]], 404);
        }

        $timeline = $timelines->timelineFor(orderId: $id, sellerId: $sellerId) ?? ['events' => [], 'sla' => null];

        return response()->json([
            'order_id' => (int) $id,
            'fees' => $breakdown,
            'timeline' => $timeline['events'],
            'sla' => $timeline['sla'],
        ], 200);
    }

    public function details(Request $request, $id): JsonResponse
    {
        $seller = $request->seller;
        $detailsList = $this->sellerMarkets->mayReadOrder($id)
            ? OrderDetail::ofSeller(sellerId: $seller['id'])->with(['order.offlinePayments', 'order.customer', 'order.deliveryMan', 'verificationImages', 'latestEditHistory', 'orderEditHistory' => function ($query) {
                return $query->orderBy('updated_at', 'desc');
            }])->where('order_id', $id)->get()
            : collect();

        if ($detailsList->isEmpty()) {
            // Either no such order, or one belonging to another seller. Both are the same answer
            // from here: this seller has no order by that id.
            return response()->json(['errors' => [
                ['code' => 'order', 'message' => translate('order_not_found')],
            ]], 404);
        }

        app(CustomersASellerMayServe::class)->leaveGuestsWithoutACustomer(orders: $detailsList->pluck('order'), sellerId: (int) $seller['id']);

        $productList = $this->getProductListWithAllDetails(ids: $detailsList->pluck('product_id')->toArray());

        $orderEditPaymentHistory = OrderEditHistory::where('order_id', $id)->orderBy('id', 'asc')->get();
        $filteredEditPaymentHistory = $orderEditPaymentHistory->filter(function ($item) {
            return $item->order_due_payment_status === 'paid'
                || $item->order_return_payment_status === 'returned';
        });

        $latestHistory = $orderEditPaymentHistory->sortByDesc('updated_at')->first();
        $unpaidDue = [];
        if ($latestHistory && $latestHistory->order_due_payment_status !== 'paid' && $latestHistory->order_due_amount > 0) {
            $unpaidDue[] = $latestHistory;
        }
        $paymentInfo = collect()->merge($filteredEditPaymentHistory)->merge($unpaidDue)->values();

        $firstDetails = $detailsList->first();
        // `null <= 0` is true in PHP, so a missing order used to pass this guard and then fatal on
        // the next line — an order that was deleted, or that belongs to another seller, answered a
        // 500 HTML page instead of a not-found.
        if ($firstDetails?->order && $firstDetails->init_order_amount <= 0) {
            $firstDetails->order->update(['init_order_amount' => $firstDetails->order['order_amount']]);
        }

        foreach ($detailsList as $detail) {
            $product = json_decode($detail['product_details'], true);

            if (!isset($product['digital_variation'])) {
                $product['digital_variation'] = [];
            }

            $product['thumbnail_full_url'] = $detail?->productAllStatus?->thumbnail_full_url;
            if (isset($product['product_type']) && $product['product_type'] == 'digital' && $product['digital_product_type'] == 'ready_product' && $product['digital_file_ready']) {
                $product['digital_file_ready_full_url'] = $this->digitalFileAddresses->readyFileAnswerOfLine(orderDetail: $detail);
            }
            $detail['product_details'] = Helpers::product_data_formatting_for_json_data($product);


            $detailsVariation = is_array($detail['variation']) ? $detail['variation'] : json_decode($detail['variation'] ?? '', true);
            $modifiedVariation = [];
            if (count($detailsVariation) > 0) {
                foreach ($detailsVariation as $variationKey => $variation) {
                    $modifiedVariation[] = [
                        'key' => $variationKey,
                        'value' => $variation,
                    ];
                }
            }

            $detail['variation'] = $modifiedVariation;
            $detail['modified_variation'] = $modifiedVariation;

            $activeProduct = $productList?->firstWhere('id', $detail['product_id']) ?? $product;
            $unitPrice = $activeProduct ? $activeProduct['unit_price'] : $detail['price'];
            $currentStock = max(0, $activeProduct['current_stock']);
            $variations = is_array($activeProduct['variation']) ? $activeProduct['variation'] : json_decode($activeProduct['variation'], true);
            $firstVariation = collect($variations)->first(function ($variation) use ($detail) {
                return $variation['type'] == $detail['variant'];
            });

            if ($detail['variant'] && $firstVariation) {
                $currentStock = $firstVariation['qty'] ?? 0;
                $unitPrice = $firstVariation['price'] ?? 0;
            }

            if ($detail && $detail['is_stock_decreased'] == 1) {
                $currentStock += $details['qty'] ?? 1;
            }

            $detail['current_stock'] = $currentStock;
            $detail['current_price'] = $unitPrice;
            $detail['edit_order_payment_histories'] = $paymentInfo;
        }

        $this->orderStorefront->label(orders: $detailsList->pluck('order'));

        return response()->json($detailsList, 200);
    }

    public function assign_delivery_man(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'delivery_man_id' => 'required',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        // Scope to the authenticated seller and to the markets the token was granted (K-09). The not-found answer is new: a
        // find that matched nothing used to reach the next line and die on a null, so a probe got a 500 rather than a 404.
        $seller = $request->seller;
        $order = $this->narrowOrdersOf($seller['id'])->with('deliveryMan')->find($request['order_id']);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('order_not_found')], 404);
        }
        if (!$this->sellerOwnsDeliveryMan(sellerId: $seller['id'], deliveryManId: $request['delivery_man_id'])) {
            return response()->json(['success' => 0, 'message' => translate('delivery_man_not_found')], 404);
        }

        if ($order['delivery_man_id'] != $request['delivery_man_id']) {
            $order->deliveryman_assigned_at = Carbon::now();
        }
        $order->delivery_man_id = $request['delivery_man_id'];
        $order->delivery_type = 'self_delivery';
        $order->delivery_service_name = null;
        $order->third_party_delivery_tracking_id = null;
        $order->save();
        OrderStatusEvent::dispatch('new_order_assigned_message', 'delivery_man', $order);
        return response()->json(['success' => 1, 'message' => translate('order_deliveryman_assigned_successfully')], 200);
    }

    private function sellerOwnsDeliveryMan(int|string $sellerId, mixed $deliveryManId): bool
    {
        return DeliveryMan::where(['id' => $deliveryManId, 'seller_id' => $sellerId])->exists();
    }

    public function amount_date_update(Request $request): JsonResponse
    {
        // The charge is money the platform will owe the courier: a number, never below zero, and this endpoint assigns the column whether or
        // not the field was posted, so it is required too. Nothing asked: `deliveryman_charge=-50` was recorded and the delivery then
        // DEBITED the courier by fifty with no ledger row naming it, and a request without the field wrote null into a NOT NULL column.
        $validator = Validator::make($request->all(), [
            'deliveryman_charge' => ['required', ...Order::DELIVERY_CHARGE_RULES],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;

        $deliveryManCharge = $request->deliveryman_charge;

        // Scope to the authenticated seller: this writes deliveryman_charge/expected_delivery_date, so an
        // unscoped find let one seller rewrite another seller's order. And to the granted markets (K-09).
        $order = $this->narrowOrdersOf($seller['id'])->with('deliveryMan')->find($request->order_id);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('order_not_found')], 404);
        }
        $db_expected_date = $order->expected_delivery_date;

        $order->deliveryman_charge = $deliveryManCharge;
        $order->expected_delivery_date = $request->expected_delivery_date;

        try {
            DB::beginTransaction();

            if (!empty($request->expected_delivery_date) && $db_expected_date != $request->expected_delivery_date) {
                CommonTrait::add_expected_delivery_date_history($request->order_id, $seller['id'], $request->expected_delivery_date, 'seller');
            }
            $order->save();

            DB::commit();
        } catch (\Exception $ex) {
            DB::rollback();
            return response()->json(['success' => 0, 'message' => translate('Update fail!')], 403);
        }

        if (!empty($request->expected_delivery_date) && $db_expected_date != $request->expected_delivery_date) {
            OrderStatusEvent::dispatch('expected_delivery_date', 'delivery_man', $order);
        }

        return response()->json(['success' => 0, 'message' => translate('updated_successfully')], 200);
    }

    /**
     *  Digital file upload after sell
     */
    public function digital_file_upload_after_sell(DigitalProductFileUploadAfterSell $request): JsonResponse
    {
        $seller = $request->seller;
        // Scope the order line to the seller so one seller cannot overwrite another's delivered digital file, and to the
        // granted markets (K-09): the market of a line is the market of its order.
        $order_details = $this->sellerMarkets->narrowByOrder(OrderDetail::ofSeller(sellerId: $seller['id']))
            ->find($request->order_id);
        if ($order_details) {
            $order_details->digital_file_after_sell = $this->digitalFiles->replace(oldName: $order_details->digital_file_after_sell, file: $request->file('digital_file_after_sell'));
            $order_details->save();
            return response()->json(['success' => 1, 'message' => translate('File_upload_successfully')], 200);
        } else {
            return response()->json(['success' => 0, 'message' => translate("File_upload_fail!")], 202);
        }
    }

    public function downloadDigitalFile(Request $request, $id): BinaryFileResponse|JsonResponse
    {
        return $this->digitalFiles->download(name: $this->digitalFiles->nameOfOrderLineOfSeller(sellerId: $request->seller['id'], id: $id))
            ?? response()->json(['errors' => [['code' => 'file', 'message' => translate('file_not_found')]]], 404);
    }

    /**
     * This seller's own orders, held to the markets the token was granted (K-09).
     *
     * Eight writers key off an order id. Seven of them found by seller alone, so a token granted one market was refused the
     * order on `orders/{id}` and then marked it paid, assigned it a courier, reassigned its delivery man and moved its status.
     * The bound is the order list's own bound, so none of them can reach an order the list will not show.
     */
    private function narrowOrdersOf(int|string $sellerId): Builder
    {
        return $this->sellerMarkets->narrowOrders(
            Order::where(['seller_id' => $sellerId, 'seller_is' => 'seller'])
        );
    }
    public function order_detail_status(Request $request): JsonResponse
    {
        // The posted status is one of the eight the column may hold. This endpoint asked nothing, so a word of a caller's own was stored
        // on the order and on its lines, and the lines' units were deducted again as if the parcel had gone back out.
        $validator = Validator::make($request->all(), [
            'order_status' => ['required', Rule::in(Order::ORDER_STATUSES)],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;
        // Scope to the seller: this mutates order/payment status with wallet/stock/settlement side-effects,
        // so an unscoped find let one seller force-deliver or cancel any vendor's order.
        // And to the markets the token was granted (K-09): forcing a status on an order of a market this account does not work
        // in is the same act as reading it, with side effects.
        $order = $this->sellerMarkets->narrowOrders(
            Order::with(['customer', 'seller.shop', 'deliveryMan', 'latestEditHistory'])
                ->where(['seller_id' => $seller['id'], 'seller_is' => 'seller'])
        )->find($request['id']);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('order_not_found')], 404);
        }
        if (!$order->is_guest && empty($order->customer)) {
            return response()->json(['success' => 0, 'message' => translate("Customer_account_has_been_deleted") . ' ' . translate("you_cant_update_status")], 202);
        }

        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json(['status' => 0, 'message' => translate('Please confirm the offline payment information before changing the order status.')], 202);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid') {
            return response()->json(['status' => 0, 'message' => translate('After admin confirm the due amount payment as paid then you can change this status.')], 202);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_return_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_return_payment_status == 'pending') {
            return response()->json(['status' => 0, 'message' => translate('After admin confirm the return amount payment as returned then you can change this status.')], 202);
        }

        if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order['shipping_responsibility'] == 'inhouse_shipping' && $request['order_status'] == 'delivered') {
            return response()->json(['status' => 0, 'message' => translate('Please mark as paid before delivered this order.')], 202);
        }

        // The same question about the ORDER's own money, which this channel asked about an order edit's and not about the order (D1-11).
        // Under the default reading it answers what it always answered -- nothing -- and the reader is where that answer now lives.
        if ($moneyFirst = WhenADeliveryNeedsItsMoneyFirst::refusalKey(channel: WhenADeliveryNeedsItsMoneyFirst::SELLER_API_V3, facts: new DeliveryMoneyFacts(
            statusIsDelivered: $request['order_status'] == 'delivered',
            paymentMethod: (string) $order['payment_method'],
            paymentIsPaid: $order['payment_status'] == 'paid',
        ))) {
            return response()->json(['status' => 0, 'message' => translate($moneyFirst)], 202);
        }

        $walletStatus = getWebConfig(name: 'wallet_status');
        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');

        if ($order->order_status == 'delivered') {
            return response()->json(['success' => 0, 'message' => translate('order_is_already_delivered')], 200);
        }

        if ($blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order->id, newStatus: (string) $request['order_status'])) {
            return response()->json(['success' => 0, 'message' => $blockedReason], 200);
        }

        // The move to delivered IS the claim on everything that move pays -- the shop's earnings, the courier's charge, the buyer's points
        // (E-12, RF-04). The check above is a READ, which two taps on one order both pass before either writes, so both paid. A cancellation
        // pays too, where the owner has chosen that it does, and is claimed and paid back here under the same rule as in the panels (e:331).
        $move = $this->cancellationRefund->claimAMoveThatPays(
            order: $order,
            status: (string) $request['order_status'],
            channel: WhenADeliveryNeedsItsMoneyFirst::SELLER_API_V3,
            by: LedgerActor::Seller,
        );
        if ($request['order_status'] == 'delivered' && !$move->claimed) {
            $blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order->id, newStatus: 'delivered');

            return response()->json(['success' => 0, 'message' => $blockedReason ?? translate('order_is_already_delivered')], 200);
        }

        event(new OrderStatusEvent(key: $request['order_status'], type: 'customer', order: $order));
        if ($request->order_status == 'canceled') {
            event(new OrderStatusEvent(key: 'canceled', type: 'delivery_man', order: $order));
        }

        $order->order_status = $request['order_status'];
        if ($request['order_status'] == 'delivered') {
            $order->payment_status = 'paid';
            Order::where('id', $order->id)->update(['is_pause' => 0]);
            OrderDetail::where('order_id', $order->id)->update(['delivery_status' => 'delivered', 'payment_status' => 'paid']);
            OrderDetail::where('order_id', $order['id'])->whereNull('refund_started_at')->update(['refund_started_at' => now()]);
        }
        OrderManager::getStockUpdateOnOrderStatusChange($order, $request->order_status);
        if ($request->order_status == 'delivered' && $order['seller_id'] != null) {
            OrderManager::getWalletManageOnOrderStatusChange($order, 'seller');
        }

        $order->save();
        app(BnplOrderDesk::class)->afterTheMove(orderId: $order->id, status: $request['order_status']);

        if ($order->delivery_man_id && $request->order_status == 'delivered') {
            app(DeliveryManWalletService::class)->creditTheDelivery(
                deliveryManId: $order->delivery_man_id,
                chargeInBaseMoney: $order->deliveryman_charge ?? 0,
                cashInHandInBaseMoney: $order->payment_method == 'cash_on_delivery' ? $order->order_amount : 0,
                creditedBy: 'seller',
                creditorId: $seller->id,
                order: $order,
            );
        }

        // The shared rule (E-14, LO-08); its default answers this channel exactly as the conditions below it used to, and claims nothing.
        // `one_rule` and the smaller `a_seller_delivery_claims_its_reward_row` each make it claim; both ship off.
        $reward = app(TheOrdersLoyaltyReward::class);
        $rewardRow = $reward->rowFor(orderId: $order->id);

        $earns = WhenADeliveryEarnsPoints::earns(channel: WhenADeliveryEarnsPoints::SELLER_API_V3, facts: new DeliveryEarnFacts(
            statusIsDelivered: $request->order_status == 'delivered',
            isGuest: (bool) $order->is_guest,
            paymentIsPaid: $order->payment_status == 'paid',
            walletIsOn: $walletStatus == 1,
            programmeIsOn: $loyaltyPointStatus == 1,
            pointsForEachOrder: $this->pointsForEachOrder(),
            rewardIsClaimable: $reward->isClaimable(row: $rewardRow),
            hasSeller: $order->seller_id !== null,
        ));

        // The money the points are counted from, or nothing where the store holds no factor to convert at: see
        // {@see \App\Services\Loyalty\WhatPointsAreCountedFrom}. The order is delivered, settled and the courier paid by the lines
        // above, so a missing rate sets the points aside and records them rather than undoing a delivery that happened.
        $earnedOn = WhatPointsAreCountedFrom::theOrdersMoney(
            orderId: $order->id,
            beforeConversion: $order->order_amount - $order->shipping_cost,
            surface: 'seller_api_v3.order_detail_status',
        );

        if ($earns && $earnedOn !== null) {
            $credit = static fn (): bool => CustomerManager::create_loyalty_point_transaction($order->customer_id, $order->id, $earnedOn, 'order_place', origin: LedgerOrigin::order(id: $order->id));

            // The same claim as the v2 endpoint, behind the same key: claimed first, inside the transaction that pays (IDEM-08).
            WhenADeliveryEarnsPoints::claimsTheRewardRow(channel: WhenADeliveryEarnsPoints::SELLER_API_V3)
                ? DB::transaction(static fn (): mixed => app(RefundClaims::class)->claimRewardDelivered($rewardRow->id) ? $credit() : null)
                : $credit();
        }

        $refEarningStatus = BusinessSetting::where('type', 'ref_earning_status')->first()->value ?? 0;
        $refEarningExchangeRate = BusinessSetting::where('type', 'ref_earning_exchange_rate')->first()->value ?? 0;

        if (!$order->is_guest && $walletStatus == 1 && $refEarningStatus == 1 && $request->order_status == 'delivered') {

            $customer = User::find($order->customer_id);
            // The one first-order rule (A2-10): the referee's OWN delivered orders. Counted here by `customer_id` alone, a stranger's
            // guest order filed under the same id made the count two and the reward was never paid, silently.
            $isTheirFirstOrder = $this->referralRewards->isTheCustomersFirstDeliveredOrder(customerId: $order->customer_id);
            $referredByUser = User::find($customer->referred_by);

            if ($isTheirFirstOrder && isset($customer->referred_by) && isset($referredByUser)) {
                $this->referralRewards->creditOnce(
                    refereeId: $customer->id,
                    beneficiaryId: $referredByUser->id,
                    orderId: $order->id,
                    credit: fn () => CustomerWalletWriter::write(
                        customerId: $referredByUser->id,
                        posting: WhatAReferralRewardPays::postingFor(
                            site: WhatAReferralRewardPays::SELLER_API_V3_ORDER_DETAIL_STATUS,
                            setting: $refEarningExchangeRate,
                            reference: 'earned_by_referral',
                        ),
                        origin: LedgerOrigin::order(id: $order->id),
                    ),
                );
            }
        }

        OrderManager::generateReferBonusForFirstOrder(orderId: $order['id']);
        if ($request['order_status'] == 'delivered') {
            $referredUser = ReferralCustomer::where('user_id', $order?->customer?->id)->first();
            if ($referredUser?->delivered_notify != 1) {
                event(new OrderStatusEvent(key: 'your_referred_customer_order_has_been_delivered', type: 'promoter', order: $order));
                ReferralCustomer::where('user_id', $order?->customer?->id)->update(['delivered_notify' => 1]);
            }
        }
        self::add_order_status_history($order->id, $seller->id, $request->order_status, 'seller');

        return response()->json(['success' => 1, 'message' => $move->told(translate('order_status_updated_successfully'))], 200);
    }

    public function assign_third_party_delivery(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'delivery_service_name' => 'required',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        // Scope to the authenticated seller: an unscoped find let one seller hijack/wipe the delivery
        // assignment on any vendor's order.
        $seller = $request->seller;
        $order = $this->narrowOrdersOf($seller['id'])->find($request->order_id);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('order_not_found')], 404);
        }
        $order->delivery_type = 'third_party_delivery';
        $order->delivery_service_name = $request->delivery_service_name;
        $order->third_party_delivery_tracking_id = $request->third_party_delivery_tracking_id;
        $order->delivery_man_id = null;
        $order->deliveryman_charge = 0;
        $order->expected_delivery_date = null;
        $order->save();

        return response()->json(['success' => 1, 'message' => translate('third_party_delivery_assigned_successfully')], 200);
    }

    public function update_payment_status(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_status' => ['required', Rule::in(Order::PAYMENT_STATUSES)]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        if ($request->payment_status != 'paid') {
            return response()->json(['success' => 0, 'message' => translate('when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid') . '.'], 200);
        }
        // Scope to the authenticated seller: an unscoped find let one seller mark any vendor's order paid.
        // And to the markets the token was granted (K-09): marking an order of a market this account does not work in as paid
        // is a money write on an order the order list refuses to show it.
        $seller = $request->seller;
        $order = $this->narrowOrdersOf($seller['id'])->find($request['order_id']);
        if (isset($order)) {
            if ($order->is_guest == '0' && empty($order->customer)) {
                return response()->json(['success' => 0, 'message' => translate("Customer account has been deleted. you can't update status!")], 202);
            }

            if ($order['payment_method'] == 'cash_on_delivery' && $order['order_status'] != 'delivered' && $request['payment_status'] == 'paid') {
                return response()->json([
                    'errors' => [
                        ['code' => 'order', 'message' => translate('Can not change payment status before order delivered!')]
                    ]
                ], 404);
            }

            $order->payment_status = $request['payment_status'];
            $order->save();
            return response()->json(['message' => translate('Payment status updated')], 200);
        }
        return response()->json([
            'errors' => [
                ['code' => 'order', 'message' => translate('not_found')]
            ]
        ], 404);
    }

    public function address_update(Request $request)
    {
        $seller = $request->seller;
        // Only the seller who owns the order may rewrite its shipping/billing address, and only in a granted market (K-09).
        $orderModel = $this->narrowOrdersOf($seller['id'])->find($request->order_id);
        if (!$orderModel) {
            return response()->json(['message' => translate('order_not_found')], 404);
        }

        if (in_array($request->address_type, ['shipping', 'billing'], true)) {
            try {
                $this->addressUpdates->update(
                    order: $orderModel,
                    addressType: $request->address_type,
                    input: $request->only(['contact_person_name', 'phone', 'city', 'zip', 'email', 'address', 'latitude', 'longitude', 'region_id', 'city_id', 'district', 'national_address']),
                    channel: AddressChannel::Api,
                );
            } catch (ValidationException $exception) {
                return response()->json(['errors' => Helpers::validationErrorProcessor($exception->validator)], 403);
            }
        }

        return response()->json(['message' => 'Address updated successfully'], 200);
    }

    public function updateOrderDetails(Request $request): JsonResponse
    {
        // The status is optional on THIS endpoint -- it also changes the delivery man, the charge and the expected date, and an absent or
        // empty `order_status` means "leave the status alone" -- so the rule is asked only when a word is actually posted. Asked here and
        // not further down, where the method decides to write it, because by then the delivery details have already been changed.
        $theStatusIsPosted = $request->has('order_status') && !empty($request['order_status']);
        $theChargeIsPosted = $request->has('deliveryman_charge') && !is_null($request['deliveryman_charge']);

        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_status' => ['required', Rule::in(Order::PAYMENT_STATUSES)],
        ] + ($theStatusIsPosted ? ['order_status' => [Rule::in(Order::ORDER_STATUSES)]] : [])
            // This screen writes the charge only when it is posted and different, so the rule is asked the same way -- but the figure it
            // writes is the same money, and it was written unchecked: a negative one debited the courier with no ledger row to name it.
            + ($theChargeIsPosted ? ['deliveryman_charge' => Order::DELIVERY_CHARGE_RULES] : []));

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;
        // Scope to the authenticated seller: every mutation below keys off order_id, so without this
        // one seller could flip another seller's payment/order status, reassign delivery, etc. And to the granted markets
        // (K-09), for the same reason: this one write moved the order status, the payment status and the delivery assignment.
        $order = $this->narrowOrdersOf($seller['id'])
            ->with(['customer', 'seller.shop', 'deliveryMan', 'latestEditHistory'])
            ->find($request['order_id']);

        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('order_not_found')], 404);
        }

        if (isset($order)) {
            if ($order['payment_status'] == 'paid' && $request['payment_status'] != 'paid') {
                // The key the locales hold, which this file's own `update_payment_status` already asks for and this line did not: its
                // spelling is in no language file, so `translate()` answered the humanised English and WROTE that English into the
                // reader's own file (`getOrPutTranslateMessageValueByKey`). One sentence, one key, Arabic in `sa`.
                return response()->json(['success' => 0, 'message' => translate('when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid') . '.'], 403);
            }

            if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
                return response()->json(['status' => 0, 'message' => translate('Please confirm the offline payment information before changing the order status.')], 403);
            }

            if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid') {
                return response()->json(['status' => 0, 'message' => translate('After admin confirm the due amount payment as paid then you can change this status.')], 403);
            }

            if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_return_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_return_payment_status == 'pending') {
                return response()->json(['status' => 0, 'message' => translate('After admin confirm the return amount payment as returned then you can change this status.')], 403);
            }

            if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order['shipping_responsibility'] == 'inhouse_shipping' && $request['order_status'] == 'delivered') {
                return response()->json([
                    'status' => 0,
                    'message' => translate('Please mark as paid before delivered this order.'),
                ], 403);
            }

            if ($request['order_status'] == 'delivered') {
                foreach ($order['details'] as $orderDetail) {
                    $productDetails = json_decode($orderDetail?->product_details ?? '', true);
                    if (
                        $productDetails['product_type'] == 'digital' &&
                        (isset($productDetails['digital_product_type']) && $productDetails['digital_product_type'] == 'ready_after_sell') &&
                        is_null($orderDetail['digital_file_after_sell'])
                    ) {
                        return response()->json(['success' => 0, 'message' => translate('Please_upload_the_digital_product_files_first')], 403);
                    }
                }
            }

            if ($request['delivery_type'] == 'third_party_delivery') {
                Order::where('id', $request['order_id'])->update([
                    'delivery_man_id' => null,
                    'deliveryman_charge' => 0,
                    'expected_delivery_date' => null,
                    'delivery_type' => 'third_party_delivery',
                    'delivery_service_name' => $request['delivery_service_name'] ?? '',
                    'third_party_delivery_tracking_id' => $request['third_party_delivery_tracking_id'] ?? '',
                ]);
            } elseif ($request->has('delivery_man_id') && !empty($request['delivery_man_id']) && ($order['delivery_man_id'] != $request['delivery_man_id'])) {
                if (!$this->sellerOwnsDeliveryMan(sellerId: $seller['id'], deliveryManId: $request['delivery_man_id'])) {
                    return response()->json(['success' => 0, 'message' => translate('delivery_man_not_found')], 404);
                }
                Order::where('id', $request['order_id'])->update([
                    'delivery_man_id' => $request['delivery_man_id'],
                    'delivery_type' => 'self_delivery',
                    'delivery_service_name' => null,
                    'third_party_delivery_tracking_id' => null,
                ]);
                OrderStatusEvent::dispatch('new_order_assigned_message', 'delivery_man', $order);
            }

            if ($request->has('deliveryman_charge') && !is_null($request['deliveryman_charge']) && ($order['deliveryman_charge'] != $request['deliveryman_charge'])) {
                Order::where(['id' => $request['order_id']])->update([
                    'deliveryman_charge' => $request['deliveryman_charge'],
                ]);
            }

            $orderInfo = Order::with('deliveryMan')->find($request['order_id']);
            if (!empty($request['expected_delivery_date']) && $orderInfo['expected_delivery_date'] != $request['expected_delivery_date']) {
                $orderInfo->expected_delivery_date = $request['expected_delivery_date'];
                try {
                    DB::beginTransaction();
                    $this->add_expected_delivery_date_history($request['order_id'], $seller['id'], $request['expected_delivery_date'], 'seller');
                    $orderInfo->save();
                    DB::commit();
                } catch (\Exception $ex) {
                    DB::rollback();
                }

                OrderStatusEvent::dispatch('expected_delivery_date', 'delivery_man', $order);
            }

            // Order Status
            if ($request->has('order_status') && !empty($request['order_status'])) {
                $order = Order::with(['customer', 'seller.shop', 'deliveryMan'])->find($request['order_id']);

                if ($order['is_guest'] == 0 && empty($order->customer)) {
                    return response()->json([
                        'success' => 0,
                        'message' => translate("Customer_account_has_been_deleted") . ' ' . translate("you_cant_update_status")
                    ], 202);
                }

                $walletStatus = getWebConfig(name: 'wallet_status');
                $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');

                if ($order['order_status'] == 'delivered' && !in_array($request['order_status'], ['returned', 'failed', 'canceled'])) {
                    return response()->json(['success' => 0, 'message' => translate('order_is_already_delivered')], 200);
                }

                if ($blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order['id'], newStatus: (string) $request['order_status'])) {
                    return response()->json(['success' => 0, 'message' => $blockedReason], 200);
                }

                // The same claim as the status endpoint: this screen pays the courier too, and paid twice when it was tapped twice. And the
                // same refund of a cancellation, whose debt is told in this screen's one answer at the end.
                $move = $this->cancellationRefund->claimAMoveThatPays(
                    order: $order,
                    status: (string) $request['order_status'],
                    channel: WhenADeliveryNeedsItsMoneyFirst::SELLER_API_V3,
                    by: LedgerActor::Seller,
                );
                if ($request['order_status'] == 'delivered' && !$move->claimed) {
                    $blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order['id'], newStatus: 'delivered');

                    return response()->json(['success' => 0, 'message' => $blockedReason ?? translate('order_is_already_delivered')], 200);
                }

                event(new OrderStatusEvent(key: $request['order_status'], type: 'customer', order: $order));
                if ($request['order_status'] == 'canceled') {
                    event(new OrderStatusEvent(key: 'canceled', type: 'delivery_man', order: $order));
                }

                Order::where('id', $request['order_id'])->update(['order_status' => $request['order_status']]);
                app(BnplOrderDesk::class)->afterTheMove(orderId: $order['id'], status: $request['order_status']);
                if ($request['order_status'] == 'delivered') {
                    Order::where('id', $request['order_id'])->update([
                        'payment_status' => 'paid',
                        'is_pause' => 0,
                    ]);
                    OrderDetail::where('order_id', $order->id)->update(['delivery_status' => 'delivered', 'payment_status' => 'paid']);
                }
                OrderManager::getStockUpdateOnOrderStatusChange($order, $request['order_status']);
                if ($request['order_status'] == 'delivered' && $order['seller_id'] != null) {
                    OrderManager::getWalletManageOnOrderStatusChange($order, 'seller');

                }

                if ($order['delivery_man_id'] && $request['order_status'] == 'delivered') {
                    // This screen SET the two balances to this order's figures instead of adding to them, so one delivery erased
                    // everything the courier had earned and every riyal of collected cash the books said they were holding.
                    app(DeliveryManWalletService::class)->creditTheDelivery(
                        deliveryManId: $order['delivery_man_id'],
                        chargeInBaseMoney: $order->deliveryman_charge ?? 0,
                        cashInHandInBaseMoney: $order['payment_method'] == 'cash_on_delivery' ? $order['order_amount'] : 0,
                        creditedBy: 'seller',
                        creditorId: $seller->id,
                        order: $order,
                    );
                }

                // The same shared rule as the status endpoint above, asked with the same facts (E-14, LO-08).
                $reward = app(TheOrdersLoyaltyReward::class);
                $rewardRow = $reward->rowFor(orderId: $order['id']);

                $earns = WhenADeliveryEarnsPoints::earns(channel: WhenADeliveryEarnsPoints::SELLER_API_V3, facts: new DeliveryEarnFacts(
                    statusIsDelivered: $request['order_status'] == 'delivered',
                    isGuest: (bool) $order['is_guest'],
                    paymentIsPaid: $order['payment_status'] == 'paid',
                    walletIsOn: $walletStatus == 1,
                    programmeIsOn: $loyaltyPointStatus == 1,
                    pointsForEachOrder: $this->pointsForEachOrder(),
                    rewardIsClaimable: $reward->isClaimable(row: $rewardRow),
                    hasSeller: $order['seller_id'] !== null,
                ));

                // The same question as the status endpoint above, with the same answer: see
                // {@see \App\Services\Loyalty\WhatPointsAreCountedFrom}.
                $earnedOn = WhatPointsAreCountedFrom::theOrdersMoney(
                    orderId: $order['id'],
                    beforeConversion: $order['order_amount'] - $order['shipping_cost'],
                    surface: 'seller_api_v3.update_order_details',
                );

                if ($earns && $earnedOn !== null) {
                    $credit = static fn (): bool => CustomerManager::create_loyalty_point_transaction($order['customer_id'], $order['id'], $earnedOn, 'order_place', origin: LedgerOrigin::order(id: $order['id']));

                    // The same claim as the status endpoint above, behind the same key (IDEM-08).
                    WhenADeliveryEarnsPoints::claimsTheRewardRow(channel: WhenADeliveryEarnsPoints::SELLER_API_V3)
                        ? DB::transaction(static fn (): mixed => app(RefundClaims::class)->claimRewardDelivered($rewardRow->id) ? $credit() : null)
                        : $credit();
                }

                $refEarningStatus = BusinessSetting::where('type', 'ref_earning_status')->first()->value ?? 0;
                $refEarningExchangeRate = BusinessSetting::where('type', 'ref_earning_exchange_rate')->first()->value ?? 0;

                if (!$order['is_guest'] && $walletStatus == 1 && $refEarningStatus == 1 && $request['order_status'] == 'delivered') {
                    $customer = User::find($order['customer_id']);
                    // The one first-order rule (A2-10); see order_detail_status above.
                    $isTheirFirstOrder = $this->referralRewards->isTheCustomersFirstDeliveredOrder(customerId: $order['customer_id']);
                    $referredByUser = User::find($customer->referred_by);

                    if ($isTheirFirstOrder && isset($customer->referred_by) && isset($referredByUser)) {
                        $this->referralRewards->creditOnce(
                            refereeId: $customer->id,
                            beneficiaryId: $referredByUser->id,
                            orderId: $order['id'],
                            credit: fn () => CustomerWalletWriter::write(
                                customerId: $referredByUser->id,
                                posting: WhatAReferralRewardPays::postingFor(
                                    site: WhatAReferralRewardPays::SELLER_API_V3_UPDATE_ORDER_DETAILS,
                                    setting: $refEarningExchangeRate,
                                    reference: 'earned_by_referral',
                                ),
                                origin: LedgerOrigin::order(id: $order['id']),
                            ),
                        );
                    }
                }

                self::add_order_status_history($order['id'], $seller->id, $request['order_status'], 'seller');
            }

            $order = Order::with(['customer', 'seller.shop', 'deliveryMan'])->find($request['order_id']);
            if ($order['payment_status'] != 'paid' && $request['payment_status'] == 'paid') {
                if ($order['is_guest'] == '0' && empty($order?->customer)) {
                    return response()->json([
                        'success' => 0,
                        'message' => translate("customer_account_has_been_deleted.") . ' ' . translate('you_can_not_update_status.'),
                    ], 200);
                }
                Order::where('id', $request['order_id'])->update(['payment_status' => $request['payment_status']]);
            }

            return response()->json([
                'success' => 1,
                'message' => isset($move) ? $move->told(translate('Order_updated_successfully')) : translate('Order_updated_successfully'),
            ], 200);
        }

        return response()->json([
            'errors' => [
                ['code' => 'order', 'message' => translate('not_found')]
            ]
        ], 404);
    }

    /**
     * `loyalty_point_for_each_order`, which the panels read and the seller APIs never did -- so a shop that switched it off still earned
     * points whenever the seller app delivered. Absent, it falls back to the programme switch, exactly as the panels read it.
     */
    private function pointsForEachOrder(): bool
    {
        $forEachOrder = getWebConfig(name: 'loyalty_point_for_each_order');

        return (is_null($forEachOrder) ? getWebConfig(name: 'loyalty_point_status') : $forEachOrder) == 1;
    }
}

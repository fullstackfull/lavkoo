<?php

namespace App\Http\Controllers\RestAPI\v2\seller;

use App\Services\DigitalProductFileService;
use App\Services\Loyalty\DeliveryEarnFacts;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhatPointsAreCountedFrom;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Services\DeliveryManWalletService;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\RefundClaims;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Storefront\LedgerOrigin;
use App\Enums\LedgerActor;
use App\Events\OrderStatusEvent;
use App\Http\Controllers\Controller;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\ReferralCustomer;
use App\Traits\CommonTrait;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\Payments\DeliveryMoneyFacts;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;


class OrderController extends Controller
{
    use CommonTrait;

    public function list(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $order_ids = OrderDetail::where(['seller_id' => $seller['id']])->pluck('order_id')->toArray();
        $orders = Order::with(['customer', 'shipping'])->where(['seller_is' => 'seller'])->whereIn('id', $order_ids)->get();
        app(CustomersASellerMayServe::class)->leaveGuestsWithoutACustomer(orders: $orders, sellerId: (int) $seller['id']);
        $orders->map(function ($data) {
            $data['billing_address_data'] = json_decode($data['billing_address_data']);
            return $data;
        });

        return response()->json($orders, 200);
    }

    public function downloadDigitalFile(Request $request, $id): BinaryFileResponse|JsonResponse
    {
        $seller = Helpers::getSellerByToken($request);
        if (!$seller) {
            return response()->json(['auth-001' => translate('Your existing session token does not authorize you any more')], 401);
        }
        $digitalFiles = app(DigitalProductFileService::class);

        return $digitalFiles->download(name: $digitalFiles->nameOfOrderLineOfSeller(sellerId: $seller['id'], id: $id))
            ?? response()->json(['errors' => [['code' => 'file', 'message' => translate('file_not_found')]]], 404);
    }

    public function details(Request $request, $id):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $details = OrderDetail::ofSeller(sellerId: $seller['id'])->with(['order'])->where('order_id', $id)->get();
        foreach ($details as $det) {
            $det['product_details'] = Helpers::product_data_formatting(json_decode($det['product_details'], true));
        }

        return response()->json($details, 200);
    }

    public function assign_delivery_man(Request $request):JsonResponse
    {

        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'delivery_man_id' => 'required',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $order = Order::where(['seller_id' => $seller['id'], 'seller_is' => 'seller'])->find($request['order_id']);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('Order_not_found')], 404);
        }
        if (!DeliveryMan::where(['id' => $request['delivery_man_id'], 'seller_id' => $seller['id']])->exists()) {
            return response()->json(['success' => 0, 'message' => translate('delivery_man_not_found')], 404);
        }

        $order->delivery_man_id = $request['delivery_man_id'];
        $order->delivery_type = 'self_delivery';
        $order->delivery_service_name = null;
        $order->third_party_delivery_tracking_id = null;
        $order->save();

        OrderStatusEvent::dispatch('new_order_assigned_message', 'delivery_man', $order);

        return response()->json(['success' => 1, 'message' => translate('order_deliveryman_assigned_successfully')], 200);
    }

    public function amount_date_update(Request $request):JsonResponse
    {
        // Same rule as the v3 twin: see it for what an unchecked figure did to a courier's wallet.
        $validator = Validator::make($request->all(), [
            'deliveryman_charge' => ['required', ...Order::DELIVERY_CHARGE_RULES],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $deliveryman_charge = $request->deliveryman_charge;

        $order = Order::where(['seller_id' => $seller['id'], 'seller_is' => 'seller'])->find($request->order_id);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('Order_not_found')], 404);
        }
        $db_expected_date = $order->expected_delivery_date;

        $order->deliveryman_charge = $deliveryman_charge;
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
    public function digital_file_upload_after_sell(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'digital_file_after_sell' => 'required|mimes:jpg,jpeg,png,gif,zip,pdf',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $order_details = OrderDetail::ofSeller(sellerId: $seller['id'])->find($request->order_id);
        if ($order_details) {
            $order_details->digital_file_after_sell = app(DigitalProductFileService::class)->replace(oldName: $order_details->digital_file_after_sell, file: $request->file('digital_file_after_sell'));
            $order_details->save();
            return response()->json(['success' => 1, 'message' => translate('File_upload_successfully')], 200);
        } else {
            return response()->json(['success' => 0, 'message' => translate("File_upload_fail!")], 202);
        }
    }

    public function order_detail_status(Request $request):JsonResponse
    {
        // One of the eight the column may hold; see the v3 twin for what it was before.
        $validator = Validator::make($request->all(), [
            'order_status' => ['required', Rule::in(Order::ORDER_STATUSES)],
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $order = Order::where(['seller_id' => $seller['id'], 'seller_is' => 'seller'])->find($request->id);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('Order_not_found')], 404);
        }
        // `Order::customer()` is `belongsTo(User::class, 'customer_id')` and a guest order carries a guest id in that column, so the relation
        // is null for every guest order as well as for a customer whose account was deleted. Asking `empty($order->customer)` alone told a
        // seller that the account of a buyer who never had one had been deleted, and no guest order could be moved out of pending at all.
        // v3's `order_detail_status` has always asked both halves.
        if (!$order->is_guest && empty($order->customer)) {
            return response()->json(['success' => 0, 'message' => translate("Customer account has been deleted. you can't update status!")], 202);
        }

        /*
         * The four money conditions the admin panel, the vendor panel and v3 all ask before they move an order's status, and this route
         * asked none of them: it reads neither `edit_due_amount` nor `edit_return_amount` anywhere. Its own rule below is stricter about
         * the ORIGINAL payment and says nothing about either -- an order paid and THEN edited keeps `payment_status = 'paid'` while the
         * newly owed money waits in `edit_due_amount` for `orderDueAmountMarkAsPaid`, so such an order passed the rule below, was marked
         * delivered, and the delivery settled the shop and the platform's commission with the edited amount never collected. That rule
         * also only ever looks at a move to `delivered`, which is why the offline-payment condition has to be asked here too.
         *
         * Same order, same conditions and same words as the three surfaces that already ask them; nothing here is stricter than they are.
         */
        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json(['success' => 0, 'message' => translate('Please confirm the offline payment information before changing the order status.')], 200);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid') {
            return response()->json(['success' => 0, 'message' => translate('After admin confirm the due amount payment as paid then you can change this status.')], 200);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_return_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_return_payment_status == 'pending') {
            return response()->json(['success' => 0, 'message' => translate('After admin confirm the return amount payment as returned then you can change this status.')], 200);
        }

        if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order['shipping_responsibility'] == 'inhouse_shipping' && $request['order_status'] == 'delivered') {
            return response()->json(['success' => 0, 'message' => translate('Please mark as paid before delivered this order.')], 200);
        }

        $wallet_status = getWebConfig(name: 'wallet_status');
        $loyalty_point_status = getWebConfig(name: 'loyalty_point_status');

        // The one question every channel that writes `delivered` asks about the order's money, because the move also writes
        // `payment_status` paid and settles the books (D1-11). This channel asks for every payment to be recorded first, cash on delivery
        // included, and that is its own answer in the reader: nothing here loosens it.
        if ($moneyFirst = WhenADeliveryNeedsItsMoneyFirst::refusalKey(channel: WhenADeliveryNeedsItsMoneyFirst::SELLER_API_V2, facts: new DeliveryMoneyFacts(
            statusIsDelivered: $request->order_status == 'delivered',
            paymentMethod: (string) $order->payment_method,
            paymentIsPaid: $order->payment_status == 'paid',
        ))) {
            return response()->json(['success' => 0, 'message' => translate($moneyFirst)], 200);
        }

        if ($order->order_status == 'delivered') {
            return response()->json(['success' => 0, 'message' => translate('order_is_already_delivered')], 200);
        }

        if ($blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order->id, newStatus: (string) $request->order_status)) {
            return response()->json(['success' => 0, 'message' => $blockedReason], 200);
        }

        // The move to delivered IS the claim on everything that move pays -- the shop's earnings, the courier's charge, the buyer's points
        // (E-12, RF-04). The check above is a READ, which two taps on one order both pass before either writes, so both paid. A cancellation
        // pays too, where the owner has chosen that it does, and is claimed and paid back here under the same rule as in the panels (e:331).
        $move = app(CancellationRefund::class)->claimAMoveThatPays(
            order: $order,
            status: (string) $request->order_status,
            channel: WhenADeliveryNeedsItsMoneyFirst::SELLER_API_V2,
            by: LedgerActor::Seller,
        );
        if ($request->order_status == 'delivered' && !$move->claimed) {
            $blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order->id, newStatus: 'delivered');

            return response()->json(['success' => 0, 'message' => $blockedReason ?? translate('order_is_already_delivered')], 200);
        }

        OrderStatusEvent::dispatch($request['order_status'], 'customer', $order);
        if ($request->order_status == 'canceled') {
            OrderStatusEvent::dispatch('canceled', 'delivery_man', $order);
        }

        $order->order_status = $request->order_status;
        OrderManager::getStockUpdateOnOrderStatusChange($order, $request->order_status);

        if ($request->order_status == 'delivered' && $order['seller_id'] != null) {
            OrderManager::getWalletManageOnOrderStatusChange($order, 'seller');
            OrderDetail::where('order_id', $order->id)->update(
                ['delivery_status' => 'delivered']
            );
        }

        $order->save();
        app(BnplOrderDesk::class)->afterTheMove(orderId: $order->id, status: $request->order_status);

        if ($order->delivery_man_id && $request->order_status == 'delivered') {
            // Both figures are base money as they stand -- `order_amount` is computed at checkout from base-money prices and
            // `deliveryman_charge` is converted INTO base by the admin write -- and the credit itself is one write under the wallet's own
            // row lock, with its ledger row in the same transaction.
            app(DeliveryManWalletService::class)->creditTheDelivery(
                deliveryManId: $order->delivery_man_id,
                chargeInBaseMoney: $order->deliveryman_charge ?? 0,
                cashInHandInBaseMoney: $order->payment_method == 'cash_on_delivery' ? $order->order_amount : 0,
                creditedBy: 'seller',
                creditorId: $seller->id,
                order: $order,
            );
        }

        // The shared rule (E-14, LO-08). Its default answers this channel exactly as the three conditions below it used to -- delivered,
        // paid, the wallet on and the programme on -- and claims nothing, which is how one order can earn here more than once. Two keys
        // repair that and neither is the default: `one_rule`, which makes every channel read the admin panel's whole rule, and the
        // smaller `a_seller_delivery_claims_its_reward_row`, which adds only the claim here and leaves every other condition alone.
        $reward = app(TheOrdersLoyaltyReward::class);
        $rewardRow = $reward->rowFor(orderId: $order->id);

        $earns = WhenADeliveryEarnsPoints::earns(channel: WhenADeliveryEarnsPoints::SELLER_API_V2, facts: new DeliveryEarnFacts(
            statusIsDelivered: $request->order_status == 'delivered',
            isGuest: (bool) $order->is_guest,
            paymentIsPaid: $order->payment_status == 'paid',
            walletIsOn: $wallet_status == 1,
            programmeIsOn: $loyalty_point_status == 1,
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
            surface: 'seller_api_v2.order_detail_status',
        );

        if ($earns && $earnedOn !== null) {
            $credit = static fn (): bool => CustomerManager::create_loyalty_point_transaction($order->customer_id, $order->id, $earnedOn, 'order_place', origin: LedgerOrigin::order(id: $order->id));

            // Behind `gcc.loyalty.a_seller_delivery_claims_its_reward_row` the reward row is CLAIMED first, and inside the transaction that
            // pays, so one order earns once and a credit that fails gives the claim back (IDEM-08, RefundClaims). The row is known to be
            // claimable here, because with that key on the rule above makes it a condition. With the key off nothing is claimed and no
            // transaction is opened: the credit is made exactly as it is today.
            WhenADeliveryEarnsPoints::claimsTheRewardRow(channel: WhenADeliveryEarnsPoints::SELLER_API_V2)
                ? DB::transaction(static fn (): mixed => app(RefundClaims::class)->claimRewardDelivered($rewardRow->id) ? $credit() : null)
                : $credit();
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

    public function assign_third_party_delivery(Request $request):JsonResponse
    {

        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'delivery_service_name' => 'required',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $order = Order::where(['seller_id' => $seller['id'], 'seller_is' => 'seller'])->find($request->order_id);
        if (!$order) {
            return response()->json(['success' => 0, 'message' => translate('Order_not_found')], 404);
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

    public function update_payment_status(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_status' => ['required', Rule::in(Order::PAYMENT_STATUSES)]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $order = Order::where(['seller_id' => $seller['id'], 'seller_is' => 'seller'])->find($request['order_id']);
        if (isset($order)) {
            if ($order->is_guest == '0' && empty($order->customer)) {
                return response()->json(['success' => 0, 'message' => translate("Customer account has been deleted. you can't update status!")], 202);
            }

            /*
             * Recording a payment is what this route is for; UN-recording one is not, and the seller's two other surfaces refuse it --
             * `Vendor\Order\OrderController::updatePaymentStatus` by its own sentence and `RestAPI\v3\seller\OrderController` by this
             * exact condition. Only the ADMIN may put a paid order back to unpaid, which is a deliberate role difference
             * (`AnOrderPaymentStatusIsOneOfTheTwoTest`). Here it took money the shop had received out of the record, and two readers of
             * that column act on it: the customer's digital download is refused unless the order is paid (`RestAPI\v1\OrderController`,
             * `Payment_must_be_confirmed_first`), and a third-party courier is dispatched to collect the whole order amount in cash on
             * an order already paid by card (`OrderManager`, `$cashCollection`), so the buyer is asked to pay a second time at the door.
             */
            if ($order->payment_status == 'paid' && $request['payment_status'] != 'paid') {
                return response()->json([
                    'success' => 0,
                    'message' => translate('when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid') . '.',
                ], 403);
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

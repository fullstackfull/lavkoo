<?php

namespace App\Http\Controllers\RestAPI\v2\delivery_man;

use App\Services\Delivery\DeliveryCodeAnswer;
use App\Services\Delivery\TheCustomersDeliveryCode;
use App\Services\DeliveryManBalanceService;
use App\Services\DeliveryManWalletService;
use App\Enums\PagedList;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Loyalty\PointsOfADelivery;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Services\Notification\WhichCourierStatusesTellTheBuyer;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Referral\ReferralRewardService;
use App\Services\Referral\WhatAReferralRewardPays;
use App\Services\Refund\CancellationRefund;
use App\Events\OrderStatusEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\v2\DeliveryMan\DeliveryManOrderDeliveryVerificationRequest;
use App\Http\Requests\API\v2\DeliveryMan\DeliveryManUpdateInfoRequest;
use App\Models\BusinessSetting;
use App\Models\DeliveryHistory;
use App\Models\DeliveryMan;
use App\Models\DeliverymanNotification;
use App\Models\DeliveryManTransaction;
use App\Models\DeliverymanWallet;
use App\Models\EmergencyContact;
use App\Models\Order;
use App\Models\OrderDeliveryVerification;
use App\Models\OrderDetail;
use App\Models\OrderEditHistory;
use App\Models\Review;
use App\Services\Identity\PlainRowId;
use App\Services\Localization\LanguageOfAFolder;
use App\Traits\CommonTrait;
use App\Models\User;
use App\Utils\Helpers;
use App\Utils\ImageManager;
use App\Utils\OrderManager;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Fluent;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Payments\DeliveryMoneyFacts;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;
use App\Services\Payments\WhoConfirmsAPayment;

class DeliveryManController extends Controller
{
    use CommonTrait;

    private const COURIER_ADDRESS_KEYS = ['id', 'customer_id', 'is_guest', 'contact_person_name', 'email', 'address_type', 'address', 'city', 'zip', 'phone', 'state', 'country', 'latitude', 'longitude', 'is_billing', 'created_at', 'updated_at'];

    public function __construct(
        private Order $order,
        private readonly ReferralRewardService $referralRewards,
        private readonly WhichCourierStatusesTellTheBuyer $statusesThatTellTheBuyer,
        private readonly CancellationRefund $cancellationRefund,
        private readonly TheCustomersDeliveryCode $customersCode,
    )
    {

    }

    /**
     * The parcel goes to the address the order was placed with, so the courier is shown that copy (under the same `shipping_address`
     * key and with the same fields as the saved address, plus its structured fields) and not the saved address, which the customer may
     * have edited or deleted since. Orders from before copies were kept still show the saved address.
     */
    private function useSnapshotAddress(?Order $order): ?Order
    {
        $snapshot = $order?->shippingAddressSnapshot();
        if ($snapshot !== null) {
            $order->setRelation('shippingAddress', new Fluent(array_merge(array_fill_keys(self::COURIER_ADDRESS_KEYS, null), $snapshot)));
        }

        return $order;
    }

    /**
     * The order a request names, when the rider who asks is the one it is assigned to. Any other order, and a number that is no order, is refused here
     * and in one sentence, before a handler reads or writes anything.
     */
    private function orderAssignedTo(DeliveryMan|array $rider, mixed $orderId, array $relations = []): Order
    {
        return $this->order->with($relations)->where(['id' => PlainRowId::in($orderId), 'delivery_man_id' => $rider['id']])->first()
            ?? throw new HttpResponseException(response()->json(['errors' => [['code' => 'order', 'message' => translate('order_not_found')]]], 404));
    }

    public function info(Request $request):JsonResponse
    {
        $d_man = $request['delivery_man'];
        $delivery_man = DeliveryMan::where(['id' => $d_man['id']])->with(['review'])->first();
        $wallet = DeliverymanWallet::where('delivery_man_id', $request['delivery_man']['id'])->first();
        $withdrawable_balance = CommonTrait::delivery_man_withdrawable_balance($request['delivery_man']['id']);
        $total_earn = CommonTrait::delivery_man_total_earn($request['delivery_man']['id']);
        $order = Order::where('delivery_man_id', $request['delivery_man']['id'])->get();
        $completed_delivery = $order->where('order_status', 'delivered')->count();
        $pause_delivery = $order->where('is_pause', 1)->count();
        $pending_delivery = $order->where('order_status', 'pending')->count();
        $balances = app(DeliveryManBalanceService::class);
        $total_deposit = $balances->depositedBy(deliveryManId: $request['delivery_man']['id']);

        $request['delivery_man']['withdrawable_balance'] = $withdrawable_balance;
        $request['delivery_man']['current_balance'] = $wallet->current_balance ?? 0;
        $request['delivery_man']['cash_in_hand'] = $wallet->cash_in_hand ?? 0;
        $request['delivery_man']['pending_withdraw'] = $wallet->pending_withdraw ?? 0;
        $request['delivery_man']['total_withdraw'] = $wallet->total_withdraw ?? 0;
        $request['delivery_man']['total_earn'] = $total_earn;
        $request['delivery_man']['completed_delivery'] = $completed_delivery;
        $request['delivery_man']['pending_delivery'] = $pending_delivery;
        $request['delivery_man']['total_delivery'] = $order->count();
        $request['delivery_man']['pause_delivery'] = $pause_delivery;
        $request['delivery_man']['total_deposit'] = $total_deposit;
        $request['delivery_man']['average_rating'] = count($delivery_man->rating) > 0 ? number_format($delivery_man->rating[0]->average, 2, '.', ' ') : 0;

        foreach ($balances->forAnApp(deliveryManId: $request['delivery_man']['id']) as $field => $perCurrency) {
            $request['delivery_man'][$field] = $perCurrency;
        }

        return response()->json($request['delivery_man'], 200);
    }

    public function get_current_orders(Request $request)
    {
        $deliveryMan = $request['delivery_man'];
        $orders = Order::with(['shippingAddress', 'customer', 'seller.shop'])
            ->whereIn('order_status', ['pending', 'processing', 'out_for_delivery', 'confirmed'])
            ->where(['delivery_man_id' => $deliveryMan['id']])
            ->orderBy('expected_delivery_date', 'asc')
            ->get();
        return response()->json($orders->each(fn (Order $order) => $this->useSnapshotAddress(order: $order)), 200);
    }

    public function record_location_data(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'longitude' => 'required',
            'latitude' => 'required',
            'location' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $deliveryMan = $request['delivery_man'];
        DB::table('delivery_histories')->insert([
            'order_id' => $this->orderAssignedTo(rider: $deliveryMan, orderId: $request['order_id'])->id,
            'deliveryman_id' => $deliveryMan['id'],
            'longitude' => $request['longitude'],
            'latitude' => $request['latitude'],
            'time' => now(),
            'location' => $request['location'],
            'created_at' => now(),
            'updated_at' => now()
        ]);
        return response()->json(['message' => 'location recorded'], 200);
    }

    public function get_order_history(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required'
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        $deliveryMan = $request['delivery_man'];
        $history = DeliveryHistory::where(['order_id' => $this->orderAssignedTo(rider: $deliveryMan, orderId: $request['order_id'])->id, 'deliveryman_id' => $deliveryMan['id']])->get();
        return response()->json($history, 200);
    }

    public function update_order_status(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'status' => 'required|in:delivered,canceled,returned,out_for_delivery'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $deliveryMan = $request['delivery_man'];
        $cause = null;
        if ($request['status'] == 'canceled') {
            $cause = $request['cause'];
        }

        $order = $this->orderAssignedTo(rider: $deliveryMan, orderId: $request['order_id'], relations: ['customer', 'deliveryMan', 'latestEditHistory']);

        if ($order->order_status == 'delivered') {
            return response()->json(['success' => 0, 'message' => 'order is already delivered.'], 200);
        }

        if ($request['status'] == 'delivered' && $this->customersCode->isMissingOn($order)) {
            return response()->json(['success' => 0, 'message' => translate('enter_the_customers_delivery_code_first')], 200);
        }

        // The same question the panels and the seller apps ask about the order's money (D1-11): this move writes `payment_status` paid
        // and credits this courier. Under the default reading this channel answers what it always answered -- nothing. A courier cannot
        // record a payment, so what `one_rule` costs HERE is a prepaid order the office left unpaid sticking until the office clears it,
        // which is the half of that decision the owner is asked to weigh.
        if ($moneyFirst = WhenADeliveryNeedsItsMoneyFirst::refusalKey(channel: WhenADeliveryNeedsItsMoneyFirst::DELIVERY_MAN_APP, facts: new DeliveryMoneyFacts(
            statusIsDelivered: $request['status'] == 'delivered',
            paymentMethod: (string) $order->payment_method,
            paymentIsPaid: $order->payment_status == 'paid',
        ))) {
            return response()->json(['success' => 0, 'message' => WhoConfirmsAPayment::toldOutsideTheOffice(refusalKey: $moneyFirst, paymentMethod: $order['payment_method'])], 200);
        }

        // This move adds the balance of an edit to what was paid, so a balance that is not cash waits as the order itself does.
        if ($request['status'] == 'delivered' && WhoConfirmsAPayment::hasABalanceThatIsNotCash(order: $order)) {
            return response()->json(['success' => 0, 'message' => WhoConfirmsAPayment::waitForTheAdministration()], 200);
        }

        if ($blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order->id, newStatus: (string) $request['status'])) {
            return response()->json(['success' => 0, 'message' => $blockedReason], 200);
        }

        // The move to delivered IS the claim on what that move pays the courier (E-12, RF-04): the check above is a READ, and a courier
        // whose first tap was slow to answer taps again, so both passed it and both credited the wallet. A cancellation is claimed as well
        // where the owner has chosen that it pays its customer back (e:331). Every other status is written as it always was, because
        // repeating one of those pays nothing, and so is a cancellation that nothing was claimed for.
        $move = $this->cancellationRefund->claimAMoveThatPays(
            order: $order,
            status: (string) $request['status'],
            channel: WhenADeliveryNeedsItsMoneyFirst::DELIVERY_MAN_APP,
            andSet: ['cause' => $cause],
            courierId: (int) $deliveryMan['id'],
            onlyWhile: $request['status'] == 'delivered' && $this->customersCode->isAskedFor() ? TheCustomersDeliveryCode::ENTERED : [],
        );
        if ($move->closedMeanwhile) {
            return response()->json(['success' => 0, 'message' => translate('status_not_changeable_now')], 200);
        }
        if ($request['status'] == 'delivered' && !$move->claimed) {
            $blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order->id, newStatus: 'delivered');
            $order->refresh();
            if ($order->order_status != 'delivered' && $this->customersCode->isMissingOn($order)) {
                $blockedReason ??= translate('enter_the_customers_delivery_code_first');
            }

            return response()->json(['success' => 0, 'message' => $blockedReason ?? 'order is already delivered.'], 200);
        }
        if (!$move->claimed) {
            Order::where(['id' => $request['order_id'], 'delivery_man_id' => $deliveryMan['id']])->update([
                'order_status' => $request['status'],
                'cause' => $cause
            ]);
        }
        app(BnplOrderDesk::class)->afterTheMove(orderId: $order->id, status: $request['status']);

        if (isset($deliveryMan['id']) && $request['status'] == 'delivered') {
            Order::where(['id' => $request['order_id']])->update([
                'order_amount' => $order['order_amount'] + $order['edit_due_amount'],
                'payment_status' => 'paid',
                'edit_due_amount' => 0,
            ]);
            if ($order?->latestEditHistory) {
                OrderEditHistory::where(['id' => $order?->latestEditHistory?->id])->update([
                    'order_due_payment_status' => 'paid',
                    'order_due_payment_note' => 'Marked as paid by Delivery Man',
                ]);
            }

            $order = Order::with(['customer', 'deliveryMan', 'latestEditHistory'])
                ->where(['delivery_man_id' => $deliveryMan['id'], 'id' => $request['order_id']])->first();

            $cashInHand = 0;
            if ($order->payment_method == 'cash_on_delivery') {
                $cashInHand = $order->order_amount;
            } else {
                if (
                    $order?->latestEditHistory &&
                    $order?->latestEditHistory?->order_due_payment_status == 'paid' &&
                    $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery'
                ) {
                    $cashInHand += $order?->latestEditHistory?->order_due_amount ?? 0;
                }
            }

            // One write, under the wallet's own row lock, with the ledger row the courier's earnings are read from in the same
            // transaction: this surface moved the balance and filed nothing, so a delivery the courier completed themselves left the
            // books with a credit no row accounted for.
            app(DeliveryManWalletService::class)->creditTheDelivery(
                deliveryManId: $deliveryMan['id'],
                chargeInBaseMoney: $order->deliveryman_charge ?? 0,
                cashInHandInBaseMoney: $cashInHand,
                creditedBy: 'delivery_man',
                creditorId: $deliveryMan['id'],
                order: $order,
            );
        }
        if ($this->statusesThatTellTheBuyer->tellsTheBuyer((string) $request['status'])) {
            event(new OrderStatusEvent(key: $request['status'], type: 'customer', order: $order));
        }

        if ($request['status'] == 'canceled') {
            event(new OrderStatusEvent(key: 'canceled', type: 'delivery_man', order: $order));
        }

        OrderManager::getStockUpdateOnOrderStatusChange($order, $request['status']);

        app(PointsOfADelivery::class)->credit(
            channel: WhenADeliveryEarnsPoints::DELIVERY_MAN_APP,
            order: $order,
            isDelivered: $request['status'] == 'delivered',
            surface: 'delivery_man_app.update_order_status',
        );

        OrderManager::generateReferBonusForFirstOrder(orderId: $order['id']);

        if ($request['status'] == 'delivered' && $order['seller_id'] != null) {
            OrderManager::getWalletManageOnOrderStatusChange($order, 'delivery man');
            OrderDetail::where('order_id', $order->id)->update(
                ['delivery_status' => 'delivered', 'refund_started_at' => now()]
            );
        }

        $refEarningStatus = BusinessSetting::where('type', 'ref_earning_status')->first()->value ?? 0;
        $refEarningExchangeRate = BusinessSetting::where('type', 'ref_earning_exchange_rate')->first()->value ?? 0;

        $walletStatus = getWebConfig(name: 'wallet_status');
        if (!$order->is_guest && $walletStatus == 1 && $refEarningStatus == 1 && $request['status'] == 'delivered' && $order->payment_status == 'paid') {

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
                            site: WhatAReferralRewardPays::DELIVERY_MAN_APP,
                            setting: $refEarningExchangeRate,
                            reference: 'earned_by_referral',
                        ),
                        origin: LedgerOrigin::order(id: $order->id),
                    ),
                );
            }
        }
        self::add_order_status_history($order->id, $deliveryMan['id'], $request['status'], 'delivery_man', $request['cause']);
        return response()->json(['message' => $move->told('Order status updated successfully!')], 200);
    }

    public function update_expected_delivery(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'expected_delivery_date' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $d_man = $request['delivery_man'];
        $order = $this->orderAssignedTo(rider: $d_man, orderId: $request['order_id'], relations: ['deliveryMan']);

        if ($order->order_status == 'delivered') {
            return response()->json(['success' => 0, 'message' => 'order is already delivered.'], 200);
        }

        $order->expected_delivery_date = $request['expected_delivery_date'];
        $order->cause = $request['cause'];
        $order->save();
        CommonTrait::add_expected_delivery_date_history($order->id, $d_man['id'], $request['expected_delivery_date'], 'delivery_man', $request['cause']);

        OrderStatusEvent::dispatch('order_rescheduled_message', 'delivery_man', $order);

        return response()->json(['message' => 'Order status updated successfully!'], 200);
    }

    public function order_update_is_pause(Request $request) :JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'is_pause' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $deliveryMan = $request['delivery_man'];
        $order = $this->orderAssignedTo(rider: $deliveryMan, orderId: $request['order_id']);

        if ($order->order_status == 'delivered') {
            return response()->json(['success' => 0, 'message' => 'order is already delivered.'], 200);
        }

        $order->is_pause = $request['is_pause'];
        $order->cause = $request['cause'];
        $order->save();

        return response()->json(['message' => 'Order status updated successfully!'], 200);
    }

    public function get_order_details(Request $request): JsonResponse
    {
        $deliveryMan = $request['delivery_man'];
        $order = $this->orderAssignedTo(rider: $deliveryMan, orderId: $request['order_id'], relations: ['details' => function ($query) {
            return $query->with(['order' => function ($query) {
                return $query->with(['shippingAddress', 'customer', 'seller.shop']);
            }, 'latestEditHistory']);
        }, 'shippingAddress', 'customer', 'seller.shop', 'latestEditHistory']);

        $this->useSnapshotAddress(order: $order);
        $order->details->each(fn (OrderDetail $detail) => $this->useSnapshotAddress(order: $detail->order));

        $details = $order->details->map(function ($detail) use ($order) {
            $data = $detail->toArray();
            $data['is_pause'] = $order['is_pause'];
            $data['variation'] = is_array($data['variation']) ? $data['variation'] : json_decode($data['variation'], true);

            $product = is_array($data['product_details']) ? $data['product_details'] : json_decode($data['product_details'], true);
            $product['thumbnail_full_url'] = $detail?->productAllStatus?->thumbnail_full_url;
            $data['product_details'] = Helpers::product_data_formatting_for_json_data($product);

            return $data;
        });

        return response()->json($details, 200);
    }

    public function get_all_orders(Request $request): JsonResponse
    {
        $deliveryMan = $request['delivery_man'];

        $orders = Order::with(['shippingAddress', 'customer', 'seller.shop'])
            ->where(['delivery_man_id' => $deliveryMan->id])
            ->when(!empty($request->search), function ($query) use ($request, $deliveryMan) {
                $query->where(function ($query) use ($request, $deliveryMan) {
                    return $query->where('id', 'like', "%{$request['search']}%")
                        ->orWhere(function ($query) use ($request, $deliveryMan) {
                            return $query->whereHas('customer', function ($query) use ($request) {
                                return $query->where('phone', 'like', "%{$request['search']}%");
                            })->whereNotNull('delivery_man_id')->where(['delivery_man_id' => $deliveryMan->id]);
                        });
                });
            })
            ->when(isset($request['status']) && !empty($request['status']), function ($query) use ($request) {
                return $query->where('order_status', $request['status']);
            })
            ->when(isset($request['is_pause']) && in_array($request['is_pause'], [0, 1]), function ($query) use ($request) {
                return $query->where('is_pause', $request['is_pause']);
            })
            ->when(isset($request['date_type']) && $request['date_type'] == "today", function ($query) {
                return $query->whereDate('created_at', Carbon::today());
            })
            ->when(isset($request['date_type']) && $request['date_type'] == "this_week", function ($query) {
                $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            })
            ->when(isset($request['date_type']) && $request['date_type'] == "this_month", function ($query) {
                $query->whereMonth('created_at', Carbon::now()->month)
                    ->whereYear('created_at', Carbon::now()->year);
            })
            ->when(isset($request['date_type']) && $request['date_type'] == "this_year", function ($query) {
                $query->whereYear('created_at', Carbon::now()->year);
            })
            ->when(isset($request['date_type']) && $request['date_type'] == "custom_date" && !empty($request->start_date) && !empty($request->end_date), function ($query) use ($request) {
                $start_date = Carbon::parse($request['start_date'])->format('Y-m-d 00:00:00');
                $end_data = Carbon::parse($request['end_date'])->format('Y-m-d 23:59:59');

                return $query->whereBetween('created_at', [$start_date, $end_data]);
            })
            ->latest()->get();

        return response()->json($orders->each(fn (Order $order) => $this->useSnapshotAddress(order: $order)), 200);
    }

    public function getOrderItem(Request $request): JsonResponse
    {
        $order = $this->orderAssignedTo(rider: $request['delivery_man'], orderId: $request['id'], relations: ['shippingAddress', 'customer', 'seller.shop']);

        return response()->json($this->useSnapshotAddress(order: $order), 200);
    }

    public function get_last_location(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required'
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $order = $this->orderAssignedTo(rider: $request['delivery_man'], orderId: $request['order_id']);

        return response()->json(DeliveryHistory::where(['order_id' => $order->id])->latest()->first(), 200);
    }

    public function order_payment_status_update(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_status' => 'required|in:paid'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $deliveryMan = $request['delivery_man'];
        $assigned = $this->orderAssignedTo(rider: $deliveryMan, orderId: $request['order_id']);

        $refusal = DB::transaction(function () use ($assigned, $deliveryMan): ?string {
            $held = Order::query()->lockForUpdate()->findOrFail($assigned->id);
            if ($this->customersCode->isMissingOn($held)) {
                return translate('enter_the_customers_delivery_code_first');
            }
            if ($refusal = WhoConfirmsAPayment::refusal(order: $held)) {
                return $refusal;
            }

            app(WhoConfirmsAPayment::class)->recordAllThatWasOpen(
                orderId: $held->id,
                note: 'Marked as paid by deliveryman',
                by: ['type' => 'delivery_man', 'id' => $deliveryMan['id'], 'name' => trim(($deliveryMan['f_name'] ?? '') . ' ' . ($deliveryMan['l_name'] ?? ''))],
            );

            return null;
        });

        if ($refusal !== null) {
            return response()->json(['message' => $refusal, 'errors' => [['code' => 'order', 'message' => $refusal]]], 403);
        }

        return response()->json(['message' => translate('Payment status updated')], 200);
    }

    public function update_fcm_token(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $deliveryMan = $request['delivery_man'];
        DeliveryMan::where(['id' => $deliveryMan['id']])->update([
            'fcm_token' => $request['fcm_token']
        ]);

        return response()->json(['message' => 'successfully updated!'], 200);
    }

    public function delivery_wise_earned(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page: PagedList::SIZE_RULES and PagedList::PAGE_RULES. Asked for alone, both reach
            // ->paginate() unchecked, where a word is a TypeError and a page size below zero is a bare OFFSET no engine parses.
            'offset' => PagedList::PAGE_RULES,
            'limit' => PagedList::SIZE_RULES,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        $dateType = $request['type'] ?? "all";
        $delivery_man = $request->delivery_man;

        $order = Order::with(['seller.shop', 'customer'])->where(['delivery_man_id' => $delivery_man->id, 'payment_status' => 'paid']);

        if (isset($request->start_date) && isset($request->end_date)) {
            $start_date = Carbon::parse($request['start_date'])->format('Y-m-d 00:00:00');
            $end_data = Carbon::parse($request['end_date'])->format('Y-m-d 23:59:59');

            $order->whereBetween('updated_at', [$start_date, $end_data]);
        } elseif ($dateType == 'TodayEarn') {
            $start_time = Carbon::now()->startOfDay()->format('Y-m-d H:i:s');
            $end_time = Carbon::now()->endOfDay()->format('Y-m-d H:i:s');

            $order->whereBetween('created_at', [$start_time, $end_time]);
        } elseif ($dateType == 'ThisWeekEarn') {
            $start_date = Carbon::now()->startOfWeek()->format('Y-m-d H:i:s');
            $end_data = Carbon::now()->endOfWeek()->format('Y-m-d H:i:s');

            $order->whereBetween('created_at', [$start_date, $end_data]);
        } elseif ($dateType == 'ThisMonthEarn') {
            $start_date = date('Y-m-01 00:00:00');
            $end_data = date('Y-m-t 23:59:59');

            $order->whereBetween('created_at', [$start_date, $end_data]);
        }

        $orders = $order->latest()->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data['total_size'] = $orders->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['orders'] = $orders->items();
        return response()->json($data, 200);

    }

    public function search(Request $request):JsonResponse
    {

        $delivery_man = $request['delivery_man'];
        $order = Order::where('id', 'like', '%' . $request->input('search') . '%')
            ->where('delivery_man_id', $delivery_man->id)->get();

        if (empty(json_decode($order))) {
            $terms = explode(" ", $request->input('search'));

            $users = User::where(function ($query) use ($terms) {
                foreach ($terms as $term) {
                    $query->orWhere('f_name', 'like', '%' . $term . '%')
                        ->orWhere('l_name', 'like', '%' . $term . '%');
                }
            })->pluck('id');

            $order = Order::ownedByCustomers(customerIds: $users)->where('delivery_man_id', $delivery_man->id)->get();

            if (!empty(json_decode($order))) {
                return response()->json($order, 200);
            }
            return response()->json('No Result Found', 400);
        }

        return response()->json($order, 200);

    }

    public function profile_dashboard_counts(Request $request):JsonResponse
    {
        $delivery_man = $request['delivery_man'];
        $orders = Order::where('delivery_man_id', $delivery_man->id);
        $data = DeliverymanWallet::where('delivery_man_id', $delivery_man->id)->first();

        $data['total_delivery_count'] = $orders->count();
        $data['delivered_orders'] = $orders->where('order_status', 'delivered')->count();

        foreach (app(DeliveryManBalanceService::class)->forAnApp(deliveryManId: $delivery_man->id) as $field => $perCurrency) {
            $data[$field] = $perCurrency;
        }

        return response()->json($data);
    }

    public function change_status(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required'
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        $delivery_man = $request['delivery_man'];
        $delivery_man = DeliveryMan::find($delivery_man->id);
        // Whether they are on duty is the rider's to say. Whether they may work (`is_active`) is said by the shop alone.
        $delivery_man->is_online = $request->status;

        if ($delivery_man->save()) {
            return response()->json('Status changed successfully', 200);
        } else {
            return response()->json('Status change failed!', 403);
        }
    }

    public function update_info(DeliveryManUpdateInfoRequest $request):JsonResponse
    {
        $delivery_man = DeliveryMan::find($request['delivery_man']->id);
        $image = $request->file('image');
        if ($image != null) {
            $imageName = ImageManager::update('delivery-man/', $delivery_man->image, 'webp', $request->file('image'));
        } else {
            $imageName = $delivery_man->image;
        }

        $delivery_man->f_name = $request['f_name'];
        $delivery_man->l_name = $request['l_name'];
        $delivery_man->address = $request['address'];
        $delivery_man->image = $imageName;
        if (!empty($request->password)) {
            $delivery_man->password = bcrypt(str_replace(' ', '', $request['password']));
            $delivery_man->keepsTheirSignIn = true;
        }

        if ($delivery_man->save()) {
            return response()->json(['message' => translate('profile_updated_successfully')], 200);
        } else {
            return response()->json(['message' => translate('Profile update failed!'), 403]);
        }
    }

    public function bank_info(Request $request):JsonResponse
    {
        $delivery_man = $request['delivery_man'];
        $delivery_man->bank_name = $request->bank_name;
        $delivery_man->branch = $request->branch;
        $delivery_man->account_no = $request->account_no;
        $delivery_man->holder_name = $request->holder_name;

        if ($delivery_man->save()) {
            return response()->json(['message' => translate('Bank Info updated successfully')], 200);
        } else {
            return response()->json(['message' => translate('Bank Info update failed!'), 403]);
        }
    }

    public function collected_cash_history(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page: PagedList::SIZE_RULES and PagedList::PAGE_RULES. Asked for alone, both reach
            // ->paginate() unchecked, where a word is a TypeError and a page size below zero is a bare OFFSET no engine parses.
            'offset' => PagedList::PAGE_RULES,
            'limit' => PagedList::SIZE_RULES,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $dateType = $request->type;
        $delivery_man_id = $request['delivery_man']->id;

        $collect_cash_history = DeliveryManTransaction::where(['delivery_man_id' => $delivery_man_id, 'transaction_type' => 'cash_in_hand']);

        if (isset($request->start_date) && isset($request->end_date)) {
            $start_date = Carbon::parse($request['start_date'])->format('Y-m-d 00:00:00');
            $end_data = Carbon::parse($request['end_date'])->format('Y-m-d 23:59:59');

            $collect_cash_history->whereBetween('created_at', [$start_date, $end_data]);
        } elseif ($dateType == 'TodayPaid') {
            $start_time = Carbon::now()->startOfDay()->format('Y-m-d H:i:s');
            $end_time = Carbon::now()->endOfDay()->format('Y-m-d H:i:s');

            $collect_cash_history->whereBetween('created_at', [$start_time, $end_time]);
        } elseif ($dateType == 'ThisWeekPaid') {
            $start_date = Carbon::now()->startOfWeek()->format('Y-m-d H:i:s');
            $end_data = Carbon::now()->endOfWeek()->format('Y-m-d H:i:s');

            $collect_cash_history->whereBetween('created_at', [$start_date, $end_data]);
        } elseif ($dateType == 'ThisMonthPaid') {
            $start_date = date('Y-m-01 00:00:00');
            $end_data = date('Y-m-t 23:59:59');

            $collect_cash_history->whereBetween('created_at', [$start_date, $end_data]);
        }
        $collect_cash_history = $collect_cash_history->latest()->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $collect_cash_history->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['deposit'] = $collect_cash_history->items();
        $data += app(DeliveryManBalanceService::class)->forAnApp(deliveryManId: $delivery_man_id);

        return response()->json($data, 200);
    }

    public function emergency_contact_list(Request $request)
    {

        $list = EmergencyContact::where(['user_id' => $request['delivery_man']->seller_id, 'status' => 1])->get();
        $data = array();
        $data['contact_list'] = $list;

        return response()->json($data, 200);
    }

    public function review_list(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $dm = $request['delivery_man'];

        $reviews = Review::with(['customer', 'order', 'reply'])
            ->when($request->is_saved, function ($query) use ($request) {
                $query->where('is_saved', 1);
            })
            ->where('delivery_man_id', $dm->id)
            ->latest('updated_at')
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $reviews->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['review'] = $reviews->items();

        return response()->json($data, 200);
    }

    public function is_online(Request $request):JsonResponse
    {
        $dm = $request['delivery_man'];
        $delivery_man = '';
        if ($request->is_online == '0') {
            $delivery_man = DeliveryMan::whereHas('orders', function ($query) {
                $query->where(['order_status' => 'out_for_delivery', 'is_pause' => 0]);
            })->find($request['delivery_man']->id);
        }

        if ($request->is_online == '0' && $delivery_man) {
            return response()->json(["message" => translate("You have ongoing order. You can't go offline now!")], 403);
        } else {
            $dm->is_online = $request->is_online;
            $dm->save();
            return response()->json(["message" => translate("update_successfully")], 200);
        }
    }

    public function get_all_notification(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $notifications = DeliverymanNotification::with('order')
            ->where(['delivery_man_id' => $request['delivery_man']->id])
            ->orderBy('id', 'desc')
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $notifications->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['notifications'] = $notifications->items();

        return response()->json($data, 200);
    }

    public function distance_api(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'origin_lat' => 'required',
            'origin_lng' => 'required',
            'destination_lat' => 'required',
            'destination_lng' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $api_key = getWebConfig(name: 'map_api_key_server');

        $response = Http::get('https://maps.googleapis.com/maps/api/distancematrix/json?origins=' . $request['origin_lat'] . ',' . $request['origin_lng'] . '&destinations=' . $request['destination_lat'] . ',' . $request['destination_lng'] . '&key=' . $api_key);

        return response()->json($response->json(), 200);
    }

    public function is_saved(Request $request):JsonResponse
    {
        $dm = $request['delivery_man'];
        $get_review = Review::where(['id' => $request->review_id, 'delivery_man_id' => $dm->id])->first();

        if (!$get_review) {
            return response()->json([
                'errors' => [[
                    'code' => 'review',
                    'message' => translate('not_found')]
                ]], 404);
        }
        $get_review->is_saved = $request->is_saved;

        if ($get_review->save()) {
            return response()->json(['message' => translate('update_successfully')], 200);

        }
        return response()->json([
            'errors' => [[
                'code' => 'update',
                'message' => translate('failed')]
            ]], 403);

    }

    /** Dellivery man order verification */
    public function verify_order_delivery_otp(Request $request):JsonResponse
    {
        $order = $this->orderAssignedTo(rider: $request['delivery_man'], orderId: $request['order_id']);

        return match ($this->customersCode->enter(order: $order, typed: $request['verification_code'])) {
            DeliveryCodeAnswer::Right => response()->json(['message' => translate('OTP_verified_successfully')], 200),
            DeliveryCodeAnswer::Wrong => response()->json(['message' => translate('invalid_otp')], 403),
            DeliveryCodeAnswer::TooManyWrongCodes => response()->json(['message' => translate('Too_Many_Requests')], 429),
        };
    }

    /**Order Delivery verification */
    public function order_delivery_verification(DeliveryManOrderDeliveryVerificationRequest $request):JsonResponse
    {
        $order = $this->orderAssignedTo(rider: $request['delivery_man'], orderId: $request['order_id']);

        if($request->has('image')){
            foreach ($request->file('image') as $key => $img) {
                $data = [
                    'order_id' => $order->id,
                    'image' => ImageManager::upload('delivery-man/verification-image/', 'webp', $img),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                OrderDeliveryVerification::create($data);
            }
        }


        return response()->json(['message' => 'successfully_uploaded'], 200);
    }

    /** Resend OTP Verification */
    public function resend_verification_code(Request $request):JsonResponse
    {
        $order = $this->orderAssignedTo(rider: $request['delivery_man'], orderId: $request['order_id'], relations: ['customer']);

        $fcm_token = $order->customer->cm_firebase_token ?? null;
        $canBeSent = !$order->is_guest && $fcm_token;
        // A code the customer already has is not taken from them for one that nobody can be told.
        if ($canBeSent || $this->customersCode->codeOf($order) === null) {
            $verification_code = $this->customersCode->replace($order);
        }
        if ($canBeSent) {
            $data = [
                'title' => translate('order_verification_code'),
                'description' => translate('order_verification_code') . ' ' . $verification_code,
                'order_id' => $order->id,
                'image' => '',
                'type' => 'order'
            ];
            Helpers::send_push_notif_to_device($fcm_token, $data);
            return response()->json(['message' => 'successfully send verification code'], 200);
        } else {
            return response()->json(['message' => translate('the_code_could_not_be_sent_the_customer_finds_it_on_the_page_of_the_order')], 403);
        }
    }

    public function language_change(Request $request):JsonResponse
    {
        $delivery_man = $request->delivery_man;
        $delivery_man->app_language = LanguageOfAFolder::inThisShop($request->current_language);
        $delivery_man->save();

        return response()->json(['message' => 'Successfully change'], 200);
    }
}

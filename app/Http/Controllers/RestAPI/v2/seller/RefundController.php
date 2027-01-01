<?php

namespace App\Http\Controllers\RestAPI\v2\seller;

use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Enums\LedgerActor;
use App\Events\OrderStatusEvent;
use App\Exceptions\OrderPaidBackByItsCancellationException;
use App\Http\Controllers\Controller;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\RefundStatus;
use App\Models\User;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Refund\MarkingARefundRequestPaid;
use App\Services\Refund\PiecesOfALine;
use App\Services\Storefront\LedgerOrigin;
use App\Traits\SellerOwnedRecords;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    use SellerOwnedRecords;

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
        $refund_list = RefundRequest::with(['customer', 'product', 'orderDetails'])->whereHas('order', function ($query) use ($seller) {
            $query->where('seller_is', 'seller')->where('seller_id', $seller['id']);
        });

        if ($request->has('search')) {
            $key = searchTerms($request['search']);
            $refund_list = $refund_list->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('order_id', 'like', "%{$value}%");
                }
            });
        }

        return response()->json($refund_list->latest()->get());
    }

    public function refund_details(Request $request) : JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }
        $order_details = OrderDetail::ofSeller(sellerId: $seller['id'])->find($request->order_details_id);
        if (!$order_details) {
            return $this->recordNotFound(code: 'order-details', message: 'not_found');
        }
        $refund_request = RefundRequest::with('refundStatus')->where('order_details_id',$request->order_details_id)->get();

            $order = Order::find($order_details->order_id);

            // The subtotal and the line's share of the coupon come from the one reader, as v3's own refund_details already
            // takes them: the copy that stood here divided the order's product total without asking whether it was zero.
            $data = [];
            $refundDetailsSummery = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']);
            $subtotal = $refundDetailsSummery['sub_total'];
            $coupon_discount = $refundDetailsSummery['coupon_discount'];

            $data['product_price'] = $order_details->price;
            $data['quntity'] = $order_details->qty;
            $data['product_total_discount'] = $order_details->discount;
            $data['product_total_tax'] = $order_details->tax;
            $data['subtotal'] = $subtotal;
            $data['coupon_discount'] = $coupon_discount;
            $data['cashier_discount'] = $refundDetailsSummery['cashier_discount'];
            $data['refund_amount'] = $subtotal - $coupon_discount - $refundDetailsSummery['cashier_discount'];
            $data['refund_request'] = $refund_request;
            $data['deliveryman_details']= DeliveryMan::find($order->delivery_man_id);

            return response()->json($data, 200);


    }

    public function refund_status_update(Request $request): JsonResponse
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
            // The word goes straight into refund_requests.status below: RefundRequest::STATUSES, which both panels have asked
            // for since the first commit and this route never did.
            'refund_status' => ['required', Rule::in(RefundRequest::STATUSES)],
            'refund_request_id' => 'required',
            'note'=>'required',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $refund = RefundRequest::whereHas('order', function ($query) use($data) {
                                    $query->where('seller_is', 'seller')->where('seller_id',$data['data']['id']);
                                })->find($request->refund_request_id);

        if (!$refund) {
            return response()->json(['errors' => [
                ['code' => 'refund', 'message' => translate('refund_request_not_found')],
            ]], 404);
        }

        $user = User::find($refund->customer_id);

        $loyalty_point_status = getWebConfig(name: 'loyalty_point_status');

        // The points a refund takes back are the ones the order line was GRANTED, which is what both panels read. This route
        // recomputed the line from today's `loyalty_point_item_purchase_point` setting instead, so once that setting changes the
        // figure judged here stops being the figure that was credited. Same read as the v3 route, through the one service.
        $reward = app(TheOrdersLoyaltyReward::class);
        $rewardRow = $reward->rowForOrderLine($refund->order_details_id);
        $loyalty_point = app(PiecesOfALine::class)->pointsOf(refund: $refund, pointsOfTheLine: $reward->pointsOfTheLine($rewardRow));

        // `refunded` as well as `approved`, as both panels have always asked: `refunded` is the word that moves the points.
        if ($user && WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $refund->order_id), wanted: $loyalty_point)
            && in_array($request->refund_status, ['approved', 'refunded'], true))
        {
            return response()->json(['message' => translate('customer_has_not_sufficient_loyalty_point_to_take_refund_for_this_order')],302);
        }

        if($refund->change_by =='admin'){

            return response()->json(['message'=>translate('refunded_status_can_not_be_changed') . '!! ' . translate('admin_already_changed_the_status') . ': ' . translate($refund->status)],302);
        }
        if ($request->refund_status == 'refunded' && app(BnplOrderDesk::class)->isThePlatformsToRefund($refund)) {
            return response()->json(['message' => translate('this_order_was_paid_later_so_the_platform_sends_its_money_back')], 302);
        }
        if (in_array($request->refund_status, ['refunded', 'rejected'], true) && app(RefundsAtTheDesk::class)->isThePlatformsToSend($refund, $request->refund_status)) {
            return response()->json(['message' => translate('this_order_was_paid_through_the_platform_so_only_the_platform_sends_its_money_back')], 302);
        }
        if($refund->status != 'refunded')
        {
            $order_details = OrderDetail::find($refund->order_details_id);

            // The request, the points, the line and its history are one decision, and `refunded` is claimed before any of them: once, and on
            // no order whose cancellation has already paid the customer back (e:331).
            $decide = function () use ($request, $refund, $order_details, $loyalty_point, $loyalty_point_status, $data): bool {
                if (!app(MarkingARefundRequestPaid::class)->mayDecide(status: $request->refund_status, refundId: $refund->id, orderId: $refund->order_id, byTheShop: true)) {
                    return false;
                }

                $refund_status = new RefundStatus;
                $refund_status->refund_request_id = $refund->id;
                $refund_status->change_by = 'seller';
                $refund_status->change_by_id = $data['data']['id'];
                $refund_status->status = $request->refund_status;

                if($request->refund_status == 'pending')
                {
                    $order_details->refund_request = 1;
                }
                elseif($request->refund_status == 'approved')
                {
                    $order_details->refund_request = 2;
                    $refund->approved_note = $request->note;

                    $refund_status->message = $request->note;
                }
                elseif($request->refund_status == 'rejected')
                {
                    $order_details->refund_request = 3;
                    $refund->rejected_note = $request->note;

                    $refund_status->message = $request->note;
                }
                elseif($request->refund_status == 'refunded')
                {
                    // The fourth word of RefundRequest::STATUSES had no branch here either, so a settled refund left
                    // `order_details.refund_request` at whatever it already was while the request itself said refunded. Both panels have
                    // mapped it to 4 since the first commit.
                    $order_details->refund_request = 4;

                    // And the points the refund takes back were never taken. Posted through the one writer that holds the customer's row
                    // lock, exactly as the vendor panel posts it for the same actor: `refund_order` is a DEBIT and
                    // `WhenARefundWouldTakePointsBelowZero` already keeps the balance off the floor.
                    if ($loyalty_point > 0 && $loyalty_point_status == 1) {
                        app(LoyaltyPointTransactionRepositoryInterface::class)->addLoyaltyPointTransaction(
                            userId: $refund->customer_id,
                            reference: $refund->order_id,
                            amount: $loyalty_point,
                            transactionType: 'refund_order',
                            origin: LedgerOrigin::refund(id: $refund->id, by: LedgerActor::Seller),
                        );
                    }
                }

                $order_details->save();

                $refund->status = $request->refund_status;
                $refund->change_by = 'seller';
                $refund->save();
                $refund_status->save();

                return true;
            };

            try {
                $decided = DB::transaction($decide);
            } catch (OrderPaidBackByItsCancellationException) {
                return response()->json(['message' => translate('the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again')], 302);
            }

            if (!$decided) {
                return response()->json(['message' => translate('refunded_status_can_not_be_changed') . '!!'], 302);
            }

            // Approving a refund on a physical product means goods are coming back. `ReturnLogisticsService` was written to open that
            // return "from whichever surface approved it" and this route was not one of them, so a refund approved from the older seller
            // app gave the money back and quietly lost the units: nothing recorded the return, so nothing ever restocked them -- and
            // `change_by` is now `seller`, which means no surface will reopen the decision afterwards.
            if ($request->refund_status == 'approved') {
                app(ReturnLogisticsService::class)->openForApprovedRefund(
                    refund: $refund,
                    orderDetails: $order_details,
                    sellerId: $data['data']['id'],
                );
            }

            $order = Order::find($refund->order_id);
            if ($request->refund_status == 'refunded') {
                OrderStatusEvent::dispatch('order_refunded_message', 'customer', $order);
            } elseif ($request->refund_status == 'rejected') {
                OrderStatusEvent::dispatch('refund_request_canceled_message', 'customer', $order);
            }

            return response()->json(['message'=>'refund status updated successfully!'], 200);

        }else{
            return response()->json(['message'=>translate('refunded_status_can_not_be_changed') . '!!'],302);
        }

    }
}

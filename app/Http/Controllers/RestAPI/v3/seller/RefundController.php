<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Events\RefundEvent;
use App\Exceptions\OrderPaidBackByItsCancellationException;
use App\Http\Controllers\Controller;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Models\RefundStatus;
use App\Models\User;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\MarketBalanceReader;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Enums\LedgerActor;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Refund\MarkingARefundRequestPaid;

/**
 * A customer's refund request, from the seller's side.
 *
 * A refund request carries no market of its own — the order it reverses does, exactly as a return authorisation does. So every
 * finder here goes through `narrowByOrder()`, and for the same reason the returns family does (K-09): without it a token granted
 * one market was refused `orders/103` and then **approved the refund on that order**, wrote `refund_statuses`, and read the whole
 * record back out of `refund/list` — a money decision on a market the token cannot read.
 */
class RefundController extends Controller
{
    public function __construct(private readonly SellerMarketScope $markets, private readonly MarkingARefundRequestPaid $markingPaid)
    {
    }

    public function list(Request $request):JsonResponse
    {
        $seller = $request->seller;

        $startDate = null;
        $endDate = null;
        if (isset($request['date_type']) && $request['date_type'] == 'custom_date') {
            if (isset($request['start_date']) && !is_null($request['start_date']) && isset($request['end_date']) && !is_null($request['end_date'])) {
                $startFormatted = \Carbon\Carbon::parse($request['start_date'])->format('m/d/Y');
                $endFormatted = \Carbon\Carbon::parse($request['end_date'])->format('m/d/Y');
                $dateRange = $startFormatted . ' - ' . $endFormatted;
            } else {
                $dateRange = now()->subDays(6)->format('m/d/Y') . ' - ' . now()->format('m/d/Y');
            }

            list($startDate, $endDate) = explode(' - ', $dateRange);
            $startDate = Carbon::createFromFormat('m/d/Y', trim($startDate));
            $endDate = Carbon::createFromFormat('m/d/Y', trim($endDate));
            $startDate = $startDate->startOfDay();
            $endDate = $endDate->endOfDay();
        }

        $refund_list = $this->narrowToTheSellersGrantedOrders(RefundRequest::with('customer', 'product', 'orderDetails')
            ->with(['order' => function ($query) {
                $query->select($this->whatAnOrderTellsOfItsRefund());
            }]), $seller['id'])
            ->when($request['search'], function ($query) use ($request) {
                $key = searchTerms($request['search']);
                foreach ($key as $value) {
                    $query->where('order_id', 'like', "%{$value}%");
                }
            })
            ->when(isset($request['date_type']) && $request['date_type'] == 'this_year', function ($query) {
                return $query->whereYear('created_at', date('Y'));
            })
            ->when(isset($request['date_type']) && $request['date_type'] == 'this_month', function ($query) {
                return $query->whereMonth('created_at', date('m'))
                    ->whereYear('created_at', date('Y'));
            })
            ->when(isset($request['date_type']) && $request['date_type'] == 'this_week', function ($query) {
                return $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            })
            ->when(isset($request['date_type']) && $request['date_type'] == 'today', function ($query) {
                return $query->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()]);
            })
            ->when(isset($request['date_type']) && $request['date_type'] == 'custom_date' && !empty($startDate) && !empty($endDate), function ($query) use ($startDate, $endDate) {
                return $query->whereBetween('created_at', [$startDate, $endDate]);
            })
            ->latest()->get();
        return response()->json($refund_list);
    }

    public function getSingleItem(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $refundList = $this->narrowToTheSellersGrantedOrders(RefundRequest::with('customer', 'product', 'orderDetails')
            ->with(['order' => function ($query) {
                $query->select($this->whatAnOrderTellsOfItsRefund());
            }]), $seller['id'])
            ->where('id', $request['id'])
            ->first();

        return response()->json($refundList);
    }

    public function refund_details(Request $request):JsonResponse
    {
        $seller = $request->seller;
        // Ownership: scope the order line to this seller so one seller can't read another's line/refund detail -- `ofSeller`
        // and not a bare seller_id, because an in-house line can carry this seller's id. And to the markets the token was
        // granted (K-09): the line's market is its order's.
        $order_details = $this->markets->narrowByOrder(OrderDetail::ofSeller(sellerId: $seller['id']))
            ->find($request->order_details_id);
        if (!$order_details) {
            return response()->json(['errors' => [['code' => 'order-details', 'message' => translate('not_found')]]], 404);
        }
        $refund_request = RefundRequest::with('refundStatus')->where('order_details_id', $request->order_details_id)->get();

        $order = Order::find($order_details->order_id);


        $data = [];
        $subtotal = ($order_details->price * $order_details->qty) - $order_details->discount + $order_details->tax;
        $refundDetailsSummery = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']);

        $data['data'] = $seller;
        $data['product_price'] = $order_details->price;
        $data['quntity'] = $order_details->qty;
        $data['product_total_discount'] = $order_details->discount;
        $data['product_total_tax'] = $order_details->tax;
        $data['subtotal'] = $subtotal;
        $data['coupon_discount'] = $refundDetailsSummery['coupon_discount'];
        $data['refund_amount'] = $refundDetailsSummery['total_refundable_amount'];
        $data['refund_request'] = $refund_request;
        $data['referral_discount'] = $refundDetailsSummery['referral_discount'];
        $data['cashier_discount'] = $refundDetailsSummery['cashier_discount'];
        $data['deliveryman_details'] = DeliveryMan::find($order->delivery_man_id);

        return response()->json($data, 200);


    }

    public function refund_status_update(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $validator = Validator::make($request->all(), [
            // The word goes straight into refund_requests.status below: RefundRequest::STATUSES, which both panels have asked
            // for since the first commit and this route never did.
            'refund_status' => ['required', Rule::in(RefundRequest::STATUSES)],
            'refund_request_id' => 'required',
            'note' => 'required_if:refund_status,rejected',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $refund = $this->narrowToTheSellersGrantedOrders(RefundRequest::query(), $seller['id'])
            ->find($request->refund_request_id);

        // Answered rather than fataled. A refund id belonging to another seller — or to nothing at
        // all — used to reach the next line and die on a null, so a cross-tenant probe got a 500 HTML
        // page instead of a not-found.
        if (!$refund) {
            return response()->json(['errors' => [
                ['code' => 'refund', 'message' => translate('refund_request_not_found')],
            ]], 404);
        }

        $user = User::find($refund->customer_id);

        $loyalty_point_status = getWebConfig(name: 'loyalty_point_status');

        // The points a refund takes back are the ones the order line was GRANTED, which is what both panels read through
        // `OrderDetailsRewardRepository`. This route asked `CustomerManager::countLoyaltyPointForAmount()` instead, which recomputes
        // the line from today's `loyalty_point_item_purchase_point` setting -- so after the setting ever changes, the figure judged
        // here is not the figure that was credited, and the figure taken back would not be either.
        $reward = app(TheOrdersLoyaltyReward::class);
        $rewardRow = $reward->rowForOrderLine($refund->order_details_id);
        $loyalty_point = $reward->pointsOfTheLine($rewardRow);

        // The panels refuse on `refunded` as well as `approved`: a refund that cannot take its points back is the same problem
        // whichever of the two words carries it, and `refunded` is the word that actually moves them.
        if (WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $refund->order_id), wanted: $loyalty_point)
            && in_array($request->refund_status, ['approved', 'refunded'], true)) {
            return response()->json(['message' => 'Customer has not sufficient loyalty point to take refund for this order'], 403);
        }

        if ($refund->change_by == 'admin') {

            return response()->json(['message' => 'refunded status can not be changed!! Admin already changed the status : ' . $refund->status . '!!'], 403);
        }
        if ($request->refund_status == 'refunded' && app(BnplOrderDesk::class)->isThePlatformsToRefund($refund)) {
            return response()->json(['message' => translate('this_order_was_paid_later_so_the_platform_sends_its_money_back')], 403);
        }
        if ($refund->status != 'refunded') {
            $orderDetails = OrderDetail::find($refund->order_details_id);

            // The request, the points, the line and its history are one decision, and `refunded` is claimed before any of them: once, and on
            // no order whose cancellation has already paid the customer back (e:331).
            $decide = function () use ($request, $refund, $orderDetails, $loyalty_point, $loyalty_point_status, $seller): bool {
                if (!$this->markingPaid->mayDecide(status: $request->refund_status, refundId: $refund->id, orderId: $refund->order_id, byTheShop: true)) {
                    return false;
                }

                $refund_status = new RefundStatus;
                $refund_status->refund_request_id = $refund->id;
                $refund_status->change_by = 'seller';
                $refund_status->change_by_id = $seller['id'];
                $refund_status->status = $request->refund_status;

                if ($request->refund_status == 'pending') {
                    $orderDetails->refund_request = 1;
                } elseif ($request->refund_status == 'approved') {
                    $orderDetails->refund_request = 2;
                    $refund->approved_note = $request->note;

                    $refund_status->message = $request->note;
                } elseif ($request->refund_status == 'rejected') {
                    $orderDetails->refund_request = 3;
                    $refund->rejected_note = $request->note;

                    $refund_status->message = $request->note;
                } elseif ($request->refund_status == 'refunded') {
                    // The fourth word of `RefundRequest::STATUSES` had no branch here at all, so the one word that settles a refund left
                    // `order_details.refund_request` at whatever it already was -- and the line went on reading as pending or approved on
                    // every screen and report that asks that column, while the refund request itself said refunded. Both panels have
                    // mapped it to 4 since the first commit (`Vendor/RefundController`'s $statusMapping, and the admin panel's
                    // `RefundStatusService::getRefundStatusProcessData`).
                    $orderDetails->refund_request = 4;

                    // And the points the refund takes back were never taken. The panels post the debit here, from the recorded grant,
                    // through the one writer that holds the customer's row lock; `refund_order` is in CustomerPointsWriter::DEBITS and
                    // `WhenARefundWouldTakePointsBelowZero` already keeps the balance off the floor, so this adds no new money decision --
                    // it is the decision the vendor panel already takes for the same actor, on the surface that was missing it.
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

                $orderDetails->save();

                $refund->status = $request->refund_status;
                $refund->change_by = 'seller';
                $refund->save();
                $refund_status->save();

                return true;
            };

            try {
                $decided = DB::transaction($decide);
            } catch (OrderPaidBackByItsCancellationException) {
                return response()->json(['message' => translate('the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again')], 403);
            }

            if (!$decided) {
                return response()->json(['message' => 'refunded status can not be changed!!'], 403);
            }

            $order = Order::find($refund->order_id);

            // Approving a refund on a physical product means goods are coming back. Nothing recorded
            // that before, so nothing ever restocked them: the seller gave back the money and quietly
            // lost the units too. Opening the return here is what closes that loop — and it is
            // idempotent on the refund, so approving twice does not create a second one.
            if ($request->refund_status === 'approved') {
                app(ReturnLogisticsService::class)->openForApprovedRefund(
                    refund: $refund,
                    orderDetails: $orderDetails,
                    sellerId: $seller['id'],
                );
            }

            event(new RefundEvent(status: $request['refund_status'], order: $order, refund: $refund, orderDetails: $orderDetails));
            return response()->json(['message' => 'refund status updated successfully!'], 200);
        } else {
            return response()->json(['message' => 'refunded status can not be changed!!'], 403);
        }

    }

    /** @return list<string> the money of the sale with it: a list may hold the refunds of several markets */
    private function whatAnOrderTellsOfItsRefund(): array
    {
        return ['id', 'payment_method', ...(Schema::hasColumns('orders', ['currency_code', 'currency_rate']) ? ['currency_code', 'currency_rate'] : [])];
    }

    /**
     * The refund requests of this seller's own orders, held to the markets the token was granted.
     *
     * Ownership stays where it was — a request whose order belongs to another shop is not this shop's — and the market bound is
     * the order list's own bound asked of the refund's `order_id`, so the refund family cannot answer an order the list refuses.
     */
    private function narrowToTheSellersGrantedOrders(Builder $refunds, int|string $sellerId): Builder
    {
        return $this->markets->narrowByOrder($refunds->whereHas(
            'order',
            fn (Builder $order): Builder => $order->where('seller_is', 'seller')->where('seller_id', $sellerId),
        ));
    }
}

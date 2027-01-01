<?php

namespace App\Http\Controllers\Vendor;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\OrderDetailsRewardsRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\RefundRequestRepositoryInterface;
use App\Contracts\Repositories\RefundStatusRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\ExportFileNames\Admin\RefundRequest as RefundRequestExportFile;
use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Vendor\Refund;
use App\Events\RefundEvent;
use App\Exceptions\OrderPaidBackByItsCancellationException;
use App\Exports\RefundRequestExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\RefundStatusRequest;
use App\Models\Order;
use App\Repositories\VendorRepository;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Panel\OrderOfAList;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Refund\MarkingARefundRequestPaid;
use App\Services\Refund\PiecesOfALine;
use App\Services\Refund\RoadOfRefunds;
use App\Services\RefundStatusService;
use App\Services\Storefront\LedgerOrigin;
use App\Traits\CustomerTrait;
use App\Utils\OrderManager;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RefundController extends BaseController
{
    use CustomerTrait;

    public function __construct(
        private readonly RefundRequestRepositoryInterface       $refundRequestRepo,
        private readonly CustomerRepositoryInterface            $customerRepo,
        private readonly OrderDetailRepositoryInterface         $orderDetailRepo,
        private readonly RefundStatusRepositoryInterface        $refundStatusRepo,
        private readonly RefundStatusService                    $refundStatusService,
        private readonly OrderRepositoryInterface               $orderRepo,
        private readonly VendorRepositoryInterface              $vendorRepo,
        private readonly OrderDetailsRewardsRepositoryInterface $orderDetailsRewardsRepo,
        // Used when a refund settles an order that earned loyalty points. It was read without ever
        // being injected, so that path was a fatal rather than a refund.
        private readonly LoyaltyPointTransactionRepositoryInterface $loyaltyPointTransactionRepo,
        private readonly ReturnLogisticsService                 $returnLogistics,
        private readonly MarkingARefundRequestPaid              $markingPaid,
        private readonly RoadOfRefunds                          $roadOfRefunds,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        return $this->getList(request: $request, status: $type);
    }

    /**
     * @param object $request
     * @param string $status
     * @return View
     */
    public function getList(object $request, string $status): View
    {
        $vendorId = auth('seller')->id();
        $searchValue = requestString('search') ?: null;
        $fromDate = requestString('from_date') ?: null;
        $toDate = requestString('to_date') ?: null;
        $sorting = $this->orderAsked(request: $request, status: $status, sellerId: $vendorId);
        $refundList = $this->refundRequestRepo->getListWhereHas(
            // What waits for an answer is read from the one that has waited longest, what was answered from the latest.
            orderBy: $sorting->orderBy(otherwise: ['id' => $status === 'pending' ? 'asc' : 'desc']),
            searchValue: $searchValue,
            filters: [
                'status'    => $status,
                'from_date' => $fromDate,
                'to_date'   => $toDate
            ],
            whereHas: 'order',
            whereHasFilters: ['seller_is' => 'seller', 'seller_id' => $vendorId],
            relations: ['customer', 'product', 'orderDetails'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $counts = $this->roadOfRefunds->counts(ofTheShop: $vendorId);
        $longestWait = $status === 'pending' ? $this->roadOfRefunds->longestWaitOf(shop: $vendorId) : null;

        return view('vendor-views.refund.index', compact('refundList', 'searchValue', 'status', 'sorting', 'counts', 'longestWait'));
    }

    /** Amounts stand in an order only where the shop has sold in one money. */
    private function orderAsked(Request $request, string $status, int|string $sellerId): OrderOfAList
    {
        $sellsInOneMoney = Order::query()->withOnly([])->where(['seller_is' => 'seller', 'seller_id' => $sellerId])->distinct()->count('currency_code') < 2;

        return OrderOfAList::asked(request: $request, columns: [
            'day' => ['id', OrderOfAList::DAYS],
            'amount' => $sellsInOneMoney ? ['amount', OrderOfAList::FIGURES] : null,
        ], byItself: $status === 'pending' ? 'day' : '-day');
    }

    /**
     * @param string|int $id
     * @return View|RedirectResponse
     */
    public function getDetailsView(string|int $id): View|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $refund = $this->refundRequestRepo->getFirstWhereHas(
            params: ['id' => $id],
            whereHas: 'order',
            whereHasFilters: ['seller_is' => 'seller', 'seller_id' => $vendorId],
            relations: ['order.details'],
        );
        if (!$refund || !$refund?->orderDetails || !$refund->order || (count($refund?->order?->details) <= 0)) {
            ToastMagic::error(translate('Refund_Details_not_found'));
            return back();
        }
        $order = $refund->order;
        // The subtotal and the line's share of the coupon come from the one reader, as on the admin's own screen: the copy
        // that stood here guarded the numerator, not the divisor, so a fully discounted order was a DivisionByZeroError.
        $refundSummary = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund->orderDetails->id);
        $subtotal = $refundSummary['sub_total'];
        $couponDiscount = $refundSummary['coupon_discount'];

        // The line's own share of what the referral took off, as the refund itself takes it, and not the whole order's.
        $referralDiscount = $refundSummary['referral_discount'];
        $cashierDiscount = $refundSummary['cashier_discount'];
        $refundAmount = $refundSummary['total_refundable_amount'];

        return view(
            Refund::DETAILS[VIEW],
            compact('refund', 'order', 'refundAmount', 'subtotal', 'couponDiscount', 'referralDiscount', 'cashierDiscount'),
        );
    }

    /**
     * @param RefundStatusRequest $request
     * @return JsonResponse
     */
    public function updateStatus(RefundStatusRequest $request): JsonResponse
    {
        $vendorId = auth('seller')->id();
        $refund = $this->refundRequestRepo->getFirstWhereHas(
            params: ['id' => $request['id']],
            whereHas: 'order',
            whereHasFilters: ['seller_is' => 'seller', 'seller_id' => $vendorId],
        );
        if (($request['refund_status'] == 'approved' && $refund['approved_count'] >= 2) || $request['refund_status'] == 'rejected' && $refund['denied_count'] >= 2) {
            return response()->json(['error' => translate('you_already_changed_') . ($request['refund_status'] == 'approved' ? 'approve' : 'reject') . translate('_status_two_times') . '!!']);
        }
        $customer = $this->customerRepo->getFirstWhere(params: ['id' => $refund['customer_id']]);
        if (!isset($customer) && !$refund['is_guest']) {
            return response()->json(['error' => translate('this_account_has_been_deleted') . ',' . translate('you_can_not_modify_the_status') . '!!']);
        }

        $orderDetails = $this->orderDetailRepo->getFirstWhere(['id' => $refund['order_details_id']]);
        $orderDetailsRewards = $this->orderDetailsRewardsRepo->getFirstWhere(params: ['order_details_id' => $refund['order_details_id'], 'reward_type' => 'loyalty_point']);
        $loyaltyPoint = app(PiecesOfALine::class)->pointsOf(refund: $refund, pointsOfTheLine: app(TheOrdersLoyaltyReward::class)->pointsOfTheLine($orderDetailsRewards));
        if ($customer && WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $customer, orderId: $refund['order_id']), wanted: $loyaltyPoint) && ($request['refund_status'] == 'refunded' || $request['refund_status'] == 'approved')) {
            return response()->json(['error' => translate('customer_has_not_sufficient_loyalty_point_to_take_refund_for_this_order') . '.']);
        }

        if ($refund['change_by'] == 'admin') {
            return response()->json([
                'error' => translate('refunded_status_can_not_be_changed'). '!! ' . translate('admin_already_changed_the_status') . ': ' . $refund['status'] . '!!'
            ]);
        }

        if ($request['refund_status'] == 'refunded' && app(BnplOrderDesk::class)->isThePlatformsToRefund($refund)) {
            return response()->json(['error' => translate('this_order_was_paid_later_so_the_platform_sends_its_money_back')]);
        }
        if (in_array($request['refund_status'], ['refunded', 'rejected'], true) && app(RefundsAtTheDesk::class)->isThePlatformsToSend($refund, $request['refund_status'])) {
            return response()->json(['error' => translate('this_order_was_paid_through_the_platform_so_only_the_platform_sends_its_money_back')]);
        }

        if ($refund['status'] != 'refunded') {
            // The request, the points, the line and its history are one decision, and `refunded` is claimed before any of them: once, and on
            // no order whose cancellation has already paid the customer back (e:331).
            $decide = function () use ($request, $refund, $orderDetails, $loyaltyPoint): bool {
                if (!$this->markingPaid->mayDecide(status: $request['refund_status'], refundId: $refund['id'], orderId: $refund['order_id'], byTheShop: true)) {
                    return false;
                }

                if ($request['refund_status'] == 'refunded' && $loyaltyPoint > 0 && getWebConfig(name: 'loyalty_point_status') == 1) {
                    $this->loyaltyPointTransactionRepo->addLoyaltyPointTransaction(userId: $refund['customer_id'], reference: $refund['order_id'], amount: $loyaltyPoint, transactionType: 'refund_order', origin: LedgerOrigin::refund(id: $refund['id'], by: LedgerActor::Seller));
                }

                $statusMapping = [
                    'pending' => 1,
                    'approved' => 2,
                    'rejected' => 3,
                    'refunded' => 4,
                ];
                $this->orderDetailRepo->update(
                    id: $orderDetails['id'],
                    data: ['refund_request' => $statusMapping[$request['refund_status']]]
                );
                $this->refundStatusRepo->add($this->refundStatusService->getRefundStatusData(
                    request: $request,
                    refund: $refund,
                    changeBy: 'seller'
                ));
                $this->refundRequestRepo->update(
                    id: $refund['id'],
                    data: [
                        'status' => $request['refund_status'],
                        'approved_count' => $request['refund_status'] == 'approved' ? ($refund['approved_count'] + 1) : $refund['approved_count'],
                        'denied_count' => $request['refund_status'] == 'rejected' ? ($refund['denied_count'] + 1) : $refund['denied_count'],
                        'rejected_note' => $request['refund_status'] == 'rejected' ? $request['rejected_note'] : null,
                        'approved_note' => $request['refund_status'] == 'approved' ? $request['approved_note'] : null,
                        'change_by' => 'seller',
                    ]
                );

                return true;
            };

            try {
                $decided = DB::transaction($decide);
            } catch (OrderPaidBackByItsCancellationException) {
                return response()->json(['error' => translate('the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again')]);
            }

            if (!$decided) {
                return response()->json(['message' => translate('refunded_status_can_not_be_changed') . '!!']);
            }

            // Approving a refund on a physical product means goods are coming back. The seller app
            // has opened the return for that since it shipped; the panel did not, so the same
            // decision taken at a desk gave the money back and quietly lost the units too.
            if ($request['refund_status'] == 'approved') {
                $this->returnLogistics->openForApprovedRefund(
                    refund: $refund,
                    orderDetails: $orderDetails,
                    sellerId: $vendorId,
                );
            }

            $order = $this->orderRepo->getFirstWhere(params: ['id' => $refund['order_id']]);
            event(new RefundEvent(status: $request['refund_status'], order: $order, refund: $refund, orderDetails: $orderDetails));
            return response()->json(['message' => translate('refund_status_updated') . '!!']);
        } else {
            return response()->json(['message' => translate('refunded_status_can_not_be_changed') . '!!']);
        }
    }

    public function exportList(Request $request, $status): BinaryFileResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $filter = [
          'status' => $request['status'],
          'from_date' => $request['from_date'],
          'to_date' => $request['to_date'],
        ];
        $refundList = $this->refundRequestRepo->getListWhereHas(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('search') ?: null,
            filters: $filter,
            whereHas: 'order',
            whereHasFilters: ['seller_is' => 'seller', 'seller_id' => $vendorId],
            relations: ['order', 'order.seller', 'order.deliveryMan', 'product'],
            dataLimit: 'all',
        );
        return Excel::download(new RefundRequestExport([
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'refundList' => $refundList,
            'search' => $request['search'],
            'status' => $status,
            'from' => $request['from_date'],
            'to' => $request['to_date'],
            'filter_By' => $request->get('type', 'all'),
        ]), RefundRequestExportFile::EXPORT_XLSX);
    }
}

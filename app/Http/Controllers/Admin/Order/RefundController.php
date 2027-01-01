<?php

namespace App\Http\Controllers\Admin\Order;

use App\Contracts\Repositories\AdminWalletRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\OrderDetailsRewardsRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\RefundRequestRepositoryInterface;
use App\Contracts\Repositories\RefundStatusRepositoryInterface;
use App\Contracts\Repositories\RefundTransactionRepositoryInterface;
use App\Contracts\Repositories\VendorWalletRepositoryInterface;
use App\Enums\ExportFileNames\Admin\RefundRequest as RefundRequestExportFile;
use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Events\RefundEvent;
use App\Exceptions\OrderPaidBackByItsCancellationException;
use App\Exports\RefundRequestExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\RefundStatusRequest;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\Approvals\RefundApproval;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\AuditLogger;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Marketplace\RefundReversalService;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Payments\Doors\ThisMoneyIsOnItsWay;
use App\Services\Refund\GivenBack;
use App\Services\Refund\MarkingARefundRequestPaid;
use App\Services\Refund\PiecesOfALine;
use App\Services\Refund\RefundAtAGlance;
use App\Services\Refund\SecondLookAtARefusal;
use App\Services\DiscountShares\DiscountSharesOfARefund;
use App\Services\Refund\TheCommissionOfARefund;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\RefundStatusService;
use App\Services\RefundTransactionService;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Wallet\WalletCreditRefused;
use App\Traits\CustomerTrait;
use App\Utils\OrderManager;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RefundController extends BaseController
{
    use CustomerTrait;

    public function __construct(
        private readonly RefundRequestRepositoryInterface           $refundRequestRepo,
        private readonly CustomerRepositoryInterface                $customerRepo,
        private readonly OrderRepositoryInterface                   $orderRepo,
        private readonly OrderDetailRepositoryInterface             $orderDetailRepo,
        private readonly AdminWalletRepositoryInterface             $adminWalletRepo,
        private readonly VendorWalletRepositoryInterface            $vendorWalletRepo,
        private readonly RefundStatusRepositoryInterface            $refundStatusRepos,
        private readonly RefundTransactionRepositoryInterface       $refundTransactionRepo,
        private readonly LoyaltyPointTransactionRepositoryInterface $loyaltyPointTransactionRepo,
        private readonly OrderDetailsRewardsRepositoryInterface     $orderDetailsRewardsRepo,
        private readonly SensitiveAdminAction                       $sensitive,
        private readonly AuditLogger                                $audit,
        private readonly ReturnLogisticsService                     $returnLogistics,
        private readonly RefundReversalService                      $refundReversal,
        private readonly TheCommissionOfARefund                     $commissionOfARefund,
        private readonly DiscountSharesOfARefund                    $discountSharesOfARefund,
        private readonly AWalletSaleAtAShopsTill                    $walletSales,
        private readonly BnplOrderDesk                              $payLater,
        private readonly RefundsAtTheDesk                           $throughTheEngine,
    ) {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $status = $type;
        $fromDate = $request['from_date'];
        $toDate = $request['to_date'];
        $walletStatus = getWebConfig(name: 'wallet_status');
        $walletAddRefund = getWebConfig(name: 'wallet_add_refund');
        $refundList = $this->refundRequestRepo->getListWhereHas(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'status'    => $status,
                'from_date' => $fromDate,
                'to_date'   => $toDate,
                'second_look' => $request?->boolean('second_look') && SecondLookAtARefusal::isOffered(),
            ],
            whereHas: 'order',
            whereHasFilters: ['seller_is' => $request['type']],
            relations: ['order', 'order.seller', 'order.deliveryMan', 'product', 'customer', 'orderDetails'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        return view('admin-views.refund.list', compact('refundList', 'status', 'walletStatus', 'walletAddRefund'));
    }

    public function getDetailsView($id): View|RedirectResponse
    {
        $refund = $this->refundRequestRepo->getFirstWhere(params: ['id' => $id], relations: ['order.details']);
        if (!$refund || !$refund?->orderDetails) {
            ToastMagic::error(translate('Refund_Details_not_found'));
            return back();
        }
        $order = $refund->order;
        // The subtotal and the line's share of the coupon come from the one reader. The copy that stood here guarded the
        // numerator (`$order->discount_amount > 0`), which does not stop the division: an order whose lines are fully
        // discounted has a product total of zero and a coupon of its own, and the screen was a DivisionByZeroError.
        $refundSummary = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund->orderDetails->id);
        $subtotal = $refundSummary['sub_total'];
        $couponDiscount = $refundSummary['coupon_discount'];
        $referralDiscount = $refundSummary['referral_discount'];
        $refundAmount = $refundSummary['total_refundable_amount'];

        $walletStatus = getWebConfig(name: 'wallet_status');
        $walletAddRefund = getWebConfig(name: 'wallet_add_refund');

        return view(
            'admin-views.refund.details',
            compact(
                'refund',
                'order',
                'subtotal',
                'couponDiscount',
                'referralDiscount',
                'refundAmount',
                'walletStatus',
                'walletAddRefund'
            )
        );
    }

    /** The request as it is read beside its list. */
    public function getQuickView(string|int $id, RefundAtAGlance $glance): JsonResponse
    {
        $refund = $this->refundRequestRepo->getFirstWhere(params: ['id' => $id], relations: RefundAtAGlance::RELATIONS);
        abort_if(boolean: !$refund?->orderDetails, code: 404);

        return response()->json([
            'title' => translate('refund_request') . ' ' . $refund['id'],
            'href' => route('admin.refund-section.refund.details', ['id' => $refund['id']]),
            'view' => view('admin-views.refund.partials._glance', $glance->of(refund: $refund))->render(),
        ]);
    }

    public function updateRefundStatus(RefundStatusRequest $request, RefundStatusService $refundStatusService, RefundTransactionService $refundTransactionService, MarkingARefundRequestPaid $markingPaid): JsonResponse
    {
        $refund = $this->refundRequestRepo->getFirstWhere(params: ['id' => $request['id']]);
        if ($refund['status'] == 'refunded') {
            return response()->json(['error' => translate('when_refund_status_refunded') . ',' . translate('then_you_can`t_change_refund_status') . '.']);
        }

        if (!empty($request['payment_method']) && empty($request['payment_info'])) {
            return response()->json(['error' => translate('The_payment_info_field_is_required')]);
        }

        $user = $this->customerRepo->getFirstWhere(params: ['id' => $refund['customer_id']]);

        if (!isset($user) && !$refund['is_guest']) {
            return response()->json(['error' => translate('this_account_has_been_deleted_you_can_not_modify_the_status') . '.']);
        }

        $orderDetailsRewards = $this->orderDetailsRewardsRepo->getFirstWhere(params: ['order_details_id' => $refund['order_details_id'], 'reward_type' => 'loyalty_point']);
        $loyaltyPoint = app(PiecesOfALine::class)->pointsOf(refund: $refund, pointsOfTheLine: app(TheOrdersLoyaltyReward::class)->pointsOfTheLine($orderDetailsRewards));
        if ($user && WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $refund['order_id']), wanted: $loyaltyPoint) && ($request['refund_status'] == 'refunded' || $request['refund_status'] == 'approved')) {
            return response()->json(['error' => translate('customer_has_not_sufficient_loyalty_point_to_take_refund_for_this_order') . '.']);
        }

        if ($refund['is_guest'] && $request['payment_method'] === 'customer_wallet') {
            return response()->json(['error' => translate('a_guest_has_no_wallet_so_choose_another_way_to_give_the_money_back')]);
        }

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $refund['order_id']]);

        $paidLater = $request['refund_status'] == 'refunded' ? $this->payLater->open($order) : null;
        if ($paidLater !== null && !$this->payLater->mayBeRecordedAs(wayOfPaying: (string) $request['payment_method'], paid: $paidLater, refund: $refund)) {
            return response()->json(['error' => translate('this_order_was_paid_later_so_its_refund_goes_back_through_the_provider_choose_digitally_paid')]);
        }

        if ($waits = app(RefundApproval::class)->whyTheRefundDeskWaits(request: $request, refund: $refund, order: $order)) {
            return response()->json(['error' => $waits]);
        }

        $decision = GivenBack::byTheDesk(refundRequestId: $refund['id']);
        $goesBackDigitally = $request['refund_status'] == 'refunded' && $request['payment_method'] === WhatAnOrderGaveBack::DIGITALLY_PAID;

        // D2-09: of an order paid later the provider gives the money back, and it is asked before anything here says that it did, outside every
        // transaction. An answer that was lost is asked for again under the same name, so pressing again sends nothing twice.
        $sentBack = $paidLater === null ? null : $this->payLater->refundWasDecided(order: $paidLater->order, refund: $refund);
        if ($sentBack !== null && !$sentBack->isDone()) {
            return response()->json(['error' => $sentBack->inWords()]);
        }

        // The same of an order paid through the engine: its money goes back through the account that took it, once, and only a yes is written down.
        $givenBack = $paidLater === null && $goesBackDigitally
            ? $this->throughTheEngine->giveBack(what: $decision, order: $order, stored: $refund['amount'], by: auth('admin')->id())
            : null;
        if ($givenBack !== null && !$givenBack->isDone()) {
            return response()->json(['error' => $givenBack->inWords()]);
        }

        $isOnItsWay = $this->throughTheEngine->isOnItsWay(what: $decision, order: $order);

        // RF-01 and RF-11: one transaction, and the claim inside it decides who pays. The read of the status above is not a claim -- two
        // requests that arrive together both pass it and both pay -- so the move to `refunded` is made here, conditionally, and everything
        // the refund does happens only if that update took the row. A payment that then fails gives the claim back with it. The claim also
        // holds the order and asks whether cancelling it has paid the customer already, which no other request on it may do again (e:331).
        $orderDetails = $this->orderDetailRepo->getFirstWhere(params: ['id' => $refund['order_details_id']]);

        // G-14: the decision records itself. `RefundRequest` is not in the trail's subject map and this screen called nothing, so an
        // administrator could hand back a customer's money and leave the trail silent -- the one sensitive action of this panel that said
        // nothing at all rather than saying it unreliably. The line is written INSIDE the transaction that moves the money, so a refund that
        // is rolled back takes its line with it and a reader never sees a line for a refund that did not happen. Whether a line that cannot
        // be written may STOP the refund is the operator's choice and nothing else about this changes with it: `performMoneyAction()`.
        $decide = fn (): bool => DB::transaction(function () use (
            $request, $refund, $order, $orderDetails, $loyaltyPoint, $refundStatusService, $refundTransactionService, $markingPaid,
            $isOnItsWay, $goesBackDigitally, $decision,
        ): bool {
            if (!$markingPaid->mayDecide(status: $request['refund_status'], refundId: $refund['id'], orderId: $refund['order_id'])) {
                return false;
            }
            if (!$goesBackDigitally && $request['refund_status'] !== 'approved' && $isOnItsWay()) {
                throw new ThisMoneyIsOnItsWay();
            }
            if (!$goesBackDigitally && $request['refund_status'] === 'refunded'
                && $this->throughTheEngine->isMoreThanIsLeft(what: $decision, order: $order, stored: (float) $refund['amount'], isWrittenDown: true)) {
                throw ThePaymentsCannotGiveThisBack::becauseTheGatewayWasAsked();
            }

            $refundStatusService->takeOutOfThePayments(request: $request, order: $order, refund: $refund);

            $settled = $this->settleRefund(
                request: $request,
                refund: $refund,
                order: $order,
                orderDetails: $orderDetails,
                loyaltyPoint: $loyaltyPoint,
                refundStatusService: $refundStatusService,
                refundTransactionService: $refundTransactionService,
            );

            // After the claim and after the money, so that a decision which loses the claim to another request writes no line and the line a
            // reader sees is one refund's own. `settleRefund()` returning false is this screen's defensive case rather than a reachable one
            // -- the guard at the top of this method turns an already-refunded row away first -- and the guard says what to do if it ever is.
            if ($settled) {
                $this->recordTheDecision(request: $request, refund: $refund, order: $order);
            }

            return $settled;
        });

        try {
            $paid = $this->sensitive->performMoneyAction($decide);
        } catch (OrderPaidBackByItsCancellationException) {
            return response()->json(['error' => translate('the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_refunded_again')]);
        } catch (ThisMoneyIsOnItsWay) {
            return response()->json(['error' => translate('this_money_already_goes_back_through_the_gateway_so_no_other_way_can_be_chosen')]);
        } catch (ThePaymentsCannotGiveThisBack $refusal) {
            return response()->json(['error' => $refusal->getMessage()]);
        } catch (WalletCreditRefused) {
            return response()->json(['error' => translate('the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand') . '.']);
        }

        if (!$paid) {
            return response()->json(['error' => translate('refunded_status_can_not_be_changed') . '.']);
        }

        // The same goods, the same decision: approving a refund on a physical product means units are coming back, and this panel opened
        // no return for them either. After `$paid`, because a decision that lost its claim to another request must open nothing, and
        // `byType: 'admin'` because the trail should say who authorised it. The seller is the ORDER's own, which for an in-house order is
        // the in-house account by the convention every writer of an order here follows.
        if ($request['refund_status'] == 'approved') {
            $this->returnLogistics->openForApprovedRefund(
                refund: $refund,
                orderDetails: $orderDetails,
                sellerId: $order['seller_id'],
                byType: 'admin',
            );
        }

        if ($request['refund_status'] !== 'pending') {
            app(SecondLookAtARefusal::class)->close($refund['id']);
        }

        event(new RefundEvent(status: $request['refund_status'], order: $order, refund: $refund, orderDetails: $orderDetails));

        return response()->json(['message' => translate('refund_status_updated') . '.']);
    }

    /**
     * The audit line of one refund decision: who decided, which way, on whose money, and in which market (G-14).
     *
     * The market is the ORDER'S, read off the order's own snapshot rather than off the request: a panel request is bound to no storefront --
     * an administrator sees every country -- so without this the line of a Kuwaiti refund would be filed under no market, in a trail six
     * markets share. An order written before the snapshot column names none, and the line then says so by saying nothing.
     */
    private function recordTheDecision(RefundStatusRequest $request, object|array $refund, object|array|null $order): void
    {
        $this->audit->record(
            action: 'order.refund_decided',
            subject: ['type' => 'refund_request', 'id' => $refund['id']],
            before: ['status' => $refund['status']],
            after: ['status' => $request['refund_status']],
            context: array_filter([
                'order_id' => $refund['order_id'],
                'order_details_id' => $refund['order_details_id'],
                'customer_id' => $refund['customer_id'],
                'amount' => (float) $refund['amount'],
                'payment_method' => $request['payment_method'],
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
            country: $this->marketOfTheOrder($order),
        );
    }

    /** The market the order was placed in, or null for an order that names none. */
    private function marketOfTheOrder(object|array|null $order): ?string
    {
        if ($order === null) {
            return null;
        }

        $market = is_array($order) ? ($order[OrderStorefrontSnapshot::COLUMN] ?? null) : ($order->{OrderStorefrontSnapshot::COLUMN} ?? null);

        return $market === null || $market === '' ? null : (string) $market;
    }

    /**
     * Everything one refund decision does, inside the transaction that claimed it: the seller's earnings, the refund transaction, the
     * marketplace reversal, the customer's wallet and points, and the rows that record the new status.
     *
     * @return bool false when there was nothing to settle, which only a status that is already `refunded` can be
     */
    private function settleRefund(
        RefundStatusRequest $request,
        object $refund,
        object|array|null $order,
        object $orderDetails,
        string|float|int $loyaltyPoint,
        RefundStatusService $refundStatusService,
        RefundTransactionService $refundTransactionService,
    ): bool {
        if ($request['refund_status'] == 'refunded' && $refund['status'] != 'refunded') {
            if ($order['seller_is'] == 'admin') {
                // The account is the one this screen has always named -- the ORDER'S OWN seller, which an in-house order sets to 1 by a
                // convention every writer of an order follows rather than by a rule the schema enforces. Substituting the literal 1 here
                // would change the query of a Saudi figure on a path nobody asked to change, so the chain narrows that account to the
                // company and currency of the order being refunded and names nothing itself (PlatformWalletChain::narrow).
                $this->adminWalletRepo->takeFromTheWalletOfTheChain(
                    chain: PlatformWalletChain::ofTheOrder(order: $order),
                    params: ['admin_id' => $order['seller_id']],
                    total: 'inhouse_earning',
                    amount: $refund['amount'],
                );
            } else {
                $this->vendorWalletRepo->takeFromTheEarningsOf(
                    sellerId: $order['seller_id'],
                    amount: $this->walletSales->whatTheShopPaysOfARefund(order: $order, refunded: $refund['amount']),
                );
            }
            $refundTransaction = $this->refundTransactionRepo->add(data: $refundTransactionService->getData(request: $request, refund: $refund, order: $order));

            // Reverse the marketplace's side of the refund on the vendor ledger.
            //
            // The wallet update just above subtracts the refunded amount from the seller's earnings
            // and says nothing about the commission. This posts the refund as a debit and credits the
            // commission on the refunded portion back, proportionally, as new ledger entries. Nothing is
            // edited: the original earning and commission stay as they were. The wallet gets its
            // commission back right after, behind a setting.
            $onTheLedger = $this->commissionOfARefund->onTheLedger(order: $order, refund: $refund);
            $this->refundReversal->reverseForOrderLine(
                orderDetailsId: $refund['order_details_id'],
                refundedAmount: $onTheLedger['refundedAmount'],
                refundReference: $refund['id'],
                paidForByThePlatform: $onTheLedger['paidForByThePlatform'],
            );
            $this->commissionOfARefund->giveBack(order: $order, refund: $refundTransaction);
            $this->discountSharesOfARefund->takeBack(order: $order, refund: $refund);
        }

        if ($refund['status'] == 'refunded') {
            return false;
        }

        $dataArray = $refundStatusService->getRefundStatusProcessData(request: $request, orderDetails: $orderDetails, refund: $refund, loyaltyPoint: $loyaltyPoint, order: $order);

        if ($request['refund_status'] == 'refunded' && $loyaltyPoint > 0 && getWebConfig(name: 'loyalty_point_status') == 1) {
            $this->loyaltyPointTransactionRepo->addLoyaltyPointTransaction(userId: $refund['customer_id'], reference: $refund['order_id'], amount: $loyaltyPoint, transactionType: 'refund_order', origin: LedgerOrigin::refund(id: $refund['id'], by: LedgerActor::Admin));
        }
        $this->orderDetailRepo->update(id: $refund['order_details_id'], data: ['refund_request' => $dataArray['orderDetails']['refund_request']]);
        $this->refundRequestRepo->update(id: $request['id'], data: $dataArray['refund']);
        foreach ($dataArray['refundStatus'] as $status) {
            $this->refundStatusRepos->add(data: $status);
        }

        return true;
    }

    public function exportList(Request $request, $status): BinaryFileResponse
    {
        $fromDate = $request['from_date'];
        $toDate = $request['to_date'];
        $refundList = $this->refundRequestRepo->getListWhereHas(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'status'    => $status,
                'from_date' => $fromDate,
                'to_date'   => $toDate
            ],
            whereHas: 'order',
            whereHasFilters: ['seller_is' => $request['type']],
            relations: ['order', 'order.seller', 'order.deliveryMan', 'product'],
            dataLimit: 'all',
        );

        return Excel::download(new RefundRequestExport([
            'data-from' => 'admin',
            'refundList' => $refundList,
            'search' => $request['searchValue'],
            'status' => $status,
            'from' => $fromDate,
            'to'   => $toDate,
            'filter_By' => $request->get('type', 'all'),
        ]), RefundRequestExportFile::EXPORT_XLSX);
    }
}

<?php

namespace App\Http\Controllers\Admin\Order;

use App\Contracts\Repositories\AuthorRepositoryInterface;
use App\Contracts\Repositories\OrderEditHistoryRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PublishingHouseRepositoryInterface;
use App\Contracts\Repositories\VendorWalletRepositoryInterface;
use App\Contracts\Repositories\WalletTransactionRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Events\AddFundToWalletEvent;
use App\Events\OrderEditReturnPaymentEvent;
use App\Events\RefundEvent;
use App\Http\Requests\Admin\RefundStatusRequest;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Services\Approvals\RefundApproval;
use App\Services\Approvals\SecondApprover;
use App\Services\CustomerWalletService;
use App\Services\DeliverySyria\FinishedByTheCourier;
use App\Services\DigitalProductFileService;
use App\Services\Loyalty\PointsOfADelivery;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Services\Money\DecimalAmount;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Refund\RefundClaims;
use App\Services\Staff\PickerChoices;
use App\Services\Staff\StaffCustomerPickers;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\MarketOfASettingsRow;
use App\Services\Wallet\WalletCreditRefused;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Marketplace\GoodsThatCameBack;
use App\Services\Fulfillment\OrderPaymentStatusByHand;
use App\Services\OrderAddressUpdateService;
use App\Services\OrderEditReturnAmountService;
use App\Services\OrderEditService;
use App\Services\Panel\MarketsOfTheReader;
use App\Services\Panel\OrderOfAList;
use App\Services\ProductService;
use App\Services\RefundStatusService;
use App\Services\RefundTransactionService;
use App\Traits\OrderEditManager;
use Carbon\Carbon;
use App\Utils\OrderManager;
use App\Exports\OrderExport;
use App\Traits\PdfGenerator;
use Illuminate\Http\Request;
use App\Enums\GlobalConstant;
use App\Traits\CustomerTrait;
use App\Services\Orders\NotesOfTheStaff;
use App\Services\Orders\OrderAtAGlance;
use App\Services\Orders\OrdersByTheirWait;
use App\Services\OrderService;
use App\Events\OrderStatusEvent;
use App\Models\ReferralCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\RedirectResponse;
use App\Http\Controllers\BaseController;
use App\Services\DeliveryManWalletService;
use App\Repositories\DeliveryManRepository;
use App\Services\OrderStatusHistoryService;
use App\Services\DeliveryCountryCodeService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\View as PdfView;
use Illuminate\Support\Facades\Validator;
use App\Repositories\OrderTransactionRepository;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Http\Requests\UploadDigitalFileAfterSellRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Contracts\Repositories\ShippingAddressRepositoryInterface;
use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Contracts\Repositories\DeliveryCountryCodeRepositoryInterface;
use App\Contracts\Repositories\OrderExpectedDeliveryHistoryRepositoryInterface;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\CancellationRefundOutcome;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Services\Refund\WhatAnEditGivesBack;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Payments\DeliveryMoneyFacts;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;

class OrderController extends BaseController
{
    /** Statuses a bulk action may set. Excludes the ones that need per-order input. */
    private const BULK_STATUSES = ['confirmed', 'processing', 'out_for_delivery', 'delivered', 'canceled'];

    /** Cap on one batch, so a crafted payload cannot walk the whole table. */
    private const BULK_LIMIT = 100;

    use CustomerTrait;
    use PdfGenerator;
    use OrderEditManager;

    public function __construct(
        private readonly PickerChoices $pickerChoices,
        private readonly AuthorRepositoryInterface                       $authorRepo,
        private readonly OrderRepositoryInterface                        $orderRepo,
        private readonly CustomerRepositoryInterface                     $customerRepo,
        private readonly VendorRepositoryInterface                       $vendorRepo,
        private readonly BusinessSettingRepositoryInterface              $businessSettingRepo,
        private readonly DeliveryCountryCodeRepositoryInterface          $deliveryCountryCodeRepo,
        private readonly DeliveryZipCodeRepositoryInterface              $deliveryZipCodeRepo,
        private readonly DeliveryManRepository                           $deliveryManRepo,
        private readonly ShippingAddressRepositoryInterface              $shippingAddressRepo,
        private readonly OrderExpectedDeliveryHistoryRepositoryInterface $orderExpectedDeliveryHistoryRepo,
        private readonly OrderDetailRepositoryInterface                  $orderDetailRepo,
        private readonly ProductRepositoryInterface                      $productRepo,
        private readonly ProductService                                  $productService,
        private readonly OrderEditService                                $orderEditService,
        private readonly PublishingHouseRepositoryInterface              $publishingHouseRepo,
        private readonly OrderStatusHistoryRepositoryInterface           $orderStatusHistoryRepo,
        private readonly OrderTransactionRepository                      $orderTransactionRepo,
        private readonly VendorWalletRepositoryInterface                 $vendorWalletRepo,
        private readonly WalletTransactionRepositoryInterface            $walletTransactionRepo,
        private readonly OrderEditHistoryRepositoryInterface             $orderEditHistoryRepo,
        private readonly DigitalProductFileService                       $digitalFiles,
        private readonly StaffCustomerPickers                            $customerPickers,
        private readonly CancellationRefund                              $cancellationRefund,
        private readonly WhatAnEditGivesBack                             $editReturn,
        private readonly MoneyHeldUntilDelivery                          $moneyHeld,
        private readonly MarketsOfTheReader                              $marketsOfTheReader,
        private readonly OrdersByTheirWait                               $ordersByTheirWait,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|JsonResponse|null Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, $type = 'all'): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse|JsonResponse
    {
        $status = $type;
        $searchValue = $request['searchValue'];

        $filter = $request['filter'];
        $from = $request['from'];
        $to = $request['to'];

        $this->orderRepo->updateWhere(params: ['checked' => 0], data: ['checked' => 1]);

        $vendorId = $request['seller_id'] == '0' ? 1 : $request['seller_id'];
        if ($request['seller_id'] == null) {
            $vendorIs = 'all';
        } elseif ($request['seller_id'] == 'all') {
            $vendorIs = $request['seller_id'];
        } elseif ($request['seller_id'] == '0') {
            $vendorIs = 'admin';
        } else {
            $vendorIs = 'seller';
        }

        $dateType = $request['date_type'];
        $paymentPaidStatus = Arr::wrap($request['payment_status']);
        $orderStatus = Arr::wrap($request['order_current_status']);
        [$markets, $market, $sorting] = $this->marketAndOrderAsked(request: $request);
        $courierSays = FinishedByTheCourier::asked($request['courier_says']);
        $finishedByTheCourier = FinishedByTheCourier::waiting();

        $filters = [
            'order_status' => $status === 'all' ? $orderStatus : $status,
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['from'],
            'to' => $request['to'],
            'delivery_man_id' => $request['delivery_man_id'],
            'customer_id' => $request['customer_id'],
            'seller_id' => $vendorId,
            'seller_is' => $vendorIs,
            'storefront_country' => $market,
            'courier_says' => $courierSays,
            NotesOfTheStaff::FILTER => requestString(NotesOfTheStaff::FILTER) ?: null,
        ];
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }

        $filterWhereIn = [];
        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        if ($status === 'all') {
            $filterWhereIn['order_status'] = $orderStatus;
        }

        $orderTypes = Arr::wrap($request['order_types']);
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
        }

        $statusCounts = $this->orderRepo->getStatusCounts(
            filters: $filters,
            whereIn: $filterWhereIn,
            searchValue: $searchValue,
        );

        $allOrdersInfo = [
            'all_orders' => array_sum($statusCounts),
            'pending_order' => $statusCounts['pending'] ?? 0,
            'confirmed_order' => $statusCounts['confirmed'] ?? 0,
            'processing_order' => $statusCounts['processing'] ?? 0,
            'out_for_delivery_order' => $statusCounts['out_for_delivery'] ?? 0,
            'delivered_order' => $statusCounts['delivered'] ?? 0,
            'canceled_order' => $statusCounts['canceled'] ?? 0,
            'returned_order' => $statusCounts['returned'] ?? 0,
            'failed_order' => $statusCounts['failed'] ?? 0,
        ];

        $orders = $this->orderRepo->getListWhereIn(
            orderBy: $sorting->orderBy(),
            searchValue: $searchValue,
            filters: $filters,
            whereIn: $filterWhereIn,
            relations: ['details', 'customer', 'seller.shop', 'orderEditHistory'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );

        $sellers = $this->vendorRepo->getByStatusExcept(
            status: 'pending',
            relations: ['shop'],
            paginateBy: 999999
        );

        $customer = 'all';
        $customerId = $request['customer_id'];

        if (isset($customerId) && $customerId !== 'all' && !is_null($customerId)) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $customerId]);
        }
        $customers = $this->pickerChoices->customers(request: $request, list: Order::class, chosen: $customerId, everybody: ['id' => 'all', 'text' => translate('All_Customer')]);
        $vendorId = $request['seller_id'];

        if (request()->ajax() && !request()->hasHeader('X-PJAX')) {
            return response()->json(['orders' => $orders]);
        }

        $orders->loadMissing(['details.productAllStatus', 'details.productAllStatus.translations' => fn ($translations) => $translations->where(['locale' => getDefaultLanguage(), 'key' => 'name'])]);
        $waiting = $this->ordersByTheirWait->of(stage: $status, filters: $filters, whereIn: $filterWhereIn, searchValue: $searchValue);
        $deliveryMan = $request['delivery_man_id'] ? $this->deliveryManRepo->getFirstWhere(params: ['id' => $request['delivery_man_id']]) : null;

        return view('admin-views.order.list', compact(
            'orders',
            'markets',
            'market',
            'sorting',
            'searchValue',
            'from',
            'to',
            'status',
            'filter',
            'sellers',
            'customer',
            'vendorId',
            'customerId',
            'dateType',
            'allOrdersInfo',
            'paymentPaidStatus',
            'orderStatus',
            'customers',
            'orderTypes',
            'deliveryMan',
            'waiting',
            'courierSays',
            'finishedByTheCourier',
        ));
    }

    public function orderReturnAmountToCustomer(Request $request, CustomerWalletService $customerWalletService, OrderEditReturnAmountService $orderEditReturnAmountService, RefundClaims $claims): RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'amount' => 'required|numeric|min:1',
            'order_return_payment_method' => 'required|string|in:wallet,manually',
            'order_return_payment_note' => 'required|string|max:255',
        ]);
        try {
            $order = $this->orderRepo->getFirstWhere(params: ['id' => $validated['order_id']], relations: ['latestEditHistory']);
            /*
             * The amount as the DRIVER returned it, not as the model casts it. `edit_due_amount` and
             * `edit_return_amount` are cast to float so they reach an API response as numbers like their eleven money
             * siblings -- but a float is not a decimal, and every sum below has to be the stored one to the last
             * digit. `getRawOriginal()` is the text the column holds, unaffected by the cast, so the money path here
             * is byte for byte what it was before the cast existed.
             */
            $returnAmount = $order->getRawOriginal('edit_return_amount');

            /*
             * The amount in front of the operator must be the amount the order owes -- compared as MONEY, not as
             * text. `!==` was true of two spellings of one amount: the column answers `"50.50"` as a DECIMAL(16,2),
             * `"50.50000000000000000000"` once `2026_05_07_000001` has widened it, and `50.5` on SQLite or through a
             * cast attribute, while the form posts whatever the page rendered. It held only while nothing on either
             * side was cast, and a legitimate return was refused the moment the two spellings differed.
             *
             * This is a read, not the concurrency guard: `claimReturnAmount()` below is what makes a second
             * submission of this screen pay nothing, and it compares in SQL. And no amount here is ever paid -- every
             * sum that moves below is `$returnAmount`, the stored text.
             */
            if (!DecimalAmount::same($validated['amount'], $returnAmount)) {
                ToastMagic::error(translate('Return_amount_must_be_equal_to_return_amount'));
                return redirect()->back();
            }
            if ($validated['order_return_payment_method'] === 'wallet' && app(BnplOrderDesk::class)->open($order) !== null) {
                ToastMagic::error(translate('this_order_was_paid_later_so_the_difference_goes_back_with_the_refund_form_of_its_page_and_is_then_recorded_as_returned_manually'));
                return redirect()->back();
            }
            if ($waits = app(RefundApproval::class)->whyTheAmountOfAnEditedOrderWaits(request: $request, order: $order, stored: $returnAmount)) {
                ToastMagic::warning($waits);
                return redirect()->back();
            }
            DB::beginTransaction();

            // RF-03: the amount is claimed by zeroing it, which is what paying it does anyway, BEFORE the money moves. The comparison
            // above is a read: two submissions of the same screen both passed it and both credited the customer, and the zeroing at the
            // end of the handler came too late to stop the second. The claim is in this transaction, so a credit that fails gives the
            // amount back and the operator can try again.
            if (!$claims->claimReturnAmount(orderId: $validated['order_id'], amount: $returnAmount)) {
                DB::rollBack();
                ToastMagic::error(translate('Return_amount_must_be_equal_to_return_amount'));
                return redirect()->back();
            }

            // D1-10: the money was paid at the checkout, so its return is a refund: it comes out of what the order's payments still hold.
            $payout = $this->editReturn->take(order: $order, stored: $returnAmount, by: $validated['order_return_payment_method']);

            if ($validated['order_return_payment_method'] == "wallet" && $order['is_guest'] != 1) {
                if (getWebConfig(name: 'wallet_status') != 1) {
                    // The amount was claimed above, inside this transaction. Leaving it open kept the order's row locked, and everything the
                    // request wrote after it uncommitted, until the connection closed.
                    DB::rollBack();
                    ToastMagic::error(translate('Amount_returned_currently_not_possible_to_wallet'));
                    return redirect()->back();
                }
                $posting = $this->editReturn->posting(payout: $payout, order: $order, stored: $returnAmount);
                $walletCredit = $posting === null ? null : CustomerWalletWriter::write(
                    customerId: $order['customer_id'],
                    posting: $posting,
                    origin: LedgerOrigin::order(id: $order['id'], by: LedgerActor::Admin),
                );
                if ($walletCredit === false) {
                    throw new WalletCreditRefused(customerId: $order['customer_id'], amount: (float) $returnAmount);
                }
            }

            // For a shop's order as for the platform's own: the money of both is held in one place, and the delivery takes out only what is left of it.
            $this->moneyHeld->take(order: $order, amount: $returnAmount);

            $data = $orderEditReturnAmountService->getReturnAmountData($validated, $returnAmount);
            $data += [
                'edit_by' => 'admin',
                'edited_user_id' => auth('admin')->id(),
                'edited_user_name' => auth('admin')->user()?->name,
            ];

            $this->orderEditHistoryRepo->updateWhere(params: ['id' => $order?->latestEditHistory['id']], data: $data);
            // `edit_return_amount` is not written again here: the claim above has already zeroed it, and writing it a second time would
            // clear an amount an operator had added in the meantime.
            $this->orderRepo->updateWhere(params: ['id' => $validated['order_id']], data: [
                'order_amount' => ($order['order_amount'] - $returnAmount),
            ]);
            DB::commit();

            if (!$order['is_guest']) {
                $orderEditNotificationEvent[] = [
                    'notification' => true,
                    'notificationData' => (object)[
                        'key' => 'order_edit_return_amount_message',
                        'type' => 'customer',
                        'order' => $order,
                    ],
                ];

                foreach ($orderEditNotificationEvent as $orderEditDuePaymentEvent) {
                    if (!empty($orderEditDuePaymentEvent)) {
                        event(new OrderEditReturnPaymentEvent(notification: $orderEditDuePaymentEvent['notificationData']));
                    }
                }
            }

            ToastMagic::success(translate('Amount_returned_successfully'));
            return redirect()->back();

        } catch (ThePaymentsCannotGiveThisBack $refusal) {
            DB::rollBack();
            ToastMagic::error($refusal->getMessage());
            return redirect()->back();
        } catch (\Throwable $exception) {
            DB::rollBack();
            report($exception);
            ToastMagic::error(translate('Failed_to_return_amount_'));
            return redirect()->back();
        }

    }

    public function orderDueAmountSwitchToCOD(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'order_due_amount' => 'required',
        ]);
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $validated['order_id']]);
        if ($validated['order_due_amount'] != $order['edit_due_amount']) {
            ToastMagic::error(translate('Due_amount_must_be_equal_to_due_amount'));
            return redirect()->back();
        }
        $history = OrderEditHistory::where('order_id', $validated['order_id'])->latest('id')->first();
        if (!$history) {
            ToastMagic::error(translate('No_edit_history_found'));
            return back();
        }
        $history->update([
            'edit_by' => 'admin',
            'edited_user_id' => auth('admin')->id(),
            'edited_user_name' => auth('admin')->user()->name,
            'order_due_payment_method' => 'cash_on_delivery',
            'order_due_payment_note' => 'Switched to COD by admin',
        ]);
        ToastMagic::success(translate('Switched_to_COD_successfully'));
        return redirect()->back();
    }

    public function orderDueAmountMarkAsPaid(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);
        $order = $this->orderRepo->getFirstWhere(['id' => $validated['order_id']], relations: ['latestEditHistory']);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }
        if ($order->payment_status === 'paid' && ($order?->latestEditHistory && $order?->latestEditHistory?->order_due_payment_status == 'paid')) {
            ToastMagic::error(translate('Order_already_paid'));
            return back();
        }
        try {
            if (!app(OrderPaymentStatusByHand::class)->receiveAll(orderId: $order['id'], note: 'Marked as paid by admin')) {
                ToastMagic::error(translate('Order_already_paid'));
                return back();
            }
            ToastMagic::success(translate('Mark_as_paid_successfully'));
        } catch (\Throwable $e) {
            report($e);
            ToastMagic::error(translate('something_went_wrong'));
        }
        return redirect()->back();
    }

    /** @return array{0: list<string>, 1: string|null, 2: OrderOfAList} the markets whose orders are read here, the one the list is asked for, and the order it stands in */
    private function marketAndOrderAsked(Request $request): array
    {
        $markets = $this->marketsOfTheReader->of(admin: auth('admin')->user());
        $market = in_array($request['storefront'], $markets, true) ? $request['storefront'] : null;

        return [$markets, $market, OrderOfAList::asked(request: $request, columns: [
            'number' => ['id', OrderOfAList::DAYS],
            'amount' => $this->marketsOfTheReader->shareOneMoney(markets: $markets, chosen: $market) ? ['order_amount', OrderOfAList::FIGURES] : null,
        ], byItself: '-number')];
    }

    public function exportList(Request $request, $status): BinaryFileResponse|RedirectResponse
    {
        $vendorId = $request['seller_id'] == '0' ? 1 : $request['seller_id'];
        if ($request['seller_id'] == null) {
            $vendorIs = 'all';
        } elseif ($request['seller_id'] == 'all') {
            $vendorIs = $request['seller_id'];
        } elseif ($request['seller_id'] == '0') {
            $vendorIs = 'admin';
        } else {
            $vendorIs = 'seller';
        }

        [, $market, $sorting] = $this->marketAndOrderAsked(request: $request);
        $courierSays = FinishedByTheCourier::asked($request['courier_says']);

        $filters = [
            'order_status' => $status,
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['from'],
            'to' => $request['to'],
            'delivery_man_id' => $request['delivery_man_id'],
            'customer_id' => $request['customer_id'],
            'seller_id' => $vendorId,
            'seller_is' => $vendorIs,
            'storefront_country' => $market,
            'courier_says' => $courierSays,
            NotesOfTheStaff::FILTER => requestString(NotesOfTheStaff::FILTER) ?: null,
        ];

        $dateType = $request['date_type'];
        $paymentPaidStatus = Arr::wrap($request['payment_status']);
        $orderStatus = Arr::wrap($request['order_current_status']);

        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        if ($status == 'all') {
            $filterWhereIn['order_status'] = $orderStatus;
        }

        $orderTypes = Arr::wrap($request['order_types']);
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
            $filters['order_type'] = $orderTypes;
        }
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }
        $orders = $this->orderRepo->getListWhereIn(orderBy: $sorting->orderBy(), searchValue: requestString('searchValue') ?: null, filters: $filters, whereIn: $filterWhereIn, relations: ['customer', 'seller.shop', 'details', 'orderDetails'], dataLimit: 'all');

        /** order status count  */
        $status_array = [
            'pending' => 0,
            'confirmed' => 0,
            'processing' => 0,
            'out_for_delivery' => 0,
            'delivered' => 0,
            'returned' => 0,
            'failed' => 0,
            'canceled' => 0,
        ];
        $orders?->map(function ($order) use (&$status_array) { // Pass by reference using &
            if (isset($status_array[$order->order_status])) {
                $status_array[$order->order_status]++;
            }
            $order?->orderDetails?->map(function ($details) use ($order) {
                $order['total_qty'] += $details->qty;
                $order['total_price'] += $details->qty * $details->price + ($details->tax_model == 'include' ? $details->qty * $details->tax : 0);
                $order['total_discount'] += $details->discount;
                $order['total_tax'] += $details->tax_model == 'exclude' ? $details->tax : 0;
            });

        });
        /** order status count  */

        /** date */
        $date_type = $request->date_type ?? '';
        $from = match ($date_type) {
            'this_year' => date('Y-01-01'),
            'this_month' => date('Y-m-01'),
            'this_week' => Carbon::now()->subDays(7)->startOfWeek()->format('Y-m-d'),
            default => $request['from'] ?? '',
        };
        $to = match ($date_type) {
            'this_year' => date('Y-12-31'),
            'this_month' => date('Y-m-t'),
            'this_week' => Carbon::now()->startOfWeek()->format('Y-m-d'),
            default => $request['to'] ?? '',
        };
        /** end  */
        $seller = [];
        if ($request['seller_id'] != 'all' && $request->has('seller_id') && $request->seller_id != 0) {
            $seller = $this->vendorRepo->getFirstWhere(['id' => $request['seller_id']]);
        }
        $customer = [];
        if ($request['customer_id'] != 'all' && $request->has('customer_id')) {
            $customer = $this->customerRepo->getFirstWhere(['id' => $request['customer_id']]);
        }

        $data = [
            'data-from' => 'admin',
            'orders' => $orders,
            'order_status' => $status,
            'seller' => $seller,
            'customer' => $customer,
            'status_array' => $status_array,
            'searchValue' => $request['searchValue'],
            'order_type' => $request['filter'] ?? 'all',
            'from' => $from,
            'to' => $to,
            'date_type' => $date_type,
            'defaultCurrencyCode' => getCurrencyCode(),
        ];
        return Excel::download(new OrderExport($data), 'Orders.xlsx');
    }

    public function getView(string|int $id, DeliveryCountryCodeService $service, OrderService $orderService): View|RedirectResponse
    {
        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');
        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $companyName = getWebConfig(name: 'company_name');
        $companyWebLogo = getWebConfig(name: 'company_web_logo');

        $order = $this->orderRepo->getFirstWhere(
            params: ['id' => $id],
            relations: [
                'details' => function ($query) {
                    $query->with(['product', 'productAllStatus', 'storage']);
                },
                'latestEditHistory',
                'verificationImages',
                'shipping',
                'seller.shop',
                'offlinePayments',
                'deliveryMan',
                'orderEditHistory' => fn($q) => $q->orderBy('id', 'desc'),
                'orderStatusHistory' => function ($query) {
                    $query->orderBy('created_at', 'desc');
                }
            ]
        );

        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return redirect()->route('admin.orders.list', ['status' => 'all']);
        }

        // The places the order's own market delivers to, whichever markets whoever is reading may see.
        $markets = app(MarketOfASettingsRow::class);
        $deliveryCountry = $markets->servedIn(rows: $this->deliveryCountryCodeRepo->getList(dataLimit: 'all'), table: 'delivery_country_codes', market: $order['storefront_country']);
        $countries = $countryRestrictStatus ? $service->getDeliveryCountryArray(deliveryCountryCodes: $deliveryCountry) : GlobalConstant::COUNTRIES;
        $zipCodes = $zipRestrictStatus
            ? $markets->servedIn(rows: $this->deliveryZipCodeRepo->getList(dataLimit: 'all'), table: 'delivery_zip_codes', market: $order['storefront_country'])
            : 0;

        if ($order['init_order_amount'] <= 0) {
            $this->orderRepo->updateWhere(
                params: ['id' => $id],
                data: ['init_order_amount' => $order['order_amount']]
            );
        }

        $physicalProduct = false;
        foreach ($order->details ?? [] as $orderDetail) {
            $orderDetailProduct = json_decode($orderDetail?->product_details, true);
            if (
                (isset($orderDetail?->product?->product_type) && $orderDetail->product->product_type === 'physical') ||
                (isset($orderDetailProduct['product_type']) && $orderDetailProduct['product_type'] === 'physical')
            ) {
                $physicalProduct = true;
                break;
            }
        }
        $whereNotIn = ['order_group_id' => ['def-order-group'], 'id' => [$order['id']]];
        $linkedOrders = $this->orderRepo->getListWhereNotIn(
            filters: ['order_group_id' => $order['order_group_id']],
            whereNotIn: $whereNotIn,
            dataLimit: 'all'
        );

        // The SHOP's own deliveries. `seller_id` alone is not a shop: every in-house order carries `seller_id` 1 (CartManager writes
        // `added_by == 'admin' ? 1 : $product->user_id`), which is also the id of the first registered vendor, so the two shops counted
        // each other's deliveries. `seller_is` is what tells a vendor's order from the store's.
        $totalDelivered = $this->orderRepo->getListWhereCount(filters: [
            'seller_is' => $order['seller_is'],
            'seller_id' => $order['seller_id'],
            'order_status' => 'delivered',
            'order_type' => 'default_type',
        ]);
        $sellerId = ($order['seller_is'] === 'seller' && $order['shipping_responsibility'] === 'sellerwise_shipping') ? $order['seller_id'] : 0;

        $deliveryMen = $this->deliveryManRepo->getListWhere(filters: ['is_active' => 1, 'seller_id' => $sellerId], dataLimit: 'all')->loadMissing('storage');
        $isOrderOnlyDigital = $orderService->getCheckIsOrderOnlyDigital(order: $order);
        $previousOrder = $this->orderRepo->getPreviousFirstOrderWhere(id: $id);
        $nextOrder = $this->orderRepo->getNextFirstOrderWhere(id: $id);
        $relations = [
            'brand',
            'category',
            'seller.shop',
        ];
        $allProductsList = $this->productRepo->getListWhere(
            filters: ['added_by' => 'in_house'],
            relations: $relations,
            dataLimit: 10
        );
        $isOrderEditable = $this->orderEditService->checkIsOrderEditable(order: $order, type: 'admin');
        Session::forget($this->orderEditService->getOrderEditSessionKey(orderId: $order['id']));

        $orderProductsSession = $this->orderEditService->getOrderEditSession(order: $order);
        $editOrderSummary = $this->generateEditOrderSummary(order: $order, editedOrder: ($orderProductsSession['product_list'] ?? []), data: [
            'edit_by' => 'admin',
            'edited_user_id' => auth()->guard('admin')->id(),
            'edited_user_name' => auth()->guard('admin')->user()->name,
        ]);

        $orderEditPaymentHistory = $this->orderEditHistoryRepo->getListWhere(
            filters: ['order_id' => $order['id']],
            dataLimit: 'all'
        );
        // The buyer's OWN orders (A2-10): counted by `customer_id` alone, a guest's order filed under the same id -- a guest checkout takes
        // its id from `guest_users`' own counter, whose floor is 1 as the customers' is -- was counted beside this buyer's name.
        $buyer = ['customer_id' => $order['customer_id'], 'is_guest' => $order['is_guest'] ?? 0];
        $orderCount = $order['order_type'] === 'default_type'
            ? $this->orderRepo->getListWhereCount(filters: $buyer)
            : $this->orderRepo->getListWhereCount(filters: $buyer + ['order_type' => 'POS']);

        $view = $order['order_type'] === 'default_type' ? 'admin-views.order.order-details' : 'admin-views.pos.order.order-details';

        return view($view, compact(
            'order', 'linkedOrders', 'deliveryMen', 'totalDelivered',
            'companyName', 'companyWebLogo', 'physicalProduct',
            'countryRestrictStatus', 'zipRestrictStatus', 'countries', 'zipCodes',
            'orderCount', 'isOrderOnlyDigital', 'previousOrder', 'nextOrder',
            'allProductsList', 'isOrderEditable', 'orderProductsSession',
            'editOrderSummary', 'orderEditPaymentHistory'
        ));
    }

    /** The order as it is read beside its list. The page of the order writes when it is opened (what the order first came to, the edit it forgets); this one does not. */
    public function getQuickView(Request $request, string|int $id, OrderAtAGlance $glance): JsonResponse
    {
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id], relations: OrderAtAGlance::RELATIONS);
        abort_if(boolean: is_null($order), code: 404);

        return response()->json([
            'title' => translate('Order') . ' ' . $order['id'],
            'name' => (string) $order['id'],
            'href' => route('admin.orders.details', ['id' => $order['id']]),
            'status' => $order['order_status'],
            'state' => view('admin-views.order.partials._state', ['status' => $order['order_status']])->render(),
            'view' => view('admin-views.order.partials._glance', $glance->of(order: $order) + ['moves' => $request->boolean('moves')])->render(),
        ]);
    }

    public function generateInvoice(string|int $id)
    {
        $companyPhone = getWebConfig(name: 'company_phone');
        $companyEmail = getWebConfig(name: 'company_email');
        $companyName = getWebConfig(name: 'company_name');
        $companyWebLogo = getWebConfig(name: 'company_web_logo');
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id], relations: ['seller', 'shipping', 'details']);
        abort_if(boolean: is_null($order), code: 404);
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $order['details']->first()->seller_id]);
        $invoiceSettings = getWebConfig(name: 'invoice_settings');
        if (is_null(getWebConfig(name: 'company_web_logo_png'))) {
            $logo = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'company_web_logo'])?->value ?? '';
            $this->businessSettingRepo->updateOrInsert(type: 'company_web_logo_png', value: is_array($logo) ? json_encode($logo) : $logo);
        }
        app(StorefrontCurrency::class)->withinOrderCurrency(order: $order, callback: function () use ($order, $vendor, $companyPhone, $companyEmail, $companyName, $companyWebLogo, $invoiceSettings): void {
            $mpdfView = PdfView::make('admin-views.order.invoice',
                compact('order', 'vendor', 'companyPhone', 'companyEmail', 'companyName', 'companyWebLogo', 'invoiceSettings')
            );
            $this->generatePdf(view: $mpdfView, filePrefix: 'order_invoice_', filePostfix: $order['id'], pdfType: 'invoice');
        });
    }

    public function updateStatus(
        Request                       $request,
        DeliveryManWalletService      $deliveryManWalletService,
        OrderStatusHistoryService     $orderStatusHistoryService,
    ): JsonResponse
    {
        // The posted status is one of the eight the column may hold. This screen asked nothing, so `order_status=banana` was stored, the
        // lines were written `banana` too, their units were deducted a second time as if the parcel had gone back out, and the operator
        // was answered `status_change_successfully`. The bulk action below has always asked, against a narrower list of its own.
        if (!in_array($request['order_status'], Order::ORDER_STATUSES, true)) {
            return response()->json(['status' => 0, 'message' => translate('unsupported_order_status')], 422);
        }

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['id']], relations: ['customer', 'seller.shop', 'deliveryMan', 'latestEditHistory']);
        if (!$order) {
            return response()->json(['status' => 0, 'message' => translate('Order_not_found')], 404);
        }

        if (!$order['is_guest'] && !isset($order['customer'])) {
            return response()->json([
                'status' => 0,
                'message' => translate('account_has_been_deleted_you_can_not_change_the_status'),
            ]);
        }

        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the offline payment information before changing the order status.'),
            ]);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the due payment has been paid before changing the order status.'),
            ]);
        }

        if ($order['payment_method'] !== 'cash_on_delivery' && $order['edit_return_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method !== 'cash_on_delivery' && $order?->latestEditHistory?->order_return_payment_status == 'pending') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please return the amount first before changing the order status.'),
            ]);
        }
        if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $request['order_status'] == 'delivered') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please mark as paid before delivered this order.'),
            ]);
        }

        // The same question the other four channels ask about the order's own money (D1-11). The gate above refuses a delivery while the
        // money an ORDER EDIT owes is unpaid; this one is that rule one step earlier, for the order itself, and the reader answers it for
        // every channel. Under the default reading this channel answers what it always answered -- nothing.
        if ($moneyFirst = WhenADeliveryNeedsItsMoneyFirst::refusalKey(channel: WhenADeliveryNeedsItsMoneyFirst::ADMIN_PANEL, facts: new DeliveryMoneyFacts(
            statusIsDelivered: $request['order_status'] == 'delivered',
            paymentMethod: (string) $order['payment_method'],
            paymentIsPaid: $order['payment_status'] == 'paid',
        ))) {
            return response()->json(['status' => 0, 'message' => translate($moneyFirst)]);
        }

        if ($request['order_status'] == 'delivered') {
            foreach ($order['details'] as $orderDetail) {
                $productDetails = json_decode($orderDetail?->product_details ?? '', true);
                if (
                    $productDetails['product_type'] == 'digital' &&
                    (isset($productDetails['digital_product_type']) && $productDetails['digital_product_type'] == 'ready_after_sell') &&
                    is_null($orderDetail['digital_file_after_sell'])
                ) {
                    return response()->json([
                        'status' => 0,
                        'message' => translate('Please_upload_the_digital_product_files_first'),
                    ]);
                }
            }
        }
        // Delivered means every provider shipment of this order is delivered. An order with no provider
        // fulfillment (every existing order) is never blocked here.
        $blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order['id'], newStatus: (string) $request['order_status']);
        if ($blockedReason) {
            return response()->json([
                'status' => 0,
                'message' => $blockedReason,
            ]);
        }
        if ($waits = app(RefundApproval::class)->whyACancellationWaits(request: $request, order: $order)) {
            return response()->json(['status' => 0, 'message' => $waits]);
        }
        $this->orderRepo->updateStockOnOrderStatusChange(
            orderId: $request['id'],
            status: $request['order_status'],
            goodsAreFitForSale: $request->boolean(GoodsThatCameBack::FIELD),
        );

        // RF-04: the move to the status IS the claim on whatever that move pays for, and what a cancellation gives back to the customer's
        // wallet is paid in the transaction that made the move. Whether this one pays, how much, once per order and with its line in the
        // audit trail is one service for every writer of a status, because both panels carried a copy of it and the owner's answer to
        // E04-F10 has to land in all of them at once.
        $move = $this->cancellationRefund->claimAndPay(
            order: $order,
            status: $request['order_status'],
            channel: WhenADeliveryNeedsItsMoneyFirst::ADMIN_PANEL,
            by: LedgerActor::Admin,
        );
        // Cancelled and paid back in the moment between the question above and this move, so the answer to it is another one now. What the
        // move had already taken off the shelf goes back, since the order stays closed.
        if (!$move->claimed && $blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(
            orderId: (int) $order['id'],
            newStatus: (string) $request['order_status'],
        )) {
            $this->orderRepo->updateStockOnOrderStatusChange($request['id'], $order->fresh()['order_status']);

            return response()->json(['status' => 0, 'message' => $blockedReason]);
        }
        // The claim was already made here and its answer thrown away, so the loser of it carried on and paid the delivery again: the
        // courier credited twice, two `deliveryman_charge` rows against one delivery, the shop settled twice (E-12, RF-04).
        if ($request['order_status'] == 'delivered' && !$move->claimed) {
            return response()->json(['status' => 0, 'message' => translate('order_is_already_delivered')]);
        }

        if ($request['order_status'] == 'delivered') {
            $this->orderRepo->update(id: $request['id'], data: ['payment_status' => 'paid', 'is_pause' => 0]);
            $this->orderDetailRepo->updateWhere(params: ['order_id' => $order['id']], data: ['delivery_status' => $request['order_status'], 'payment_status' => 'paid']);
            // An edit has written a day of its own, and the days of a return are counted from the delivery.
            $this->orderDetailRepo->updateWhere(params: ['order_id' => $order['id']] + ($order['edited_status'] ? [] : ['refund_started_at' => null]), data: ['refund_started_at' => now()]);
        }
        app(BnplOrderDesk::class)->afterTheMove(orderId: $order['id'], status: $request['order_status']);
        event(new OrderStatusEvent(key: $request['order_status'], type: 'customer', order: $order));
        if ($request['order_status'] == 'canceled') {
            event(new OrderStatusEvent(key: 'canceled', type: 'delivery_man', order: $order));
        }
        if ($order['seller_is'] == 'seller') {
            if ($request['order_status'] == 'canceled') {
                event(new OrderStatusEvent(key: 'canceled', type: 'seller', order: $order));
            } elseif ($request['order_status'] == 'delivered') {
                event(new OrderStatusEvent(key: 'delivered', type: 'seller', order: $order));
            }
        }

        app(PointsOfADelivery::class)->credit(
            channel: WhenADeliveryEarnsPoints::ADMIN_PANEL,
            order: $order,
            isDelivered: $request['order_status'] == 'delivered',
            surface: 'admin_panel.order_status',
        );

        OrderManager::generateReferBonusForFirstOrder(orderId: $order['id']);

        if ($order['delivery_man_id'] && $request->order_status == 'delivered') {
            $deliveryManWalletService->creditTheDelivery(
                deliveryManId: $order['delivery_man_id'],
                chargeInBaseMoney: $order['deliveryman_charge'] ?? 0,
                cashInHandInBaseMoney: $order['payment_method'] == 'cash_on_delivery' ? $order['order_amount'] : 0,
                creditedBy: 'admin',
                creditorId: 0,
                order: $order,
            );
        }

        $orderStatusHistoryData = $orderStatusHistoryService->getOrderHistoryData(orderId: $request['id'], userId: 0, userType: 'admin', status: $request['order_status']);
        $this->orderStatusHistoryRepo->add($orderStatusHistoryData);
        OrderManager::removeOldStatusHistory(orderId: $request['id'], orderStatus: $request['order_status']);

        $transaction = $this->orderTransactionRepo->getFirstWhere(params: ['order_id' => $order['id']]);
        if (isset($transaction) && $transaction['status'] == 'disburse') {
            return response()->json($move->answer(message: translate('status_change_successfully')));
        }
        if ($request['order_status'] == 'delivered' && $order['seller_id'] != null) {
            $this->orderRepo->manageWalletOnOrderStatusChange(order: $order, receivedBy: 'admin');
        }
        if ($request['order_status'] == 'delivered') {
            $referredUser = ReferralCustomer::where('user_id', $order?->customer?->id)->first();
            if ($referredUser?->delivered_notify != 1) {
                event(new OrderStatusEvent(key: 'your_referred_customer_order_has_been_delivered', type: 'promoter', order: $order));
                ReferralCustomer::where('user_id', $order?->customer?->id)->update(['delivered_notify' => 1]);
            }
        }
        return response()->json($move->answer(message: translate('status_change_successfully')));
    }

    /**
     * Apply one status change to many orders.
     *
     * Delegates to updateStatus() per order rather than reimplementing it. That
     * method carries every guard (deleted customer, unconfirmed offline payment,
     * outstanding due or return amount, missing digital files) and every side
     * effect (stock, status history, customer/seller/deliveryman events, loyalty
     * points, deliveryman wallet, vendor settlement). A second copy of that would
     * drift, and the drift would be silent money and stock errors.
     *
     * Partial success is the normal outcome: an order that fails its guards is
     * skipped and reported by number, so the operator learns which ones need
     * attention instead of the whole batch failing.
     *
     * Every collaborator updateStatus() takes is taken here and handed on, which
     * is why they are listed again on a method that uses none of them itself: the
     * container fills a controller method's parameters, and nothing fills the
     * arguments of a call. One of them once went missing from this call and the
     * route answered 500 to every batch until a test drove it, so the list is
     * not decoration.
     */
    public function bulkUpdateStatus(
        Request                       $request,
        DeliveryManWalletService      $deliveryManWalletService,
        OrderStatusHistoryService     $orderStatusHistoryService,
    ): JsonResponse
    {
        $ids = array_values(array_unique(array_filter((array) $request->input('ids', []))));
        // Not cast: `order_status[]=x` would throw before the allow-list below could refuse it.
        $status = is_string($request->input('order_status')) ? $request->input('order_status') : '';

        if (empty($ids)) {
            return response()->json(['status' => 0, 'message' => translate('select_at_least_one_order')], 422);
        }
        if (!in_array($status, self::BULK_STATUSES, true)) {
            return response()->json(['status' => 0, 'message' => translate('unsupported_order_status')], 422);
        }
        if (count($ids) > self::BULK_LIMIT) {
            return response()->json([
                'status' => 0,
                'message' => translate('select_no_more_than') . ' ' . countOf(of: 'order', count: self::BULK_LIMIT),
            ], 422);
        }

        $updated = 0;
        $skipped = [];
        $owed = [];

        foreach ($ids as $id) {
            $single = new Request(['id' => $id, 'order_status' => $status, SecondApprover::REASON_FIELD => $request->input(SecondApprover::REASON_FIELD)]);
            $single->setUserResolver($request->getUserResolver());

            $result = $this->updateStatus(
                $single,
                $deliveryManWalletService,
                $orderStatusHistoryService,
            );
            $payload = $result->getData(true);

            if (($payload['status'] ?? 0) === 1) {
                $updated++;
            } else {
                $skipped[] = ['id' => $id, 'reason' => $payload['message'] ?? translate('could_not_be_updated')];
            }
            if ($payload[CancellationRefundOutcome::OWED_FLAG] ?? false) {
                $owed[] = $id;
            }
        }

        return response()->json(CancellationRefundOutcome::answerForMany(owedOn: $owed, answer: [
            'status' => $updated > 0 ? 1 : 0,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => $updated > 0
                ? strtr(translate('updated_:things'), [':things' => countOf(of: 'order', count: $updated)])
                : translate('no_orders_could_be_updated'),
        ]));
    }

    public function updateAddress(Request $request, OrderAddressUpdateService $addressUpdateService): RedirectResponse
    {
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id']], relations: ['seller.shop', 'deliveryMan']);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        try {
            $addressUpdateService->update(order: $order, addressType: $request['address_type'], input: $request->all());
        } catch (ValidationException $exception) {
            ToastMagic::error($exception->validator->errors());
            return back();
        }

        if ($order->seller_is == 'seller') {
            OrderStatusEvent::dispatch('order_edit_message', 'seller', $order);
        }

        if ($order->delivery_type == 'self_delivery' && $order->delivery_man_id) {
            OrderStatusEvent::dispatch('order_edit_message', 'delivery_man', $order);
        }

        ToastMagic::success(translate('successfully_updated'));
        return back();
    }

    public function updateDeliverInfo(Request $request): RedirectResponse
    {
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id']]);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        $updateData = [
            'delivery_type' => 'third_party_delivery',
            'delivery_service_name' => $request['delivery_service_name'],
            'third_party_delivery_tracking_id' => $request['third_party_delivery_tracking_id'],
            'delivery_man_id' => null,
            'deliveryman_charge' => 0,
            'expected_delivery_date' => null,
        ];
        $this->orderRepo->update(id: $request['order_id'], data: $updateData);

        ToastMagic::success(translate('updated_successfully'));
        return back();
    }

    public function addDeliveryMan(string|int $order_id, string|int $delivery_man_id): JsonResponse
    {
        if ($delivery_man_id == 0) {
            return response()->json([], 401);
        }

        $orderData = $this->orderRepo->getFirstWhere(params: ['id' => $order_id]);
        $order = [
            'seller_is' => $orderData->seller_is,
            'delivery_man_id' => $delivery_man_id,
            'delivery_type' => 'self_delivery',
            'delivery_service_name' => null,
            'third_party_delivery_tracking_id' => null,
        ];

        if ($orderData['delivery_man_id'] != $delivery_man_id) {
            $order['deliveryman_assigned_at'] = Carbon::now();
        }

        $this->orderRepo->update(id: $order_id, data: $order);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $order_id], relations: ['seller.shop', 'deliveryMan']);

        event(new OrderStatusEvent(key: 'new_order_assigned_message', type: 'delivery_man', order: $order));

        /** For Seller Product Send Notification */
        if ($order['seller_is'] == 'seller') {
            event(new OrderStatusEvent(key: 'delivery_man_assign_by_admin_message', type: 'seller', order: $order));
        }
        /** end */

        return response()->json(['status' => true], 200);
    }

    public function updateAmountDate(Request $request): JsonResponse
    {
        // The figure an operator types is money the platform will owe the courier: a number, never below zero. This screen asked nothing,
        // so `field_val=-50` was recorded and the delivery then DEBITED the courier by fifty with no ledger row naming it, because
        // `DeliveryManWalletService::creditTheDelivery()` adds the charge before it returns early on a charge of zero or less. A missing
        // `field_val` wrote null into a NOT NULL column.
        if ($request['field_name'] === 'deliveryman_charge' && Validator::make($request->all(), [
            'field_val' => ['required', ...Order::DELIVERY_CHARGE_RULES],
        ])->fails()) {
            return response()->json(['status' => 0, 'message' => translate('delivery_charge_cannot_be_less_than_zero')], 422);
        }

        $userId = 0;
        $status = $this->orderRepo->updateAmountDate(request: $request, userId: $userId, userType: 'admin');
        // Nothing was written -- the field is not one this screen edits, or the order is not there -- so the courier is not told about a
        // change that did not happen. The 403 was already answered; the notification below used to go out beside it, and the message said
        // the charge had been added. The seller's own twin has always returned here.
        if (!$status) {
            return response()->json(['status' => 0, 'message' => translate('invalid_request')], 403);
        }
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id']], relations: ['customer', 'deliveryMan']);

        $fieldName = $request['field_name'];
        $message = '';
        if ($fieldName == 'expected_delivery_date') {
            OrderStatusEvent::dispatch('expected_delivery_date', 'delivery_man', $order);
            $message = translate("expected_delivery_date_added_successfully");

        } elseif ($fieldName == 'deliveryman_charge') {
            OrderStatusEvent::dispatch('delivery_man_charge', 'delivery_man', $order);
            $message = translate("deliveryman_charge_added_successfully");
        }

        return response()->json(['status' => $status, 'message' => $message], $status ? 200 : 403);
    }

    public function getCustomers(Request $request): JsonResponse
    {
        $allCustomer = ['id' => 'all', 'text' => translate('All_Customer')];
        // Narrowed before it is cut to one page of names, or a customer of the employee's orders would be cut for one who is not.
        $found = $this->customerRepo->getCustomerNameList(
            request: $request,
            dataLimit: $this->customerPickers->areNarrowed(request: $request) ? 'all' : DEFAULT_DATA_LIMIT,
        );
        $customers = $this->customerPickers->keepThoseOf(request: $request, customers: $found, list: Order::class)
            ->take(DEFAULT_DATA_LIMIT)
            ->toArray();
        array_unshift($customers, $allCustomer);

        return response()->json($customers);
    }

    public function updatePaymentStatus(Request $request): JsonResponse
    {
        // The posted status is one of the two the column may hold. It was written straight through: `payment_status=banana` was stored
        // and answered `status_change_successfully`, and a request carrying no `payment_status` at all reached the UPDATE with null and
        // was a 500 on a column that is NOT NULL. The three API routes that change this status have asked `in:paid,unpaid` all along;
        // both panels asked nothing.
        if (!in_array($request['payment_status'], Order::PAYMENT_STATUSES, true)) {
            return response()->json([
                'status' => 0,
                'message' => translate('payment_status_must_be_paid_or_unpaid'),
            ], 422);
        }

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['id']]);
        if (!$order) {
            return response()->json(['status' => 0, 'message' => translate('Order_not_found')], 404);
        }

        if ($order['is_guest'] == '0' && !isset($order['customer'])) {
            return response()->json([
                'status' => 0,
                'message' => translate('account_has_been_deleted_you_can_not_change_the_status'),
            ]);
        }
        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the offline payment information before editing this order.'),
            ]);
        }
        // G-14: the change records itself. This panel is the ONLY surface that can put a paid order back to unpaid -- the shop's three
        // surfaces each refuse it -- and the trail said nothing about it, because `Order` is in no subject map an observer watches. Who
        // may do this and why the power stays is in `OrderPaymentStatusByHand`; whether a line that cannot be written may STOP the
        // correction is the operator's, and it ships as it is today.
        app(OrderPaymentStatusByHand::class)->change(
            order: $order,
            to: $request['payment_status'],
            write: fn (): mixed => $this->orderRepo->update(id: $request['id'], data: ['payment_status' => $request['payment_status']]),
        );

        return response()->json([
            'status' => 1,
            'message' => translate('status_change_successfully')
        ]);
    }

    public function filterInHouseOrder(): RedirectResponse
    {
        if (session()->has('show_inhouse_orders') && session('show_inhouse_orders') == 1) {
            session()->put('show_inhouse_orders', 0);
        } else {
            session()->put('show_inhouse_orders', 1);
        }
        return back();
    }

    public function uploadDigitalFileAfterSell(UploadDigitalFileAfterSellRequest $request): RedirectResponse
    {
        $orderDetails = $this->orderDetailRepo->getFirstWhere(['id' => $request['order_id']]);
        if (!$orderDetails) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        $digitalFileAfterSell = $this->digitalFiles->replace(oldName: $orderDetails['digital_file_after_sell'], file: $request->file('digital_file_after_sell'));

        if ($this->orderDetailRepo->update(id: $orderDetails['id'], data: ['digital_file_after_sell' => $digitalFileAfterSell])) {
            ToastMagic::success(translate('digital_file_upload_successfully'));
        } else {
            ToastMagic::error(translate('digital_file_upload_failed'));
        }
        return back();
    }

    public function downloadDigitalFile(string|int $id): BinaryFileResponse
    {
        $orderDetails = $this->orderDetailRepo->getFirstWhere(['id' => $id]);
        abort_if($orderDetails === null, 404);

        return $this->digitalFiles->download(name: $orderDetails->deliveredDigitalFile()) ?? abort(404);
    }

    public function getEditOrderProductModalView(Request $request): JsonResponse
    {
        $productSubtotal = $cartItems['productSubtotal'] ?? 0;
        $product = $this->productRepo->getFirstWhereWithCount(
            params: ['id' => $request['product_id']],
            withCount: ['reviews'],
            relations: ['brand', 'category', 'rating', 'tags', 'digitalVariation', 'clearanceSale' => function ($query) {
                return $query->active();
            }],
        );
        $productAuthorIds = $this->productService->getProductAuthorsInfo(product: $product)['ids'];
        $digitalProductAuthors = $this->authorRepo->getListWhere(dataLimit: 'all');
        $productPublishingHouseIds = $this->productService->getProductPublishingHouseInfo(product: $product)['ids'];
        $publishingHouseRepo = $this->publishingHouseRepo->getListWhere(dataLimit: 'all');
        return response()->json([
            'htmlView' => view('admin-views.order.partials._quick-view', compact('product', 'digitalProductAuthors', 'productAuthorIds', 'productPublishingHouseIds', 'publishingHouseRepo', 'productSubtotal'))->render(),
        ]);
    }

}
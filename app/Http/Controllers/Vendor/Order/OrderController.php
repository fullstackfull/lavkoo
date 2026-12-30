<?php

namespace App\Http\Controllers\Vendor\Order;

use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Marketplace\GoodsThatCameBack;
use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DeliveryCountryCodeRepositoryInterface;
use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\OrderEditHistoryRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Contracts\Repositories\OrderTransactionRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\GlobalConstant;
use App\Events\OrderStatusEvent;
use App\Exports\OrderExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\UploadDigitalFileAfterSellRequest;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderEditHistory;
use App\Models\ReferralCustomer;
use App\Services\CustomerWalletService;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Referral\WhatAReferralRewardPays;
use App\Services\Storefront\MarketOfASettingsRow;
use App\Services\Wallet\WalletCreditRefused;
use App\Services\DeliveryCountryCodeService;
use App\Services\DeliveryManWalletService;
use App\Services\DigitalProductFileService;
use App\Services\OrderAddressUpdateService;
use App\Services\OrderEditReturnAmountService;
use App\Services\OrderEditService;
use App\Services\OrderService;
use App\Services\OrderStatusHistoryService;
use App\Services\Orders\OrderAtAGlance;
use App\Services\Panel\OrderOfAList;
use App\Services\Referral\ReferralRewardService;
use App\Traits\CustomerTrait;
use App\Traits\OrderEditManager;
use App\Traits\PdfGenerator;
use App\Utils\OrderManager;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View as PdfView;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\Marketplace\SellerOrderBreakdownService;
use App\Services\Marketplace\SellerOrderTimelineService;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Vendor\NextStepOfAParcel;
use App\Services\Vendor\ParcelsOnTheTable;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Services\Refund\WhatAnEditGivesBack;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Loyalty\PointsOfADelivery;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Services\Money\DecimalAmount;
use App\Services\Refund\RefundClaims;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Payments\DeliveryMoneyFacts;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;
use App\Services\Payments\WhoConfirmsAPayment;

class OrderController extends BaseController
{
    use CustomerTrait;
    use PdfGenerator;
    use OrderEditManager;

    public function __construct(
        private readonly OrderRepositoryInterface                   $orderRepo,
        private readonly CustomerRepositoryInterface                $customerRepo,
        private readonly VendorRepositoryInterface                  $vendorRepo,
        private readonly DeliveryManRepositoryInterface             $deliveryManRepo,
        private readonly DeliveryCountryCodeRepositoryInterface     $deliveryCountryCodeRepo,
        private readonly DeliveryZipCodeRepositoryInterface         $deliveryZipCodeRepo,
        private readonly OrderDetailRepositoryInterface             $orderDetailRepo,
        private readonly OrderStatusHistoryRepositoryInterface      $orderStatusHistoryRepo,
        private readonly OrderTransactionRepositoryInterface        $orderTransactionRepo,
        private readonly BusinessSettingRepositoryInterface         $businessSettingRepo,
        private readonly OrderEditService                           $orderEditService,
        private readonly ProductRepositoryInterface                 $productRepo,
        private readonly OrderEditHistoryRepositoryInterface        $orderEditHistoryRepo,
        private readonly DigitalProductFileService                  $digitalFiles,
        private readonly ReferralRewardService                      $referralRewards,
        private readonly CancellationRefund                         $cancellationRefund,
        private readonly WhatAnEditGivesBack                        $editReturn,
        private readonly MoneyHeldUntilDelivery                     $moneyHeld,
        private readonly ParcelsOnTheTable                          $parcels,
        private readonly NextStepOfAParcel                          $nextStep,
    )
    {
    }

    /**
     * @param Request|null $request
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $seller = auth('seller')->user();
        $vendorId = $seller['id'];
        $searchValue = $request['searchValue'];
        $filter = $request['filter'];
        $dateType = $request['date_type'];
        $from = $request['from'];
        $to = $request['to'];
        $status = $request['status'];
        $deliveryManId = $request['delivery_man_id'];
        $this->orderRepo->updateWhere(params: ['seller_id' => $vendorId, 'seller_is' => 'seller', 'checked' => 0], data: ['checked' => 1]);
        $sellerPos = getWebConfig(name: 'seller_pos');

        $paymentPaidStatus = $request['payment_status'] ?? [];
        $orderStatus = $request['order_current_status'] ?? [];

        $relation = ['customer', 'shipping', 'shippingAddress', 'deliveryMan', 'billingAddress', 'details.productAllStatus', 'latestEditHistory'];
        $filters = [
            'order_status' => $status == 'all' ? $orderStatus : $status,
            'order_type' => $request['filter'],
            'date_type' => $dateType,
            'from' => $request['from'],
            'to' => $request['to'],
            'delivery_man_id' => $request['delivery_man_id'],
            'customer_id' => $request['customer_id'],
            'seller_id' => $vendorId,
            'seller_is' => 'seller',
        ];
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }
        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        if ($status == 'all') {
            $filterWhereIn['order_status'] = $orderStatus;
        }

        $orderTypes = $request['order_types'] ?? [];
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
        }

        $statusCounts = $this->orderRepo->getStatusCounts(
            filters: $filters,
            whereIn: $filterWhereIn,
            searchValue: $searchValue,
            servedBySeller: $vendorId,
        );

        $allOrdersInfo = [
            'pending_order' => $statusCounts['pending'] ?? 0,
            'confirmed_order' => $statusCounts['confirmed'] ?? 0,
            'processing_order' => $statusCounts['processing'] ?? 0,
            'out_for_delivery_order' => $statusCounts['out_for_delivery'] ?? 0,
            'delivered_order' => $statusCounts['delivered'] ?? 0,
            'canceled_order' => $statusCounts['canceled'] ?? 0,
            'returned_order' => $statusCounts['returned'] ?? 0,
            'failed_order' => $statusCounts['failed'] ?? 0,
        ];


        $sorting = $this->orderAsked(request: $request, sellerId: $vendorId);
        $leaving = $status === 'all' ? $this->parcels->leavingToday(sellerId: $vendorId, inFront: 4) : null;
        $orders = $this->orderRepo->getListWhereIn(orderBy: $sorting->orderBy(), searchValue: $searchValue, filters: $filters, whereIn: $filterWhereIn, relations: $relation, dataLimit: PagedList::sizeOrTheShopsDefault(), servedBySeller: $vendorId);
        $sellers = $this->vendorRepo->getByStatusExcept(status: 'pending', relations: ['shop']);

        $nextStep = $this->nextStep;
        $customer = "all";
        if (isset($request['customer_id']) && $request['customer_id'] != 'all' && !is_null($request->customer_id) && $request->has('customer_id')) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']], servedBySeller: auth('seller')->id());
        }

        $vendorId = $request['seller_id'];
        $customerId = $request['customer_id'];
        $customers = $this->customerRepo->getCustomerNameList(request: $request, dataLimit: 'all', servedBySeller: app(CustomersASellerMayServe::class)->panelSeller())->toArray();
        array_unshift($customers, ['id' => 'all', 'text' => translate('All_Customer')]);
        return view('vendor-views.order.list', compact(
            'orders',
            'searchValue',
            'from', 'to',
            'filter',
            'sellers',
            'customers',
            'vendorId',
            'customerId',
            'dateType',
            'searchValue',
            'status',
            'seller',
            'customer',
            'sellerPos',
            'deliveryManId',
            'allOrdersInfo',
            'paymentPaidStatus',
            'orderStatus',
            'orderTypes',
            'sorting',
            'leaving',
            'nextStep',
        ));
    }

    /** Amounts stand in an order only where the shop has sold in one money: 100 dinars are not less than 101 riyals. */
    private function orderAsked(Request $request, int|string $sellerId): OrderOfAList
    {
        $sellsInOneMoney = Order::query()->withOnly([])->where(['seller_is' => 'seller', 'seller_id' => $sellerId])->distinct()->count('currency_code') < 2;

        return OrderOfAList::asked(request: $request, columns: [
            'number' => ['id', OrderOfAList::DAYS],
            'amount' => $sellsInOneMoney ? ['order_amount', OrderOfAList::FIGURES] : null,
        ], byItself: '-number');
    }

    /** The order as it is read beside its list: the shop's own only. The page of the order writes when it is opened; this one does not. */
    public function getQuickView(string|int $id, OrderAtAGlance $glance, SellerOrderBreakdownService $breakdown): JsonResponse
    {
        $sellerId = auth('seller')->id();
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $id, 'seller_id' => $sellerId, 'seller_is' => 'seller'], relations: OrderAtAGlance::RELATIONS);
        abort_if(boolean: is_null($order), code: 404);

        return response()->json([
            'title' => translate('Order') . ' ' . $order['id'],
            'name' => (string) $order['id'],
            'href' => route('vendor.orders.details', [$order['id']]),
            'status' => $order['order_status'],
            'state' => view('vendor-views.order.partials._state', ['status' => $order['order_status']])->render(),
            'view' => view('vendor-views.order.partials._glance', $glance->of(order: $order) + [
                'next' => $this->nextStep->of(order: $order),
                'earning' => $breakdown->breakdownFor(orderId: $order['id'], sellerId: $sellerId),
            ])->render(),
        ]);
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
            // Scope to the signed-in seller's own order — without it a seller could pass another
            // vendor's order id and debit THAT vendor's wallet (cross-vendor forced disbursement).
            $order = $this->orderRepo->getFirstWhere(params: ['id' => $validated['order_id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller'], relations: ['latestEditHistory']);
            if (!$order) {
                ToastMagic::error(translate('Order_not_found'));
                return redirect()->back();
            }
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
            DB::beginTransaction();

            // RF-03, the vendor panel's half: the amount is claimed by zeroing it before the money moves. See the admin handler.
            if (!$claims->claimReturnAmount(orderId: $validated['order_id'], amount: $returnAmount)) {
                DB::rollBack();
                ToastMagic::error(translate('Return_amount_must_be_equal_to_return_amount'));
                return redirect()->back();
            }

            // D1-10: taken out of what the order's payments still hold. See the admin handler.
            $payout = $this->editReturn->take(order: $order, stored: $returnAmount, by: $validated['order_return_payment_method']);

            if ($validated['order_return_payment_method'] == "wallet") {
                // The customer is the one the ORDER names, as the admin handler has always read it. This screen read
                // `Helpers::getCustomerInformation($request)` instead, which answers the signed-in CUSTOMER of the request — a seller's
                // request never has one, so it answered 'offline', the wallet branch never ran and the seller's earnings were never
                // reduced, while the amount owed was cleared and the order total lowered all the same. The customer's money was erased
                // without being paid, every time a vendor returned an amount to a wallet.
                if ($order['is_guest'] || empty($order['customer_id'])) {
                    DB::rollBack();
                    ToastMagic::error(translate('Amount_returned_currently_not_possible_to_wallet'));
                    return redirect()->back();
                }

                // Out of what the platform holds of the order, and not out of the shop's earnings: the delivery pays the shop only for the goods that are left,
                // so a shop charged for the return as well would pay it twice. What a shop says it handed over itself leaves the money where it is.
                $this->moneyHeld->take(order: $order, amount: $returnAmount);

                $posting = $this->editReturn->posting(payout: $payout, order: $order, stored: $returnAmount);
                $walletCredit = $posting === null ? null : CustomerWalletWriter::write(
                    customerId: $order['customer_id'],
                    posting: $posting,
                    origin: LedgerOrigin::order(id: $order['id'], by: LedgerActor::Seller),
                );
                if ($walletCredit === false) {
                    throw new WalletCreditRefused(customerId: $order['customer_id'], amount: (float) $returnAmount);
                }
            }

            $data = $orderEditReturnAmountService->getReturnAmountData($validated, $returnAmount);
            $data += [
                'edit_by' => 'seller',
                'edited_user_id' => auth('seller')->id(),
                'edited_user_name' => auth('seller')->user()?->f_name . ' ' . auth('seller')->user()?->l_name,
            ];

            $this->orderEditHistoryRepo->updateWhere(params: ['id' => $order?->latestEditHistory['id']], data: $data);
            // `edit_return_amount` is not written again: the claim above has already zeroed it.
            $this->orderRepo->updateWhere(params: ['id' => $validated['order_id']], data: [
                'order_amount' => ($order['order_amount'] - $returnAmount),
            ]);

            DB::commit();
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $order['customer_id']]);
            $customerWalletService->sendPushNotificationMessage(request: $request, customer: $customer);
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

    public function orderDueAmountMarkAsPaid(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = $this->orderRepo->getFirstWhere(['id' => $validated['order_id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller']);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }
        if ($order->payment_status === 'paid') {
            ToastMagic::error(translate('Order_already_paid'));
            return back();
        }
        if ($refusal = WhoConfirmsAPayment::refusal(order: $order)) {
            ToastMagic::error($refusal);
            return back();
        }
        try {
            app(WhoConfirmsAPayment::class)->recordPaid(order: $order, write: function () use ($order, $validated): void {
                $order->update([
                    'payment_status' => 'paid',
                    'edit_due_amount' => 0,
                ]);
                $this->orderEditHistoryRepo->add([
                    'order_id' => $validated['order_id'],
                    'edit_by' => 'seller',
                    'edited_user_name' => auth()->guard('seller')->user()->f_name . ' ' . auth()->guard('seller')->user()->l_name,
                    'edited_user_id' => auth('seller')->id(),
                    'order_amount' => $order['order_amount'],
                    'order_due_amount' => 0,
                    'order_due_payment_status' => 'paid',
                    'order_due_payment_method' => 'marked_as_paid',
                    'order_due_transaction_ref' => '',
                    'order_due_payment_note' => 'Marked as paid by seller',
                    'order_return_amount' => 0,
                    'order_return_payment_status' => '',
                    'order_return_payment_method' => '',
                ]);
            });
            ToastMagic::success(translate('Mark_as_paid_successfully'));
        } catch (\Throwable $e) {
            report($e);
            ToastMagic::error(translate('something_went_wrong'));
        }
        return redirect()->back();
    }

    public function exportList(Request $request, $status): BinaryFileResponse|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $filters = [
            'order_status' => $status,
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['from'],
            'to' => $request['to'],
            'delivery_man_id' => $request['delivery_man_id'],
            'customer_id' => $request['customer_id'],
            'seller_id' => $vendorId,
            'seller_is' => 'seller',
        ];
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }
        $paymentPaidStatus = $request['payment_status'] ?? [];
        $orderStatus = $request['order_current_status'] ?? [];

        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        if ($status == 'all') {
            $filterWhereIn['order_status'] = $orderStatus;
        }

        $orderTypes = $request['order_types'] ?? [];
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
            $filters['order_type'] = $orderTypes;
        }

        $orders = $this->orderRepo->getListWhereIn(orderBy: $this->orderAsked(request: $request, sellerId: $vendorId)->orderBy(), searchValue: requestString('searchValue') ?: null, filters: $filters, whereIn: $filterWhereIn, relations: ['customer', 'seller.shop', 'details', 'orderDetails'], dataLimit: 'all', servedBySeller: auth('seller')->id());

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
        $seller = $this->vendorRepo->getFirstWhere(['id' => $vendorId]);
        $customer = [];
        if ($request['customer_id'] != 'all' && $request->has('customer_id')) {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']], servedBySeller: auth('seller')->id());
        }

        $data = [
            'data-from' => 'vendor',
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

    public function getCustomers(Request $request): JsonResponse
    {
        $allCustomer = ['id' => 'all', 'text' => translate('All_Customer')];
        $customers = $this->customerRepo->getCustomerNameList(request: $request, servedBySeller: app(CustomersASellerMayServe::class)->panelSeller())->toArray();
        array_unshift($customers, $allCustomer);

        return response()->json($customers);
    }

    public function generateInvoice(string|int $id): void
    {
        $companyPhone = getWebConfig(name: 'company_phone');
        $companyEmail = getWebConfig(name: 'company_email');
        $companyName = getWebConfig(name: 'company_name');
        $companyWebLogo = getWebConfig(name: 'company_web_logo');
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId])['gst'];

        $params = ['id' => $id, 'seller_id' => $vendorId, 'seller_is' => 'seller'];
        $relations = ['details', 'customer', 'shipping', 'seller'];
        $order = $this->orderRepo->getFirstWhere(params: $params, relations: $relations);
        abort_if(boolean: is_null($order), code: 404);
        $invoiceSettings = getWebConfig(name: 'invoice_settings');
        app(StorefrontCurrency::class)->withinOrderCurrency(order: $order, callback: function () use ($order, $vendor, $companyPhone, $companyEmail, $companyName, $companyWebLogo, $invoiceSettings): void {
            $mpdf_view = PdfView::make('vendor-views.order.invoice',
                compact('order', 'vendor', 'companyPhone', 'companyEmail', 'companyName', 'companyWebLogo', 'invoiceSettings')
            );
            $this->generatePdf(view: $mpdf_view, filePrefix: 'order_invoice_', filePostfix: $order['id'], pdfType: 'invoice');
        });
    }

    public function getView(string|int $id, DeliveryCountryCodeService $service, OrderService $orderService): View|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $params = ['id' => $id, 'seller_id' => $vendorId, 'seller_is' => 'seller'];
        $relations = ['seller.shop', 'deliveryMan', 'verificationImages', 'details' => function ($query) {
            $query->with(['product', 'productAllStatus', 'storage']);
        }, 'latestEditHistory', 'customer', 'shipping', 'offlinePayments', 'orderEditHistory' => function ($query) {
            return $query->orderBy('id', 'desc');
        }, 'orderStatusHistory' => function ($query) {
            $query->orderBy('created_at', 'desc');
        }];
        $order = $this->orderRepo->getFirstWhere(params: $params, relations: $relations);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return back();
        }

        if ($order['init_order_amount'] <= 0) {
            $this->orderRepo->updateWhere(params: ['id' => $id], data: ['init_order_amount' => $order['order_amount']]);
        }

        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');
        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        // The places the order's own market delivers to, whichever markets whoever is reading may see.
        $markets = app(MarketOfASettingsRow::class);
        $deliveryCountry = $markets->servedIn(rows: $this->deliveryCountryCodeRepo->getList(dataLimit: 'all'), table: 'delivery_country_codes', market: $order['storefront_country']);
        $countries = $countryRestrictStatus ? $service->getDeliveryCountryArray(deliveryCountryCodes: $deliveryCountry) : GlobalConstant::COUNTRIES;
        $zipCodes = $zipRestrictStatus
            ? $markets->servedIn(rows: $this->deliveryZipCodeRepo->getList(dataLimit: 'all'), table: 'delivery_zip_codes', market: $order['storefront_country'])
            : 0;

        $physicalProduct = false;
        if (isset($order->details)) {
            foreach ($order->details as $orderDetail) {
                $orderDetailProduct = json_decode($orderDetail?->product_details, true);
                if ($orderDetailProduct && isset($orderDetailProduct['product_type']) && $orderDetailProduct['product_type'] == 'physical') {
                    $physicalProduct = true;
                }
            }
        }

        $whereNotIn = [
            'order_group_id' => ['def-order-group'],
            'id' => [$order['id']],
        ];
        $linkedOrders = $this->orderRepo->getListWhereNotIn(filters: ['order_group_id' => $order['order_group_id']], whereNotIn: $whereNotIn, dataLimit: 'all');

        $filters = [
            'is_active' => 1,
            'seller_id' => $this->getDeliveryManPoolOwnerId(order: $order),
        ];
        $deliveryMen = $this->deliveryManRepo->getListWhere(filters: $filters, dataLimit: 'all')->loadMissing('storage');
        $isOrderOnlyDigital = $orderService->getCheckIsOrderOnlyDigital(order: $order);
        $previousOrder = $this->orderRepo->getPreviousFirstOrderWhere(id: $id, params: ['seller_id' => $vendorId, 'seller_is' => 'seller']);
        $nextOrder = $this->orderRepo->getNextFirstOrderWhere(id: $id, params: ['seller_id' => $vendorId, 'seller_is' => 'seller']);
        // What the search of the edit window offers before a word is typed: goods of this shop only, as the search itself answers. A product of the platform stood here
        // and could never be opened, because an order takes the goods of its own shop.
        $allProductsList = $this->productRepo->getListWithScope(
            orderBy: ['id' => 'desc'],
            scope: 'active',
            filters: [
                'added_by' => 'seller',
                'seller_id' => $order['seller_id'],
                'storefront_country' => app(ProductCodeScope::class)->countryOfOrder(orderId: $order['id']),
            ],
            relations: ['brand', 'category', 'seller.shop'],
            dataLimit: 10,
        );
        $isOrderEditable = $this->orderEditService->checkIsOrderEditable(order: $order, type: 'vendor');
        Session::forget($this->orderEditService->getOrderEditSessionKey(orderId: $order['id']));
        // The SHOP's own deliveries. `seller_id` alone is not a shop: every in-house order carries `seller_id` 1 (CartManager writes
        // `added_by == 'admin' ? 1 : $product->user_id`), which is also the id of the first registered vendor, so the two shops counted
        // each other's deliveries. `seller_is` is what tells a vendor's order from the store's.
        $totalDelivered = $this->orderRepo->getListWhereCount(filters: [
            'seller_is'    => $order['seller_is'],
            'seller_id'    => $order['seller_id'],
            'order_status' => 'delivered',
            'order_type'   => 'default_type',
        ]);
        $orderProductsSession = $this->orderEditService->getOrderEditSession(order: $order);
        $editOrderSummary = $this->generateEditOrderSummary(order: $order, editedOrder: ($orderProductsSession['product_list'] ?? []), data: [
            'edit_by' => 'admin',
            'edited_user_id' => auth()->guard('seller')->id(),
            'edited_user_name' => auth()->guard('seller')->user()->f_name . ' ' . auth()->guard('seller')->user()->l_name,
        ]);

        $orderEditPaymentHistory = $this->orderEditHistoryRepo->getListWhere(filters: ['order_id' => $order['id']], dataLimit: 'all');

        // The same two services the seller app reads. Keeping the panel on its own arithmetic is how
        // the two end up quoting a seller different margins for the same order.
        $sellerId = auth('seller')->id();
        $sellerEarning = app(SellerOrderBreakdownService::class)->breakdownFor(orderId: $order['id'], sellerId: $sellerId);
        $sellerTimeline = app(SellerOrderTimelineService::class)->timelineFor(orderId: $order['id'], sellerId: $sellerId)
            ?? ['events' => [], 'sla' => null];

        if ($order['order_type'] == 'default_type') {
            // The buyer's OWN orders (A2-10): counted by `customer_id` alone, a guest's order filed under the same id -- a guest checkout
            // takes its id from `guest_users`' own counter, whose floor is 1 as the customers' is -- was counted beside this buyer's name.
            $orderCount = $this->orderRepo->getListWhereCount(filters: ['customer_id' => $order['customer_id'], 'is_guest' => $order['is_guest'] ?? 0]);
            return view('vendor-views.order.order-details', compact('order', 'linkedOrders', 'sellerEarning', 'sellerTimeline',
                'deliveryMen', 'totalDelivered', 'physicalProduct', 'isOrderOnlyDigital',
                'countryRestrictStatus', 'zipRestrictStatus', 'countries', 'zipCodes', 'orderCount', 'previousOrder', 'nextOrder', 'allProductsList', 'isOrderEditable', 'orderProductsSession', 'editOrderSummary', 'orderEditPaymentHistory'));
        } else {
            $orderCount = $this->orderRepo->getListWhereCount(filters: ['customer_id' => $order['customer_id'], 'order_type' => 'POS', 'is_guest' => $order['is_guest'] ?? 0]);
            return view('vendor-views.pos.order.order-details', compact('order', 'orderCount','totalDelivered', 'previousOrder', 'nextOrder', 'isOrderEditable', 'editOrderSummary', 'deliveryMen', 'physicalProduct'));
        }
    }

    public function orderDueAmountSwitchToCOD(Request $request)
    {
        $validated = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'order_due_amount' => 'required',
        ]);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $validated['order_id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller']);
        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return redirect()->back();
        }
        if ($validated['order_due_amount'] != $order['edit_due_amount']) {
            ToastMagic::error(translate('Due_amount_must_be_equal_to_due_amount'));
            return redirect()->back();
        }
        if (WhoConfirmsAPayment::aTransferOfTheBalanceWaits(order: $order)) {
            ToastMagic::error(WhoConfirmsAPayment::waitForTheAdministration());
            return redirect()->back();
        }
        $history = OrderEditHistory::where('order_id', $validated['order_id'])->latest('id')->first();
        if (!$history) {
            ToastMagic::error(translate('No_edit_history_found'));
            return back();
        }
        $history->update([
            'edit_by' => 'seller',
            'edited_user_name' => auth()->guard('seller')->user()->f_name . ' ' . auth()->guard('seller')->user()->l_name,
            'edited_user_id' => auth('seller')->id(),
            'order_due_payment_method' => 'cash_on_delivery',
            'order_due_payment_note' => 'Switched to COD by seller',
        ]);
        ToastMagic::success(translate('Switched_to_COD_successfully'));
        return redirect()->back();

    }

    public function updateStatus(
        Request                       $request,
        DeliveryManWalletService      $deliveryManWalletService,
        OrderStatusHistoryService     $orderStatusHistoryService,
    ): JsonResponse
    {
        // The posted status is one of the eight the column may hold; see the admin twin for what it was before.
        if (!in_array($request['order_status'], Order::ORDER_STATUSES, true)) {
            return response()->json(['status' => 0, 'message' => translate('unsupported_order_status')], 422);
        }

        // Scope to the signed-in seller's own order — an unscoped lookup let a seller force another
        // vendor's order to any status (triggering that vendor's stock decrement, wallet and loyalty).
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller'], relations: ['customer', 'seller.shop', 'deliveryMan', 'latestEditHistory']);
        if (!$order) {
            return response()->json(['status' => false, 'message' => translate('Order_not_found')], 404);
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

        // The one question every channel that writes `delivered` asks about the order's money, because the move also writes
        // `payment_status` paid and settles the books (D1-11). This channel's own answer is the rule's default, to the condition.
        if ($moneyFirst = WhenADeliveryNeedsItsMoneyFirst::refusalKey(channel: WhenADeliveryNeedsItsMoneyFirst::VENDOR_PANEL, facts: new DeliveryMoneyFacts(
            statusIsDelivered: $request['order_status'] == 'delivered',
            paymentMethod: (string) $order['payment_method'],
            paymentIsPaid: $order['payment_status'] == 'paid',
        ))) {
            return response()->json(['status' => 0, 'message' => WhoConfirmsAPayment::toldOutsideTheOffice(refusalKey: $moneyFirst, paymentMethod: $order['payment_method'])]);
        }

        if ($order['edit_due_amount'] > 0 && $order?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery' && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order['shipping_responsibility'] == 'inhouse_shipping' && $request['order_status'] == 'delivered') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please mark as paid before delivered this order.'),
            ]);
        }

        if ($order['order_status'] == 'delivered') {
            return response()->json(['status' => 0, 'message' => translate('order_is_already_delivered')], 200);
        }

        if ($request['order_status'] == 'delivered') {
            foreach ($order['details'] as $orderDetail) {
                $productDetails = json_decode($orderDetail?->product_details ?? '', true);
                if (
                    $productDetails['product_type'] == 'digital' &&
                    (isset($productDetails['digital_product_type']) && $productDetails['digital_product_type'] == 'ready_after_sell') &&
                    is_null($orderDetail['digital_file_after_sell'])
                ) {
                    // The refusal was inside `if ($request->ajax())`, so a plain POST walked through the gate and the order went to
                    // delivered with the file the customer paid for never uploaded -- the stock written down, the books settled and the
                    // "your download is ready" e-mail sent for a line that has nothing to download. The admin panel's identical gate
                    // (`Admin\Order\OrderController::updateStatus`) has always refused whatever the caller asked for, and whether a
                    // request carries `X-Requested-With` is a presentation detail and not a rule.
                    return response()->json([
                        'status' => 0,
                        'message' => translate('Please_upload_the_digital_product_files_first'),
                    ]);
                }
            }
        }

        if ($blockedReason = app(FulfillmentOrderGuard::class)->statusChangeBlockedReason(orderId: (int) $order['id'], newStatus: (string) $request['order_status'])) {
            return response()->json(['status' => 0, 'message' => $blockedReason]);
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
            channel: WhenADeliveryNeedsItsMoneyFirst::VENDOR_PANEL,
            by: LedgerActor::Seller,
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

        app(PointsOfADelivery::class)->credit(
            channel: WhenADeliveryEarnsPoints::VENDOR_PANEL,
            order: $order,
            isDelivered: $request['order_status'] == 'delivered',
            surface: 'vendor_panel.order_status',
        );

        $refEarningStatus = getWebConfig(name: 'ref_earning_status') ?? 0;
        $refEarningExchangeRate = getWebConfig(name: 'ref_earning_exchange_rate') ?? 0;

        if (!$order['is_guest'] && $refEarningStatus == 1 && $request['order_status'] == 'delivered') {

            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $order['customer_id']]);
            // Asked of the one rule, which counts the referee's OWN delivered and paid orders, as the other three paths that pay this reward
            // now do (OrderManager, the v3 seller API, the delivery-man API). Two defects stood here: `OrderRepository::getListWhereCount()`
            // applies `customer_id` and SILENTLY DROPS every other filter, so the count took in every order the customer had ever placed,
            // cancelled and unpaid ones included; and counting by `customer_id` alone (A2-10) let a stranger's guest order filed under the
            // same id make the count two, so the reward was never paid, silently. The repository is left as it is on purpose: three badge
            // counts pass it filters today and get none applied, and teaching it to filter would change those three screens in the same
            // breath as a money fix.
            $isTheirFirstOrder = $this->referralRewards->isTheCustomersFirstDeliveredOrder(customerId: $order['customer_id']);
            // The REFERRER, not the referee. This looked the beneficiary up by the referee's own id, so the vendor panel paid the customer
            // who was referred instead of the one who referred them -- for the same order the other three paths pay correctly.
            $referredByUser = $this->customerRepo->getFirstWhere(params: ['id' => $customer['referred_by'] ?? null]);

            if ($isTheirFirstOrder && isset($customer->referred_by) && isset($referredByUser)) {
                $this->referralRewards->creditOnce(
                    refereeId: $customer['id'],
                    beneficiaryId: $referredByUser['id'],
                    orderId: $order['id'],
                    credit: fn () => CustomerWalletWriter::write(
                        customerId: $referredByUser['id'],
                        // Asked of the one rule. This site's own figure, which that rule can still be told to keep, is a quarter of what
                        // the shared writer leaves on a SAR store (E-16, financial decision 11).
                        posting: WhatAReferralRewardPays::postingFor(
                            site: WhatAReferralRewardPays::VENDOR_PANEL,
                            setting: $refEarningExchangeRate,
                            reference: 'earned_by_referral',
                        ),
                        origin: LedgerOrigin::order(id: $order['id']),
                    ),
                );
            }
        }

        if ($order['delivery_man_id'] && $request['order_status'] == 'delivered') {
            $deliveryManWalletService->creditTheDelivery(
                deliveryManId: $order['delivery_man_id'],
                chargeInBaseMoney: $order['deliveryman_charge'] ?? 0,
                cashInHandInBaseMoney: $order['payment_method'] == 'cash_on_delivery' ? $order['order_amount'] : 0,
                creditedBy: 'seller',
                creditorId: auth('seller')->id(),
                order: $order,
            );
        }

        $orderStatusHistoryData = $orderStatusHistoryService->getOrderHistoryData(orderId: $request['id'], userId: auth('seller')->id(), userType: 'seller', status: $request['order_status']);
        $this->orderStatusHistoryRepo->add($orderStatusHistoryData);
        OrderManager::removeOldStatusHistory(orderId: $request['id'], orderStatus: $request['order_status']);
        $transaction = $this->orderTransactionRepo->getFirstWhere(params: ['order_id' => $order['id']]);
        if (isset($transaction) && $transaction['status'] == 'disburse') {
            return response()->json($move->answer(message: translate('status_change_successfully')));
        }

        if ($request['order_status'] == 'delivered' && $order['seller_id'] != null) {
            $this->orderRepo->manageWalletOnOrderStatusChange(order: $order, receivedBy: 'seller');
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

    public function updateAddress(Request $request, OrderAddressUpdateService $addressUpdateService): RedirectResponse
    {
        // Scope to the signed-in seller's own order — an unscoped lookup let a seller rewrite another
        // vendor's order shipping/billing address.
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller'], relations: ['deliveryMan']);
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

        if ($order->delivery_type == 'self_delivery' && $order->delivery_man_id) {
            OrderStatusEvent::dispatch('order_edit_message', 'delivery_man', $order);
        }

        ToastMagic::success(translate('successfully_updated'));
        return back();
    }

    public function updatePaymentStatus(Request $request): JsonResponse
    {
        // The posted status is one of the two the column may hold; see the admin twin for what it was before.
        if (!in_array($request['payment_status'], Order::PAYMENT_STATUSES, true)) {
            return response()->json([
                'status' => 0,
                'message' => translate('payment_status_must_be_paid_or_unpaid'),
            ], 422);
        }

        // Scope to the signed-in seller's own order — an unscoped lookup let a seller flip another
        // vendor's order payment status.
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller']);
        if (!$order) {
            return response()->json(['status' => 0, 'message' => translate('Order_not_found')], 404);
        }

        if ($order['payment_status'] == 'paid') {
            // The key the locales actually hold, which the two seller APIs ask for and this panel did not: its own spelling is in no
            // language file, so `translate()` answered the humanised English and WROTE that English into the reader's own file (see
            // `getOrPutTranslateMessageValueByKey`). One sentence, one key, Arabic in `sa`.
            return response()->json([
                'status' => 0,
                'message' => translate('when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid') . '.',
            ]);
        }

        if ($order['is_guest'] == '0' && !isset($order['customer'])) {
            return response()->json([
                'status' => 0,
                'customer_status' => 0,
                'message' => translate('account_has_been_deleted_you_can_not_change_the_status'),
            ]);
        }

        if ($order['payment_method'] == 'offline_payment' && $order['payment_status'] == 'unpaid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Please confirm the offline payment information before editing this order.'),
            ]);
        }

        if ($request['payment_status'] === 'paid') {
            if ($refusal = WhoConfirmsAPayment::refusal(order: $order)) {
                return response()->json(['status' => 0, 'message' => $refusal]);
            }

            app(WhoConfirmsAPayment::class)->recordPaid(
                order: $order,
                write: fn (): mixed => $this->orderRepo->update(id: $request['id'], data: ['payment_status' => 'paid']),
            );
        }

        return response()->json([
            'status' => 1,
            'message' => translate('status_change_successfully')
        ]);
    }

    public function updateDeliverInfo(Request $request): RedirectResponse
    {
        // Confirm the order belongs to the signed-in seller before mutating its delivery info.
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id'], 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller']);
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

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $order_id, 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller']);
        if (!$order || !$this->deliveryManRepo->getFirstWhere(params: ['id' => $delivery_man_id, 'seller_id' => $this->getDeliveryManPoolOwnerId(order: $order)])) {
            return response()->json(['status' => false], 404);
        }
        if ($order['order_status'] == 'delivered') {
            return response()->json(['status' => false], 403);
        }
        $orderData = [
            'delivery_man_id' => $delivery_man_id,
            'delivery_type' => 'self_delivery',
            'delivery_service_name' => null,
            'third_party_delivery_tracking_id' => null,
        ];

        if ($order['delivery_man_id'] != $delivery_man_id) {
            $orderData['deliveryman_assigned_at'] = Carbon::now();
        }
        $params = ['seller_id' => auth('seller')->id(), 'id' => $order_id];
        $this->orderRepo->updateWhere(params: $params, data: $orderData);

        $order = $this->orderRepo->getFirstWhere(params: ['id' => $order_id], relations: ['deliveryMan']);
        event(new OrderStatusEvent(key: 'new_order_assigned_message', type: 'delivery_man', order: $order));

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

        $userId = auth('seller')->id();
        $status = $this->orderRepo->updateAmountDate(request: $request, userId: $userId, userType: 'seller');
        if (!$status) {
            return response()->json(['status' => false, 'message' => ''], 403);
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

        return response()->json(['status' => true, 'message' => $message], 200);
    }

    public function downloadDigitalFile(string|int $id): BinaryFileResponse
    {
        return $this->digitalFiles->download(name: $this->digitalFiles->nameOfOrderLineOfSeller(sellerId: auth('seller')->id(), id: $id)) ?? abort(404);
    }

    public function uploadDigitalFileAfterSell(UploadDigitalFileAfterSellRequest $request): RedirectResponse
    {
        // Scope to the seller's own order line — otherwise a seller could overwrite the delivered digital
        // file on any order_detail by supplying another vendor's id, or the in-house shop's line that shares the seller's id.
        $orderDetails = OrderDetail::ofSeller(sellerId: auth('seller')->id())->find($request['order_id']);
        if (!$orderDetails) {
            ToastMagic::error(translate('access_Denied'));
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

    /** The order page offers the shop's own delivery men when the shop ships the order, the in-house ones when the store does. */
    private function getDeliveryManPoolOwnerId(object $order): int|string
    {
        return $order['shipping_responsibility'] == 'sellerwise_shipping' ? $order['seller_id'] : 0;
    }
}

<?php

namespace App\Http\Controllers\Vendor;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Report;
use App\Exports\ExpenseTransactionReportExport;
use App\Exports\OrderTransactionReportExport;
use App\Http\Controllers\Controller;
use App\Services\Reports\ReportWindow;
use App\Services\Storefront\StorefrontCurrency;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Admin\Reports\ExpenseReportService;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\Admin\Reports\TransectionReportPdfService;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Reports\HowTheOrdersWerePaid;
use App\Services\Reports\WhatStaysWithAShop;
use App\Services\Reports\WhatWasSoldOverTime;
use App\Utils\BackEndHelper;
use App\Utils\Helpers;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Rap2hpoutre\FastExcel\FastExcel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransactionReportController extends Controller
{
    public function __construct(
        private readonly VendorRepositoryInterface   $vendorRepo,
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly TransactionReportService    $transactionReportService,
        private readonly ExpenseReportService        $expenseReportService,
        private readonly HowTheOrdersWerePaid        $payments,
        private readonly WhatStaysWithAShop          $whatStays,
        private readonly WhatWasSoldOverTime         $overTime,
    )
    {
    }

    public function order_transaction_list(Request $request): View
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);
        $query_param = ['search' => $search, 'status' => $status, 'customer_id' => $customer_id, 'date_type' => $date_type, 'from' => $from, 'to' => $to];

        $customers = $this->customerRepo->getListWhereNotIn(ids: [0], servedBySeller: auth('seller')->id());

        $transactions = self::order_transaction_table_data_filter($request);
        $transactions = $transactions->latest('created_at')->latest('id')->paginate(Helpers::pagination_limit())->appends($query_param);

        $active_products = Product::where([
            'user_id' => auth('seller')->id(),
            'added_by' => 'seller',
            'status' => 1,
            'request_status' => 1
        ])->count();

        $inactive_products = Product::where([
            'user_id' => auth('seller')->id(),
            'added_by' => 'seller',
            'status' => 0,
            'request_status' => 1
        ])->count();

        $pending_products = Product::where([
            'user_id' => auth('seller')->id(),
            'added_by' => 'seller',
            'status' => 0,
            'request_status' => 0
        ])->count();

        $product_data = [
            'total_products' => $active_products + $inactive_products + $pending_products,
            'active_products' => $active_products,
            'inactive_products' => $inactive_products,
            'pending_products' => $pending_products,
        ];

        $payments = $this->payments->ofOrders(orders: self::order_transaction_piechart_query($request, Order::query()));
        $payment_blocks = $payments['statistics_blocks'];
        $transactionsTableData = $this->transactionReportService->getOrderTransactionListFormatedData($transactions);
        $period = $this->periodAsked(request: $request);
        $kept = $this->whatStays->of(settlements: self::order_transaction_table_data_filter(new Request([...$request->query(), 'search' => null]))->get(), period: $period);

        return view('vendor-views.transaction.order-list', compact('transactionsTableData', 'customers', 'transactions', 'product_data', 'search',
            'payment_blocks', 'kept', 'period', 'status', 'date_type', 'from', 'to', 'customer_id'));
    }

    public function orderTransactionExportExcel(Request $request): BinaryFileResponse
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $customer = isset($request['customer_id']) && $request['customer_id'] != 'all' ? $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']], servedBySeller: $vendorId) : 'all';

        $transactions = self::order_transaction_table_data_filter($request)->latest('created_at')->get();
        // One row builder for this report, not two. The vendor's SHEET recomputed the row inline here, and the vendor's SCREEN
        // (`order_transaction_list`) already asked the service -- so a seller reading the two side by side was shown two different
        // reports. The sheet is the copy that was wrong in both directions. The shared template reads the SERVICE's field names, so ten
        // money columns -- product_discount, coupon_discount, referral_discount, discounted_amount, shipping_charge, edit_due_amount,
        // edit_return_amount, deliveryman_incentive, admin_discount, vendor_discount -- fell through to the transaction MODEL, which has
        // no such columns, and `orderMoney()` tolerates null and printed the symbol with a zero: a sheet of zeros a seller has no reason
        // to disbelieve. And the one figure both did compute disagreed by the TAX, which this copy added to the seller's net income.
        // `data-from` stays `vendor`, so the document still hides the shop, customer and admin-income cells.
        $transactionsTableData = $this->transactionReportService->getOrderTransactionListFormatedData($transactions);

        $data = [
            'data-from' => 'vendor',
            'search' => $search,
            'from' => $from,
            'to' => $to,
            'dateType' => $dateType,
            'vendor' => $vendor,
            'customer' => $customer,
            'transactions' => collect($transactionsTableData),
        ];
        return Excel::download(new OrderTransactionReportExport($data), Report::ORDER_TRANSACTION_REPORT_LIST);
    }

    public function order_transaction_summary_pdf(Request $request)
    {
        $company_phone = getWebConfig(name: 'company_phone');
        $company_email = getWebConfig(name: 'company_email');
        $company_name = getWebConfig(name: 'company_name');

        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $duration = str_replace('_', ' ', $date_type);
        if ($date_type == 'custom_date') {
            $duration = 'From ' . $from . ' To ' . $to;
        }

        $seller_info = Shop::where('seller_id', auth('seller')->id())->first()->name;
        $customer_info = 'all';
        if ($customer_id != 'all') {
            $customer = $this->customerRepo->getFirstWhere(params: ['id' => $customer_id], servedBySeller: auth('seller')->id());
            $customer_info = $customer === null ? translate('no_customer_found') : $customer->f_name . ' ' . $customer->l_name;
        }

        $transactions = self::order_transaction_table_data_filter($request)->latest('created_at')->get();

        // The same totals the operator's own document prints, worked out in the one place that owns these figures: the rows
        // `TransactionReportService` builds for the SCREEN this summarises. This method used to hold ~120 lines of its own
        // arithmetic, and it had drifted from both the screen and the admin document -- the referral discount left in the
        // discounted amount the screen takes it out of, a deliveryman incentive under four conditions where the column has
        // two, and two terms of the vendor's net income that the screen no longer applies. The two names this view asks for
        // are mapped here rather than in the view, which has read them that way since it was written.
        // One block per currency the period's orders were sold in, or one block in all on the default reading, from the one owner of
        // these figures. The two names this view asks for are mapped per block rather than once over a mixed total, because a vendor's
        // discount and net income are money and a document that adds riyals to dinars has no currency to print them in.
        $moneyBlocks = array_map(
            static fn (array $block): array => [...$block, 'totals' => $block['totals'] + [
                'total_vendor_discount' => $block['totals']['total_seller_discount'],
                'total_vendor_net_income' => $block['totals']['total_seller_net_income'],
            ]],
            (new TransectionReportPdfService($transactions))->totalsInBlocks(),
        );

        $data = $this->calculateOrderStats($request);

        $mpdf_view = ViewFacade::make('vendor-views.transaction.order_transaction_summary_report_pdf', compact('data', 'moneyBlocks', 'company_phone', 'company_name', 'company_email', 'status', 'duration', 'seller_info', 'customer_info'));
        Helpers::gen_mpdf($mpdf_view, 'order_transaction_summary_report_', $date_type);
    }

    /**
     * The four order counts the document prints above the money.
     *
     * `total_orders` was `in_house_orders + seller_orders`, and `in_house_orders` handed `seller_is = 'admin'` to
     * `order_transaction_count_query()`, which then adds `seller_is = 'seller'` and this vendor's own id: a contradiction
     * that counted 0 every time it ran. So the figure is unchanged -- this vendor's own orders under the report's filters --
     * and what goes is the second query and the three keys this document's view never read (`in_house_orders`,
     * `seller_orders`, `total_order`).
     */
    private function calculateOrderStats(Request $request): array
    {
        $date_type = ReportWindow::typeAsked(request: $request);
        $from = $request['from'];
        $to = $request['to'];
        $theVendorsOwn = ['seller_id' => auth('seller')->id(), 'seller_is' => 'seller'];

        $ongoingOrders = Order::whereIn('order_status', ['out_for_delivery', 'processing', 'confirmed', 'pending'])->where($theVendorsOwn);
        $canceledOrders = Order::whereIn('order_status', ['canceled', 'failed', 'returned'])->where($theVendorsOwn);
        $completedOrders = Order::where('order_status', 'delivered')->where($theVendorsOwn);

        return [
            'total_orders' => self::order_transaction_count_query(Order::query(), $request)->count(),
            'ongoing_order' => self::date_wise_common_filter($ongoingOrders, $date_type, $from, $to)->count(),
            'canceled_order' => self::date_wise_common_filter($canceledOrders, $date_type, $from, $to)->count(),
            'completed_order' => self::date_wise_common_filter($completedOrders, $date_type, $from, $to)->count(),
        ];
    }

    public function pdf_order_wise_transaction(Request $request)
    {
        $company_phone = getWebConfig(name: 'company_phone');
        $company_email = getWebConfig(name: 'company_email');
        $company_name = getWebConfig(name: 'company_name');

        $transaction = OrderTransaction::with(['seller.shop', 'customer', 'order', 'orderDetails'])
            ->withSum('orderDetails', 'price')
            ->withSum('orderDetails', 'discount')
            ->withSum('orderDetails', 'qty')
            ->where(['order_id' => $request->order_id, 'seller_is' => 'seller', 'seller_id' => auth('seller')->id()])
            ->firstOrFail();

        // One order's document, so one order's money is in force for all of it -- the same scoping
        // `Admin\Order\OrderController::generateInvoice` puts around an invoice, rather than a call per cell: every figure in this PDF
        // belongs to this one sale, including the sums the view computes from it, and a figure added to the document later is right
        // without being found first. An order that records no currency is printed exactly as it was.
        app(StorefrontCurrency::class)->withinOrderCurrency(order: $transaction?->order, callback: function () use ($request, $company_phone, $company_name, $company_email, $transaction): void {
            $mpdf_view = ViewFacade::make('vendor-views.transaction.order_wise_pdf', compact('company_phone', 'company_name', 'company_email', 'transaction'));
            Helpers::gen_mpdf($mpdf_view, 'order_transaction_', $request->order_id);
        });

    }

    public function order_transaction_piechart_query($request, $query)
    {
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $query_data = $query->where(['payment_status' => 'paid'])
            ->whereHas('orderTransaction', function ($query) use ($status) {
                $query->when($status != 'all', function ($query) use ($status) {
                    $query->where(['status' => $status]);
                });
            })
            ->when($customer_id != 'all', function ($query) use ($customer_id) {
                // The PICKED customer's own orders (A2-10): `customer_id` alone also matched the guest orders filed under that
                // integer, so the figure a vendor or an operator read for one customer carried a stranger's money.
                $query->ownedByCustomer(customerId: $customer_id);
            })
            ->where(['seller_is' => 'seller', 'seller_id' => auth('seller')->id()]);

        return self::date_wise_common_filter($query_data, $date_type, $from, $to);
    }

    public function order_transaction_table_data_filter($request)
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $transaction_query = OrderTransaction::with(['seller.shop', 'customer', 'order.deliveryMan'])
            ->with(['orderDetails' => function ($query) {
                // The same aggregate rows as the admin panel's transaction report, and the same reason for naming
                // only the two sums and the key the relation matches on: `select *` over a GROUP BY is error 1055
                // under ONLY_FULL_GROUP_BY and an arbitrary line without it.
                $query->selectRaw('order_id, sum(qty*price) as order_details_sum_price, sum(discount) as order_details_sum_discount')
                    ->groupBy('order_id');
            }])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->orWhere('order_id', 'like', "%{$search}%")
                        ->orWhere('transaction_id', 'like', "%{$search}%");
                });
            })
            ->when($status != 'all', function ($query) use ($status) {
                $query->where(['status' => $status]);
            })
            ->when($customer_id != 'all', function ($query) use ($customer_id) {
                // The PICKED customer's own orders (A2-10). This query is over `order_transactions`, whose own `customer_id` holds a
                // guest's id too and which has no `is_guest`, so the rule is asked of the ORDER each transaction belongs to.
                $query->ofTheCustomersOwnOrders(customerId: $customer_id);
            })
            ->where(['seller_is' => 'seller', 'seller_id' => auth('seller')->id()]);
        return self::date_wise_common_filter($transaction_query, $date_type, $from, $to);
    }

    public function order_transaction_count_query($query, $request)
    {
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $query_data = $query->when($status != 'all', function ($query) use ($status) {
            return $query->whereHas('orderTransaction', function ($q) use ($status) {
                $q->where(['status' => $status]);
            });
        })
            ->when($customer_id != 'all', function ($query) use ($customer_id) {
                // The PICKED customer's own orders (A2-10): `customer_id` alone also matched the guest orders filed under that
                // integer, so the figure a vendor or an operator read for one customer carried a stranger's money.
                $query->ownedByCustomer(customerId: $customer_id);
            })
            ->where(['seller_is' => 'seller', 'seller_id' => auth('seller')->id()]);

        return self::date_wise_common_filter($query_data, $date_type, $from, $to);
    }

    public function created_date_wise_common_filter($query, $date_type, $from, $to)
    {
        return $query->when(($date_type == 'this_year'), function ($query) {
            return $query->whereYear('created_at', date('Y'));
        })
            ->when(($date_type == 'this_month'), function ($query) {
                return $query->whereMonth('created_at', date('m'))
                    ->whereYear('created_at', date('Y'));
            })
            ->when(($date_type == 'this_week'), function ($query) {
                return $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            })
            ->when(($date_type == 'custom_date' && !is_null($from) && !is_null($to)), function ($query) use ($from, $to) {
                return $query->whereDate('created_at', '>=', $from)
                    ->whereDate('created_at', '<=', $to);
            });
    }

    public function getExpenseTransactionList(Request $request): \Illuminate\Contracts\View\View
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);
        $query_param = ['search' => $search, 'date_type' => $date_type, 'from' => $from, 'to' => $to];

        $expense_calculate_query = Order::with(['orderTransaction', 'coupon'])
            ->where([
                'order_type' => 'default_type',
                // 'coupon_discount_bearer' => 'seller',
                'order_status' => 'delivered',
                'seller_is' => 'seller',
                'seller_id' => auth('seller')->id()
            ])
            ->where(function ($query) {
                $query->whereNotIn('free_delivery_bearer', ['admin'])
                    ->orWhereNot('coupon_discount_bearer', 'inhouse');
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->where(function ($query) {
                $query->whereNotIn('coupon_code', ['0', 'NULL'])
                    ->orWhere(function ($query) {
                        $query->where([
                            'extra_discount_type' => 'free_shipping_over_order_amount',
                            'free_delivery_bearer' => 'seller'
                        ]);
                    })
                    ->orWhere('coupon_discount_bearer', 'seller');
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->whereHas('orderTransaction', function ($query) use ($search) {
                $query->where(['status' => 'disburse']);
            });

        $expense_calculate = self::date_wise_common_filter($expense_calculate_query, $date_type, $from, $to)->latest('created_at')->get();

        $expense_blocks = $this->expenseReportService->expenseBorneByInBlocks(orders: $expense_calculate, couponBearer: 'seller');

        $expense_transaction_query = Order::with(['orderTransaction', 'coupon'])
            ->where([
                'order_type' => 'default_type',
                // 'coupon_discount_bearer' => 'seller',
                'order_status' => 'delivered',
                'seller_is' => 'seller',
                'seller_id' => auth('seller')->id()
            ])
            ->where(function ($query) {
                $query->whereNotIn('free_delivery_bearer', ['admin'])
                    ->orWhereNot('coupon_discount_bearer', 'inhouse');
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->where(function ($query) {
                $query->whereNotIn('coupon_code', ['0', 'NULL'])
                    ->orWhere(function ($query) {
                        $query->where([
                            'extra_discount_type' => 'free_shipping_over_order_amount',
                            'free_delivery_bearer' => 'seller'
                        ]);
                    })
                    ->orWhere('coupon_discount_bearer', 'seller');
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->whereHas('orderTransaction', function ($query) use ($search) {
                return $query->where(['status' => 'disburse'])
                    ->when($search, function ($q) use ($search) {
                        $q->where(function ($q) use ($search) {
                            $q->where('order_id', 'like', "%{$search}%")
                                ->orWhere('transaction_id', 'like', "%{$search}%");
                        });
                    });
            });

        $expense_transactions_table = self::date_wise_common_filter($expense_transaction_query, $date_type, $from, $to);
        $expense_transactions_table = $expense_transactions_table->latest('created_at')->latest('id')->paginate(Helpers::pagination_limit())->appends($query_param);

        $period = $this->periodAsked(request: $request);
        $spent = $this->overTime->ofRead(orders: $expense_calculate, period: $period, amountOf: $this->borneByTheShop(...));

        return view('vendor-views.transaction.expense-list', compact('expense_transactions_table', 'spent', 'period',
            'search', 'from', 'to', 'date_type', 'expense_blocks'));
    }

    private function periodAsked(Request $request): DashboardPeriod
    {
        $type = ReportWindow::typeAsked(request: $request);

        return new DashboardPeriod(type: $type, window: ReportWindow::make(type: $type, from: $request['from'], to: $request['to']));
    }

    private function borneByTheShop(object $order): float
    {
        return $this->expenseReportService->expenseBorneBy(orders: [$order], couponBearer: 'seller')['total_expense'];
    }

    public function date_wise_common_filter($query, $date_type, $from, $to)
    {
        return $query->when(($date_type == 'this_year'), function ($query) {
            return $query->whereYear('created_at', date('Y'));
        })
            ->when(($date_type == 'this_month'), function ($query) {
                return $query->whereMonth('created_at', date('m'))
                    ->whereYear('created_at', date('Y'));
            })
            ->when(($date_type == 'this_week'), function ($query) {
                return $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            })
            ->when(($date_type == 'today'), function ($query) {
                return $query->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()]);
            })
            ->when(($date_type == 'custom_date' && !is_null($from) && !is_null($to)), function ($query) use ($from, $to) {
                return $query->whereDate('created_at', '>=', $from)
                    ->whereDate('created_at', '<=', $to);
            });
    }

    public function pdf_order_wise_expense_transaction(Request $request)
    {
        $company_phone = getWebConfig(name: 'company_phone');
        $company_email = getWebConfig(name: 'company_email');
        $company_name = getWebConfig(name: 'company_name');

        $transaction = Order::with(['orderTransaction', 'coupon'])->whereHas('orderTransaction')
            ->where(['id' => $request->id, 'seller_is' => 'seller', 'seller_id' => auth('seller')->id()])
            ->firstOrFail();

        // One order's document, so one order's money is in force for all of it -- the same scoping
        // `Admin\Order\OrderController::generateInvoice` puts around an invoice, rather than a call per cell: every figure in this PDF
        // belongs to this one sale, including the sums the view computes from it, and a figure added to the document later is right
        // without being found first. An order that records no currency is printed exactly as it was.
        app(StorefrontCurrency::class)->withinOrderCurrency(order: $transaction, callback: function () use ($request, $company_phone, $company_name, $company_email, $transaction): void {
            $mpdf_view = ViewFacade::make('vendor-views.transaction.order_wise_expense_pdf', compact('company_phone', 'company_name', 'company_email', 'transaction'));
            Helpers::gen_mpdf($mpdf_view, 'order_expense_transaction_', $request->id);
        });

    }

    public function expense_transaction_summary_pdf(Request $request)
    {
        $company_phone = getWebConfig(name: 'company_phone');
        $company_email = getWebConfig(name: 'company_email');
        $company_name = getWebConfig(name: 'company_name');
        $shop_name = Shop::where(['seller_id' => auth('seller')->id()])->first()->name;

        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);
        $duration = $date_type == 'custom_date' ? 'From ' . $from . ' To ' . $to : str_replace('_', ' ', $date_type);

        $expenseTransactionQuery = Order::with(['orderTransaction', 'coupon'])
            ->where([
                'order_type' => 'default_type',
                // 'coupon_discount_bearer' => 'seller',
                'order_status' => 'delivered',
                'seller_is' => 'seller',
                'seller_id' => auth('seller')->id()
            ])
            ->where(function ($query) {
                $query->whereNotIn('free_delivery_bearer', ['admin'])
                    ->orWhereNot('coupon_discount_bearer', 'inhouse');
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->where(function ($query) {
                $query->whereNotIn('coupon_code', ['0', 'NULL'])
                    ->orWhere(function ($query) {
                        $query->where([
                            'extra_discount_type' => 'free_shipping_over_order_amount',
                            'free_delivery_bearer' => 'seller'
                        ]);
                    });
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->whereHas('orderTransaction', function ($query) use ($search) {
                $query->where(['status' => 'disburse'])
                    ->when($search, function ($q) use ($search) {
                        $q->where(function ($q) use ($search) {
                            $q->Where('order_id', 'like', "%{$search}%")
                                ->orWhere('transaction_id', 'like', "%{$search}%");
                        });
                    });
            });
        $expenseTransactions = self::date_wise_common_filter($expenseTransactionQuery, $date_type, $from, $to)->get();
        $expense = $this->expenseReportService->expenseBorneBy(orders: $expenseTransactions, couponBearer: 'seller');

        $data = array(
            'total_expense' => $expense['total_expense'],
            'free_delivery' => $expense['free_delivery_coupon'],
            'coupon_discount' => $expense['coupon_discount'],
            'free_over_amount_discount' => $expense['free_over_amount_discount'],
            'company_phone' => $company_phone,
            'company_name' => $company_name,
            'company_email' => $company_email,
            'duration' => $duration,
            'shop_name' => $shop_name,
        );

        // Owner-register decision §3.7, the vendor's half of the same document: the labelled totals print once per currency the
        // period's orders were sold in. On the default reading this is exactly one block whose currency is null, rendered through
        // `orderMoney()` with a null currency -- byte for byte what this document has always printed.
        $expenseBlocks = $this->expenseReportService->expenseBorneByInBlocks(orders: $expenseTransactions, couponBearer: 'seller');

        $mpdf_view = ViewFacade::make('vendor-views.transaction.expense_transaction_summary_report_pdf', compact('data', 'expenseBlocks'));
        Helpers::gen_mpdf($mpdf_view, 'order_transaction_summary_report_', $date_type);

    }

    public function expenseTransactionExportExcel(Request $request): BinaryFileResponse
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $expense_transaction_query = Order::with(['orderTransaction', 'coupon'])
            ->where([
                // 'coupon_discount_bearer' => 'seller',
                'order_status' => 'delivered',
                'order_type' => 'default_type',
                'seller_is' => 'seller',
                'seller_id' => $vendorId
            ])
            ->where(function ($query) {
                $query->whereNotIn('free_delivery_bearer', ['admin'])
                    ->orWhereNot('coupon_discount_bearer', 'inhouse');
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->where(function ($query) {
                $query->whereNotIn('coupon_code', ['0', 'NULL'])
                    ->orWhere(function ($query) {
                        $query->where([
                            'extra_discount_type' => 'free_shipping_over_order_amount',
                            'free_delivery_bearer' => 'seller'
                        ]);
                    });
                WhoBoreTheDiscounts::orBorneInPartBy($query, DiscountTerms::SHOP);
            })
            ->whereHas('orderTransaction', function ($query) use ($search) {
                $query->where(['status' => 'disburse'])
                    ->when($search, function ($q) use ($search) {
                        $q->where(function ($q) use ($search) {
                            $q->Where('order_id', 'like', "%{$search}%")
                                ->orWhere('transaction_id', 'like', "%{$search}%");
                        });
                    });
            });
        $transactions = self::date_wise_common_filter($expense_transaction_query, $dateType, $from, $to)->latest('created_at')->get();
        $data = [
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'search' => $search,
            'from' => $from,
            'to' => $to,
            'dateType' => $dateType,
            'transactions' => $transactions,
        ];
        return Excel::download(new ExpenseTransactionReportExport($data), Report::EXPENSE_TRANSACTION_REPORT_LIST);
    }
}

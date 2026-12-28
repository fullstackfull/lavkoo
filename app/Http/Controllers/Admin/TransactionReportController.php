<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Report;
use App\Enums\PagedList;
use App\Exports\OrderTransactionReportExport;
use App\Exports\WalletBonusReportExport;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\Admin\Reports\TransectionReportPdfService;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Panel\MarketsOfTheReader;
use App\Services\Panel\OrderOfAList;
use App\Services\Reports\HowTheOrdersWerePaid;
use App\Services\Reports\ReportWindow;
use App\Services\Reports\WalletBonusReport;
use App\Services\Reports\WhatWasSoldOverTime;
use App\Utils\Helpers;
use App\Http\Controllers\Controller;
use App\Services\Staff\PickerChoices;
use App\Services\Staff\StaffCustomerPickers;
use App\Services\Storefront\StorefrontCurrency;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Contracts\View\View as ViewResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransactionReportController extends Controller
{
    public function __construct(
        private readonly PickerChoices $pickerChoices,
        private readonly VendorRepositoryInterface   $vendorRepo,
        private readonly CustomerRepositoryInterface $customerRepo,
        private readonly TransactionReportService $transactionReportService,
        private readonly HowTheOrdersWerePaid $payments,
        private readonly WhatWasSoldOverTime $overTime,
        private readonly StaffCustomerPickers $customerPickers,
        private readonly WalletBonusReport $walletBonusReport,
        private readonly MarketsOfTheReader $marketsOfTheReader,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function order_transaction_list(Request $request) : ViewResponse
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $seller_id = $request['seller_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);
        $payment_status = $request['payment_status'] ?? 'all';

        $transactions = self::order_transaction_table_data_filter($request);

        $totalStores = $transactions->clone()->toBase()->distinct()->get(['seller_id', 'seller_is'])->count();

        $query_param = ['search' => $search, 'status' => $status, 'customer_id' => $customer_id, 'date_type' => $date_type, 'from' => $from, 'to' => $to];
        $sorting = $this->orderOfTheTransactions(request: $request);
        $transactions = $sorting->of(rows: $transactions->latest('created_at')->latest('id'))->paginate(Helpers::pagination_limit())->appends($query_param);

        $order_transaction_chart = self::order_transaction_chart_filter($request);

        $customers = $this->pickerChoices->customers(request: $request, list: OrderTransaction::class, chosen: $customer_id, everybody: ['id' => 'all', 'text' => translate('All_Customer')]);
        $sellers = Seller::where(['status' => 'approved'])->get();

        $in_house_orders_query = Order::where(['seller_is' => 'admin']);
        $in_house_orders = self::order_transaction_count_query($in_house_orders_query, $request)->count();

        $seller_orders_query = Order::where(['seller_is' => 'seller']);
        $seller_orders = self::order_transaction_count_query($seller_orders_query, $request)->count();
        $total_orders = $in_house_orders + $seller_orders;

        $total_in_house_product_query = Product::where(['added_by' => 'admin'])
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['user_id' => 1]);
                });
            });
        $total_in_house_products = self::date_wise_common_filter($total_in_house_product_query, $date_type, $from, $to)->count();

        $total_seller_product_query = Product::where(['added_by' => 'seller'])
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['user_id' => $seller_id]);
                });
            });
        $total_seller_products = self::date_wise_common_filter($total_seller_product_query, $date_type, $from, $to)->count();

        $order_data = [
            'total_orders' => $total_orders,
            'in_house_orders' => $in_house_orders,
            'seller_orders' => $seller_orders,
            'total_in_house_products' => $total_in_house_products,
            'total_seller_products' => $total_seller_products,
            'total_stores' => $totalStores,
        ];

        $payments = $this->payments->ofOrders(orders: self::order_transaction_piechart_query($request, Order::query()));
        $payment_data = $payments['statistics'];
        $payment_blocks = $payments['statistics_blocks'];
        $transactionsTableData = $this->transactionReportService->getOrderTransactionListFormatedData($transactions);

        $chartDataOrderAmountLabel = array_values(collect(array_keys($order_transaction_chart['order_amount']))->map(function ($item) use ($request) {
            if ($request['date_type'] == 'this_month') {
                return $item . ' '. date('M');
            }
            return $item;
        })->toArray());

        $period = new DashboardPeriod(type: $date_type, window: ReportWindow::make(type: $date_type, from: $from, to: $to));
        $sold = $this->overTime->of(
            orders: fn (ReportWindow $window) => self::order_transaction_date_common_query($request, $window->from, $window->to),
            period: $period,
        );

        return view('admin-views.transaction.order-list', compact('period', 'sold', 'transactionsTableData', 'customers', 'sellers', 'transactions', 'search', 'status',
            'from', 'to', 'customer_id', 'seller_id', 'payment_status', 'order_data', 'date_type', 'payment_data', 'payment_blocks',
            'order_transaction_chart', 'chartDataOrderAmountLabel', 'sorting'));
    }

    private function orderOfTheTransactions(Request $request): OrderOfAList
    {
        $areOfOneMoney = $this->marketsOfTheReader->shareOneMoney(markets: $this->marketsOfTheReader->of(admin: auth('admin')->user()));

        return OrderOfAList::asked(request: $request, columns: [
            'number' => ['created_at', OrderOfAList::DAYS],
            'amount' => $areOfOneMoney ? [Order::query()->select('order_amount')->whereColumn('orders.id', 'order_transactions.order_id'), OrderOfAList::FIGURES] : null,
        ], byItself: '-number');
    }

    private function orderOfTheBonuses(Request $request): OrderOfAList
    {
        $areOfOneMoney = $this->marketsOfTheReader->shareOneMoney(
            markets: $this->marketsOfTheReader->of(admin: auth('admin')->user()),
            chosen: $this->walletBonusReport->filtersOf(request: $request)['country'],
        );

        return OrderOfAList::asked(request: $request, columns: [
            'date' => ['created_at', OrderOfAList::DAYS],
            'paid_in' => $areOfOneMoney ? ['credit', OrderOfAList::FIGURES] : null,
            'bonus' => $areOfOneMoney ? ['admin_bonus', OrderOfAList::FIGURES] : null,
        ], byItself: '-date');
    }

    /**
     * Order transaction report export by excel
     */
    public function orderTransactionExportExcel(Request $request): BinaryFileResponse
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);
        $sellerId = $request['seller_id'] ?? 'all';
        $vendor = in_array($sellerId, ['all', 'inhouse'], true) ? $sellerId : $this->vendorRepo->getFirstWhere(params: ['id' => $sellerId]);
        $customer = isset($request['customer_id']) && $request['customer_id'] != 'all' ? $this->customerRepo->getFirstWhere(params: ['id' => $request['customer_id']]) : 'all';
        $transactions = $this->orderOfTheTransactions(request: $request)->of(rows: self::order_transaction_table_data_filter($request)->latest('created_at'))->get();
        $transactionsTableData = $this->transactionReportService->getOrderTransactionListFormatedData($transactions);

        $data = [
            'data-from' => 'admin',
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

    /**
     * order transaction summary pdf
     */

    public function order_transaction_summary_pdf(Request $request)
    {
        $company_phone = getWebConfig(name: 'company_phone');
        $company_email = getWebConfig(name: 'company_email');
        $company_name = getWebConfig(name: 'company_name');

        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $seller_id = $request['seller_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $duration = $this->formatDuration($date_type, $from, $to);

        $seller_info = $this->getSellerInfo($seller_id);
        $customer_info = $this->getCustomerInfo($customer_id);
        $transactions = self::order_transaction_table_data_filter($request)->latest('created_at')->get();

        // One block of labelled totals per currency the period's orders were sold in, or one block in all on the default reading --
        // see HowATotalOverManyCurrenciesIsPrinted. The money of this document comes from here and from nowhere else, so the document
        // and the screen it summarises cannot name different currencies; `$data` carries the order COUNTS, which no currency applies to.
        $moneyBlocks = (new TransectionReportPdfService($transactions))->totalsInBlocks();
        $data = $this->calculateOrderStats($request, $seller_id, $date_type, $from, $to);

        $mpdf_view = View::make(
            'admin-views.transaction.order_transaction_summary_report_pdf',
            compact('data', 'moneyBlocks', 'company_phone', 'company_name', 'company_email', 'status', 'duration', 'seller_info', 'customer_info')
        );

        Helpers::gen_mpdf($mpdf_view, 'order_transaction_summary_report_', $date_type);
    }

    private function formatDuration($date_type, $from, $to)
    {
        if ($date_type == 'custom_date') {
            return 'From ' . $from . ' To ' . $to;
        }
        return str_replace('_', ' ', $date_type);
    }

    private function getSellerInfo($seller_id)
    {
        if ($seller_id == 'all' || $seller_id == 'inhouse') {
            return $seller_id;
        }
        return Shop::where('seller_id', $seller_id)->first()?->name ?? '';
    }

    private function getCustomerInfo($customer_id)
    {
        if ($customer_id == 'all') {
            return 'all';
        }

        $customer = User::select()->find($customer_id);
        return $customer->f_name . ' ' . $customer->l_name;
    }

    private function calculateOrderStats($request, $seller_id, $date_type, $from, $to)
    {
        $in_house_orders_query = Order::where(['seller_is' => 'admin']);
        $in_house_orders = self::order_transaction_count_query($in_house_orders_query, $request)->count();

        $seller_orders_query = Order::where(['seller_is' => 'seller']);
        $seller_orders = self::order_transaction_count_query($seller_orders_query, $request)->count();

        $total_orders = $in_house_orders + $seller_orders;

        $total_in_house_product_query = Product::where(['added_by' => 'admin'])
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['user_id' => 1]);
                });
            });
        $total_in_house_products = self::date_wise_common_filter($total_in_house_product_query, $date_type, $from, $to)->count();

        $total_seller_product_query = Product::where(['added_by' => 'seller'])
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['user_id' => $seller_id]);
                });
            });
        $total_seller_products = self::date_wise_common_filter($total_seller_product_query, $date_type, $from, $to)->count();
        $total_stores_query = Shop::when($seller_id != 'all', function ($query) use ($seller_id) {
            $query->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                $q->where(['seller_id' => $seller_id]);
            });
        });
        $total_stores = self::date_wise_common_filter($total_stores_query, $date_type, $from, $to)->count();

        return [
            'total_orders' => $total_orders,
            'in_house_orders' => $in_house_orders,
            'seller_orders' => $seller_orders,
            'total_in_house_products' => $total_in_house_products,
            'total_seller_products' => $total_seller_products,
            'total_stores' => $total_stores,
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
            ->where('order_id', $request->order_id)->firstOrFail();

        // One order's document, so one order's money is in force for all of it -- the same scoping
        // `Admin\Order\OrderController::generateInvoice` puts around an invoice, rather than a call per cell: every figure in this PDF
        // belongs to this one sale, including the sums the view computes from it, and a figure added to the document later is right
        // without being found first. An order that records no currency is printed exactly as it was.
        app(StorefrontCurrency::class)->withinOrderCurrency(order: $transaction?->order, callback: function () use ($request, $company_phone, $company_name, $company_email, $transaction): void {
            $mpdf_view = View::make('admin-views.transaction.order_wise_pdf', compact('company_phone', 'company_name', 'company_email', 'transaction'));
            Helpers::gen_mpdf($mpdf_view, 'order_transaction_', $request->order_id);
        });
    }

    public function order_transaction_count_query($query, $request)
    {
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $seller_id = $request['seller_id'] ?? 'all';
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
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });

        return self::date_wise_common_filter($query_data, $date_type, $from, $to);
    }

    public function order_transaction_piechart_query($request, $query)
    {
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $seller_id = $request['seller_id'] ?? 'all';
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
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });

        return self::date_wise_common_filter($query_data, $date_type, $from, $to);
    }

    public function order_transaction_chart_filter($request)
    {
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);

        if ($date_type == 'this_year') { //this year table
            $number = 12;
            $default_inc = 1;
            $currentStartYear = date('Y-01-01');
            $currentEndYear = date('Y-12-31 23:59:59');
            $from_year = date('Y');

            return self::order_transaction_same_year($request, $currentStartYear, $currentEndYear, $from_year, $number, $default_inc);
        } elseif ($date_type == 'this_month') { //this month table
            $current_month_start = date('Y-m-01');
            $current_month_end = date('Y-m-t 23:59:59');
            $inc = 1;
            $month = date('m');
            $number = date('d', strtotime($current_month_end));

            return self::order_transaction_same_month($request, $current_month_start, $current_month_end, $month, $number, $inc);
        } elseif ($date_type == 'this_week') {
            return self::order_transaction_this_week($request);
        } elseif ($date_type == 'today') {
            return self::getOrderTransactionForToday($request);
        } elseif ($date_type == 'custom_date' && !empty($from) && !empty($to)) {
            $start_date = Carbon::parse($from)->format('Y-m-d 00:00:00');
            $end_date = Carbon::parse($to)->format('Y-m-d 23:59:59');
            $from_year = Carbon::parse($from)->format('Y');
            $from_month = Carbon::parse($from)->format('m');
            $from_day = Carbon::parse($from)->format('d');
            $to_year = Carbon::parse($to)->format('Y');
            $to_month = Carbon::parse($to)->format('m');
            $to_day = Carbon::parse($to)->format('d');

            if ($from_year != $to_year) {
                return self::order_transaction_different_year($request, $start_date, $end_date, $from_year, $to_year);
            } elseif ($from_month != $to_month) {
                return self::order_transaction_same_year($request, $start_date, $end_date, $from_year, $to_month, $from_month);
            } elseif ($from_month == $to_month) {
                return self::order_transaction_same_month($request, $start_date, $end_date, $from_month, $to_day, $from_day);
            }

        }
    }

    public function order_transaction_same_month($request, $start_date, $end_date, $month_date, $number, $default_inc): array
    {
        $year_month = date('Y-m', strtotime($start_date));
        $month = substr(date("F", strtotime("$year_month")), 0, 3);
        $orders = self::order_transaction_date_common_query($request, $start_date, $end_date)
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility='inhouse_shipping' THEN (order_amount - deliveryman_charge) ELSE order_amount END) as order_amount, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day")
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();

        for ($inc = $default_inc; $inc <= $number; $inc++) {
            $order_amount[$inc] = 0;
            foreach ($orders as $match) {
                if ($match['day'] == $inc) {
                    $order_amount[$inc] = $match['order_amount'];
                }
            }
        }

        return array(
            'order_amount' => $order_amount,
        );
    }

    public function order_transaction_this_week($request)
    {
        $start_date = Carbon::now()->startOfWeek();
        $end_date = Carbon::now()->endOfWeek();
        $orders = self::order_transaction_date_common_query($request, $start_date, $end_date)
            ->select(
                DB::raw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility='inhouse_shipping' THEN (order_amount - deliveryman_charge) ELSE order_amount END) as order_amount"),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))->orderByRaw('max(created_at) desc')->get();

        return array(
            'order_amount' => $this->transactionReportService->getThisWeekOrderAmount($orders),
        );
    }

    public function getOrderTransactionForToday($request): array
    {
        $number = 1;
        $dayName = [Carbon::today()->format('l')];
        $start_date = Carbon::now()->startOfDay();
        $end_date = Carbon::now()->endOfDay();

        $orders = self::order_transaction_date_common_query($request, $start_date, $end_date)
            ->select(
                DB::raw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility='inhouse_shipping' THEN (order_amount - deliveryman_charge) ELSE order_amount END) as order_amount"),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        for ($inc = 0; $inc < $number; $inc++) {
            $order_amount[$dayName[$inc]] = 0;
            foreach ($orders as $match) {
                if ($match['day'] == $dayName[$inc]) {
                    $order_amount[$dayName[$inc]] = $match['order_amount'];
                }
            }
        }

        return [
            'order_amount' => $order_amount ?? [],
        ];
    }

    public function order_transaction_same_year($request, $start_date, $end_date, $from_year, $number, $default_inc):array
    {

        $orders = self::order_transaction_date_common_query($request, $start_date, $end_date)
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility='inhouse_shipping' THEN (order_amount - deliveryman_charge) ELSE order_amount END) as order_amount, YEAR(created_at) year, MONTH(created_at) month")
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        for ($inc = $default_inc; $inc <= $number; $inc++) {
            $month = substr(date("F", strtotime("2023-$inc-01")), 0, 3);
            $order_amount[$month] = 0;
            foreach ($orders as $match) {
                if ($match['month'] == $inc) {
                    $order_amount[$month] = $match['order_amount'];
                }
            }
        }

        return array(
            'order_amount' => $order_amount,
        );
    }

    public function order_transaction_different_year($request, $start_date, $end_date, $from_year, $to_year): array
    {

        $orders = self::order_transaction_date_common_query($request, $start_date, $end_date)
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility='inhouse_shipping' THEN (order_amount - deliveryman_charge) ELSE order_amount END) as order_amount, YEAR(created_at) year")
            ->groupBy(DB::raw('YEAR(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC')->get();

        for ($inc = $from_year; $inc <= $to_year; $inc++) {
            $order_amount[$inc] = 0;
            foreach ($orders as $match) {
                if ($match['year'] == $inc) {
                    $order_amount[$inc] = $match['order_amount'];
                }
            }
        }

        return array(
            'order_amount' => $order_amount,
        );

    }

    public function order_transaction_date_common_query($request, $start_date, $end_date)
    {
        $customer_id = $request['customer_id'] ?? 'all';
        $seller_id = $request['seller_id'] ?? 'all';
        $status = $request['status'] ?? 'all';

        return Order::with('orderTransaction')
            ->where('payment_status', 'paid')
            ->when($status != 'all', function ($query) use ($status) {
                $query->whereHas('orderTransaction', function ($query) use ($status) {
                    $query->where(['status' => $status]);
                });
            })
            ->when($customer_id != 'all', function ($query) use ($customer_id) {
                // The PICKED customer's own orders (A2-10): `customer_id` alone also matched the guest orders filed under that
                // integer, so the figure a vendor or an operator read for one customer carried a stranger's money.
                $query->ownedByCustomer(customerId: $customer_id);
            })
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            })
            ->whereBetween('created_at', [$start_date, $end_date]);
    }

    public function order_transaction_table_data_filter($request)
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $customer_id = $request['customer_id'] ?? 'all';
        $seller_id = $request['seller_id'] ?? 'all';
        $status = $request['status'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $transaction_query = OrderTransaction::with(['seller.shop', 'customer', 'order.deliveryMan', 'order'])
            ->with(['orderDetails' => function ($query) {
                // One aggregate row per order, so `select *` named every other column of an arbitrary line of it:
                // error 1055 on `order_details.id` under ONLY_FULL_GROUP_BY, and a line picked at random without it.
                // The only columns read off these rows are the two sums (TransactionReportService,
                // TransectionReportPdfService and the order_wise_pdf views), plus `order_id`, which is what the
                // relation matches on. The sums are the same sums.
                $query->selectRaw('order_id, sum(qty*price) as order_details_sum_price, sum(discount) as order_details_sum_discount')
                    ->groupBy('order_id');
            }])
            ->whereHas('order')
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
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });

        return self::date_wise_common_filter($transaction_query, $date_type, $from, $to);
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

    public function wallet_bonus(Request $request): ViewResponse
    {
        $filters = $this->walletBonusReport->filtersOf(request: $request);
        $bonuses = $this->walletBonusReport->bonuses(filters: $filters);

        $period = $filters['period'];
        $sorting = $this->orderOfTheBonuses(request: $request);

        return view('admin-views.transaction.wallet-bonus', [
            'sorting' => $sorting,
            'period' => new DashboardPeriod(type: $period, window: ReportWindow::make(type: $period, from: $filters['from']?->toDateString(), to: $filters['to']?->toDateString())),
            'filters' => $filters,
            'totals' => $this->walletBonusReport->totalsPerCurrency(bonuses: $bonuses),
            'bonuses' => $sorting->of(rows: $bonuses->with('user')->latest('created_at')->latest('id'))
                ->paginate(PagedList::sizeOrTheShopsDefault())->appends($request->except('page')),
            'customers' => $this->walletBonusReport->customers(),
            'paymentMethods' => $this->walletBonusReport->paymentMethods(),
            'countries' => $this->walletBonusReport->countriesOf(admin: auth('admin')->user()),
        ]);
    }

    public function walletBonusExportExcel(Request $request): BinaryFileResponse
    {
        return Excel::download(new WalletBonusReportExport($this->walletBonusDocument(request: $request)), Report::WALLET_BONUS_REPORT);
    }

    public function walletBonusPdf(Request $request): void
    {
        $document = $this->walletBonusDocument(request: $request);
        Helpers::gen_mpdf(View::make('admin-views.transaction.wallet_bonus_report_pdf', $document), 'wallet_bonus_report_', $document['filters']['period']);
    }

    /** @return array{filters: array<string, mixed>, customer: ?User, totals: list<array<string, mixed>>, bonuses: Collection<int, WalletTransaction>} */
    private function walletBonusDocument(Request $request): array
    {
        $filters = $this->walletBonusReport->filtersOf(request: $request);
        $bonuses = $this->walletBonusReport->bonuses(filters: $filters);

        return [
            'filters' => $filters,
            'customer' => $filters['customer'] === null ? null : $this->walletBonusReport->customers()->firstWhere('id', $filters['customer']),
            'totals' => $this->walletBonusReport->totalsPerCurrency(bonuses: $bonuses),
            'bonuses' => $this->orderOfTheBonuses(request: $request)->of(rows: $bonuses->with('user')->latest('created_at')->latest('id'))->get(),
        ];
    }
}

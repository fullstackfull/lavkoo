<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Report;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Panel\MarketsOfTheReader;
use App\Services\Panel\OrderOfAList;
use App\Services\Reports\ReportWindow;
use App\Services\Reports\WhatWasSoldOverTime;
use App\Utils\Helpers;
use App\Exports\OrderReportExport;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\Order;
use App\Models\Seller;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use FontLib\Table\Type\name;
use Illuminate\Contracts\View\View as ViewResponse;
use App\Services\Reports\HowTheOrdersWerePaid;
use App\Services\Reports\OrderReportTotals;
use App\Services\Reports\TotalsInCurrencyBlocks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderReportController extends Controller
{
    public function __construct(
        private readonly VendorRepositoryInterface $vendorRepo,
        private readonly TotalsInCurrencyBlocks $totals,
        private readonly HowTheOrdersWerePaid $payments,
        private readonly WhatWasSoldOverTime $overTime,
        private readonly MarketsOfTheReader $marketsOfTheReader,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function order_list(Request $request): ViewResponse
    {
        $seller_id = $request->seller_id ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);
        $from = $request['from'];
        $to = $request['to'];
        $search = $request['search'];
        $query_param = ['seller_id' => $seller_id, 'search' => $search, 'date_type' => $date_type, 'from' => $from, 'to' => $to];
        $sellers = Seller::where(['status' => 'approved'])->get();

        $chart_data = self::order_report_chart_filter($request);

        $orders = self::all_order_table_data_filter($request);
        $sorting = $this->orderOfTheOrders(request: $request);
        $orders = $sorting->of(rows: $orders->latest('created_at')->latest('id'))->paginate(Helpers::pagination_limit())->appends($query_param + $sorting->inTheAddress());

        $ongoing_order_query = Order::whereIn('order_status', ['out_for_delivery', 'processing', 'confirmed', 'pending']);
        $ongoing_order = self::order_count($request, $ongoing_order_query);

        $cancel_order_query = Order::whereIn('order_status', ['canceled', 'failed', 'returned']);
        $canceled_order = self::order_count($request, $cancel_order_query);

        $delivered_order_query = Order::where('order_status', 'delivered');
        $delivered_order = self::order_count($request, $delivered_order_query);

        $order_count = array(
            'ongoing_order' => $ongoing_order,
            'canceled_order' => $canceled_order,
            'delivered_order' => $delivered_order,
            'total_order' => $canceled_order + $ongoing_order + $delivered_order,
        );

        $due_amount_order_query = Order::whereNotIn('order_status', ['delivered', 'canceled', 'returned', 'failed'])
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });

        $settled_amount_query = Order::where('order_status', 'delivered')
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });

        $referral_discount_query = Order::where('order_status', 'delivered')
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });

        $order_amounts = $this->totals->ofOrders(sums: [
            'due_amount' => [
                'orders' => self::date_wise_common_filter($due_amount_order_query, $date_type, $from, $to),
                'column' => 'order_amount',
            ],
            'settled_amount' => [
                'orders' => self::date_wise_common_filter($settled_amount_query, $date_type, $from, $to),
                'column' => 'order_amount',
            ],
            'referral_discount' => [
                'orders' => self::date_wise_common_filter($referral_discount_query, $date_type, $from, $to),
                'column' => 'refer_and_earn_discount',
            ],
        ]);
        ['due_amount' => $due_amount, 'settled_amount' => $settled_amount] = $order_amounts['statistics'];
        $order_amount_blocks = $order_amounts['statistics_blocks'];

        $payments = $this->payments->ofOrders(orders: self::pie_chart_common_query($request, Order::where(['order_status' => 'delivered'])));
        $payment_data = $payments['statistics'];
        $payment_blocks = $payments['statistics_blocks'];

        $period = new DashboardPeriod(type: $date_type, window: ReportWindow::make(type: $date_type, from: $from, to: $to));
        $sold = $this->overTime->of(
            orders: fn (ReportWindow $window) => self::order_report_chart_common_query($request, $window->from, $window->to),
            period: $period,
        );

        $chartDataOrderAmountLabel = array_values(collect(array_keys($chart_data['order_amount']))->map(function ($item) use ($request) {
            if ($request['date_type'] == 'this_month') {
                return $item . ' '. date('M');
            }
            return $item;
        })->toArray());

        return view('admin-views.report.order-index', compact('orders', 'order_count', 'payment_data', 'payment_blocks', 'chart_data',
            'due_amount', 'settled_amount', 'order_amount_blocks', 'sellers', 'seller_id', 'search', 'date_type', 'from', 'to',
            'chartDataOrderAmountLabel', 'period', 'sold', 'sorting'));
    }

    private function orderOfTheOrders(Request $request): OrderOfAList
    {
        $areOfOneMoney = $this->marketsOfTheReader->shareOneMoney(markets: $this->marketsOfTheReader->of(admin: auth('admin')->user()));

        return OrderOfAList::asked(request: $request, columns: [
            'number' => ['created_at', OrderOfAList::DAYS],
            'amount' => $areOfOneMoney ? ['order_amount', OrderOfAList::FIGURES] : null,
        ], byItself: '-number');
    }

    public function order_report_chart_filter($request)
    {
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);

        if ($date_type == 'this_year') {
            $number = 12;
            $default_inc = 1;
            $current_start_year = date('Y-01-01');
            $current_end_year = date('Y-12-31 23:59:59');
            $from_year = date('Y');
            return self::order_report_same_year($request, $current_start_year, $current_end_year, $from_year, $number, $default_inc);
        } elseif ($date_type == 'this_month') { //this month table
            $current_month_start = date('Y-m-01');
            $current_month_end = date('Y-m-t 23:59:59');
            $inc = 1;
            $month = date('m');
            $number = date('d', strtotime($current_month_end));
            return self::order_report_same_month($request, $current_month_start, $current_month_end, $month, $number, $inc);
        } elseif ($date_type == 'this_week') {
            return self::order_report_this_week($request);
        } elseif ($date_type == 'today') {
            return self::getOrderReportForToday($request);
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
                return self::order_report_different_year($request, $start_date, $end_date, $from_year, $to_year);
            } elseif ($from_month != $to_month) {
                return self::order_report_same_year($request, $start_date, $end_date, $from_year, $to_month, $from_month);
            } elseif ($from_month == $to_month) {
                return self::order_report_same_month($request, $start_date, $end_date, $from_month, $to_day, $from_day);
            }

        }
    }

    public function order_report_same_year($request, $start_date, $end_date, $from_year, $number, $default_inc)
    {
        $orders = self::order_report_chart_common_query($request, $start_date, $end_date)
            ->selectRaw('sum(order_amount) as order_amount, YEAR(created_at) year, MONTH(created_at) month')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        for ($inc = $default_inc; $inc <= $number; $inc++) {
            $month = substr(date("F", strtotime("2023-$inc-01")), 0, 3);
            $orderAmount[$month] = 0;
            foreach ($orders as $match) {
                if ($match['month'] == $inc) {
                    $orderAmount[$month] = $match['order_amount'];
                }
            }
        }

        return [
            'order_amount' => $orderAmount ?? [],
        ];
    }

    public function order_report_same_month($request, $start_date, $end_date, $month_date, $number, $default_inc)
    {
        $year_month = date('Y-m', strtotime($start_date));
        $month = substr(date("F", strtotime("$year_month")), 0, 3);

        $orders = self::order_report_chart_common_query($request, $start_date, $end_date)
            ->selectRaw('sum(order_amount) as order_amount, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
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

    public function order_report_this_week($request)
    {
        $start_date = Carbon::now()->startOfWeek();
        $end_date = Carbon::now()->endOfWeek();

        $number = 6;
        $period = CarbonPeriod::create(Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek());
        $day_name = array();
        foreach ($period as $date) {
            array_push($day_name, $date->format('l'));
        }

        $orders = self::order_report_chart_common_query($request, $start_date, $end_date)
            ->select(
                DB::raw('sum(order_amount) as order_amount'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        for ($inc = 0; $inc <= $number; $inc++) {
            $order_amount[$day_name[$inc]] = 0;
            foreach ($orders as $match) {
                if ($match['day'] == $day_name[$inc]) {
                    $order_amount[$day_name[$inc]] = $match['order_amount'];
                }
            }
        }

        return array(
            'order_amount' => $order_amount,
        );
    }

    public function getOrderReportForToday($request): array
    {
        $number = 1;
        $dayName = [Carbon::today()->format('l')];

        $orders = self::order_report_chart_common_query($request, Carbon::now()->startOfDay(), Carbon::now()->endOfDay())
            ->select(
                DB::raw('sum(order_amount) as order_amount'),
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

    public function order_report_different_year($request, $start_date, $end_date, $from_year, $to_year)
    {
        $orders = self::order_report_chart_common_query($request, $start_date, $end_date)
            ->selectRaw('sum(order_amount) as order_amount, YEAR(created_at) year')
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

    public function order_report_chart_common_query($request, $start_date, $end_date)
    {
        $sellerId = $request['seller_id'] ?? 'all';
        return Order::where(['order_status' => 'delivered'])
            ->when($sellerId != 'all', function ($query) use ($sellerId) {
                $query->when($sellerId == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($sellerId != 'inhouse', function ($q) use ($sellerId) {
                    $q->where(['seller_id' => $sellerId, 'seller_is' => 'seller']);
                });
            })
            ->whereBetween('created_at', [$start_date, $end_date]);
    }

    public function pie_chart_common_query($request, $query)
    {
        $from = $request['from'];
        $to = $request['to'];
        $seller_id = $request['seller_id'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $query_f = $query->when($seller_id != 'all', function ($query) use ($seller_id) {
            $query->when($seller_id == 'inhouse', function ($q) {
                $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
            })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
            });
        });

        return self::date_wise_common_filter($query_f, $date_type, $from, $to);
    }

    public function orderReportExportExcel(Request $request): BinaryFileResponse
    {
        $orders = $this->orderOfTheOrders(request: $request)->of(rows: self::all_order_table_data_filter($request)->latest('created_at'))->get();
        $vendor = $request->has('seller_id') && $request['seller_id'] != 'inhouse' && $request['seller_id'] != 'all' ? ($this->vendorRepo->getFirstWhere(params: ['id' => $request['seller_id']], relations: ['shop'])) : ($request['seller_id'] ?? 'all');
        $data = [
            'orders' => $orders,
            'search' => $request['search'],
            'vendor' => $vendor,
            'from' => $request['from'],
            'to' => $request['to'],
            'dateType' => ReportWindow::typeAsked(request: $request)
        ];
        return Excel::download(new OrderReportExport($data), Report::ORDER_REPORT_LIST);
    }

    public function all_order_table_data_filter($request)
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $seller_id = $request['seller_id'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $orders_query = Order::with(['orderTransaction'])->withSum('details', 'tax')
            ->withSum('details', 'discount')
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->orWhere('id', 'like', "%{$search}%");
                });
            })
            ->when($seller_id != 'all', function ($query) use ($seller_id) {
                $query->when($seller_id == 'inhouse', function ($q) {
                    $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
                })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                    $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
                });
            });
        return self::date_wise_common_filter($orders_query, $date_type, $from, $to);
    }

    public function order_count($request, $query)
    {
        $from = $request['from'];
        $to = $request['to'];
        $seller_id = $request['seller_id'] ?? 'all';
        $date_type = ReportWindow::typeAsked(request: $request);

        $query_f = $query->when($seller_id != 'all', function ($query) use ($seller_id) {
            $query->when($seller_id == 'inhouse', function ($q) {
                $q->where(['seller_id' => 1, 'seller_is' => 'admin']);
            })->when($seller_id != 'inhouse', function ($q) use ($seller_id) {
                $q->where(['seller_id' => $seller_id, 'seller_is' => 'seller']);
            });
        });

        return self::date_wise_common_filter($query_f, $date_type, $from, $to)->count();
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

    public function exportOrderReportInPDF(Request $request, OrderReportTotals $totals)
    {
        $dateType = ReportWindow::typeAsked(request: $request);

        $orders = $this->orderOfTheOrders(request: $request)->of(rows: self::all_order_table_data_filter($request)->latest('created_at'))->get();
        $seller = $request->has('seller_id') && $request['seller_id'] != 'inhouse' && $request['seller_id'] != 'all' ? (Seller::with('shop')->find($request['seller_id'])->f_name) : ($request['seller_id'] ?? 'all');

        $data = [
            'orders' => $orders,
            'total_orders' => count($orders),
            'search' => $request['search'],
            'seller' => $seller,
            'type' => $request->has('seller_id') ? ($request['seller_id'] != 'inhouse' ? 'seller' : $request['seller_id']) : 'all',
            'from' => $request['from'],
            'to' => $request['to'],
            'company_name' => getWebConfig(name: 'company_name'),
            'company_email' => getWebConfig(name: 'company_email'),
            'company_phone' => getWebConfig(name: 'company_phone'),
            'company_web_logo' => getWebConfig(name: 'company_web_logo'),
            'date_type' => ReportWindow::typeAsked(request: $request),
            // One summary per currency the period was sold in: the rows of this report each state their own
            // order's money, so a single total over orders in different currencies would print a sum nobody
            // was charged. A period whose orders record no currency is one block, exactly as before.
            'total_blocks' => $totals->perCurrency(orders: $orders),
        ];

        $mpdfView = View::make('admin-views.transaction.total_orders_report_pdf', ['data' => $data]);
        Helpers::gen_mpdf($mpdfView, 'order_transaction_summary_report_', $dateType);
    }
}

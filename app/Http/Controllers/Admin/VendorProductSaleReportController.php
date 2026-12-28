<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Report;
use App\Exports\VendorReportExport;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Reports\ReportWindow;
use App\Services\Reports\WhatWasSoldOverTime;
use App\Utils\Helpers;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\DeliveryMan;
use App\Models\RefundTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Contracts\View\View as ViewResponse;
use App\Services\Admin\Reports\WhatTheStoreEarnedInBlocks;

class VendorProductSaleReportController extends Controller
{
    public function __construct(
        private readonly VendorRepositoryInterface $vendorRepo,
        private readonly WhatWasSoldOverTime $overTime,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function vendorReport(Request $request): ViewResponse
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);
        $seller_id = $request['seller_id'] ?? 'all';
        $query_param = ['seller_id' => $seller_id, 'date_type' => $date_type, 'from' => $from, 'to' => $to, 'search' => $search];

        $sellers = Seller::where(['status' => 'approved'])->with('shop')->get();

        $chart_data = self::seller_report_chart_filter($request);

        $perCurrency = $this->reportGroupsByCurrency();

        $orders_query = Order::with(['seller.shop'])
            ->selectRaw($perCurrency
                ? 'seller_id, currency_code, currency_rate, sum(order_amount) as total_order_amount, sum(admin_commission) as total_admin_commission'
                : 'seller_id, sum(order_amount) as total_order_amount, sum(admin_commission) as total_admin_commission')
            ->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('seller.shop', function ($shop) use ($search) {
                        $shop->where('name', 'like', "%{$search}%");
                    })->orWhereHas('seller', function ($seller) use ($search) {
                        $seller->where('f_name', 'like', "%{$search}%")
                            ->orWhere('l_name', 'like', "%{$search}%")
                            ->orWhereRaw("CONCAT(f_name, ' ', l_name) LIKE ?", ["%{$search}%"])
                            ->orWhereRaw("CONCAT(l_name, ' ', f_name) LIKE ?", ["%{$search}%"]);
                    });
                });
            });
        $everyVendor = self::date_wise_common_filter(clone $orders_query, $date_type, $from, $to)
            ->groupBy($perCurrency ? ['seller_id', 'currency_code', 'currency_rate'] : ['seller_id'])
            ->get();
        $orders = self::date_wise_common_filter($orders_query, $date_type, $from, $to)
            ->groupBy($perCurrency ? ['seller_id', 'currency_code', 'currency_rate'] : ['seller_id'])
            ->orderBy('seller_id')
            ->when($perCurrency, fn ($query) => $query->orderBy('currency_code')->orderBy('currency_rate'))
            ->paginate(Helpers::pagination_limit())
            ->appends($query_param);

        $refunds_query = RefundTransaction::where(['paid_by' => 'seller', 'transaction_type' => 'Refund'])
            ->selectRaw($perCurrency
                ? 'payer_id, currency_code, sum(amount) as total_refund_amount'
                : 'payer_id, sum(amount) as total_refund_amount')
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('payer_id', $seller_id);
            });
        $refunds = self::date_wise_common_filter($refunds_query, $date_type, $from, $to)
            ->groupBy($perCurrency ? ['payer_id', 'currency_code'] : ['payer_id'])
            ->get();

        $this->attachRefundTotals(orders: $orders, refunds: $refunds, perCurrency: $perCurrency);

        $product_query = Product::where(['added_by' => 'seller'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('user_id', $seller_id);
            });
        $total_product = self::create_date_wise_common_filter($product_query, $date_type, $from, $to)->count();

        $ongoing_order_query = Order::where('seller_is', 'seller')
            ->whereIn('order_status', ['out_for_delivery', 'processing', 'confirmed', 'pending'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            });
        $ongoing_order = self::date_wise_common_filter($ongoing_order_query, $date_type, $from, $to)->count();

        $cancel_order_query = Order::where('seller_is', 'seller')
            ->whereIn('order_status', ['canceled', 'failed', 'returned'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            });
        $canceled_order = self::date_wise_common_filter($cancel_order_query, $date_type, $from, $to)->count();

        $delivered_order_query = Order::where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            });
        $delivered_order = self::date_wise_common_filter($delivered_order_query, $date_type, $from, $to)->count();

        $deliveryman_query = DeliveryMan::when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            })
            ->when($seller_id == 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', '!=', '0');
            });
        $deliveryman = $deliveryman_query->count();

        //total store earning calculate start
        // The four sums live in WhatTheStoreEarnedInBlocks, which totals each currency on its own under owner-register
        // decision §3.7. These builders carry the date and seller filters and NO select: the sums belong in one place.
        $seller_earn_commission_query = Order::where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            });

        $shipping_earn_query = Order::whereHas('deliveryMan', function ($query) {
                $query->where('seller_id', '!=', '0');
            })
            ->where(['order_status' => 'delivered']);

        $refund_query = RefundTransaction::where(['payment_status' => 'paid', 'paid_by' => 'seller'])
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('payer_id', $seller_id);
            });

        $earningBlocks = app(WhatTheStoreEarnedInBlocks::class)->blocks(
            sellerOrders: self::date_wise_common_filter($seller_earn_commission_query, $date_type, $from, $to),
            courierOrders: self::date_wise_common_filter($shipping_earn_query, $date_type, $from, $to),
            sellerRefunds: self::date_wise_common_filter($refund_query, $date_type, $from, $to),
        );
        //total store earning end

        $chartDataOrderAmountLabel = array_values(collect(array_keys($chart_data['order_amount']))->map(function ($item) use ($request) {
            if ($request['date_type'] == 'this_month') {
                return $item . ' '. date('M');
            }
            return $item;
        })->toArray());

        $period = new DashboardPeriod(type: $date_type, window: ReportWindow::make(type: $date_type, from: $from, to: $to));
        $sold = $this->overTime->of(
            orders: fn (ReportWindow $window) => self::seller_report_chart_common_query($request, $window->from, $window->to),
            period: $period,
        );

        return view('admin-views.report.seller-product-sale', compact('period', 'sold', 'everyVendor', 'sellers', 'total_product', 'deliveryman',
            'delivered_order', 'earningBlocks', 'ongoing_order', 'canceled_order', 'chart_data', 'orders', 'seller_id', 'date_type', 'from', 'to', 'search', 'chartDataOrderAmountLabel'));
    }

    public function seller_report_chart_filter($request)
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
            return self::seller_report_same_year($request, $current_start_year, $current_end_year, $from_year, $number, $default_inc);
        } elseif ($date_type == 'this_month') { //this month table
            $current_month_start = date('Y-m-01');
            $current_month_end = date('Y-m-t 23:59:59');
            $inc = 1;
            $month = date('m');
            $number = date('d', strtotime($current_month_end));

            return self::seller_report_same_month($request, $current_month_start, $current_month_end, $month, $number, $inc);
        } elseif ($date_type == 'this_week') {
            return self::seller_report_this_week($request);
        } elseif ($date_type == 'today') {
            return self::getSellerReportForToday($request);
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
                return self::seller_report_different_year($request, $start_date, $end_date, $from_year, $to_year);
            } elseif ($from_month != $to_month) {
                return self::seller_report_same_year($request, $start_date, $end_date, $from_year, $to_month, $from_month);
            } elseif ($from_month == $to_month) {
                return self::seller_report_same_month($request, $start_date, $end_date, $from_month, $to_day, $from_day);
            }

        }
    }

    public function seller_report_same_year($request, $start_date, $end_date, $from_year, $number, $default_inc): array
    {
        $orders = self::seller_report_chart_common_query($request, $start_date, $end_date)
            ->selectRaw('sum(order_amount) as order_amount, YEAR(created_at) year, MONTH(created_at) month')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        $order_amount = [];
        for ($inc = $default_inc; $inc <= $number; $inc++) {
            $month = substr(date("F", strtotime("2023-$inc-01")), 0, 3);
            $order_amount[$month] = 0;
            foreach ($orders as $match) {
                if ($match['month'] == $inc) {
                    $order_amount[$month] = $match['order_amount'];
                }
            }
        }

        return [
            'order_amount' => $order_amount,
        ];
    }

    public function seller_report_same_month($request, $start_date, $end_date, $month_date, $number, $default_inc): array
    {
        $year_month = date('Y-m', strtotime($start_date));
        $month = substr(date("F", strtotime("$year_month")), 0, 3);

        $orders = self::seller_report_chart_common_query($request, $start_date, $end_date)
            ->selectRaw('sum(order_amount) as order_amount, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();
        $default_inc = (int)$default_inc;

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

    public function seller_report_this_week($request): array
    {
        $start_date = Carbon::now()->startOfWeek();
        $end_date = Carbon::now()->endOfWeek();

        $number = 6;
        $period = CarbonPeriod::create(Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek());
        $day_name = array();
        foreach ($period as $date) {
            array_push($day_name, $date->format('l'));
        }

        $orders = self::seller_report_chart_common_query($request, $start_date, $end_date)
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

    public function getSellerReportForToday($request): array
    {
        $number = 1;
        $dayName = [Carbon::today()->format('l')];

        $sellerId = $request['seller_id'] ?? 'all';
        $orders = Order::where('seller_is', 'seller')
            ->when($sellerId && $sellerId != 'all', function ($query) use ($sellerId) {
                $query->where('seller_id', $sellerId);
            })
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->select(
                DB::raw('sum(order_amount) as order_amount'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        for ($inc = 0; $inc < $number; $inc++) {
            $orderAmount[$dayName[$inc]] = 0;
            foreach ($orders as $match) {
                if ($match['day'] == $dayName[$inc]) {
                    $orderAmount[$dayName[$inc]] = $match['order_amount'];
                }
            }
        }

        return [
            'order_amount' => $orderAmount ?? [],
        ];
    }

    public function seller_report_different_year($request, $start_date, $end_date, $from_year, $to_year): array
    {
        $orders = self::seller_report_chart_common_query($request, $start_date, $end_date)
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

    public function seller_report_chart_common_query($request, $start_date, $end_date)
    {
        $seller_id = $request['seller_id'] ?? 'all';

        return Order::where('seller_is', 'seller')
            ->where('order_status', 'delivered')
            ->when($seller_id && $seller_id != 'all', function ($query) use ($seller_id) {
                $query->where('seller_id', $seller_id);
            })
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date);
    }

    public function exportVendorReport(Request $request): BinaryFileResponse
    {
        $search = $request['search'];
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);
        $vendor = $request['seller_id'] ? $this->vendorRepo->getFirstWhere(params: ['id' => $request['seller_id']]) : 'all';

        // A sum of the order lines' tax was loaded here and nothing read it: the export's view (file-exports/vendor-report)
        // shows the order total, the commission and the refund rate, and no `details_sum_tax`. Its subquery
        // correlates on `orders`.`id` while the statement groups by `seller_id`, which is error 1055 on a server with
        // ONLY_FULL_GROUP_BY -- and on a server without it, one arbitrary order's tax standing for a seller's whole
        // period. A dead column that cannot be right is worth less than no column, so it is gone rather than fixed;
        // adding a tax column to this export is a product decision and belongs in a request for one.
        $perCurrency = $this->reportGroupsByCurrency();

        $ordersQuery = Order::with(['seller.shop'])
            ->selectRaw($perCurrency
                ? 'seller_id, currency_code, currency_rate, sum(order_amount) as total_order_amount, sum(admin_commission) as total_admin_commission'
                : 'seller_id, sum(order_amount) as total_order_amount, sum(admin_commission) as total_admin_commission')
            ->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->when($vendor && $vendor != 'all', function ($query) use ($vendor) {
                $query->where('seller_id', $vendor['id']);
            })
            ->when($search, function ($query) use ($search) {
                $query->whereHas('seller.shop', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%");
                });
            });
        $orders = self::date_wise_common_filter($ordersQuery, $dateType, $from, $to)
            ->groupBy($perCurrency ? ['seller_id', 'currency_code', 'currency_rate'] : ['seller_id'])
            ->orderBy('seller_id')
            ->when($perCurrency, fn ($query) => $query->orderBy('currency_code')->orderBy('currency_rate'))
            ->get();

        $refundsQuery = RefundTransaction::where(['paid_by' => 'seller', 'transaction_type' => 'Refund'])
            ->selectRaw($perCurrency
                ? 'payer_id, currency_code, sum(amount) as total_refund_amount'
                : 'payer_id, sum(amount) as total_refund_amount')
            ->when($vendor && $vendor != 'all', function ($query) use ($vendor) {
                $query->where('payer_id', $vendor['id']);
            });
        $refunds = self::date_wise_common_filter($refundsQuery, $dateType, $from, $to)
            ->groupBy($perCurrency ? ['payer_id', 'currency_code'] : ['payer_id'])
            ->get();

        $this->attachRefundTotals(orders: $orders, refunds: $refunds, perCurrency: $perCurrency);

        $data = [
            'search' => $request['search'],
            'from' => $from,
            'to' => $to,
            'vendor' => $vendor,
            'dateType' => $dateType,
            'orders' => $orders,
        ];
        return Excel::download(new VendorReportExport($data), Report::VENDOR_REPORT);

    }

    /**
     * Whether this report may total a period by the currency each order was sold in.
     *
     * It asks for the refund rows' currency as well as the orders' own, because the refund rate is a ratio: a seller's refunds summed across
     * every currency, divided by the orders of one of them, is a rate of nothing, and on a shop with orders in two currencies it reads over a
     * hundred per cent. So the two sides are grouped together or neither is, and until both migrations have run this report prints the single
     * converted summary it has always printed, figure for figure.
     */
    private function reportGroupsByCurrency(): bool
    {
        return Schema::hasColumns('orders', ['currency_code', 'currency_rate'])
            && Schema::hasColumn('refund_transactions', 'currency_code');
    }

    /**
     * Each vendor row carrying the refunds of its own currency, so that the rate the view prints divides two figures in one money.
     *
     * A vendor with NO refund row in a currency carries null, not zero, because the view prints those two differently: the document has always
     * printed a bare `0%` for a vendor it found no refund row for, and `0.00%` only for one it did. That is what its array_key_exists decided,
     * over every refund row of the period, once per vendor row, and it is kept so that this change moves no cell it was not about.
     *
     * @param iterable<object> $orders the rows of the report, a paginator on the screen and a collection in the export
     * @param Collection<int, object> $refunds
     */
    private function attachRefundTotals(iterable $orders, Collection $refunds, bool $perCurrency): void
    {
        $refunded = $refunds->keyBy(fn (object $refund): string => $perCurrency
            ? $refund->payer_id . '|' . (string) ($refund->currency_code ?? '')
            : (string) $refund->payer_id);

        foreach ($orders as $order) {
            $key = $perCurrency
                ? $order->seller_id . '|' . (string) ($order->currency_code ?? '')
                : (string) $order->seller_id;

            $order->total_refund_amount = $refunded->get($key)?->total_refund_amount;
        }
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

    public function create_date_wise_common_filter($query, $date_type, $from, $to)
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
}

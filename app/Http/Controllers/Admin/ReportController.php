<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExportFileNames\Admin\Report;
use App\Exports\AdminEarningReportExport;
use App\Exports\VendorEarningReportExport;
use App\Services\Admin\Reports\EarningReportsService;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Admin\Reports\SaleRow;
use App\Services\Admin\Reports\WhatThePlatformEarnedInBlocks;
use App\Utils\BackEndHelper;
use App\Utils\Helpers;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Http\Requests\Admin\Dashboard\DashboardPeriodRequest;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Product;
use App\Models\RefundTransaction;
use App\Models\Seller;
use App\Models\SellerWallet;
use App\Services\Dashboard\EarningFigures;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Money\WhatABalanceIsCountedIn;
use App\Services\Reports\ReportWindow;
use App\Services\Reports\TotalsInCurrencyBlocks;
use App\Services\Staff\StaffCountryScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\View\View as PageView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    /**
     * The currency code a row records, as the bytes it is written in, and the empty string for a row that records none.
     *
     * Bytes, because engines do not agree about letters: one takes an accented letter or a trailing blank for the plain code where another
     * does not, and neither trims all that PHP trims. The bytes are the same on every engine, so {@see earningReportCurrencies()} is the
     * one place that reads a code.
     */
    private const RECORDED_CURRENCY = "HEX(COALESCE(currency_code, ''))";

    private const EARNING_FIGURES_ARE_KEPT_FOR_SECONDS = 300;

    public function __construct(
        private readonly EarningReportsService $earningReportsService,
        private readonly WhatThePlatformEarnedInBlocks $platformEarning,
        private readonly HowATotalOverManyCurrenciesIsPrinted $printing,
        private readonly WhoBoreTheDiscounts $whoBore,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function admin_earning(Request $request): PageView
    {
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);

        $inhouseEarningResult = $this->inhouseEarningPerCurrency(request: $request, type: 'admin', dateType: $dateType, from: $from, to: $to);
        $earningData = $inhouseEarningResult['statistics'];
        $paymentResult = $this->paymentPerCurrency(request: $request, dateType: $dateType, from: $from, to: $to);

        $totalEarningStatisticsLabel = array_values(collect(array_keys($earningData['total_earning_statistics']))->map(function ($item) use ($request) {
            if ($request['date_type'] == 'this_month') {
                return $item . ' ' . date('M');
            }
            return $item;
        })->toArray());

        return view('admin-views.report.admin-earning', [
            'earning_data' => $earningData,
            'earning_statistics_blocks' => $inhouseEarningResult['statistics_blocks'],
            'inhouse_earn' => collect($inhouseEarningResult['formatted_data']),
            'from' => $from,
            'to' => $to,
            'date_type' => $dateType,
            'payment_data' => $paymentResult['statistics'],
            'payment_blocks' => $paymentResult['statistics_blocks'],
            'totalEarningStatisticsLabel' => $totalEarningStatisticsLabel,
        ]);
    }

    /**
     * What this report says the platform earned, for the dashboard: read by the report itself, so the two cannot say different numbers.
     *
     * The report asks the database some twenty times for every currency of a period, so its answer is kept for a few minutes for the readers who
     * see the same markets, and says when it was read. Who sees the same ones is asked twice: a role may read the money of every country beside the orders of some.
     */
    public function earningFigures(DashboardPeriodRequest $request, EarningFigures $figures, StaffCountryScope $staffScope): JsonResponse
    {
        $period = $request->period();
        $readers = [$period->type, $period->window->from->toDateString(), $period->window->to->toDateString(), $period->market, app()->getLocale(),
            $staffScope->boundCountries(), $staffScope->narrowedCountries(subject: StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS), $staffScope->narrowedCountries(subject: StaffCountryScope::SUBJECT_REFUND_TRANSACTIONS)];

        return response()->json(Cache::remember(
            key: 'dashboard_earning_figures_' . md5((string) json_encode($readers)),
            ttl: self::EARNING_FIGURES_ARE_KEPT_FOR_SECONDS,
            callback: fn (): array => [
                'period' => $period->described(),
                'read_at' => dateForItsReaders(Carbon::now(), 'H:i'),
                'earnings' => $figures->of(period: $period, report: fn (string $dateType, string $from, string $to): array => $this->inhouseEarningPerCurrency(
                    request: new Request(query: ['date_type' => $dateType, 'from' => $from, 'to' => $to]),
                    type: 'admin',
                    dateType: $dateType,
                    from: $from,
                    to: $to,
                )['statistics_blocks']),
            ],
        ));
    }

    public function getInhouseEarningFormattedData($request, $filter_data): array
    {
        $inhouseEarn = $filter_data['earn_from_order'];
        $shippingEarn = $filter_data['shipping_earn'];
        $deliverymanIncentive = $filter_data['deliveryman_incentive'];
        $adminCommissionEarn = $filter_data['commission'];
        $refundGiven = $filter_data['refund_given'];
        $discountGiven = $filter_data['discount_given'];
        $totalTax = $filter_data['total_tax'];
        $adminBearerFreeShipping = $filter_data['admin_bearer_free_shipping'];

        $totalInhouseEarning = 0;
        $totalCommission = 0;
        $totalShippingEarn = 0;
        $totalDeliverymanIncentive = 0;
        $totalDiscountGiven = 0;
        $totalRefundGiven = 0;
        $totalTaxFinal = 0;
        $totalAdminBearerFreeShipping = 0;
        $totalEarningStatistics = [];
        $totalCommissionStatistics = [];
        $inhouseEarningFormatedArray = [];


        foreach ($inhouseEarn as $key => $earning) {
            $totalInhouseEarning += $earning;
            $totalAdminBearerFreeShipping += $adminBearerFreeShipping[$key];
            $totalShippingEarn += $shippingEarn[$key];
            $totalDeliverymanIncentive += $deliverymanIncentive[$key];
            $totalCommission += $adminCommissionEarn[$key];
            $totalDiscountGiven += $discountGiven[$key];
            $totalTaxFinal += $totalTax[$key];
            $totalRefundGiven += $refundGiven[$key];

            $totalEarningFormated = $earning + $adminCommissionEarn[$key] + $shippingEarn[$key] + $totalTax[$key] - $discountGiven[$key] - $refundGiven[$key] - $deliverymanIncentive[$key];

            $totalCommissionStatistics[$key] = $adminCommissionEarn[$key];
            $totalEarningStatistics[$key] = $totalEarningFormated;

            $inhouseEarningFormatedArray[] = [
                'duration' => $key,
                'in_house_earning' => $earning,
                'commission_earning' => $adminCommissionEarn[$key],
                'earn_from_shipping' => $shippingEarn[$key],
                'deliveryman_incentive' => $deliverymanIncentive[$key],
                'discount_given' => $discountGiven[$key],
                'vat_tax' => $totalTax[$key],
                'refund_given' => $refundGiven[$key],
                'total_earning' => $totalEarningFormated,
            ];
        }

        $totalInHouseProducts = self::earning_common_query($request, Product::where(['added_by' => 'admin']))->count();
        $totalStores = self::earning_common_query($request, Seller::where(['status' => 'approved']))->count();

        return [
            'formatted_data' => $inhouseEarningFormatedArray,
            'statistics' => [
                'total_inhouse_earning' => $totalInhouseEarning,
                'total_admin_bearer_free_shipping' => $totalAdminBearerFreeShipping,
                'total_commission' => $totalCommission,
                'total_shipping_earn' => $totalShippingEarn,
                'total_deliveryman_incentive' => $totalDeliverymanIncentive,
                'total_discount_given' => $totalDiscountGiven,
                'total_refund_given' => $totalRefundGiven,
                'total_tax' => $totalTaxFinal,
                'total_earning_statistics' => $totalEarningStatistics,
                'total_commission_statistics' => $totalCommissionStatistics,
                'total_in_house_products' => $totalInHouseProducts,
                'total_stores' => $totalStores,
            ]
        ];
    }

    /**
     * @param array{code: string|null, rate: float|null, spellings: list<string>}|null $earningCurrency ONE currency's payments, or every one
     *                                                                                                 of them together.
     */
    public function getAdminEarningPaymentFormattedData(object|array $request, ?array $earningCurrency = null): array
    {
        $digitalPaymentQuery = Order::where(['order_status' => 'delivered'])->whereNotIn('payment_method', ['cash', 'cash_on_delivery', 'pay_by_wallet', 'offline_payment']);
        $digitalPayment = $this->inEarningCurrency(self::earning_common_query($request, $digitalPaymentQuery), $earningCurrency)->sum('init_order_amount');

        $cashPaymentQuery = Order::where(['order_status' => 'delivered'])->whereIn('payment_method', ['cash', 'cash_on_delivery']);
        $cashPayment = $this->inEarningCurrency(self::earning_common_query($request, $cashPaymentQuery), $earningCurrency)->sum('init_order_amount');

        $walletPaymentQuery = Order::where(['order_status' => 'delivered'])->where(['payment_method' => 'pay_by_wallet']);
        $walletPayment = $this->inEarningCurrency(self::earning_common_query($request, $walletPaymentQuery), $earningCurrency)->sum('init_order_amount');

        $offlinePaymentQuery = Order::where(['order_status' => 'delivered'])->where(['payment_method' => 'offline_payment']);
        $offlinePayment = $this->inEarningCurrency(self::earning_common_query($request, $offlinePaymentQuery), $earningCurrency)->sum('init_order_amount');

        $orderEditHistory = $this->inEarningCurrency(self::earning_common_query($request, Order::where(['order_status' => 'delivered'])->select('id')->with(['orderEditHistory'])), $earningCurrency)->get();
        $orderEditDigitalPayment = 0;
        $orderEditCashPayment = 0;
        $orderEditWalletPayment = 0;
        $orderEditOfflinePayment = 0;
        $orderEditReturnAmount = 0;

        foreach ($orderEditHistory as $editHistory) {

            $orderEditDigitalPayment += $editHistory?->orderEditHistory?->filter(function ($item) use ($request) {
                if ($item?->order_due_payment_method != null && $item?->order_due_payment_status == 'paid' && !in_array($item->order_due_payment_method, ['cash_on_delivery', 'wallet', 'offline_payment'])) {
                    return $item;
                }
                return null;
            })->sum('order_due_amount');

            $orderEditCashPayment += $editHistory?->orderEditHistory?->filter(function ($item) use ($request) {
                if ($item?->order_due_payment_method == 'cash_on_delivery' && $item?->order_due_payment_status == 'paid') {
                    return $item;
                }
                return null;
            })->sum('order_due_amount');

            $orderEditWalletPayment += $editHistory?->orderEditHistory?->filter(function ($item) use ($request) {
                if ($item?->order_due_payment_method == 'wallet' && $item?->order_due_payment_status == 'paid') {
                    return $item;
                }
                return null;
            })->sum('order_due_amount');

            $orderEditOfflinePayment += $editHistory?->orderEditHistory?->filter(function ($item) use ($request) {
                if ($item?->order_due_payment_method == 'offline_payment' && $item?->order_due_payment_status == 'paid') {
                    return $item;
                }
                return null;
            })->sum('order_due_amount');

            $orderEditReturnAmount += $editHistory?->orderEditHistory?->filter(function ($item) use ($request) {
                if ($item?->order_return_payment_status == 'returned') {
                    return $item;
                }
                return null;
            })->sum('order_return_amount');
        }

        $editTotalPayment = $orderEditCashPayment + $orderEditWalletPayment + $orderEditDigitalPayment + $orderEditOfflinePayment;
        $totalPayment = $cashPayment + $walletPayment + $digitalPayment + $offlinePayment;

        return [
            'cash_payment' => $cashPayment + $orderEditCashPayment,
            'wallet_payment' => $walletPayment + $orderEditWalletPayment,
            'offline_payment' => $offlinePayment + $orderEditOfflinePayment,
            'digital_payment' => $digitalPayment + $orderEditDigitalPayment,
            'total_payment' => ($totalPayment + $editTotalPayment) - $orderEditReturnAmount,
            'return_amount' => $orderEditReturnAmount,
        ];
    }

    public function exportAdminEarning(Request $request): BinaryFileResponse
    {
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);
        $getEarningFormatedData = $this->inhouseEarningPerCurrency(request: $request, type: 'admin', dateType: $dateType, from: $from, to: $to);
        $data = [
            'from' => $from,
            'to' => $to,
            'dateType' => $dateType,
            'inhouseEarn' => $getEarningFormatedData['formatted_data'],
        ];
        return Excel::download(new AdminEarningReportExport($data), Report::ADMIN_EARNING_REPORT);
    }

    public function earningReportCommonFilter($type, $dateType, $from, $to, ?array $earningCurrency = null)
    {
        if ($dateType == 'today') {
            return self::getEarningDataForToday(type: $type, earningCurrency: $earningCurrency);
        } elseif ($dateType == 'this_week') {
            return self::earningReportThisWeek($type, $earningCurrency);
        } elseif ($dateType == 'this_month') {
            $currentMonthStart = date('Y-m-01');
            $currentMonthEnd = date('Y-m-t 23:59:59');
            $inc = 1;
            $number = date('d', strtotime($currentMonthEnd));

            return self::earningReportSameMonth($type, $currentMonthStart, $currentMonthEnd, $number, $inc, $earningCurrency);
        } elseif ($dateType == 'this_year') {
            $number = 12;
            $defaultInc = 1;
            $currentStartYear = date('Y-01-01');
            $currentEndYear = date('Y-12-31 23:59:59');
            $fromYear = date('Y');

            return self::earningReportSameYear($type, $currentStartYear, $currentEndYear, $fromYear, $number, $defaultInc, $earningCurrency);
        } elseif ($dateType == 'custom_date' && !empty($from) && !empty($to)) {
            $startDate = Carbon::parse($from)->format('Y-m-d 00:00:00');
            $endDate = Carbon::parse($to)->format('Y-m-d 23:59:59');
            $fromYear = Carbon::parse($from)->format('Y');
            $fromMonth = Carbon::parse($from)->format('m');
            $fromDay = Carbon::parse($from)->format('d');
            $toYear = Carbon::parse($to)->format('Y');
            $toMonth = Carbon::parse($to)->format('m');
            $toDay = Carbon::parse($to)->format('d');

            if ($fromYear != $toYear) {
                return self::earningReportDifferentYear($type, $startDate, $endDate, $fromYear, $toYear, $earningCurrency);
            } elseif ($fromMonth != $toMonth) {
                return self::earningReportSameYear($type, $startDate, $endDate, $fromYear, $toMonth, $fromMonth, $earningCurrency);
            } elseif ($fromMonth == $toMonth) {
                return self::earningReportSameMonth($type, $startDate, $endDate, $toDay, $fromDay, $earningCurrency);
            }
        }
    }

    public function getEarningDataForToday($type, ?array $earningCurrency = null): array
    {
        $number = 1;
        $dayName = [Carbon::today()->format('l')];

        $earnFromOrders = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_status' => 'delivered', 'seller_is' => $type])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%W') as day");

        $earnFromOrder = $this->earningReportsService->getEarnFromOrderForEarningReport(
            query: $earnFromOrders,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );

        $commissions = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->select(
                DB::raw('sum(admin_commission) as commission'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $commission = $this->earningReportsService->getCommissionFromOrderForEarningReport(
            query: $commissions,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );

        $shippingEarns = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->orderBy('created_at', 'desc'), period: "DATE_FORMAT(created_at, '%W') as day");

        $shippingEarn = $this->earningReportsService->getShippingEarnFromOrderForEarningReport(
            query: $shippingEarns,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );

        $deliverymanIncentives = $this->inEarningCurrency(Order::query(), $earningCurrency)->whereHas('deliveryMan', function ($query) use ($type) {
            $query->when($type == 'admin', function ($query) {
                $query->where('seller_id', '0');
            })
                ->when($type == 'seller', function ($query) {
                    $query->where('seller_id', '!=', '0');
                });
        })
            ->select(
                DB::raw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility=" . ($type == 'seller' ? "'sellerwise_shipping' AND seller_is='seller'" : "'inhouse_shipping' OR seller_is='admin'") . ' THEN deliveryman_charge ELSE 0 END) as deliveryman_incentive'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $deliverymanIncentive = $this->earningReportsService->getDeliverymanIncentiveFromOrderForEarningReport(
            query: $deliverymanIncentives,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );

        $adminBearerFreeShippingData = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->select(
                DB::raw("sum(CASE WHEN is_shipping_free=1 AND free_delivery_bearer='admin' THEN extra_discount ELSE 0 END) as free_shipping_admin_bearer"),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $adminBearerFreeShipping = [];
        for ($increment = 0; $increment < $number; $increment++) {
            $adminBearerFreeShipping[$dayName[$increment]] = 0;
            foreach ($adminBearerFreeShippingData as $match) {
                if ($match['day'] == $dayName[$increment]) {
                    $adminBearerFreeShipping[$dayName[$increment]] = $match['free_shipping_admin_bearer'];
                }
            }
        }

        $discountGivenQuery = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%W') as day");

        $discountGiven = $this->earningReportsService->getDiscountGivenFromOrderForEarningReport(
            query: $discountGivenQuery,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );

        $taxes = $this->inEarningCurrency(OrderTransaction::query(), $earningCurrency)->where(['status' => 'disburse', 'seller_is' => $type])
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->select(
                DB::raw('sum(tax) as total_tax'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $totalTax = $this->earningReportsService->getVatTAxFromOrderForEarningReport(
            query: $taxes,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );


        $refunds = $this->inEarningCurrency(RefundTransaction::query(), $earningCurrency)->where(['payment_status' => 'paid', 'paid_by' => $type])
            ->whereHas('order')
            ->whereBetween('created_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
            ->select(
                DB::raw('sum(amount) as refund_amount'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $refundGiven = $this->earningReportsService->getRefundGivenFromOrderForEarningReport(
            query: $refunds,
            userType: $type,
            dataType: 'today',
            incrementNumber: 1,
        );

        return [
            'earn_from_order' => $earnFromOrder,
            'shipping_earn' => $shippingEarn,
            'deliveryman_incentive' => $deliverymanIncentive,
            'commission' => $commission,
            'discount_given' => $discountGiven,
            'total_tax' => $totalTax,
            'refund_given' => $refundGiven,
            'admin_bearer_free_shipping' => $adminBearerFreeShipping,
        ];
    }

    public function earning_common_query($request, $query)
    {
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);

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

    public function earningReportSameMonth($type, $start_date, $end_date, $number, $defaultInc, ?array $earningCurrency = null)
    {
        $earnFromOrders = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_status' => 'delivered', 'seller_is' => $type])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%d') as day");

        $earnFromOrder = $this->earningReportsService->getEarnFromOrderForEarningReport(
            query: $earnFromOrders,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        $commissions = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(admin_commission) as commission, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();

        $commission = $this->earningReportsService->getCommissionFromOrderForEarningReport(
            query: $commissions,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        $shippingEarns = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->orderBy('created_at', 'desc'), period: "DATE_FORMAT(created_at, '%d') as day");

        $shippingEarn = $this->earningReportsService->getShippingEarnFromOrderForEarningReport(
            query: $shippingEarns,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        $deliverymanIncentives = $this->inEarningCurrency(Order::query(), $earningCurrency)->whereHas('deliveryMan', function ($query) use ($type) {
            $query->when($type == 'admin', function ($query) {
                $query->where('seller_id', '0');
            })->when($type == 'seller', function ($query) {
                $query->where('seller_id', '!=', '0');
            });
        })
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility=" . ($type == 'seller' ? "'sellerwise_shipping' AND seller_is='seller'" : "'inhouse_shipping' OR seller_is='admin'") . ' THEN deliveryman_charge ELSE 0 END) as deliveryman_incentive, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            ->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();

        $deliverymanIncentive = $this->earningReportsService->getDeliverymanIncentiveFromOrderForEarningReport(
            query: $deliverymanIncentives,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        $adminBearerFreeShippingData = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw("sum(CASE WHEN is_shipping_free=1 AND free_delivery_bearer='admin' THEN extra_discount ELSE 0 END) as free_shipping_admin_bearer, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day")
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();

        $adminBearerFreeShipping = [];
        for ($inc = (int)$defaultInc; $inc <= $number; $inc++) {
            $adminBearerFreeShipping[$inc] = 0;
            foreach ($adminBearerFreeShippingData as $match) {
                if ($match['day'] == $inc) {
                    $adminBearerFreeShipping[$inc] = $match['free_shipping_admin_bearer'];
                }
            }
        }

        $discountGivenQuery = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%d') as day");

        $discountGiven = $this->earningReportsService->getDiscountGivenFromOrderForEarningReport(
            query: $discountGivenQuery,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        $taxes = $this->inEarningCurrency(OrderTransaction::query(), $earningCurrency)->where(['seller_is' => $type, 'status' => 'disburse'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(tax) as total_tax, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();

        $totalTax = $this->earningReportsService->getVatTAxFromOrderForEarningReport(
            query: $taxes,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        $refunds = $this->inEarningCurrency(RefundTransaction::query(), $earningCurrency)->where(['payment_status' => 'paid', 'paid_by' => $type])
            ->whereHas('order')
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(amount) as refund_amount, YEAR(created_at) year, MONTH(created_at) month, DAY(created_at) day')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at), DAY(created_at)'))
            ->orderByRaw('max(created_at) desc')->get();

        $refundGiven = $this->earningReportsService->getRefundGivenFromOrderForEarningReport(
            query: $refunds,
            userType: $type,
            dataType: 'this_month',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: (int)$defaultInc
        );

        return [
            'earn_from_order' => $earnFromOrder,
            'admin_bearer_free_shipping' => $adminBearerFreeShipping,
            'shipping_earn' => $shippingEarn,
            'deliveryman_incentive' => $deliverymanIncentive,
            'commission' => $commission,
            'discount_given' => $discountGiven,
            'total_tax' => $totalTax,
            'refund_given' => $refundGiven,
        ];
    }

    public function earningReportThisWeek($type, ?array $earningCurrency = null)
    {
        $number = 6;
        $period = CarbonPeriod::create(Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek());
        $dayName = [];
        foreach ($period as $date) {
            $dayName[] = $date->format('l');
        }

        $earnFromOrders = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_status' => 'delivered', 'seller_is' => $type])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->latest('created_at'), period: "((DAYOFWEEK(created_at) + 5) % 7) as day");

        $earnFromOrder = $this->earningReportsService->getEarnFromOrderForEarningReport(
            query: $earnFromOrders,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        $commissions = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->select(
                DB::raw('sum(admin_commission) as commission'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $commission = $this->earningReportsService->getCommissionFromOrderForEarningReport(
            query: $commissions,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        $shippingEarns = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->orderBy('created_at', 'desc'), period: "((DAYOFWEEK(created_at) + 5) % 7) as day");

        $shippingEarn = $this->earningReportsService->getShippingEarnFromOrderForEarningReport(
            query: $shippingEarns,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        $deliverymanIncentives = $this->inEarningCurrency(Order::query(), $earningCurrency)->whereHas('deliveryMan', function ($query) use ($type) {
            $query->when($type == 'admin', function ($query) {
                $query->where('seller_id', '0');
            })->when($type == 'seller', function ($query) {
                $query->where('seller_id', '!=', '0');
            });
        })
            ->select(
                DB::raw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility=" . ($type == 'seller' ? "'sellerwise_shipping' AND seller_is='seller'" : "'inhouse_shipping' OR seller_is='admin'") . ' THEN deliveryman_charge ELSE 0 END) as deliveryman_incentive'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $deliverymanIncentive = $this->earningReportsService->getDeliverymanIncentiveFromOrderForEarningReport(
            query: $deliverymanIncentives,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        $adminBearerFreeShippingData = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->select(
                DB::raw("sum(CASE WHEN is_shipping_free=1 AND free_delivery_bearer='admin' THEN extra_discount ELSE 0 END) as free_shipping_admin_bearer"),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $adminBearerFreeShipping = [];
        for ($inc = 0; $inc <= $number; $inc++) {
            $adminBearerFreeShipping[$dayName[$inc]] = 0;
            foreach ($adminBearerFreeShippingData as $match) {
                if ($match['day'] == $dayName[$inc]) {
                    $adminBearerFreeShipping[$dayName[$inc]] = $match['free_shipping_admin_bearer'];
                }
            }
        }

        $discountGivenQuery = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->latest('created_at'), period: "((DAYOFWEEK(created_at) + 5) % 7) as day");

        $discountGiven = $this->earningReportsService->getDiscountGivenFromOrderForEarningReport(
            query: $discountGivenQuery,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        $taxes = $this->inEarningCurrency(OrderTransaction::query(), $earningCurrency)->where(['status' => 'disburse', 'seller_is' => $type])
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->select(
                DB::raw('sum(tax) as total_tax'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $totalTax = $this->earningReportsService->getVatTAxFromOrderForEarningReport(
            query: $taxes,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        $refunds = $this->inEarningCurrency(RefundTransaction::query(), $earningCurrency)->where(['payment_status' => 'paid', 'paid_by' => $type])
            ->whereHas('order')
            ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->select(
                DB::raw('sum(amount) as refund_amount'),
                DB::raw("(DATE_FORMAT(created_at, '%W')) as day")
            )
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%W')"))
            ->orderByRaw('max(created_at) desc')->get();

        $refundGiven = $this->earningReportsService->getRefundGivenFromOrderForEarningReport(
            query: $refunds,
            userType: $type,
            dataType: 'this_week',
            incrementNumber: $number,
            defaultIncrement: 0
        );

        return [
            'earn_from_order' => $earnFromOrder,
            'shipping_earn' => $shippingEarn,
            'deliveryman_incentive' => $deliverymanIncentive,
            'commission' => $commission,
            'discount_given' => $discountGiven,
            'total_tax' => $totalTax,
            'refund_given' => $refundGiven,
            'admin_bearer_free_shipping' => $adminBearerFreeShipping,
        ];
    }

    public function earningReportSameYear($type, $start_date, $end_date, $from_year, $number, $defaultInc, ?array $earningCurrency = null)
    {
        $earnFromOrders = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_status' => 'delivered', 'seller_is' => $type])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%m') as month");

        $earnFromOrder = $this->earningReportsService->getEarnFromOrderForEarningReport(
            query: $earnFromOrders,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        $commissions = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(admin_commission) as commission, YEAR(created_at) year, MONTH(created_at) month')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        $commission = $this->earningReportsService->getCommissionFromOrderForEarningReport(
            query: $commissions,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        $shippingEarns = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->orderBy('created_at', 'desc'), period: "DATE_FORMAT(created_at, '%m') as month");

        $shippingEarn = $this->earningReportsService->getShippingEarnFromOrderForEarningReport(
            query: $shippingEarns,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        $deliverymanIncentives = $this->inEarningCurrency(Order::query(), $earningCurrency)->whereHas('deliveryMan', function ($query) use ($type) {
            $query->when($type == 'admin', function ($query) {
                $query->where('seller_id', '0');
            })->when($type == 'seller', function ($query) {
                $query->where('seller_id', '!=', '0');
            });
        })
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility=" . ($type == 'seller' ? "'sellerwise_shipping' AND seller_is='seller'" : "'inhouse_shipping' OR seller_is='admin'") . ' THEN deliveryman_charge ELSE 0 END) as deliveryman_incentive, YEAR(created_at) year, MONTH(created_at) month')
            ->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        $deliverymanIncentive = $this->earningReportsService->getDeliverymanIncentiveFromOrderForEarningReport(
            query: $deliverymanIncentives,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        $adminBearerFreeShippingData = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw("sum(CASE WHEN is_shipping_free=1 AND free_delivery_bearer='admin' THEN extra_discount ELSE 0 END) as free_shipping_admin_bearer, YEAR(created_at) year, MONTH(created_at) month")
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        for ($inc = $defaultInc; $inc <= $number; $inc++) {
            $month = substr(date("F", strtotime("2023-$inc-01")), 0, 3);
            $adminBearerFreeShipping[$month] = 0;
            foreach ($adminBearerFreeShippingData as $match) {
                if ($match['month'] == $inc) {
                    $adminBearerFreeShipping[$month] = $match['free_shipping_admin_bearer'];
                }
            }
        }

        $discountGivenQuery = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%m') as month");

        $discountGiven = $this->earningReportsService->getDiscountGivenFromOrderForEarningReport(
            query: $discountGivenQuery,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        $taxes = $this->inEarningCurrency(OrderTransaction::query(), $earningCurrency)->where(['status' => 'disburse', 'seller_is' => $type])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(tax) as total_tax, YEAR(created_at) year, MONTH(created_at) month')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        $totalTax = $this->earningReportsService->getVatTAxFromOrderForEarningReport(
            query: $taxes,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        $refunds = $this->inEarningCurrency(RefundTransaction::query(), $earningCurrency)->where(['payment_status' => 'paid', 'paid_by' => $type])
            ->whereHas('order')
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(amount) as refund_amount, YEAR(created_at) year, MONTH(created_at) month')
            ->groupBy(DB::raw('YEAR(created_at), MONTH(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC, MONTH(created_at) DESC')->get();

        $refundGiven = $this->earningReportsService->getRefundGivenFromOrderForEarningReport(
            query: $refunds,
            userType: $type,
            dataType: 'this_year',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $number,
            defaultIncrement: $defaultInc
        );

        return [
            'earn_from_order' => $earnFromOrder,
            'shipping_earn' => $shippingEarn,
            'deliveryman_incentive' => $deliverymanIncentive,
            'commission' => $commission,
            'discount_given' => $discountGiven,
            'total_tax' => $totalTax,
            'refund_given' => $refundGiven,
            'admin_bearer_free_shipping' => $adminBearerFreeShipping ?? [],
        ];
    }

    public function earningReportDifferentYear($type, $start_date, $end_date, $from_year, $to_year, ?array $earningCurrency = null)
    {
        $earnFromOrders = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_status' => 'delivered', 'seller_is' => $type])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%Y') as year");

        $earnFromOrder = $this->earningReportsService->getEarnFromOrderForEarningReport(
            query: $earnFromOrders,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        $commissions = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['seller_is' => 'seller', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(admin_commission) as commission, YEAR(created_at) year')
            ->groupBy(DB::raw('YEAR(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC')->get();

        $commission = $this->earningReportsService->getCommissionFromOrderForEarningReport(
            query: $commissions,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        $shippingEarns = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->orderBy('created_at', 'desc'), period: "DATE_FORMAT(created_at, '%Y') as year");

        $shippingEarn = $this->earningReportsService->getShippingEarnFromOrderForEarningReport(
            query: $shippingEarns,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        $deliverymanIncentives = $this->inEarningCurrency(Order::query(), $earningCurrency)->whereHas('deliveryMan', function ($query) use ($type) {
            $query->when($type == 'admin', function ($query) {
                $query->where('seller_id', '0');
            })->when($type == 'seller', function ($query) {
                $query->where('seller_id', '!=', '0');
            });
        })
            ->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility=" . ($type == 'seller' ? "'sellerwise_shipping' AND seller_is='seller'" : "'inhouse_shipping' OR seller_is='admin'") . ' THEN deliveryman_charge ELSE 0 END) as deliveryman_incentive, YEAR(created_at) year')
            ->groupBy(DB::raw('YEAR(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC')->get();

        $deliverymanIncentive = $this->earningReportsService->getDeliverymanIncentiveFromOrderForEarningReport(
            query: $deliverymanIncentives,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        //admin bearer free shipping
        $adminBearerFreeShippingData = $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw("sum(CASE WHEN is_shipping_free=1 AND free_delivery_bearer='admin' THEN extra_discount ELSE 0 END) as free_shipping_admin_bearer, YEAR(created_at) year")
            ->groupBy(DB::raw('YEAR(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC')->get();

        $adminBearerFreeShipping = [];
        for ($inc = $from_year; $inc <= $to_year; $inc++) {
            $adminBearerFreeShipping[$inc] = 0;
            foreach ($adminBearerFreeShippingData as $match) {
                if ($match['year'] == $inc) {
                    $adminBearerFreeShipping[$inc] = $match['free_shipping_admin_bearer'];
                }
            }
        }

        //discount_given
        $discountGivenQuery = SaleRow::allOf(sales: $this->inEarningCurrency(Order::query(), $earningCurrency)->where(['order_type' => 'default_type', 'order_status' => 'delivered'])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->latest('created_at'), period: "DATE_FORMAT(created_at, '%Y') as year");

        $discountGiven = $this->earningReportsService->getDiscountGivenFromOrderForEarningReport(
            query: $discountGivenQuery,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        $taxes = $this->inEarningCurrency(OrderTransaction::query(), $earningCurrency)->where(['status' => 'disburse', 'seller_is' => $type])
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(tax) as total_tax, YEAR(created_at) year')
            ->groupBy(DB::raw('YEAR(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC')->get();

        $totalTax = $this->earningReportsService->getVatTAxFromOrderForEarningReport(
            query: $taxes,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        $refunds = $this->inEarningCurrency(RefundTransaction::query(), $earningCurrency)->where(['payment_status' => 'paid', 'paid_by' => $type])
            ->whereHas('order')
            ->whereDate('created_at', '>=', $start_date)
            ->whereDate('created_at', '<=', $end_date)
            ->selectRaw('sum(amount) as refund_amount, YEAR(created_at) year')
            ->groupBy(DB::raw('YEAR(created_at)'))
            ->orderByRaw('YEAR(created_at) DESC')->get();

        $refundGiven = $this->earningReportsService->getRefundGivenFromOrderForEarningReport(
            query: $refunds,
            userType: $type,
            dataType: 'custom_date',
            startDate: $start_date,
            endDate: $end_date,
            incrementNumber: $to_year,
            defaultIncrement: $from_year
        );

        return [
            'earn_from_order' => $earnFromOrder,
            'shipping_earn' => $shippingEarn,
            'deliveryman_incentive' => $deliverymanIncentive,
            'commission' => $commission,
            'discount_given' => $discountGiven,
            'total_tax' => $totalTax,
            'refund_given' => $refundGiven,
            'admin_bearer_free_shipping' => $adminBearerFreeShipping,
        ];
    }

    /**
     * The figures the earning document prints. Beside them this route reads only the currency of the line they are from.
     *
     * `duration` names the window the screen was showing; the eight others are the figures of that window. The document indexes all nine by name
     * ({@see resources/views/admin-views/report/admin-earning-duration-wise-pdf.blade.php}), so a POST that omits one was an `Undefined array key`
     * -- a 500 -- and `duration` was indexed here one line before the document was even rendered.
     */
    public const EARNING_DOCUMENT_FIGURES = [
        'inhouse_earning', 'admin_commission', 'shipping_earn', 'discount_given',
        'total_tax', 'refund_given', 'deliveryman_incentive', 'total_earning',
    ];

    /**
     * The operator's earning report, as a document.
     *
     * **It reads the figures off the POST rather than working them out again**, because the document is a print of the screen the operator is looking
     * at: the screen computed them and the two must not be able to disagree. What the route does now is REFUSE a request that does not carry them,
     * instead of answering a 500 -- the nine fields are declared, `duration` as the window's name and the other eight as the numbers they are, so a
     * word in a money column of a printed document is refused as well.
     *
     * Each line of that screen is the sales of ONE currency, whichever way its cards are set to print a total (§3.7), so a line that names its currency
     * posts it, and the document is printed in it.
     */
    public function admin_earning_duration_download_pdf(Request $request)
    {
        $request->validate(
            ['duration' => 'required|string|max:191', 'currency_code' => 'nullable|string|max:8', 'currency_rate' => 'nullable|numeric']
            + array_fill_keys(self::EARNING_DOCUMENT_FIGURES, 'required|numeric'),
        );

        $earning_data = $request->except('_token');
        $company_phone = getWebConfig(name: 'company_phone');
        $company_email = getWebConfig(name: 'company_email');
        $company_name = getWebConfig(name: 'company_name');

        $inTheMoneyOfItsRow = fn (string|int|float $amount): string => $this->earningInTheMoneyOfItsRow(row: $earning_data, amount: $amount);

        $mpdf_view = View::make('admin-views.report.admin-earning-duration-wise-pdf', compact('earning_data', 'inTheMoneyOfItsRow', 'company_name', 'company_email', 'company_phone'));
        Helpers::gen_mpdf($mpdf_view, 'admin_earning_', $earning_data['duration']);
    }

    /**
     * A figure of one line of the earning screen, written as the screen writes it. A line that names no currency keeps the writing this document has
     * always had, which rounds a figure the screen cuts.
     *
     * @param array<string, mixed> $row
     */
    private function earningInTheMoneyOfItsRow(array $row, string|int|float $amount): string
    {
        return empty($row['currency_code'])
            ? BackEndHelper::set_symbol(BackEndHelper::usd_to_currency($amount))
            : orderMoney(order: $row, amount: $amount);
    }

    public function vendorEarning(Request $request, TotalsInCurrencyBlocks $totals, WhatABalanceIsCountedIn $countedIn): PageView
    {
        $from = $request['from'];
        $to = $request['to'];
        $date_type = ReportWindow::typeAsked(request: $request);

        $total_seller_query = Seller::where(['status' => 'approved']);
        $total_seller = self::earning_common_query($request, $total_seller_query)->count();

        $all_product_query = Product::where(['added_by' => 'seller']);
        $all_product = self::earning_common_query($request, $all_product_query)->count();

        $rejected_product_query = Product::where(['added_by' => 'seller', 'request_status' => 2]);
        $rejected_product = self::earning_common_query($request, $rejected_product_query)->count();

        $pending_product_query = Product::where(['added_by' => 'seller', 'request_status' => 0]);
        $pending_product = self::earning_common_query($request, $pending_product_query)->count();

        $active_product_query = Product::where(['added_by' => 'seller', 'status' => 1, 'request_status' => 1]);
        $active_product = self::earning_common_query($request, $active_product_query)->count();

        $data = [
            'total_seller' => $total_seller,
            'all_product' => $all_product,
            'rejected_product' => $rejected_product,
            'pending_product' => $pending_product,
            'active_product' => $active_product,
        ];

        $payments = SellerWallet::selectRaw('sum(total_earning) as total_earning, sum(pending_withdraw) as pending_withdraw, sum(withdrawn) as withdrawn')->first();
        $withdrawable_balance = $payments->total_earning - $payments->pending_withdraw;

        $payment_data = [
            'wallet_amount' => $payments->total_earning,
            'withdrawable_balance' => $withdrawable_balance,
            'pending_withdraw' => $payments->pending_withdraw,
            'already_withdrawn' => $payments->withdrawn,
        ];

        $filterDataChart = self::earningReportCommonFilter('seller', $date_type, $from, $to);
        $sellerEarnChart = $filterDataChart['earn_from_order'];
        $shippingEarnChart = $filterDataChart['shipping_earn'];
        $deliverymanIncentive = $filterDataChart['deliveryman_incentive'];
        $commissionGivenChart = $filterDataChart['commission'];
        $discountGivenChart = $filterDataChart['discount_given'];
        $totalTaxChart = $filterDataChart['total_tax'];
        $refundGivenChart = $filterDataChart['refund_given'];
        $adminBearerFreeShipping = $filterDataChart['admin_bearer_free_shipping'];

        $chartEarningStatistics = [];
        foreach ($sellerEarnChart as $key => $earning) {
            $chartEarningStatistics[$key] = $earning + $shippingEarnChart[$key] + $totalTaxChart[$key] - $discountGivenChart[$key] - $commissionGivenChart[$key] - $refundGivenChart[$key] - $deliverymanIncentive[$key];
        }

        $filterDataTable = self::seller_earning_common_filter_table($date_type, $from, $to);
        $sellerEarningFormattedData = $this->getSellerEarningFormattedData($filterDataTable);

        $totalEarning = $sellerEarningFormattedData['totalEarning'];

        $sellerEarnTable = $sellerEarningFormattedData['sellerEarnFormattedData'];

        $chartEarningStatisticsLabel = array_values(collect(array_keys($chartEarningStatistics))->map(function ($item) use ($request) {
            if ($request['date_type'] == 'this_month') {
                return $item . ' ' . date('M');
            }
            return $item;
        })->toArray());

        return view('admin-views.report.seller-earning', [
            'data' => $data,
            'payment_data' => $payment_data,
            'walletMoney' => $countedIn->theWalletsOfEveryShop(),
            'seller_earn_table' => $sellerEarnTable,
            'total_earning_blocks' => $totals->ofRows(rows: $sellerEarnTable, statistics: ['total_earning' => $totalEarning]),
            'chart_earning_statistics' => $chartEarningStatistics,
            'from' => $from,
            'to' => $to,
            'date_type' => $date_type,
            'chartEarningStatisticsLabel' => $chartEarningStatisticsLabel,
        ]);
    }

    public function getSellerEarningFormattedData($filterData)
    {
        $total_seller_earning = 0;
        $total_commission = 0;
        $total_shipping_earn = 0;
        $total_deliveryman_incentive = 0;
        $total_discount_given = 0;
        $total_refund_given = 0;
        $total_tax = 0;
        $sellerEarnFormattedData = [];

        $seller_earn_table = $filterData['seller_earn_table'];
        $commission_given_table = $filterData['commission_given_table'];
        $shipping_earn_table = $filterData['shipping_earn_table'];
        $deliveryman_incentive_table = $filterData['deliveryman_incentive'];
        $discount_given_table = $filterData['discount_given_table'];
        $discount_given_bearer_admin_table = $filterData['discount_given_bearer_admin_table'];
        $total_tax_table = $filterData['total_tax_table'];
        $total_refund_table = $filterData['total_refund_table'];

        foreach ($seller_earn_table as $key => $seller_earn) {
            $shipping_earn = $shipping_earn_table[$key]['amount'] ?? 0;
            $deliveryman_incentive = $deliveryman_incentive_table[$key]['amount'] ?? 0;
            $commission_given = $commission_given_table[$key]['amount'] ?? 0;
            $discount_given = $discount_given_table[$key]['amount'] ?? 0;
            $tax = $total_tax_table[$key]['amount'] ?? 0;
            $refund = $total_refund_table[$key]['amount'] ?? 0;

            $total_earning = $seller_earn['amount'] + $shipping_earn + $tax - $discount_given - $refund - $commission_given - $deliveryman_incentive;

            $total_seller_earning += $seller_earn['amount'];
            $total_commission += $commission_given;
            $total_shipping_earn += $shipping_earn;
            $total_deliveryman_incentive += $deliveryman_incentive;
            $total_discount_given += $discount_given;
            $total_tax += $tax;
            $total_refund_given += $refund;

            $sellerEarnFormattedData[] = [
                'vendor_id' => isset($seller_earn['seller_id']) ? $seller_earn['seller_id'] : "",
                'vendor_info' => isset($seller_earn['seller_id']) && isset($seller_earn['name']) ? $seller_earn['name'] : 'vendor_not_found',
                // What this row's eight figures are counted in, carried so the screen and the export can print each row in its own
                // money instead of converting every vendor's sales into today's default. Null while the currency columns are dormant,
                // which is what `orderMoney()` reads as "print this exactly as it was printed before".
                'currency_code' => $seller_earn['currency_code'] ?? null,
                'currency_rate' => $seller_earn['currency_rate'] ?? null,
                'earn_from_order' => $seller_earn['amount'],
                'earn_from_shipping' => $shipping_earn,
                'deliveryman_incentive' => $deliveryman_incentive,
                'commission_given' => $commission_given,
                'discount_given' => $discount_given,
                'tax_collected' => $tax,
                'refund_given' => $refund,
                'total_earning' => $total_earning,
            ];
        }

        return [
            'sellerEarnFormattedData' => $sellerEarnFormattedData,
            'totalEarning' => $total_seller_earning + $total_shipping_earn + $total_tax - $total_discount_given - $total_commission - $total_refund_given - $total_deliveryman_incentive
        ];
    }

    public function exportVendorEarning(Request $request): BinaryFileResponse
    {
        $from = $request['from'];
        $to = $request['to'];
        $dateType = ReportWindow::typeAsked(request: $request);
        $filterData = self::seller_earning_common_filter_table($dateType, $from, $to);
        $seller_earning_formatted_data = $this->getSellerEarningFormattedData($filterData);

        $data = [
            'from' => $from,
            'to' => $to,
            'dateType' => $dateType,
            'vendorEarnTable' => $seller_earning_formatted_data['sellerEarnFormattedData'],
        ];
        return Excel::download(new VendorEarningReportExport($data), Report::VENDOR_EARNING_REPORT);
    }

    public function seller_earning_common_filter_table($date_type, $from, $to)
    {
        if ($date_type == 'this_year') {
            $start_date = date('Y-01-01');
            $end_date = date('Y-12-31 23:59:59');
            return self::seller_earning_query_table($start_date, $end_date);
        } elseif ($date_type == 'this_month') {
            $current_month_start = date('Y-m-01');
            $current_month_end = date('Y-m-t 23:59:59');
            return self::seller_earning_query_table($current_month_start, $current_month_end);
        } elseif ($date_type == 'this_week') {
            return self::seller_earning_query_table(Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek());
        } elseif ($date_type == 'today') {
            return self::seller_earning_query_table(Carbon::now()->startOfDay(), Carbon::now()->endOfDay());
        } elseif ($date_type == 'custom_date' && !empty($from) && !empty($to)) {
            $start_date_custom = Carbon::parse($from)->format('Y-m-d 00:00:00');
            $end_date_custom = Carbon::parse($to)->format('Y-m-d 23:59:59');
            return self::seller_earning_query_table($start_date_custom, $end_date_custom);
        }
    }

    /**
     * Whether this report can tell one sale's currency from another's: the dormant columns the six-market work adds, ALL of them or none.
     *
     * All three together on purpose. A report that split its order columns by currency while its tax and refund columns stayed on one
     * converted figure would put two currencies in one row and be worse than a report that splits nowhere, so until every table this
     * method builds can name its own currency, none of them does and the report reads exactly as it always has.
     */
    private function earningReportSeparatesCurrencies(): bool
    {
        return Schema::hasColumns('orders', ['currency_code', 'currency_rate'])
            && Schema::hasColumns('order_transactions', ['currency_code', 'currency_rate'])
            && Schema::hasColumns('refund_transactions', ['currency_code', 'currency_rate']);
    }

    /**
     * This report's rows narrowed to ONE currency, or left exactly as they were when it is not telling currencies apart.
     *
     * Narrowing rather than grouping, because this report does not group in SQL the way the vendor one does: six of its eight tables are
     * bucketed in PHP by a period label, and that bucketing is written out five date branches deep. One pass per currency leaves every
     * figure's arithmetic exactly where it is, which is the safe way to split a money report that was never built to be split.
     *
     * Only `currency_code` is narrowed on: the rate decides nothing but how the figure is PRINTED. A pass whose code is null is the group
     * of rows that record no currency -- history from before the backfill -- which stays its own line rather than being claimed for a
     * currency nobody recorded.
     *
     * A pass names the spellings {@see earningReportCurrencies()} found its currency recorded in, and a row is in it by one of those and by
     * nothing else, so every row of the period is in exactly one pass whatever its spelling and whatever engine compares the two.
     *
     * @param array{code: string|null, rate: float|null, spellings: list<string>}|null $earningCurrency
     */
    private function inEarningCurrency(Builder $query, ?array $earningCurrency): Builder
    {
        if ($earningCurrency === null) {
            return $query;
        }

        return $query->whereIn(DB::raw(self::RECORDED_CURRENCY), $earningCurrency['spellings']);
    }

    /**
     * The rows of the period this report was asked for. A custom period is read by its own two dates, as the branch that is about to run
     * reads it, because {@see ReportWindow} cuts one at three years: a currency first sold in after the cut would be in no pass at all.
     */
    private function inEarningPeriod(Builder $query, mixed $dateType, mixed $from, mixed $to): Builder
    {
        if ($dateType === ReportWindow::CUSTOM && is_string($from) && is_string($to) && trim($from) !== '' && trim($to) !== '') {
            return $query->whereBetween('created_at', [
                Carbon::parse($from)->format('Y-m-d 00:00:00'),
                Carbon::parse($to)->format('Y-m-d 23:59:59'),
            ]);
        }

        return ReportWindow::make(type: is_string($dateType) ? $dateType : null)->apply($query);
    }

    /**
     * The currencies this report's window actually holds money in, or `[null]` -- one pass, narrowed to nothing -- when it has nothing to split.
     *
     * All three tables are asked, because a tax or a refund row can be in a currency no ORDER of the window is in, and a line that left
     * one of them out would be a line of its own money with somebody else's refunds taken off it. The period is equal to or wider than
     * the one the branch that is about to run reads, which is the safe direction -- a currency it offers that the branch finds nothing
     * for prints a line of zeroes, where one it missed would silently drop money.
     *
     * A window in which nothing records a currency reads exactly as it always has, which is every window of today's platform.
     *
     * @return list<array{code: string|null, rate: float|null, spellings: list<string>}|null>
     */
    private function earningReportCurrencies(mixed $dateType, mixed $from, mixed $to): array
    {
        if (!$this->earningReportSeparatesCurrencies()) {
            return [null];
        }

        $recorded = collect([Order::query(), OrderTransaction::query(), RefundTransaction::query()])
            ->flatMap(fn (Builder $rows): Collection => $this->inEarningPeriod(query: $rows, dateType: $dateType, from: $from, to: $to)
                ->toBase()->selectRaw(self::RECORDED_CURRENCY . ' as spelling, currency_rate')->distinct()->get())
            ->groupBy(static fn (object $row): string => strtoupper(trim((string) hex2bin($row->spelling))));

        if ($recorded->keys()->every(static fn (int|string $code): bool => $code === '')) {
            return [null];
        }

        return $this->withWhatRecordsNoCurrency(recorded: $recorded)
            // A TOTAL order, so one window's lines come out in the same order from one read to the next: no engine promises
            // an order for a DISTINCT, and a table whose rows move between two reads of the same figures cannot be checked.
            // The currencies that are recorded, alphabetically, and then the group that records none, which is history.
            ->sortKeysUsing(
                static fn (int|string $first, int|string $second): int => [$first === '', (string) $first] <=> [$second === '', (string) $second],
            )
            ->map(fn (Collection $rows, int|string $code): array => [
                'code' => $code === '' ? null : (string) $code,
                'rate' => $code === '' ? null : $this->earningRateOf(recorded: $rows->pluck('currency_rate')),
                'spellings' => $rows->pluck('spelling')->unique()->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * What records no currency is written in the shop's own. Where the period holds that currency too, at the rate the shop writes in today,
     * the two are one money and one line; at another rate they stay two, as any currency recorded at two rates does.
     *
     * @param  Collection<string, Collection<int, object>>  $recorded  by the code of the currency, '' for what records none
     * @return Collection<string, Collection<int, object>>
     */
    private function withWhatRecordsNoCurrency(Collection $recorded): Collection
    {
        $ofTheShop = getCurrencyCode();
        $rate = $recorded->has('') && $recorded->has($ofTheShop) ? $this->earningRateOf(recorded: $recorded[$ofTheShop]->pluck('currency_rate')) : null;
        if ($rate === null || abs(orderAmount(order: ['currency_code' => $ofTheShop, 'currency_rate' => $rate], amount: 1000) - orderAmount(order: null, amount: 1000)) > 0.0001) {
            return $recorded;
        }

        $unrecorded = $recorded[''];

        return $recorded->except([''])->put($ofTheShop, $recorded[$ofTheShop]->concat(
            $unrecorded->map(static fn (object $row): object => (object) ['spelling' => $row->spelling, 'currency_rate' => $rate]),
        ));
    }

    /**
     * The one rate the period's rows record for this currency, or null when they do not agree on one: a figure is never re-scaled by a guess.
     *
     * Of all three tables, as the list of currencies is: one that is in the period only through a tax or a refund row is still that money.
     *
     * @param Collection<int, mixed> $recorded
     */
    private function earningRateOf(Collection $recorded): ?float
    {
        $rates = $recorded->map(static fn (mixed $rate): ?float => is_numeric($rate) ? (float) $rate : null)->unique(strict: true);

        return $rates->count() === 1 ? $rates->first() : null;
    }

    /**
     * The in-house earning report with a line per currency, instead of one line adding every market's money together.
     *
     * Every column of this report is a period total, and a platform selling in six markets has six currencies inside one period, so a
     * single converted line is a figure nobody can act on. The filter runs once for each currency the window holds and the lines are
     * concatenated, each carrying the currency it is in.
     *
     * The chart and the cards above the table are added back up from exactly those passes -- addition does not care what order it is done
     * in -- and `statistics_blocks` keeps each pass as its own block beside that sum, so the CARDS can be printed one currency at a time
     * under the owner-register decision §3.7 without the sum the chart reads being touched. The two counts are not summed: they count
     * products and stores, not money, and every pass returns the same ones.
     *
     * @return array{formatted_data: list<array<string, mixed>>, statistics: array<string, mixed>, statistics_blocks: list<array{currency_code: ?string, currency_rate: float|null, statistics: array<string, mixed>}>}
     */
    private function inhouseEarningPerCurrency(Request $request, string $type, mixed $dateType, mixed $from, mixed $to): array
    {
        $rows = [];
        $passes = [];

        foreach ($this->earningReportCurrencies(dateType: $dateType, from: $from, to: $to) as $earningCurrency) {
            $pass = $this->getInhouseEarningFormattedData(
                $request,
                self::earningReportCommonFilter($type, $dateType, $from, $to, $earningCurrency),
            );

            foreach ($pass['formatted_data'] as $row) {
                $rows[] = $row + [
                    'currency_code' => $earningCurrency['code'] ?? null,
                    'currency_rate' => $earningCurrency['rate'] ?? null,
                ];
            }

            $passes[] = [
                'currency_code' => $earningCurrency['code'] ?? null,
                'currency_rate' => $earningCurrency['rate'] ?? null,
                'statistics' => $pass['statistics'],
            ];
        }

        return [
            'formatted_data' => $rows,
            'statistics' => $this->platformEarning->summed(passes: $passes),
            'statistics_blocks' => $this->platformEarning->blocks(passes: $passes),
        ];
    }

    /**
     * The payment-statistics panel beside those cards: one read of the window as it ships, and one read per currency once
     * {@see HowATotalOverManyCurrenciesIsPrinted} is on (owner-register decision §3.7).
     *
     * As it ships the panel makes the single, un-narrowed read it has always made, and NOT one pass per currency added back together: the
     * sum would be the same figure at several times the queries, and only for as long as every order is in one of the passes.
     *
     * Per currency, the orders are narrowed as the earning filter's are, and narrowing the ORDERS narrows their edit history with them,
     * because an edit row's money is the money of the order it edits. The service the cards use then hands each pass over as a block, so
     * the panel and the cards cannot disagree about what a block is.
     *
     * @return array{statistics: array<string, mixed>, statistics_blocks: list<array{currency_code: ?string, currency_rate: float|null, statistics: array<string, mixed>}>}
     */
    private function paymentPerCurrency(Request $request, mixed $dateType, mixed $from, mixed $to): array
    {
        $currencies = $this->printing->aBlockPerCurrency()
            ? $this->earningReportCurrencies(dateType: $dateType, from: $from, to: $to)
            : [null];
        $passes = [];

        foreach ($currencies as $earningCurrency) {
            $passes[] = [
                'currency_code' => $earningCurrency['code'] ?? null,
                'currency_rate' => $earningCurrency['rate'] ?? null,
                'statistics' => $this->getAdminEarningPaymentFormattedData(request: $request, earningCurrency: $earningCurrency),
            ];
        }

        return [
            'statistics' => $this->platformEarning->summed(passes: $passes),
            'statistics_blocks' => $this->platformEarning->blocks(passes: $passes),
        ];
    }

    /**
     * The key each of this report's eight tables is built under, so `getSellerEarningFormattedData()` can join them back into one row.
     *
     * One helper for all eight because the join is by STRING: `1.000000` out of one table and `1.00` out of another are the same rate
     * and have to produce the same key, which `(string) (float)` settles in one place rather than eight. A row that records no currency
     * -- history from before the backfill -- keys on the owner and an empty currency, so it stays its own group and is printed the way
     * it always was instead of being claimed for a currency nobody recorded.
     */
    private function earningRowKey(int|string|null $ownerId, ?string $currencyCode, float|int|string|null $currencyRate, bool $perCurrency): string
    {
        if (!$perCurrency) {
            return (string) $ownerId;
        }

        return $ownerId . '|' . (string) $currencyCode . '|' . ($currencyRate === null ? '' : (string) (float) $currencyRate);
    }

    /**
     *   seller earning query for table
     */
    public function seller_earning_query_table($start_date, $end_date)
    {
        $perCurrency = $this->earningReportSeparatesCurrencies();
        $orders = SaleRow::allOf(sales: Order::where(['order_status' => 'delivered', 'seller_is' => 'seller'])
            ->whereBetween('created_at', [$start_date, $end_date])
            ->orderBy('created_at', 'desc')
            // A TOTAL order, for the reason the vendor report's grouped rows were given one: `created_at` is stored to the second, two
            // sales of one second are a tie, and the first group this loop meets decides the order of the whole table. Without the
            // tie-break the same two sales produce a different row order from one read to the next.
            ->orderBy('id', 'desc'));

        $seller_earn_table = [];
        $commission_given_table = [];

        $this->whoBore->read($orders);
        $sellers = Seller::query()->whereIntegerInRaw('id', $orders->pluck('seller_id')->unique()->all())->get()->keyBy('id');
        $sellerOf = static function (int|string|null $sellerId) use ($sellers): ?Seller {
            if ($sellerId !== null && !$sellers->has($sellerId)) {
                $sellers->put($sellerId, Seller::query()->find($sellerId));
            }

            return $sellerId === null ? null : $sellers->get($sellerId);
        };
        foreach ($orders as $order) {
            $sellerId = $order->seller_id;
            $key = $this->earningRowKey($sellerId, $order->currency_code, $order->currency_rate, $perCurrency);

            if (!isset($seller_earn_table[$key])) {
                $seller = $sellers->get($sellerId);
                $currency = [
                    'currency_code' => $perCurrency ? $order->currency_code : null,
                    'currency_rate' => $perCurrency ? $order->currency_rate : null,
                ];
                $seller_earn_table[$key] = [
                    'seller_id' => $sellerId,
                    'name' => $seller ? $seller->f_name . ' ' . $seller->l_name : '',
                    'amount' => 0
                ] + $currency;
                $commission_given_table[$key] = [
                    'name' => $seller ? $seller->f_name . ' ' . $seller->l_name : '',
                    'amount' => 0
                ] + $currency;
            }

            $seller_earn_table[$key]['amount'] += $this->earningReportsService->getEarnFormOrderAmount(order: $order, type: 'seller');
            $commission_given_table[$key]['amount'] += $order->admin_commission;
        }

        //discount_given_bearer_admin
        $discount_given_bearer_admin = Order::where(['coupon_discount_bearer' => 'inhouse', 'discount_type' => 'coupon_discount', 'order_status' => 'delivered'])
            ->whereBetween('created_at', [$start_date, $end_date])
            // This and the three statements below it (deliveryman incentive, tax, refund) are one row per seller or
            // payer, and each one selected the year and month of an arbitrary order of that group and then sorted by
            // an arbitrary order's date. Both are error 1055 on a server with ONLY_FULL_GROUP_BY, and neither value
            // is read: every table built from these rows keeps the owner's id and the sum. The sums and the groups do
            // not change; the sort becomes the newest row OF EACH GROUP, which is what `latest()` was reaching for.
            ->selectRaw($perCurrency
                ? 'sum(discount_amount) as discount_amount, seller_id, currency_code, currency_rate'
                : 'sum(discount_amount) as discount_amount, seller_id')
            ->groupBy($perCurrency ? ['seller_id', 'currency_code', 'currency_rate'] : ['seller_id'])
            ->orderByRaw('max(created_at) desc')->get();

        // Nothing reads this table: `getSellerEarningFormattedData()` takes it out of the array and never uses it. It is keyed like the
        // seven that ARE read so that it cannot be joined against them wrongly by whoever reads it next, and it is kept rather than
        // deleted because its `max(created_at)` is one of the four repairs MoneyReportsGroupOnlyWhatTheySelectTest counts.
        $discount_given_bearer_admin_table = array();
        foreach ($discount_given_bearer_admin as $data) {
            $seller = $sellerOf($data->seller_id);
            $discount_given_bearer_admin_table[$this->earningRowKey($data->seller_id, $data->currency_code ?? null, $data->currency_rate ?? null, $perCurrency)] = array(
                'name' => !empty($seller) ? $seller->f_name . ' ' . $seller->l_name : '',
                'amount' => $data->discount_amount
            );
        }

        //shipping earn
        $shipping_earns = SaleRow::allOf(sales: Order::where([
            'order_type' => 'default_type',
            'order_status' => 'delivered',
            'seller_is' => 'seller',
        ])
            ->whereBetween('created_at', [$start_date, $end_date])
            ->latest('created_at'));

        $shippingEarnTable = array();
        foreach ($shipping_earns as $order) {
            if ($order->shipping_responsibility == 'sellerwise_shipping') {
                // The vendor of the order being read. This loop used to key on `$sellerId`, which is bound only by the FIRST loop of
                // this method, over a different query, and is never rebound here -- so every vendor's shipping earnings were added to
                // whichever vendor came last out of that first query and every other vendor was shown nothing. Its own name, because
                // the defect was a shared one: VendorEarningReportAttributesEachFigureToItsOwnVendorTest measures both.
                $shippingSellerId = $order->seller_id;
                $shippingKey = $this->earningRowKey($shippingSellerId, $order->currency_code, $order->currency_rate, $perCurrency);

                if (!isset($shippingEarnTable[$shippingKey])) {
                    $seller = $sellerOf($shippingSellerId);
                    $shippingEarnTable[$shippingKey] = [
                        'name' => $seller ? $seller->f_name . ' ' . $seller->l_name : '',
                        'amount' => 0
                    ];
                }

                if ($order->is_shipping_free == 0) {
                    $shippingEarnTable[$shippingKey]['amount'] += $order->shipping_cost;
                } elseif ($order->is_shipping_free == 1) {
                    $shippingEarnTable[$shippingKey]['amount'] += $order->extra_discount;
                }
            }
        }

        //deliveryman incentive
        $deliveryman_incentives = Order::where([
            'order_type' => 'default_type',
            'order_status' => 'delivered',
            'seller_is' => 'seller',
        ])
            ->whereBetween('created_at', [$start_date, $end_date])
            ->selectRaw("sum(CASE WHEN delivery_type='self_delivery' AND shipping_responsibility='sellerwise_shipping' THEN deliveryman_charge ELSE 0 END) as deliveryman_incentive, seller_id"
                . ($perCurrency ? ', currency_code, currency_rate' : ''))
            ->groupBy($perCurrency ? ['seller_id', 'currency_code', 'currency_rate'] : ['seller_id'])
            ->orderByRaw('max(created_at) desc')->get();

        $deliveryman_incentive = [];
        foreach ($deliveryman_incentives as $data) {
            $seller = $sellerOf($data->seller_id);
            $deliveryman_incentive[$this->earningRowKey($data->seller_id, $data->currency_code ?? null, $data->currency_rate ?? null, $perCurrency)] = array(
                'name' => !empty($seller) ? $seller->f_name . ' ' . $seller->l_name : '',
                'amount' => $data->deliveryman_incentive
            );
        }

        //discount_given
        $discountsGivenOrders = SaleRow::allOf(sales: Order::where('order_status', 'delivered')
            ->whereHas('seller', function ($query) {
                return $query;
            })
            ->where(['seller_is' => 'seller'])
            ->whereBetween('created_at', [$start_date, $end_date])
            ->latest('created_at'))
            ->tap(fn (Collection $orders) => $this->whoBore->read($orders))
            ->groupBy(fn (SaleRow $order): string => $this->earningRowKey($order->seller_id, $order->currency_code, $order->currency_rate, $perCurrency));

        $discount_given_table = [];
        foreach ($discountsGivenOrders as $groupKey => $ordersGroup) {
            $sellerId = $ordersGroup->first()?->seller_id;
            $seller = $sellers->get($sellerId);
            $sellerName = $seller?->f_name . ' ' . $seller?->l_name;

            $discountAmount = 0;
            foreach ($ordersGroup as $order) {
                $borneByTheShop = $this->whoBore->of($order);
                $discountAmount += $order->discount_type === 'coupon_discount' ? $borneByTheShop[DiscountTerms::COUPON]['shop'] : 0;
                $discountAmount += $borneByTheShop[DiscountTerms::SET]['shop'];
                if ((int)$order->is_shipping_free === 1 && $order->free_delivery_bearer === 'seller') {
                    $discountAmount += $order->extra_discount;
                }
            }

            $discount_given_table[$groupKey] = [
                'name' => $sellerName,
                'amount' => $discountAmount,
            ];
        }

        //vat/tax
        $taxes = OrderTransaction::where(['seller_is' => 'seller', 'status' => 'disburse'])
            ->whereBetween('created_at', [$start_date, $end_date])
            ->selectRaw($perCurrency ? 'sum(tax) as total_tax, seller_id, currency_code, currency_rate' : 'sum(tax) as total_tax, seller_id')
            ->groupBy($perCurrency ? ['seller_id', 'currency_code', 'currency_rate'] : ['seller_id'])
            ->orderByRaw('max(created_at) desc')->get();

        $total_tax_table = array();
        foreach ($taxes as $data) {
            $seller = $sellerOf($data->seller_id);
            $total_tax_table[$this->earningRowKey($data->seller_id, $data->currency_code ?? null, $data->currency_rate ?? null, $perCurrency)] = array(
                'name' => !empty($seller) ? $seller->f_name . ' ' . $seller->l_name : '',
                'amount' => $data->total_tax
            );
        }

        //refund given
        $refunds = RefundTransaction::where(['payment_status' => 'paid', 'paid_by' => 'seller'])
            ->whereHas('order')
            ->whereBetween('created_at', [$start_date, $end_date])
            ->selectRaw($perCurrency ? 'sum(amount) as refund_amount, payer_id, currency_code, currency_rate' : 'sum(amount) as refund_amount, payer_id')
            ->groupBy($perCurrency ? ['payer_id', 'currency_code', 'currency_rate'] : ['payer_id'])
            ->orderByRaw('max(created_at) desc')->get();

        $total_refund_table = array();
        foreach ($refunds as $data) {
            $seller = $sellerOf($data->payer_id);
            $total_refund_table[$this->earningRowKey($data->payer_id, $data->currency_code ?? null, $data->currency_rate ?? null, $perCurrency)] = array(
                'name' => !empty($seller) ? $seller->f_name . ' ' . $seller->l_name : '',
                'amount' => $data->refund_amount,
                'seller_id' => $data->payer_id,
                'currency_code' => $perCurrency ? $data->currency_code : null,
                'currency_rate' => $perCurrency ? $data->currency_rate : null,
            );
        }

        // A vendor whose only row in the period is a refund still gets a line, and now in the currency the refund was paid in --
        // otherwise a refund recorded in one currency would be printed in whatever the platform's settings say today.
        //
        // `seller_id` is set, and it had not been. Without it the formatter below read its own `isset($seller_earn['seller_id'])` as "we
        // do not know this vendor" and printed `vendor_not_found` -- although the name is right there in `$data['name']`, looked up by
        // that very id a few lines above -- and the screen's `@if($seller_earn['vendor_id'])` dropped the row from the page while the
        // badge over the table went on counting it, so the heading and the table disagreed. A vendor refunded in a period was invisible
        // on the page and anonymous in the download.
        foreach ($total_refund_table as $key => $data) {
            if (!array_key_exists($key, $seller_earn_table)) {
                $seller_earn_table[$key] = array(
                    'seller_id' => $data['seller_id'],
                    'name' => $data['name'],
                    'amount' => 0,
                    'currency_code' => $data['currency_code'],
                    'currency_rate' => $data['currency_rate'],
                );
            }
        }

        return [
            'seller_earn_table' => $seller_earn_table,
            'commission_given_table' => $commission_given_table,
            'shipping_earn_table' => $shippingEarnTable,
            'deliveryman_incentive' => $deliveryman_incentive,
            'discount_given_table' => $discount_given_table,
            'discount_given_bearer_admin_table' => $discount_given_bearer_admin_table,
            'total_tax_table' => $total_tax_table,
            'total_refund_table' => $total_refund_table,
        ];
    }

    public function set_date(Request $request)
    {
        $from = $request['from'];
        $to = $request['to'];

        session()->put('from_date', $from);
        session()->put('to_date', $to);

        $previousUrl = strtok(url()->previous(), '?');
        return redirect()->to($previousUrl . '?' . http_build_query(['from_date' => $request['from'], 'to_date' => $request['to']]))->with(['from' => $from, 'to' => $to]);
    }
}

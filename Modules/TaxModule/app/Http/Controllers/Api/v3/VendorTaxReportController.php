<?php

namespace Modules\TaxModule\app\Http\Controllers\Api\v3;

use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Shop;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerMarketTotals;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TaxModule\app\Http\Controllers\Vendor\Reports\VendorTaxExport;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Tax;
use Modules\TaxModule\app\Models\TaxAdditionalSetup;
use Modules\TaxModule\app\Services\SystemTaxSetupService;
use Modules\TaxModule\app\Services\TaxReportMoney;
use Modules\TaxModule\app\Services\TaxService;
use Modules\TaxModule\app\Traits\AdminTaxReportManagement;
use Modules\TaxModule\app\Traits\VatTaxConfiguration;

class VendorTaxReportController extends Controller
{
    use VatTaxConfiguration, AdminTaxReportManagement;

    private Tax $taxVat;
    private SystemTaxSetup $systemTaxVat;

    public function __construct(
        private readonly TaxService              $taxService,
        private readonly SystemTaxSetupService   $systemTaxSetupService,
        private readonly TaxAdditionalSetup      $taxAdditionalSetup,
        private readonly ShopRepositoryInterface $shopRepo,
        private readonly SellerMarketScope       $sellerMarkets,
        private readonly TaxReportMoney          $reportMoney
    )
    {
    }


    public static function apiTaxReportDateRange($request): string
    {
        if (isset($request['start_date']) && !is_null($request['start_date']) && isset($request['end_date']) && !is_null($request['end_date'])) {
            $startFormatted = \Carbon\Carbon::parse($request['start_date'])->format('m/d/Y');
            $endFormatted = \Carbon\Carbon::parse($request['end_date'])->format('m/d/Y');
            $dateRange = $startFormatted . ' - ' . $endFormatted;
        } else {
            $dateRange = now()->subDays(6)->format('m/d/Y') . ' - ' . now()->format('m/d/Y');
        }
        return $dateRange;
    }

    public function vendorWiseTaxes(Request $request)
    {
        $vendor = $request['seller'];
        $dateRange = $this->apiTaxReportDateRange(request: $request);
        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();

        $shop = $this->shopRepo->getFirstWhere(params: ['author_type' => 'vendor', 'seller_id' => $vendor['id']]);
        // The markets this token holds, not the shop alone (K-09.2). `shop_id` says WHOSE orders these are and nothing about WHERE they
        // were sold, so a token granted Saudi Arabia was answered the tax of the shop's Emirati orders too -- a figure the orders list
        // refuses with 404 and the refund family refuses with 404, reported here as the shop's own. An `order_transactions` row carries no
        // market of its own, so the bound is the ORDER's, through the helper the order list already uses. A request that is not narrowed
        // -- every request while the market switch is off -- gets the query it always got, because `narrowByOrder()` returns the builder
        // untouched when there is no grant.
        $orderTransactions = $this->sellerMarkets->narrowByOrder(OrderTransaction::with(['seller', 'shop.seller', 'orderTaxes.tax', 'order'])
            ->where(['status' => 'disburse']))
            ->whereHas('order', function ($query) {
                return $query->where(['order_status' => 'delivered', 'order_type' => 'default_type']);
            })
            ->when(isset($shop['id']), function ($query) use ($request, $shop) {
                return $query->where('shop_id', $shop['id']);
            })
            ->when(isset($request['search']) & !empty($request['search']), function ($query) use ($request) {
                return $query->whereHas('shop', function ($query) use ($request) {
                    return $query->where('name', 'like', "%{$request['search']}%");
                });
            })
            ->when(!empty($startDate) && !empty($endDate), function ($query) use ($startDate, $endDate) {
                return $query->whereBetween('updated_at', [$startDate, $endDate]);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $totalOrders = count($orderTransactions);
        $totalOrderAmount = $this->reportMoney->totalOf(transactions: $orderTransactions, column: 'order_amount');
        $totalTax = $this->reportMoney->totalOf(transactions: $orderTransactions, column: 'tax');
        $currenciesDiffer = count($totalTax) > 1;

        $typeWiseTaxesList = [];
        foreach ($orderTransactions->pluck('orderTaxes')->flatten()->groupBy('tax_on')->sortKeys() as $type => $orderTaxItem) {
            $typeName = $type == 'basic' ? 'Order Tax' : ucwords(str_replace('_', ' ', $type));

            $taxItemArr = [
                'name' => $typeName
            ];
            foreach($orderTaxItem->groupBy('tax_name') as $taxItemKey => $orderTax) {
                $totalAmount = $this->reportMoney->totalOfTaxes(orderTaxes: $orderTax, transactions: $orderTransactions);
                $taxItemArr['data'][] = [
                    'name' => ucwords($taxItemKey),
                    'tax_rate' => $orderTax->first()->tax_rate,
                    'total_amount' => $this->oneNumberOf(figures: $totalAmount, currenciesDiffer: $currenciesDiffer),
                    ...$this->totalAmountKeptApart(totalAmount: $totalAmount),
                ];
            }
            $typeWiseTaxesList[] = $taxItemArr;
        }

        $orderTransactions = $orderTransactions->map(function ($orderTransaction) {
            $orderTaxItemData = [];
            foreach($orderTransaction?->orderTaxes?->flatten()->groupBy('tax_on')->sortKeys() as $orderTaxItemKey => $orderTaxItem) {
                $taxItemData = [
                    'group_name' => $orderTaxItemKey == 'basic' ? 'Order Tax' : ucwords(str_replace('_', ' ', $orderTaxItemKey)),
                ];
                foreach($orderTaxItem->groupBy('tax_name') as $taxItemKey => $orderTax) {
                    $taxItemData['data'][] = [
                        'name' => $taxItemKey,
                        'tax_amount' => $orderTax->sum('tax_amount'),
                    ];
                }
                $orderTaxItemData[] = $taxItemData;
            }
            $currencyCode = $this->reportMoney->currencyNamedBy(transaction: $orderTransaction);
            $data = [
                'total_vat_amount' => $this->totalVatAmountOf(orderTransaction: $orderTransaction, currencyCode: $currencyCode),
                'all_vat_groups' => $orderTaxItemData,
                ...($currencyCode === null ? [] : ['currency_code' => $currencyCode]),
            ];
            $orderTransaction['vat_amount_formats'] = $data;
            return $orderTransaction;
        });

        $page = $request['offset'] ?? 1;
        $perPage = $request['limit'] ?? 10;
        $orderTransactionsList = new LengthAwarePaginator(
            $orderTransactions->forPage($page, $perPage)->values(),
            $orderTransactions->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query()
            ]
        );

        return response()->json([
            'total_tax' => $this->oneNumberOf(figures: $totalTax, currenciesDiffer: $currenciesDiffer),
            'total_orders' => $totalOrders,
            'total_order_amount' => $this->oneNumberOf(figures: $totalOrderAmount, currenciesDiffer: $currenciesDiffer),
            'total_size' => $orderTransactionsList->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'type_wise_taxes_list' => $typeWiseTaxesList,
            'order_transactions' => $orderTransactionsList->values(),
            ...$this->totalsKeptApart(orderTransactions: $orderTransactions, totalOrderAmount: $totalOrderAmount, totalTax: $totalTax),
        ]);
    }

    /**
     * The number of a key the released app reads, which has room for one number and no word for its currency: the whole of it while every order of
     * the window is in one money, and the platform's own money alone while they are not. A sum of riyals and dinars is money in neither, and
     * null is not an answer here: that app formats `total_amount` without asking whether there is one.
     */
    private function oneNumberOf(array $figures, bool $currenciesDiffer): float|int
    {
        return $currenciesDiffer ? $this->reportMoney->platformsOwnPartOf(figures: $figures) : $figures[0]['amount'];
    }

    /**
     * The totals of the window beside the keys above, a row for each currency its orders were sold in, while totals are kept apart.
     *
     * An amount here is in the money its row names, cut as the panels print it: the app prints a figure that comes with its currency as it is
     * handed over and converts none, where the keys above stay in the unit the platform stores.
     */
    private function totalsKeptApart(Collection $orderTransactions, array $totalOrderAmount, array $totalTax): array
    {
        if (!$this->reportMoney->aFigurePerCurrency()) {
            return [];
        }

        return [
            'totals_by_currency' => array_map(static fn (array $orders, array $orderAmount, array $tax): array => [
                'currency_code' => orderCurrencyCode(order: $orders),
                'total_orders' => $orders['amount'],
                'total_order_amount' => orderAmount(order: $orderAmount, amount: $orderAmount['amount']),
                'total_tax' => orderAmount(order: $tax, amount: $tax['amount']),
            ], $this->reportMoney->totalOf(transactions: $orderTransactions, column: static fn (): int => 1), $totalOrderAmount, $totalTax),
            'totals_refused_because' => count($totalTax) > 1 ? SellerMarketTotals::CURRENCIES_DIFFER : null,
        ];
    }

    /** The same for one tax of the list: what it came to in each currency, beside the one number the released app reads. */
    private function totalAmountKeptApart(array $totalAmount): array
    {
        if (!$this->reportMoney->aFigurePerCurrency()) {
            return [];
        }

        return ['total_amount_by_currency' => array_map(static fn (array $figure): array => [
            'currency_code' => orderCurrencyCode(order: $figure),
            'total_amount' => orderAmount(order: $figure, amount: $figure['amount']),
        ], $totalAmount)];
    }

    /**
     * What the tax of one order comes to, as text, which is what the released app reads this key into.
     *
     * The figure of before is `sum('tax')` asked of a row, and that is a query over the whole table: the tax of every shop's orders in every
     * currency, on each row alike. An order that names its currency is answered its own tax. One that names none keeps the figure, and its
     * query, while totals are printed as they always were, so the answer of a platform of one currency does not move with this change.
     */
    private function totalVatAmountOf(OrderTransaction $orderTransaction, ?string $currencyCode): string|int|float
    {
        if ($currencyCode === null && !$this->reportMoney->aFigurePerCurrency()) {
            return $orderTransaction->sum('tax') ?? 0;
        }

        return (string) ($orderTransaction->orderTaxes->isEmpty()
            ? (float) $orderTransaction->order?->total_tax_amount
            : $orderTransaction->orderTaxes->sum('tax_amount'));
    }

    public function vendorTax(Request $request)
    {
        $dateRange = $this->getTaxReportDateRange(dates: $request['dates']);

        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();

        $shop = $this->shopRepo->getFirstWhere(params: ['id' => $request['shop_id']]);

        $orderTransactions = OrderTransaction::with(['orderTaxes.tax', 'order'])
            ->where(['status' => 'disburse'])
            ->whereHas('order', function ($query) {
                return $query->where(['order_status' => 'delivered', 'order_type' => 'default_type']);
            })
            ->when(isset($request['shop_id']) & $request['shop_id'] !== 'all', function ($query) use ($request) {
                return $query->where('shop_id', $request['shop_id']);
            })
            ->when(isset($request['search']) & !empty($request['search']), function ($query) use ($request) {
                return $query->whereHas('shop', function ($query) use ($request) {
                    return $query->where('name', 'like', "%{$request['search']}%");
                });
            })
            ->when(!empty($startDate) && !empty($endDate), function ($query) use ($startDate, $endDate) {
                return $query->whereBetween('updated_at', [$startDate, $endDate]);
            })
            ->latest('updated_at')->get();

        $totalOrders = count($orderTransactions);
        $totalOrderAmount = $this->reportMoney->totalOf(transactions: $orderTransactions, column: 'order_amount');
        $totalTax = $this->reportMoney->totalOf(transactions: $orderTransactions, column: 'tax');

        $page = request('page', 1);
        $perPage = 10;
        $orderTransactions = new LengthAwarePaginator(
            $orderTransactions->forPage($page, $perPage)->values(),
            $orderTransactions->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query()
            ]
        );

        return view('taxmodule::6valley.report.vendor-tax-report-details', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'shop' => $shop,
            'totalTax' => $totalTax,
            'totalOrders' => $totalOrders,
            'totalOrderAmount' => $totalOrderAmount,
            'orderTransactions' => $orderTransactions,
            'search' => $request->search ?? null,
            'taxLines' => $this->reportMoney->taxLinesOf(transactions: $orderTransactions),
            'reportMoney' => $this->reportMoney,
        ]);
    }

    public function vendorTaxExport(Request $request)
    {
        $dateRange = $request->dates ?? now()->subDays(6)->format('m/d/Y') . ' - ' . now()->format('m/d/Y');
        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();

        $shop_id = $request->id;
        $shop = is_numeric($shop_id) ? shop::select('id', 'name', 'phone')->findOrFail($shop_id) : null;


        $vendortaxData = $this->getVendortaxData($shop->id, $startDate, $endDate);
        $summary = $vendortaxData['summary'];
        $orders = $vendortaxData['orders'];

        $orders = $orders->cursor();

        $startDate = Carbon::parse($startDate)->format('d M, Y');
        $endDate = Carbon::parse($endDate)->format('d M, Y');

        $data = [
            'orders' => $orders,
            'search' => $request->search ?? null,
            'from' => $startDate,
            'to' => $endDate,
            'summary' => $summary
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new VendorTaxExport($data), $shop->name . 's TaxExport.xlsx');
        } else if ($request->export_type == 'csv') {
            return Excel::download(new VendorTaxExport($data), $shop->name . 's TaxExport.csv');
        }
    }

    private function getVendortaxData($shop_id, $startDate, $endDate)
    {
        $summary = DB::table('orders')
            ->where('shop_id', $shop_id)
            ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
            ->when($startDate && $endDate, fn($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->selectRaw('COUNT(*) as total_orders, SUM(order_amount) as total_order_amount, SUM(total_tax_amount) as total_tax')
            ->first();

        $orders = Order::with([
            'orderTaxes' => function (MorphMany $query) {
                $query->where('order_type', Order::class)
                    ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_on', 'tax_type');
            }
        ])
            ->where('shop_id', $shop_id)
            ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
            ->when($startDate && $endDate, fn($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->select(['id', 'order_amount', 'total_tax_amount', 'order_type', 'created_at'])
            ->latest('created_at');

        return ['summary' => $summary, 'orders' => $orders];
    }

}

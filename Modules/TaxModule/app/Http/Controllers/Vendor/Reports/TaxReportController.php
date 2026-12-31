<?php

namespace Modules\TaxModule\app\Http\Controllers\Vendor\Reports;

use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Models\OrderTransaction;
use App\Models\Shop;
use App\Services\Localization\AmountInWords;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TaxModule\app\Exports\VendorTaxExport;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Tax;
use Modules\TaxModule\app\Models\TaxAdditionalSetup;
use Modules\TaxModule\app\Services\SystemTaxSetupService;
use Modules\TaxModule\app\Services\TaxReportMoney;
use Modules\TaxModule\app\Services\TaxService;
use Modules\TaxModule\app\Traits\AdminTaxReportManagement;
use Modules\TaxModule\app\Traits\VatTaxConfiguration;
use Modules\TaxModule\app\Models\OrderTax;

class TaxReportController extends Controller
{
    use VatTaxConfiguration, AdminTaxReportManagement;

    private Tax $taxVat;
    private SystemTaxSetup $systemTaxVat;

    public function __construct(
        private readonly TaxService              $taxService,
        private readonly SystemTaxSetupService   $systemTaxSetupService,
        private readonly TaxAdditionalSetup      $taxAdditionalSetup,
        private readonly ShopRepositoryInterface $shopRepo,
        private readonly TaxReportMoney          $reportMoney
    )
    {
    }

    public function vendorTaxReportList(Request $request)
    {
        $dateRange = $this->getTaxReportDateRange(dates: $request['dates']);

        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();

        $seller = auth()->guard('seller')->user();

        $shop = $this->shopRepo->getFirstWhere(params: ['seller_id' => $seller['id']]);

        $orderTransactions = $this->settledSalesOf(shop: $shop, search: $request['search'], startDate: $startDate, endDate: $endDate)
            ->orderBy('created_at', 'desc')
            ->get();

        $typeWiseTaxesList = [];
        foreach ($orderTransactions->pluck('orderTaxes')->flatten()->groupBy('tax_on')->sortKeys() as $type => $orderTaxItem) {
            $typeName = $type == 'basic' ? 'Order Tax' : ucwords(str_replace('_', ' ', $type));

            foreach ($orderTaxItem->groupBy(fn (OrderTax $tax): string => $tax->tax_name . '|' . (float) $tax->tax_rate) as $orderTax) {
                $typeWiseTaxesList[$typeName][] = [
                    'name' => ucwords($orderTax->first()->tax_name),
                    'tax_rate' => $orderTax->first()->tax_rate,
                    'total_amount' => $this->reportMoney->totalOfTaxes(orderTaxes: $orderTax, transactions: $orderTransactions),
                ];
            }
        }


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

        return view('taxmodule::6valley.vendor.vendor-tax-report', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'shop' => $shop,
            'totalTax' => $totalTax,
            'totalOrders' => $totalOrders,
            'totalOrderAmount' => $totalOrderAmount,
            'orderTransactions' => $orderTransactions,
            'typeWiseTaxesList' => $typeWiseTaxesList,
            'search' => $request->search ?? null,
            'taxLines' => $this->reportMoney->taxLinesOf(transactions: $orderTransactions),
            'reportMoney' => $this->reportMoney,
        ]);
    }

    public function vendorTaxExport(Request $request)
    {
        $dateRange = $this->getTaxReportDateRange(dates: $request['dates']);

        list($startDate, $endDate) = explode(' - ', $dateRange);
        $startDate = Carbon::createFromFormat('m/d/Y', trim($startDate));
        $endDate = Carbon::createFromFormat('m/d/Y', trim($endDate));
        $startDate = $startDate->startOfDay();
        $endDate = $endDate->endOfDay();

        $seller = auth()->guard('seller')->user();
        $shop = $this->shopRepo->getFirstWhere(params: ['seller_id' => $seller['id']]);

        $orderTransactions = $this->settledSalesOf(shop: $shop, search: $request['search'], startDate: $startDate, endDate: $endDate)
            ->latest('updated_at')->get();

        $totalOrders = count($orderTransactions);
        $totalOrderAmount = $this->reportMoney->totalOf(transactions: $orderTransactions, column: 'order_amount');
        $totalTax = $this->reportMoney->totalOf(transactions: $orderTransactions, column: 'tax');

        $data = [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'shop' => $shop,
            'totalTax' => $totalTax,
            'totalOrders' => $totalOrders,
            'totalOrderAmount' => $totalOrderAmount,
            'orderTransactions' => $orderTransactions,
            'search' => $request->search ?? null,
            'taxLines' => app(AmountInWords::class)->asAFileKeepsThem(callback: fn (): array => $this->reportMoney->taxLinesOf(transactions: $orderTransactions)),
            'reportMoney' => $this->reportMoney,
        ];

        if (in_array($request->export_type, ['excel', 'csv'], true)) {
            $export = new VendorTaxExport($data, isCsv: $request->export_type === 'csv');

            return Excel::download($export, $export->fileName());
        }
    }

    /** The sales of the shop that were paid out in the period, narrowed to the order number or the name of a tax: the screen's rows and the sheet's. */
    private function settledSalesOf(?Shop $shop, ?string $search, Carbon $startDate, Carbon $endDate): Builder
    {
        return OrderTransaction::with(['seller', 'shop.seller', 'orderTaxes.tax', 'order'])
            ->where(['status' => 'disburse'])
            ->whereHas('order', function ($query) {
                return $query->where(['order_status' => 'delivered', 'order_type' => 'default_type']);
            })
            // A vendor who has no shop has sold nothing, and is shown nothing.
            ->when($shop, fn ($query) => $query->where('shop_id', $shop['id']), fn ($query) => $query->whereRaw('1 = 0'))
            ->when(!empty($search), function ($query) use ($search) {
                return $query->where(function ($query) use ($search) {
                    return $query->whereHas('order', function ($query) use ($search) {
                        return $query->where('id', 'like', "%{$search}%");
                    })->orWhereHas('orderTaxes', function ($query) use ($search) {
                        return $query->where('tax_name', 'like', "%{$search}%");
                    });
                });
            })
            ->whereBetween('updated_at', [$startDate, $endDate]);
    }
}

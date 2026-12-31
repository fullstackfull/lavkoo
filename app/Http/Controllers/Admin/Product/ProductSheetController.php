<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeProductsToStaffCountries;
use App\Models\ProductWork;
use App\Services\Catalog\ProductsAsked;
use App\Services\Catalog\Sheets\FullSheet;
use App\Services\Staff\StaffCountryScope;
use App\Traits\CarriesASheetOfProducts;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The shop's own products as a sheet that can be brought back, and what a sheet that was brought back does. */
class ProductSheetController extends Controller
{
    use CarriesASheetOfProducts;

    public function __construct()
    {
        $this->middleware(ScopeProductsToStaffCountries::class);
    }

    public function export(Request $request, ProductsAsked $asked, FullSheet $sheet): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        $sheet->writeProducts(path: $path, ids: $asked->ofTheShop(request: $request));

        return response()->download($path, 'products.xlsx')->deleteFileAfterSend();
    }

    protected function panel(): string
    {
        return 'admin';
    }

    /** An employee who sees some countries only sees their own sheets: those of the others may reach beyond. */
    protected function isTheirs(ProductWork $work): bool
    {
        return $work->seller_id === null && ($work->admin_id === auth('admin')->id() || !app(StaffCountryScope::class)->restricts());
    }
}

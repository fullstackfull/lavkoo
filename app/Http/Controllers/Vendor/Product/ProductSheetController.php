<?php

namespace App\Http\Controllers\Vendor\Product;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductWork;
use App\Services\Catalog\Sheets\FullSheet;
use App\Traits\CarriesASheetOfProducts;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** A seller's products as a sheet that can be brought back, and what a sheet that was brought back does. */
class ProductSheetController extends Controller
{
    use CarriesASheetOfProducts;

    public function export(FullSheet $sheet): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        $sheet->writeProducts(path: $path, ids: Product::where(['added_by' => 'seller', 'user_id' => auth('seller')->id()])->orderBy('id')->pluck('id')->all());

        return response()->download($path, 'products.xlsx')->deleteFileAfterSend();
    }

    protected function panel(): string
    {
        return 'vendor';
    }

    protected function isTheirs(ProductWork $work): bool
    {
        return $work->seller_id !== null && $work->seller_id === (int) auth('seller')->id();
    }
}

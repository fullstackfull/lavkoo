<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class ProductStockReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.product-stock-report', ['data' => $this->data]);
    }
}

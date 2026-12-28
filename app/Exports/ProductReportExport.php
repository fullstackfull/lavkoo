<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class ProductReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.product-report-export', ['data' => $this->data]);
    }
}

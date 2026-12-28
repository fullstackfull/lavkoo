<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class VendorEarningReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.vendor-earning-report', ['data' => $this->data]);
    }
}

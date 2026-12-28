<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class VendorReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.vendor-report', ['data' => $this->data]);
    }
}

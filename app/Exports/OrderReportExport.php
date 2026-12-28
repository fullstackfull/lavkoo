<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class OrderReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.order-report-export', ['data' => $this->data]);
    }
}

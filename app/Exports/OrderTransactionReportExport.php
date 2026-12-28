<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class OrderTransactionReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.order-transaction-report-export', ['data' => $this->data]);
    }
}

<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class ExpenseTransactionReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.expense-transaction-report-export', ['data' => $this->data]);
    }
}

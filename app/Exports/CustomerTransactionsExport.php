<?php

namespace App\Exports;

use App\Services\Customer\CustomerSheetTotals;
use Illuminate\Contracts\View\View;

class CustomerTransactionsExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.customer-transactions', [
            'data' => $this->data,
            'totals' => app(CustomerSheetTotals::class)->of(sheet: $this->data),
        ]);
    }
}

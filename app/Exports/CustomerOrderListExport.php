<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class CustomerOrderListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.customer-order-list', ['data' => $this->data]);
    }
}

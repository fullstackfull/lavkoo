<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class VendorOrderListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.vendor-order-list', ['data' => $this->data]);
    }
}

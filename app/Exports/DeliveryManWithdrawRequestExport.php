<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class DeliveryManWithdrawRequestExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.delivery-man-withdraw-request', ['data' => $this->data]);
    }
}

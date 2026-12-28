<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class VendorWithdrawRequest extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.vendor-withdraw-request', ['data' => $this->data]);
    }
}

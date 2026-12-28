<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class RefundRequestExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.refund-request-list', ['data' => $this->data]);
    }
}

<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class OrderExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.order-export', ['data' => $this->data]);
    }
}

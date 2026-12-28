<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class DeliveryManOrderHistory extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.delivery-man-order-history', ['data' => $this->data]);
    }
}

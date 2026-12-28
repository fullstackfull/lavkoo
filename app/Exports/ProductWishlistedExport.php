<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class ProductWishlistedExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.product-wishlisted-report', ['data' => $this->data]);
    }
}

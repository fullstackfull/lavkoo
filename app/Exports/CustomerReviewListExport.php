<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class CustomerReviewListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.customer-review-list', ['data' => $this->data]);
    }
}

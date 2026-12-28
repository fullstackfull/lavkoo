<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class CustomerListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.customer-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['customers']->values()->map(static fn (object $customer): SheetPicture => new SheetPicture(
            name: $customer->f_name,
            stored: $customer->image_full_url,
            folder: 'profile',
            otherwise: 'assets/back-end/img/total-customer.png',
        ))->all();
    }
}

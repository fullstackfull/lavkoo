<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class VendorListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.vendor-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['vendors']->values()->map(static fn (object $vendor): SheetPicture => new SheetPicture(
            name: $vendor->f_name,
            stored: $vendor->shop?->image_full_url,
            folder: 'shop',
            otherwise: 'assets/back-end/img/seller_sale.png',
        ))->all();
    }
}

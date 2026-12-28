<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class DeliveryManListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.delivery-man-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['delivery_men']->values()->map(static fn (object $rider): SheetPicture => new SheetPicture(
            name: $rider->f_name,
            stored: $rider->image_full_url,
            folder: 'delivery-man',
            otherwise: 'assets/back-end/img/deliveryman.png',
        ))->all();
    }
}

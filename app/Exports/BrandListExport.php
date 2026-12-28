<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class BrandListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.brand-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['brands']->values()->map(static fn (object $brand): SheetPicture => new SheetPicture(
            name: $brand->name,
            stored: $brand->image_full_url,
            folder: 'brand',
            otherwise: 'assets/back-end/img/brand.png',
        ))->all();
    }
}

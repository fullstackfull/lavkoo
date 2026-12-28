<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class RestockProductListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.restock-product-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['products']->values()->map(static fn (object $request): SheetPicture => new SheetPicture(
            name: $request->product?->name,
            stored: $request->product?->thumbnail_full_url,
            folder: 'product/thumbnail',
            otherwise: 'assets/back-end/img/products.png',
        ))->all();
    }
}

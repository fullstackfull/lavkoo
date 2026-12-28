<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class ProductListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.product-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['products']->values()->map(static fn (object $product): SheetPicture => new SheetPicture(
            name: $product->name,
            stored: $product->thumbnail_full_url,
            folder: 'product/thumbnail',
            otherwise: 'assets/back-end/img/products.png',
        ))->all();
    }
}

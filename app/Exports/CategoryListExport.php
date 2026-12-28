<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class CategoryListExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.category-list', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        if ($this->data['title'] !== 'category') {
            return [];
        }

        return $this->data['categories']->values()->map(static fn (object $category): SheetPicture => new SheetPicture(
            name: $category->name,
            stored: $category->icon_full_url,
            folder: 'category',
            otherwise: 'assets/back-end/img/placeholder/category.png',
        ))->all();
    }
}

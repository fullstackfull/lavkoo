<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

/** A list of the Seller Center as a sheet: what it is, what it was asked for, and one row for each line of the screen. */
final class SellerCenterSheet extends HouseSheet
{
    /**
     * @param array<string, ?string> $facts
     * @param list<string> $headings
     * @param iterable<int, list<string|int|float|null>> $rows
     */
    public function __construct(string $title, array $facts, array $headings, iterable $rows)
    {
        parent::__construct(['title' => $title, 'facts' => $facts, 'headings' => $headings, 'rows' => $rows]);
    }

    public function view(): View
    {
        return view('file-exports.seller-center-list', ['data' => $this->data]);
    }
}

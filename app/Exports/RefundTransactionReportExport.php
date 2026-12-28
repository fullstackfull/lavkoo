<?php

namespace App\Exports;

use App\Services\Documents\SheetPicture;
use Illuminate\Contracts\View\View;

class RefundTransactionReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.refund-transaction-report', ['data' => $this->data]);
    }

    /** @return list<SheetPicture> */
    protected function pictures(): array
    {
        return $this->data['transactions']->values()->map(static fn (object $transaction): SheetPicture => new SheetPicture(
            name: $transaction->orderDetails?->product?->name,
            stored: $transaction->orderDetails?->product?->thumbnail_full_url,
            folder: 'product/thumbnail',
            otherwise: 'assets/back-end/img/products.png',
        ))->all();
    }
}

<?php

namespace Modules\TaxModule\app\Exports;

use App\Exports\HouseSheet;
use Illuminate\Contracts\View\View;

class VendorTaxExport extends HouseSheet
{
    public function view(): View
    {
        return view('taxmodule::6valley.file-exports.vendor-single-tax-report', ['data' => $this->data]);
    }

    /** By the number of the shop, as its name may be written in letters a file cannot carry; without a shop the file is that of all of them. */
    public function fileName(): string
    {
        $shop = $this->data['shop']['id'] ?? 'all';

        return "Vendor-Tax-Report-{$shop}-{$this->data['startDate']->toDateString()}-to-{$this->data['endDate']->toDateString()}" . ($this->isCsv ? '.csv' : '.xlsx');
    }
}

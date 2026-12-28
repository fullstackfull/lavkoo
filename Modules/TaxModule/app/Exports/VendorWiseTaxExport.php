<?php

namespace Modules\TaxModule\app\Exports;

use App\Exports\HouseSheet;
use Illuminate\Contracts\View\View;

class VendorWiseTaxExport extends HouseSheet
{
    public function view(): View
    {
        return view('taxmodule::6valley.file-exports.vendor-wise-tax-report', ['data' => $this->data]);
    }
}

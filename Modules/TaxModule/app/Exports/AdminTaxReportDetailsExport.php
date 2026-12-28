<?php

namespace Modules\TaxModule\app\Exports;

use App\Exports\HouseSheet;
use Illuminate\Contracts\View\View;

class AdminTaxReportDetailsExport extends HouseSheet
{
    public function view(): View
    {
        return view('taxmodule::6valley.file-exports.admin_tax_report_details', ['data' => $this->data]);
    }
}

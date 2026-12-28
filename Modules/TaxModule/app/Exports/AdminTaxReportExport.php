<?php

namespace Modules\TaxModule\app\Exports;

use App\Exports\HouseSheet;
use Illuminate\Contracts\View\View;
use Modules\TaxModule\app\Traits\VatTaxConfiguration;

class AdminTaxReportExport extends HouseSheet
{
    use VatTaxConfiguration;

    public function view(): View
    {
        return view($this->getProjectWiseViewPath('admin_tax_report'), ['data' => $this->data]);
    }
}

<?php

namespace Modules\TaxModule\app\Exports;

use App\Exports\HouseSheet;
use Illuminate\Contracts\View\View;
use Modules\TaxModule\app\Traits\VatTaxConfiguration;

class TaxVatExport extends HouseSheet
{
    use VatTaxConfiguration;

    public function view(): View
    {
        return view($this->getProjectWiseViewPath('tax_list_export'), ['data' => $this->data]);
    }
}

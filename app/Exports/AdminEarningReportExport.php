<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class AdminEarningReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.admin-earning-report', ['data' => $this->data]);
    }
}

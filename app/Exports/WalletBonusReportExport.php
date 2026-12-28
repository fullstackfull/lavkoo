<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;

class WalletBonusReportExport extends HouseSheet
{
    public function view(): View
    {
        return view('file-exports.wallet-bonus-report', $this->data);
    }
}

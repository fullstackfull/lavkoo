<?php

namespace App\Http\Controllers\Admin\Wholesale;

use App\Services\Reports\MoneyOnThePage;
use App\Services\Reports\ReportWindow;
use App\Services\Wholesale\WholesaleReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** What each group bought, and what the same goods would have come to at the prices of everybody. */
class WholesaleReportController extends WholesalePages
{
    public function index(Request $request, WholesaleReport $report): View
    {
        $type = $request->has('date_type') ? ReportWindow::typeAsked(request: $request) : ReportWindow::THIS_MONTH;
        $sold = $report->of(window: ReportWindow::make(type: $type, from: requestString('from'), to: requestString('to')));

        return $this->page(name: 'report', with: ['sold' => $sold, 'money' => MoneyOnThePage::of(blocks: $sold), 'type' => $type]);
    }
}

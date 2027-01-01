<?php

namespace App\Http\Controllers\Admin\Payments\Settlements;

use App\Http\Controllers\Controller;
use App\Services\Payments\Settlements\Panel\ChoicesOfSettlements;
use App\Services\Payments\Settlements\Panel\ReportOfSettlements;
use App\Services\Payments\Settlements\Panel\SettlementQuestion;
use App\Services\Payments\Settlements\Panel\SettlementsInSight;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** What came of the payments, parted by what somebody chose, and the way from each line down to its payments. */
final class SettlementReportController extends Controller
{
    public function __invoke(Request $request, SettlementsInSight $sight, ReportOfSettlements $report, ChoicesOfSettlements $choices): View
    {
        abort_unless($sight->isOpen(), 404);
        $asked = SettlementQuestion::of($request);
        $by = in_array($request->query('by'), ReportOfSettlements::BY, true) ? $request->query('by') : 'market';

        return view('admin-views.payment-settlements.report', [
            'asked' => $asked,
            'by' => $by,
            'lines' => $report->of(asked: $asked, by: $by),
            'choices' => $choices,
            'markets' => $sight->names(),
        ]);
    }
}

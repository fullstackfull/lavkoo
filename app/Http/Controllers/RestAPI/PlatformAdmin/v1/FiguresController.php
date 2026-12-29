<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformAdminSettings;
use App\Services\PlatformAdmin\PlatformFiguresService;
use App\Services\PlatformAdmin\PlatformPeriod;
use App\Services\Reports\ReportWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FiguresController extends Controller
{
    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformFiguresService $figures,
        private readonly PlatformAdminSettings $settings,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The orders and the sales of a period in each market, as lines beside the period before it',
        description: 'For all markets or one (`market`), over `today`, `this_week`, `this_month` (when none is named), `this_year`, `everything` or `custom_date` with `from` and `to`, and never over more days than the overview reads. An order and a sale are in a market by the rules of the overview, whose totals of the same window these are. Money stands apart for each company and each currency. A place of a line that has not come yet is null.',
        idempotent: true,
    )]
    public function __invoke(Request $request): JsonResponse
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));
        $asked = PlatformPeriod::resolve(
            type: $request->filled('period') ? PlatformAdminBody::oneOf(request: $request, field: 'period', allowed: DashboardPeriod::TYPES) : ReportWindow::THIS_MONTH,
            from: $request->query('from'),
            to: $request->query('to'),
            defaultDays: $this->settings->windowDaysDefault(),
            maxDays: $this->settings->windowDaysMax(),
        );

        return PlatformAdminResponses::data(data: $this->figures->build(selection: $selection, asked: $asked));
    }
}

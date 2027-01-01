<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Centre\PageOfTheReport;
use App\Services\Fulfillment\Report\KindOfService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What each company cost, delivered, lost and still owes. It changes no rule and prefers nobody. */
class ReportController extends Controller
{
    public function __construct()
    {
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function show(Request $request, PageOfTheReport $page, LogisticsRights $rights): View
    {
        $markets = $page->markets();
        abort_if($markets === [], 403);
        $asked = $request->validate([
            'market' => ['nullable', Rule::in($markets)],
            'kind' => ['nullable', Rule::enum(KindOfService::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $until = CarbonImmutable::parse($asked['until'] ?? 'today');

        return view('admin-views.fulfillment.who-ships.report', ['mayReadCosts' => $rights->mayReadCosts()] + $page->of(
            market: $asked['market'] ?? $markets[0],
            kind: KindOfService::from($asked['kind'] ?? KindOfService::Inside->value),
            from: isset($asked['from']) ? CarbonImmutable::parse($asked['from']) : $until->subDays(PageOfTheReport::DAYS - 1),
            until: $until,
        ));
    }
}

<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Services\Marketplace\ReconciliationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Financial reconciliation report (Phase 3, Stage E). Runs the read-only integrity checks over the
 * Stage B financial core and renders the result — green when everything reconciles, with a
 * drill-down of any discrepancy when it does not.
 */
class ReconciliationController extends BaseController
{
    public function __construct(private readonly ReconciliationService $reconciliation)
    {
        // The books of every seller in every market, checked together (GCC-14c, slice 5): they cannot be split by country, so an employee who
        // works with some countries is answered like for a page that does not exist. Inert while the switch is off.
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $results = $this->reconciliation->run();

        return view('admin-views.marketplace.reconciliation', [
            'results' => $results,
            'clean' => $this->reconciliation->isClean($results),
        ]);
    }
}

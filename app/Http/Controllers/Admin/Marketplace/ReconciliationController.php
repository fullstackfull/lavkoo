<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\BaseController;
use App\Models\PaymentFollowUp;
use App\Services\Marketplace\PairsOfTheBooks;
use App\Services\Marketplace\ReconciliationService;
use App\Services\Payments\ChecksOfTheMoney;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\PaymentCases;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Financial reconciliation report (Phase 3, Stage E). Runs the read-only integrity checks over the
 * Stage B financial core and renders the result — green when everything reconciles, with a
 * drill-down of any discrepancy when it does not. Under it stand the payments that wait for a person, the last run of each
 * check of the money, and the statement of a gateway beside what the shop recorded.
 */
class ReconciliationController extends BaseController
{
    private const CASES_ON_A_PAGE = 20;

    public function __construct(
        private readonly ReconciliationService $reconciliation,
        private readonly PaymentCases $cases,
        private readonly FollowsUpPayments $followUp,
    ) {
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $results = $this->reconciliation->run();
        $admin = auth('admin')->user();
        $cases = $this->cases->areKept() ? $this->cases->waiting(admin: $admin, perPage: self::CASES_ON_A_PAGE)->withPath(route('admin.marketplace.reconciliation')) : null;

        return view('admin-views.marketplace.reconciliation', [
            'results' => $results,
            'pairs' => PairsOfTheBooks::of(checks: $results),
            'clean' => $this->reconciliation->isClean($results),
            'cases' => $cases,
            'ordersOfCases' => $this->cases->ordersOf(cases: $cases?->items() ?? []),
            'basketsOfToday' => $this->cases->basketsOfToday(cases: $cases?->items() ?? []),
            'mayBeTriedAgain' => collect($cases?->items() ?? [])->filter(fn (PaymentFollowUp $case): bool => $this->cases->mayBeTriedAgain(case: $case))->pluck('id')->all(),
            'checks' => ChecksOfTheMoney::lastRuns(),
            'followsUp' => $this->followUp->isOn(),
            'seesEveryCountry' => $this->cases->seesEveryCountry(admin: $admin),
            'gateways' => $this->cases->gateways(),
            'statement' => null,
        ]);
    }
}

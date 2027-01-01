<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Http\Controllers\Controller;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\ClosedMonths;
use App\Services\Odoo\Matching\ClosingDesk;
use App\Services\Odoo\Matching\MatchingFile;
use App\Services\Odoo\Matching\Proposals;
use App\Services\Odoo\Matching\Trail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The months of the shop's report: frozen, approved by a second person, and taken away as they were frozen. None of it closes a book in Odoo. */
class MatchingClosingController extends Controller
{
    use ReadsOneCompany;

    public function index(Request $request, ClosedMonths $closed): View
    {
        $scope = $this->asked($request);

        return view('admin-views.odoo.matching.months', $this->shared($scope) + ($scope === null ? [] : ['months' => $closed->lastOf($scope), 'before' => $this->scopes->today($scope)->startOfMonth()->subMonth()]));
    }

    public function freeze(Request $request, int $scope, ClosingDesk $desk): RedirectResponse
    {
        $scope = $this->scope($scope);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        return $this->carryOut(fn (): RedirectResponse => redirect()->route('admin.accounting.odoo.matching.months.show', $desk->freeze($scope, $month, $this->by())->id), translate('the_month_was_compared_and_frozen'));
    }

    public function show(int $closing, ClosedMonths $closed, Trail $trail): View
    {
        [$closing, $scope] = $this->find($closing);

        return view('admin-views.odoo.matching.month', $this->shared($scope) + [
            'closing' => $closing, 'isUntouched' => $closed->isUntouched($closing), 'steps' => $trail->of(Trail::CLOSING, $closing->id), 'late' => $closed->cameLate($closing),
            'proposal' => MatchingProposal::query()->where('odoo_scope_id', $scope->id)->where('kind', 'closing')->where('asked->closing', $closing->id)->latest('id')->first(),
        ]);
    }

    public function ask(Request $request, int $closing, Proposals $proposals): RedirectResponse
    {
        [$closing, $scope] = $this->find($closing);
        $why = $request->validate(['why' => ['required', 'string', 'min:5', 'max:1000']])['why'];

        return $this->carryOut(fn (): MatchingProposal => $proposals->closing($scope, $closing, $why, $this->by()), translate('a_second_person_is_asked_now'));
    }

    public function file(int $closing, MatchingFile $file): StreamedResponse
    {
        [$closing, $scope] = $this->find($closing);

        return $file->ofClosing($scope, $closing);
    }

    /** @return array{0: MatchingClosing, 1: OdooScope} */
    private function find(int $closing): array
    {
        $found = MatchingClosing::query()->findOrFail($closing);

        return [$found, $this->scope((int) $found->odoo_scope_id)];
    }
}

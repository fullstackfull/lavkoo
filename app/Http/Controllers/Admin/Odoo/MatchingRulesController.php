<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Enums\Odoo\Matching\ProposalState;
use App\Http\Controllers\Controller;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Services\Odoo\Matching\MatchingScopes;
use App\Services\Odoo\Matching\Proposals;
use App\Services\Odoo\Matching\RoundingLimits;
use App\Services\Odoo\Matching\Trail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the matching centre may do for a company, how much is rounding, and what waits for a second person. */
class MatchingRulesController extends Controller
{
    use ReadsOneCompany;

    public function index(Request $request, RoundingLimits $limits, Trail $trail): View
    {
        $scope = $this->asked($request);

        return view('admin-views.odoo.matching.rules', $this->shared($scope) + ($scope === null ? [] : [
            'switches' => $this->scopes->switchesOf($scope), 'limits' => $limits->inForce($scope), 'kinds' => $this->kinds(), 'currency' => $this->scopes->currencyOf($scope),
            'waiting' => MatchingProposal::query()->where(['odoo_scope_id' => $scope->id, 'state' => ProposalState::Asked])->with('case')->latest('id')->limit(50)->get(), 'steps' => $trail->of(Trail::SCOPE, $scope->id),
        ]));
    }

    public function switches(Request $request, int $scope): RedirectResponse
    {
        $scope = $this->scope($scope);
        $switches = collect(MatchingScopes::SWITCHES)->mapWithKeys(static fn (string $switch): array => [$switch => $request->boolean($switch)])->all();

        return $this->carryOut(fn () => $this->scopes->set($scope, $switches, $this->by()), translate('it_is_written_down'));
    }

    public function limit(Request $request, int $scope, Proposals $proposals): RedirectResponse
    {
        $scope = $this->scope($scope);
        $asked = $request->validate([
            'kind' => ['required', Rule::in($this->kinds())], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'amount' => ['required', 'regex:/^\d{1,6}(\.\d{1,6})?$/'], 'why' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        return $this->carryOut(fn (): MatchingProposal => $proposals->limit($scope, $asked['kind'], $asked['currency'], $asked['amount'], $asked['why'], $this->by()), translate('a_second_person_is_asked_now'));
    }

    public function answer(Request $request, int $proposal, Proposals $proposals): RedirectResponse
    {
        $proposal = MatchingProposal::query()->findOrFail($proposal);
        $this->scope((int) $proposal->odoo_scope_id);
        $asked = $request->validate(['agrees' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500']]);

        return $this->carryOut(fn () => $proposals->answer($proposal, $request->boolean('agrees'), auth('admin')->user(), $asked['note'] ?? null), translate('the_answer_is_written_down'));
    }

    /** @return list<string> */
    private function kinds(): array
    {
        return collect($this->scopes->sources())->map(static fn ($source): string => $source->kind())->unique()->values()->all();
    }
}

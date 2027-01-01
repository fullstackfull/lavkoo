<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\Matching\ProposalKind;
use App\Http\Controllers\Controller;
use App\Models\Odoo\Matching\MatchingCase;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\CaseBook;
use App\Services\Odoo\Matching\MatchingRuns;
use App\Services\Odoo\Matching\Proposals;
use App\Services\Odoo\Matching\RecordPapers;
use App\Services\Odoo\Matching\Trail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One event: its records on every side, the difference, who looks after it, and what two people decide about it. */
class MatchingEventController extends Controller
{
    use ReadsOneCompany;

    public function show(int $event, CaseBook $cases, RecordPapers $papers, Trail $trail): View
    {
        [$item, $scope] = $this->find($event);
        $case = $item->case;

        return view('admin-views.odoo.matching.event', $this->shared($scope) + [
            'item' => $item, 'case' => $case, 'isOpen' => $case !== null && in_array($case->state->value, CaseState::unanswered(), true), 'proposals' => $case?->proposals ?? collect(),
            'steps' => $case === null ? collect() : $trail->of(Trail::CASE, $case->id), 'people' => $case === null ? collect() : $cases->people(),
            'records' => array_map(static fn (array $record): array => $record + ['here' => $papers->pageHere($record), 'there' => $papers->pageInOdoo($scope, $record)], $item->evidence),
            'today' => $this->scopes->today($scope),
        ]);
    }

    public function again(int $event, MatchingRuns $runs): RedirectResponse
    {
        [$item, $scope] = $this->find($event);

        return $this->carryOut(static fn (): int => $runs->readAgain($scope, $item), translate('the_records_were_compared_again'));
    }

    public function describe(Request $request, int $event, CaseBook $cases): RedirectResponse
    {
        $case = $this->caseOf($event);
        $said = $request->validate([
            'assigned_to' => ['nullable', 'integer'], 'reason' => ['nullable', Rule::in(CaseBook::REASONS)], 'due_on' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:1000'],
        ]) + ['assigned_to' => null, 'reason' => null, 'due_on' => null, 'note' => null];

        return $this->carryOut(fn () => $cases->describe($case, $said, $this->by()), translate('it_is_written_down'));
    }

    /** That it may stay as it is, or that the document is corrected. Both wait for a second person. */
    public function ask(Request $request, int $event, Proposals $proposals): RedirectResponse
    {
        $case = $this->caseOf($event);
        $asked = $request->validate(['what' => ['required', Rule::in([ProposalKind::Accept->value, ProposalKind::Correction->value])], 'why' => ['required', 'string', 'min:5', 'max:1000']]);
        [, $scope] = $this->find($event);

        return $this->carryOut(fn (): MatchingProposal => $asked['what'] === ProposalKind::Accept->value
            ? $proposals->accept($scope, $case, $asked['why'], $this->by())
            : $proposals->correct($scope, $case, $asked['why'], $this->by()), translate('a_second_person_is_asked_now'));
    }

    public function tie(Request $request, int $event, Proposals $proposals): RedirectResponse
    {
        [$item, $scope] = $this->find($event);
        $asked = $request->validate(['record' => ['required', 'integer', 'min:0'], 'to' => ['required', 'string', 'max:160'], 'amount' => ['required', 'regex:/^-?\d{1,14}(\.\d{1,6})?$/'], 'why' => ['required', 'string', 'min:5', 'max:1000']]);

        return $this->carryOut(fn (): MatchingProposal => $proposals->tie($scope, $item, (int) $asked['record'], $asked['to'], $asked['amount'], $asked['why'], $this->by()), translate('a_second_person_is_asked_now'));
    }

    /** @return array{0: MatchingItem, 1: OdooScope} */
    private function find(int $event): array
    {
        $item = MatchingItem::query()->with('case.person')->findOrFail($event);

        return [$item, $this->scope((int) $item->odoo_scope_id)];
    }

    private function caseOf(int $event): MatchingCase
    {
        return $this->find($event)[0]->case ?? abort(404);
    }
}

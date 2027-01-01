<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Http\Controllers\Controller;
use App\Models\Odoo\Matching\MatchingRun;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Matching\MatchingBoard;
use App\Services\Odoo\Matching\MatchingFile;
use App\Services\Odoo\Matching\MatchingRuns;
use App\Services\Odoo\Matching\WritesInDoubt;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The matching centre: what was compared, what does not agree, and from a record to what speaks of it. */
class MatchingController extends Controller
{
    use ReadsOneCompany;

    public function index(Request $request, MatchingBoard $board, WritesInDoubt $inDoubt): View
    {
        $asked = $request->validate([
            'scope' => ['nullable', 'integer'], 'shown' => ['nullable', Rule::in(MatchingBoard::SHOWN)], 'kind' => ['nullable', 'string', 'max:40'],
            'order' => ['nullable', Rule::in(MatchingBoard::ORDERS)], 'mine' => ['nullable', 'boolean'],
        ]);
        $scope = $this->asked($request);
        $asked = [
            'shown' => $asked['shown'] ?? MatchingBoard::OPEN, 'kind' => $asked['kind'] ?? null, 'order' => $asked['order'] ?? 'weight', 'person' => $request->boolean('mine') ? $this->by() : null,
        ];

        return view('admin-views.odoo.matching.index', $this->shared($scope) + ['asked' => $asked] + ($scope === null ? [] : [
            'run' => $board->lastRun($scope), 'items' => $board->page($scope, $asked), 'counts' => $board->counts($scope), 'sums' => $board->sums($scope), 'kinds' => $board->kinds($scope),
            'today' => $this->scopes->today($scope), 'inDoubt' => $inDoubt->countOf($scope),
        ]));
    }

    public function compare(Request $request, int $scope, MatchingRuns $runs): RedirectResponse
    {
        $asked = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $scope = $this->scope($scope);

        return $this->carryOut(
            fn (): MatchingRun => $runs->run(scope: $scope, purpose: MatchingRun::BY_HAND, period: new MatchingPeriod(from: $asked['from'], until: $asked['until'], timezone: $this->scopes->timezoneOf($scope)), askedBy: $this->by()),
            translate('the_records_were_compared_again'),
        );
    }

    /** One day, or any days up to a year. */
    public function file(Request $request, MatchingFile $file): StreamedResponse
    {
        $asked = $request->validate(['scope' => ['required', 'integer'], 'from' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $scope = $this->scope((int) $asked['scope']);

        return $file->ofPeriod($scope, new MatchingPeriod(from: $asked['from'], until: $asked['until'], timezone: $this->scopes->timezoneOf($scope)));
    }

    /** The way back: from a document of Odoo, or a record here, to every event that speaks of it. */
    public function record(Request $request, MatchingBoard $board): View
    {
        $asked = $request->validate(['type' => ['nullable', 'string', 'max:80'], 'number' => ['nullable', 'string', 'max:80']]);
        $isAsked = ($asked['type'] ?? '') !== '' && ($asked['number'] ?? '') !== '';

        return view('admin-views.odoo.matching.record', $this->shared($this->asked($request)) + [
            'asked' => $asked, 'items' => $isAsked ? $board->speakingOf($asked['type'], $asked['number'], array_keys($this->scopes->visible())) : null, 'types' => $board->types(array_keys($this->scopes->visible())),
        ]);
    }
}

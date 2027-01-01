<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Odoo\TradeQuestion;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Trade\Questions\AnswerRefused;
use App\Services\Odoo\Trade\Questions\AnswersTradeQuestions;
use App\Services\Odoo\Trade\Questions\TradeBoard;
use App\Services\Odoo\Trade\Questions\TradeWords;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the trade with Odoo leaves to a person: which article is which, which of two values stands, and what is to be put right. */
class OdooTradeController extends Controller
{
    private const KINDS = [TradeQuestion::KIND_TIE, TradeQuestion::KIND_CONFLICT, TradeQuestion::KIND_REFUSED];

    /** A variant that is none of ours, as the form sends it. */
    private const NONE = '-';

    /** The product itself, which has no word of its own. */
    private const ITSELF = '=';

    public function __construct(private readonly TradeBoard $board, private readonly AnswersTradeQuestions $answers)
    {
    }

    public function index(Request $request): View
    {
        $scopes = $this->board->scopes();
        if ($scopes === []) {
            return view('admin-views.accounting.odoo.trade.not-open');
        }
        $scope = $this->scope($request);
        $kind = in_array($request->query('kind'), self::KINDS, true) ? $request->query('kind') : '';
        $questions = $this->board->waiting(scope: $scope, kind: $kind);

        return view('admin-views.accounting.odoo.trade.index', [
            'scopes' => $scopes, 'scope' => $scope, 'kind' => $kind, 'questions' => $questions, 'counts' => $this->board->counts($scope),
            'categories' => $this->board->namesOfCategories(scope: $scope, questions: $questions), 'sure' => $this->answers->sure($scope)->orderBy('id')->limit(25)->pluck('id'),
        ]);
    }

    public function units(Request $request): View
    {
        $scopes = $this->board->scopes();
        if ($scopes === []) {
            return view('admin-views.accounting.odoo.trade.not-open');
        }
        $scope = $this->scope($request);

        return view('admin-views.accounting.odoo.trade.units', ['scopes' => $scopes, 'scope' => $scope, 'ours' => $this->board->unitsOfTheShop($scope), 'theirs' => $this->board->unitsOfOdoo($scope)]);
    }

    public function readUnits(Request $request): RedirectResponse
    {
        return $this->doing(fn () => $this->board->readTheUnits($this->scope($request)), said: translate('odoo_trade_units_read'));
    }

    public function tieUnit(Request $request): RedirectResponse
    {
        $said = $request->validate(['unit' => ['required', Rule::in(units())], 'remote' => ['required', 'integer', 'min:1']]);

        return $this->doing(fn () => $this->answers->tieUnit(scope: $this->scope($request), unit: $said['unit'], remoteId: (int) $said['remote'], adminId: $this->admin($request)));
    }

    public function decide(Request $request, int $question): RedirectResponse
    {
        $said = $request->validate(['seen' => ['required', 'string', 'size:40'], 'answer' => ['required', Rule::in([AnswersTradeQuestions::APART, AnswersTradeQuestions::CREATE])]]);

        return $this->doing(fn () => $this->answers->decide(scope: $this->scope($request), question: $this->question($request, $question), seen: $said['seen'], answer: $said['answer'], adminId: $this->admin($request)));
    }

    public function choose(Request $request, int $question): RedirectResponse
    {
        $said = $request->validate(['seen' => ['required', 'string', 'size:40'], 'sides' => ['required', 'array'], 'sides.*' => [Rule::in(['shop', 'odoo'])]]);

        return $this->doing(fn () => $this->answers->choose(scope: $this->scope($request), question: $this->question($request, $question), seen: $said['seen'], sides: $said['sides'], adminId: $this->admin($request)));
    }

    public function tie(Request $request, int $question): RedirectResponse
    {
        $said = $request->validate([
            'seen' => ['required', 'string', 'size:40'], 'target' => ['nullable', 'required_without:number', 'integer', 'min:1'], 'number' => ['nullable', 'integer', 'min:1'],
            'pairs' => ['nullable', 'array', 'max:500'], 'pairs.*' => ['nullable', 'string', 'max:191'],
        ]);
        // What is typed is meant more than what was lit already.
        $target = (int) ($said['number'] ?? $said['target']);
        $pairs = array_map(static fn (?string $line): ?string => $line === self::NONE ? null : ($line === self::ITSELF ? '' : (string) $line), $said['pairs'] ?? []);
        $left = null;
        $answer = $this->doing(function () use ($request, $question, $said, $target, $pairs, &$left): void {
            $left = $this->answers->tie(scope: $this->scope($request), question: $this->question($request, $question), seen: $said['seen'], target: $target, adminId: $this->admin($request), pairs: $pairs);
        }, said: null);
        if ($left !== null) {
            SafeToast::info(translate('odoo_trade_pair_help'));

            return $answer->with('odoo_trade_pairs', ['question' => $question, 'target' => $target] + $left);
        }

        return $answer;
    }

    public function tieSure(Request $request): RedirectResponse
    {
        $said = $request->validate(['questions' => ['required', 'array', 'max:25'], 'questions.*' => ['integer', 'min:1']]);
        $count = ['tied' => 0, 'left' => 0];
        $answer = $this->doing(function () use ($request, $said, &$count): void {
            $count = $this->answers->tieTheSureOnes(scope: $this->scope($request), questionIds: array_map(intval(...), $said['questions']), adminId: $this->admin($request));
        }, said: null);
        SafeToast::info(sideBySide([translate('odoo_trade_tied_together') . " {$count['tied']}", translate('odoo_trade_left_together') . " {$count['left']}"]));

        return $answer;
    }

    public function lookAgain(Request $request, int $question): RedirectResponse
    {
        $said = $request->validate(['seen' => ['required', 'string', 'size:40']]);

        return $this->doing(fn () => $this->answers->lookAgain(scope: $this->scope($request), question: $this->question($request, $question), seen: $said['seen'], adminId: $this->admin($request)));
    }

    private function scope(Request $request): OdooScope
    {
        $scopes = $this->board->scopes();
        $asked = $request->integer('scope');

        return ($asked === 0 && $request->isMethod('GET') ? reset($scopes) : ($scopes[$asked] ?? null)) ?: abort(404);
    }

    private function question(Request $request, int $id): TradeQuestion
    {
        return TradeQuestion::where('scope_id', $this->scope($request)->id)->findOrFail($id);
    }

    private function admin(Request $request): int
    {
        return (int) $request->user('admin')->id;
    }

    private function doing(Closure $work, ?string $said = ''): RedirectResponse
    {
        try {
            $work();
        } catch (AnswerRefused $refused) {
            SafeToast::warning(TradeWords::refusal($refused->getMessage()));

            return back();
        } catch (OdooStoppedHere) {
            SafeToast::warning(translate('odoo_trade_odoo_did_not_answer'));

            return back();
        }
        if ($said !== null) {
            SafeToast::success($said ?: translate('odoo_trade_done'));
        }

        return back();
    }
}

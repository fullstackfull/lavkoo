<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Enums\Fulfillment\RuleFact;
use App\Services\Fulfillment\Centre\ChoicesOfAFact;
use App\Services\Fulfillment\Centre\DraftOfTheRules;
use App\Services\Fulfillment\Centre\PageOfTheRules;
use App\Services\Fulfillment\Centre\RuleAsWritten;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The owner's rules: read, written into a draft, looked at before they are saved, put into force, and taken back to an older version. */
class RulesController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly PageOfTheRules $page, private readonly DraftOfTheRules $draft)
    {
        parent::__construct($standing);
        $this->middleware(static fn (Request $request, Closure $next): mixed => $draft->isReady() ? $next($request) : self::waitsFor(...DraftOfTheRules::MIGRATIONS));
    }

    public function index(Request $request): View
    {
        $shown = $this->page->all($request->filled('version') ? $request->integer('version') : null);
        abort_if($shown === null, 404);

        return view('admin-views.fulfillment.who-ships.rules', $shown);
    }

    public function edit(Request $request, int $rule): View
    {
        $kept = $rule === 0 ? null : $this->draft->rule($rule);
        abort_if($rule !== 0 && $kept === null, 404);
        $typed = $request->old('title') === null ? $kept : RuleAsWritten::from($request->old(), $rule);

        return view('admin-views.fulfillment.who-ships.rule', ['id' => $rule] + $this->page->one($typed));
    }

    /** What the rule says and what it would do, before anything of it is kept. */
    public function read(Request $request, int $rule): View|RedirectResponse
    {
        try {
            $said = RuleAsWritten::from($request->except('_token'), $rule);

            return view('admin-views.fulfillment.who-ships.read', ['id' => $rule, 'said' => $said, 'typed' => $request->except('_token')] + $this->page->beforeItIsSaved($said));
        } catch (NotAllowed $refusal) {
            SafeToast::warning(translate('the_rule_is_not_whole_yet'), $refusal->getMessage());

            return redirect()->route('admin.fulfillment-providers.who-ships.rules.edit', $rule)->withInput();
        }
    }

    public function put(Request $request, int $rule): RedirectResponse
    {
        $said = json_decode($request->string('rule')->toString(), true);
        abort_unless(is_array($said), 422);

        return $this->saving(fn () => $this->draft->put(['id' => $rule] + $said, $this->by()))->setTargetUrl(route('admin.fulfillment-providers.who-ships.rules'));
    }

    public function takeOut(int $rule): RedirectResponse
    {
        return $this->saving(fn () => $this->draft->takeOut($rule, $this->by()));
    }

    public function throwAway(): RedirectResponse
    {
        return $this->saving(fn () => $this->draft->throwAway());
    }

    public function effect(): View
    {
        return view('admin-views.fulfillment.who-ships.effect', ['effect' => $this->page->effect($this->draft->rules()), 'changes' => $this->draft->changes()]);
    }

    public function putIntoForce(Request $request): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:250']])['note'] ?? null;

        return $this->saving(fn () => $this->draft->putIntoForce($this->by(), $note))->setTargetUrl(route('admin.fulfillment-providers.who-ships.rules'));
    }

    public function turn(Request $request): RedirectResponse
    {
        $isOn = (bool) $request->validate(['is_on' => ['required', 'boolean']])['is_on'];

        return $this->saving(fn () => $this->draft->turn($isOn));
    }

    public function goBack(Request $request, OwnersRules $rules, int $version): RedirectResponse
    {
        $basedOn = $request->validate(['based_on' => ['required', 'integer', 'min:1']])['based_on'];

        return $this->saving(fn () => $rules->goBack(to: $version, basedOn: (int) $basedOn, by: $this->by()))->setTargetUrl(route('admin.fulfillment-providers.who-ships.rules'));
    }

    /** The choices of one fact by their name, out of the shop's own tables. */
    public function choices(Request $request, ChoicesOfAFact $choices): JsonResponse
    {
        $fact = RuleFact::tryFrom($request->string('fact')->toString());
        abort_if($fact === null, 404);

        return response()->json($choices->find($fact, $request->string('q')->limit(80, '')->toString()));
    }
}

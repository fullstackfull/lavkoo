<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Desk\PlanDesk;
use App\Services\Payments\PayPlans\Desk\PlansNotPublished;
use App\Services\Payments\PayPlans\Desk\WhoPaysLater;
use App\Services\Payments\PayPlans\Desk\WordsOfThePlans;
use App\Services\Payments\PayPlans\MarksOfTheProviders;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What one market shows of paying later: the order of the companies, the draft and its publishing, and every version before. */
class PayPlanDeskController extends PayPlanPanelController
{
    private const LAST_PLACE = 99;

    public function __construct(
        PlanDesk $desk,
        MarketsOfTheShop $markets,
        private readonly WhoPaysLater $gateways,
        private readonly WordsOfThePlans $words,
        private readonly MarksOfTheProviders $marks,
    ) {
        parent::__construct(desk: $desk, markets: $markets);
    }

    public function index(Request $request): View
    {
        $market = $this->market(request: $request);
        $shared = $this->shared(market: $market);
        $companies = $this->gateways->in(market: $market, decided: $shared['draft']->content);
        $order = $shared['draft']->content->order;
        uksort($companies, static fn (string $one, string $other): int => [self::placeOf(order: $order, gateway: $one), $one] <=> [self::placeOf(order: $order, gateway: $other), $other]);

        return view('admin-views.payments.plans.index', $shared + [
            'companies' => $companies,
            'paying' => $this->gateways->payingIn(market: $market),
            'marks' => $this->marks->of(gateways: array_keys($companies)),
            'refusals' => $this->desk->refusalsOf(draft: $shared['draft'], market: $market),
            'conflicts' => session('pay_plan_conflicts', []),
            'versions' => $this->desk->versions(market: $market),
            'words' => $this->words,
        ]);
    }

    public function version(Request $request, int $number): View
    {
        $market = $this->market(request: $request);
        $versions = $this->desk->versions(market: $market);
        $open = $versions->firstWhere('number', $number) ?? abort(404);

        return view('admin-views.payments.plans.version', $this->shared(market: $market) + [
            'open' => $open,
            'versions' => $versions,
            'changes' => $this->desk->changesOf(market: $market, number: $number),
            'words' => $this->words,
        ]);
    }

    public function order(Request $request): RedirectResponse
    {
        $places = $request->validate(['places' => ['required', 'array'], 'places.*' => ['required', 'integer', 'between:1,' . self::LAST_PLACE]])['places'];
        $places = array_filter($places, fn (string $key): bool => $this->gateways->find(key: $key) !== null, ARRAY_FILTER_USE_KEY);
        asort($places);

        return $this->kept(
            market: $this->marketToWriteIn(request: $request),
            edit: static fn (PlanSettings $settings): PlanSettings => $settings->ordered(order: array_map(strval(...), array_keys($places))),
        );
    }

    public function publish(Request $request): RedirectResponse
    {
        $market = $this->marketToWriteIn(request: $request);
        $said = $request->validate(['seen' => ['required', 'string', 'size:64'], 'words' => ['nullable', 'string', 'max:190']]);

        try {
            $published = $this->desk->publish(market: $market, seen: $said['seen'], words: $said['words'] ?? null);
            ToastMagic::success(translate('version_in_force') . ' ' . $published->number);
        } catch (PlansNotPublished $refused) {
            ToastMagic::error(translate($refused->words));
        }

        return back();
    }

    public function discard(Request $request): RedirectResponse
    {
        $this->desk->discard(market: $this->marketToWriteIn(request: $request));
        ToastMagic::success(translate('the_draft_is_thrown_away'));

        return back();
    }

    public function bringOver(Request $request): RedirectResponse
    {
        return back()->with('pay_plan_conflicts', $this->desk->bringOver(market: $this->marketToWriteIn(request: $request)));
    }

    public function backTo(Request $request, int $number): RedirectResponse
    {
        $market = $this->marketToWriteIn(request: $request);
        abort_unless($this->desk->backTo(market: $market, number: $number), 404);

        return redirect()->route('admin.payments.plans.index', ['market' => $market->key]);
    }

    /** @param list<string> $order */
    private static function placeOf(array $order, string $gateway): int
    {
        $place = array_search($gateway, $order, true);

        return $place === false ? self::LAST_PLACE : $place;
    }
}

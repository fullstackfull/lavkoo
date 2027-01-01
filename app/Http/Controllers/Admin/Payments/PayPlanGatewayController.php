<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Requests\Admin\Payments\PayPlanMarkRequest;
use App\Http\Requests\Admin\Payments\PayPlanPaperRequest;
use App\Http\Requests\Admin\Payments\PayPlanSettingsRequest;
use App\Models\Category;
use App\Models\PayPlanPaper;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\NameOfAGateway;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Desk\PapersOfThePlans;
use App\Services\Payments\PayPlans\Desk\PlanDesk;
use App\Services\Payments\PayPlans\Desk\WhoPaysLater;
use App\Services\Payments\PayPlans\Desk\WordsOfThePlans;
use App\Services\Payments\PayPlans\MarksOfTheProviders;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What one gateway shows under a price in one market: its two switches, its conditions, the plans its provider confirmed on paper, and its logo. */
class PayPlanGatewayController extends PayPlanPanelController
{
    public function __construct(
        PlanDesk $desk,
        MarketsOfTheShop $markets,
        private readonly WhoPaysLater $gateways,
        private readonly PapersOfThePlans $papers,
        private readonly MarksOfTheProviders $marks,
        private readonly WordsOfThePlans $words,
    ) {
        parent::__construct(desk: $desk, markets: $markets);
    }

    public function show(Request $request, string $gateway): View
    {
        $described = $this->described(gateway: $gateway);
        $market = $this->market(request: $request);
        $shared = $this->shared(market: $market);
        $says = $shared['draft']->content->of(gateway: $described->key);

        return view('admin-views.payments.plans.gateway', $shared + [
            'gateway' => $described,
            'name' => NameOfAGateway::shown(key: $described->key),
            'says' => $says,
            'isDecided' => $shared['draft']->content->isDecided(gateway: $described->key),
            'isPaying' => in_array($described->key, $this->gateways->payingIn(market: $market), true),
            'demand' => $this->gateways->demandOf(gateway: $described->key, market: $market->key),
            'speaksForItself' => $this->gateways->speaksForItself(gateway: $described->key),
            'categories' => Category::query()->orderBy('position')->orderBy('name')->get()->pluck('name', 'id')->all(),
            'named' => collect(['only', 'never'])->mapWithKeys(fn (string $side): array => [$side => [
                'products' => $this->words->namesOf(list: 'products', numbers: $says[$side]['products']),
                'sellers' => $this->words->namesOf(list: 'sellers', numbers: $says[$side]['sellers']),
            ]])->all(),
            'papers' => $this->papers->of(gateway: $described->key, market: $market->key),
            'mayApprove' => May::canIn(permission: May::APPROVE_LINKS, markets: [$market->key]),
            'mark' => $this->marks->find(gateway: $described->key),
            'logo' => $this->marks->of(gateways: [$described->key])[$described->key] ?? null,
            'mayChangeTheLogo' => May::canIn(permission: May::ORDER_AND_SWITCH, markets: null),
        ]);
    }

    public function save(PayPlanSettingsRequest $request, string $gateway): RedirectResponse
    {
        $key = $this->described(gateway: $gateway)->key;

        return $this->kept(
            market: $this->marketToWriteIn(request: $request),
            edit: static fn (PlanSettings $settings): PlanSettings => $settings->with(gateway: $key, says: $request->says()),
        );
    }

    /** What is proposed when a gateway begins to take payments: show its plan under the price of a product. It waits in the draft like every change. */
    public function propose(Request $request, string $gateway): RedirectResponse
    {
        $key = $this->described(gateway: $gateway)->key;

        return $this->kept(
            market: $this->marketToWriteIn(request: $request),
            edit: static fn (PlanSettings $settings): PlanSettings => $settings->with(gateway: $key, says: ['product' => $request->boolean('show')] + $settings->of(gateway: $key)),
        );
    }

    public function write(PayPlanPaperRequest $request, string $gateway): RedirectResponse
    {
        $described = $this->described(gateway: $gateway);
        $market = $this->marketToWriteIn(request: $request, permission: May::APPROVE_LINKS);

        return $this->told(said: translate('the_paper_is_written_and_waits_for_another_person'), do: fn () => $this->papers->write(
            says: ['gateway' => $described->key, 'market' => $market->key] + $request->says(),
            adminId: (int) auth('admin')->id(),
        ));
    }

    public function approve(string $gateway, int $paper): RedirectResponse
    {
        $paper = $this->paperToDecide(gateway: $gateway, paper: $paper);

        return $this->told(said: translate('the_paper_is_approved'), do: fn () => $this->papers->approve(paper: $paper, adminId: (int) auth('admin')->id()));
    }

    public function revoke(string $gateway, int $paper): RedirectResponse
    {
        $paper = $this->paperToDecide(gateway: $gateway, paper: $paper);

        return $this->told(said: translate('the_paper_is_taken_back'), do: fn () => $this->papers->revoke(paper: $paper));
    }

    public function mark(PayPlanMarkRequest $request, string $gateway): RedirectResponse
    {
        $described = $this->described(gateway: $gateway);
        abort_unless($this->desk->isReady(), 404);
        abort_unless(May::canIn(permission: May::ORDER_AND_SWITCH, markets: null), 403);

        return $this->told(said: translate('pay_plan_the_logo_is_kept'), do: fn () => $this->marks->keep(
            gateway: $described->key,
            light: $request->file('light'),
            dark: $request->file('dark'),
            source: $request->validated('source'),
            terms: $request->validated('terms'),
            adminId: auth('admin')->id(),
        ));
    }

    private function described(string $gateway): GatewayDescription
    {
        return $this->gateways->find(gateway: $gateway) ?? abort(404);
    }

    private function paperToDecide(string $gateway, int $paper): PayPlanPaper
    {
        $paper = $this->papers->find(id: $paper);
        $market = $this->markets->find(market: $paper->market);
        abort_if($market === null || $paper->gateway !== $gateway, 404);
        abort_unless(May::canIn(permission: May::APPROVE_LINKS, markets: [$market->key]), 403);

        return $paper;
    }

    /** @param callable(): mixed $do */
    private function told(string $said, callable $do): RedirectResponse
    {
        try {
            $do();
            ToastMagic::success($said);
        } catch (DomainException $refused) {
            ToastMagic::error(translate($refused->getMessage()));
        }

        return back();
    }
}

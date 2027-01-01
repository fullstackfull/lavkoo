<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Desk\PlanDesk;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of the plans under a price share: the market they are about, who may write there, and one way into the draft. */
abstract class PayPlanPanelController extends Controller
{
    public function __construct(protected readonly PlanDesk $desk, protected readonly MarketsOfTheShop $markets)
    {
    }

    protected function market(Request $request): MarketCard
    {
        $asked = $request->input('market');
        abort_unless($this->desk->isReady(), 404);

        return (is_string($asked) && $asked !== '' ? $this->markets->find(market: $asked) : $this->markets->chosen(market: null)) ?? abort(404);
    }

    protected function marketToWriteIn(Request $request, string $permission = May::ORDER_AND_SWITCH): MarketCard
    {
        $market = $this->market(request: $request);
        abort_unless(May::canIn(permission: $permission, markets: [$market->key]), 403);

        return $market;
    }

    /** @param callable(PlanSettings): PlanSettings $edit */
    protected function kept(MarketCard $market, callable $edit): RedirectResponse
    {
        $draft = $this->desk->write(market: $market, edit: $edit);
        ToastMagic::success(translate($draft->isBegun ? 'kept_in_your_draft_nothing_is_in_force_yet' : 'nothing_is_different_from_what_is_in_force'));

        return back();
    }

    /** @return array<string, mixed> */
    protected function shared(MarketCard $market): array
    {
        return [
            'market' => $market,
            'markets' => $this->markets->seen(),
            'isOneMarket' => $this->markets->isOnlyOne(),
            'draft' => $this->desk->draft(market: $market),
            'mayWrite' => May::canIn(permission: May::ORDER_AND_SWITCH, markets: [$market->key]),
        ];
    }
}

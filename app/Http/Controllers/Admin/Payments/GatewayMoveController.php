<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Requests\Admin\Payments\MoveRequest;
use App\Services\Payments\Panel\AccountsInSight;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\MoveOfAGateway;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\WordsOfAChange;
use App\Services\Payments\Panel\WordsOfPaying;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** A gateway of one market goes over to the new settings, after the page said what would change for a customer, and comes back the same way. */
class GatewayMoveController extends PaymentPanelController
{
    public function __construct(SettingsDesk $desk, MarketsOfTheShop $markets, WordsOfAChange $words, private readonly MoveOfAGateway $moves, private readonly AccountsInSight $sight)
    {
        parent::__construct(desk: $desk, markets: $markets, words: $words);
    }

    public function show(MoveRequest $request): View
    {
        abort_unless(May::seesAccounts(), 403);
        $asked = $request->asked();
        $plan = $this->moves->plan(asked: $asked);
        $draft = $this->desk->draft();

        return $this->page(view: 'move', draft: $draft, data: [
            'gateway' => $request->gateway(),
            'chosen' => $request->market(),
            'plan' => $plan,
            'account' => $plan->accountId === null ? null : $this->sight->find(id: $plan->accountId, content: $draft->inForce->content),
            'differences' => $this->moves->differences(asked: $asked, plan: $plan),
            'mayMove' => May::canIn(permission: May::APPROVE_LINKS, markets: [$request->market()->key]),
            'companies' => $this->markets->companies(),
            'asked' => $request->validated(),
        ]);
    }

    public function move(MoveRequest $request): RedirectResponse
    {
        return $this->done(request: $request, said: translate('it_runs_on_the_new_settings_in_this_market_now'), do: fn () => $this->moves->move(asked: $request->asked(), adminId: auth('admin')->id()));
    }

    public function takeBack(MoveRequest $request): RedirectResponse
    {
        return $this->done(request: $request, said: translate('it_runs_on_its_old_settings_again'), do: fn () => $this->moves->takeBack(gateway: $request->gateway()->key, market: $request->market()->key, adminId: auth('admin')->id()));
    }

    /** @param callable(): void $do */
    private function done(MoveRequest $request, string $said, callable $do): RedirectResponse
    {
        abort_unless(May::canIn(permission: May::APPROVE_LINKS, markets: [$request->market()->key]), 403);
        try {
            $do();
            ToastMagic::success($said);
        } catch (DomainException $refused) {
            ToastMagic::error(WordsOfPaying::named($refused->getMessage()));
        }

        return redirect()->route('admin.payments.gateways.move', ['gateway' => $request->gateway()->key, 'market' => $request->market()->key]);
    }
}

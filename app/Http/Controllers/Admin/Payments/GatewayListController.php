<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\Panel\Data\GatewayRow;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Payments\Panel\PaymentPanelSwitch;
use App\Services\Payments\Panel\SettingsDesk;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Every gateway of the shop on one page, and the switch of these pages themselves. What it shows needs the engine, so nothing is asked of it while they are off. */
class GatewayListController extends Controller
{
    public function index(Request $request, MarketsOfTheShop $markets): View
    {
        if (!PaymentPanelSwitch::isReady()) {
            return view('admin-views.payments.gateways.off', ['isInstalled' => PaymentPanelSwitch::isInstalled(), 'isOn' => PaymentPanelSwitch::isOn(), 'maySwitch' => $this->maySwitch()]);
        }

        $draft = app(SettingsDesk::class)->draft();
        $asked = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'market' => ['nullable', 'string', 'max:16'], 'currency' => ['nullable', 'string', 'size:3'],
            'state' => ['nullable', 'in:' . implode(',', GatewayRow::STATES)],
        ]);

        return view('admin-views.payments.gateways.index', [
            'draft' => $draft,
            'markets' => $markets->seen(),
            'isOneMarket' => $markets->isOnlyOne(),
            'currencies' => $markets->currencies(),
            'asked' => $asked,
            'rows' => app(GatewayOverview::class)->rows(content: $draft->inForce->content, asked: $asked),
            'maySwitch' => $this->maySwitch(),
        ]);
    }

    public function turn(Request $request, PaymentPanelSwitch $switch): RedirectResponse
    {
        abort_unless($this->maySwitch(), 403);
        $on = $request->boolean('on');
        $switch->turn(on: $on);
        ToastMagic::success(translate($on ? 'the_new_pages_of_the_gateways_are_on' : 'the_new_pages_of_the_gateways_are_off'));

        return redirect()->route('admin.payments.gateways.index');
    }

    private function maySwitch(): bool
    {
        return PaymentPanelPermissionService::canIn(permission: PaymentPanelPermissionService::ORDER_AND_SWITCH, markets: null);
    }
}

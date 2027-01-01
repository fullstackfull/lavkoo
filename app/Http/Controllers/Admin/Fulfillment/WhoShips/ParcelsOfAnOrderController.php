<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Centre\PageOfTheRules;
use App\Services\Fulfillment\Centre\ParcelsToGive;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Decision\Prices\KeptPrices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Who ships each parcel of one order, and giving one of them to a company by hand. Nothing is booked here and no company is asked. */
class ParcelsOfAnOrderController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly WhoShipsAnOrder $whoShips)
    {
        parent::__construct($standing);
    }

    public function show(ParcelsToGive $parcels, PageOfTheRules $page, KeptPrices $prices, LogisticsRights $rights, int $order): View
    {
        return view('admin-views.fulfillment.who-ships.order', [
            'order' => $order, 'isOn' => $this->whoShips->isAsked(), 'parcels' => $parcels->kept($order), 'accounts' => $page->accounts(), 'prices' => $rights->mayReadCosts() ? $prices->ofOrder($order) : new Collection(),
        ]);
    }

    /** The rules of now are asked about every parcel that is not booked. */
    public function ask(int $order): RedirectResponse
    {
        return $this->saving(fn () => $this->whoShips->ask($order));
    }

    public function choose(Request $request, int $order): RedirectResponse
    {
        $typed = $request->validate(['parcel' => ['required', 'string', 'max:64'], 'company' => ['nullable', 'string', 'max:120']]);
        if (($typed['company'] ?? '') === '') {
            return $this->saving(fn () => $this->whoShips->leaveToTheRules($order, $typed['parcel']));
        }
        [$key, $service] = array_pad(explode('|', $typed['company'], 2), 2, '');
        $account = AccountOfACompany::ofKey($key);
        abort_if($account === null, 422);

        return $this->saving(fn () => $this->whoShips->choose(
            orderId: $order, parcel: $typed['parcel'], account: $account, service: $service === '' ? null : $service, by: $this->by(), role: auth('admin')->user()?->admin_role_id,
        ));
    }
}

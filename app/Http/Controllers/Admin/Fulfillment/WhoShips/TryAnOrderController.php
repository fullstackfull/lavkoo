<?php

namespace App\Http\Controllers\Admin\Fulfillment\WhoShips;

use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Centre\OrderToTry;
use App\Services\Fulfillment\Centre\PageOfTheRules;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Try an order": a made-up parcel, who would ship it, who would not and why, and the money. It books nothing, keeps nothing and asks no company. */
class TryAnOrderController extends WhoShipsController
{
    public function __construct(StandingOfAccounts $standing, private readonly OrderToTry $order, private readonly PageOfTheRules $page)
    {
        parent::__construct($standing);
    }

    public function show(Request $request, LogisticsRights $rights): View
    {
        $typed = $request->validate(OrderToTry::asked());

        return view('admin-views.fulfillment.who-ships.try', ['typed' => $typed, 'mayReadCosts' => $rights->mayReadCosts(), 'accounts' => $this->page->accounts(), 'product' => $this->order->product($typed), 'tried' => $typed === [] ? null : $this->order->tried($typed)]);
    }
}

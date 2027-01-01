<?php

namespace App\Http\Controllers\Admin\Odoo\StockAndOrders;

use App\Http\Controllers\Controller;
use App\Models\OdooSetAside;
use App\Services\Odoo\StockAndOrders\Panel\SetAsideDesk;
use App\Services\Odoo\StockAndOrders\Panel\ShelfPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What was not taken or not told, each with its reason, and the deliveries Odoo reported. */
class SetAsideController extends Controller
{
    use SaysWhatHappened;

    public function __construct(private readonly ShelfPages $pages, private readonly SetAsideDesk $desk)
    {
    }

    public function index(Request $request): View
    {
        if (!$this->pages->isMigrated()) {
            return view('admin-views.odoo.stock-and-orders.not-ready');
        }
        $state = in_array($request->query('state'), [OdooSetAside::TAKEN, OdooSetAside::LEFT], true) ? $request->query('state') : OdooSetAside::OPEN;

        return view('admin-views.odoo.stock-and-orders.set-aside', ['rows' => $this->pages->setAside($state), 'state' => $state, 'waiting' => $this->pages->waiting(), 'scopes' => $this->pages->scopes()]);
    }

    public function deliveries(Request $request): View
    {
        if (!$this->pages->isMigrated()) {
            return view('admin-views.odoo.stock-and-orders.not-ready');
        }
        $number = trim((string) $request->query('searchValue', '')) ?: null;

        return view('admin-views.odoo.stock-and-orders.deliveries', ['deliveries' => $this->pages->deliveries($number), 'number' => $number, 'waiting' => $this->pages->waiting()]);
    }

    public function leave(OdooSetAside $aside): RedirectResponse
    {
        return $this->done(fn () => $this->desk->leave(aside: $aside, adminId: (int) auth('admin')->id()), 'it_was_left_as_it_is');
    }

    public function makeOrder(OdooSetAside $aside): RedirectResponse
    {
        return $this->done(fn () => $this->desk->makeOrder(aside: $aside, adminId: (int) auth('admin')->id()), 'an_order_was_made_of_the_sale');
    }
}

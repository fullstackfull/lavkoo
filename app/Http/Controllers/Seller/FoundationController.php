<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The sheet of parts of the seller centre: its lamps, clocks and bottles beside one another, and a list that is empty or finds nothing. It is for whoever
 * builds with them and is reachable only with debug on, so it never becomes a production destination.
 */
class FoundationController extends SellerCenterController
{
    public function __invoke(Request $request): View
    {
        abort_unless(config('app.debug'), 404);

        return view('seller-views.foundation', [
            'state' => (string) $request->query('state', 'normal'),
        ]);
    }
}

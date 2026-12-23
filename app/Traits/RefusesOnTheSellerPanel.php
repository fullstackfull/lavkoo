<?php

namespace App\Traits;

use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The seller panel's answer to an act on the whole shop by somebody held to fewer markets than it takes. */
trait RefusesOnTheSellerPanel
{
    private function refusedOnThePanel(Request $request): Response
    {
        $message = translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not');

        if ($request->expectsJson()) {
            return response()->json(['status' => false, 'message' => $message], 403);
        }

        ToastMagic::error($message);

        return redirect()->route('vendor.dashboard.index');
    }
}

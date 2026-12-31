<?php

namespace App\Traits;

use App\Services\Wholesale\WholesaleRefusedException;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;

/** What the pages of the wholesale prices answer after something was sent. */
trait SaysWhatWholesaleRefuses
{
    protected function done(Closure $act, string $said): RedirectResponse
    {
        try {
            $act();
        } catch (WholesaleRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }
        ToastMagic::success(translate($said));

        return back();
    }
}

<?php

namespace App\Http\Controllers\Admin\Odoo\Purchases;

use App\Http\Controllers\Admin\OperationalCosts\RefusalInWords;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\OperationalCosts\Exceptions\InvalidContractChange;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What a page says after a press: that it was done, or the reason it was not. */
trait SaysWhyNot
{
    private function done(Closure $work, string $said, ?RedirectResponse $then = null): RedirectResponse
    {
        try {
            $work();
        } catch (SupplyRefusal $refusal) {
            SafeToast::warning($refusal->said());

            return back()->withInput();
        } catch (InvalidContractChange $refusal) {
            SafeToast::warning('', RefusalInWords::of($refusal));

            return back()->withInput();
        }
        SafeToast::success(translate($said));

        return $then ?? back();
    }

    private function adminId(): ?int
    {
        return auth('admin')->id();
    }
}

<?php

namespace App\Http\Controllers\Admin\Odoo\StockAndOrders;

use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\StockAndOrders\Orders\SaleInDoubt;
use App\Services\Odoo\StockAndOrders\Stock\PlaceRefused;
use Closure;
use Illuminate\Http\RedirectResponse;

/** What a page says after a press: that it was done, or why it was not. */
trait SaysWhatHappened
{
    private function done(Closure $work, string $said, ?RedirectResponse $then = null): RedirectResponse
    {
        try {
            $work();
        } catch (PlaceRefused $refused) {
            SafeToast::warning(translate($refused->getMessage()));

            return back()->withInput();
        } catch (SaleInDoubt $doubt) {
            SafeToast::warning(ReasonWords::of($doubt->reason));

            return back()->withInput();
        } catch (OdooStoppedHere $stopped) {
            SafeToast::warning(translate('odoo_did_not_answer_as_needed'), $stopped->reason);

            return back()->withInput();
        }
        SafeToast::success(translate($said));

        return $then ?? back();
    }
}

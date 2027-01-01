<?php

namespace App\Http\Middleware;

use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages of the goods that suppliers send answer only while their switch is on. What was kept before it was turned off may still be read, because it is still owed;
 * nothing is written.
 */
class SuppliersSendGoods
{
    public function handle(Request $request, Closure $next, string $switch = SupplySwitches::SOURCES): Response
    {
        if (SupplySwitches::isOn(switch: $switch) || ($request->isMethodSafe() && SupplySwitches::wasEverOn())) {
            return $next($request);
        }
        SafeToast::info(translate('supply_switch_is_off'), translate($switch));

        return redirect()->route('admin.odoo.purchases.switches.index');
    }
}

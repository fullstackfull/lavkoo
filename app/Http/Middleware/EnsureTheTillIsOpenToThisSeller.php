<?php

namespace App\Http\Middleware;

use App\Contracts\Repositories\VendorRepositoryInterface;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses the vendor panel's till to a seller it is not open to, which two switches decide: `seller_pos`, the platform's own,
 * and the seller's `pos_status`.
 *
 * Before this, `Vendor/POS/POSController::index` read both and answered `ToastMagic::warning(translate('access_denied!!'))`
 * -- and then returned the till view anyway. The warning was the only reading of either switch in the whole vendor till: the
 * eighteen routes of the `pos` group reach three controllers, and `CartController` (nine routes) and `POSOrderController`
 * (three, `placeOrder` among them) read neither. So a seller the platform had not opened the till to could add lines, take
 * cash and place a sale, through the screen the warning had just appeared on. `sellers.pos_status` is
 * `$table->boolean('pos_status')->default(0)` (`2022_02_01_214654_add_pos_status_to_sellers_table`), so OFF is the state of
 * every newly approved seller, which makes this the ordinary case rather than an edge of it.
 *
 * The seller is read the way the controller read it, so the refusal fires exactly where the warning did and nothing else moves.
 * `access_Denied` is the key the seller app's own twin answers for this condition
 * (`RestAPI/v3/seller/POSController::get_invoice`), and all seven locales hold it in their own script, so no new word enters
 * the application. A till route that expects JSON is answered 403 like that twin; the panel's screens get the message and the
 * dashboard.
 */
class EnsureTheTillIsOpenToThisSeller
{
    public function __construct(private readonly VendorRepositoryInterface $vendorRepo)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => auth('seller')->id()]);

        if ($vendor && $vendor['pos_status'] != 0 && getWebConfig(name: 'seller_pos') != 0) {
            return $next($request);
        }

        $message = translate('access_Denied');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => $message], 403);
        }

        ToastMagic::warning($message);

        return redirect()->route('vendor.dashboard.index');
    }
}

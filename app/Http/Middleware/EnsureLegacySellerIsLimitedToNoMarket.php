<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\SellerMarketScope;
use App\Utils\Helpers;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The door of the old seller API, `api/v2/seller`, to a shop that is granted some markets and not others (k:206).
 *
 * That API reads the token inside each controller, puts no principal on the request and finds every row by the shop alone, so the gate of v3 has nothing
 * to read there and there is nothing for a bound market to narrow. No app this platform ships calls it. A shop limited to some markets is therefore
 * refused the whole of it, the work of its own markets included, and is served by v3; a shop nobody limited, which is every shop today, passes.
 *
 * The STORED grant is asked and not the one in force, so that turning the feature off, with the kill switch on, does not open this door to a shop that was
 * granted the Emirates alone. Nothing at all is read while grants are not read.
 */
class EnsureLegacySellerIsLimitedToNoMarket
{
    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $seller = $this->markets->grantsAreRead() ? Helpers::getSellerByToken($request) : null;

        if ($seller === null || $this->markets->marketsThatNarrow(grant: $this->markets->marketsGrantedToShop(sellerId: $seller->id)) === null) {
            return $next($request);
        }

        return response()->json(['errors' => [
            ['code' => 'market_scope', 'message' => translate('your_account_does_not_work_in_that_market')],
        ]], 403);
    }
}

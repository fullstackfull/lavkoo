<?php

namespace App\Http\Middleware;

use App\Services\Storefront\AuctionMarkets;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to a shopper's auction address in a storefront that is not offered auctions (B-02).
 *
 * The pages belong to the Auction add-on, which brings its own routes and is not in this repository, so the refusal stands in the groups its routes are
 * mounted on. It reads the storefront from the request itself: the add-on's routes do not carry the middleware that binds one.
 *
 * The panels' auction addresses pass, and so do the two addresses a payer comes back to: that money was taken, and what it was for is finished.
 * Any other request pays for one search of its path.
 */
class EnsureAuctionsAreOffered
{
    /** Where the add-on's pages for shoppers stand, on the website and in the app's API, with the text helpers of its product form. */
    private const SHOPPERS_PATHS = ['auction', 'auction/*', 'customer/auction/*', 'api/v1/auction', 'api/v1/auction/*', 'api/v1/customer/auction/*'];

    /** The pages a payer is sent back to by a gateway. */
    private const RETURNS_OF_A_PAYMENT = ['auction.claim.payment.success', 'auction.participate.payment.success'];

    public function __construct(private readonly AuctionMarkets $auctions)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!str_contains($request->path(), 'auction') || !$this->isAShoppersPage(request: $request) || $this->auctions->areOfferedTo(request: $request)) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return response()->json(['errors' => [['code' => 'auction', 'message' => translate('not_found')]]], 404);
        }

        abort(404);
    }

    private function isAShoppersPage(Request $request): bool
    {
        return $request->is(...self::SHOPPERS_PATHS) && !$request->routeIs(...self::RETURNS_OF_A_PAYMENT);
    }
}

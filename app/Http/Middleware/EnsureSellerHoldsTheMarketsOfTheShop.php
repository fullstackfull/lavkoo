<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPrincipal;
use App\Traits\RefusesOnTheSellerPanel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The acts that name no market and touch every one the shop sells in, but that a shop of one market needs as much as any other (k:206): closing for a
 * holiday, the price floor, the webhooks, a withdrawal from the one wallet.
 *
 * {@see EnsureSellerHoldsEveryMarket} asks for every market of the PLATFORM, which would take these from the owner of a shop that is granted Saudi Arabia
 * alone. This asks for every market of the SHOP: its owner passes, and a staff member or a key held to fewer of them than the shop is refused.
 */
class EnsureSellerHoldsTheMarketsOfTheShop
{
    use RefusesOnTheSellerPanel;

    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /** @param string|null $surface `panel` for the browser, where the person is known by their session and not by a token */
    public function handle(Request $request, Closure $next, ?string $surface = null): Response
    {
        if ($surface === 'panel') {
            return $this->markets->holdsTheMarketsOfTheShop(sellerId: (int) auth('seller')->id()) ? $next($request) : $this->refusedOnThePanel(request: $request);
        }

        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);

        if ($principal instanceof SellerPrincipal && $this->markets->holdsTheMarketsOfTheShop(sellerId: $principal->sellerId())) {
            return $next($request);
        }

        return response()->json(['errors' => [
            ['code' => 'market_scope', 'message' => translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not')],
        ]], 403);
    }
}

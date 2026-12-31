<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Services\Marketplace\OutsideSellers;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The page of one shop in the app of the customers: while the shop sells alone, the page of an outside seller says so instead of standing there empty. */
class EnsureTheShopIsShown
{
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('slug') ?? $request->query('slug');

        if (!is_string($slug) || !OutsideSellers::areOff() || !OutsideSellers::hides(Shop::query()->where('slug', $slug)->first())) {
            return $next($request);
        }

        return response()->json(['errors' => [['code' => EnsureOutsideSellersAreOn::REASON, 'message' => OutsideSellers::said()]]], 403);
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\OutsideSellers;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The doors of the sellers, on the website and in their app: while the shop sells alone they say so, and let nobody through. */
class EnsureOutsideSellersAreOn
{
    public const REASON = 'outside-sellers-off';

    public function handle(Request $request, Closure $next): Response
    {
        if (!OutsideSellers::areOff()) {
            return $next($request);
        }

        $said = OutsideSellers::said();

        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => $said, 'error' => $said, 'errors' => [['code' => self::REASON, 'message' => $said]]], 403)
            : response()->view('vendor-views.auth.sellers-are-off', status: 403);
    }
}

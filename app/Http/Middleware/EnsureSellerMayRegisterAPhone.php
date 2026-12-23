<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\SellerDevices;
use App\Services\Marketplace\SellerPrincipal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whoever is signed in to the shop, for the phone in their own hand.
 *
 * While each person of a shop has phones of their own ({@see SellerDevices::isOn()}), registering one touches nobody else's, so any person may.
 * Until then the shop has one phone, a staff member's would take the owner's place, and the route is the owner's alone: {@see EnsureSellerIsOwner}
 * answers, in its own words. An issued key has no person and so no phone, and is refused either way.
 */
class EnsureSellerMayRegisterAPhone
{
    public function __construct(
        private readonly SellerDevices $devices,
        private readonly EnsureSellerIsOwner $ownerOnly,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);
        $isAPerson = $principal instanceof SellerPrincipal && $principal->apiKey === null;

        return $isAPerson && $this->devices->isOn() ? $next($request) : $this->ownerOnly->handle($request, $next);
    }
}

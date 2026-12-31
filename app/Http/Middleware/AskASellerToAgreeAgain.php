<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\OpenDoors;
use App\Services\Marketplace\SellerAgreement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Leads the owner of a shop to the words they sell under when these changed. Only a page that is opened leads there: a form on its way is saved first, so
 * nothing a seller wrote is lost. Whoever works for the shop is not asked, because they cannot agree for it.
 */
class AskASellerToAgreeAgain
{
    public function __construct(private readonly SellerAgreement $agreement, private readonly OpenDoors $doors)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $opensAPage = $request->isMethod('GET') && !$request->ajax() && !$request->expectsJson() && !$request->routeIs('vendor.agreement.*');

        return $opensAPage && !$this->doors->isStaff() && $this->agreement->waitsFor((int) auth('seller')->id()) !== null
            ? redirect()->guest(route('vendor.agreement.show'))
            : $next($request);
    }
}

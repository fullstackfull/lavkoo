<?php

namespace App\Http\Middleware;

use App\Services\Security\AddressesThatWriteOnAGet;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a GET that writes when the page of another site asks for it.
 *
 * The browser itself says where the question comes from (Sec-Fetch-Site), and no page can write that header. An older browser does not send it;
 * then the page the question came from is read, when it is named. A question that names nothing (a bookmark, an address typed by hand) is let
 * through: that is the person themself.
 */
class RefuseAForeignAskForAChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $address = (string) $request->route()?->uri();
        abort_if($request->isMethodSafe() && AddressesThatWriteOnAGet::refusesAnotherSite(address: $address) && $this->comesFromAnotherSite(request: $request), 403);

        return $next($request);
    }

    private function comesFromAnotherSite(Request $request): bool
    {
        if ($request->headers->has('Sec-Fetch-Site')) {
            return $request->headers->get('Sec-Fetch-Site') === 'cross-site';
        }

        $page = $request->headers->get('Origin') ?? $request->headers->get('Referer');

        return filled($page) && strcasecmp((string) parse_url($page, PHP_URL_HOST), $request->getHost()) !== 0;
    }
}

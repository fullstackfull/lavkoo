<?php

namespace App\Http\Middleware;

use App\Utils\RequestArea;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a browser is told of every answer: it is what it says it is, and another site is not given the full address a person came from.
 *
 * A page of a panel may be framed by the panel itself and by nobody else. The shop may be framed: the theme editor shows it from another address of
 * the platform, and a card provider may bring a customer back to it inside a frame of its own.
 */
class SayHowAPageMayBeUsed
{
    public function handle(Request $request, Closure $next): Response
    {
        $isAPanel = RequestArea::isWebPanel() || $request->is('login/*');
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (!$response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if ($isAPanel) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        return $response;
    }
}

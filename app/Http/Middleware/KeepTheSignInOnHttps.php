<?php

namespace App\Http\Middleware;

use App\Services\Security\BrowserConnection;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cookies of a sign-in are marked "https only" for a browser that came over https, and are left as they are for one on plain http: a shop tried on
 * a computer of its own still signs in. SESSION_SECURE_COOKIE decides for every request where the installation sets it.
 */
class KeepTheSignInOnHttps
{
    private const SETTING = 'session.secure';

    public function handle(Request $request, Closure $next): Response
    {
        if (config(self::SETTING) !== null || !BrowserConnection::isHttps(request: $request)) {
            return $next($request);
        }

        $this->mark(isHttpsOnly: true);

        try {
            return $next($request);
        } finally {
            $this->mark(isHttpsOnly: null);
        }
    }

    private function mark(?bool $isHttpsOnly): void
    {
        config([self::SETTING => $isHttpsOnly]);
        Cookie::setDefaultPathAndDomain(config('session.path'), config('session.domain'), $isHttpsOnly, config('session.same_site'));
    }
}

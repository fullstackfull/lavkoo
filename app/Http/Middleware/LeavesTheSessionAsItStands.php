<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For an answer that only reads and takes a while, such as the figures of the dashboard. A session is read when a request begins and written back whole when it ends, so
 * a slow figure would put back the language somebody left while it was being counted. What the session holds by then wins.
 */
class LeavesTheSessionAsItStands
{
    public function handle(Request $request, Closure $next): Response
    {
        $answer = $next($request);

        if ($request->hasSession()) {
            $request->session()->start();
        }

        return $answer;
    }
}

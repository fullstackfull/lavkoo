<?php

namespace App\Http\Middleware;

use App\Services\Monitoring\VisitorsBehindOneServer;
use Illuminate\Routing\Middleware\ThrottleRequests;

/** The `throttle:10,1` of a route, which counts whoever is not signed in by their address ({@see VisitorsBehindOneServer}). */
class LimitRequestsOfAnAddress extends ThrottleRequests
{
    protected function resolveMaxAttempts($request, $maxAttempts)
    {
        $attempts = parent::resolveMaxAttempts($request, $maxAttempts);

        return $request->user() ? $attempts : app(VisitorsBehindOneServer::class)->limitOfAnAddress(request: $request, ofOneVisitor: (int) $attempts);
    }
}

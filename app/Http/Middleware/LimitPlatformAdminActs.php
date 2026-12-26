<?php

namespace App\Http\Middleware;

use App\Services\PlatformAdmin\PlatformActThrottle;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Counts the acts of daily management of one admin (`platform_admin_act_limit`), after everything else about the request was allowed and before anything is read or written. */
class LimitPlatformAdminActs
{
    public function __construct(private readonly PlatformActThrottle $throttle)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $adminId = PlatformAdminPrincipal::fromRequest(request: $request)->adminId();

        if ($this->throttle->exceeded(adminId: $adminId)) {
            return PlatformAdminResponses::throttled(retryAfterSeconds: $this->throttle->secondsUntilAvailable(adminId: $adminId));
        }

        $this->throttle->hit(adminId: $adminId);

        return $next($request);
    }
}

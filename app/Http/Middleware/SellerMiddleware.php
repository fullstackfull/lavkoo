<?php

namespace App\Http\Middleware;

use App\Services\Marketplace\OutsideSellers;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SellerMiddleware
{
    public function __construct(private readonly EnsureOutsideSellersAreOn $outsideSellers)
    {
    }

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (OutsideSellers::areOff()) {
            return $this->outsideSellers->handle(request: $request, next: $next);
        }

        if (auth('seller')->check() && auth('seller')->user()->status == 'approved') {
            return $next($request);
        }
        auth()->guard('seller')->logout();

        return redirect()->route('vendor.auth.login');
    }
}

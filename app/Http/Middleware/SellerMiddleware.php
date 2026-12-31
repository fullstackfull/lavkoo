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
        $toThePanel = static function (Request $request) use ($next): mixed {
            if (auth('seller')->check() && auth('seller')->user()->status == 'approved') {
                return $next($request);
            }
            auth()->guard('seller')->logout();

            return redirect()->route('vendor.auth.login');
        };

        return OutsideSellers::areOff() ? $this->outsideSellers->handle(request: $request, next: $toThePanel) : $toThePanel($request);
    }
}

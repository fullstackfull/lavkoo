<?php

namespace App\Http\Middleware;

use App\Services\AdminService;
use App\Services\Monitoring\VisitorsBehindOneServer;
use App\Services\Staff\AdminSecondFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminMiddleware
{
    public function __construct(private readonly AdminSecondFactor $secondFactor, private readonly AdminService $adminService)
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
        if (Auth::guard('admin')->check()) {
            if (Auth::guard('admin')->check() && (Auth::guard('admin')->id() != 1 && Auth::guard('admin')->user()->status != 1)) {
                Auth::guard('admin')->logout();
                return redirect('login/' . getWebConfig(name: 'employee_login_url'));
            }
            $admin = Auth::guard('admin')->user();
            if (!$this->secondFactor->isHeldBy(admin: $admin, request: $request)) {
                Auth::guard('admin')->logout();
                return redirect($this->adminService->signInAddressOf(admin: $admin));
            }
            app(VisitorsBehindOneServer::class)->learnFrom(request: $request);

            return $next($request);
        } else {
            abort(404);
        }
    }
}

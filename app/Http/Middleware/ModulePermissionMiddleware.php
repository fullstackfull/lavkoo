<?php

namespace App\Http\Middleware;

use App\Services\Staff\StaffMarketScreens;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;

class ModulePermissionMiddleware
{
    public function __construct(private readonly StaffMarketScreens $screens)
    {
    }

    /**
     * Handle an incoming request.
     *
     * The employee's own role decides first and unchanged. Where their countries name roles of their own (g:254) those are asked as well:
     * a screen that covers several countries opens when one of them holds a permission, and the staff scope behind this middleware then
     * shows and changes only that country's rows; a screen of no country opens when every one of them does.
     *
     * @param Request $request
     * @param Closure $next
     * @param string ...$modules the permissions of `module:a,b,c`: an employee who holds any one of them passes
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string ...$modules): mixed
    {
        if ($this->screens->opens(request: $request, admin: auth('admin')->user(), modules: $modules)) {
            return $next($request);
        }

        ToastMagic::error(translate('access_Denied') . '!');
        if (auth('admin')->check()) {
            return redirect()->route('admin.dashboard.index');
        }
        return back();
    }
}

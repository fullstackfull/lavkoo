<?php

namespace App\Http\Middleware;

use App\Services\Localization\LanguageOfAnAddress;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

class Localization
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        app(LanguageOfAnAddress::class)->openThePageInIt(request: $request);

        if (session()->has('locale')) {
            App::setLocale(session()->get('locale'));
        } elseif (session()->has('local')) {
            App::setLocale(getLanguageCode(country_code: session()->get('local')));
        }
        return $next($request);
    }
}

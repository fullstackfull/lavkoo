<?php

namespace App\Http\Middleware;

use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Binds the countries of the signed-in employee, by which the settlements and the bank lines narrow themselves: one of another country is not found. */
class ScopeStatementsToStaffCountries
{
    public function __construct(private readonly StaffCountryScope $scope)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->scope->bind(request: $request, admin: auth('admin')->user());

        return $next($request);
    }
}

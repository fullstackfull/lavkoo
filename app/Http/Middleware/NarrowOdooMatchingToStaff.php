<?php

namespace App\Http\Middleware;

use App\Services\Odoo\Matching\MatchingScopes;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the countries of the signed-in employee before a page of the matching centre reads anything. The pages take every company through
 * {@see MatchingScopes::visibleById()}, which answers nothing for a company outside them. Before the migration has run there is no page at all.
 */
class NarrowOdooMatchingToStaff
{
    public function __construct(private readonly StaffCountryScope $countries)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(MatchingScopes::isMigrated(), 404);
        $this->countries->bind(request: $request, admin: auth('admin')->user());

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontMarketRows;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Narrows the support tickets of the admin panel to the countries of the signed-in employee: the list through the scope of the model, and a ticket
 * that is opened, answered or closed by its number like one that does not exist. An unmarked ticket is of the default storefront.
 */
class ScopeSupportTicketsToStaffCountries
{
    private const TABLE = 'support_tickets';

    public function __construct(
        private readonly StaffCountryScope $scope,
        private readonly StorefrontMarketRows $marketRows,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $countries = $this->scope->bind(request: $request, admin: auth('admin')->user());
        $named = array_filter([$request->route('id'), $request->input('id')], is_scalar(...));

        abort_if($countries !== null && !$this->marketRows->allRowsBelongTo(table: self::TABLE, ids: array_values($named), countries: $countries), 404);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Staff\StaffCompanyScope;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffGatewayRoutes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps an employee scoped to one country out of the payment-gateway settings screens (D2-08).
 *
 * They held `module:3rd_party_setup` and nothing else, so an employee given one market and that module could read and rewrite the
 * credentials every market takes card payments with. Why the answer for a restricted employee is the whole screen rather than a subset of
 * its rows is {@see StaffGatewayRoutes}: there is one gateway configuration for the installation, and a write to it is a write to every
 * market's merchant account at once.
 *
 * The one screen whose rows DO belong to a market is the gateway accounts of the companies, and there the request is judged by the account it
 * names or by the country it asks for: a gateway account belongs to its country's company, so an employee of that country opens it and an
 * employee of another is answered like for a page that does not exist.
 *
 * It is registered by the controllers themselves, as the other scope middlewares are, and on the administrative actions alone -- so a
 * customer-facing or point-of-sale action that shares a controller with a settings action is not touched by it.
 *
 * A route with NO rule is refused as well. A new action on one of these screens is unreachable to a restricted employee until somebody has
 * decided what it reads; the alternative is a new credential screen that is open by default.
 *
 * While the country scopes are off, and for an employee the scopes do not restrict, it does nothing but let the request through; and while
 * `gcc.staff.gateway_settings.scoped` is off it refuses none of the screens that wait for that switch.
 */
class ScopeGatewaySettingsToStaffCountries
{
    public function __construct(
        private readonly StaffCountryScope $scope,
        private readonly StaffCompanyScope $companies,
        private readonly GatewayAccountRegistry $accounts,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->scope->bind(request: $request, admin: auth('admin')->user()) === null) {
            return $next($request);
        }

        $rule = StaffGatewayRoutes::ruleOf(
            controller: (string) $request->route()->getControllerClass(),
            method: (string) $request->route()->getActionMethod(),
        );

        abort_unless(match ($rule) {
            StaffGatewayRoutes::NONE, StaffGatewayRoutes::OWN_ACCOUNTS => true,
            StaffGatewayRoutes::POSTED_COUNTRY => $this->holdsTheCountry(country: $request->input('country')),
            StaffGatewayRoutes::NAMED_ACCOUNT => $this->holdsTheAccount(id: $request->route('account')),
            default => false,
        }, 404);

        return $next($request);
    }

    private function holdsTheCountry(mixed $country): bool
    {
        return is_string($country) && $this->scope->allows(country: $country);
    }

    private function holdsTheAccount(mixed $id): bool
    {
        $account = is_scalar($id) ? $this->accounts->byId(id: (string) $id) : null;

        return $account !== null && $this->companies->coversTheGatewayAccount(
            country: (string) $account->storefront_country,
            companyId: $account->legal_entity_id,
        );
    }
}

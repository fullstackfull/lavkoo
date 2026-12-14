<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A payment gateway routing rule, narrowed to the markets of the signed-in employee (GCC-14c; D2-06).
 *
 * `payment_routing_rules.storefront` says which SHOP the rule governs, and a rule naming none governs EVERY shop -- that is
 * `PaymentRoutingRule::storefrontMatches()`'s rule, written when the column was added, and the reason this is not
 * {@see StaffCountryMarketRowScope}. That scope reads an unmarked row as the DEFAULT storefront's, because every row of the tables it
 * narrows was made when there was one storefront. Here an unmarked row is not one market's at all: it is a rule that hides or prefers a
 * gateway in all six.
 *
 * So an unmarked rule is SHOWN to a restricted employee rather than hidden, which is the answer `StaffCountryProductRowScope` gives a
 * polymorphic row of another kind: a row with no market has no market to be hidden by. It is also the honest answer here, because such a
 * rule governs the employee's own shop -- hiding it would leave them reading a gateway list they cannot explain. They may not CHANGE it:
 * `StaffMarketplaceRoutes`' `payment_routing.*` parts refuse a rule that governs every market, exactly as they refuse a commission rule
 * that charges every market's sellers.
 *
 * `storefront` is also compared as the column holds it. The destination `country` beside it is free text an address book wrote and is
 * resolved to ISO before it is compared; this one is a key the platform itself offers in a list (`StorefrontResolver::configuredCountries()`),
 * so there is nothing to resolve and a rule naming an unconfigured market belongs to no employee.
 *
 * It does nothing for a request that is not narrowed, which is every request while the staff country scopes are off, every request of a
 * master admin or an unrestricted employee, and every request of the storefront, the apps and the queue -- nothing binds a country there,
 * so the resolver that decides which gateways a shopper is offered is untouched by this and stays `PaymentRoutingService`'s business.
 *
 * An Eloquent scope on purpose, for the reason the product scope is one: Laravel wraps what the query already holds in parentheses before
 * it applies a scope, so a query that ends in an `or` condition can never let another market's rule through.
 */
final class StaffCountryPaymentRoutingScope implements Scope
{
    public function __construct(private readonly string $storefrontColumn = 'storefront')
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $countries = app(StaffCountryScope::class)->boundCountries();

        if ($countries === null) {
            return;
        }

        // Before the column's migration has run, no rule can name a market and every rule governs all six, so there is nothing to narrow
        // and a query naming the column would be the whole screen failing rather than one field being ignored.
        if (!app(StorefrontMarketRows::class)->tableHasAMarketColumnNamed(table: $model->getTable(), column: $this->storefrontColumn)) {
            return;
        }

        $column = $model->qualifyColumn($this->storefrontColumn);

        $builder->where(static function (Builder|QueryBuilder $inner) use ($column, $countries): void {
            $inner->whereNull($column)->orWhere($column, '');

            if ($countries !== []) {
                $inner->orWhereIn($column, $countries);
            }
        });
    }
}

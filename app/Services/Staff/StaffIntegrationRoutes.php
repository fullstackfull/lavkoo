<?php

namespace App\Services\Staff;

use App\Http\Controllers\Admin\Fulfillment\IntegrationCenterController;
use App\Http\Controllers\Admin\Fulfillment\LiveVerificationController;
use App\Http\Controllers\Admin\Fulfillment\M5aznProductsController;
use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Http\Controllers\Admin\Fulfillment\TorodMatchingController;
use App\Http\Controllers\Admin\Accounting\OdooConnectionController;
use App\Http\Controllers\Admin\Accounting\OdooMappingController;
use App\Http\Controllers\Admin\Accounting\OdooOutboxController;
use App\Http\Controllers\Admin\Accounting\OdooReconciliationController;
use App\Http\Controllers\Admin\MyFatoorah\SettingsController as MyFatoorahSettingsController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountController;
use App\Http\Controllers\Admin\SalesChannels\ChannelAccountOperationsController;
use App\Http\Controllers\Admin\SalesChannels\ChannelHubController;
use App\Http\Controllers\Admin\SalesChannels\ChannelInventoryController;
use App\Http\Controllers\Admin\SalesChannels\ChannelListingController;
use App\Http\Controllers\Admin\SalesChannels\ChannelOrderController;
use App\Http\Controllers\Admin\SalesChannels\ChannelProductController;
use App\Http\Controllers\Admin\SalesChannels\ChannelRoutingController;
use App\Http\Controllers\Admin\SalesChannels\ChannelTaxonomyController;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The INTEGRATION screens of slice 6 that a staff country scope covers (GCC-14c; G-08, G-09): the sales channels (the channel listings, our
 * products put on a channel, the stock a channel holds, the unified orders, the routing rules and everything that calls a marketplace), the
 * fulfilment providers (the provider shipments, M5azn's catalogue, the Torod point-of-sale matching) and the payment-gateway monitor.
 *
 * `ScopeIntegrationsToStaffCountries` reads the rule of the action for an employee who is restricted to some countries, and a route with NO
 * rule is REFUSED to that employee rather than let through. The operational costs are the other half of the slice and are
 * `StaffCostRoutes`.
 *
 * What is different here from the five slices before it, and what made the slice wait: these screens use ROUTE MODEL BINDING
 * (`SalesChannelAccount $account`, `ChannelListingDraft $draft`, `InventoryLocation $location`, `FulfillmentRoutingRule $rule`), and
 * `SubstituteBindings` runs in the `web` group BEFORE a controller's own middleware -- so `$request->route('account')` hands back the MODEL.
 * `StaffRouteIds::one()` now reads a bound model's key, which is the whole of the enabling change.
 *
 * Which thing carries the market is not the same on every screen, and the product is the WRONG answer on the ones that look most like it:
 *
 *  - a CHANNEL LISTING belongs to its ACCOUNT, not to the product it points at. `sales_channel_product_mappings.product_id` is nullable and
 *    is null for exactly the rows the screen exists for -- an unlinked listing waiting for somebody to say which of our products it is -- so
 *    a product rule would hide the whole job from every restricted employee. An account sells in one market (`ChannelAccountCountry`), and
 *    one whose settings name no country belongs to no market and is refused, the answer an order with no line gets;
 *  - LINKING a listing to a product is judged by BOTH: the listing's account and the posted product. That is the real security property of
 *    this screen -- a Kuwait employee must not be able to attach a Saudi product to a Kuwait channel listing and start publishing its price
 *    and stock to a marketplace;
 *  - a CHANNEL ORDER (`external_order_mappings`) belongs to its account too: its `order_id` is nullable until we take responsibility for
 *    fulfilling it, so the account is the key it always has;
 *  - a LISTING DRAFT (`channel_listing_drafts.product_id`, not nullable) is one of OUR products going out, so it follows the product;
 *  - a PROVIDER SHIPMENT (`provider_fulfillments.order_id`) is a shipment of an order, so it follows the order, as slice 5's fulfilments do;
 *  - a WAREHOUSE is judged by its own market (`inventory_locations.storefront_country`), which is what `coversEveryInventoryLocation()` was
 *    built for in slice 5 and had no caller for until here;
 *  - a ROUTING RULE is judged by the product or the country it names, and a rule that names neither decides for every market, so it stays on
 *    the list -- it has no market to be hidden by -- and every write of it is refused. That is the rule a global commission rule follows.
 *
 * Several screens are settled by a REFUSAL (`unavailable`, the vocabulary slices 3, 4 and 5 use), each for a reason that is a fact about
 * the data and not a preference:
 *
 *  - the M5AZN catalogue and the TOROD matching are one provider's own catalogue with no market column at all, and what they import or match
 *    becomes a product of the DEFAULT storefront. So they belong to the default market and to no other (`default_market`), which is a
 *    refusal for every employee who does not hold it rather than a narrowing;
 *  - the PAYMENT-GATEWAY MONITOR (MyFatoorah) lists payment ATTEMPTS, and an attempt names a `payment_request_id` and not an order -- the
 *    order does not exist yet when the attempt is made. So no attempt can be told apart by market, while the actions on that screen
 *    REFUND money and re-run webhooks. Every action is refused to a restricted employee rather than letting an employee of one market take
 *    money back on another market's payment;
 *  - the PROVIDER API LOGS are the provider's traffic for the whole platform;
 *  - the INTEGRATION CENTER hub holds a provider's one connection for the whole installation -- its credentials, its webhook secret,
 *    its field maps and its syncs -- and its readiness report counts the products assigned to the provider in every market. The four
 *    screens that hang off it were scoped when the slice was written and the hub itself was not, so until this it was the one way a
 *    restricted employee reached a provider's settings form and rotated its webhook secret;
 *  - ODOO, the fourth of the four, for the reason its own comment below gives.
 */
final class StaffIntegrationRoutes
{
    /** @var array<class-string, array<string, list<string>>> */
    private const RULES = [
        // The hub and the account pages themselves (H2-06): what slice 6 narrowed first was the rows OF an account -- the listings, the
        // orders, the operations -- while the accounts were listed and edited by every employee of every market. The list is narrowed by
        // the model scope; each page and each switch is judged by the account it names.
        ChannelHubController::class => [
            'index' => ['list'],
        ],
        ChannelAccountController::class => [
            'create' => ['none'],
            'store' => ['account.posted'],
            'show' => ['account.route:account'],
            'update' => ['account.route:account'],
            'toggle' => ['account.route:account'],
            'capability' => ['account.route:account'],
            'approval' => ['account.route:account'],
            'writes' => ['account.route:account'],
            'dryRun' => ['account.route:account'],
        ],
        // The channel listings the marketplaces sent us, and the one screen where our product is chosen for one.
        ChannelProductController::class => [
            'index' => ['list'],
            'productSearch' => ['list'],
            'link' => ['listing.route:mapping', 'product.input:product_id'],
            'acceptSuggestion' => ['listing.route:mapping'],
            'ignore' => ['listing.route:mapping'],
            'unignore' => ['listing.route:mapping'],
            'settings' => ['listing.route:mapping'],
            'fulfilmentMode' => ['listing.route:mapping'],
        ],
        // Putting one of OUR products on a channel: the product and the account at the start, the draft from then on.
        ChannelListingController::class => [
            'show' => ['product.route:product'],
            'draft' => ['product.route:product', 'account.route:account'],
            'clearance' => ['draft.route:draft'],
            'withdraw' => ['draft.route:draft'],
            'check' => ['draft.route:draft'],
            'identify' => ['draft.route:draft'],
            'chooseCatalogItem' => ['draft.route:draft'],
            'follow' => ['draft.route:draft'],
            'publish' => ['draft.route:draft'],
        ],
        // The stock a channel holds, by warehouse.
        ChannelInventoryController::class => [
            'index' => ['list'],
            'channels' => ['location.route:location'],
        ],
        // The unified orders of every channel.
        ChannelOrderController::class => [
            'index' => ['list'],
            'show' => ['channel_order.route:mapping'],
            'route' => ['channel_order.route:mapping'],
            'dispatchToProvider' => ['channel_order.route:mapping'],
            'linkShipment' => ['channel_order.route:mapping'],
            'unlinkShipment' => ['channel_order.route:mapping'],
            'notify' => ['channel_order.route:mapping'],
        ],
        // The routing rules. Only a rule that names a product or a country belongs to a market.
        ChannelRoutingController::class => [
            'index' => ['none'],
            'store' => ['routing_rule.posted'],
            'update' => ['routing_rule.route:rule', 'routing_rule.posted'],
            'toggle' => ['routing_rule.route:rule'],
        ],
        // The taxonomy map. A row names the market it is for, so it is judged by that market; one that names NONE says what every
        // market's listings are sent as, which is not a thing one market's employee decides -- the rule a global routing rule follows.
        // The list is not narrowed, like the routing rules list beside it: a mapping is nobody's personal data and the writes are what
        // this scope is here for.
        ChannelTaxonomyController::class => [
            'index' => ['none'],
            'store' => ['taxonomy_mapping.posted'],
            'forget' => ['taxonomy_mapping.route:mapping'],
        ],
        // Everything that CALLS a marketplace: each one is an account's connection, so each is judged by the account's market.
        ChannelAccountOperationsController::class => [
            'test' => ['account.route:account'],
            'sync' => ['account.route:account'],
            'publish' => ['account.route:account'],
            'webhook' => ['account.route:account'],
            'listWebhooks' => ['account.route:account'],
            'lookup' => ['account.route:account'],
            'addGroupMembers' => ['account.route:account'],
        ],
        // The shipments a fulfilment provider is carrying for us: each is a shipment of one order.
        ProviderFulfillmentController::class => [
            'index' => ['list:' . StaffCountryScope::SUBJECT_PROVIDER_FULFILLMENTS],
            'show' => ['fulfillment.route:id'],
            'action' => ['fulfillment.route:id'],
            'label' => ['fulfillment.route:id'],
            'logs' => ['unavailable'],
        ],
        // The read-only checks run against a fulfilment provider, and the evidence file they leave. A provider connection is the
        // installation's one account with that courier, so a run names no market -- and the file names the ORDERS the checks tried, of
        // whatever market they happened to be. `ProviderFulfillmentController::logs` is refused for the same reason (G-10, G-16).
        LiveVerificationController::class => [
            'run' => ['unavailable'],
            'download' => ['unavailable'],
        ],
        // The Integration Center itself: the hub that holds a provider's CONNECTION. There is one connection per provider for the whole
        // installation -- one set of credentials, one webhook secret, one field map, one sync -- so there is nothing here to tell apart by
        // market, and the readiness report counts the products assigned to the provider across EVERY market. The four screens that hang off
        // this hub (M5azn's catalogue, the Torod matching, the provider shipments and the live verification) each carry this middleware
        // already; the hub did not, so an employee restricted to one market reached the settings form, the webhook-secret rotation, the
        // syncs, the field maps and the platform's provider logs. Refused, as the Odoo connection below is refused and for the same reason.
        IntegrationCenterController::class => [
            'index' => ['unavailable'],
            'show' => ['unavailable'],
            'update' => ['unavailable'],
            'test' => ['unavailable'],
            'rotateSecret' => ['unavailable'],
            'sync' => ['unavailable'],
            'fieldMapSample' => ['unavailable'],
            'fieldMapSave' => ['unavailable'],
            'confirmInvoiceRoundTrip' => ['unavailable'],
            'withdrawInvoiceRoundTrip' => ['unavailable'],
        ],
        // M5azn's own catalogue: no market column, and an import becomes a product of the default storefront.
        M5aznProductsController::class => [
            'index' => ['default_market'],
            'import' => ['default_market'],
            'importAll' => ['default_market'],
        ],
        // The Torod point-of-sale matching: the same, and its city decisions are the default storefront's address catalogue.
        TorodMatchingController::class => [
            'index' => ['default_market'],
            'approve' => ['default_market'],
            'retire' => ['default_market'],
            'stock' => ['default_market'],
            'push' => ['default_market'],
            'productSearch' => ['default_market'],
            'alias' => ['default_market'],
            'citySearch' => ['default_market'],
            'internalCitySearch' => ['default_market'],
            'approveCity' => ['default_market'],
            'rejectCity' => ['default_market'],
            'retireCity' => ['default_market'],
            'discoverCity' => ['default_market'],
        ],
        // The payment-gateway monitor: an attempt names a payment request and not an order, and the actions refund money.
        MyFatoorahSettingsController::class => [
            'index' => ['unavailable'],
            'update' => ['unavailable'],
            'testConnection' => ['unavailable'],
            'refreshMethods' => ['unavailable'],
            'reconcile' => ['unavailable'],
            'reverify' => ['unavailable'],
            'confirmNeverCreated' => ['unavailable'],
            'rerunHook' => ['unavailable'],
            'refund' => ['unavailable'],
            'markRefundExecuted' => ['unavailable'],
        ],
        // Odoo (G1-12, the fourth of the four): the cost ledger's settled figures go to ONE Odoo instance, with one connection, one chart
        // of accounts, one posting outbox and one reconciliation. None of it can be told apart by market -- there is no per-market
        // connection to narrow to -- so an employee restricted to a market is REFUSED here rather than shown the platform's own
        // integration, which is what `unavailable` means and what the gateway monitor above already answers. An unrestricted employee
        // reaches every screen exactly as before: the middleware returns before it reads a rule when nothing narrows the request.
        //
        // Until this, these routes were in no staff route map at all and carried no scope middleware, so an employee of one market
        // reached every entity's Odoo connection, its API key form and its posting outbox.
        OdooConnectionController::class => [
            'index' => ['unavailable'],
            'settings' => ['unavailable'],
            'key' => ['unavailable'],
            'test' => ['unavailable'],
        ],
        OdooMappingController::class => [
            'index' => ['unavailable'],
            'read' => ['unavailable'],
            'store' => ['unavailable'],
            'approve' => ['unavailable'],
            'unapprove' => ['unavailable'],
            'destroy' => ['unavailable'],
        ],
        OdooOutboxController::class => [
            'index' => ['unavailable'],
            'drain' => ['unavailable'],
            'found' => ['unavailable'],
            'closed' => ['unavailable'],
        ],
        OdooReconciliationController::class => [
            'index' => ['unavailable'],
            'build' => ['unavailable'],
        ],
    ];

    /** @return list<class-string> the controllers whose actions a staff country scope covers among the integrations of slice 6 */
    public static function controllers(): array
    {
        return array_keys(self::RULES);
    }

    /** @return array<string, list<string>> */
    public static function rulesOf(string $controller): array
    {
        return self::RULES[ltrim($controller, '\\')] ?? [];
    }

    /** @return list<string>|null */
    public static function ruleOf(string $controller, string $method): ?array
    {
        return self::rulesOf(controller: $controller)[$method] ?? null;
    }

    /**
     * What a part of a rule says this request names, as a claim the scope can answer: the products, the orders, the warehouses or the
     * channel accounts it must cover, and whether it needs the default storefront's market.
     *
     * @return array{products?: list<int>, orders?: list<int>, locations?: list<int>, accounts?: list<int>, countries?: list<string>, default_market?: bool}|null
     *         null when the part asks for something that cannot be told apart by market, names a row that does not exist, or is a part
     *         nobody understands
     */
    public static function claimOf(Request $request, string $part): ?array
    {
        if ($part === 'none' || $part === 'list' || str_starts_with($part, 'list:')) {
            return [];
        }

        if ($part === 'unavailable') {
            return null;
        }

        if ($part === 'default_market') {
            return ['default_market' => true];
        }

        [$subject, $where] = array_pad(explode('.', $part, 2), 2, '');

        if ($where === 'posted') {
            return match ($subject) {
                'routing_rule' => self::marketOfARoutingRule(productId: $request->input('product_id'), country: $request->input('country')),
                'taxonomy_mapping' => self::marketOfATaxonomyMapping(market: $request->input('market')),
                'account' => self::marketOfADescribedAccount(request: $request),
                default => null,
            };
        }

        [$kind, $name] = array_pad(explode(':', $where, 2), 2, '');
        $optional = str_ends_with($name, '?');
        $name = rtrim($name, '?');

        if ($name === '' || !in_array($kind, ['route', 'input'], true)) {
            return null;
        }

        $value = $kind === 'route' ? $request->route($name) : $request->input($name);

        if ($optional && StaffRouteIds::blank(value: $value)) {
            return [];
        }

        $id = StaffRouteIds::one(value: $value);

        if ($id === null) {
            return null;
        }

        return match ($subject) {
            'product' => ['products' => $id],
            'order' => ['orders' => $id],
            'location' => ['locations' => $id],
            'account' => ['accounts' => $id],
            'listing' => self::accountOfARow(table: 'sales_channel_product_mappings', rowId: $id[0]),
            'channel_order' => self::accountOfARow(table: 'external_order_mappings', rowId: $id[0]),
            'draft' => self::productOfARow(table: 'channel_listing_drafts', rowId: $id[0]),
            'fulfillment' => self::orderOfARow(table: 'provider_fulfillments', rowId: $id[0]),
            'routing_rule' => self::marketOfARoutingRuleRow(ruleId: $id[0]),
            'taxonomy_mapping' => self::marketOfATaxonomyMappingRow(mappingId: $id[0]),
            default => null,
        };
    }

    /**
     * What a rule says a screen LISTS through the ORDER its rows belong to. A part that says `list` alone names no subject: the rows the
     * model scopes narrow -- a channel listing by its account, a draft and a cost layer by their product, a warehouse by its own market --
     * are narrowed as soon as the request is bound, so nothing has to ask for them.
     *
     * @param list<string> $rule
     * @return list<string>
     */
    public static function subjectsOf(array $rule): array
    {
        return array_values(array_map(
            static fn (string $part): string => substr($part, strlen('list:')),
            array_filter($rule, static fn (string $part): bool => str_starts_with($part, 'list:'))
        ));
    }

    /**
     * The market an account the CREATE form describes would sell in (H2-06), asked of the same rule that reads a stored account's market
     * so that the two cannot disagree -- there is no row yet to ask about.
     *
     * An account whose market cannot be told is refused to a restricted employee rather than created: such an account belongs to no market
     * and so to no restricted employee, so creating one would be creating a row its own author could not open again. An unrestricted
     * employee is never asked this question.
     *
     * @return array{countries: list<string>}|null
     */
    private static function marketOfADescribedAccount(Request $request): ?array
    {
        $country = app(ChannelAccountCountry::class)->ofDescribed(
            (string) $request->input('channel'),
            (array) $request->input('settings', []),
        );

        return $country === null ? null : ['countries' => [$country]];
    }

    /** @return array{accounts: list<int>}|null null when the row is gone, so a restricted employee is answered as for something that does not exist */
    private static function accountOfARow(string $table, int $rowId): ?array
    {
        $accountId = DB::table($table)->where('id', $rowId)->value('account_id');

        return $accountId === null ? null : ['accounts' => [(int) $accountId]];
    }

    /** @return array{products: list<int>}|null */
    private static function productOfARow(string $table, int $rowId): ?array
    {
        $productId = DB::table($table)->where('id', $rowId)->value('product_id');

        return $productId === null ? null : ['products' => [(int) $productId]];
    }

    /** @return array{orders: list<int>}|null */
    private static function orderOfARow(string $table, int $rowId): ?array
    {
        $orderId = DB::table($table)->where('id', $rowId)->value('order_id');

        return $orderId === null ? null : ['orders' => [(int) $orderId]];
    }

    /** @return array{products: list<int>}|array{countries: list<string>}|null */
    private static function marketOfARoutingRuleRow(int $ruleId): ?array
    {
        $rule = DB::table('fulfillment_routing_rules')->where('id', $ruleId)->first(['product_id', 'country']);

        return $rule === null ? null : self::marketOfARoutingRule(productId: $rule->product_id, country: $rule->country);
    }

    /**
     * The market a routing rule decides for: the product it names, or the country it names. A rule that names NEITHER decides where every
     * market's parcels go, so a restricted employee may not write it -- the rule a global commission rule follows, for the same reason.
     *
     * A rule naming a country is read as the market of that country, which is what the dispatcher does with it. `country` is the ISO code of
     * the destination, so a rule for Kuwait is a Kuwait employee's to change and nobody else's.
     *
     * @return array{products: list<int>}|array{countries: list<string>}|null
     */
    /**
     * The market a taxonomy mapping is for: the market it names. A mapping that names NONE is the answer for every market, so it resolves
     * to no claim an employee of one market can make and is refused -- the same reading `marketOfARoutingRule()` gives a rule that names
     * neither a product nor a country.
     *
     * @return array{countries: list<string>}|null
     */
    private static function marketOfATaxonomyMapping(mixed $market): ?array
    {
        $code = strtoupper(trim((string) ($market ?? '')));

        return $code === '' ? null : ['countries' => [$code]];
    }

    /** The market of a recorded mapping. A row that is not there, on an installation whose migration has not run, is refused. */
    private static function marketOfATaxonomyMappingRow(int|string $mappingId): ?array
    {
        if (!Schema::hasTable('channel_taxonomy_mappings')) {
            return null;
        }

        return self::marketOfATaxonomyMapping(
            market: DB::table('channel_taxonomy_mappings')->where('id', $mappingId)->value('market'),
        );
    }

    private static function marketOfARoutingRule(mixed $productId, mixed $country): ?array
    {
        if (!StaffRouteIds::blank(value: $productId)) {
            $id = StaffRouteIds::one(value: $productId);

            return $id === null ? null : ['products' => $id];
        }

        $code = strtoupper(trim((string) ($country ?? '')));

        return $code === '' ? null : ['countries' => [$code]];
    }
}

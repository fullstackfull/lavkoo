<?php

namespace App\Services\Payments;

use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\RoadsOfAccounts;
use App\Services\Fulfillment\Decision\Data\GoodsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderRouteSupport;
use App\Services\Shipping\DestinationCountryCode;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which ways of paying an order's ROUTE allows, and whether a courier on that route can take cash (D2-06, D2-18).
 *
 * Nothing in this application compared a way of paying with where the parcel is going. `PaymentRoutingRule` judges the DESTINATION, the
 * amount and the shop -- three facts a rule an operator typed names -- and a route is the pair: which market the goods leave and which
 * country they arrive in. The two are not the same question, and one of them has an answer nobody may type, because it is in a courier
 * contract: whether cash can be collected at the far end.
 *
 * **The defect it closes, which has no other guard.** `CheckoutCodGuard` refuses cash on delivery for a basket whose cash would be split
 * between two collectors, and that is the only thing between cash on delivery and a cross-border order. So a Saudi shop selling into
 * Kuwait could take a cash-on-delivery order whose courier carries parcels across that border and banks cash in neither country: the
 * parcel is delivered, the money is handed to nobody, and the seller is owed it by a carrier with no arrangement to pay it.
 * {@see ProviderRouteSupport::collectsCashOn()} already holds that fact, declared per provider and refused by default on any route that
 * is not the provider's own domestic one -- and until now NOTHING ASKED IT. This asks it.
 *
 * **Two rules, and they apply to different orders:**
 *
 *  - a CROSS-BORDER order may use only the ways of paying its route declares ({@see METHOD_NOT_ON_THIS_ROUTE}). An undeclared route
 *    allows none, which is the same deny-by-default `ProviderRouteSupport` and `CrossBorderPolicy` ship with and the only safe answer
 *    for a question whose answer lives in a merchant agreement. Which methods a cross-border order may use is the owner's open decision
 *    on D2-06, so the declaration ships EMPTY rather than guessed at;
 *  - CASH ON DELIVERY, on any order, needs a courier that collects cash on the route ({@see COURIER_CANNOT_COLLECT_CASH}). A line with
 *    no provider is the shop's OWN delivery, which collects cash inside its own country and does not cross a border, so it is allowed
 *    domestically and refused abroad. A domestic order is therefore unchanged unless an operator has declared cash routes of their own
 *    that leave it out, which is their declaration and not this class's guess.
 *
 * **A LOCAL order is never refused for the first rule, and that is deliberate.** Every order this platform has ever taken is local, the
 * declaration is empty, and a deny-by-default list applied to local orders would refuse every payment there is.
 *
 * **IT SHIPS OFF** (`gcc.payments.route_methods.enabled`). Off, it answers null before reading anything, so not one query is made and
 * every surface behaves exactly as it does today. Switching it on is a commercial decision about which markets may be paid for how, and
 * it needs the owner's list; a shipped installation has no cross-border order to judge in any case, because `CrossBorderPolicy` ships
 * closed.
 */
#[Singleton]
final class PaymentMethodsOnTheRoute
{
    /** A way of paying that this route does not allow. */
    public const METHOD_NOT_ON_THIS_ROUTE = 'payment_method_not_allowed_on_this_route';

    /** Cash on delivery where no courier on the route banks the cash. */
    public const COURIER_CANNOT_COLLECT_CASH = 'payment_courier_cannot_collect_cash_on_this_route';

    public const CASH_ON_DELIVERY = 'cash_on_delivery';

    /** Any country, on either side of a declared pair, and any method in a declared list. */
    private const ANY = '*';

    public function __construct(private readonly RoadsOfAccounts $roads)
    {
    }

    public static function isAsked(): bool
    {
        return (bool) config('gcc.payments.route_methods.enabled', false);
    }

    /**
     * Why this way of paying is not available for the basket about to be checked out, or null when it is.
     *
     * @param list<int|string> $cartGroupIds the cart groups that will become orders
     */
    public function refusalForCheckout(array $cartGroupIds, ?string $destination, string $method): ?string
    {
        if (!self::isAsked()) {
            return null;
        }

        return $this->refusalForLines(lines: $this->cartLinesOf($cartGroupIds), destination: $destination, method: $method);
    }

    /**
     * The same question asked of an ORDER that already exists: the markets of the products on its lines and the country of the address
     * copy it keeps.
     *
     * The payment of an order is started after the order is known, and a cross-border payment has to use a method its route allows
     * (D2-18) whichever surface started it.
     */
    public function refusalForOrder(int|string|null $orderId, string $method): ?string
    {
        if (!self::isAsked() || $orderId === null) {
            return null;
        }

        return $this->refusalForLines(
            lines: $this->orderLinesOf($orderId),
            destination: $this->destinationOfOrder($orderId),
            method: $method,
        );
    }

    /**
     * The decision for one route, for a caller that already holds it.
     *
     * @param list<GoodsOfAnAccount|string|null> $providers the carrier of each line, or the account where the shop wrote accounts down; null is the shop's own delivery
     */
    public function refusalForRoute(string $method, ?string $source, ?string $destination, array $providers): ?string
    {
        if (!self::isAsked()) {
            return null;
        }

        $from = DestinationCountryCode::of($source);
        $to = DestinationCountryCode::of($destination);

        // Nobody said where this leaves from or where it is going. Refusing a payment on that would refuse every panel, queue and
        // console caller, and the destination is judged by the shipping engine, which has its own refusal for an unknown one.
        if ($from === null || $to === null) {
            return null;
        }

        if ($from !== $to && !$this->routeAllows(method: $method, from: $from, to: $to)) {
            return self::METHOD_NOT_ON_THIS_ROUTE;
        }

        if (strtolower(trim($method)) === self::CASH_ON_DELIVERY && !$this->cashCanBeCollected(from: $from, to: $to, providers: $providers)) {
            return self::COURIER_CANNOT_COLLECT_CASH;
        }

        return null;
    }

    /**
     * Every line is judged, and the FIRST refusal is the answer.
     *
     * A basket of one market is what the platform allows (D1-02), so in practice there is one route; a basket that somehow spans two is
     * refused for either of them rather than for whichever happened to be read last.
     *
     * @param list<object> $lines
     */
    private function refusalForLines(array $lines, ?string $destination, string $method): ?string
    {
        if ($lines === []) {
            return null;
        }

        $default = StorefrontResolver::fromConfig()->defaultCountry();
        $carried = array_filter($lines, static fn (object $line): bool => $line->provider !== null);
        $supplied = $this->roads->whoSupplies(array_map(static fn (object $line): array => [
            'provider' => (string) $line->provider, 'product' => (int) ($line->product_id ?? 0), 'variant' => (string) ($line->variant ?? ''), 'market' => DestinationCountryCode::of($line->source) ?? $default,
        ], $carried));
        $byRoute = [];

        foreach ($lines as $key => $line) {
            $source = DestinationCountryCode::of($line->source) ?? $default;
            $byRoute[$source][] = $supplied[$key] ?? ($line->provider === null ? null : (string) $line->provider);
        }

        foreach ($byRoute as $source => $providers) {
            $refusal = $this->refusalForRoute(method: $method, source: (string) $source, destination: $destination, providers: $providers);

            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
    }

    /** Whether the declaration allows this method out of this country into that one. */
    private function routeAllows(string $method, string $from, string $to): bool
    {
        $wanted = strtolower(trim($method));

        if ($wanted === '') {
            return false;
        }

        foreach ((array) config('gcc.payments.route_methods.routes', []) as $route => $methods) {
            [$declaredFrom, $declaredTo] = $this->pair((string) $route);

            if ($declaredFrom === null || !$this->matches($declaredFrom, $from) || !$this->matches($declaredTo, $to)) {
                continue;
            }

            foreach ((array) $methods as $declaredMethod) {
                $declared = strtolower(trim((string) $declaredMethod));

                if ($declared === self::ANY || $declared === $wanted) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether the cash of this basket could actually be banked.
     *
     * EVERY carrier has to be able to, not one of them: a basket whose cash is collected by two couriers and banked by one leaves the
     * other half of the money with nobody, which is the same failure {@see \App\Services\Fulfillment\CheckoutCodGuard} refuses a split
     * basket for.
     *
     * @param list<GoodsOfAnAccount|string|null> $providers
     */
    private function cashCanBeCollected(string $from, string $to, array $providers): bool
    {
        foreach ($providers as $provider) {
            // The shop's own delivery: its driver collects cash inside its own country, and does not cross a border.
            if ($provider === null) {
                if ($from !== $to) {
                    return false;
                }

                continue;
            }

            if (!($provider instanceof GoodsOfAnAccount ? $this->roads->takesCash($provider, $to) : ProviderRouteSupport::collectsCashOn($provider, $from, $to))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The checked lines of these cart groups: the market the goods leave and the carrier that would take them.
     *
     * Read here rather than borrowed from `ShippingEligibility`, whose own reader is private and belongs to the shipping engine: this is
     * the same two columns, asked for a different decision, and the scoped read is through the same helper so an employee restricted to
     * one market cannot change which lines are judged.
     *
     * @param list<int|string> $cartGroupIds
     * @return list<object>
     */
    private function cartLinesOf(array $cartGroupIds): array
    {
        if ($cartGroupIds === [] || !Schema::hasTable('carts') || !Schema::hasTable('products')) {
            return [];
        }

        $query = DB::table('carts')
            ->join('products', 'products.id', '=', 'carts.product_id')
            ->whereIn('carts.cart_group_id', $cartGroupIds)
            ->where('carts.is_checked', 1);

        return StorefrontCatalog::restrictJoinedProducts(query: $query)->get($this->lineColumns(table: 'carts'))->all();
    }

    /**
     * @return list<object>
     */
    private function orderLinesOf(int|string $orderId): array
    {
        if (!Schema::hasTable('order_details') || !Schema::hasTable('products')) {
            return [];
        }

        return DB::table('order_details')
            ->join('products', 'products.id', '=', 'order_details.product_id')
            ->where('order_details.order_id', $orderId)
            ->get($this->lineColumns(table: 'order_details'))
            ->all();
    }

    /** @return list<mixed> */
    private function lineColumns(string $table): array
    {
        return [
            ...(DecisionRecords::began() ? [$table . '.product_id as product_id', $table . '.variant as variant'] : []),
            Schema::hasColumn('products', StorefrontCatalog::COLUMN)
                ? 'products.' . StorefrontCatalog::COLUMN . ' as source'
                : DB::raw('NULL as source'),
            Schema::hasColumn('products', 'fulfillment_provider')
                ? 'products.fulfillment_provider as provider'
                : DB::raw('NULL as provider'),
        ];
    }

    /** The country an order is going to, out of the address copy the order keeps, which is the address as it was that day. */
    private function destinationOfOrder(int|string $orderId): ?string
    {
        if (!Schema::hasTable('orders')) {
            return null;
        }

        $stored = DB::table('orders')->where('id', $orderId)->value('shipping_address_data');
        $address = is_string($stored) ? json_decode($stored, associative: true) : null;

        return is_array($address) ? DestinationCountryCode::of($address['country'] ?? null) : null;
    }

    /** @return array{0: ?string, 1: ?string} the two halves of a `SOURCE:DESTINATION` pair, or nulls when it is not one */
    private function pair(string $route): array
    {
        $halves = explode(':', $route);

        if (count($halves) !== 2) {
            return [null, null];
        }

        $from = strtoupper(trim($halves[0]));
        $to = strtoupper(trim($halves[1]));

        return $from === '' || $to === '' ? [null, null] : [$from, $to];
    }

    private function matches(string $declared, string $country): bool
    {
        return $declared === self::ANY || $declared === $country;
    }
}

<?php

namespace Tests\Feature\Fulfillment;

use App\Services\Shipping\CrossBorderRouteRate;
use App\Services\Shipping\DestinationShippingCost;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * The route rate reaching the basket it is about (H1-07's remaining half).
 *
 * `CrossBorderRouteRate` was built with its own table, its three decimals and its decimal arithmetic, and it had **no caller anywhere in
 * `app/`**: a route rate nobody asks is a rate nobody charges. That is the same shape this programme has already paid for twice -- a
 * capability register only a report consulted, a cross-border refusal written for a path with no caller -- and the card's own words were
 * "deferred to verification: wiring it into the checkout surfaces".
 *
 * The caller is `DestinationShippingCost::quoteFor()`, which is where it belongs rather than at the two surfaces: that service exists
 * BECAUSE the website and the app were charging the same basket two different figures, and two call sites are two chances to differ
 * again. Wiring it there means the REST shipping-method answer and the website's checkout are told the same figure by construction.
 *
 * **A route is more specific than a destination**, which is why it is asked first: Riyadh to Kuwait City and Kuwait City to Riyadh are two
 * prices, from two warehouses, in two currencies, and a zone that rates "Kuwait" cannot tell them apart.
 *
 * Everything else charges exactly what it charges today, and the cases below are mostly about that: the switch off, no address, a market
 * shipping to itself, a row typed in another currency, a basket outside every band, and a storefront with no money of its own.
 */
class ABasketOnACrossBorderRouteIsChargedItsRouteTest extends ApiAddressTestCase
{
    use BuildsStorefrontCatalog;

    private const GROUP = 'route-group';

    private const METHOD_COST = 7.0;

    private const METHOD_ID = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->runStorefrontCountryMigration();
        // The column the basket's weight is read from (H1-03), added by its own migration and empty on every product that exists.
        (require database_path('migrations/2026_12_20_100100_add_customs_facts_to_products_table.php'))->up();

        (require database_path('migrations/2027_02_04_100000_create_cross_border_shipping_rates_table.php'))->up();
        app(CrossBorderRouteRate::class)->forget();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.shipping.cross_border_rates.enabled' => true,
        ]);

        // The market's own money has to be ACTIVE for a storefront to trade in it (`StorefrontCurrency::inForce`), and a row typed in
        // dinars is not an answer for a storefront trading in anything else -- which is one of the cases below.
        if (Schema::hasTable('currencies')) {
            DB::table('currencies')->updateOrInsert(
                ['code' => 'KWD'],
                ['name' => 'Kuwaiti Dinar', 'symbol' => 'KWD', 'exchange_rate' => 0.307, 'status' => 1],
            );
        }

        $this->aSaudiBasket();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(CrossBorderRouteRate::TABLE);

        parent::tearDown();
    }

    /** One line of Saudi goods, worth 100, weighing a kilogram. The SOURCE of the route is the market the products belong to. */
    private function aSaudiBasket(): void
    {
        DB::table('products')->insert([
            'id' => 7700, 'name' => 'A parcel', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 5,
            'storefront_country' => 'SA', 'weight_grams' => 1000,
        ]);
        DB::table('carts')->insert([
            'customer_id' => 1, 'is_guest' => 0, 'cart_group_id' => self::GROUP, 'product_id' => 7700, 'quantity' => 1,
            'price' => 100, 'discount' => 0, 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $row */
    private function aRouteRate(array $row): int
    {
        $id = DB::table(CrossBorderRouteRate::TABLE)->insertGetId($row + [
            'source' => 'SA',
            'destination' => 'KW',
            'currency' => 'KWD',
            'min_weight' => 0,
            'min_order_value' => 0,
            'base_cost' => 0,
            'per_kg_cost' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(CrossBorderRouteRate::class)->forget();

        return (int) $id;
    }

    /** The platform-wide zone setting, written the way `getWebConfig` reads it. */
    private function theZoneSetting(int $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'zone_wise_shipping'], ['value' => (string) $on]);
        clearWebConfigCacheKeys();
    }

    /** An address in the destination market, by the name this platform stores. */
    private function anAddressIn(string $country): int
    {
        return (int) DB::table('shipping_addresses')->insertGetId([
            'customer_id' => 1, 'is_guest' => 0, 'contact_person_name' => 'A customer', 'address_type' => 'home',
            'address' => 'A street', 'city' => 'A city', 'zip' => '00000', 'phone' => '0500000000', 'country' => $country,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * What the shipping quote comes back as, with the Kuwaiti storefront's money in force.
     *
     * `within()` is how a process that is not serving a storefront request names the market it is working in -- the panels use it, and a
     * PHPUnit process is such a caller. Without it the currency in force is the platform's own and a row typed in dinars is not an answer,
     * which is one of the cases below.
     *
     * @return array{cost: float, source: ?string}
     */
    private function theQuoteFor(?int $addressId, ?string $inTheMoneyOf = 'KW'): array
    {
        $ask = fn (): array => app(DestinationShippingCost::class)->quoteFor(
            self::GROUP,
            self::METHOD_COST,
            $addressId,
            self::METHOD_ID,
        );

        return $inTheMoneyOf === null ? $ask() : app(StorefrontCurrency::class)->within(country: $inTheMoneyOf, callback: $ask);
    }

    // ---- the dormant states, which are every shop today -------------------------------------------------------

    public function test_with_the_switch_off_the_basket_is_charged_the_methods_own_cost(): void
    {
        config(['gcc.shipping.cross_border_rates.enabled' => false]);
        app(CrossBorderRouteRate::class)->forget();
        $this->aRouteRate(['base_cost' => '5.250']);

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Kuwait')),
            'a route rate was charged while the switch is off, so a basket would cost something different before anybody turned it on',
        );
    }

    public function test_with_no_table_at_all_the_basket_is_charged_the_methods_own_cost(): void
    {
        Schema::dropIfExists(CrossBorderRouteRate::TABLE);
        app(CrossBorderRouteRate::class)->forget();

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Kuwait')),
        );
    }

    public function test_a_basket_with_no_address_yet_is_charged_the_methods_own_cost(): void
    {
        $this->aRouteRate(['base_cost' => '5.250']);

        $this->assertSame(['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID], $this->theQuoteFor(null));
    }

    public function test_a_storefront_with_no_money_of_its_own_is_charged_the_methods_own_cost(): void
    {
        $this->aRouteRate(['base_cost' => '5.250']);

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Kuwait'), inTheMoneyOf: null),
            'a row typed in dinars was charged to a storefront trading in the platform\'s own money',
        );
    }

    // ---- the route itself -------------------------------------------------------------------------------------

    public function test_a_basket_on_a_route_with_a_rate_is_charged_that_rate_and_says_so(): void
    {
        $id = $this->aRouteRate(['base_cost' => '2.000', 'per_kg_cost' => '0.250']);

        $this->assertSame(
            ['cost' => 2.25, 'source' => 'route:' . $id],
            $this->theQuoteFor($this->anAddressIn('Kuwait')),
            'the route\'s own figure did not reach the basket, or the charge does not say which rule produced it',
        );
    }

    /** A fils survives the trip: 2.000 + 1kg x 0.030 is 2.030 and not 2.03 rounded from a float. */
    public function test_a_fils_survives_the_wiring(): void
    {
        $this->aRouteRate(['base_cost' => '2.000', 'per_kg_cost' => '0.030']);

        $this->assertSame(2.03, $this->theQuoteFor($this->anAddressIn('Kuwait'))['cost']);
    }

    public function test_the_route_is_directional_so_the_other_way_is_not_this_rate(): void
    {
        $this->aRouteRate(['source' => 'KW', 'destination' => 'SA', 'base_cost' => '5.250']);

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Kuwait')),
            'a Kuwait-to-Saudi row was charged to a Saudi-to-Kuwait basket',
        );
    }

    public function test_a_market_shipping_to_itself_is_on_no_route(): void
    {
        $this->aRouteRate(['destination' => 'SA', 'base_cost' => '5.250']);

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Saudi Arabia')),
        );
    }

    public function test_a_row_typed_in_another_currency_is_not_this_storefronts_rate(): void
    {
        $this->aRouteRate(['currency' => 'SAR', 'base_cost' => '5.250']);

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Kuwait')),
        );
    }

    public function test_a_basket_outside_every_band_is_charged_the_methods_own_cost(): void
    {
        $this->aRouteRate(['min_order_value' => 500, 'base_cost' => '5.250']);

        $this->assertSame(
            ['cost' => self::METHOD_COST, 'source' => 'method:' . self::METHOD_ID],
            $this->theQuoteFor($this->anAddressIn('Kuwait')),
            'a band that does not fit this basket was charged to it anyway',
        );
    }

    // ---- and how it sits beside the rule it is more specific than ---------------------------------------------

    /**
     * The route has its OWN switch, so it applies whether or not the shop rates destinations by zone. Tying it to `zone_wise_shipping`
     * would have made a priced route depend on a setting that is about something else.
     */
    public function test_the_route_applies_with_the_zone_setting_off(): void
    {
        $this->theZoneSetting(0);
        $id = $this->aRouteRate(['base_cost' => '5.250']);

        $this->assertSame(['cost' => 5.25, 'source' => 'route:' . $id], $this->theQuoteFor($this->anAddressIn('Kuwait')));
    }

    /** And where both could speak, the ROUTE does: it is the more specific rule, and a zone cannot tell two directions apart. */
    public function test_where_a_zone_and_a_route_both_fit_the_route_is_the_charge(): void
    {
        $this->theZoneSetting(1);
        $id = $this->aRouteRate(['base_cost' => '5.250']);

        $quote = $this->theQuoteFor($this->anAddressIn('Kuwait'));

        $this->assertSame('route:' . $id, $quote['source'], 'a zone answered for a basket whose own route has a price');
        $this->assertSame(5.25, $quote['cost']);
    }
}

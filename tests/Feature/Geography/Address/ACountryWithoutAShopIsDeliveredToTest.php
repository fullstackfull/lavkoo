<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\BusinessSetting;
use App\Services\Shipping\CrossBorderPairs;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\CrossBorderRouteRate;
use App\Services\Shipping\CrossBorderRouteRateBook;
use App\Services\Shipping\DestinationsOutsideMarkets;
use App\Services\Shipping\PairNotRecorded;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A shop of one market sends to a country in which nobody sells: the pair is opened by a person, and the seller, the currency and the account stay. */
class ACountryWithoutAShopIsDeliveredToTest extends PlacesTestCase
{
    private const NOT_A_MARKET = 'JP';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['storefront_destination_pairs' => '*destination_pairs*', CrossBorderRouteRate::TABLE => '*create_cross_border_shipping_rates_table*', 'audit_logs' => '*create_audit_logs*'] as $table => $file) {
            $migrations = glob(database_path("migrations/{$file}.php"));
            if (!Schema::hasTable($table) && $migrations !== []) {
                (require $migrations[0])->up();
            }
        }
        config(['gcc.shipping.cross_border.enabled' => true, 'gcc.shipping.cross_border.pairs' => []]);
        CrossBorderPolicy::forget();
    }

    private function market(): string
    {
        return StorefrontResolver::fromConfig()->countriesServed()[0];
    }

    private function pairs(): CrossBorderPairs
    {
        return app(CrossBorderPairs::class);
    }

    public function test_switched_off_no_pair_names_a_country_without_a_shop(): void
    {
        $this->assertNotContains(self::NOT_A_MARKET, StorefrontResolver::fromConfig()->countriesServed());
        $this->assertSame(StorefrontResolver::fromConfig()->countriesServed(), DestinationsOutsideMarkets::named());
        $this->assertSame([], DestinationsOutsideMarkets::offeredToOpen());

        $this->expectException(PairNotRecorded::class);
        $this->pairs()->record(source: $this->market(), destination: self::NOT_A_MARKET, open: true);
    }

    public function test_a_recorded_pair_opens_that_country_and_no_other(): void
    {
        $this->switchOn(AddressAbility::DeliveryOutsideMarkets);

        $this->assertFalse(CrossBorderPolicy::allows($this->market(), self::NOT_A_MARKET));
        $this->assertTrue($this->pairs()->record(source: $this->market(), destination: self::NOT_A_MARKET, open: true));

        $this->assertTrue(CrossBorderPolicy::allows($this->market(), self::NOT_A_MARKET));
        $this->assertFalse(CrossBorderPolicy::allows($this->market(), 'DE'));
        $this->assertSame([$this->market(), self::NOT_A_MARKET], CrossBorderPolicy::destinationsOpenTo($this->market()));
        $this->assertNotContains(self::NOT_A_MARKET, StorefrontResolver::fromConfig()->countriesServed(), 'it became no market');
    }

    public function test_every_destination_of_a_list_means_every_market(): void
    {
        config(['gcc.shipping.cross_border.pairs' => [$this->market() => [CrossBorderPolicy::EVERY_DESTINATION, 'DE']]]);
        $this->assertTrue(CrossBorderPolicy::allows($this->market(), self::NOT_A_MARKET), 'as it reads today');

        $this->switchOn(AddressAbility::DeliveryOutsideMarkets);

        $this->assertFalse(CrossBorderPolicy::allows($this->market(), self::NOT_A_MARKET));
        $this->assertFalse(CrossBorderPolicy::allows($this->market(), 'DE'), 'a list of the release opens no country without a shop');
        foreach (StorefrontResolver::fromConfig()->countriesServed() as $market) {
            $this->assertTrue(CrossBorderPolicy::allows($this->market(), $market));
        }
    }

    public function test_the_country_of_a_source_is_always_a_market(): void
    {
        $this->switchOn(AddressAbility::DeliveryOutsideMarkets);

        $this->expectException(PairNotRecorded::class);
        $this->pairs()->record(source: self::NOT_A_MARKET, destination: $this->market(), open: true);
    }

    public function test_the_customer_is_offered_it_and_it_is_said_to_be_no_market(): void
    {
        $this->switchOn(AddressAbility::PlacesForm, AddressAbility::DeliveryOutsideMarkets);
        BusinessSetting::query()->where('type', 'delivery_country_restriction')->delete();
        $this->pairs()->record(source: $this->market(), destination: self::NOT_A_MARKET, open: true);

        $country = collect($this->getJson('/api/v1/address/countries')->assertOk()->json('countries'))->firstWhere('code', self::NOT_A_MARKET);

        $this->assertNotNull($country);
        $this->assertFalse($country['is_market']);
    }

    public function test_its_parcels_are_priced_in_the_money_of_the_shop_that_sends(): void
    {
        $this->switchOn(AddressAbility::DeliveryOutsideMarkets);
        $source = collect(StorefrontResolver::fromConfig()->countriesServed())->first(fn (string $market): bool => app(CrossBorderRouteRateBook::class)->currencyOf($market) !== null);
        if ($source === null) {
            $this->markTestSkipped('no market of this configuration has money of its own');
        }

        app(CrossBorderRouteRateBook::class)->record(
            source: $source, destination: self::NOT_A_MARKET, active: true,
            figures: ['min_weight' => '0', 'min_order_value' => '0', 'base_cost' => '5', 'per_kg_cost' => '0'],
        );

        $this->assertSame(app(CrossBorderRouteRateBook::class)->currencyOf($source), DB::table(CrossBorderRouteRate::TABLE)->value('currency'));
    }
}

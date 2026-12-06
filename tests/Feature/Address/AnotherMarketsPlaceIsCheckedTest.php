<?php

namespace Tests\Feature\Address;

use App\Enums\Address\AddressChannel;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use App\Services\ShippingAddressService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Address\AddressTestCase;

/**
 * A region and city named for one of the five markets that are not Saudi Arabia is checked against THAT market's lists (H1-02).
 *
 * Until the other markets' divisions and cities were in the master, an address outside Saudi Arabia was given no place whatever it sent and
 * ids it named were dropped without a word -- which {@see SixCountryStructuredAddressGapTest} pins as the behaviour with the switch off,
 * and that is still the default. This file is the other state: with `address.other_markets_places` on, a Kuwaiti address that NAMES a place
 * must name a real one.
 *
 * What it does not do is REQUIRE a place: an address of those markets may still be free text, so nothing a customer has saved stops being
 * saveable. And a region of another market is refused precisely BECAUSE it exists -- which is what makes two markets' lists safe to keep in
 * one table.
 */
class AnotherMarketsPlaceIsCheckedTest extends AddressTestCase
{
    private int $kuwaitiRegion;

    private int $kuwaitCity;

    private int $qatariRegion;

    /** @var array<string, int> */
    private array $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saudi = $this->seedAddressCatalog();
        [$this->kuwaitiRegion, $this->kuwaitCity] = $this->seedPlace(country: 'KW', code: 'KW-KU', regionAr: 'محافظة العاصمة', regionEn: 'Al Asimah', cityAr: 'مدينة الكويت', cityEn: 'Kuwait City');
        [$this->qatariRegion] = $this->seedPlace(country: 'QA', code: 'QA-DA', regionAr: 'الدوحة', regionEn: 'Doha', cityAr: 'الدوحة', cityEn: 'Doha');

        AddressSchema::setMode(AddressSchema::MODE_STRICT);
        config(['address.other_markets_places' => true]);
    }

    private function service(): ShippingAddressService
    {
        return app(ShippingAddressService::class);
    }

    /** @return array{0: int, 1: int} */
    private function seedPlace(string $country, string $code, string $regionAr, string $regionEn, string $cityAr, string $cityEn, bool $active = true): array
    {
        $region = DB::table('address_regions')->insertGetId([
            'country_code' => $country, 'code' => $code, 'name_ar' => $regionAr, 'name_en' => $regionEn,
            'normalized_ar' => AddressText::key($regionAr), 'normalized_en' => AddressText::key($regionEn),
            'sort_order' => 1, 'is_active' => $active, 'source' => 'test', 'source_ref' => $code . '-r',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $city = DB::table('address_cities')->insertGetId([
            'region_id' => $region, 'name_ar' => $cityAr, 'name_en' => $cityEn,
            'normalized_ar' => AddressText::key($cityAr), 'normalized_en' => AddressText::key($cityEn),
            'sort_order' => 1, 'is_active' => $active, 'source' => 'test', 'source_ref' => $code . '-c',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$region, $city];
    }

    /** @param array<string, mixed> $extra */
    private function saveKuwaiti(array $extra): array
    {
        return $this->service()->structuredAttributes(
            ['country' => 'Kuwait', 'phone' => '51234567'] + $extra,
            AddressChannel::Web,
        );
    }

    public function test_a_real_place_of_the_market_is_kept_on_the_address(): void
    {
        $saved = $this->saveKuwaiti(['region_id' => $this->kuwaitiRegion, 'city_id' => $this->kuwaitCity]);

        $this->assertSame($this->kuwaitiRegion, $saved['region_id'], "the Kuwaiti region the address named was not kept");
        $this->assertSame($this->kuwaitCity, $saved['city_id']);
        $this->assertSame('مدينة الكويت', $saved['city'], 'the city text was not taken from the city the address names');
        $this->assertArrayNotHasKey('country', $saved, 'the country was rewritten; only a Saudi address carries the legacy country name');
        $this->assertArrayNotHasKey('national_address', $saved, 'a National Address was demanded of a market that has none');
    }

    public function test_a_place_that_exists_nowhere_is_refused_instead_of_dropped(): void
    {
        $this->expectException(ValidationException::class);

        $this->saveKuwaiti(['region_id' => 987654321, 'city_id' => 987654322]);
    }

    public function test_a_region_of_another_market_is_refused_because_it_exists(): void
    {
        try {
            $this->saveKuwaiti(['region_id' => $this->qatariRegion, 'city_id' => $this->kuwaitCity]);
            $this->fail('a Qatari region was accepted on a Kuwaiti address, so two markets in one table are not kept apart');
        } catch (ValidationException $refused) {
            $this->assertArrayHasKey('region_id', $refused->errors());
        }
    }

    public function test_a_city_of_another_region_of_the_same_market_is_refused(): void
    {
        [$second] = $this->seedPlace(country: 'KW', code: 'KW-HA', regionAr: 'حولي', regionEn: 'Hawalli', cityAr: 'السالمية', cityEn: 'Salmiya');

        try {
            $this->saveKuwaiti(['region_id' => $second, 'city_id' => $this->kuwaitCity]);
            $this->fail('a city of one governorate was accepted under another');
        } catch (ValidationException $refused) {
            $this->assertArrayHasKey('city_id', $refused->errors());
        }
    }

    public function test_an_address_that_names_no_place_stays_free_text_and_is_never_required_to_name_one(): void
    {
        $this->assertSame([], $this->saveKuwaiti([]), 'an address of another market was given a place it did not name, or was refused for naming none');
        $this->assertFalse(
            $this->service()->requiresStructured('Kuwait', AddressChannel::Web),
            'a market whose addresses are free text is now asked for the structured address, which would refuse every address saved today',
        );
    }

    public function test_it_is_inert_while_the_switch_is_off(): void
    {
        config(['address.other_markets_places' => false]);

        $this->assertSame([], $this->saveKuwaiti(['region_id' => 987654321, 'city_id' => 987654322]), 'with the switch off the ids are dropped, exactly as they were before this was built');
    }

    public function test_it_is_inert_for_a_market_that_has_no_places_of_its_own(): void
    {
        DB::table('address_cities')->whereIn('region_id', DB::table('address_regions')->where('country_code', 'KW')->pluck('id'))->delete();
        DB::table('address_regions')->where('country_code', 'KW')->delete();

        $this->assertSame(0, DB::table('address_regions')->where('country_code', 'KW')->count(), 'the market still has a region, so this case is not what it says');

        $this->assertSame(
            [],
            $this->saveKuwaiti(['region_id' => 987654321, 'city_id' => 987654322]),
            'a market with no list of its own refused an address, so the switch can be turned on into an empty table and stop a market selling',
        );
    }

    public function test_the_saudi_address_is_untouched(): void
    {
        $ids = $this->saudi;

        $saved = $this->service()->structuredAttributes([
            'country' => 'Saudi Arabia',
            'region_id' => $ids['region_RUH'],
            'city_id' => $ids['riyadh'],
            'district' => 'العليا',
            'national_address' => 'RAGI 2929',
            'phone' => '0512345678',
        ], AddressChannel::Web);

        $this->assertSame($ids['riyadh'], $saved['city_id']);
        $this->assertSame('RAGI2929', $saved['national_address'], 'the Saudi path lost its National Address');
    }
}

<?php

namespace Tests\Feature\Address;

use App\Enums\Address\AddressChannel;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use App\Services\ShippingAddressService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What of H1-05's "an address in each of the other five countries is checked against that country's regions, cities, postal
 * code and phone format" is true today, measured rather than described. The tracker line for that criterion cites this file,
 * so a reader can check the measurement instead of trusting the prose.
 *
 * The criterion names four checks. One of them exists and three do not, and the three do not fail for the same reason:
 *
 * - **The PHONE format is done** for all six markets and is proved by {@see MarketAddressRulesTest}. It is asserted again here
 *   in one case, as the contrast that makes the rest of this file a gap in a system that has per-market rules rather than a
 *   system that has none.
 * - **REGIONS and CITIES are checked for Saudi Arabia only, by construction and not for want of data.**
 *   `ShippingAddressService::structuredAttributes()` returns early for any country `AddressCountry::isSaudi()` refuses, so a
 *   Kuwaiti address is given no structured columns even when the Kuwaiti region and city it names ARE in the master, and is
 *   accepted exactly the same way when the ids it names exist nowhere. Importing the other five countries' lists (the
 *   licensed-data blocker the card records) would therefore not by itself close this half: the save path has to ask.
 * - **No market had a POSTAL CODE rule at all**, Saudi Arabia included -- and that is now the only one of the four whose
 *   absence this file still pins, because the rule EXISTS and ships OFF. `App\Services\Fulfillment\Support\MarketPostalCode`
 *   holds each market's published format and `ShippingAddressService::assertPostalCode()` asks it, behind
 *   `gcc.storefronts.postal_code.enforced`, which is off; see {@see AMarketJudgesItsPostalCodeByItsOwnRuleTest}. So the case
 *   below goes on passing, and what it now measures is the DORMANCY rather than an empty platform. `zip` is still carried as
 *   the customer typed it and is never derived (`docs/address/README.md`); the per-shop ZIP-restriction list is unchanged.
 *
 * Every test here is named `current_behaviour` where it pins a gap, so that none of them reads as an endorsement: each one
 * fails on the day the missing check is written, which is when the tracker line is meant to be re-read.
 */
class SixCountryStructuredAddressGapTest extends AddressTestCase
{
    /** @var array<string, int> */
    private array $saudi;

    private int $kuwaitiRegion;

    private int $kuwaitCity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saudi = $this->seedAddressCatalog();
        [$this->kuwaitiRegion, $this->kuwaitCity] = $this->seedKuwait();
    }

    private function service(): ShippingAddressService
    {
        return app(ShippingAddressService::class);
    }

    // ---- regions and cities: Saudi Arabia only -----------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function theOtherFiveMarkets(): array
    {
        return [
            'United Arab Emirates' => ['United Arab Emirates'],
            'Kuwait' => ['Kuwait'],
            'Qatar' => ['Qatar'],
            'Bahrain' => ['Bahrain'],
            'Oman' => ['Oman'],
        ];
    }

    #[DataProvider('theOtherFiveMarkets')]
    public function test_current_behaviour_an_address_in_the_other_five_markets_is_given_no_structured_columns(string $country): void
    {
        AddressSchema::setMode(AddressSchema::MODE_STRICT);

        $this->assertSame(
            [],
            $this->service()->structuredAttributes([
                'country' => $country,
                'region_id' => $this->kuwaitiRegion,
                'city_id' => $this->kuwaitCity,
                'national_address' => 'RAGI 2929',
                'district' => 'A district',
                'phone' => $this->mobileOf($country),
            ], AddressChannel::Web),
            'the structured path returns early for every country but Saudi Arabia, so these five keep free text',
        );
        $this->assertFalse(
            $this->service()->requiresStructured($country, AddressChannel::Web),
            'and the same country is never asked for the structured address in the first place',
        );
    }

    /**
     * The case that tells "the ids are dropped" apart from "the ids are not checked". Kuwait's own region and city ARE in the
     * master here, and the submission names ids that are in no table at all: it is accepted just the same.
     */
    public function test_current_behaviour_a_kuwaiti_address_naming_region_and_city_ids_that_exist_nowhere_is_accepted_the_same(): void
    {
        AddressSchema::setMode(AddressSchema::MODE_STRICT);

        $this->assertSame([], $this->service()->structuredAttributes([
            'country' => 'Kuwait',
            'region_id' => 987654321,
            'city_id' => 987654322,
            'phone' => '51234567',
        ], AddressChannel::Web));
    }

    /**
     * And the Saudi half is NOT what this file is about: it still checks its region, its city, that the city belongs to the
     * region, and the National Address. A reproducer that could be read as "nothing is checked anywhere" would be a worse
     * record than none.
     */
    public function test_a_saudi_address_still_has_its_region_city_and_national_address_checked(): void
    {
        AddressSchema::setMode(AddressSchema::MODE_STRICT);

        $attributes = $this->service()->structuredAttributes([
            'country' => 'SA',
            'region_id' => $this->saudi['region_EAS'],
            'city_id' => $this->saudi['khobar'],
            'national_address' => 'RAGI 2929',
            'district' => 'Al Rakah',
            'phone' => '+966501234567',
        ], AddressChannel::Web);

        $this->assertSame($this->saudi['khobar'], $attributes['city_id']);

        $errors = $this->errorsOf(fn () => $this->service()->structuredAttributes([
            'country' => 'SA',
            'region_id' => $this->saudi['region_EAS'],
            'city_id' => $this->kuwaitCity,
            'national_address' => 'RAGI 2929',
            'district' => 'Al Rakah',
            'phone' => '+966501234567',
        ], AddressChannel::Web));

        $this->assertArrayHasKey('city_id', $errors, 'a city outside the named region is refused for a Saudi address');
    }

    // ---- the postal code: no market has a rule -----------------------------------------------------------------------

    /**
     * A postal code no numbering plan could produce is refused by nobody, in the market whose structured address IS checked
     * and in one whose is not. `zip` is the customer's own text and is never derived.
     *
     * Since the per-market rule was written this measures its DORMANCY rather than the platform's silence: the pattern for
     * Saudi Arabia is in `gcc.storefronts.postal_code.markets` and is not asked, because `enforced` ships off. Switched on,
     * both halves of this case are refused, which is what {@see AMarketJudgesItsPostalCodeByItsOwnRuleTest} asserts.
     */
    public function test_current_behaviour_an_impossible_postal_code_is_refused_in_no_market(): void
    {
        AddressSchema::setMode(AddressSchema::MODE_STRICT);

        $saudi = $this->service()->structuredAttributes([
            'country' => 'SA',
            'region_id' => $this->saudi['region_EAS'],
            'city_id' => $this->saudi['khobar'],
            'national_address' => 'RAGI 2929',
            'district' => 'Al Rakah',
            'phone' => '+966501234567',
            'zip' => 'not a postal code',
        ], AddressChannel::Web);

        $this->assertArrayNotHasKey('zip', $saudi, 'a postal code is never derived, and never judged either');

        $this->assertSame([], $this->service()->structuredAttributes([
            'country' => 'Kuwait',
            'phone' => '51234567',
            'zip' => 'not a postal code',
        ], AddressChannel::Web));
    }

    // ---- the one check that does exist -------------------------------------------------------------------------------

    /**
     * The contrast. A Saudi-shaped mobile in a Kuwaiti address is refused and a Kuwaiti one is not, which is the quarter of
     * this criterion that is built: the full six-market matrix is {@see MarketAddressRulesTest}'s.
     */
    public function test_the_phone_format_is_the_one_of_the_four_checks_that_does_apply_to_the_other_five(): void
    {
        AddressSchema::setMode(AddressSchema::MODE_STRICT);

        $this->assertNotNull($this->phoneRefusalFor(country: 'Kuwait', phone: '0501234567'));
        $this->assertNull($this->phoneRefusalFor(country: 'Kuwait', phone: '51234567'));
    }

    /** Dormant: with the address mode off not one of the four is asked, which is how every installation ships. */
    public function test_with_the_address_mode_off_none_of_the_four_checks_is_asked(): void
    {
        AddressSchema::setMode(AddressSchema::MODE_OFF);

        $this->assertSame([], $this->service()->structuredAttributes([
            'country' => 'SA',
            'region_id' => 987654321,
            'city_id' => 987654322,
            'phone' => 'not a phone number at all',
            'zip' => 'not a postal code',
        ], AddressChannel::Web));
        $this->assertNull($this->phoneRefusalFor(country: 'Kuwait', phone: 'not a phone number at all'));
    }

    // ---- helpers -----------------------------------------------------------------------------------------------------

    private function mobileOf(string $country): string
    {
        return match ($country) {
            'Kuwait' => '51234567',
            'Qatar' => '33123456',
            'Bahrain' => '36123456',
            'Oman' => '91234567',
            default => '0501234567',
        };
    }

    private function phoneRefusalFor(string $country, string $phone): ?string
    {
        try {
            $this->service()->assertPhone(phone: $phone, country: $country, channel: AddressChannel::Web);
        } catch (ValidationException $exception) {
            return implode(' ', $exception->errors()['phone'] ?? ['refused']);
        }

        return null;
    }

    /** @return array<string, list<string>> */
    private function errorsOf(callable $attempt): array
    {
        try {
            $attempt();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        $this->fail('A ValidationException was expected.');
    }

    /** One Kuwaiti region and one Kuwaiti city: what a second market's imported list looks like. @return array{0: int, 1: int} */
    private function seedKuwait(): array
    {
        $region = DB::table('address_regions')->insertGetId([
            'country_code' => 'KW', 'code' => 'KW-KU', 'name_ar' => 'محافظة العاصمة', 'name_en' => 'Al Asimah',
            'normalized_ar' => AddressText::key('محافظة العاصمة'), 'normalized_en' => AddressText::key('Al Asimah'),
            'sort_order' => 4, 'is_active' => true, 'source' => 'test', 'source_ref' => 'kw-gap-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $city = DB::table('address_cities')->insertGetId([
            'region_id' => $region, 'name_ar' => 'مدينة الكويت', 'name_en' => 'Kuwait City',
            'normalized_ar' => AddressText::key('مدينة الكويت'), 'normalized_en' => AddressText::key('Kuwait City'),
            'sort_order' => 50, 'is_active' => true, 'source' => 'test', 'source_ref' => 'kw-gap-city-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$region, $city];
    }
}

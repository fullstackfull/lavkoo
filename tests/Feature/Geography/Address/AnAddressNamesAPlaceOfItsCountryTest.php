<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Enums\Address\AddressChannel;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Address\PlacesOfTheStandingLists;
use App\Services\ShippingAddressService;
use Illuminate\Validation\ValidationException;

class AnAddressNamesAPlaceOfItsCountryTest extends PlacesTestCase
{
    private int $governorate;

    private int $village;

    protected function setUp(): void
    {
        parent::setUp();

        $this->governorate = $this->region('EG', 'EG-T', 'محافظة التجربة', 'Trial');
        $this->village = $this->city($this->governorate, 'قرية التجربة', 'Trial Village');
    }

    /** @param array<string, mixed> $input */
    private function columns(array $input, AddressChannel $channel = AddressChannel::Web, ?object $existing = null): array
    {
        return app(ShippingAddressService::class)->structuredAttributes(input: $input, channel: $channel, existing: $existing);
    }

    public function test_with_the_form_off_an_address_abroad_stays_free_text_whatever_it_names(): void
    {
        $this->assertSame([], $this->columns(['country' => 'Egypt', 'city' => 'Somewhere', 'region_id' => $this->governorate, 'city_id' => $this->village, 'place_id' => $this->village]));
    }

    public function test_an_address_of_a_country_that_is_no_market_names_its_village(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $expected = ['region_id' => $this->governorate, 'city_id' => $this->village, 'city' => 'قرية التجربة'];

        $this->assertSame($expected, $this->columns(['country' => 'Egypt', 'region_id' => $this->governorate, 'city_id' => $this->village]));
        $this->assertSame($expected, $this->columns(['country' => 'Egypt', 'place_id' => $this->village], AddressChannel::Api));
    }

    public function test_a_place_of_another_country_is_refused(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        foreach ([['place_id' => $this->saudi['riyadh']], ['region_id' => $this->saudi['region_RUH'], 'city_id' => $this->saudi['riyadh']], ['place_id' => 'x']] as $forged) {
            try {
                $this->columns(['country' => 'Egypt'] + $forged);
                $this->fail('A place of another country was taken.');
            } catch (ValidationException $refusal) {
                $this->assertArrayHasKey('city_id', $refusal->errors());
            }
        }
    }

    public function test_an_area_that_is_missing_is_written_under_the_level_above_it(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $this->assertSame(
            ['region_id' => $this->governorate, 'city_id' => null, 'district' => 'شارع التجربة'],
            $this->columns(['country' => 'Egypt', 'city' => 'قرية غير مذكورة', 'place_id' => PlacesOfTheStandingLists::placeIdOfRegion($this->governorate), 'district' => 'شارع التجربة']),
        );

        $this->expectException(ValidationException::class);
        $this->columns(['country' => 'Egypt', 'region_id' => $this->governorate]);
    }

    public function test_an_old_app_goes_on_sending_free_text_and_a_saudi_address_is_judged_as_before(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $this->assertSame([], $this->columns(['country' => 'Egypt', 'city' => 'Somewhere'], AddressChannel::Api));
        $this->assertSame([], $this->columns(['country' => 'Saudi Arabia', 'city' => 'الرياض'], AddressChannel::Api));

        AddressSchema::setMode(AddressSchema::MODE_STRICT);
        $this->assertSame($this->saudi['riyadh'], $this->columns(['country' => 'Saudi Arabia', 'place_id' => $this->saudi['riyadh'], 'national_address' => 'RAGI2929'], AddressChannel::Api)['city_id']);
    }
}

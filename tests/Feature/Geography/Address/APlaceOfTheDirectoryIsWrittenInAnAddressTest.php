<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Enums\Address\AddressChannel;
use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceService;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressSnapshot;
use App\Services\Address\OrderAddressService;
use App\Services\Address\StorefrontAddressService;
use App\Services\Geography\Address\AddressPlaces;
use App\Services\Geography\Address\DeliveryCoverage;
use App\Services\Geography\Address\PlaceOfAnAddress;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\PlaceAsked;
use App\Services\ShippingAddressService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\Support\InventsAWorld;

/** A country the lists that stand do not hold is asked for out of the directory of the world, and the numbers of the two are never taken for one another. */
class APlaceOfTheDirectoryIsWrittenInAnAddressTest extends PlacesTestCase
{
    use InventsAWorld;

    private const API = 'api/v1/address/';

    protected function setUp(): void
    {
        parent::setUp();

        $this->raiseTheDirectory();
        (require database_path('migrations/2027_09_03_100200_keep_the_place_of_the_directory_in_an_address.php'))->up();
        AddressSchema::flush();

        $this->country('EG', 'Egypt', 'مصر', 'ar-EG,en');
        $this->place('EG', 'north', 'EG', PlaceLevel::First, 'North Trial', 'محافظة الشمال');
        $this->place('EG', 'south', 'EG', PlaceLevel::First, 'South Trial', 'محافظة الجنوب');
        $this->place('EG', 'centre', 'north', PlaceLevel::Second, 'Upper Centre', 'المركز الأعلى');
        $this->place('EG', 'harbour-north', 'centre', PlaceLevel::Locality, 'New Harbour', 'الميناء الجديد', weight: 90);
        $this->place('EG', 'harbour-south', 'south', PlaceLevel::Locality, 'New Harbour', 'الميناء الجديد', weight: 60);
        $this->place('EG', 'quarter', 'harbour-north', PlaceLevel::District, 'Garden Quarter', 'حي الحديقة');
        $this->country('LU', 'Luxembourg', 'لوكسمبورغ', 'en');
        $this->place('LU', 'town', 'LU', PlaceLevel::Locality, 'Trial Town', 'بلدة التجربة');
    }

    private function numberOf(string $called): int
    {
        return $this->places[$called];
    }

    /** @param array<string, mixed> $input */
    private function columns(array $input, ?object $existing = null, AddressChannel $channel = AddressChannel::Api): array
    {
        return app(ShippingAddressService::class)->structuredAttributes(input: $input, channel: $channel, existing: $existing);
    }

    public function test_a_country_begins_with_its_division_and_its_towns_tell_what_they_lie_in(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $this->getJson(self::API . 'form?country=EG')->assertOk()->assertJsonPath('has_places', true)
            ->assertJsonPath('levels.*.level', ['region', 'city'])->assertJsonPath('levels.*.label', ['Governorate', 'City or village']);
        $divisions = $this->getJson(self::API . 'places?country=EG')->assertOk()->assertJsonPath('state', 'places')->json('places');
        $this->assertEqualsCanonicalizing([$this->numberOf('north'), $this->numberOf('south')], array_column($divisions, 'id'));

        $this->getJson(self::API . 'places?country=EG&parent_id=' . $this->numberOf('north'))->assertOk()
            ->assertJsonPath('places.*.id', [$this->numberOf('harbour-north')])
            ->assertJsonPath('places.0.region_id', null)->assertJsonPath('places.0.city_id', null);

        $twins = $this->getJson(self::API . 'places?country=EG&q=' . urlencode('الميناء'))->assertOk()->json('places');
        $this->assertSame([['North Trial', 'Upper Centre'], ['South Trial']], array_map(static fn (array $place): array => array_column($place['path'], 'name'), $twins));
    }

    public function test_a_page_of_many_places_asks_the_database_no_more_often_than_a_page_of_one(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $this->manyTowns('EG', 'centre', 30);
        $asked = function (int $limit): int {
            Cache::flush();
            $this->app->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("api/v1/address/places?country=EG&q=Town&limit={$limit}")->assertOk()->assertJsonCount($limit, 'places');

            return count(DB::getQueryLog());
        };

        $asked(1);

        $this->assertSame($asked(1), $asked(30));
    }

    public function test_an_arabic_page_is_told_the_levels_and_the_parents_in_arabic(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $page = $this->withSession(['local' => 'ae']);

        $page->getJson('address/form?country=EG')->assertOk()->assertJsonPath('levels.*.label', ['المحافظة', 'المدينة أو القرية']);
        $page->getJson('address/places?country=EG&q=' . urlencode('الميناء'))->assertOk()->assertJsonPath('places.0.path.*.name', ['محافظة الشمال', 'المركز الأعلى']);
    }

    public function test_a_country_without_divisions_begins_with_its_towns(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $this->getJson(self::API . 'form?country=LU')->assertOk()->assertJsonPath('levels.*.level', ['city']);
        $this->getJson(self::API . 'places?country=LU')->assertOk()->assertJsonPath('places.*.id', [$this->numberOf('town')])->assertJsonPath('places.0.region_id', null);
    }

    public function test_town_number_one_hundred_and_one_is_reached_by_going_on_and_by_its_name(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $this->manyTowns('EG', 'south', 130);

        $seen = [];
        $after = null;
        do {
            $page = $this->getJson(self::API . 'places?country=EG&limit=50&parent_id=' . $this->numberOf('south') . ($after === null ? '' : '&after=' . urlencode($after)))->assertOk();
            array_push($seen, ...array_column($page->json('places'), 'id'));
            $after = $page->json('next');
        } while ($after !== null);

        $this->assertCount(131, $seen);
        $this->assertCount(131, array_unique($seen));
        $this->getJson(self::API . 'places?country=EG&q=' . urlencode('Town 0101'))->assertOk()->assertJsonPath('places.0.id', $this->numberOf('town-101'));
    }

    public function test_an_address_keeps_the_place_in_a_column_of_its_own_and_opens_with_it(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $columns = $this->columns(['country' => 'Egypt', 'place_id' => $this->numberOf('harbour-north'), 'district' => 'شارع التجربة']);

        $this->assertSame(
            ['geo_place_id' => $this->places['harbour-north'], 'region_id' => null, 'city_id' => null, 'national_address' => null, 'city' => 'الميناء الجديد', 'district' => 'شارع التجربة'],
            $columns,
        );
        $this->assertSame(
            ['place_id' => $this->numberOf('harbour-north'), 'region_id' => null, 'city_id' => null],
            app(PlaceOfAnAddress::class)->ofASavedAddress($columns + ['country' => 'Egypt']),
        );
        $this->getJson(self::API . 'places/' . $this->numberOf('harbour-north') . '?country=EG')->assertOk()->assertJsonPath('place.name_en', 'New Harbour');
    }

    public function test_an_old_app_that_changes_a_telephone_leaves_the_place_and_one_that_changes_the_city_clears_it(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $saved = (object) ['country' => 'Egypt', 'city' => 'الميناء الجديد', 'geo_place_id' => $this->places['harbour-north'], 'city_id' => null];

        $this->assertSame([], $this->columns(['country' => 'Egypt', 'city' => 'الميناء الجديد'], existing: $saved));
        foreach ([['country' => 'Egypt', 'city' => 'Elsewhere'], ['country' => 'Luxembourg', 'city' => 'الميناء الجديد']] as $moved) {
            $cleared = $this->columns($moved, existing: $saved);
            $this->assertArrayHasKey('geo_place_id', $cleared);
            $this->assertNull($cleared['geo_place_id']);
        }
    }

    public function test_a_place_of_another_country_or_one_that_was_put_away_or_stands_in_the_wrong_field_is_refused(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $this->place('EG', 'ruin', 'south', PlaceLevel::Locality, 'Old Ruin', 'خربة', status: 'historic');
        $forged = [
            ['country' => 'Luxembourg', 'place_id' => $this->numberOf('harbour-north')],
            ['country' => 'Saudi Arabia', 'place_id' => $this->numberOf('harbour-north')],
            ['country' => 'Egypt', 'place_id' => $this->numberOf('ruin')],
            ['country' => 'Egypt', 'place_id' => $this->saudi['riyadh']],
            ['country' => 'Egypt', 'city_id' => $this->saudi['riyadh']],
            ['country' => 'Egypt', 'region_id' => $this->numberOf('north'), 'city_id' => $this->numberOf('harbour-north')],
            ['country' => 'Saudi Arabia', 'region_id' => $this->numberOf('north'), 'city_id' => $this->numberOf('harbour-north')],
        ];

        foreach ($forged as $at => $input) {
            try {
                $this->columns($input);
                $this->fail("Number {$at} was taken.");
            } catch (ValidationException $refusal) {
                $this->assertArrayHasKey('city_id', $refusal->errors());
            }
        }

        $held = (object) ['country' => 'Egypt', 'city' => 'خربة', 'geo_place_id' => $this->places['ruin']];
        $this->assertSame($this->places['ruin'], $this->columns(['country' => 'Egypt', 'place_id' => $this->numberOf('ruin')], existing: $held)['geo_place_id']);
    }

    public function test_a_country_stays_with_the_lists_that_stand_while_they_hold_it_and_its_old_addresses_open_afterwards(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $region = $this->region('EG', 'EG-T', 'محافظة التجربة', 'Trial');
        $village = $this->city($region, 'قرية التجربة', 'Trial Village');

        $this->getJson(self::API . 'places?country=EG&q=Trial')->assertOk()->assertJsonPath('places.*.id', [$village]);

        DB::table('address_regions')->where('id', $region)->update(['is_active' => false]);
        $this->app->forgetScopedInstances();
        $this->getJson(self::API . 'places/' . $village . '?country=EG')->assertOk()->assertJsonPath('place.city_id', $village);
        $this->assertSame([$this->numberOf('harbour-north'), $this->numberOf('harbour-south')], array_column(app(AddressPlaces::class)->page(country: 'EG', parentId: null, word: 'Harbour', level: null, after: null, limit: 5)['places'], 'id'));
    }

    public function test_an_order_keeps_the_names_the_place_had_and_no_number_a_carrier_could_take_for_a_city(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $copy = AddressSnapshot::build(['country' => 'Egypt', 'city' => 'الميناء الجديد', 'geo_place_id' => $this->places['harbour-north'], 'address' => 'Street 1']);

        $this->assertSame(['New Harbour', 'الميناء الجديد', 'North Trial', null], [$copy['city_name_en'], $copy['city_name_ar'], $copy['region_name_en'], $copy['city_id']]);
        $this->assertArrayNotHasKey('place_id', $copy);
        $this->assertArrayNotHasKey('geo_place_id', AddressSnapshot::build(['country' => 'Egypt', 'city' => 'Somewhere']));
    }

    public function test_a_carrier_is_asked_about_the_city_a_place_was_led_to_and_never_about_its_number(): void
    {
        $this->switchOn(AddressAbility::PlacesForm, AddressAbility::CoverageInFourAnswers);
        $asked = [];
        $this->mock(ResolvesPlacesForCarriers::class)->shouldReceive('resolve')->andReturnUsing(function ($scope, int $placeId) use (&$asked): CarrierPlace {
            $asked[] = $placeId;

            return new CarrierPlace(service: PlaceService::Served);
        });
        $ask = new ReflectionMethod(DeliveryCoverage::class, 'ofALinkedPlace');
        $answer = fn (): PlaceService => $ask->invoke(app(DeliveryCoverage::class), 'torod', 'SA', 'EG', PlaceAsked::of(['geo_place_id' => $this->places['quarter'], 'city' => 'x']));

        $this->assertSame(PlaceService::NeedsLink, $answer());
        $this->assertSame([], $asked);

        $city = $this->saudi['riyadh'];
        DB::table('geo_legacy_places')->insert(['kind' => 'city', 'legacy_id' => $city, 'place_id' => $this->places['harbour-north'], 'found_by' => 'person']);
        $this->assertSame(PlaceService::Served, $answer());
        $this->assertSame([$city], $asked);
    }

    public function test_every_door_writes_the_place_in_its_own_column_and_leaves_the_city_empty(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $place = $this->numberOf('harbour-north');
        $kept = ['region_id' => null, 'city_id' => null, 'geo_place_id' => $place, 'city' => 'الميناء الجديد'];
        $of = static fn (array $written): array => array_replace($kept, array_intersect_key($written, $kept));
        $sent = ['country' => 'Egypt', 'city' => null, 'place_id' => $place];

        foreach (AddressChannel::cases() as $channel) {
            $this->assertEquals($kept, $of($this->columns($sent, channel: $channel)), $channel->value);
        }

        $shop = app(StorefrontAddressService::class);
        $form = ['contact_person_name' => 'Trial Person', 'address_type' => 'home', 'address' => 'Street 1', 'phone' => '+201000000000', 'country' => 'Egypt', 'city' => '', 'region_id' => '', 'city_id' => '', 'place_id' => $place];
        $this->assertFalse($shop->isIncomplete(posted: $form, billing: false, guest: false));
        $this->assertTrue($shop->isIncomplete(posted: ['place_id' => $this->numberOf('north')] + $form, billing: false, guest: false));
        $billing = array_combine(array_map(static fn (string $field): string => "billing_{$field}", array_keys($form)), $form);
        foreach ([[$form, false], [$billing, true]] as [$posted, $isBilling]) {
            $row = DB::table('shipping_addresses')->find($shop->saveFromCheckout(posted: $posted, billing: $isBilling));
            $this->assertEquals($kept, $of((array) $row));
        }

        $till = app(ShippingAddressService::class)->getAddAddressData(request: $form + ['zip_code' => null], customerId: 1, addressType: 'home');
        $this->assertEquals($kept, $of($till));

        $copy = app(OrderAddressService::class)->revise(snapshot: ['country' => 'Egypt', 'city' => 'Somewhere', 'phone' => '1'], changes: [], structuredInput: ['place_id' => $place], channel: AddressChannel::Panel);
        $this->assertEquals($kept, $of($copy));
    }

    public function test_without_the_column_or_with_the_form_off_the_directory_changes_nothing(): void
    {
        $this->getJson(self::API . 'places?country=EG')->assertNotFound();
        $this->assertSame([], $this->columns(['country' => 'Egypt', 'city' => 'Somewhere', 'place_id' => $this->numberOf('harbour-north')]));

        $this->switchOn(AddressAbility::PlacesForm);
        (require database_path('migrations/2027_09_03_100200_keep_the_place_of_the_directory_in_an_address.php'))->down();
        AddressSchema::flush();
        $this->app->forgetScopedInstances();
        $this->getJson(self::API . 'form?country=EG')->assertOk()->assertJsonPath('has_places', false);
    }
}

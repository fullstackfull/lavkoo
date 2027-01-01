<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Address\PlacesOfTheStandingLists;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ThePlacesOfACountryAreAskedForTest extends PlacesTestCase
{
    private const API = 'api/v1/address/';

    public function test_a_shop_that_has_the_form_off_has_no_such_questions_and_answers_the_old_ones_as_before(): void
    {
        foreach (['countries', 'form?country=SA', 'places?country=SA', 'places/' . $this->saudi['riyadh'] . '?country=SA'] as $question) {
            $this->getJson(self::API . $question)->assertNotFound()->assertExactJson(['reason' => 'switched_off']);
            $this->getJson('address/' . $question)->assertNotFound();
        }

        $this->getJson(self::API . 'cities?region_id=' . $this->saudi['region_RUH'] . '&q=Riyadh')->assertOk()->assertExactJson(['cities' => [[
            'id' => $this->saudi['riyadh'], 'region_id' => $this->saudi['region_RUH'], 'name_ar' => 'الرياض', 'name_en' => 'Riyadh', 'name' => 'Riyadh',
        ]]]);
    }

    public function test_the_old_questions_keep_their_answers_while_the_form_is_on(): void
    {
        $before = [$this->getJson(self::API . 'regions')->json(), $this->getJson(self::API . 'cities?limit=5')->json()];

        $this->switchOn(AddressAbility::PlacesForm);

        $this->assertSame($before, [$this->getJson(self::API . 'regions')->json(), $this->getJson(self::API . 'cities?limit=5')->json()]);
    }

    public function test_the_form_needs_the_structured_address(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        AddressSchema::setMode(AddressSchema::MODE_OFF);

        $this->getJson(self::API . 'countries')->assertNotFound();
    }

    public function test_each_country_has_the_levels_and_fields_it_has(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $this->city($this->region('KW', 'KW-KU', 'محافظة العاصمة', 'Al Asimah'), 'مدينة الكويت', 'Kuwait City');
        $this->region('AE', 'AE-DU', 'دبي', 'Dubai');

        $this->getJson(self::API . 'form?country=Kuwait')->assertOk()
            ->assertJsonPath('country', 'KW')->assertJsonPath('has_places', true)
            ->assertJsonPath('levels.*.label', ['Governorate', 'Area'])
            ->assertJsonPath('fields.district.label', 'Block')
            ->assertJsonPath('fields.postal_code', ['state' => 'optional', 'pattern' => '^\d{5}$'])
            ->assertJsonPath('fields.national_address.state', 'hidden');

        $this->getJson(self::API . 'form?country=AE')->assertOk()->assertJsonPath('levels.0.label', 'Emirate')->assertJsonPath('fields.postal_code.state', 'hidden');

        $this->getJson('address/form?country=SA')->assertOk()->assertJsonPath('fields.national_address.state', 'required')->assertJsonPath('levels.1.required', true);

        $this->getJson(self::API . 'form?country=FR')->assertOk()->assertJsonPath('has_places', false)->assertJsonPath('levels', [])
            ->assertJsonPath('fields.postal_code', ['state' => 'optional', 'pattern' => null]);
        $this->getJson(self::API . 'form?country=Atlantis')->assertUnprocessable()->assertExactJson(['reason' => 'country_unknown']);
    }

    public function test_the_hundred_and_first_city_is_reached_by_going_on_and_by_its_name_and_by_its_number(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $region = $this->region('EG', 'EG-X', 'محافظة التجربة', 'Trial');
        $ids = [];
        foreach (range(1, 130) as $number) {
            $ids[] = $this->city($region, 'قرية ' . $number, sprintf('Place %03d', $number));
        }
        $parent = PlacesOfTheStandingLists::placeIdOfRegion($region);

        $seen = [];
        $after = null;
        $pages = 0;
        do {
            $page = $this->getJson(self::API . 'places?' . http_build_query(['country' => 'EG', 'parent_id' => $parent, 'limit' => 30, 'after' => $after]))->assertOk()->json();
            $seen = [...$seen, ...array_column($page['places'], 'id')];
            $after = $page['next'];
        } while ($after !== null && ++$pages < 10);

        $this->assertSame($ids, $seen);
        $this->getJson(self::API . 'places?country=EG&q=Place 101')->assertOk()->assertJsonPath('places.0.id', $ids[100])->assertJsonPath('places.0.path.0.name', 'Trial');
        $this->getJson(self::API . 'places/' . $ids[100] . '?country=EG')->assertOk()->assertJsonPath('place.name_en', 'Place 101')->assertJsonPath('place.region_id', $region)->assertJsonPath('place.city_id', $ids[100]);
    }

    public function test_a_place_is_never_answered_for_another_country(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);

        $this->getJson(self::API . 'places/' . $this->saudi['riyadh'] . '?country=EG')->assertNotFound()->assertExactJson(['reason' => 'place_not_in_this_country']);
        $this->getJson(self::API . 'places?country=EG&parent_id=' . PlacesOfTheStandingLists::placeIdOfRegion($this->saudi['region_RUH']))->assertOk()->assertJsonPath('places', []);
        $this->getJson(self::API . 'places?q=Riyadh')->assertUnprocessable();
    }

    public function test_a_place_that_was_put_away_opens_an_old_address_and_is_not_offered(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        DB::table('address_cities')->where('id', $this->saudi['taif'])->update(['is_active' => false]);

        $this->getJson(self::API . 'places/' . $this->saudi['taif'] . '?country=SA')->assertOk()->assertJsonPath('place.selectable', false);
        $this->getJson(self::API . 'places?country=SA&q=Taif')->assertOk()->assertJsonPath('places', [])->assertJsonPath('state', 'not_found');
    }

    public function test_the_three_empty_answers_and_a_broken_connection_are_told_apart(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $empty = $this->region('EG', 'EG-E', 'محافظة خالية', 'Empty');

        $this->getJson(self::API . 'places?country=EG&parent_id=' . PlacesOfTheStandingLists::placeIdOfRegion($empty))->assertJsonPath('state', 'not_loaded');
        $this->getJson(self::API . 'places?country=SA&parent_id=' . $this->saudi['riyadh'])->assertJsonPath('state', 'no_such_level');
        $this->getJson(self::API . 'places?country=SA&q=Nowhereville')->assertJsonPath('state', 'not_found');

        Schema::rename('address_city_aliases', 'address_city_aliases_away');
        $this->getJson(self::API . 'places?country=SA&q=Nowhereville')->assertStatus(503)->assertExactJson(['reason' => 'not_available_now']);
    }

    public function test_a_change_of_the_lists_is_seen_and_the_languages_are_kept_apart(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $question = self::API . 'places?country=SA&parent_id=' . PlacesOfTheStandingLists::placeIdOfRegion($this->saudi['region_MAK']);

        $first = $this->getJson($question)->assertOk();
        $this->assertCount(3, $first->json('places'));
        $this->getJson($question, ['If-None-Match' => $first->headers->get('ETag')])->assertStatus(304);

        $this->travel(1)->minutes();
        $this->city($this->saudi['region_MAK'], 'مدينة جديدة', 'New Town');
        $this->assertCount(4, $this->getJson($question)->json('places'));
    }

    public function test_the_app_is_told_of_the_questions_only_where_they_are_answered(): void
    {
        $config = app(\App\Http\Controllers\RestAPI\v1\ConfigController::class);
        $this->assertSame(['mode', 'national_address_pattern', 'regions_url', 'cities_url'], array_keys($config->unifiedAddressConfig()));

        $this->switchOn(AddressAbility::PlacesForm);

        $this->assertStringEndsWith('api/v1/address/places', $config->unifiedAddressConfig()['places']['places_url']);
        $this->assertNull($config->unifiedAddressConfig()['places']['missing_url']);
    }

    public function test_a_page_asks_the_shop_a_fixed_number_of_questions_however_long_the_list_is(): void
    {
        $this->switchOn(AddressAbility::PlacesForm);
        $asked = function (string $country): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::API . 'places?country=' . $country . '&q=Place&limit=30')->assertOk();

            return count(DB::getQueryLog());
        };
        $small = $this->region('EG', 'EG-S', 'محافظة صغيرة', 'Small');
        $this->city($small, 'مكان', 'Place one');
        $few = $asked('EG');

        $large = $this->region('SY', 'SY-L', 'محافظة كبيرة', 'Large');
        foreach (range(1, 60) as $number) {
            $this->city($large, 'مكان ' . $number, 'Place ' . $number);
        }

        $this->assertLessThanOrEqual($few, $asked('SY'));
    }
}

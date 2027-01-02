<?php

namespace Tests\Feature\Geography\Directory;

use App\Enums\Geography\PlaceLevel;
use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Services\Geography\Address\PlacesOfAnAddressForm;
use App\Services\Geography\Address\PlacesOfTheStandingLists;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Directory\StandingLists;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** A region or a city that an old address names keeps its number and leads to one place, or to none until a person says so. */
class TheStandingListsLeadToPlacesTest extends DirectoryTestCase
{
    /** @var array<string, int> */
    private array $old;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inventAWorld();
        $this->place('XA', 'inner-port', 'south', PlaceLevel::Locality, 'Inner Port', 'الميناء الداخلي', others: ['ميناء']);
        $north = $this->region('محافظة الشمال', 'North Governorate');
        $south = $this->region('محافظة الجنوب', 'Southern');
        $this->old = [
            'north' => $north, 'south' => $south,
            'capital' => $this->city($north, 'المدار', 'Al Madar'),
            'harbour-south' => $this->city($south, 'الميناء الجديد', 'New Harbour'),
            'village' => $this->city($south, 'أم رملة', 'Another Spelling'),
            'part-of-it' => $this->city($south, 'ميناء', 'Port'),
            'nowhere' => $this->city($south, 'لا أحد', 'Nobody'),
            'twice' => $this->city($north, 'الميناء الجديد', 'New Harbour'),
            'twice-again' => $this->city($north, 'الميناء الجديد', 'New Harbour '),
        ];
    }

    public function test_what_is_certain_is_linked_and_the_rest_waits_for_a_person(): void
    {
        $before = AddressCity::query()->orderBy('id')->get()->toArray();
        $this->assertSame(['linked' => 5, 'unsure' => 4, 'stood' => 0], $this->lists()->link('XA', isWritten: false));
        $this->assertSame(0, DB::table('geo_legacy_places')->count());

        $this->lists()->link('XA', isWritten: true);
        $this->assertSame(['linked' => 0, 'unsure' => 4, 'stood' => 5], $this->lists()->link('XA', isWritten: true));
        foreach (['capital', 'harbour-south', 'village'] as $called) {
            $this->assertSame($this->places[$called], $this->lists()->placeOf(StandingLists::CITY, $this->old[$called]), $called);
        }
        foreach (['part-of-it', 'nowhere', 'twice', 'twice-again'] as $called) {
            $this->assertNull($this->lists()->placeOf(StandingLists::CITY, $this->old[$called]), $called);
        }
        $this->assertSame($before, AddressCity::query()->orderBy('id')->get()->toArray());
    }

    public function test_a_place_says_which_old_numbers_an_address_writes(): void
    {
        $this->lists()->link('XA', isWritten: true);

        $this->assertSame(['region_id' => $this->old['north'], 'city_id' => $this->old['capital']], $this->lists()->numbersOf('XA', $this->places['district-one']));
        $this->assertSame(['region_id' => $this->old['south'], 'city_id' => null], $this->lists()->numbersOf('XA', $this->places['old-harbour']));
        $this->assertSame(['region_id' => null, 'city_id' => null], $this->lists()->numbersOf('XB', $this->places['capital']));
    }

    public function test_a_person_decides_inside_the_country_and_a_merged_place_leads_on(): void
    {
        $this->artisan('geography:link-old', ['--city' => $this->old['nowhere'], '--place' => $this->places['old-harbour']])->assertSuccessful();
        $this->assertSame($this->places['old-harbour'], $this->lists()->placeOf(StandingLists::CITY, $this->old['nowhere']));
        $this->lists()->link('XA', isWritten: true);
        $this->assertSame('a_person', DB::table('geo_legacy_places')->where('legacy_id', $this->old['nowhere'])->where('kind', 'city')->value('found_by'));

        DB::table('geo_places')->where('id', $this->places['old-harbour'])->update(['status' => 'merged', 'merged_into_id' => $this->places['harbour-south']]);
        $this->assertSame($this->places['harbour-south'], $this->lists()->placeOf(StandingLists::CITY, $this->old['nowhere']));

        $this->expectException(InvalidArgumentException::class);
        $this->lists()->decide(StandingLists::CITY, $this->old['capital'], $this->places['zeros'], by: 1);
    }

    public function test_no_number_of_the_directory_is_a_number_of_the_standing_lists_and_those_still_answer_the_address_form(): void
    {
        $this->assertGreaterThan(PlacesOfTheStandingLists::REGIONS_FROM * 2, min($this->places));
        $this->assertFalse($this->app->bound(FindsPlaces::class), 'whoever asks for places says which: two kinds of number are never mixed by chance');
        $this->assertInstanceOf(FindsPlaces::class, app(PlacesOfAnAddressForm::class));
    }

    private function lists(): StandingLists
    {
        return app(StandingLists::class);
    }

    private function region(string $arabic, string $english): int
    {
        return AddressRegion::query()->forceCreate(['country_code' => 'XA', 'code' => $english[0], 'name_ar' => $arabic, 'name_en' => $english, 'normalized_ar' => $arabic, 'normalized_en' => $english, 'is_active' => true])->id;
    }

    private function city(int $region, string $arabic, string $english): int
    {
        return AddressCity::query()->forceCreate(['region_id' => $region, 'name_ar' => $arabic, 'name_en' => $english, 'normalized_ar' => $arabic, 'normalized_en' => $english, 'is_active' => true])->id;
    }
}

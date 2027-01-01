<?php

namespace Tests\Feature\Geography\Directory;

use App\Services\Geography\Contracts\DescribesCountries;
use App\Services\Geography\Directory\PlaceFinder;
use App\Services\Geography\Directory\PlaceNumbers;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Data\PlacePage;
use App\Services\Geography\Directory\PlaceText;
use Illuminate\Support\Facades\DB;

class PlacesAreFoundTest extends DirectoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->inventAWorld();
        app()->setLocale('en');
    }

    public function test_a_place_is_found_by_its_arabic_its_latin_and_its_other_name(): void
    {
        foreach (['Al Madar', 'almadar', 'madar', 'المدار', 'مدار', 'الْمَدَار', 'Madar City', 'ma'] as $typed) {
            $this->assertSame($this->places['capital'], $this->found($typed)->places[0]?->id, $typed);
        }
    }

    public function test_a_name_is_looked_for_in_one_country_only(): void
    {
        $this->assertSame([$this->places['capital']], $this->ids($this->found('Al Madar')));
        $this->assertSame([$this->places['other-madar']], $this->ids($this->found('Al Madar', country: 'xb')));
        $this->assertNull(app(PlaceFinder::class)->find('XB', $this->places['capital']));
        $this->assertSame([], $this->found('Al Madar', country: 'XB', underId: $this->places['north'])->places);
    }

    public function test_two_places_of_one_name_are_told_apart_by_their_parents(): void
    {
        $page = $this->found('new harbour');

        $this->assertSame([$this->places['harbour-north'], $this->places['harbour-south']], $this->ids($page));
        $this->assertSame(['Xanadia', 'North Governorate', 'Upper Centre'], array_column($page->places[0]->path, 'name'));
        $this->assertSame([$this->places['harbour-south']], $this->ids($this->found('new harbour', underId: $this->places['south'])));
    }

    public function test_old_and_new_are_not_dropped_from_a_name(): void
    {
        $this->assertSame([$this->places['old-harbour']], $this->ids($this->found('الميناء القديم')));
        $this->assertNotSame(PlaceText::key('الميناء القديم'), PlaceText::key('الميناء الجديد'));
    }

    public function test_what_is_put_away_is_not_offered_and_still_opens(): void
    {
        $this->assertSame([$this->places['village']], $this->ids($this->found('um ramla')) ?: $this->ids($this->found('umm ramla')));
        foreach (['ruin' => 'historic', 'merged' => 'merged', 'held' => 'held'] as $called => $status) {
            $place = app(PlaceFinder::class)->find('XA', $this->places[$called]);
            $this->assertSame($status, $place?->status);
            $this->assertFalse($place->isSelectable);
        }
        $this->assertSame($this->places['village'], app(PlaceFinder::class)->find('XA', $this->places['merged'])->mergedIntoId);
        $this->assertNotContains($this->places['ruin'], $this->ids($this->found('harbour')));
    }

    public function test_a_division_is_found_only_where_its_level_is_asked_for(): void
    {
        $this->assertSame([], $this->found('North Governorate')->places);
        $this->assertSame([$this->places['north']], $this->ids($this->found('North Governorate', levels: ['admin1'])));
    }

    public function test_the_first_level_of_a_country_is_what_it_has(): void
    {
        $finder = app(PlaceFinder::class);

        $this->assertEqualsCanonicalizing([$this->places['north'], $this->places['south']], $this->ids($finder->children('XA')));
        $this->assertEqualsCanonicalizing([$this->places['other-madar'], $this->places['zeros']], $this->ids($finder->children('XB')));
        $this->assertEqualsCanonicalizing([$this->places['centre'], $this->places['capital']], $this->ids($finder->children('XA', $this->places['north'])));
        $this->assertSame([], $finder->children('XB', $this->places['north'])->places);
        $this->assertSame([], $finder->children('XC')->places);
    }

    public function test_every_town_is_reached_page_by_page_and_none_twice(): void
    {
        $this->manyTowns('XB', 'XB', 230);
        foreach (['town', 'بلدة', ''] as $typed) {
            $seen = [];
            $after = null;
            do {
                $page = $this->found($typed, country: 'XB', after: $after, limit: 50);
                array_push($seen, ...$this->ids($page));
                $after = $page->next;
            } while ($after !== null);
            $this->assertCount($typed === '' ? 232 : 230, $seen);
            $this->assertSameSize($seen, array_unique($seen));
        }
        $this->assertSame($this->places['town-101'], $this->found('Town 0101', country: 'XB')->places[0]->id);
    }

    public function test_a_page_mark_nobody_gave_out_and_a_word_of_signs_break_nothing(): void
    {
        $this->assertNotSame([], $this->found('madar', after: "' or 1=1")->places);
        $this->assertSame([], $this->found('%%%zzz')->places);
        $this->assertCount(7, $this->found('_ %')->places);
    }

    public function test_names_are_given_in_the_language_of_the_reader(): void
    {
        app()->setLocale('sa');
        $place = app(PlaceFinder::class)->find('XA', $this->places['district-one']);

        $this->assertSame('الحي الأول', $place->name);
        $this->assertSame(['زنادية', 'محافظة الشمال', 'المدار'], array_column($place->path, 'name'));
        $this->assertSame('First District', $place->names['en']);
    }

    public function test_a_level_the_country_has_not_and_one_we_do_not_hold_are_two_answers(): void
    {
        $forms = app(DescribesCountries::class);
        $this->assertSame(['locality' => 'listed'], array_column($forms->form('XB')->levels, 'state', 'code'));

        DB::table('geo_country_templates')->insert(['country_code' => 'XB', 'fields' => '[]', 'levels' => json_encode([
            ['code' => 'admin1', 'names' => ['en' => 'Province'], 'use' => 'hidden', 'does_not_exist' => true],
            ['code' => 'locality', 'names' => ['en' => 'Town'], 'use' => 'required'],
            ['code' => 'district', 'names' => ['en' => 'Quarter'], 'use' => 'optional'],
        ])]);
        $this->assertSame(['admin1' => 'none', 'locality' => 'listed', 'district' => 'not_here'], array_column($forms->form('XB')->levels, 'state', 'code'));
        $this->assertNull($forms->form('ZZ'));
        $this->assertSame(['XA', 'XB'], array_column($forms->countries('en'), 'code'));
    }

    public function test_a_number_is_given_out_once_also_when_its_place_is_gone(): void
    {
        $last = max($this->places);
        $this->assertSame($last + 1, (int) DB::table('geo_numbers')->where('name', PlaceNumbers::PLACES)->value('next_number'));
        DB::table('geo_places')->where('id', $last)->delete();

        $this->assertSame($last + 1, app(PlaceNumbers::class)->take(PlaceNumbers::PLACES, 3));
        $this->assertSame($last + 4, app(PlaceNumbers::class)->take(PlaceNumbers::PLACES));
    }

    /** @param list<string> $levels */
    private function found(string $typed, string $country = 'XA', ?int $underId = null, array $levels = [], ?string $after = null, int $limit = 25): PlacePage
    {
        return app(PlaceFinder::class)->search(country: $country, text: $typed, underId: $underId, levels: $levels, after: $after, limit: $limit);
    }

    /** @return list<int> */
    private function ids(PlacePage $page): array
    {
        return array_map(static fn (Place $place): int => $place->id, $page->places);
    }
}

<?php

namespace Tests\Feature\Geography\Directory;

use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Contracts\TellsWhereAPlaceIsUsed;
use App\Services\Geography\Directory\PlaceUses;
use App\Services\Geography\Releases\AnotherRunException;
use App\Services\Geography\Releases\DirectoryReleases;
use App\Services\Geography\Releases\OneAtATime;
use App\Services\Geography\Releases\PackageShelf;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\WritesPackagesOfPlaces;
use ZipArchive;

/** A package comes into the directory country by country, whole or not at all, and a place keeps its number whatever a later package says of it. */
class ReleasesOfPlacesTest extends DirectoryTestCase
{
    use WritesPackagesOfPlaces;

    public function test_a_place_of_old_goes_in_at_once_under_a_place_that_has_no_other(): void
    {
        $rows = ['XC' => [
            ['r' => '1', 'l' => 'country', 'n' => 'Xylo', 'c' => 1],
            ['r' => '10', 'u' => '1', 'l' => 'admin1', 'n' => 'Empty Island'],
            ['r' => '20', 'u' => '10', 'l' => 'locality', 'n' => 'Camp of 1940', 's' => 'historic'],
        ]];
        $this->install($this->package('first', $rows));

        $this->assertSame(3, DB::table('geo_places')->count());
        $this->assertSame(0, DB::table('geo_release_problems')->count());
        $this->assertFalse((bool) DB::table('geo_places')->where('name', 'Empty Island')->value('has_children'));
    }

    public function test_a_country_is_installed_and_its_places_are_found(): void
    {
        $this->assertSame(['XA' => 'published'], $this->install($this->package('one', ['XA' => $this->world()], ['XA' => $this->postcodes()])));

        $this->assertSame(8, DB::table('geo_places')->count());
        $this->assertSame($this->numberOf('20'), $this->find('XA', 'المدار'));
        $this->assertSame($this->numberOf('20'), $this->find('XA', 'madar town'));
        $village = app(FindsPlaces::class)->find('XA', $this->numberOf('22'));
        $this->assertSame([$this->numberOf('1'), $this->numberOf('10')], array_column($village->path, 'id'));
        $this->assertSame('ar,en', DB::table('geo_countries')->where('code', 'XA')->value('languages'));
        $this->assertSame($this->numberOf('1'), (int) DB::table('geo_countries')->where('code', 'XA')->value('place_id'));
        $this->assertSame(0, DB::table('geo_staged_places')->count());
        $this->assertEqualsCanonicalizing([$this->numberOf('1'), $this->numberOf('10'), $this->numberOf('11'), $this->numberOf('20')], DB::table('geo_places')->where('has_children', true)->pluck('id')->all());
    }

    public function test_the_same_content_ten_times_changes_neither_numbers_nor_rows(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()], ['XA' => $this->postcodes()]));
        $before = $this->everything();

        for ($time = 2; $time <= 10; $time++) {
            $this->install($this->package("again-{$time}", ['XA' => $this->world()], ['XA' => $this->postcodes()]));
        }
        $this->assertSame($before, $this->everything());

        // The file is another one and says the same of all but one place, so every row is compared.
        $world = $this->world();
        $world[] = ['r' => '90', 'u' => '11', 'l' => 'locality', 'n' => 'One More'];
        $this->install($this->package('more', ['XA' => $world]));
        $this->assertSame($before['places'], array_intersect_key($this->everything()['places'], $before['places']));
        $this->assertSame(9, DB::table('geo_places')->count());
    }

    public function test_a_newer_package_changes_moves_adds_and_puts_away_and_the_numbers_stay(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()]));
        $numbers = $this->numbers();

        $newer = $this->world();
        $newer[3]['n'] = 'Al Madar the Great';
        $newer[3]['u'] = '11';
        unset($newer[6]);
        $newer[] = ['r' => '30', 'u' => '20', 'l' => 'district', 'n' => 'Third District'];
        $this->install($this->package('two', ['XA' => array_values($newer)]));

        $this->assertSame($numbers, array_intersect_key($this->numbers(), $numbers));
        $moved = app(FindsPlaces::class)->find('XA', $numbers['20']);
        $this->assertSame('Al Madar the Great', $moved->names['']);
        $this->assertSame($numbers['11'], $moved->parentId);
        $this->assertSame([$numbers['1'], $numbers['11'], $numbers['20']], array_column(app(FindsPlaces::class)->find('XA', $numbers['23'])->path, 'id'), 'What hangs under a place goes with it.');
        $this->assertSame('held', DB::table('geo_places')->where('id', $numbers['22'])->value('status'));
        $this->assertNull($this->find('XA', 'Umm Ramla'));
        $this->assertSame('not_in_release', DB::table('geo_place_changes')->where('place_id', $numbers['22'])->value('action'));
        $this->assertNotNull($this->numberOf('30'));

        $this->assertSame('published', app(DirectoryReleases::class)->restore('XA', 'invented'));
        $this->assertSame($numbers, array_intersect_key($this->numbers(), $numbers));
        $this->assertSame($numbers['10'], app(FindsPlaces::class)->find('XA', $numbers['20'])->parentId);
        $this->assertSame($numbers['22'], $this->find('XA', 'Umm Ramla'));
        $this->assertSame('held', DB::table('geo_places')->where('id', $this->numberOf('30'))->value('status'));
        $this->assertSame('one', DB::table('geo_releases')->where('id', DB::table('geo_countries')->where('code', 'XA')->value('release_id'))->value('version'));
    }

    public function test_what_a_person_decided_is_not_written_over(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()]));
        $madar = $this->numberOf('20');
        DB::table('geo_places')->where('id', $madar)->update(['name' => 'Our Madar', 'kept' => 'name,parent', 'latitude' => 1.5]);
        DB::table('geo_place_names')->where('place_id', $madar)->where('name', 'Madar Town')->update(['is_refused' => true]);
        DB::table('geo_place_names')->insert(['place_id' => $madar, 'language' => 'ar', 'name' => 'مدارنا', 'kind' => 'translation', 'written_by' => 1]);

        for ($time = 2; $time <= 3; $time++) {
            $newer = $this->world();
            $newer[3] = ['n' => "Another {$time}", 'u' => '11', 'y' => 20.5 + $time] + $newer[3];
            $this->install($this->package("v{$time}", ['XA' => $newer]));

            $row = DB::table('geo_places')->where('id', $madar)->first();
            $this->assertSame('Our Madar', $row->name);
            $this->assertSame($this->numberOf('10'), (int) $row->parent_id);
            $this->assertEquals(20.5 + $time, $row->latitude, 'What nobody decided follows the source.');
            $this->assertNull($this->find('XA', 'Madar Town'), 'A name that was refused does not come back.');
            $this->assertSame($madar, $this->find('XA', 'مدارنا'));
        }
    }

    public function test_what_cannot_be_a_place_is_set_apart_and_counted(): void
    {
        $rows = [
            ...$this->world(),
            ['r' => '20', 'u' => '11', 'l' => 'locality', 'n' => 'A Double'],
            ['r' => '40', 'u' => '999', 'l' => 'locality', 'n' => 'Nobody Above'],
            ['r' => '41', 'u' => '40', 'l' => 'district', 'n' => 'Under Nobody'],
            ['r' => '42', 'u' => '43', 'l' => 'locality', 'n' => 'Ring One'],
            ['r' => '43', 'u' => '42', 'l' => 'locality', 'n' => 'Ring Two'],
            ['r' => '44', 'u' => '11', 'l' => 'locality', 'n' => ' - '],
            ['r' => '45', 'u' => '11', 'l' => 'locality', 'n' => 'Off the Earth', 'y' => 91, 'x' => 10],
            ['r' => '46', 'u' => '11', 'l' => 'mountain', 'n' => 'Peak'],
            ['r' => '47', 'l' => 'locality', 'n' => 'Alone'],
        ];
        $this->install($this->package('one', ['XA' => $rows]));

        $this->assertSame(8, DB::table('geo_places')->count());
        $counts = json_decode(DB::table('geo_release_countries')->value('counts'), true)['set_apart'];
        ksort($counts);
        $this->assertSame(['bad_point' => 1, 'double' => 1, 'no_name' => 1, 'no_parent' => 1, 'parent_missing' => 4, 'unknown_level' => 1], $counts);
        $this->assertSame(9, DB::table('geo_release_problems')->count());
    }

    public function test_a_cut_package_changes_nothing_and_the_whole_one_goes_on(): void
    {
        $whole = $this->package('one', ['XA' => $this->world(), 'XB' => [['r' => '2', 'l' => 'country', 'n' => 'Xebec']]], ['XA' => $this->postcodes()]);
        $this->install($whole);
        $before = $this->everything();

        $newer = $this->world();
        $newer[3]['n'] = 'Written Over';
        $path = $this->package('two', ['XA' => $newer, 'XB' => [['r' => '2', 'l' => 'country', 'n' => 'New Xebec']]], ['XA' => $this->postcodes()]);
        $zip = new ZipArchive();
        $zip->open($path);
        $zip->addFromString('countries/XA.postcodes.ndjson', json_encode(['z' => '1001', 'r' => ['20']]) . "\n");
        $zip->close();

        $this->assertSame(['XA' => 'failed', 'XB' => 'published'], $this->install($path), 'The places of XA were whole and its postcodes were not.');
        $ofXa = static fn (array $places): array => array_filter($places, static fn (string $row): bool => str_contains($row, '"country_code":"XA"'));
        $this->assertSame($ofXa($before['places']), $ofXa($this->everything()['places']));
        $this->assertSame('one', DB::table('geo_releases')->where('id', DB::table('geo_countries')->where('code', 'XA')->value('release_id'))->value('version'));
    }

    public function test_a_country_that_loses_much_waits_for_a_person(): void
    {
        $many = $this->world();
        for ($number = 1; $number <= 60; $number++) {
            $many[] = ['r' => (string) (1000 + $number), 'u' => '11', 'l' => 'locality', 'n' => "Town {$number}"];
        }
        $this->install($this->package('one', ['XA' => $many]));

        $few = $this->package('two', ['XA' => array_slice($many, 0, 20)]);
        $this->assertSame(['XA' => 'held'], $this->install($few));
        $this->assertSame(0, DB::table('geo_places')->where('status', 'held')->count());
        $this->assertSame('many_missing', DB::table('geo_release_countries')->where('state', 'held')->value('problem'));

        $this->assertSame(['XA' => 'held'], $this->install($this->package('none', ['XA' => []]), isApproved: true), 'An empty country is never published, approved or not.');

        $this->assertSame(['XA' => 'published'], $this->install($few, isApproved: true));
        $this->assertSame(48, DB::table('geo_places')->where('status', 'held')->count());
    }

    public function test_a_place_in_use_is_not_moved_by_an_import(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()]));
        $madar = $this->numberOf('20');
        $this->app->bind('test.uses', static fn () => new class($madar) implements TellsWhereAPlaceIsUsed {
            public function __construct(private readonly int $used)
            {
            }

            public function what(): string
            {
                return 'addresses';
            }

            public function count(array $placeIds): array
            {
                return in_array($this->used, $placeIds, true) ? [$this->used => 3] : [];
            }
        });
        $this->app->tag(['test.uses'], PlaceUses::TAG);

        $newer = $this->world();
        $newer[3]['u'] = '11';
        $newer[3]['n'] = 'Renamed';
        $this->install($this->package('two', ['XA' => $newer]));

        $row = DB::table('geo_places')->where('id', $madar)->first();
        $this->assertSame($this->numberOf('10'), (int) $row->parent_id);
        $this->assertSame('Renamed', $row->name);
        $this->assertSame('moved_and_in_use', DB::table('geo_release_problems')->value('problem'));
    }

    public function test_a_number_another_country_still_has_waits_there(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()]));
        $moved = [['r' => '2', 'l' => 'country', 'n' => 'Xebec'], ['r' => '22', 'u' => '2', 'l' => 'locality', 'n' => 'Umm Ramla']];
        $this->install($this->package('two', ['XB' => $moved]));
        $this->assertSame(1, DB::table('geo_places')->where('country_code', 'XB')->count());
        $this->assertSame(1, DB::table('geo_place_refs')->where('ref', '22')->count());

        $without = $this->world();
        unset($without[6]);
        $this->install($this->package('three', ['XA' => array_values($without), 'XB' => [...$moved, ['r' => '77', 'u' => '2', 'l' => 'locality', 'n' => 'Another']]]));
        $this->assertSame(3, DB::table('geo_places')->where('country_code', 'XB')->count());
        $this->assertSame('held', DB::table('geo_places')->where('country_code', 'XA')->where('name', 'Umm Ramla')->value('status'));
    }

    public function test_a_further_source_adds_and_is_taken_back(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()]));
        $madar = $this->numberOf('20');
        $before = $this->everything();
        $more = [
            ['r' => 'm-1', 'u' => 'x', 'l' => 'locality', 'n' => 'Madar of the File', 'm' => $madar, 't' => [['fr', 'Al-Madâr', 'translation']]],
            ['r' => 'm-2', 'u' => 'm-1', 'l' => 'district', 'n' => 'Quarter of the File'],
        ];
        $more[0]['u'] = 'm-0';
        array_unshift($more, ['r' => 'm-0', 'l' => 'country', 'n' => 'Xanadia', 'm' => $this->numberOf('1')]);
        $this->assertSame(['XA' => 'published'], $this->install($this->package('file-1', ['XA' => $more], source: 'file-towns', covers: 'part')));

        $this->assertSame(9, DB::table('geo_places')->count());
        $this->assertSame($madar, $this->find('XA', 'Madar of the File'));
        $this->assertSame($madar, app(FindsPlaces::class)->find('XA', $this->numberOf('m-2', 'file-towns'))->parentId);
        $this->assertSame('Al Madar', DB::table('geo_places')->where('id', $madar)->value('name'));
        $this->assertSame('one', DB::table('geo_releases')->where('id', DB::table('geo_countries')->where('code', 'XA')->value('release_id'))->value('version'));

        app(DirectoryReleases::class)->restore('XA', 'file-towns');
        $this->assertNull($this->find('XA', 'Madar of the File'));
        $this->assertNull($this->find('XA', 'Quarter of the File'));
        $this->assertSame($before['names'], $this->everything()['names']);
    }

    public function test_postcodes_belong_to_several_places_and_the_dropped_ones_go(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()], ['XA' => $this->postcodes()]));
        $this->assertSame([['1001', 0, 2], ['1002', 0, 1], ['77', 1, 1]], $this->codes());
        $this->assertSame([$this->numberOf('20'), $this->numberOf('21')], DB::table('geo_place_postcodes as l')->join('geo_postcodes as c', 'c.id', '=', 'l.postcode_id')->where('c.code', '1001')->orderBy('l.place_id')->pluck('l.place_id')->map(static fn ($id): int => (int) $id)->all());

        $this->install($this->package('two', ['XA' => $this->world()], ['XA' => [['z' => '1001', 'r' => ['20']]]]));
        $this->assertSame([['1001', 0, 1]], $this->codes());
    }

    public function test_two_runs_do_not_change_the_directory_at_once(): void
    {
        $path = $this->package('one', ['XA' => $this->world()]);
        app(OneAtATime::class)->run(function () use ($path): void {
            try {
                $this->install($path);
                $this->fail('A second run was let in.');
            } catch (AnotherRunException) {
                $this->assertSame(0, DB::table('geo_places')->count());
            }
        });
        $this->assertSame(['XA' => 'published'], $this->install($path));
    }

    public function test_one_version_is_one_content(): void
    {
        $this->install($this->package('one', ['XA' => $this->world()]));
        $other = $this->world();
        $other[3]['n'] = 'Something Else';
        $this->expectException(InvalidArgumentException::class);
        app(PackageShelf::class)->enter($this->package('one', ['XA' => $other]));
    }

    /** @return list<array<string, mixed>> */
    private function world(): array
    {
        return [
            ['r' => '1', 'l' => 'country', 'n' => 'Xanadia', 'c' => 1, 't' => [['ar', 'زنادية', 'original', 1]]],
            ['r' => '10', 'u' => '1', 'l' => 'admin1', 'n' => 'North', 'c' => 1, 't' => [['ar', 'الشمال', 'original', 1]]],
            ['r' => '11', 'u' => '1', 'l' => 'admin1', 'n' => 'South', 'c' => 1],
            ['r' => '20', 'u' => '10', 'l' => 'locality', 'n' => 'Al Madar', 'y' => 20.25, 'x' => 40.5, 'p' => 1000, 'w' => 99, 'c' => 1, 't' => [['ar', 'المدار', 'original', 1], ['', 'Madar Town', 'common']]],
            ['r' => '21', 'u' => '11', 'l' => 'locality', 'n' => 'New Harbour', 'i' => [['wkdt', 'Q1']]],
            ['r' => '23', 'u' => '20', 'l' => 'district', 'n' => 'First District'],
            ['r' => '22', 'u' => '10', 'l' => 'locality', 'n' => 'Umm Ramla'],
            ['r' => '24', 'u' => '11', 'l' => 'locality', 'n' => 'Harbour of the Ancients', 'c' => 0, 's' => 'historic'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function postcodes(): array
    {
        return [['z' => '1001', 'r' => ['20', '21']], ['z' => '1002', 'n' => 'Somewhere', 'r' => ['21']], ['z' => '77', 'e' => 1, 'r' => ['10']]];
    }

    private function find(string $country, string $words): ?int
    {
        return (app(FindsPlaces::class)->search(country: $country, text: $words)->places[0] ?? null)?->id;
    }

    /** @return array<string, int> */
    private function numbers(): array
    {
        return DB::table('geo_place_refs')->where('record_type', 'place')->orderBy('ref')->pluck('place_id', 'ref')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /** @return list<array{0: string, 1: int, 2: int}> */
    private function codes(): array
    {
        return DB::table('geo_postcodes as c')->leftJoin('geo_place_postcodes as l', 'l.postcode_id', '=', 'c.id')->groupBy('c.id', 'c.code', 'c.is_prefix')->orderBy('c.code')
            ->selectRaw('c.code, c.is_prefix, count(l.place_id) as many')->get()->map(static fn (object $row): array => [$row->code, (int) $row->is_prefix, (int) $row->many])->all();
    }

    /** @return array<string, array<mixed>> */
    private function everything(): array
    {
        $plain = static fn (object $row): string => json_encode(array_diff_key((array) $row, ['id' => 1, 'release_id' => 1]), JSON_UNESCAPED_UNICODE);

        return [
            'places' => DB::table('geo_places')->orderBy('id')->get(['id', 'country_code', 'parent_id', 'path', 'level', 'name', 'status', 'latitude', 'longitude', 'weight', 'has_children'])->keyBy('id')->map(static fn (object $row): string => json_encode($row))->all(),
            'names' => DB::table('geo_place_names')->orderBy('place_id')->orderBy('name')->orderBy('language')->get()->map($plain)->all(),
            'keys' => DB::table('geo_place_keys')->orderBy('place_id')->orderBy('search_key')->get()->map($plain)->all(),
            'codes' => DB::table('geo_postcodes')->orderBy('id')->get()->map($plain)->all(),
            'links' => DB::table('geo_place_postcodes')->orderBy('place_id')->orderBy('postcode_id')->get()->map($plain)->all(),
        ];
    }
}

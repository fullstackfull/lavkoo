<?php

namespace Tests\Feature\Geography\Directory;

use App\Enums\Geography\DirectoryWorkKind;
use App\Enums\Geography\PlaceLevel;
use App\Enums\Geography\PlaceStatus;
use App\Services\Geography\Coverage\Coverage;
use App\Services\Geography\Data\Place;
use App\Services\Geography\Directory\PlaceFinder;
use App\Services\Geography\Editing\PlaceEditor;
use App\Services\Geography\Sources\GeoNamesCountry;
use App\Services\Geography\Works\DirectoryWorks;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\Support\ServesTheFilesOfGeoNames;
use Tests\Support\WritesPackagesOfPlaces;

/** What is asked for in the panel is done by the schedule: from the files of the source to places that are found, cut in the middle, stopped, asked for twice. */
class WorkOnTheDirectoryTest extends DirectoryTestCase
{
    use ServesTheFilesOfGeoNames;
    use WritesPackagesOfPlaces;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder();
        config(['geography.free_bytes_for_the_world' => 0]);
        Http::preventStrayRequests();
    }

    public function test_the_world_comes_in_from_the_files_of_the_source(): void
    {
        $this->serveTheFilesOfGeoNames();
        $workId = $this->works()->ask(DirectoryWorkKind::World);

        $this->assertSame(1, $this->works()->goOn());
        $this->assertSame('finished', $this->work($workId)->state, (string) $this->work($workId)->problem);

        $finds = app(PlaceFinder::class);
        $this->assertSame('KW', $finds->search('KW', 'حولي')->places[0]->country);
        $this->assertNotEmpty($finds->search('KW', 'hawalli')->places);
        $this->assertNotEmpty($finds->search('BH', 'المنامة')->places);
        foreach (['الفحيحيل', 'Fahaheel', 'Al Fahahil'] as $called) {
            $area = $finds->search('KW', $called)->places;
            $this->assertSame([['الفحاحيل', 'admin2']], array_map(static fn (Place $place): array => [$place->names['ar'] ?? null, $place->level], $area), "{$called}: the area and its town are offered once, by the names of both.");
        }
        $this->assertSame(['locality'], DB::table('geo_places')->where('offered_as_id', $area[0]->id)->pluck('level')->all());
        app(PlaceEditor::class)->putAway($area[0]->id, PlaceStatus::Held, by: 1, reason: 'not an area', seen: app(PlaceEditor::class)->effect($area[0]->id)->mark());
        $this->assertSame('locality', $finds->search('KW', 'الفحيحيل')->places[0]->level, 'Without the area the town is offered again.');
        $this->assertSame(0, DB::table('geo_places')->whereIn('name', ['Khalīj as Sāyir'])->count());
        $kinds = DB::table('geo_places')->where('country_code', 'KW')->groupBy('level')->selectRaw('level, count(*) as many')->pluck('many', 'level');
        $this->assertSame(6, (int) $kinds['admin1'], 'Six governorates, as the source names them.');
        $this->assertSame(0, DB::table('geo_places as p')->leftJoin('geo_places as u', 'u.id', '=', 'p.parent_id')->where('p.level', '!=', 'country')->whereNull('u.id')->count());
        $this->assertSame(0, DB::table('geo_postcodes')->count());
        $this->assertSame(10, DB::table('geo_places')->where('country_code', 'BH')->where('status', 'historic')->where('level', 'admin1')->count(), 'The divisions of old are kept and not offered.');
    }

    public function test_the_report_of_coverage_says_how_many_there_are_and_a_whole_only_where_it_is_known(): void
    {
        $this->serveTheFilesOfGeoNames();
        $this->works()->ask(DirectoryWorkKind::World);
        $this->works()->goOn();
        $file = config('geography.directory') . '/coverage.md';

        $this->artisan('geography:status', ['--report' => $file])->assertSuccessful();

        $counted = DB::table('geo_country_levels')->where('country_code', 'KW')->pluck('active', 'level')->map(static fn (mixed $many): int => (int) $many)->all();
        $there = DB::table('geo_places')->where('country_code', 'KW')->where('status', 'active')->groupBy('level')->selectRaw('level, count(*) as many')->pluck('many', 'level')->map(static fn (mixed $many): int => (int) $many)->all();
        $this->assertEqualsCanonicalizing($there, array_filter($counted));
        $page = (string) file_get_contents($file);
        $this->assertStringContainsString('| KW | admin1 | 6 | 6 | [ISO 3166-2](', $page);
        $this->assertStringContainsString('licensed under CC BY 4.0', $page);
        $this->assertMatchesRegularExpression('/^\| KW [^|]+\| 6 \|.*\| block \|$/m', $page, 'The country, its governorates and the level that is not here.');
        $this->assertDoesNotMatchRegularExpression('/%/', $page);
    }

    public function test_the_same_files_again_keep_every_number_and_what_changed_goes_in(): void
    {
        $this->serveTheFilesOfGeoNames();
        $this->works()->ask(DirectoryWorkKind::World);
        $this->works()->goOn();
        $numbers = DB::table('geo_place_refs')->orderBy('place_id')->orderBy('record_type')->orderBy('ref')->get(['source_id', 'record_type', 'ref', 'place_id'])->all();
        $many = DB::table('geo_places')->count();

        $this->travel(1)->days();
        Http::swap(new Factory());
        $this->serveTheFilesOfGeoNames(['allCountries.txt' => static fn (string $text): string => str_replace("\tAl Jahrā’\t", "\tAl Jahra Renamed\t", $text)]);
        $workId = $this->works()->ask(DirectoryWorkKind::World);
        $this->works()->goOn();
        $this->assertSame('finished', $this->work($workId)->state);
        $this->assertEquals($numbers, DB::table('geo_place_refs')->orderBy('place_id')->orderBy('record_type')->orderBy('ref')->get(['source_id', 'record_type', 'ref', 'place_id'])->all());
        $this->assertSame($many, DB::table('geo_places')->count());
        $this->assertGreaterThan(0, DB::table('geo_places')->where('name', 'Al Jahra Renamed')->count());
    }

    public function test_one_country_is_looked_at_first_and_goes_in_when_a_person_says_so(): void
    {
        $this->serveTheFilesOfGeoNames();
        $workId = $this->works()->ask(DirectoryWorkKind::Country, ['BH']);
        $this->works()->goOn();

        $this->assertSame('looked', $this->work($workId)->state, (string) $this->work($workId)->problem);
        $this->assertSame(0, DB::table('geo_places')->count());

        $this->assertTrue($this->works()->approve($workId, by: 1));
        $this->assertFalse($this->works()->approve($workId, by: 1), 'Said twice is said once.');
        $this->works()->goOn();
        $this->assertSame('finished', $this->work($workId)->state);
        $this->assertGreaterThan(100, DB::table('geo_places')->where('country_code', 'BH')->count());
        $this->assertSame(0, DB::table('geo_places')->where('country_code', 'KW')->count());
    }

    public function test_the_same_wish_twice_is_one_work_and_a_stopped_one_goes_on(): void
    {
        $workId = $this->works()->ask(DirectoryWorkKind::World);
        $this->assertSame($workId, $this->works()->ask(DirectoryWorkKind::World));
        $this->assertNotSame($workId, $this->works()->ask(DirectoryWorkKind::Country, ['KW']));

        $this->assertTrue($this->works()->stop($workId));
        $this->assertFalse($this->works()->stop($workId));
        $this->assertTrue($this->works()->resume($workId));
        $this->assertSame('waiting', $this->work($workId)->state);
    }

    public function test_a_source_that_does_not_answer_leaves_everything_and_says_so(): void
    {
        Http::fake(['*' => Http::response('', 503)]);
        $workId = $this->works()->ask(DirectoryWorkKind::World);
        $this->works()->goOn();

        $this->assertSame('failed', $this->work($workId)->state);
        $this->assertSame(0, DB::table('geo_places')->count());
        $this->assertFalse($this->works()->hasSomethingToDo());

        $this->assertTrue($this->works()->resume($workId));
        Http::swap(new Factory());
        $this->serveTheFilesOfGeoNames();
        $this->works()->goOn();
        $this->assertSame('finished', $this->work($workId)->state);
    }

    public function test_a_work_that_was_cut_goes_on_with_the_next_call_and_not_for_ever(): void
    {
        $this->serveTheFilesOfGeoNames();
        $workId = $this->works()->ask(DirectoryWorkKind::World);
        DB::table('geo_works')->where('id', $workId)->update(['state' => 'building', 'tries' => 2]);
        $this->works()->goOn();
        $this->assertSame('finished', $this->work($workId)->state, 'What a killed run left open is taken up.');

        $again = $this->works()->ask(DirectoryWorkKind::Country, ['BH']);
        DB::table('geo_works')->where('id', $again)->update(['tries' => 5]);
        $this->works()->goOn();
        $this->assertSame('failed', $this->work($again)->state);
    }

    public function test_an_empty_directory_is_completed_with_the_world_and_a_fresh_one_needs_nothing(): void
    {
        $workId = $this->works()->ask(DirectoryWorkKind::Missing);
        $this->assertSame('world', $this->work($workId)->kind);

        $this->serveTheFilesOfGeoNames();
        $this->works()->goOn();
        $this->assertSame([], app(Coverage::class)->lacking());
        $this->expectException(InvalidArgumentException::class);
        $this->works()->ask(DirectoryWorkKind::Missing);
    }

    public function test_the_figures_of_a_country_are_what_stands_in_it(): void
    {
        $this->install($this->package('one', ['XA' => [
            ['r' => '1', 'l' => 'country', 'n' => 'Xanadia', 'c' => 1],
            ['r' => '10', 'u' => '1', 'l' => 'admin1', 'n' => 'North', 'c' => 1],
            ['r' => '20', 'u' => '10', 'l' => 'locality', 'n' => 'Same', 'p' => [10, 20]],
            ['r' => '21', 'u' => '10', 'l' => 'locality', 'n' => 'Same'],
            ['r' => '22', 'u' => '10', 'l' => 'locality', 'n' => 'Other'],
        ]]));
        $levels = array_column(app(Coverage::class)->country('XA'), null, 'code');

        $this->assertSame([1, 3], [(int) $levels['admin1']['active'], (int) $levels['locality']['active']]);
        $this->assertSame(2, (int) $levels['locality']['of_one_name']);
        $this->assertNull($levels['locality']['known'], 'Nobody said how many there are, so no share is given.');
        $this->assertSame(4, array_column(app(Coverage::class)->world(), null, 'code')['XA']['places']);

        app(PlaceEditor::class)->add(country: 'XA', parentId: (int) DB::table('geo_places')->where('name', 'North')->value('id'), level: PlaceLevel::Locality, name: 'New', names: [], by: 1);
        $this->works()->goOn();
        $this->assertSame(5, array_column(app(Coverage::class)->world(), null, 'code')['XA']['places'], 'What a person adds is counted when the schedule goes on.');
    }

    public function test_how_many_there_are_is_said_with_its_source_and_a_shop_that_writes_its_levels_keeps_it(): void
    {
        $this->serveTheFilesOfGeoNames();
        $this->works()->ask(DirectoryWorkKind::World);
        $this->works()->goOn();
        DB::table('geo_country_templates')->insert(['country_code' => 'BH', 'levels' => json_encode([['code' => 'admin1', 'names' => ['en' => 'Governorate'], 'use' => 'required']]), 'fields' => '[]']);
        $levels = array_column(app(Coverage::class)->country('BH'), null, 'code');

        $this->assertSame(4, $levels['admin1']['known']);
        $this->assertStringStartsWith('https://www.iso.org/', $levels['admin1']['known_from']['url']);
        $this->assertNull($levels['locality']['known']);
    }

    public function test_a_spelling_in_latin_letters_is_not_shown_as_the_arabic_name(): void
    {
        $read = new ReflectionMethod(GeoNamesCountry::class, 'sayings');
        [$names] = $read->invoke(new GeoNamesCountry([]), 'Hail Region', 'Hail Region', [
            "1\tar\tḨā’il\t1\t\t\t\t", "2\tar\tمنطقة حائل\t\t\t\t\t", "3\tuk\tOblast Khail\t\t\t\t\t", "4\ten\tHa'il Region\t\t\t\t\t",
        ]);

        $this->assertSame([['ar', 'منطقة حائل'], ['en', "Ha'il Region"], ['', 'Ḩā’il'], ['', 'Oblast Khail']], array_map(static fn (array $name): array => array_slice($name, 0, 2), $names));
    }

    public function test_with_the_switch_off_the_commands_do_nothing(): void
    {
        $this->works()->ask(DirectoryWorkKind::World);
        Artisan::call('geography:go-on');
        Artisan::call('geography:refresh');
        $this->assertSame('waiting', DB::table('geo_works')->value('state'));
        $this->assertSame(1, DB::table('geo_works')->count());
        Http::assertNothingSent();
    }

    private function works(): DirectoryWorks
    {
        return app(DirectoryWorks::class);
    }

    private function work(int $workId): object
    {
        return DB::table('geo_works')->where('id', $workId)->first();
    }
}

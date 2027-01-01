<?php

namespace Tests\Feature\Geography\Directory;

use App\Services\Geography\Directory\PlaceFinder;
use App\Services\Geography\Package\Package;
use App\Services\Geography\Releases\DirectoryReleases;
use App\Services\Geography\Releases\PackageShelf;
use App\Services\Geography\Uploads\ColumnsOfAFile;
use App\Services\Geography\Uploads\PackageOfAFile;
use App\Services\Geography\Uploads\RowsOfAFile;
use App\Services\Geography\Uploads\ShelfOfUploads;
use App\Services\Geography\Uploads\UploadRefusedException;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WritesPackagesOfPlaces;
use ZipArchive;

class AFileOfPlacesTest extends DirectoryTestCase
{
    use WritesPackagesOfPlaces;

    private const TABLE = [
        ['Number', 'Name', 'الاسم العربي', 'Governorate', 'City', 'Level', 'Lat', 'Lon', 'Postcode'],
        ['1', 'Al Madar', 'المدار', 'North', '', 'city', '', '', '1001;1002'],
        ['2', 'New Town', 'البلدة الجديدة', 'South', '', 'town', '10.5', '20.25', '0077'],
        ['3', 'River Quarter', 'حي النهر', 'South', 'New Harbour', 'neighbourhood', '', '', ''],
        ['4', 'Lost', 'ضائع', 'Nowhere', '', 'city', '', '', ''],
        ['5', 'Off', 'خارج', 'South', '', 'city', '95', '20', ''],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->install($this->package('one', ['XA' => [
            ['r' => '1', 'l' => 'country', 'n' => 'Xanadia', 'c' => 1],
            ['r' => '10', 'u' => '1', 'l' => 'admin1', 'n' => 'North', 'c' => 1],
            ['r' => '11', 'u' => '1', 'l' => 'admin1', 'n' => 'South', 'c' => 1],
            ['r' => '20', 'u' => '10', 'l' => 'locality', 'n' => 'Al Madar'],
            ['r' => '21', 'u' => '11', 'l' => 'locality', 'n' => 'New Harbour'],
        ]]));
    }

    /** @return array<string, array{0: string}> */
    public static function formats(): array
    {
        return ['csv' => ['csv'], 'semicolons' => ['semicolon.csv'], 'tsv' => ['tsv'], 'json' => ['json'], 'ndjson' => ['ndjson'], 'xlsx' => ['xlsx'], 'zip' => ['csv.zip'], 'gz' => ['csv.gz']];
    }

    #[DataProvider('formats')]
    public function test_the_same_table_in_any_format_becomes_the_same_places(string $format): void
    {
        $releaseId = $this->entered($this->file($format, self::TABLE));
        $counts = app(DirectoryReleases::class)->preview($releaseId, 'XA');

        $this->assertEquals(['parent_not_certain' => 1, 'bad_point' => 1], $counts['set_apart'], 'MySQL keeps the keys of a JSON column in its own order.');
        $this->assertSame(5, DB::table('geo_places')->count(), 'Looking changes nothing.');

        $this->assertSame(['XA' => 'published'], app(DirectoryReleases::class)->install($releaseId));
        $this->assertSame(7, DB::table('geo_places')->count());
        $this->assertSame($this->numberOf('20'), $this->find('المدار'), 'A place the directory has gets the name and no second number.');
        $this->assertSame($this->numberOf('21'), app(PlaceFinder::class)->find('XA', $this->find('حي النهر'))->parentId);
        $this->assertSame(['0077', '1001', '1002'], DB::table('geo_postcodes')->orderBy('code')->pluck('code')->all());
        $this->assertEquals(10.5, DB::table('geo_places')->where('name', 'New Town')->value('latitude'));
        $this->assertSame(['5', '6'], DB::table('geo_release_problems')->orderBy('ref')->pluck('ref')->all(), 'The line of the file is told.');
    }

    public function test_the_same_file_again_changes_nothing_and_a_corrected_one_keeps_the_numbers(): void
    {
        app(DirectoryReleases::class)->install($this->entered($this->file('csv', self::TABLE)));
        $numbers = DB::table('geo_place_refs')->orderBy('ref')->pluck('place_id', 'ref')->all();
        $this->travel(1)->minutes();
        app(DirectoryReleases::class)->install($this->entered($this->file('csv', self::TABLE)));
        $this->assertSame(7, DB::table('geo_places')->count());

        $corrected = self::TABLE;
        $corrected[2][1] = 'New Town Renamed';
        $this->travel(1)->minutes();
        app(DirectoryReleases::class)->install($this->entered($this->file('csv', $corrected)));
        $this->assertSame($numbers, DB::table('geo_place_refs')->orderBy('ref')->pluck('place_id', 'ref')->all());
        $this->assertSame('New Town Renamed', DB::table('geo_places')->where('id', $numbers['2'])->value('name'));

        app(DirectoryReleases::class)->restore('XA', PackageOfAFile::codeOf('A list'));
        $this->assertNull($this->find('New Town Renamed'));
        $this->assertNull($this->find('المدار'));
        $this->assertSame($this->numberOf('20'), $this->find('Al Madar'));
    }

    public function test_a_row_may_come_before_the_one_it_lies_under_and_a_ring_is_set_apart(): void
    {
        $table = [
            ['number', 'parent_number', 'name', 'level', 'region'],
            ['d', 't2', 'Quarter', 'district', ''],
            ['t2', 't1', 'Part of it', 'city', ''],
            ['t1', '', 'Big Town', 'city', 'South'],
            ['r1', 'r2', 'Ring One', 'city', ''],
            ['r2', 'r1', 'Ring Two', 'city', ''],
        ];
        $releaseId = $this->entered($this->file('csv', $table));
        app(DirectoryReleases::class)->install($releaseId);

        $this->assertSame(['Xanadia', 'South', 'Big Town', 'Part of it'], array_column(app(PlaceFinder::class)->find('XA', $this->find('Quarter'))->path, 'name'));
        $this->assertNull($this->find('Ring One'));
        $this->assertSame(2, DB::table('geo_release_problems')->where('problem', 'parent_missing')->count());
    }

    public function test_a_formula_is_read_as_the_value_it_was_saved_with(): void
    {
        $path = $this->folder() . '/f.xlsx';
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['name', 'region']));
        $writer->addRow(new Row([new FormulaCell('=WEBSERVICE("https://example.com")', null, 'Saved Town'), new StringCell('South', null)]));
        $writer->close();
        $shelf = app(ShelfOfUploads::class);
        $rows = iterator_to_array(app(RowsOfAFile::class)->read($shelf->open($shelf->keep($path, 'f.xlsx', 1))));
        $this->assertSame('South', $rows[2]['region']);
        $this->assertStringNotContainsString('WEBSERVICE', $rows[2]['name'] ?? '');
    }

    public function test_what_is_too_large_or_no_table_is_not_taken(): void
    {
        $folder = $this->folder();
        file_put_contents("{$folder}/a.csv", str_repeat("a,b\n", 1000));
        config(['geography.upload.max_bytes' => 100]);
        $this->assertRefused('the_file_is_too_large', "{$folder}/a.csv");

        config(['geography.upload.max_bytes' => 10 ** 6, 'geography.upload.max_unpacked_bytes' => 2000]);
        file_put_contents("{$folder}/b.csv.gz", gzencode(str_repeat('0', 10 ** 6)));
        $this->assertRefused('the_file_is_too_large_when_it_is_unpacked', "{$folder}/b.csv.gz");
        $this->zip("{$folder}/c.zip", ['x.csv' => str_repeat('0', 10 ** 6)]);
        $this->assertRefused('the_file_is_too_large_when_it_is_unpacked', "{$folder}/c.zip");
        $this->zip("{$folder}/sheet.xlsx", ['xl/worksheets/sheet1.xml' => str_repeat('0', 10 ** 6)]);
        $this->assertRefused('the_file_is_too_large_when_it_is_unpacked', "{$folder}/sheet.xlsx");

        $this->zip("{$folder}/two.zip", ['x.csv' => 'a', 'y.csv' => 'b']);
        $this->assertRefused('the_archive_holds_exactly_one_table', "{$folder}/two.zip");
        $this->zip("{$folder}/outside.zip", ['../../outside.csv' => "name\nx"]);
        $mark = app(ShelfOfUploads::class)->keep("{$folder}/outside.zip", 'outside.zip', 1);
        $this->assertStringStartsWith(config('geography.directory') . '/uploads/', app(ShelfOfUploads::class)->open($mark)['path'], 'A name in an archive chooses no folder.');
        $this->assertRefused('this_kind_of_file_is_not_read', "{$folder}/a.csv", 'a.php');
        $this->assertRefused('this_file_is_no_longer_here_upload_it_again', null);
        $this->assertSame(1, count(glob(config('geography.directory') . '/uploads/*')), 'What was refused leaves nothing behind.');
    }

    public function test_the_meaning_of_the_columns_is_guessed_and_then_checked(): void
    {
        $this->assertSame(
            ['number' => 'ID', 'level' => 'Type', 'name' => 'الاسم', 'name_en' => 'English Name', 'region' => 'المحافظة', 'latitude' => 'lat', 'longitude' => 'lng'],
            ColumnsOfAFile::guess(['ID', 'الاسم', 'English Name', 'Type', 'المحافظة', 'lat', 'lng', 'whatever']),
        );
        $this->assertSame(['name' => 'a'], ColumnsOfAFile::checked(['name' => 'a', 'level' => 'not a head', 'nonsense' => 'b'], ['a', 'b']));
        $this->expectExceptionMessage('one_column_means_one_thing');
        ColumnsOfAFile::checked(['name' => 'a', 'name_ar' => 'a'], ['a']);
    }

    public function test_the_package_of_a_file_says_what_it_was_made_of(): void
    {
        $manifest = Package::open($this->made($this->file('csv', self::TABLE)))->manifest;

        $this->assertSame('part', $manifest['covers']);
        $source = $manifest['sources'][PackageOfAFile::codeOf('A list')];
        $this->assertSame(['A list', 'CC0', false, 'table.csv'], [$source['name'], $source['licence'], $source['may_be_passed_on'], $source['file']]);
        $this->assertSame('الاسم العربي', $source['columns']['name_ar']);
    }

    private function entered(string $path): int
    {
        return app(PackageShelf::class)->enter($this->made($path), 'file', 1);
    }

    private function made(string $path): string
    {
        $shelf = app(ShelfOfUploads::class);
        $file = $shelf->open($shelf->keep($path, basename($path), 1));
        $heads = app(RowsOfAFile::class)->heads($file);

        return app()->make(PackageOfAFile::class)->make(file: $file, map: ColumnsOfAFile::checked(ColumnsOfAFile::guess($heads), $heads), said: [
            'country' => 'XA', 'level' => 'locality', 'source' => 'A list', 'licence' => 'CC0', 'url' => null, 'may_be_passed_on' => false,
        ]);
    }

    /** @param list<list<string>> $table */
    private function file(string $format, array $table): string
    {
        $path = $this->folder() . "/table.{$format}";
        $separated = static fn (string $sign): string => implode("\n", array_map(static fn (array $row): string => implode($sign, array_map(static fn (string $cell): string => '"' . $cell . '"', $row)), $table));
        $objects = array_map(static fn (array $row): array => array_combine($table[0], $row), array_slice($table, 1));
        match ($format) {
            'csv' => file_put_contents($path, "\xEF\xBB\xBF" . $separated(',')),
            'semicolon.csv' => file_put_contents($path, $separated(';')),
            'tsv' => file_put_contents($path, $separated("\t")),
            'json' => file_put_contents($path, json_encode(['rows' => $objects])),
            'ndjson' => file_put_contents($path, "\n" . implode("\n", array_map(json_encode(...), $objects))),
            'csv.gz' => file_put_contents($path, gzencode($separated(','))),
            'csv.zip' => $this->zip($path, ['folder/table.csv' => $separated(','), '__MACOSX/table.csv' => 'x', 'readme.md' => 'x']),
            'xlsx' => $this->sheet($path, $table),
        };

        return $path;
    }

    /** @param list<list<string>> $table */
    private function sheet(string $path, array $table): void
    {
        $writer = new Writer();
        $writer->openToFile($path);
        foreach ($table as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();
    }

    /** @param array<string, string> $files */
    private function zip(string $path, array $files): void
    {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $text) {
            $zip->addFromString($name, $text);
        }
        $zip->close();
    }

    private function assertRefused(string $why, ?string $path, ?string $called = null): void
    {
        try {
            $path === null ? app(ShelfOfUploads::class)->open('../../../etc') : app(ShelfOfUploads::class)->keep($path, $called ?? basename($path), 1);
            $this->fail("Taken: {$path}");
        } catch (UploadRefusedException $refusal) {
            $this->assertSame($why, $refusal->getMessage());
        }
    }

    private function find(string $words): ?int
    {
        return (app(PlaceFinder::class)->search(country: 'XA', text: $words)->places[0] ?? null)?->id;
    }
}

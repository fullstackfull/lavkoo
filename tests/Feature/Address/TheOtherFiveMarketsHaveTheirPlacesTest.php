<?php

namespace Tests\Feature\Address;

use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Services\Address\AddressImporter;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The regions and cities of the five markets besides Saudi Arabia exist in the address master, and importing them leaves Saudi Arabia alone
 * (H1-02, H1-11).
 *
 * The importer wrote `country_code = 'SA'` for every row whatever file it read, so the other five markets could not be in the master at all
 * and their addresses stayed free text. A file now says which country it is about, in `_meta.country`, and a file that names none is still
 * Saudi Arabia -- so the Saudi file imports into exactly the country it imported into before.
 *
 * The data shipped is each country's top-level administrative divisions with their ISO 3166-2 codes, and the principal cities of each, for
 * an operator to extend. **Nothing is imported by shipping it**: `address:import` is a console command an operator runs, and this test is
 * what proves the files load cleanly when they do.
 */
class TheOtherFiveMarketsHaveTheirPlacesTest extends AddressTestCase
{
    /** What each file must hold: the country, how many divisions it has, and a division and a city a reader can check. */
    public static function markets(): array
    {
        return [
            'United Arab Emirates' => ['AE', 7, 'AE-DU', 'Dubai', 'Khor Fakkan'],
            'Kuwait' => ['KW', 6, 'KW-HA', 'Hawalli', 'Salmiya'],
            'Qatar' => ['QA', 8, 'QA-DA', 'Doha', 'Lusail'],
            'Bahrain' => ['BH', 4, 'BH-15', 'Muharraq', 'Hamad Town'],
            'Oman' => ['OM', 11, 'OM-ZU', 'Dhofar', 'Salalah'],
        ];
    }

    private function fileOf(string $country, string $kind): string
    {
        return database_path('data/address/gcc/' . strtolower($country) . '-' . $kind . '.json');
    }

    #[DataProvider('markets')]
    public function test_a_markets_divisions_and_cities_are_imported_under_its_own_country(string $country, int $divisions, string $code, string $division, string $city): void
    {
        $importer = app(AddressImporter::class);

        $dry = $importer->import($this->fileOf($country, 'regions'), $this->fileOf($country, 'cities'), apply: false);

        $this->assertSame($divisions, $dry['regions']['created'], $country . ' does not announce its divisions');
        $this->assertSame(0, $dry['regions']['skipped'], $country . ' has a division row the importer refuses');
        $this->assertSame(0, $dry['cities']['skipped'], $country . ' has a city row the importer refuses, so a city names a division that is not in its own file');
        $this->assertSame(0, AddressRegion::query()->count(), 'a dry run wrote a row');

        $importer->import($this->fileOf($country, 'regions'), $this->fileOf($country, 'cities'), apply: true);

        $this->assertSame($divisions, AddressRegion::query()->where('country_code', $country)->count(), $country . ' did not get its divisions');
        $this->assertSame(0, AddressRegion::query()->where('country_code', '!=', $country)->count(), 'a division was written under another country');
        $this->assertSame($division, AddressRegion::query()->where('country_code', $country)->where('code', $code)->value('name_en'), $code . ' is not the division it names');
        $this->assertTrue(
            AddressCity::query()->where('name_en', $city)->exists(),
            $city . ' is not among ' . $country . "'s cities",
        );

        $again = $importer->import($this->fileOf($country, 'regions'), $this->fileOf($country, 'cities'), apply: true);

        $this->assertSame(0, $again['regions']['created'], 'a second import made the divisions again');
        $this->assertSame(0, $again['cities']['created'], 'a second import made the cities again');
    }

    public function test_the_five_markets_live_beside_each_other_and_beside_saudi_arabia(): void
    {
        $importer = app(AddressImporter::class);

        $importer->import(
            database_path('data/address/regions.json'),
            database_path('data/address/cities.json'),
            apply: true,
        );

        $saudiRegions = AddressRegion::query()->where('country_code', 'SA')->count();
        $saudiCities = AddressCity::query()->count();

        $this->assertSame(13, $saudiRegions, 'the Saudi file, which names no country, no longer imports into Saudi Arabia');

        foreach (self::markets() as [$country, $divisions, , , ]) {
            $importer->import($this->fileOf($country, 'regions'), $this->fileOf($country, 'cities'), apply: true);

            $this->assertSame(
                $divisions,
                AddressRegion::query()->where('country_code', $country)->count(),
                $country . ' did not keep its own divisions once another market was imported',
            );
        }

        $this->assertSame($saudiRegions, AddressRegion::query()->where('country_code', 'SA')->count(), "importing the other markets changed Saudi Arabia's divisions");
        $this->assertGreaterThan($saudiCities, AddressCity::query()->count(), 'the other markets added no city');
        $this->assertSame(
            ['AE', 'BH', 'KW', 'OM', 'QA', 'SA'],
            AddressRegion::query()->distinct()->orderBy('country_code')->pluck('country_code')->all(),
            'the master does not hold exactly the six markets',
        );
    }

    public function test_a_file_that_names_no_country_is_saudi_arabia_and_a_bad_code_is_refused(): void
    {
        $this->assertSame('SA', $this->countryOfTheFile([]), 'a file with no _meta.country must stay the Saudi import it was');
        $this->assertSame('AE', $this->countryOfTheFile(['country' => 'ae']));

        $this->expectExceptionMessage('two-letter country code');
        $this->countryOfTheFile(['country' => 'United Arab Emirates']);
    }

    /** Reads the importer's own answer for a `_meta` block, through the method that decides it. */
    private function countryOfTheFile(array $meta): string
    {
        $method = new \ReflectionMethod(AddressImporter::class, 'countryOf');

        return $method->invoke(app(AddressImporter::class), ['_meta' => $meta]);
    }
}

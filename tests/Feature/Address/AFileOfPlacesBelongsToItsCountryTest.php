<?php

namespace Tests\Feature\Address;

use App\Models\AddressCity;
use App\Models\AddressCityAlias;
use App\Models\AddressRegion;
use App\Services\Address\AddressCatalog;
use App\Services\Address\AddressImporter;
use App\Services\Address\AddressText;
use App\Services\Address\CityAliasNamespace;
use Illuminate\Support\Facades\DB;
use Tests\Support\WritesTemporaryFiles;

class AFileOfPlacesBelongsToItsCountryTest extends AddressTestCase
{
    use WritesTemporaryFiles;

    public function test_one_number_of_a_region_in_two_countries_leads_a_city_to_its_own_country(): void
    {
        $this->import(regions: $this->regions('SA', 'saudi', 'SA-01'));
        $this->import(regions: $this->regions('JO', 'jordan', 'JO-AM'));
        $report = $this->import(cities: $this->cities(['source' => 'saudi_cities', 'country' => 'SA'], 2));
        $this->import(cities: $this->cities(['source' => 'jordan_cities', 'country' => 'JO'], 3));

        $this->assertSame([], $report['problems']);
        $this->assertSame(['JO' => 3, 'SA' => 2], DB::table('address_cities as c')->join('address_regions as r', 'r.id', '=', 'c.region_id')->groupBy('r.country_code')->orderBy('r.country_code')->selectRaw('r.country_code, count(*) as many')->pluck('many', 'country_code')->map(static fn (mixed $many): int => (int) $many)->all());
    }

    public function test_a_cities_file_that_names_no_country_is_not_guessed_where_the_number_is_a_region_of_two(): void
    {
        $this->import(regions: $this->regions('SA', 'saudi', 'SA-01'));
        $alone = $this->import(cities: $this->cities(['source' => 'old'], 1));
        $this->assertSame(1, $alone['cities']['created'], 'While the number is one region, an old file goes on as before.');

        $this->import(regions: $this->regions('JO', 'jordan', 'JO-AM'));
        $report = $this->import(cities: $this->cities(['source' => 'unknown'], 1));
        $this->assertSame([0, 1], [$report['cities']['created'], $report['cities']['skipped']]);
        $this->assertStringContainsString('more than one country', $report['problems'][0]);

        $named = $this->import(cities: $this->cities(['source' => 'saudi'], 1));
        $this->assertSame(1, $named['cities']['created'], 'A file of the same source as the regions is certain.');
    }

    public function test_the_country_that_is_taken_is_said_and_a_region_of_another_country_is_refused(): void
    {
        $known = $this->import(regions: ['_meta' => ['source' => 'nad_snapshot_2022']] + $this->regions('SA', 'x', 'SA-01'));
        $this->assertSame([], $known['notes'], 'The old files of the shop are known.');

        $unknown = $this->import(regions: ['_meta' => ['source' => 'somebody']] + $this->regions('SA', 'x', 'JO-AM'));
        $this->assertStringContainsString('names no country and is read as SA', $unknown['notes'][0]);
        $this->assertSame('region row 0: code JO-AM is not one of SA', $unknown['problems'][0]);
        $this->assertSame(0, AddressRegion::where('code', 'JO-AM')->count());
    }

    public function test_an_import_of_more_than_one_bundle_counts_and_repeats_rightly(): void
    {
        $regions = $this->regions('SA', 'saudi', 'SA-01');
        $first = $this->import(regions: $regions, cities: $this->cities(['source' => 'many', 'country' => 'SA'], 1203));
        $ids = AddressCity::query()->orderBy('id')->pluck('id', 'source_ref')->all();
        $again = $this->import(cities: $this->cities(['source' => 'many', 'country' => 'SA'], 1203));
        $less = $this->import(cities: $this->cities(['source' => 'many', 'country' => 'SA'], 1100));

        $this->assertSame([1203, 0], [$first['cities']['created'], $first['cities']['not_in_file']]);
        $this->assertSame([0, 1203, 0], [$again['cities']['created'], $again['cities']['unchanged'], $again['cities']['not_in_file']]);
        $this->assertSame(103, $less['cities']['not_in_file']);
        $this->assertSame($ids, AddressCity::query()->orderBy('id')->pluck('id', 'source_ref')->all());
    }

    public function test_a_city_beyond_the_first_hundred_is_reached_by_the_next_part_of_the_list(): void
    {
        $this->import(regions: $this->regions('SA', 'saudi', 'SA-01'), cities: $this->cities(['source' => 'many', 'country' => 'SA'], 250));
        $catalog = app(AddressCatalog::class);
        foreach ([null, 'Bardun'] as $query) {
            $seen = collect([1, 2, 3, 4])->flatMap(static fn (int $page) => $catalog->searchCities(query: $query, limit: 100, page: $page)->pluck('id'));
            $this->assertCount(250, $seen);
            $this->assertCount(250, $seen->unique());
            $this->assertSame($catalog->searchCities(query: $query, limit: 100)->pluck('id')->all(), $seen->take(100)->all(), 'The first part is the list as it was.');
        }
    }

    public function test_the_spellings_of_a_country_without_a_shop_are_its_own_and_its_old_ones_stay(): void
    {
        $this->import(regions: $this->regions('SA', 'saudi', 'SA-01'), cities: $this->cities(['source' => 's', 'country' => 'SA'], 1));
        $this->import(regions: $this->regions('JO', 'jordan', 'JO-AM'), cities: $this->cities(['source' => 'j', 'country' => 'JO'], 2));
        [$saudi, $first, $second] = [AddressCity::where('source', 's')->first(), ...AddressCity::where('source', 'j')->orderBy('id')->get()];
        $namespaces = app(CityAliasNamespace::class);
        $this->assertSame('JO', $namespaces->of('JO'));
        $this->assertSame('JO', $namespaces->forCity($first));

        $alias = static fn (string $namespace, AddressCity $city, string $text): AddressCityAlias => AddressCityAlias::create(['country_code' => $namespace, 'city_id' => $city->id, 'alias' => $text, 'normalized_alias' => AddressText::key($text), 'source' => 'admin']);
        $alias('', $saudi, 'Shared');
        $alias('JO', $first, 'Shared');
        $alias('', $second, 'Written Before');

        $find = static fn (string $namespace, string $text): ?int => $namespaces->narrow(AddressCityAlias::query(), $namespace)->where('normalized_alias', AddressText::key($text))->value('city_id');
        $this->assertSame([$saudi->id, $first->id], [$find('', 'Shared'), $find('JO', 'Shared')]);
        $this->assertSame($second->id, $find('JO', 'Written Before'));
        $this->assertSame($second->id, $find('', 'Written Before'), 'Nothing that answered before is taken away.');
    }

    /** @return array<string, mixed> */
    private function import(?array $regions = null, ?array $cities = null): array
    {
        $file = fn (?array $body): ?string => $body === null ? null : $this->temporaryFile(extension: 'json', contents: json_encode($body));

        return app(AddressImporter::class)->import($file($regions), $file($cities), apply: true);
    }

    /** @return array<string, mixed> */
    private function regions(string $country, string $source, string $code): array
    {
        return ['_meta' => ['source' => $source, 'country' => $country], 'regions' => [['ref' => '1', 'code' => $code, 'name_ar' => 'منطقة', 'name_en' => "Region {$code}", 'sort' => 1]]];
    }

    /**
     * @param array<string, string> $meta
     * @return array<string, mixed>
     */
    private function cities(array $meta, int $many): array
    {
        return ['_meta' => $meta, 'cities' => array_map(static fn (int $number): array => ['ref' => (string) $number, 'region' => '1', 'ar' => "بردون {$number}", 'en' => "Bardun {$number}"], range(1, $many))];
    }
}

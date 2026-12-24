<?php

namespace Tests\Support;

use App\Services\Address\AddressSchema;
use App\Services\Address\AddressImporter;
use Illuminate\Support\Facades\DB;

/**
 * The five markets besides Saudi Arabia as a deployment would hold them: their shipped lists imported by the shipped importer, the unified address on and
 * their places checked. Each market comes with an address of its own and with the things that are wrong in it.
 */
trait ImportsThePlacesOfFiveMarkets
{
    /** @return array<string, array{string, string, string, string, string}> ISO code, the country as the forms write it, a mobile of its own, a postal code of its own, one it refuses */
    public static function fiveMarkets(): array
    {
        return [
            'the Emirates' => ['AE', 'United Arab Emirates', '+971501234567', '', '12345'],
            'Kuwait' => ['KW', 'Kuwait', '+96551234567', '13001', '1300'],
            'Qatar' => ['QA', 'Qatar', '+97433123456', '', '12345'],
            'Bahrain' => ['BH', 'Bahrain', '+97336001234', '317', '99999'],
            'Oman' => ['OM', 'Oman', '+96892123456', '113', '11'],
        ];
    }

    protected function importThePlacesOf(string ...$markets): void
    {
        foreach ($markets as $market) {
            $file = fn (string $kind): string => database_path('data/address/gcc/' . strtolower($market) . '-' . $kind . '.json');
            app(AddressImporter::class)->import($file('regions'), $file('cities'), apply: true);
        }
    }

    protected function checkThePlacesOfEveryMarket(): void
    {
        AddressSchema::setMode(AddressSchema::MODE_STRICT);
        config(['address.other_markets_places' => true, 'gcc.storefronts.postal_code.enforced' => true]);
    }

    /** @return array{region_id: int, city_id: int, city: string} a city of the market and the region it is in */
    protected function aPlaceOf(string $market): array
    {
        $city = DB::table('address_cities')->join('address_regions', 'address_regions.id', '=', 'address_cities.region_id')
            ->where('address_regions.country_code', $market)->orderBy('address_cities.id')
            ->first(['address_cities.id as city_id', 'address_cities.region_id', 'address_cities.name_ar as city']);

        return ['region_id' => (int) $city->region_id, 'city_id' => (int) $city->city_id, 'city' => $city->city];
    }
}

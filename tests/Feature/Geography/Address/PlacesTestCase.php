<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\BusinessSetting;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\AddressTestCase;

/** The lists of a few countries, with invented places where a real one would say nothing more, and the switches of the part "Address". */
abstract class PlacesTestCase extends AddressTestCase
{
    /** @var array<string, int> */
    protected array $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->saudi = $this->seedAddressCatalog();
        AddressSchema::setMode(AddressSchema::MODE_SOFT);
    }

    protected function switchOn(AddressAbility ...$abilities): void
    {
        foreach ($abilities as $ability) {
            BusinessSetting::query()->updateOrCreate(['type' => $ability->value], ['value' => '1']);
        }
        clearWebConfigCacheKeys();
    }

    protected function createTheListOfMissingPlaces(): void
    {
        if (!Schema::hasTable('address_place_proposals')) {
            (require database_path('migrations/2027_09_03_100000_create_the_places_customers_miss.php'))->up();
        }
    }

    protected function region(string $country, string $code, string $arabic, string $english, bool $active = true): int
    {
        return DB::table('address_regions')->insertGetId([
            'country_code' => $country, 'code' => $code, 'name_ar' => $arabic, 'name_en' => $english,
            'normalized_ar' => AddressText::key($arabic), 'normalized_en' => AddressText::key($english),
            'sort_order' => 1, 'is_active' => $active, 'source' => 'test', 'source_ref' => $code, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function city(int $region, string $arabic, string $english, bool $active = true, int $rank = 0): int
    {
        return DB::table('address_cities')->insertGetId([
            'region_id' => $region, 'name_ar' => $arabic, 'name_en' => $english,
            'normalized_ar' => AddressText::key($arabic), 'normalized_en' => AddressText::key($english),
            'sort_order' => $rank, 'is_active' => $active, 'source' => 'test', 'source_ref' => $region . '-' . $english, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\BusinessSetting;
use App\Models\Warehouse;
use App\Services\Address\AddressSchema;
use App\Services\Geography\Address\PlaceOfAWarehouse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\AdminAddressTestCase;
use Tests\Support\BuildsPlatformProcurementSchema;

/** A warehouse is written down with the place it stands in where the form by levels is on, and as it always was where it is not. */
final class AWarehouseStandsInAPlaceTest extends AdminAddressTestCase
{
    use BuildsPlatformProcurementSchema;

    private const MIGRATION = 'migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildPlatformProcurementSchema();
        AddressSchema::setMode(AddressSchema::MODE_SOFT);
        $this->signInWithTheCatalog();
    }

    private function switchOn(): void
    {
        (require database_path(self::MIGRATION))->up();
        BusinessSetting::query()->updateOrCreate(['type' => AddressAbility::PlacesForm->value], ['value' => '1']);
        clearWebConfigCacheKeys();
    }

    /** @param array<string, mixed> $place */
    private function add(array $place = []): TestResponse
    {
        return $this->post(route('admin.marketplace.warehouses.store'), ['name' => 'Sample House', 'address' => 'Sample Street 4', ...$place]);
    }

    private function inTheCity(): array
    {
        return ['country' => 'Saudi Arabia', 'region_id' => $this->ids['region_RUH'], 'city_id' => $this->ids['riyadh']];
    }

    public function test_switched_off_the_page_asks_for_no_place_and_keeps_none(): void
    {
        $this->get(route('admin.marketplace.warehouses.index'))->assertOk()->assertDontSee('data-ua-levels', false)->assertDontSee('warehouse-country', false);
        $this->add($this->inTheCity())->assertSessionHasNoErrors();

        $this->assertSame('Sample Street 4', Warehouse::query()->sole()->address);
        $this->assertFalse(Schema::hasColumn('warehouses', 'city_id'));
        $this->assertSame([], app(PlaceOfAWarehouse::class)->read($this->inTheCity()));
    }

    public function test_the_place_is_kept_by_its_numbers_and_told_on_the_page(): void
    {
        $this->switchOn();
        $this->add($this->inTheCity())->assertSessionHasNoErrors();

        $warehouse = Warehouse::query()->sole();
        $this->assertSame(['SA', $this->ids['region_RUH'], $this->ids['riyadh']], [$warehouse->country_code, $warehouse->region_id, $warehouse->city_id]);
        $this->get(route('admin.marketplace.warehouses.index'))->assertOk()->assertSee('data-ua-place-only', false)->assertSee($warehouse->standsIn->name_en);
    }

    public function test_a_place_of_another_country_or_of_another_region_is_refused_and_nothing_is_written(): void
    {
        $this->switchOn();

        $this->add(['country' => 'Kuwait'] + $this->inTheCity())->assertSessionHasErrors('city_id');
        $this->add(['city_id' => $this->ids['khobar']] + $this->inTheCity())->assertSessionHasErrors('city_id');
        $this->add(['country' => 'Nowhere'])->assertSessionHasErrors('country');
        $this->assertSame(0, Warehouse::query()->count());
    }

    public function test_a_warehouse_without_a_place_is_still_a_warehouse(): void
    {
        $this->switchOn();
        $this->add(['country' => '', 'region_id' => '', 'city_id' => ''])->assertSessionHasNoErrors();

        $this->assertNull(Warehouse::query()->sole()->country_code);
    }

    public function test_the_columns_are_added_once_and_taken_back(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasColumns('warehouses', ['country_code', 'region_id', 'city_id']));
        $migration->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('warehouses', 'region_id'));
    }
}

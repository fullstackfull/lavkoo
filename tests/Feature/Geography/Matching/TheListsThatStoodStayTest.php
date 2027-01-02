<?php

namespace Tests\Feature\Geography\Matching;

use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\ProviderCityListStore;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** The migration adds and takes back, twice as well as once, and two readings of one list never run beside each other. */
class TheListsThatStoodStayTest extends CarrierPlacesTestCase
{
    public function test_it_goes_up_and_down_and_up_again_and_what_stood_is_as_it_was(): void
    {
        ProviderCityMapping::query()->create(['provider' => 'torod_point', 'country_code' => 'SA', 'address_city_id' => $this->ids['jeddah'], 'external_city_id' => '41126', 'status' => 'approved', 'method' => 'manual', 'approved_slot' => 1]);
        $migration = $this->migration();
        $migration->up();
        $migration->down();
        $before = [$this->rowsOf('provider_cities'), $this->rowsOf('provider_city_mappings')];
        $this->assertFalse(Schema::hasTable('carrier_place_scopes'));
        $this->assertFalse(Schema::hasColumn('provider_cities', 'scope_id'));

        app()->forgetInstance(CarrierPlacesSwitch::class);
        $this->assertFalse(app(CarrierPlacesSwitch::class)->isOn(), 'switched on and not migrated is off');

        $migration->up();
        $after = [$this->rowsOf('provider_cities'), $this->rowsOf('provider_city_mappings')];
        foreach ($before as $table => $rows) {
            foreach ($rows as $number => $row) {
                $this->assertSame($row, array_intersect_key($after[$table][$number], $row));
            }
        }
        $this->assertSame([0], ProviderCity::query()->distinct()->pluck('scope_id')->map(intval(...))->all());
    }

    public function test_it_is_not_taken_back_while_rows_belong_to_a_scope(): void
    {
        $this->carrier->places = ['city' => [ScriptedCarrier::city('1', 'الرياض', 'Riyadh')]];
        $this->read($this->scope());

        $this->expectException(RuntimeException::class);
        $this->migration()->down();
    }

    public function test_a_reading_that_finds_another_one_at_work_leaves_it_alone(): void
    {
        $scope = $this->scope();
        $this->carrier->places = ['city' => [ScriptedCarrier::city('1', 'الرياض', 'Riyadh')]];
        $another = app(ProviderCityListStore::class)->lock(provider: $scope->listKey(), list: $scope->listCountry(), seconds: 60);
        $this->assertTrue($another->get());

        $this->assertNull($this->read($scope));
        $this->assertSame(0, $this->carrier->asked);
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_09_02_100000_keep_what_a_carrier_lists.php');
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }
}

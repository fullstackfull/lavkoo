<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\DeliveryShare;
use App\Enums\Fulfillment\WarehouseChoice;
use App\Models\Warehouse;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Decision\Prices\DeliveryOfSeveralParcels;
use App\Services\Fulfillment\Decision\Warehouses\ChoiceOfAWarehouse;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** One market at a time, and the order of the warehouses is the order of their numbers. */
class TheOwnerChoosesWhichWarehouseSendsTest extends WhoShipsTestCase
{
    private int $riyadh;

    private int $jeddah;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('warehouses')) {
            (require database_path('installation-tables/2026_08_09_700007_create_warehouses_table.php'))->up();
        }
        app(TablesOfTheShop::class)->forget();
        $this->riyadh = Warehouse::create(['name' => 'Riyadh north', 'code' => 'R1', 'status' => Warehouse::STATUS_ACTIVE])->id;
        $this->jeddah = Warehouse::create(['name' => 'Jeddah port', 'code' => 'J1', 'status' => Warehouse::STATUS_ACTIVE])->id;
    }

    public function test_the_numbers_are_the_order_and_only_this_market_changes(): void
    {
        $this->get($this->page())->assertOk()->assertSee('Riyadh north')->assertSee(translate('warehouse_choice_not_decided'));

        $this->choose(['choice' => 'in_order', 'rank' => [$this->riyadh => 2, $this->jeddah => 1]])->assertRedirect();

        $this->assertSame(['choice' => WarehouseChoice::InTheOwnersOrder, 'order' => [$this->jeddah, $this->riyadh]], app(ChoiceOfAWarehouse::class)->of('SA'));
        $this->assertSame(WarehouseChoice::NotDecided, app(ChoiceOfAWarehouse::class)->of('EG')['choice']);
        $this->get($this->page())->assertOk()->assertSee('name="rank[' . $this->riyadh . ']" value="2"', false);
    }

    public function test_an_order_without_a_number_and_a_number_twice_change_nothing(): void
    {
        $this->choose(['choice' => 'in_order', 'rank' => [$this->riyadh => '', $this->jeddah => '']])->assertRedirect();
        $this->choose(['choice' => 'in_order', 'rank' => [$this->riyadh => 1, $this->jeddah => 1]])->assertSessionHasErrors();
        $this->choose(['choice' => 'anything'])->assertSessionHasErrors('choice');

        $this->assertSame(WarehouseChoice::NotDecided, app(ChoiceOfAWarehouse::class)->of('SA')['choice']);
        $this->get(str_replace('market=SA', 'market=XX', $this->page()))->assertNotFound();
    }

    public function test_how_one_delivery_price_is_shared_is_chosen_for_this_market_alone(): void
    {
        $this->post(route('admin.fulfillment-providers.who-ships.warehouses.share', 'SA'), ['share' => 'by_weight'])->assertRedirect();
        $this->assertMatchesRegularExpression('/value="by_weight"\s+checked/', $this->get($this->page())->assertOk()->getContent());
        $this->post(route('admin.fulfillment-providers.who-ships.warehouses.share', 'SA'), ['share' => 'anything'])->assertSessionHasErrors('share');

        $this->assertSame([DeliveryShare::ByWeight, DeliveryShare::NotDecided], [app(DeliveryOfSeveralParcels::class)->of('SA'), app(DeliveryOfSeveralParcels::class)->of('EG')]);
    }

    public function test_who_may_not_put_rules_into_force_only_reads_it(): void
    {
        $this->asAnEmployeeWith('3rd_party_setup', LogisticsRight::Accounts->value);

        $this->get($this->page())->assertOk()->assertDontSee('type="submit">' . translate('save'), false);
        $this->choose(['choice' => 'nearest']);
        $this->assertSame(WarehouseChoice::NotDecided, app(ChoiceOfAWarehouse::class)->of('SA')['choice']);
    }

    /** @param array<string, mixed> $said */
    private function choose(array $said): TestResponse
    {
        return $this->post(route('admin.fulfillment-providers.who-ships.warehouses.choose', 'SA'), $said);
    }

    private function page(): string
    {
        return route('admin.fulfillment-providers.who-ships.warehouses', ['market' => 'SA']);
    }
}

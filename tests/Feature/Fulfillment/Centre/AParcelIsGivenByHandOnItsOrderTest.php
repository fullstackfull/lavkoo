<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\WarehouseChoice;
use App\Models\BusinessSetting;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Decision\Warehouses\ChoiceOfAWarehouse;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\SimulatedConnector;

/** The owner gives one parcel of an order to a company; what its contract does not cover stays refused. The customer reads the company's name only where the rule says so. */
class AParcelIsGivenByHandOnItsOrderTest extends WhoShipsTestCase
{
    use AsksWhoShips;

    private AccountOfACompany $first;

    private AccountOfACompany $second;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        config(['address_coverage.carriers.bosta.needs' => 'country', 'address_coverage.carriers.mylerz.needs' => 'country']);
        SimulatedConnector::as('bosta', country: 'SA');
        SimulatedConnector::as('mylerz', country: 'SA');
        $this->first = $this->carrierAccount('bosta', 'First account', branch: 'SA');
        $this->second = $this->carrierAccount('mylerz', 'Second account', branch: 'SA');
        $this->opensRoad($this->first, 'SA', 'SA');
        $this->opensRoad($this->second, 'SA', 'SA');
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'W1', 'country_code' => 'SA', 'is_default' => 1]);
        DB::table('warehouse_stock')->insert(['warehouse_id' => 1, 'product_id' => 1, 'quantity' => 9]);
        $this->makeProduct(1);
        $this->makeOrder(100);
        $this->addLine(100, 1);
        $this->rulesAreOn();
        $this->rules([$this->gives('Inside the country', [$this->first])]);
        app(WhoShipsAnOrder::class)->ask(100);
    }

    public function test_the_page_says_who_ships_by_which_rule_and_takes_a_choice_by_hand(): void
    {
        $this->get($this->page())->assertOk()->assertSee('First account')->assertSee('Inside the country');

        $this->choose($this->second->key() . '|');
        $this->assertSame('mylerz', $this->kept()->provider);
        $this->get($this->page())->assertSee('Second account')->assertSee(strtr(translate('chosen_by_hand_by'), [':name' => auth('admin')->user()->name]));

        $this->choose('');
        $this->assertSame(['bosta', null], [$this->kept()->provider, $this->kept()->chosen_by]);
    }

    public function test_the_page_says_why_one_of_several_warehouses_sends_it(): void
    {
        DB::table('warehouses')->insert(['id' => 2, 'name' => 'W2', 'country_code' => 'SA', 'is_default' => 0]);
        DB::table('warehouse_stock')->insert(['warehouse_id' => 2, 'product_id' => 1, 'quantity' => 9]);
        app(ChoiceOfAWarehouse::class)->write(market: 'SA', choice: WarehouseChoice::InTheOwnersOrder, order: [2, 1]);
        $this->makeOrder(101);
        $this->addLine(101, 1);
        app(WhoShipsAnOrder::class)->ask(101);

        $this->get(route('admin.fulfillment-providers.who-ships.orders', 101))->assertOk()
            ->assertSee(strtr(translate('this_warehouse_is_the_first_of_your_order_that_holds_it'), [':warehouse' => 'W2']));
    }

    public function test_a_closed_road_is_not_opened_by_hand(): void
    {
        app(WhatAnAccountMayDo::class)->chooseRoad($this->second, 'SA', 'SA', isOpen: false);

        $this->choose($this->second->key() . '|');

        $this->assertSame('bosta', $this->kept()->provider);
    }

    public function test_a_booked_parcel_stays_and_offers_no_choice(): void
    {
        app(KeptDecisions::class)->noteBooked($this->kept());

        $this->choose($this->second->key() . '|');

        $this->assertSame('bosta', $this->kept()->provider);
        $this->get($this->page())->assertSee(translate('it_is_booked_and_stays_with_its_company'))->assertDontSee('name="company"', false);
    }

    public function test_who_may_not_book_only_looks(): void
    {
        BusinessSetting::query()->updateOrInsert(['type' => LogisticsRights::SETTING], ['value' => 1]);
        $this->asAnEmployeeWith('business_settings', 'logistics_accounts');

        $this->get($this->page())->assertOk()->assertDontSee('name="company"', false);
        $this->choose($this->second->key() . '|');

        $this->assertSame('bosta', $this->kept()->provider);
    }

    public function test_the_customer_reads_the_company_only_where_the_rule_shows_it_and_never_the_account(): void
    {
        $shipment = ProviderFulfillment::query()->create([
            'order_id' => 100, 'provider' => 'bosta', 'reference' => 'LK-1', 'idempotency_key' => 'one', 'status' => FulfillmentStatus::Submitted, 'currency' => 'SAR',
        ]);
        $this->kept()->forceFill(['provider_fulfillment_id' => $shipment->id])->save();
        $this->assertArrayNotHasKey('sent_by', $this->forTheCustomer());

        $decision = $this->kept()->decision;
        $decision['chosen']['shown'] = true;
        $this->kept()->forceFill(['decision' => $decision])->save();

        $this->assertSame('Bosta', $this->forTheCustomer()['sent_by']);
        $this->assertStringNotContainsString('First account', json_encode($this->forTheCustomer()));
    }

    /** @return array<string, mixed> */
    private function forTheCustomer(): array
    {
        return app(CustomerFulfillmentPresenter::class)->forOrder(100)['shipments'][0];
    }

    private function kept(): WhoShipsDecision
    {
        return WhoShipsDecision::query()->sole();
    }

    private function choose(string $company): void
    {
        $this->post(route('admin.fulfillment-providers.who-ships.orders.choose', 100), ['parcel' => $this->kept()->parcel, 'company' => $company]);
    }

    private function page(): string
    {
        return route('admin.fulfillment-providers.who-ships.orders', 100);
    }
}

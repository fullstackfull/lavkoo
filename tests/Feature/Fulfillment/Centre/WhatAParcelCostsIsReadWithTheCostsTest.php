<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\WayToShareStorage;
use App\Models\CarrierAccount;
use App\Models\CarrierDesk;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStockDay;
use App\Models\OperationalCostContract;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Models\WhoShipsPrice;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\OperationalCosts\ContractService;
use App\Services\Settings\TablesOfTheShop;
use Tests\Support\Fulfillment\AsksWhoShips;

/** What the customer pays, what the contract says and what was billed stand beside each other, and only for whoever may open the costs of the shop. */
class WhatAParcelCostsIsReadWithTheCostsTest extends WhoShipsTestCase
{
    use AsksWhoShips;

    private AccountOfACompany $cairo;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_07_100000_create_operational_cost_tables', '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries', '2027_09_10_140000_keep_what_a_decided_parcel_costs'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        app(TablesOfTheShop::class)->forget();
        config(['operational_costs.enabled' => true]);
        $this->cairo = $this->carrierAccount('bosta', 'Cairo');
    }

    public function test_the_page_of_an_account_names_the_contract_its_parcels_are_priced_by(): void
    {
        $this->get($this->at($this->cairo, 'account'))->assertOk()->assertSee(translate('no_contract_with_this_company_is_written'))->assertSee('provider_code=bosta.' . $this->cairo->id, false);

        $ofTheCompany = $this->contract('bosta');
        $this->get($this->at($this->cairo, 'account'))->assertSee(translate('these_prices_are_of_the_whole_company'))->assertSee(route('admin.operational-costs.contracts.show', $ofTheCompany->id), false);

        $itsOwn = $this->contract('bosta.' . $this->cairo->id);
        $this->get($this->at($this->cairo, 'account'))->assertSee(route('admin.operational-costs.contracts.show', $itsOwn->id), false)
            ->assertDontSee(translate('these_prices_are_of_the_whole_company'))->assertDontSee(translate('write_prices_for_this_account'));
    }

    public function test_three_prices_of_a_parcel_are_read_and_what_is_not_known_is_no_zero(): void
    {
        $this->parcel(tariff: new KeptPrice(amount: '48.50', currency: 'EGP', days: 2, parts: ['cost_component_shipping' => '45.00', 'cost_component_cod_collection' => '3.50'], chargedGrams: 1500));

        $this->get($this->orderPage())->assertOk()
            ->assertSee(amountWithCode(amount: '60', currencyCode: 'EGP'))->assertSee(amountWithCode(amount: '48.50', currencyCode: 'EGP'))->assertSee(translate('nothing_was_billed_yet'))
            ->assertSee(translate('tax_beside_the_price'))->assertSee(translate('not_written_down'))->assertSee('1.5 ' . translate('kilogram_short'));
    }

    public function test_who_may_not_open_the_costs_reads_none_of_them_here(): void
    {
        $this->parcel(tariff: new KeptPrice(amount: '48.50', currency: 'EGP'));
        $this->contract('bosta');
        $this->asAnEmployeeWith('3rd_party_setup', LogisticsRight::Accounts->value, LogisticsRight::Book->value);

        $this->get($this->orderPage())->assertOk()->assertDontSee('48.50')->assertDontSee(translate('what_the_contract_says_it_costs'));
        $this->get($this->at($this->cairo, 'account'))->assertOk()->assertDontSee(translate('prices_of_the_account'));
        $this->get(route('admin.fulfillment-providers.who-ships.report'))->assertDontSee(translate('cost_of_an_order'));
    }

    public function test_the_storage_of_an_account_says_who_bears_it_or_why_nobody_does(): void
    {
        $this->theStorageTables();
        $account = (string) $this->cairo->id;
        $this->get($this->at($this->cairo, 'account'))->assertOk()->assertSee(translate('no_storage_was_billed_this_month_or_the_last'));

        CarrierMoneyLine::create(['provider' => 'bosta', 'account_key' => $account, 'told_by' => CarrierMoneyLine::STATEMENT, 'external_key' => 'RENT', 'kind' => CarrierMoneyLine::CHARGE,
            'component' => 'storage_monthly', 'amount' => '300', 'currency' => 'EGP', 'happened_at' => now()]);
        $this->get($this->at($this->cairo, 'account'))->assertSee(amountWithCode(amount: '300', currencyCode: 'EGP'))->assertSee(translate('nobody_decided_yet_how_storage_is_shared'))
            ->assertSee(route('admin.fulfillment-providers.desk.places', ['bosta', $account]), false);

        CarrierDesk::query()->updateOrCreate(['provider' => 'bosta', 'account_key' => $account], ['storage_shared_by' => WayToShareStorage::DaysOfStock]);
        foreach (['SKU-A' => 20, 'SKU-B' => 10] as $sku => $units) {
            CarrierStockDay::create(['provider' => 'bosta', 'account_key' => $account, 'place_code' => 'N', 'sku' => $sku, 'day' => now()->toDateString(), 'units' => $units]);
        }
        $this->get($this->at($this->cairo, 'account'))->assertSee('SKU-A')->assertSee(amountWithCode(amount: '200', currencyCode: 'EGP'))->assertSee(amountWithCode(amount: '100', currencyCode: 'EGP'))
            ->assertDontSee(translate('it_is_shown_as_one_sum_because'));

        $this->asAnEmployeeWith('3rd_party_setup', LogisticsRight::Accounts->value);
        $this->get($this->at($this->cairo, 'account'))->assertOk()->assertDontSee(translate('storage_of_the_account'))->assertDontSee('SKU-A');
    }

    public function test_the_charge_of_a_new_company_is_read_with_the_costs_and_that_of_an_old_one_as_before(): void
    {
        (require database_path('migrations/2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php'))->up();
        FulfillmentSchema::flush();
        $new = $this->shipmentUnder('bosta', $this->cairo->id, charge: 71.25);
        $old = $this->shipmentUnder('m5azn', CarrierAccount::FIRST_NUMBER - 1, charge: 33.5);
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $new->id))->assertOk()->assertSee('71.25');

        $this->asAnEmployeeWith('3rd_party_setup', LogisticsRight::Accounts->value);
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $new->id))->assertOk()->assertDontSee('71.25')->assertDontSee(translate('provider_charge'));
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $old->id))->assertOk()->assertSee('33.50');
    }

    private function theStorageTables(): void
    {
        foreach (['2027_09_05', '2027_09_14'] as $day) {
            foreach (glob(database_path("migrations/{$day}_*.php")) as $migration) {
                (require $migration)->up();
            }
        }
        app(TablesOfTheShop::class)->forget();
    }

    private function shipmentUnder(string $provider, int $account, float $charge): ProviderFulfillment
    {
        return ProviderFulfillment::query()->forceCreate([
            'order_id' => 100, 'provider' => $provider, ShipmentAccounts::COLUMN => $account, 'reference' => 'MADE-' . $account, 'idempotency_key' => 'made-' . $account, 'status' => 'pending',
            'payment_mode' => 'prepaid', 'total_amount' => 100, 'provider_cost' => $charge, 'currency' => 'EGP',
        ]);
    }

    private function contract(string $code): OperationalCostContract
    {
        $contracts = app(ContractService::class);
        $contract = $contracts->createDraft(['provider_code' => $code, 'party_name' => $code, 'party_type' => 'carrier', 'currency' => 'EGP', 'effective_from' => now()->subMonth()->toDateString()], 1);
        $contracts->addRule($contract, ['service_type' => 'shipping', 'calc_method' => 'per_shipment', 'params' => ['amount' => '40'], 'conditions' => null], 1);

        return $contracts->activate($contract, 1, 'signed');
    }

    private function parcel(KeptPrice $tariff): void
    {
        $this->rulesAreOn();
        $decision = WhoShipsDecision::query()->forceCreate([
            'order_id' => 100, 'parcel' => 'w1', 'outcome' => 'nobody_may', 'decision' => WhoShips::fromArray(['outcome' => 'nobody_may'])->toArray(), 'goods' => ['lines' => []],
        ]);
        WhoShipsPrice::query()->create(['decision_id' => $decision->id, 'order_id' => 100, 'customer_pays' => '60', 'currency' => 'EGP', 'tariff' => $tariff->toArray()]);
    }

    private function orderPage(): string
    {
        return route('admin.fulfillment-providers.who-ships.orders', 100);
    }
}

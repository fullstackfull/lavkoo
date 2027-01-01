<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\OperationalCostContract;
use App\Models\WhoShipsDecision;
use App\Models\WhoShipsPrice;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Prices\ContractTariff;
use App\Services\Fulfillment\Decision\Prices\KeptPrices;
use App\Services\Fulfillment\Decision\Prices\PriceLookedUp;
use App\Services\Fulfillment\Decision\Trying\TryingTheRules;
use App\Services\Fulfillment\Decision\WhoMayCarry;
use App\Services\OperationalCosts\ContractService;
use App\Services\OperationalCosts\Exceptions\InvalidContractChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\CreatesOperationalCostData;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** What the customer pays, what the contract says and what was billed are three amounts, and one that is not known is never a zero. Every figure is made up. */
class ThreePricesAreKeptApartTest extends FulfillmentTestCase
{
    use AsksWhoShips;
    use CreatesOperationalCostData;
    use OpensCarrierAccounts;

    private AccountOfACompany $one;

    private AccountOfACompany $two;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->carrierAccountTables();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        (require database_path('migrations/2026_11_07_100000_create_address_master_tables.php'))->up();
        (require database_path('migrations/2026_11_07_100000_create_operational_cost_tables.php'))->up();
        (require database_path('migrations/2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php'))->up();
        (require database_path('migrations/2027_09_10_140000_keep_what_a_decided_parcel_costs.php'))->up();
        config(['address_coverage.carriers.bosta.needs' => 'country', 'address_coverage.carriers.mylerz.needs' => 'country']);
        SimulatedConnector::as('bosta');
        SimulatedConnector::as('mylerz');
        $this->one = $this->carrierAccount('bosta', 'First');
        $this->two = $this->carrierAccount('mylerz', 'Second');
        $this->opensRoad($this->one, 'EG', 'EG');
        $this->opensRoad($this->two, 'EG', 'EG');
        DB::table('address_cities')->insert(['id' => 11, 'region_id' => 1, 'name_ar' => 'بعيدة', 'name_en' => 'Far', 'normalized_ar' => 'بعيده', 'normalized_en' => 'far']);
    }

    public function test_the_greater_of_weight_and_size_is_rounded_up_and_priced_with_what_comes_on_top(): void
    {
        $this->contract('bosta', [
            ['shipping', 'by_weight', ['steps' => [['up_to_kg' => '1', 'amount' => '40']], 'extra_per_kg' => '10', 'extra_step_kg' => '1']],
            ['zone_surcharge', 'per_shipment', ['amount' => '7.1'], ['cities' => ['Far']]],
            ['packaging_material', 'per_shipment', ['amount' => '2']],
            ['cod_collection', 'percent', ['percent' => '2']],
        ], ['volume_divisor' => '5000', 'weight_step_kg' => '0.5', 'money_step' => '0.5', 'tax_percent' => '10', 'delivery_days' => '3']);

        // 20 x 20 x 15 cm are 1.2 kg by size: one and a half by the step, so one more kilogram begins.
        $price = $this->tariff(['lines' => [['size_millimetres' => [200, 200, 150]]], 'payment' => ['how' => 'at_the_door', 'cash' => '300', 'cash_currency' => 'EGP']])->price;

        $this->assertSame(1500, $price->chargedGrams);
        $this->assertSame([
            'cost_component_shipping' => '50.00', 'cost_component_zone_surcharge' => '7.10', 'cost_component_packaging_material' => '2.00', 'cost_component_cod_collection' => '6.00',
            'rounding_of_the_contract' => '0.40',
        ], $price->parts);
        $this->assertSame(['65.50', '6.55', 'EGP', 3], [$price->amount, $price->tax, $price->currency, $price->days]);
        $this->assertEquals($price, KeptPrice::fromArray(json_decode(json_encode($price->toArray()), true)));
    }

    public function test_what_is_not_known_leaves_the_price_unknown(): void
    {
        $this->assertSame(ContractTariff::NO_CONTRACT, $this->tariff()->why->key);

        $this->contract('bosta', [['shipping', 'by_weight', ['steps' => [['up_to_kg' => '1', 'amount' => '40']]]], ['cod_collection', 'per_shipment', ['amount' => '3']]], ['volume_divisor' => '5000']);
        $this->assertSame('a_price_of_the_contract_cannot_be_worked_out', $this->tariff()->why->key);
        $this->assertNotNull($this->tariff(['lines' => [['size_millimetres' => [100, 100, 100]]]])->price);
        $this->assertSame('a_price_of_the_contract_cannot_be_worked_out', $this->tariff(['lines' => [['size_millimetres' => [100, 100, 100], 'weight_grams' => 5000]]])->why->key);
        $this->assertSame('the_contract_has_no_price_for_this', $this->tariff(['job' => 'bring_back'])->why->key);

        $this->contract('mylerz', [['cod_collection', 'per_shipment', ['amount' => '3']]]);
        $this->assertSame('the_contract_has_no_price_for_this', app(ContractTariff::class)->ofCarrying($this->two, null, $this->parcel(), false)->why->key);
    }

    public function test_the_contract_of_an_account_goes_before_the_one_of_its_company(): void
    {
        $this->contract('bosta', [['shipping', 'per_shipment', ['amount' => '40']]]);
        $this->assertSame('40.00', $this->tariff()->price->amount);
        $this->contract('bosta.' . $this->one->id, [['shipping', 'per_shipment', ['amount' => '33']]]);
        $this->assertSame('33.00', $this->tariff()->price->amount);
        $another = $this->carrierAccount('bosta', 'Another');
        $this->assertSame('40.00', app(ContractTariff::class)->ofCarrying($another, null, $this->parcel(), false)->price->amount);
    }

    public function test_a_contract_that_ended_is_no_price_and_three_decimals_stay_three(): void
    {
        $contract = $this->contract('bosta', [['shipping', 'per_shipment', ['amount' => '1.2345']]], currency: 'OMR');
        config(['gcc.storefronts.countries.OM.currency' => 'OMR', 'gcc.storefronts.countries.OM.currency_decimals' => 3]);
        $contract->forceFill(['effective_to' => now()->addDay()])->save();

        $price = $this->tariff(['currency' => 'OMR'])->price;
        $this->assertSame('1.235', $price->amount);
        $this->assertSame(now()->addDay()->toDateString(), $price->until->toDateString());
        $contract->forceFill(['effective_to' => now()->subDay()])->save();
        $this->assertSame(ContractTariff::NO_CONTRACT, $this->tariff(['currency' => 'OMR'])->why->key);
    }

    public function test_the_cheapest_is_found_by_the_contracts_and_an_order_is_tried_with_them(): void
    {
        $this->contract('bosta', [['shipping', 'per_shipment', ['amount' => '40']]], ['tax_percent' => '0']);
        $this->rulesAreOn();
        $this->rules([$this->gives('Cheapest', [['account' => $this->one->key()], ['account' => $this->two->key()]], more: ['ranks' => 'cheapest'])]);
        $this->assertSame(['the_price_of_a_company_is_not_known'], $this->reasonKeys($this->whoShips()));

        $this->contract('mylerz', [['shipping', 'per_shipment', ['amount' => '39.99']]]);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->two));

        $tried = app(TryingTheRules::class)->tryOrder($this->parcel(['customer_pays' => '55']));
        $this->assertSame(['55', '39.99'], [$tried->customerPays, $tried->carrierCost->amount]);
        $this->assertSame(['the_contract_does_not_say_its_tax'], array_map(static fn ($reason): string => $reason->key, $tried->open));
        Http::assertNothingSent();
    }

    public function test_preparing_by_another_stands_beside_and_is_not_charged_twice(): void
    {
        $this->contract('bosta', [['shipping', 'per_shipment', ['amount' => '40']], ['packing', 'per_shipment', ['amount' => '5']]]);
        $this->contract('mylerz', [['picking', 'per_unit', ['amount' => '1.5']]]);
        $alone = new Candidate(account: $this->one, role: CarrierRole::DeliveryInside, service: null, booking: null);
        $apart = new Candidate(account: $this->one, role: CarrierRole::DeliveryInside, service: null, booking: null, preparedBy: $this->two);

        $this->assertSame('45.00', app(WhoMayCarry::class)->priceOf($alone, $this->parcel())->whole());
        $price = app(WhoMayCarry::class)->priceOf($apart, $this->parcel(['lines' => [['quantity' => 2]]]));
        $this->assertSame(['40.00', '3.00'], [$price->amount, $price->preparing->amount]);
        $this->assertEqualsWithDelta(43.0, (float) $price->whole(), 0.0001);
    }

    public function test_the_contract_of_the_day_is_kept_and_what_was_billed_stands_beside_it(): void
    {
        $this->contract('bosta', [['shipping', 'per_shipment', ['amount' => '40']]]);
        $decision = new WhoShipsDecision();
        $decision->forceFill(['order_id' => 100, 'parcel' => 'shop', 'outcome' => 'chosen', 'provider_fulfillment_id' => 9, 'decision' => [], 'goods' => []])->save();
        $chosen = new Candidate(account: $this->one, role: CarrierRole::DeliveryInside, service: null, booking: null);
        $book = app(KeptPrices::class);

        $book->keep($decision, $this->parcel(['customer_pays' => '55']), $chosen);
        $money = $book->ofOrder(100)['shop'];
        $this->assertSame(['55', '40.00', []], [$money->customerPays, $money->tariff->amount, $money->real]);
        $this->assertNull($money->billedOverTheContract());

        $this->recordCost(CostState::Estimated, '40', with: ['subjectId' => 9, 'currency' => 'EGP']);
        $this->assertSame([], $book->ofOrder(100)['shop']->real);
        $this->recordCost(CostState::Actual, '46.5', CostComponent::Shipping, with: ['subjectId' => 9, 'currency' => 'EGP']);
        $billed = $book->ofOrder(100)['shop'];
        $this->assertEqualsWithDelta(46.5, (float) $billed->real['EGP'], 0.0001);
        $this->assertSame(['55', '40.00'], [$billed->customerPays, $billed->tariff->amount]);

        $decision->forceFill(['booked_at' => now()])->save();
        $book->keep($decision, $this->parcel(['customer_pays' => '1']), null);
        $this->assertSame('55', $book->ofOrder(100)['shop']->customerPays);
        $decision->delete();
        $book->forgetThoseWithoutADecision(100);
        $this->assertSame(0, WhoShipsPrice::query()->count());
    }

    public function test_a_term_that_is_no_figure_above_zero_is_refused(): void
    {
        $this->expectException(InvalidContractChange::class);
        $this->contract('bosta', [['shipping', 'per_shipment', ['amount' => '40']]], ['volume_divisor' => '0']);
    }

    /** @param array<string, mixed> $said */
    private function tariff(array $said = []): PriceLookedUp
    {
        return app(ContractTariff::class)->ofCarrying($this->one, null, $this->parcel($said), isPreparedByAnother: false);
    }

    /** @param list<array{0: string, 1: string, 2: array<string, mixed>, 3?: array<string, mixed>}> $rules @param array<string, string> $settings */
    private function contract(string $code, array $rules, array $settings = [], string $currency = 'EGP'): OperationalCostContract
    {
        $book = app(ContractService::class);
        $contract = $book->createDraft(['party_type' => 'carrier', 'provider_code' => $code, 'party_name' => $code, 'currency' => $currency, 'effective_from' => now()->subMonth()->toDateString(), 'settings' => $settings], adminId: 1);
        foreach ($rules as $rule) {
            $book->addRule($contract, ['service_type' => $rule[0], 'calc_method' => $rule[1], 'params' => $rule[2], 'conditions' => $rule[3] ?? null], adminId: 1);
        }

        return $book->activate($contract, 1, 'made up for a test');
    }
}

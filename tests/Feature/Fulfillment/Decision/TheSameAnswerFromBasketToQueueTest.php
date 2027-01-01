<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\ProviderFulfillment;
use App\Models\ProviderProductMapping;
use App\Models\ShippingAddress;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsABasket;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Decision\Prices\KeptPrices;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Shipping\ShippingRefusal;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** One parcel is asked about in the basket, when its order is placed and before it is booked, and the three never answer differently on their own. */
class TheSameAnswerFromBasketToQueueTest extends FulfillmentTestCase
{
    use AsksWhoShips;
    use OpensCarrierAccounts;

    private SimulatedConnector $bosta;

    private AccountOfACompany $one;

    private AccountOfACompany $two;

    private AccountOfACompany $torodAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        $this->warehouseTables();
        config(['address_coverage.carriers.bosta.needs' => 'country', 'address_coverage.carriers.mylerz.needs' => 'country']);
        $this->bosta = SimulatedConnector::as('bosta', country: 'SA');
        SimulatedConnector::as('mylerz', country: 'SA');
        $this->one = $this->carrierAccount('bosta', 'First', branch: 'SA');
        $this->two = $this->carrierAccount('mylerz', 'Second', branch: 'SA');
        $this->opensRoad($this->one, 'SA', 'SA', cash: true);
        $this->opensRoad($this->two, 'SA', 'SA');
        $this->enableProvider(ProviderCode::TorodPoint);
        $this->torodAccount = new AccountOfACompany('torod_point', 0);
        $this->rulesAreOn();
    }

    public function test_switched_off_nothing_is_asked_kept_or_held(): void
    {
        $this->rules([$this->bans('Nobody', [], more: ['everybody' => true])]);
        $this->rulesAreOn(false);
        $this->makeProduct(1);
        $this->inBasket(1);
        getWebConfig(name: 'who_ships_status');
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame([], app(WhoShipsABasket::class)->ask(['g1'], $this->address()));
        $this->assertCount(0, app(WhoShipsAnOrder::class)->ask(100));
        $this->assertSame([], DB::getQueryLog());
        $this->assertFalse(ShippingEligibility::isAsked());

        $shipment = $this->shipmentOfTorod();
        $this->torod->submitQueue = [SubmissionResult::accepted('O1')];
        $this->assertSame(SubmissionResult::ACCEPTED, app(ProviderOrderDispatcher::class)->dispatch($shipment->id));
        $this->assertSame(0, WhoShipsDecision::query()->count());
    }

    public function test_switched_on_without_a_rule_the_old_company_goes_on(): void
    {
        $shipment = $this->shipmentOfTorod();
        $this->torod->submitQueue = [SubmissionResult::accepted('O1')];

        $this->assertSame(SubmissionResult::ACCEPTED, app(ProviderOrderDispatcher::class)->dispatch($shipment->id));
        $this->assertSame(WhoShipsOutcome::AsBefore, app(KeptDecisions::class)->ofShipment($shipment->id)->outcome);
    }

    public function test_what_the_customer_pays_and_what_it_costs_are_kept_with_the_order_and_not_in_its_decision(): void
    {
        (require database_path('migrations/2027_09_10_140000_keep_what_a_decided_parcel_costs.php'))->up();
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->makeOrder(100);
        $this->addLine(100, 1, 1, 35);
        DB::table('orders')->where('id', 100)->update(['shipping_cost' => 20]);
        $this->bosta->prices[$this->one->key()] = new KeptPrice(amount: '12.50', currency: 'SAR');
        $this->rules([$this->gives('All', [$this->one])]);

        $kept = app(WhoShipsAnOrder::class)->ask(100);
        $money = app(KeptPrices::class)->ofOrder(100)->first();
        $this->assertEquals([20, '12.50', []], [$money->customerPays, $money->tariff->amount, $money->real]);
        $this->assertStringNotContainsString('12.50', $kept->toJson());
    }

    public function test_a_basket_is_split_by_the_place_the_goods_lie_in_and_its_order_is_split_the_same(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->warehouse(2, holds: [2 => 9]);
        $this->makeProduct(1);
        $this->makeProduct(2);
        $this->inBasket(1);
        $this->inBasket(2);
        $this->rules([
            $this->gives('Warehouse 1', [$this->one], ['warehouse' => ['in' => [1]]]),
            $this->gives('Warehouse 2', [$this->two], ['warehouse' => ['in' => [2]]]),
        ]);

        $asked = app(WhoShipsABasket::class)->ask(['g1'], $this->address());
        $promised = [];
        foreach ($asked as ['parcel' => $parcel, 'answer' => $answer]) {
            $this->assertTrue($parcel->asked->isMixed);
            $promised[$parcel->key] = $answer->chosen->account->key();
        }
        $this->assertSame(['w1' => $this->one->key(), 'w2' => $this->two->key()], $promised);

        $this->makeOrder(100);
        $this->addLine(100, 1);
        $this->addLine(100, 2);
        $kept = app(WhoShipsAnOrder::class)->ask(100);

        $this->assertSame($promised, $kept->map(static fn (WhoShipsDecision $row): string => $row->provider . ':' . $row->account_id)->all());
        $this->assertSame([1], array_column($kept['w1']->goods['lines'], 'product'));
    }

    public function test_goods_that_several_warehouses_could_send_name_none(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->warehouse(2, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->inBasket(1);
        $this->rules([$this->gives('Warehouse 1', [$this->one], ['warehouse' => ['in' => [1]]])]);

        [['parcel' => $parcel, 'answer' => $answer]] = app(WhoShipsABasket::class)->ask(['g1'], $this->address());

        $this->assertNull($parcel->asked->warehouseId);
        $this->assertSame('SA', $parcel->asked->from);
        $this->assertSame(WhoShipsOutcome::Undecided, $answer->outcome);
    }

    public function test_the_country_of_the_warehouse_counts_and_not_the_market_of_the_product(): void
    {
        $this->warehouse(1, holds: [1 => 9], country: 'OM');
        $this->makeProduct(1);
        $this->inBasket(1);
        $this->rules([$this->gives('All', [$this->one])]);

        [['parcel' => $parcel, 'answer' => $answer]] = app(WhoShipsABasket::class)->ask(['g1'], $this->address());

        $this->assertSame('OM', $parcel->asked->from);
        $this->assertSame(WhoShipsOutcome::NobodyMay, $answer->outcome);
    }

    public function test_an_order_nobody_may_carry_is_refused_before_it_is_paid(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->inBasket(1);
        $this->rules([$this->gives('All', [$this->one])]);
        $this->assertNull(app(ShippingEligibility::class)->refusalBeforePayment(['g1'], $this->address()));

        $this->closes($this->one);

        $this->assertSame(ShippingRefusal::NOBODY_MAY_CARRY_IT, app(ShippingEligibility::class)->refusalBeforePayment(['g1'], $this->address()));
    }

    public function test_cash_is_asked_with_the_way_of_paying(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->inBasket(1);
        $this->tablesOfTheCheckout();
        $this->rules([$this->gives('Without cash', [$this->two])]);
        $eligibility = app(ShippingEligibility::class);

        $this->assertNull($eligibility->refusalBeforePayment(['g1'], $this->address(), method: 'ssl_commerz'));
        $this->assertNotNull($eligibility->refusalBeforePayment(['g1'], $this->address(), method: 'cash_on_delivery'));
    }

    public function test_a_service_is_shown_only_where_its_company_was_chosen(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->inBasket(1);
        $basket = app(WhoShipsABasket::class);
        $this->assertTrue($basket->mayOffer($this->torodAccount, ['g1'], $this->address()));

        $this->rules([$this->bans('Not Torod', ['torod_point'])]);
        $this->assertFalse($basket->mayOffer($this->torodAccount, ['g1'], $this->address()));

        $this->rules([$this->gives('All', [$this->one])]);
        $this->assertTrue($basket->mayOffer($this->one, ['g1'], $this->address()));
        $this->assertFalse($basket->mayOffer($this->two, ['g1'], $this->address()));
    }

    public function test_where_the_owner_chose_one_service_no_other_of_the_company_is_shown(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->inBasket(1);
        config(['address_coverage.carriers.flextock.needs' => 'country']);
        SimulatedConnector::as('flextock', country: 'SA', services: [new CarrierService('express', 'express'), new CarrierService('slow', 'slow')]);
        $three = $this->carrierAccount('flextock', 'Third', branch: 'SA');
        $this->opensRoad($three, 'SA', 'SA', service: 'express');
        $this->rules([$this->gives('Express', [['account' => $three->key(), 'service' => 'express']])]);
        $basket = app(WhoShipsABasket::class);

        $this->assertTrue($basket->mayOffer($three, ['g1'], $this->address(), service: 'express'));
        $this->assertFalse($basket->mayOffer($three, ['g1'], $this->address(), service: 'slow'));
        $this->assertFalse($basket->mayOffer($three, ['g1'], $this->address()));
    }

    public function test_leave_taken_back_after_the_order_makes_the_parcel_wait_and_given_back_lets_it_go(): void
    {
        $shipment = $this->shipmentOfTorod();
        app(WhoShipsAnOrder::class)->ask(100);
        $this->rules([$this->bans('Not now', ['torod_point'])]);

        $this->assertNotSame(SubmissionResult::ACCEPTED, app(ProviderOrderDispatcher::class)->dispatch($shipment->id));
        $held = $shipment->fresh();
        $this->assertSame(FulfillmentStatus::Held, $held->status);
        $this->assertSame(HoldReason::WHO_SHIPS, $held->hold_reason);
        $this->assertNull(app(KeptDecisions::class)->ofShipment($shipment->id)?->booked_at);
        $this->assertSame([], $this->torod->submitted ?? []);

        $this->rules([]);
        $this->torod->submitQueue = [SubmissionResult::accepted('O1')];
        $this->assertSame(SubmissionResult::ACCEPTED, app(ProviderOrderDispatcher::class)->dispatch($shipment->id));
    }

    public function test_a_shipment_of_another_company_than_the_chosen_one_waits(): void
    {
        $shipment = $this->shipmentOfTorod();
        $this->rules([$this->gives('All', [$this->one])]);

        app(ProviderOrderDispatcher::class)->dispatch($shipment->id);

        $this->assertSame(HoldReason::WHO_SHIPS, $shipment->fresh()->hold_reason);
    }

    public function test_a_later_rule_moves_what_is_not_booked_and_never_what_is(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->warehouse(2, holds: [2 => 9]);
        $this->makeProduct(1);
        $this->makeProduct(2);
        $this->makeOrder(100);
        $this->addLine(100, 1);
        $this->addLine(100, 2);
        $this->rules([$this->gives('All', [$this->one])]);
        $whoShips = app(WhoShipsAnOrder::class);
        app(KeptDecisions::class)->noteBooked($whoShips->ask(100)['w1']);

        $this->rules([$this->gives('All', [$this->two])]);
        $after = $whoShips->ask(100);

        $this->assertSame('bosta', $after['w1']->provider);
        $this->assertSame('mylerz', $after['w2']->provider);
        $this->assertNotSame($after['w1']->version, $after['w2']->version);
        $this->assertDatabaseCount('who_ships_versions', 2);
    }

    public function test_goods_that_moved_since_do_not_move_the_parcel(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->warehouse(2);
        $this->makeProduct(1);
        $this->makeOrder(100);
        $this->addLine(100, 1);
        $this->rules([$this->gives('Warehouse 1', [$this->one], ['warehouse' => ['in' => [1]]])]);
        app(WhoShipsAnOrder::class)->ask(100);

        DB::table('warehouse_stock')->update(['warehouse_id' => 2]);

        $this->assertSame(['w1'], app(WhoShipsAnOrder::class)->ask(100)->keys()->all());
    }

    public function test_a_choice_by_hand_stays_within_the_contract_and_survives_being_asked_again(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->makeOrder(100);
        $this->addLine(100, 1);
        $this->rules([$this->gives('All', [$this->one])]);
        $whoShips = app(WhoShipsAnOrder::class);
        $whoShips->ask(100);

        $whoShips->choose(100, 'w1', $this->two, service: null, by: 5, role: 2);
        $kept = $whoShips->ask(100)['w1'];
        $this->assertSame('mylerz', $kept->provider);
        $this->assertSame(5, $kept->chosen_by);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'shipping.parcel_given_by_hand')->count());

        $this->closes($this->two);
        $this->assertSame(WhoShipsOutcome::NobodyMay, $whoShips->ask(100)['w1']->outcome);
        $this->assertSame('bosta', $whoShips->leaveToTheRules(100, 'w1')->provider);

        try {
            $whoShips->choose(100, 'w1', $this->two, service: null, by: 5, role: 2);
            $this->fail('A road that is closed was given by hand.');
        } catch (NotAllowed $refused) {
            $this->assertSame('bosta', WhoShipsDecision::query()->sole()->provider);
        }
    }

    public function test_a_booked_parcel_is_not_given_to_another_by_hand(): void
    {
        $this->warehouse(1, holds: [1 => 9]);
        $this->makeProduct(1);
        $this->makeOrder(100);
        $this->addLine(100, 1);
        $this->rules([$this->gives('All', [$this->one])]);
        $whoShips = app(WhoShipsAnOrder::class);
        app(KeptDecisions::class)->noteBooked($whoShips->ask(100)['w1']);

        $this->expectException(NotAllowed::class);
        $whoShips->choose(100, 'w1', $this->two, service: null, by: 5, role: 2);
    }

    public function test_the_number_of_questions_does_not_grow_with_the_basket(): void
    {
        $this->warehouse(1, holds: array_fill_keys(range(1, 12), 9));
        $this->rules([$this->gives('All', [$this->one])]);
        $counted = [];
        foreach ([[1], range(2, 12)] as $products) {
            foreach ($products as $product) {
                $this->makeProduct($product);
                $this->inBasket($product);
            }
            app(WhoShipsABasket::class)->ask(['g1'], $this->address());
            DB::enableQueryLog();
            DB::flushQueryLog();
            app(WhoShipsABasket::class)->ask(['g1'], $this->address());
            $counted[] = count(DB::getQueryLog());
        }

        $this->assertSame($counted[0], $counted[1]);
    }

    public function test_goods_of_a_further_account_lie_with_that_account_in_basket_and_order(): void
    {
        foreach (['2027_02_22_100100_keep_each_accounts_lists_apart', '2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $further = $this->carrierAccount('m5azn', 'Oman', branch: 'OM');
        $this->makeProduct(1, ProviderCode::M5azn);
        $this->inBasket(1);
        $mapping = ProviderProductMapping::create(['provider' => 'm5azn', 'product_id' => 1, 'variant_key' => '', 'external_id' => '77', 'external_sku' => 'X', 'status' => MappingStatus::Approved]);
        DB::table('provider_product_mappings')->where('id', $mapping->id)->update([RowsOfAnAccount::ACCOUNT => $further->id]);

        [['parcel' => $parcel, 'answer' => $answer]] = app(WhoShipsABasket::class)->ask(['g1'], $this->address());

        $this->assertSame($further->key(), $parcel->key);
        $this->assertTrue($parcel->asked->suppliedByHolder);
        // A new account is given nothing until a rule says so.
        $this->assertSame(WhoShipsOutcome::NobodyMay, $answer->outcome);
    }

    public function test_a_sale_at_the_till_has_no_parcel(): void
    {
        $this->makeProduct(1);
        $this->makeOrder(100, ['order_type' => 'POS']);
        $this->addLine(100, 1);

        $this->assertCount(0, app(WhoShipsAnOrder::class)->ask(100));
    }

    private function closes(AccountOfACompany $account): void
    {
        app(WhatAnAccountMayDo::class)->chooseRoad($account, 'SA', 'SA', isOpen: false);
    }

    private function shipmentOfTorod(): ProviderFulfillment
    {
        $this->makeOrder(100);
        $this->addLine(100, 7, 2, 35, ProviderCode::TorodPoint);
        if (DB::table('products')->where('id', 7)->doesntExist()) {
            $this->makeProduct(7, ProviderCode::TorodPoint);
        }
        app(FulfillmentRouter::class)->route(100);

        return $this->fulfillmentFor(100, ProviderCode::TorodPoint);
    }

    private function address(): ShippingAddress
    {
        return (new ShippingAddress())->forceFill(['country' => 'SA', 'city' => 'الرياض', 'zip' => '12211']);
    }

    private function inBasket(int $product, string $group = 'g1', int $quantity = 1): void
    {
        DB::table('carts')->insert(['cart_group_id' => $group, 'product_id' => $product, 'quantity' => $quantity, 'price' => 50, 'discount' => 0, 'seller_id' => 1, 'seller_is' => 'admin', 'customer_id' => 1, 'is_checked' => 1]);
    }

    /** @param array<int, int> $holds quantity by product */
    private function warehouse(int $id, array $holds = [], string $country = 'SA'): void
    {
        DB::table('warehouses')->insert(['id' => $id, 'name' => 'W' . $id, 'country_code' => $country, 'is_default' => $id === 1]);
        foreach ($holds as $product => $quantity) {
            DB::table('warehouse_stock')->insert(['warehouse_id' => $id, 'product_id' => $product, 'quantity' => $quantity]);
        }
    }

    /** What the shop reads to tell what an order of this basket would ask for at the door. */
    private function tablesOfTheCheckout(): void
    {
        Cache::put('tax_system_type_vendor_with_vat', ['SystemTaxVat' => ['tax_ids' => [], 'additionalData' => [], 'tax_type' => 'order_wise', 'is_active' => 0], 'SystemTaxVatType' => 'order_wise', 'is_included' => 1, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect()]);
        foreach (['sellers' => ['status', 'deleted_at'], 'shipping_types' => ['seller_id', 'shipping_type'], 'cart_shippings' => ['cart_group_id', 'shipping_cost']] as $name => $columns) {
            Schema::create($name, static function (Blueprint $table) use ($columns): void {
                $table->id();
                array_map(static fn (string $column) => $table->string($column)->nullable(), $columns);
            });
        }
    }

    private function warehouseTables(): void
    {
        Schema::table('carts', static function (Blueprint $table): void {
            $table->text('variant')->nullable();
            $table->decimal('discount', 18, 12)->default(0);
            $table->decimal('tax', 18, 12)->nullable();
            $table->string('tax_model')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->default('admin');
            $table->decimal('shipping_cost', 18, 12)->nullable();
        });
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
    }
}

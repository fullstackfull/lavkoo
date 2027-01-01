<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Jobs\Fulfillment\RouteOrderFulfillment;
use App\Models\CarrierParcelUnit;
use App\Models\CarrierPlace;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Models\WhoShipsPrice;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\FulfillmentHooks;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\OwnGoods\ShipmentsOfTheDecisions;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Fulfillment\AsksWhoShips;

/** What the owner's rules decided for each parcel of an order becomes a shipment of it, once, and is booked with the company that was chosen. */
class ADecidedParcelGetsItsShipmentTest extends OwnGoodsTestCase
{
    use AsksWhoShips;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['migrations/2027_09_10_*', 'installation-tables/2026_08_09_700007_create_warehouses_table', 'installation-tables/2026_08_09_700008_create_warehouse_stock_table', 'migrations/2027_09_03_100100_*'] as $files) {
            foreach (glob(database_path("{$files}.php")) as $file) {
                (require $file)->up();
            }
        }
        foreach ([1, 2] as $id) {
            DB::table('warehouses')->insert(['id' => $id, 'name' => 'W' . $id, 'country_code' => 'SA', 'is_default' => $id === 1]);
            DB::table('warehouse_stock')->insert(['warehouse_id' => $id, 'product_id' => $id, 'quantity' => 9]);
        }
        $this->rulesAreOn();
    }

    public function test_an_order_of_two_warehouses_leaves_with_the_company_of_each(): void
    {
        [$swift, $hill] = [$this->runningAccount(self::SWIFT), $this->runningAccount(self::HILL)];
        $this->givesEachWarehouse($swift, $hill);
        CarrierPlace::create(['provider' => self::SWIFT, 'account_key' => $this->keyOf($swift), 'place_code' => 'RUH-1', 'name' => 'Riyadh', 'pattern' => PatternOfAPlace::OwnWarehouse, 'warehouse_id' => 1, 'is_active' => true]);
        $order = $this->orderOf([1 => [2, 80.0], 2 => [1, 20.0]]);
        $kept = app(WhoShipsAnOrder::class)->ask($order->id);

        $told = app(ShipmentsOfTheDecisions::class)->makeFor($order->id);

        $this->assertSame([], $told['waiting']);
        $this->assertCount(2, $told['made']);
        $shipments = $this->shipments();
        $this->assertSame([self::SWIFT, self::HILL], $shipments->pluck('provider')->all());
        $this->assertSame([[1, 2], [2, 1]], CarrierParcelUnit::orderBy('id')->get()->map(static fn (CarrierParcelUnit $unit): array => [(int) $unit->product_id, $unit->quantity])->all());
        $this->assertSame(['RUH-1', ''], $shipments->map(fn (ProviderFulfillment $shipment): string => (string) $this->decisionOf($shipment)->leaves_from)->all());
        $this->assertSame($shipments->pluck('id')->all(), WhoShipsDecision::orderBy('id')->pluck('provider_fulfillment_id')->all());
        $this->assertCount(2, $kept);

        $this->assertSame(['made' => [], 'waiting' => []], app(ShipmentsOfTheDecisions::class)->makeFor($order->id), 'each parcel has one shipment');
        $shipments->each(fn (ProviderFulfillment $shipment) => $this->release($shipment));
        $this->assertSame([FulfillmentStatus::Submitted, FulfillmentStatus::Submitted], $this->shipments()->pluck('status')->all());
        $this->assertSame([1, 1], [count($this->swift->asked), count($this->hill->asked)]);
        $this->assertSame(2, WhoShipsDecision::whereNotNull('booked_at')->count());
    }

    public function test_the_price_of_the_contract_goes_with_the_parcel_as_an_estimate(): void
    {
        $this->rules([$this->gives('All', [StandingOfAccounts::named($this->runningAccount(self::SWIFT))])]);
        $order = $this->orderOf([1 => [1, 50.0]]);
        app(WhoShipsAnOrder::class)->ask($order->id);
        $priced = new KeptPrice(amount: '18.250', currency: 'SAR', days: 2);
        WhoShipsPrice::query()->updateOrCreate(['decision_id' => WhoShipsDecision::sole()->id], ['order_id' => $order->id, 'tariff' => $priced->toArray()]);

        app(ShipmentsOfTheDecisions::class)->makeFor($order->id);

        $parcel = $this->decisionOf($this->shipments()->sole());
        $this->assertSame([18.25, 'SAR', true, now()->addDays(2)->toDateString()], [(float) $parcel->price, $parcel->price_currency, (bool) $parcel->price_is_estimate, $parcel->promised_on->toDateString()]);
    }

    public function test_an_order_that_is_not_ready_waits_and_the_sweep_makes_it_later(): void
    {
        $swift = $this->runningAccount(self::SWIFT);
        $this->rules([$this->gives('All', [StandingOfAccounts::named($swift)])]);
        $order = $this->orderOf([1 => [1, 50.0]], overrides: ['order_status' => 'pending']);
        app(WhoShipsAnOrder::class)->ask($order->id);

        $this->assertSame([translate('this_order_is_not_ready_to_be_sent')], array_values(app(ShipmentsOfTheDecisions::class)->makeFor($order->id)['waiting']));
        $this->assertSame(0, app(FulfillmentRecovery::class)->makeDecidedShipments());

        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'confirmed']);
        $this->assertSame(1, app(FulfillmentRecovery::class)->makeDecidedShipments());
        $this->assertSame(0, app(FulfillmentRecovery::class)->makeDecidedShipments());
    }

    public function test_a_parcel_given_to_another_company_is_made_again_only_once_the_first_is_cancelled(): void
    {
        [$swift, $hill] = [$this->runningAccount(self::SWIFT), $this->runningAccount(self::HILL)];
        $this->rules([$this->gives('All', [StandingOfAccounts::named($swift)])]);
        $order = $this->orderOf([1 => [1, 50.0]]);
        app(WhoShipsAnOrder::class)->ask($order->id);
        $make = static fn (): int => count(app(ShipmentsOfTheDecisions::class)->makeFor($order->id)['made']);
        $this->assertSame(1, $make());

        $this->rules([$this->gives('All', [StandingOfAccounts::named($hill)])]);
        app(WhoShipsAnOrder::class)->ask($order->id);
        $this->assertSame(0, $make(), 'the goods are still in the first one');

        $this->shipments()->first()->forceFill(['status' => FulfillmentStatus::Cancelled])->save();
        $this->assertSame(1, $make());
        $this->assertSame([self::SWIFT, self::HILL], $this->shipments()->pluck('provider')->all());

        $this->shipments()->last()->forceFill(['status' => FulfillmentStatus::Cancelled])->save();
        $this->assertSame(0, $make(), 'what a person cancelled is not made again by itself');
    }

    public function test_while_the_rules_are_off_nothing_is_read_or_made(): void
    {
        $this->rulesAreOn(false);
        getWebConfig(name: 'who_ships_status');
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame(['made' => [], 'waiting' => []], app(ShipmentsOfTheDecisions::class)->makeFor(100));
        $this->assertSame(0, app(FulfillmentRecovery::class)->makeDecidedShipments());
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_the_order_itself_asks_for_its_shipments_through_the_queue(): void
    {
        config(['fulfillment.queue.connection' => 'database']);
        Queue::fake();
        $this->rules([$this->gives('All', [StandingOfAccounts::named($this->runningAccount(self::SWIFT))])]);
        $order = $this->orderOf([1 => [1, 50.0]]);
        app(WhoShipsAnOrder::class)->ask($order->id);

        app(FulfillmentHooks::class)->ordersPlaced([$order->id]);

        Queue::assertPushed(RouteOrderFulfillment::class, 1);
    }

    private function givesEachWarehouse(ProviderConfig $ofTheFirst, ProviderConfig $ofTheSecond): void
    {
        $this->rules([
            $this->gives('Warehouse 1', [StandingOfAccounts::named($ofTheFirst)], ['warehouse' => ['in' => [1]]]),
            $this->gives('Warehouse 2', [StandingOfAccounts::named($ofTheSecond)], ['warehouse' => ['in' => [2]]]),
        ]);
    }

    private function keyOf(ProviderConfig $account): string
    {
        return CarrierDesks::keyOf($account);
    }

    /** @return Collection<int, ProviderFulfillment> */
    private function shipments(): Collection
    {
        return ProviderFulfillment::orderBy('id')->get()->toBase();
    }
}

<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Enums\OperationalCosts\CostComponent;
use App\Models\CarrierCashMovement;
use App\Models\CarrierGood;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierPlace;
use App\Models\OperationalCostEntry;
use App\Models\OtoAccount;
use App\Models\OtoNotification;
use App\Models\ProviderApiLog;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Depots\GoodsOfACarrier;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\PromisesAtAPlace;
use App\Services\Fulfillment\Depots\StockInPlaces;
use App\Services\Fulfillment\Depots\StockPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoMoneyNotices;
use App\Services\Fulfillment\Providers\Oto\OtoNotifications;
use App\Services\Fulfillment\Providers\Oto\OtoPanel;
use App\Services\Fulfillment\Providers\Oto\OtoReturns;
use App\Services\Fulfillment\Providers\Oto\OtoSweep;
use App\Services\Fulfillment\ShipmentAccounts;
use Illuminate\Support\Carbon;
use Tests\Support\Fulfillment\OtoSimulator;
use Tests\Support\Fulfillment\SimulatedOto;

/** Goods, count, order, parcel, charge, cash paid over and bank: one account of OTO, one token and one register of calls for all of it. */
class TheWholeWayOfAParcelAndItsMoneyTest extends OtoTestCase
{
    private const REFRESH = 'sim-refresh-one';
    private const SECRET = 'sim-webhook-secret';
    private const AUTHORIZATION = 'sim-webhook-authorization';

    private SimulatedOto $warehouse;

    private OtoAccount $account;

    private CarrierPlace $place;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_11_07_100200_create_inventory_and_routing_tables.php', '2026_11_10_100000_add_stock_allocation.php', '2026_11_07_100000_create_operational_cost_tables.php', '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php', ...array_map(basename(...), glob(database_path('migrations/2027_09_05_*.php')))] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        config(['operational_costs.enabled' => true, 'operational_costs.base_currency' => 'SAR']);

        $this->account = $this->accountThatSends(self::REFRESH, settings: ['order_prefix' => 'SHOP-']);
        $this->accounts()->save(id: $this->account->id, secrets: [OtoAccounts::WEBHOOK_SECRET => self::SECRET, OtoAccounts::WEBHOOK_AUTHORIZATION => self::AUTHORIZATION]);
        $this->warehouse = new SimulatedOto();
        $this->warehouse->answerBeside($this->oto, 'one');
        // OTO's page writes a charge without a sign (docs.tryoto.com, transactions/credit-transactions, read 2027-01-01).
        $this->oto->on('creditTransactions', static fn (array &$account): array => ['success' => true, 'transactions' => array_map(
            static fn (array $row): array => ['amount' => abs($row['amount']), 'status' => 'booked'] + $row,
            $account['credit_transactions'],
        )]);

        $this->makeProduct(1);
        $this->warehouse->products['one']['SKU1'] = ['sku' => 'SKU1', 'name' => 'Product 1', 'barcode' => null];
        $this->warehouse->stock['one']['RUH-1']['SKU1'] = 10;
        $this->desk(['matches_goods', 'reads_stock', 'reads_money', 'books_costs']);
        app(CarrierDesks::class)->learnWarehouseSystem(app(CarrierDesks::class)->of('oto', $this->key()), hasOne: true);
        $this->place = app(StockPlaces::class)->save('oto', $this->key(), ['place_code' => 'RUH-1', 'name' => 'Riyadh', 'pattern' => PatternOfAPlace::WarehouseSystem->value, 'owner' => OwnerOfTheCount::Carrier->value], by: 1);
    }

    public function test_from_the_goods_to_the_line_of_the_bank(): void
    {
        $this->matchTheGoods();
        $this->assertSame(CarrierGood::MATCHED, CarrierGood::query()->sole()->state);
        $this->assertSame([10, 0], $this->countedAgain());

        $order = $this->orderOf([1 => [5, 100.0]], overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        [$first, $second] = [$this->parcelOf($order, $this->account, [1 => 3]), $this->parcelOf($order, $this->account, [1 => 2])];
        $promises = app(PromisesAtAPlace::class);
        foreach ([$first, $second, $first] as $parcel) {
            $this->assertTrue($promises->promiseParcel($this->place, $parcel));
        }
        $this->assertSame([10, 5], $this->countedAgain(), 'one line in two parcels, each promised once');
        $this->assertSame(100.0, (float) $first->cod_amount + (float) $second->cod_amount);

        foreach ([$first, $second] as $parcel) {
            $this->deliver($parcel);
        }
        $this->warehouse->stock['one']['RUH-1']['SKU1'] = 5;
        $this->assertSame([5, 0], $this->countedAgain(), 'what left is in the count now, and is not taken off a second time');
        $this->assertSame([FulfillmentStatus::Delivered, FulfillmentStatus::Delivered], [$first->refresh()->status, $second->refresh()->status]);

        $this->warehouse->lists['one']['cash'] = [
            ['id' => 1, 'transactionType' => 'approved', 'codReportId' => 9, 'transferredAmount' => 100, 'status' => 'completed', 'transactionDate' => now()->toDateTimeString(), 'reportStartDate' => now()->subDay()->toDateString(), 'reportEndDate' => now()->addDay()->toDateString()],
            ['id' => 2, 'transactionType' => 'bankTransferRequest', 'requestedAmount' => 100, 'transferredAmount' => 100, 'status' => 'completed', 'transactionDate' => now()->toDateTimeString()],
        ];
        $this->tellOfMoney($first);
        $this->assertSame('money_read', OtoNotification::sole()->outcome);

        foreach ([$first, $second] as $parcel) {
            $booked = OperationalCostEntry::query()->where('subject_type', 'shipment')->where('subject_id', $parcel->id)->where('is_effective', true)->sole();
            $this->assertSame([CostComponent::Shipping->value, (float) $this->factsOf($parcel)->carrier_price], [$booked->cost_component, (float) $booked->amount]);
        }
        $this->read();
        $this->assertSame(2, OperationalCostEntry::query()->count(), 'read again, booked once');
        $this->assertSame(0, CarrierMoneyLine::query()->whereNull('provider_fulfillment_id')->count());

        $cash = app(CashPaidOver::class);
        [$report, $transfer] = CarrierCashMovement::query()->orderBy('id')->get()->all();
        $this->assertFalse($cash->isOpen($report), 'what was reported is what the two parcels were to collect');
        $this->assertTrue($cash->isOpen($transfer), 'paid over by its word and not yet seen at the bank');
        $cash->writeBankLine($transfer, 'BANK-1', '99', now()->toDateString(), by: 1);
        $this->assertSame('1.0000', number_format($cash->difference($transfer->refresh())->toFloat(), 4, '.', ''));
        $cash->writeBankLine($transfer, 'BANK-1', '100', now()->toDateString(), by: 1);
        $this->assertFalse($cash->isOpen($transfer->refresh()));

        $this->assertSame(1, $this->oto->callsTo('refreshToken'), 'one token for the parcels, the stock and the money');
        $this->assertSame([$this->account->id], ProviderApiLog::query()->where('provider', 'oto')->distinct()->pluck(ShipmentAccounts::COLUMN)->map(intval(...))->all());
        $this->assertSame(1, $this->oto->shipmentsOf(self::REFRESH, $this->factsOf($first)->order_number));
    }

    public function test_a_parcel_is_promised_only_where_it_leaves_from_and_a_cancelled_one_gives_its_units_back(): void
    {
        $this->matchTheGoods();
        $this->assertSame([10, 0], $this->countedAgain());
        $elsewhere = app(StockPlaces::class)->save('oto', $this->key(), ['place_code' => 'JED-1', 'name' => 'Jeddah', 'pattern' => PatternOfAPlace::WarehouseSystem->value, 'owner' => OwnerOfTheCount::Carrier->value], by: 1);
        $parcel = $this->parcelOf($this->orderOf([1 => [4, 80.0]]), $this->account);

        $this->assertFalse(app(PromisesAtAPlace::class)->promiseParcel($elsewhere, $parcel));
        $this->assertTrue(app(PromisesAtAPlace::class)->promiseParcel($this->place, $parcel));
        $this->assertSame([10, 4], $this->countedAgain());
        $parcel->forceFill(['status' => FulfillmentStatus::Cancelled])->save();
        $this->assertSame([10, 0], $this->countedAgain());
    }

    public function test_what_was_charged_for_the_way_back_belongs_to_the_parcel_that_went_out(): void
    {
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 20.0]]), $this->account);
        $this->deliver($parcel);
        $line = $this->factsOf($parcel)->units->sole()->order_detail_id;
        $return = app(OtoReturns::class)->ask(shipment: $parcel->refresh(), pickupCode: 'RUH-1', units: [$line => 1]);
        $this->oto->change(self::REFRESH, ['credit_transactions' => [[
            'ID' => 77, 'orderID' => $return->refresh()->return_reference, 'amount' => 12, 'chargingType' => 'charge', 'transactionType' => 'dcFee', 'shipmentType' => 'return', 'shipmentID' => null, 'transactionDate' => now()->toDateTimeString(),
        ]]]);
        $this->read();

        $told = CarrierMoneyLine::query()->where('told_by', CarrierMoneyLine::WALLET)->sole();
        $this->assertSame([$parcel->id, CostComponent::ReturnFee->value], [$told->provider_fulfillment_id, $told->component]);
    }

    public function test_messages_of_money_are_read_together_and_wait_while_the_desk_is_shut_or_oto_is_silent(): void
    {
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 20.0]]), $this->account);
        $this->deliver($parcel);
        $this->desk(['reads_money'], false);
        $this->tellOfMoney($parcel, 'first');
        $this->tellOfMoney($parcel, 'second');
        $this->assertSame([0, 2], [$this->oto->callsTo('creditTransactions'), OtoMoneyNotices::waiting()->count()]);
        $this->travel(2)->hours();
        $this->assertSame([2], array_column(array_filter(app(OtoPanel::class)->attention(), static fn (array $row): bool => $row['text'] === translate('oto_waits_money_to_be_read')), 'count'));

        $this->desk(['reads_money']);
        $this->oto->dropBefore('creditTransactions', 9);
        app(OtoSweep::class)->run();
        $asked = $this->oto->callsTo('creditTransactions');
        app(OtoSweep::class)->run();
        $this->assertSame([2, $asked], [OtoMoneyNotices::waiting()->count(), $this->oto->callsTo('creditTransactions')], 'a silent OTO is not asked again at once');

        $this->oto->dropBefore('creditTransactions', -9);
        $this->travel(16)->minutes();
        app(OtoSweep::class)->run();
        $this->assertSame([0, 2], [OtoMoneyNotices::waiting()->count(), OtoNotification::where('outcome', OtoMoneyNotices::READ)->count()]);
    }

    private function key(): string
    {
        return (string) $this->account->id;
    }

    /** @param list<string> $switches */
    private function desk(array $switches, bool $on = true): void
    {
        app(CarrierDesks::class)->save('oto', $this->key(), array_fill_keys($switches, $on) + ['money_currency' => 'SAR'], by: 1);
    }

    private function matchTheGoods(): void
    {
        app(GoodsOfACarrier::class)->readTheList('oto', $this->key());
        app(GoodsOfACarrier::class)->match('oto', $this->key(), by: 1);
    }

    /** @return array{0: int|null, 1: int} what the place holds by a new reading, and what of it is promised */
    private function countedAgain(): array
    {
        $this->travel(1)->minutes();
        app(StockInPlaces::class)->read($this->place);
        $standing = app(StockInPlaces::class)->of($this->place, 1);

        return [$standing->onHand, $standing->reserved];
    }

    private function deliver(ProviderFulfillment $parcel): void
    {
        $this->release($parcel);
        $number = $this->factsOf($parcel)->order_number;
        $this->assertSame('SHOP-' . $parcel->reference, $number);
        $this->oto->settle(self::REFRESH, $number);
        foreach (['pickedUp', 'delivered'] as $status) {
            $this->oto->move(self::REFRESH, $number, $status);
            $this->poll();
        }
    }

    private function read(): void
    {
        app(MoneyOfACarrier::class)->read('oto', $this->key(), now()->subDays(2), now()->addDay());
    }

    /** OTO says that something moved in the wallet, and the sweep comes round. */
    private function tellOfMoney(ProviderFulfillment $parcel, string $status = 'completed'): void
    {
        $number = $this->factsOf($parcel)->order_number;
        $at = (string) Carbon::now()->getTimestampMs();
        $this->postJson('/api/fulfillment-webhooks/oto/' . $this->account->public_key . '/walletTransaction', [
            'orderId' => $number, 'transactionStatus' => $status, 'amount' => 999, 'timestamp' => $at, 'signature' => OtoSimulator::signature(self::SECRET, $number, $status, $at),
        ], ['Authorization' => self::AUTHORIZATION])->assertOk();
        OtoNotification::whereNull('handled_at')->pluck('id')->each(static fn (int $id) => app(OtoNotifications::class)->work($id));
        app(OtoSweep::class)->run();
    }
}

<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\WayToShareStorage;
use App\Models\CarrierDesk;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStockDay;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\Report\KindOfService;
use App\Services\Fulfillment\Report\ReportByCompany;
use App\Services\Fulfillment\Report\RowOfACompany;
use App\Services\Fulfillment\Report\StorageOfAMonth;
use App\Services\Fulfillment\Report\StorageOfAnAccount;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Carbon;

/** Storage that a company bills for no parcel is borne by nobody until the owner decides, and its shares add up to the bill. */
class StorageIsSharedAsTheOwnerDecidedTest extends OwnGoodsTestCase
{
    private int $orderId = 700;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00:00'));
    }

    public function test_nothing_is_shared_before_somebody_decides(): void
    {
        $this->sent();
        $this->billed('300');

        $this->assertNull(CarrierDesk::query()->sole()->storage_shared_by);
        $this->assertSame([false, 'nobody_decided_yet_how_storage_is_shared'], [$this->storage()->isShared(), $this->storage()->whyNotShared()]);
        $this->assertSame([[], 300.0], [$this->report()->storage, $this->report()->withoutAParcel['SAR']->toFloat()]);

        $this->sharedBy(WayToShareStorage::NotShared);
        $this->assertSame([false, 300.0], [$this->storage()->isShared(), $this->report()->withoutAParcel['SAR']->toFloat()]);
    }

    public function test_every_parcel_of_the_month_bears_an_equal_part_and_the_parts_are_the_bill(): void
    {
        $parcels = [$this->sent(), $this->sent(), $this->sent()];
        $this->sent(['status' => FulfillmentStatus::Cancelled]);
        $this->sent(['submitted_at' => now()->subMonth()]);
        $this->billed('100');
        $this->sharedBy(WayToShareStorage::ParcelsOfTheMonth);

        $shares = $this->storage()->ofParcels['SAR'];
        $this->assertSame(array_map(static fn (ProviderFulfillment $parcel): int => $parcel->id, $parcels), array_keys($shares));
        $this->assertSame('100.000000', Money::sum($shares)->toStorage());
        $row = $this->report();
        $this->assertSame([100.0, 3, true, []], [$row->storage['SAR']->toFloat(), $row->storageOfAnOrder()['SAR']['orders'], $row->storageOfAnOrder()['SAR']['is_estimate'], $row->withoutAParcel]);
        $this->assertSame([], $this->storage()->ofGoods);
    }

    public function test_a_month_that_is_over_is_no_estimate_and_one_without_a_parcel_keeps_its_bill(): void
    {
        $this->sent();
        $this->billed('90');
        $this->billed('40', day: now()->addMonth());
        $this->sharedBy(WayToShareStorage::ParcelsOfTheMonth);
        $this->travelTo(now()->addMonths(2));

        $this->assertSame('no_parcel_went_out_that_month', app(StorageOfAnAccount::class)->in(self::SWIFT, '', now()->subMonth())->whyNotShared());
        $row = app(ReportByCompany::class)->of('SA', KindOfService::Inside, now()->subMonths(3), now())->sole();
        $this->assertSame([90.0, false, 40.0], [$row->storage['SAR']->toFloat(), $row->storageOfAnOrder()['SAR']['is_estimate'], $row->withoutAParcel['SAR']->toFloat()]);
    }

    public function test_goods_bear_it_by_their_units_and_the_days_they_were_counted(): void
    {
        $this->sent();
        $this->billed('100');
        $this->sharedBy(WayToShareStorage::DaysOfStock);
        $this->assertSame('nobody_counted_the_goods_that_month', $this->storage()->whyNotShared());

        $this->counted('SKU1', '2027-03-01', 30);
        $this->counted('SKU1', '2027-03-02', 30);
        $this->counted('SKU2', '2027-03-01', 40);
        $this->counted('SKU2', '2027-02-28', 900);
        $this->counted('SKU3', '2027-03-01', 0);

        $storage = $this->storage();
        $this->assertSame(['SKU1' => 60.0, 'SKU2' => 40.0], array_map(static fn (Money $share): float => $share->toFloat(), $storage->ofGoods['SAR']));
        $this->assertSame([2, true], [$storage->daysCounted, $storage->isShared()]);
        $this->assertSame([[], 100.0], [$this->report()->storage, $this->report()->withoutAParcel['SAR']->toFloat()], 'no parcel bears what the goods bear');
    }

    public function test_currencies_stay_apart_and_the_wallet_is_not_added_to_the_statement(): void
    {
        $this->sent();
        $this->billed('100');
        $this->billed('1.255', currency: 'OMR');
        $this->billed('98', toldBy: CarrierMoneyLine::WALLET);
        $this->billed('8', toldBy: CarrierMoneyLine::WALLET, kind: CarrierMoneyLine::REFUND);
        $this->sharedBy(WayToShareStorage::ParcelsOfTheMonth);

        $this->assertSame(['SAR' => 90.0, 'OMR' => 1.255], collect($this->report()->storage)->map->toFloat()->sortDesc()->all());
    }

    private function sharedBy(WayToShareStorage $way): void
    {
        CarrierDesk::query()->sole()->update(['storage_shared_by' => $way]);
    }

    private function storage(): StorageOfAMonth
    {
        return app(StorageOfAnAccount::class)->in(self::SWIFT, '', now());
    }

    private function report(): RowOfACompany
    {
        return app(ReportByCompany::class)->of('SA', KindOfService::Inside, now()->startOfMonth(), now()->endOfMonth())->sole();
    }

    private function counted(string $sku, string $day, int $units): void
    {
        CarrierStockDay::create(['provider' => self::SWIFT, 'account_key' => '', 'place_code' => 'N', 'sku' => $sku, 'day' => $day, 'units' => $units]);
    }

    private function billed(string $amount, string $currency = 'SAR', string $toldBy = CarrierMoneyLine::STATEMENT, string $kind = CarrierMoneyLine::CHARGE, ?Carbon $day = null): void
    {
        CarrierMoneyLine::create(['provider' => self::SWIFT, 'account_key' => '', 'told_by' => $toldBy, 'external_key' => 'RENT' . CarrierMoneyLine::query()->count(), 'kind' => $kind, 'component' => 'storage_monthly',
            'amount' => $amount, 'currency' => $currency, 'happened_at' => $day ?? now()]);
    }

    private function sent(array $with = []): ProviderFulfillment
    {
        $order = $this->orderOf([1 => [1, 1000.0]], orderId: $this->orderId++);
        $parcel = $this->release($this->direct($order, $this->runningAccount(), decision: new FrozenDecision(role: 'delivery_inside', price: '21.5', priceCurrency: 'SAR')));
        $parcel->forceFill($with)->save();

        return $parcel;
    }
}

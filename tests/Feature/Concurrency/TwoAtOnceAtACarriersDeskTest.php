<?php

namespace Tests\Feature\Concurrency;

use App\Models\CarrierGoodsSent;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStockWrite;
use App\Models\InventoryReservation;
use App\Models\OperationalCostEntry;
use App\Services\Fulfillment\Depots\CountsToldToACarrier;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fulfillment\Oto\CarrierDeskTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;

/** Two processes at one desk in one moment: the last units, one change of a count, one sending, and the money of one week. */
class TwoAtOnceAtACarriersDeskTest extends CarrierDeskTestCase
{
    protected function setUp(): void
    {
        if (env('DB_CONNECTION') === 'mysql') {
            $this->afterApplicationCreated(static fn () => Schema::dropAllTables());
        }
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two cannot meet in it.');
        }
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            Schema::dropAllTables();
        }
        parent::tearDown();
    }

    public function test_the_last_units_are_promised_to_one_of_two_parcels(): void
    {
        $place = $this->aPlaceWith(units: 3);
        $parcels = [$this->parcel('OT-1', [1 => 2], orderId: 101), $this->parcel('OT-2', [1 => 2], orderId: 102)];

        $this->assertSame(['done', 'refused'], $this->outcomes('promise', array_map(static fn ($parcel): array => ['place' => $place, 'parcel' => $parcel->id], $parcels)));
        $this->assertSame(2, (int) InventoryReservation::query()->sum('quantity'));
    }

    public function test_one_parcel_promised_by_two_at_once_is_promised_once(): void
    {
        $place = $this->aPlaceWith(units: 10);
        $parcel = $this->parcel('OT-1', [1 => 2]);

        $this->assertSame(['done', 'done'], $this->outcomes('promise', array_fill(0, 2, ['place' => $place, 'parcel' => $parcel->id])));
        $this->assertSame(2, (int) InventoryReservation::query()->sum('quantity'));
    }

    public function test_one_change_of_a_count_told_by_two_at_once_is_asked_for_once(): void
    {
        $place = $this->aPlaceWith(units: 10);

        $this->assertSame(['done', 'refused'], $this->outcomes('tell', array_fill(0, 2, ['place' => $place, 'units' => 7]), asked: 1));
        $this->assertSame(1, CarrierStockWrite::query()->where('units', 7)->count());
    }

    public function test_one_sending_asked_for_by_two_at_once_is_one(): void
    {
        $place = $this->aPlaceWith(units: 10);
        $this->switchOn(['sends_goods_in']);

        $this->outcomes('send', array_fill(0, 2, ['place' => $place, 'key' => 'one-form']), asked: 1);
        $this->assertSame(1, CarrierGoodsSent::query()->count());
    }

    public function test_the_money_of_one_week_read_by_two_at_once_is_booked_once(): void
    {
        $this->switchOn(['reads_money', 'books_costs'], with: ['money_currency' => 'SAR']);
        $credit = [];
        foreach (range(1, 20) as $number) {
            $this->parcel("OT-{$number}", [], orderId: 100 + $number);
            $credit[] = ['ID' => $number, 'orderID' => "OT-{$number}", 'transactionType' => 'dcFee', 'chargingType' => 'charge', 'shipmentType' => 'forward', 'status' => 'booked', 'amount' => 20, 'transactionDate' => '2026-12-10 10:00:00'];
        }

        $this->assertSame(['done', 'done'], $this->outcomes('readMoney', array_fill(0, 2, ['lists' => ['credit' => $credit]])));
        $this->assertSame(20, CarrierMoneyLine::query()->count());
        $this->assertSame([20, 20], [OperationalCostEntry::query()->count(), OperationalCostEntry::query()->where('is_effective', true)->count()]);
    }

    private function aPlaceWith(int $units): int
    {
        $place = $this->place('RUH');
        $this->matchedProduct(1);
        $this->switchOn(['writes_stock']);
        app(CountsToldToACarrier::class)->tell($place, 1, '', $units, by: 1);

        return $place->id;
    }

    /** @param list<array<string, mixed>> $asks @return list<string> */
    private function outcomes(string $operation, array $asks, ?int $asked = null): array
    {
        $reports = ConcurrentRunner::run("carrier_desk.{$operation}", $asks);
        foreach ($reports as $report) {
            $this->assertTrue($report['ok'] ?? false, ($report['error'] ?? '?') . ' ' . ($report['message'] ?? ''));
        }
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
        $asked === null || $this->assertSame($asked, array_sum(array_column(array_column($reports, 'result'), 'asked')));
        $outcomes = array_column(array_column($reports, 'result'), 'outcome');
        sort($outcomes);

        return $outcomes;
    }
}

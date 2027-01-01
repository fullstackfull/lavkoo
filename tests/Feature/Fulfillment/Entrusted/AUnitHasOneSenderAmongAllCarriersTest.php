<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\Order;
use App\Models\OtoAccount;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Direct\DirectMoney;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Direct\DirectUnits;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** One order, three ways out: OTO, a carrier on an account of its own, and a company that serves the shop itself. A unit takes one, and the cash is asked once. */
class AUnitHasOneSenderAmongAllCarriersTest extends EntrustedTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2027_09_04', '2027_09_13'] as $day) {
            foreach (glob(database_path("migrations/{$day}_*.php")) as $migration) {
                (require $migration)->up();
            }
        }
    }

    /** What these remember of the tables would be false for the next test, which has none of them. */
    protected function tearDown(): void
    {
        DirectSchema::flush();
        OtoSchema::flush();
        parent::tearDown();
    }

    public static function others(): array
    {
        return ['OTO' => ['oto', UnitsOfAnOrder::class, MoneyOfOwnGoods::class], 'a carrier reached directly' => ['direct', DirectUnits::class, DirectMoney::class]];
    }

    #[DataProvider('others')]
    public function test_what_another_carrier_holds_is_not_free_here(string $way): void
    {
        $account = $this->prepared($this->bostaShipping());
        $order = $this->cashOrder(1000.0, [1 => [2, 1000.0]]);
        $theirs = $this->heldBy($way, $order, quantity: 1, worth: 500.0, cash: 500.0);

        $this->assertRefused('entrusted_units_are_not_free', fn () => $this->parcelOf($order, $account, [1 => 2]));
        $this->assertRefused(HoldReason::MIXED_COD_BLOCKED, fn () => $this->parcelOf($order, $account));
        config(['fulfillment.cod.allow_mixed' => true]);
        $mine = $this->release($this->parcelOf($order, $account));
        $this->assertSame([1, 500.0], [(int) DB::table('entrusted_parcel_units')->sum('quantity'), (float) $mine->cod_amount]);

        $theirs->forceFill(['status' => FulfillmentStatus::Cancelled])->save();
        $this->assertSame(500.0, (float) $this->parcelOf($order, $account)->cod_amount, 'what the other let go of is free again');
    }

    #[DataProvider('others')]
    public function test_what_is_entrusted_here_is_not_free_for_another_carrier(string $way, string $units, string $money): void
    {
        $account = $this->prepared($this->bostaShipping());
        config(['fulfillment.cod.allow_mixed' => true]);
        $order = $this->cashOrder(1000.0, [1 => [2, 1000.0]]);
        $mine = $this->release($this->parcelOf($order, $account, [1 => 1]));

        $lines = app($units)->linesOf($order);
        $this->assertSame([1], $lines->pluck('left')->all());
        $theirs = app($money)->ofPlan($order, $lines, $lines->pluck('left', 'id')->all(), $this->configOf($account));
        $this->assertSame([500.0, 500.0], [(float) $mine->cod_amount, (float) $theirs->codAmount]);
    }

    private function heldBy(string $way, Order $order, int $quantity, float $worth, float $cash): ProviderFulfillment
    {
        $shipment = ProviderFulfillment::forceCreate([
            'order_id' => $order->id, 'provider' => $way === 'oto' ? 'oto' : 'aramex', 'status' => FulfillmentStatus::Submitted,
            'reference' => "R-{$way}", 'idempotency_key' => $way, 'currency' => 'EGP', 'cod_amount' => $cash, 'fulfillment_account_id' => $this->accountThatSharesCash($way), 'fulfillment_account_country' => 'EG',
        ]);
        $unit = ['provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'order_detail_id' => DB::table('order_details')->where('order_id', $order->id)->value('id'), 'quantity' => $quantity, 'sku' => 'SKU1', 'title' => 'One', 'line_total' => $worth];
        $roads = ['origin_country' => 'EG', 'destination_country' => 'EG', 'weight_kg' => 1];
        if ($way === 'oto') {
            DB::table('oto_parcels')->insert(['provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'oto_account_id' => 1, 'order_number' => 'O1', 'booking_way' => 'two', 'pickup_location_code' => 'W', 'destination_city_word' => 'Cairo'] + $roads);
            DB::table('oto_parcel_units')->insert($unit);
        } else {
            $parcel = DB::table('direct_parcels')->insertGetId(['provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'channel' => 'direct', 'provider' => 'aramex', 'account_id' => 1, 'environment' => 'live', 'carrier' => 'aramex', 'reference' => 'D1', 'place_code' => 'W', 'city_word' => 'Cairo'] + $roads);
            DB::table('direct_parcel_units')->insert($unit + ['direct_parcel_id' => $parcel]);
        }

        return $shipment;
    }

    /** Two companies collect for one order only where each account was verified for it. */
    private function accountThatSharesCash(string $way): int
    {
        if ($way === 'oto') {
            return (int) OtoAccount::forceCreate(['public_key' => 'made-up', 'name' => 'Made up', 'country' => 'EG', 'environment' => 'test', 'enabled' => true, 'settings' => ['cod_verified' => true]])->id;
        }
        $book = CarrierAccountBook::of('aramex');
        $account = $book->open(name: 'Made up', branch: 'EG', environment: CarrierEnvironment::Live);
        $book->save(id: $account->id, enabled: true, settings: ['cod_verified' => true]);

        return (int) $account->id;
    }
}

<?php

namespace Tests\Feature\Fulfillment\Direct;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Geography\PlaceService;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexPlanner;
use App\Services\Fulfillment\Providers\Direct\DirectParcelRequest;
use App\Services\Fulfillment\Providers\Direct\DirectParcels;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\Oto\OtoTestCase;
use Tests\Support\Fulfillment\AramexSimulator;
use Tests\Support\Fulfillment\OpensDirectAccounts;

/** Aramex may be reached on an account of its own and through OTO by the same shop. Goods of an order go by one of the two, and the cash is asked once. */
class AParcelHasOneBookingWhicheverWayItGoesTest extends OtoTestCase
{
    use OpensDirectAccounts;

    private AramexSimulator $aramex;

    private AramexAccount $direct;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directTables();
        DirectSchema::flush();
        $this->aramex = AramexSimulator::start();
        $this->aramex->account('20001', ['currency' => 'SAR']);
        $places = [['code' => 'MAIN', 'is_used' => true, 'contact' => 'Store', 'phone' => '0550000000', 'line1' => 'Zone 1', 'city' => 'Riyadh', 'country' => 'SA']];
        $this->direct = $this->aramexAccount(open: self::everythingOfAramex(), settings: ['pickup_places' => $places, 'cod_verified' => true], roads: ['SA:SA']);
        $this->app->instance(ResolvesPlacesForCarriers::class, new class implements ResolvesPlacesForCarriers {
            public function resolve(CarrierScope $scope, int $placeId): CarrierPlace
            {
                return $scope->carrier === AramexAccount::CODE ? new CarrierPlace(service: PlaceService::Unknown, fields: ['City' => 'Riyadh']) : new CarrierPlace(service: PlaceService::NeedsLink);
            }
        });
    }

    protected function tearDown(): void
    {
        DirectSchema::flush();
        parent::tearDown();
    }

    /** @return array<string, array{0: bool}> */
    public static function whoIsFirst(): array
    {
        return ['OTO was first' => [true], 'Aramex was first' => [false]];
    }

    #[DataProvider('whoIsFirst')]
    public function test_goods_that_travel_by_one_way_are_not_booked_by_the_other(bool $otoIsFirst): void
    {
        $account = $this->accountThatSends();
        $order = $this->cashOrder([1 => [1, 300.0]]);
        $first = $otoIsFirst ? $this->parcelOf($order, $account) : $this->direct($order)->fulfillment;
        $this->release($first);

        $this->assertThrows(fn () => $otoIsFirst ? $this->direct($order) : $this->parcelOf($order, $account), $otoIsFirst ? DirectRefusal::class : OtoRefusal::class);
        $this->assertSame(1, ProviderFulfillment::where('order_id', $order->id)->count());
        $this->assertSame($otoIsFirst ? [1, 0] : [0, 1], [$this->oto->callsTo('createShipment'), $this->aramex->callsTo('CreateShipments')]);
    }

    public function test_a_thousand_with_three_hundred_paid_collects_seven_hundred_over_both_ways_only_where_the_shop_allows_two_collectors(): void
    {
        $account = $this->accountThatSends();
        $order = $this->cashOrder([1 => [1, 600.0], 2 => [1, 400.0]], ['paid_amount' => 300]);
        $one = $this->parcelOf($order, $account, [1 => 1]);
        $this->assertThrows(fn () => $this->direct($order, [2 => 1]), DirectRefusal::class);

        config(['fulfillment.cod.allow_mixed' => true]);
        $other = $this->direct($order, [2 => 1])->fulfillment;

        $this->assertSame(700.0, (float) $one->cod_amount + (float) $other->cod_amount);
        $this->assertGreaterThan(0.0, min((float) $one->cod_amount, (float) $other->cod_amount));
    }

    public function test_the_parcel_says_by_which_way_on_whose_account_and_by_which_carrier_it_goes(): void
    {
        $parcel = $this->direct($this->cashOrder([1 => [1, 300.0]]));
        $this->release($parcel->fulfillment);

        $this->assertSame([DirectParcel::DIRECT, 'aramex', 'aramex', $this->direct->config->accountId, 'SIM-DOM', '44000000001'], [
            $parcel->refresh()->channel, $parcel->provider, $parcel->carrier, $parcel->account_id, $parcel->service, $parcel->waybill_number,
        ]);
        $this->assertSame(FulfillmentStatus::Submitted, $parcel->fulfillment->status);
    }

    private function cashOrder(array $lines, array $overrides = []): Order
    {
        $order = $this->orderOf($lines, overrides: $overrides + ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        DB::table('orders')->where('id', $order->id)->update(['shipping_address_data' => json_encode(
            ['contact_person_name' => 'Sara Alharbi', 'phone' => '0551234567', 'address' => 'King Fahd Rd 12', 'city' => 'Riyadh', 'country' => 'SA', 'place_id' => 1],
        )]);

        return $order->refresh();
    }

    /** @param array<int, int> $units by product */
    private function direct(Order $order, array $units = []): DirectParcel
    {
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        return app(DirectParcels::class)->make(new DirectParcelRequest(
            order: $order, accountId: $this->direct->config->accountId, placeCode: 'MAIN', units: array_combine(array_map(static fn (int $id): int => $lineOf[$id], array_keys($units)), $units),
        ), app(AramexPlanner::class));
    }
}

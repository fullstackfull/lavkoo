<?php

namespace Tests\Feature\Security;

use App\Models\Order;
use App\Services\Vendor\NextStepOfAParcel;
use App\Services\Vendor\ParcelsOnTheTable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/** The packing table on the first page of a shop: its own orders that are still in the house, the oldest first, and only for whoever may read the orders. */
class TheTableOfAShopHoldsItsOwnParcelsTest extends TestCase
{
    use DatabaseTransactions;
    use SellsInSeveralCurrencies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildASellerSellingInAnyCurrency();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->tearDownTheSellerSellingInAnyCurrency();
        parent::tearDown();
    }

    public function test_two_parcels_stand_at_each_place_and_the_oldest_is_in_front(): void
    {
        $this->aParcel(id: 1, status: 'pending', daysAgo: 1);
        $this->aParcel(id: 2, status: 'pending', daysAgo: 9);
        $this->aParcel(id: 3, status: 'pending', daysAgo: 4);
        $this->aParcel(id: 4, status: 'confirmed', daysAgo: 2);
        $this->aParcel(id: 5, status: 'delivered', daysAgo: 20);

        $this->assertSame(['pending' => [2, 3], 'confirmed' => [4], 'processing' => []], $this->onTheTable(period: 'overall'));
    }

    public function test_a_parcel_of_the_house_under_the_same_number_does_not_stand_there(): void
    {
        $this->aParcel(id: 1, status: 'pending', daysAgo: 1);
        $this->aParcel(id: 2, status: 'pending', daysAgo: 5);
        DB::table('orders')->where('id', 2)->update(['seller_is' => 'admin']);

        $this->assertSame([1], $this->onTheTable(period: 'overall')['pending']);
    }

    public function test_the_period_beside_the_counts_narrows_the_parcels_too(): void
    {
        $this->aParcel(id: 1, status: 'pending', daysAgo: 0);
        $this->aParcel(id: 2, status: 'pending', daysAgo: 400);

        $this->assertSame([1], $this->onTheTable(period: 'today')['pending']);
        $this->assertSame([2, 1], $this->onTheTable(period: 'overall')['pending']);
    }

    /** The first page is open to every member of a shop's staff. What stands on a parcel is what the list of orders says, so it asks for the right of that list. */
    public function test_a_member_of_staff_without_the_right_to_read_orders_sees_no_parcel(): void
    {
        $this->aParcel(id: 1, status: 'pending', daysAgo: 1);
        session()->put('seller_staff_id', 987654);

        $this->assertSame(['pending' => [], 'confirmed' => [], 'processing' => []], $this->onTheTable(period: 'overall'));
    }

    /** The clock is the marketplace's: twenty-four hours from the moment an order was placed. */
    public function test_what_leaves_today_is_counted_by_the_clock_of_the_marketplace(): void
    {
        Carbon::setTestNow('2027-03-14 12:00:00');
        $this->aParcel(id: 1, status: 'confirmed', daysAgo: 3);
        $this->aParcel(id: 2, status: 'pending', daysAgo: 0);
        $this->aParcel(id: 3, status: 'processing', daysAgo: 1);
        $this->aParcel(id: 4, status: 'out_for_delivery', daysAgo: 5);
        $this->aParcel(id: 5, status: 'pending', daysAgo: 4);
        DB::table('orders')->where('id', 3)->update(['created_at' => '2027-03-13 18:00:00']);
        DB::table('orders')->where('id', 5)->update(['seller_is' => 'admin']);

        $leaving = app(ParcelsOnTheTable::class)->leavingToday(sellerId: self::SELLER, inFront: 4);

        $this->assertSame([1, 1], [$leaving['late'], $leaving['due']]);
        $this->assertSame([1 => true, 3 => false], $leaving['parcels']->mapWithKeys(static fn (array $one): array => [$one['order']->id => $one['isLate']])->all());
    }

    /** The later steps belong to whoever delivers, and none to a member of staff who may only read. */
    public function test_the_next_step_is_offered_to_whoever_may_take_it(): void
    {
        foreach (['pending', 'processing', 'delivered'] as $id => $status) {
            $this->aParcel(id: $id + 1, status: $status, daysAgo: 1);
        }
        $stepOf = static fn (int $id, string $delivers): ?string => app(NextStepOfAParcel::class)->of(order: Order::withoutGlobalScopes()->find($id)->forceFill(['shipping_responsibility' => $delivers]))['status'] ?? null;

        $this->assertSame(['confirmed', 'out_for_delivery', null], [$stepOf(1, 'sellerwise_shipping'), $stepOf(2, 'sellerwise_shipping'), $stepOf(3, 'sellerwise_shipping')]);
        $this->assertSame(['confirmed', null], [$stepOf(1, 'inhouse_shipping'), $stepOf(2, 'inhouse_shipping')]);

        session()->put('seller_staff_id', 987654);
        $this->assertNull($stepOf(1, 'sellerwise_shipping'));
    }

    /** Nobody ships what was sold over the counter, so the shop that sold it is asked for one thing: to say that it was handed over. */
    public function test_a_sale_over_the_counter_is_handed_over_by_the_shop_that_sold_it(): void
    {
        $stepOf = function (string $status): ?string {
            $this->aParcel(id: 7, status: $status, daysAgo: 0);
            $sale = Order::withoutGlobalScopes()->find(7)->forceFill(['order_type' => 'POS', 'shipping_responsibility' => null]);
            DB::table('orders')->where('id', 7)->delete();

            return app(NextStepOfAParcel::class)->of(order: $sale)['status'] ?? null;
        };

        $this->assertSame(['delivered', null], [$stepOf('pending'), $stepOf('delivered')]);
    }

    private function aParcel(int $id, string $status, int $daysAgo): void
    {
        $this->aDeliveredSale(orderId: $id, amount: 100, currency: 'SAR', on: Carbon::now()->subDays($daysAgo));
        DB::table('orders')->where('id', $id)->update(['order_status' => $status]);
    }

    /** @return array<string, list<int>> */
    private function onTheTable(string $period): array
    {
        return array_map(static fn ($parcels): array => $parcels->pluck('id')->all(), app(ParcelsOnTheTable::class)->of(sellerId: self::SELLER, period: $period));
    }
}

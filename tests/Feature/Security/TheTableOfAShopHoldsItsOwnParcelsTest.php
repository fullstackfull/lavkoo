<?php

namespace Tests\Feature\Security;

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

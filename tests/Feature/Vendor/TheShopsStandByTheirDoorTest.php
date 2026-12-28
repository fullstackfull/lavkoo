<?php

namespace Tests\Feature\Vendor;

use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Models\Seller;
use App\Services\Vendor\MarketsOfTheShops;
use App\Services\Vendor\ShopsByTheirDoor;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\RendersNoViews;
use Tests\TestCase;

/** The list of the shops: how their doors stand, in which markets they sell, and in which order they are shown. */
class TheShopsStandByTheirDoorTest extends TestCase
{
    use BuildsStaffReportWorld;
    use RendersNoViews;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffReportTables();
        DB::table('sellers')->delete();
        DB::table('shops')->delete();
        foreach (['approved', 'pending', 'approved', 'approved', 'suspended', 'rejected', 'approved'] as $before => $status) {
            DB::table('sellers')->insert(['id' => $before + 1, 'f_name' => 'Seller', 'l_name' => (string) ($before + 1), 'status' => $status]);
        }
        $this->insertShop(sellerId: 1);
        $this->insertShop(sellerId: 2);
        $this->insertShop(sellerId: 3, extra: ['temporary_close' => 1]);
        $this->insertShop(sellerId: 4, extra: $this->holiday(from: now()->subDay(), to: now()->addDay()));
        $this->insertShop(sellerId: 5, extra: ['temporary_close' => 1]);
        $this->insertShop(sellerId: 6);
        $this->insertShop(sellerId: 7, extra: $this->holiday(from: now()->addDay(), to: now()->addDays(3)));
    }

    private function insertShop(int $sellerId, array $extra = []): void
    {
        DB::table('shops')->insert(['id' => $sellerId, 'seller_id' => $sellerId, 'name' => "Shop {$sellerId}"] + $extra);
    }

    private function holiday(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return ['vacation_status' => 1, 'vacation_duration_type' => 'custom', 'vacation_start_date' => $from->format('Y-m-d H:i:s'), 'vacation_end_date' => $to->format('Y-m-d H:i:s')];
    }

    public function test_every_shop_is_counted_once_and_a_holiday_that_has_not_begun_closes_nothing(): void
    {
        $this->assertSame(['all' => 7, 'open' => 2, 'waiting' => 1, 'away' => 2, 'stopped' => 1, 'refused' => 1], ShopsByTheirDoor::count());
    }

    /** @return array<string, array{string, list<int>}> */
    public static function doors(): array
    {
        return ['open' => ['open', [1, 7]], 'waiting' => ['waiting', [2]], 'away' => ['away', [3, 4]], 'stopped' => ['stopped', [5]], 'refused' => ['refused', [6]]];
    }

    #[DataProvider('doors')]
    public function test_the_list_of_a_door_holds_the_shops_that_say_so_themselves(string $door, array $sellers): void
    {
        $this->assertSame($sellers, $this->listed(orderBy: ['id' => 'asc'], filters: ['door' => $door]));
        $this->assertSame($sellers, Seller::with('shop')->orderBy('id')->get()->filter(fn (Seller $seller): bool => ShopsByTheirDoor::of(seller: $seller) === $door)->pluck('id')->values()->all());
    }

    public function test_a_door_nobody_knows_narrows_nothing(): void
    {
        $this->assertCount(7, $this->listed(orderBy: ['id' => 'asc'], filters: ['door' => 'nowhere']));
    }

    public function test_who_waits_for_the_platform_stands_first(): void
    {
        $this->assertSame([2, 7, 6, 5, 4, 3, 1], $this->listed(orderBy: ['waiting_first' => 'asc', 'id' => 'desc']));
    }

    public function test_the_number_of_orders_sorts_by_the_orders_and_not_by_the_money_of_a_wallet(): void
    {
        $this->insertStaffProduct(id: 1, country: 'SA');
        foreach ([201 => 3, 202 => 3, 203 => 1] as $orderId => $sellerId) {
            $this->insertStaffOrder(id: $orderId, products: [1], extra: ['seller_is' => 'seller', 'seller_id' => $sellerId]);
        }
        DB::table('seller_wallets')->insert(['seller_id' => 1, 'total_earning' => 900000]);

        $this->assertSame([3, 1], array_slice($this->listed(orderBy: ['orders_count' => 'desc'], relations: ['orders', 'shop']), 0, 2));
    }

    public function test_a_shop_sells_where_its_products_stand_the_fullest_market_first(): void
    {
        foreach ([11 => ['SA', 1], 12 => ['KW', 1], 13 => ['KW', 1], 14 => ['AE', 3]] as $id => [$country, $sellerId]) {
            $this->insertStaffProduct(id: $id, country: $country);
            DB::table('products')->where('id', $id)->update(['added_by' => 'seller', 'user_id' => $sellerId]);
        }

        $this->assertSame([1 => ['KW', 'SA'], 3 => ['AE']], app(MarketsOfTheShops::class)->of(sellerIds: [1, 2, 3]));
    }

    public function test_every_word_of_a_search_narrows_the_list(): void
    {
        $this->assertSame([4], $this->listed(orderBy: ['id' => 'asc'], searchValue: ' Shop  4'));
        $this->assertSame([4], $this->listed(orderBy: ['id' => 'asc'], searchValue: 'Seller 4 shop'));
        $this->assertSame([], $this->listed(orderBy: ['id' => 'asc'], filters: ['door' => 'open'], searchValue: 'Shop 4'));
    }

    /** @return list<int> */
    private function listed(array $orderBy, array $filters = [], array $relations = ['shop'], ?string $searchValue = null): array
    {
        return app(VendorRepositoryInterface::class)->getListWhere(orderBy: $orderBy, searchValue: $searchValue, filters: $filters, relations: $relations, dataLimit: 'all')->pluck('id')->all();
    }
}

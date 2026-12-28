<?php

namespace Tests\Feature\SellerCenter;

use App\Services\Vendor\WhatLiesBetween;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;

/** Beside a letter stand the orders the shop has with whoever wrote it: its own and nobody else's, and only for those of the shop who may read orders. */
class AShopSeesItsOwnOrdersBesideALetterTest extends TestCase
{
    use BuildsFulfillmentSchema;

    private const SHOP = 5;

    private const CUSTOMER = 17;

    private const RIDER = 23;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        Schema::table('orders', static fn (Blueprint $table) => $table->unsignedBigInteger('delivery_man_id')->nullable());
        Schema::dropIfExists('seller_staff');
        foreach ([
            [101, self::SHOP, 0, 'delivered', self::RIDER], [102, self::SHOP, 0, 'out_for_delivery', self::RIDER], [103, self::SHOP, 0, 'pending', null], [104, self::SHOP, 0, 'delivered', self::RIDER],
            [105, 6, 0, 'pending', self::RIDER], [106, self::SHOP, 1, 'pending', null],
        ] as [$id, $seller, $isGuest, $status, $rider]) {
            DB::table('orders')->insert(['id' => $id, 'customer_id' => self::CUSTOMER, 'seller_is' => 'seller', 'seller_id' => $seller, 'is_guest' => $isGuest, 'order_status' => $status, 'delivery_man_id' => $rider, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_a_customer_is_known_by_the_orders_of_this_shop_and_a_guest_with_the_same_number_is_somebody_else(): void
    {
        $between = app(WhatLiesBetween::class)->andTheCustomer(customerId: self::CUSTOMER, sellerId: self::SHOP);

        $this->assertSame([4, [104, 103, 102]], [$between['many'], $between['last']->pluck('id')->all()]);
    }

    public function test_a_rider_is_known_by_what_is_still_in_their_hands_first(): void
    {
        $between = app(WhatLiesBetween::class)->andTheRider(riderId: self::RIDER, sellerId: self::SHOP);

        $this->assertSame([3, 1, [102, 104, 101]], [$between['many'], $between['onTheWay'], $between['last']->pluck('id')->all()]);
    }

    public function test_whoever_of_the_shop_may_not_read_orders_reads_none_here_either(): void
    {
        session(['seller_staff_id' => 9]);
        $between = app(WhatLiesBetween::class);

        $this->assertNull($between->andTheCustomer(customerId: self::CUSTOMER, sellerId: self::SHOP));
        $this->assertNull($between->andTheRider(riderId: self::RIDER, sellerId: self::SHOP));
    }
}

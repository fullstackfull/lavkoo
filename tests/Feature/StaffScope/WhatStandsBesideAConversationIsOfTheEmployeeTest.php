<?php

namespace Tests\Feature\StaffScope;

use App\Models\DeliveryMan;
use App\Services\Support\WhatIsKnownOfWhoWrites;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/** Beside a conversation with a delivery man stand his orders, and an employee reads of them what the orders pages would show the same employee. */
class WhatStandsBesideAConversationIsOfTheEmployeeTest extends TestCase
{
    use BuildsStaffScopeWorld;

    private const OF_ORDERS = 71;

    private const OF_PEOPLE = 72;

    private const RIDER = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('delivery_man_id')->nullable());
        $this->runStaffScopeMigration();
        $this->insertStaffEmployee(self::OF_ORDERS, ['people', 'orders']);
        $this->insertStaffEmployee(self::OF_PEOPLE, ['people']);
        $this->insertStaffProduct(1, 'KW');
        $this->insertStaffProduct(2, 'SA');
        foreach ([[10, 1, 'delivered'], [11, 1, 'out_for_delivery'], [12, 2, 'delivered'], [13, 2, 'canceled']] as [$order, $product, $status]) {
            $this->insertStaffOrderOfProduct($order, $product, ['order_status' => $status, 'delivery_man_id' => self::RIDER]);
        }
        $this->insertStaffOrderOfProduct(14, 1, ['delivery_man_id' => 6]);
    }

    public function test_the_figures_are_of_this_delivery_man_and_leave_out_what_was_canceled(): void
    {
        $this->assertSame([1, 2, [13, 12, 11, 10]], $this->knownBy(admin: self::OF_ORDERS));
    }

    public function test_who_may_not_read_orders_reads_none_here(): void
    {
        $this->assertSame([null, null, []], $this->knownBy(admin: self::OF_PEOPLE));
    }

    public function test_an_employee_of_one_country_reads_the_orders_of_that_country(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(self::OF_ORDERS, ['KW']);

        $this->assertSame([1, 1, [11, 10]], $this->knownBy(admin: self::OF_ORDERS));
    }

    /** @return array{0: int|null, 1: int|null, 2: list<int>} */
    private function knownBy(int $admin): array
    {
        $this->signInAsStaff($admin);
        $rider = (new DeliveryMan)->forceFill(['id' => self::RIDER]);
        $known = app(WhatIsKnownOfWhoWrites::class)->ofDeliveryMan(deliveryMan: $rider);

        return [$known['onTheWay'], $known['delivered'], $known['lastOrders']->pluck('id')->all()];
    }
}

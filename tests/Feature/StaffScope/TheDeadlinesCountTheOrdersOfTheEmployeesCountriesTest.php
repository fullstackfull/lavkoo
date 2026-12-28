<?php

namespace Tests\Feature\StaffScope;

use App\Services\Marketplace\OrdersAgainstTheClock;
use App\Services\Platform\Policy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/** The page of the deadlines counts the orders that still wait for their shop, and an employee of one country is told about the orders of that country only. */
class TheDeadlinesCountTheOrdersOfTheEmployeesCountriesTest extends TestCase
{
    use BuildsStaffScopeWorld;

    private const EMPLOYEE = 71;

    private const SOON = 120;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        if (!Schema::hasColumn('orders', 'created_at')) {
            Schema::table('orders', fn (Blueprint $table) => $table->timestamps());
        }
        $this->runStaffScopeMigration();
        $this->insertStaffEmployee(self::EMPLOYEE, ['marketplace']);
        $this->insertStaffProduct(1, 'KW');
        $this->insertStaffProduct(2, 'SA');

        $hours = 24;
        $this->mock(Policy::class, static fn ($policy) => $policy->shouldReceive('int')->andReturn($hours));
        foreach ([[10, 1, 'pending', $hours + 1], [11, 1, 'processing', 1], [12, 2, 'confirmed', $hours + 2], [13, 2, 'pending', $hours - 1], [14, 2, 'delivered', $hours + 5]] as [$order, $product, $status, $hoursAgo]) {
            $this->insertStaffOrderOfProduct($order, $product, ['order_status' => $status, 'seller_is' => 'seller', 'created_at' => now()->subHours($hoursAgo)]);
        }
        $this->insertStaffOrderOfProduct(15, 1, ['order_status' => 'pending', 'created_at' => now()->subHours($hours + 1)]);
    }

    public function test_the_orders_that_wait_are_told_apart_by_the_time_they_have_left(): void
    {
        $this->assertSame(['kept' => 1, 'close' => 1, 'missed' => 2], $this->standing());
    }

    public function test_an_employee_of_one_country_is_told_about_the_orders_of_that_country(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(self::EMPLOYEE, ['KW']);

        $this->assertSame(['kept' => 1, 'close' => 0, 'missed' => 1], $this->standing());
    }

    /** @return array{kept: int, close: int, missed: int}|null */
    private function standing(): ?array
    {
        $this->signInAsStaff(self::EMPLOYEE);

        return app(OrdersAgainstTheClock::class)->standing(minutesCalledSoon: self::SOON);
    }
}

<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\WhenOdooIsSilent;
use App\Models\Cart;
use App\Models\OdooStockHold;
use App\Models\OdooStockPlace;
use App\Services\Checkout\UnitsHeldWhilePaying;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\TestCase;

class CentralHoldTest extends TestCase
{
    use TellsOfOrders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareOrdersWithOdoo([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        (require database_path('migrations/2027_04_03_100100_create_checkout_holds_table.php'))->up();
    }

    public function test_the_last_units_another_shop_took_a_moment_ago_are_not_sold_here_and_nothing_stays_kept(): void
    {
        $this->shared();
        $this->sellInOdoo(units: 9);    // another shop; our own figure still says ten

        $this->assertFalse($this->startsToPay(units: 2));
        $this->assertSame(0, DB::table('checkout_holds')->count());
        $this->artisan('odoo:let-holds-go');
        $this->assertSame([OdooStockHold::GONE, 'not_enough_left'], [OdooStockHold::query()->value('state'), OdooStockHold::query()->value('reason')]);
        $this->assertSame(9.0, $this->reserved());
        $this->assertTrue($this->startsToPay(units: 1));
        $this->assertSame(10.0, $this->reserved());
    }

    public function test_kept_units_are_counted_once_while_paying_and_once_as_the_order(): void
    {
        $place = $this->shared();
        $this->assertTrue($this->startsToPay(units: 2));
        $this->hear($place);
        $this->assertSame(10, $this->inTheStore(), 'the store takes them off for everybody but this customer by itself');
        $this->assertFalse(app(UnitsHeldWhilePaying::class)->hold($this->basket(units: 9, customer: 2)));

        $this->travel(1)->minutes();
        $this->place();
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());
        $this->tell();
        $this->hear($place);
        $this->assertSame([8, 2.0], [$this->inTheStore(), $this->reserved()]);
        $this->assertSame(OdooStockHold::GONE, OdooStockHold::query()->value('state'));
        $this->assertSame('sale', $this->saleOf(Refs::order(100))['state']);
    }

    public function test_a_payment_that_failed_or_took_too_long_gives_the_units_back_to_the_other_shops(): void
    {
        $this->shared();
        $this->startsToPay(units: 2);
        app(UnitsHeldWhilePaying::class)->letGo(shopperId: 1, isGuest: false);
        $this->startsToPay(units: 3, customer: 2);
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(3.0, $this->reserved());

        $this->travel(16)->minutes();
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(0.0, $this->reserved());
    }

    public function test_units_odoo_still_keeps_for_a_payment_whose_time_is_over_are_not_sold_twice(): void
    {
        $place = $this->shared();
        $this->startsToPay(units: 2);
        $this->travel(16)->minutes();
        $this->hear($place);
        $this->assertSame([8, 2.0], [$this->inTheStore(), $this->reserved()]);

        $this->artisan('odoo:let-holds-go');
        $this->hear($place);
        $this->assertSame([10, 0.0], [$this->inTheStore(), $this->reserved()]);
    }

    public function test_starting_to_pay_again_ten_times_keeps_the_units_once(): void
    {
        $this->shared();
        for ($time = 1; $time <= 10; $time++) {
            $this->assertTrue($this->startsToPay(units: 6));
        }
        $this->assertSame(6.0, $this->reserved());
    }

    public function test_while_odoo_is_silent_nobody_pays_for_shared_units_unless_a_margin_was_decided(): void
    {
        $this->shared();
        $this->odoo->nextWrites = ['lost_before'];
        $this->assertFalse($this->startsToPay(units: 2));

        DB::table('odoo_stock_places')->update(['when_silent' => WhenOdooIsSilent::SellDownToMargin->value, 'silent_margin' => 7]);
        $this->odoo->nextWrites = ['lost_before', 'lost_before'];
        $this->assertTrue($this->startsToPay(units: 3), 'seven are left for the others');
        $this->assertFalse($this->startsToPay(units: 1, customer: 2));
    }

    public function test_an_answer_lost_after_odoo_kept_the_units_leaves_none_kept_for_good(): void
    {
        $this->shared();
        $this->odoo->nextWrites = [null, 'lost_after'];
        $this->startsToPay(units: 2);
        for ($minute = 1; $minute <= 17; $minute++) {
            $this->travel(1)->minutes();
            $this->artisan('odoo:let-holds-go');
        }

        $this->assertSame(0.0, $this->reserved());
        $this->assertSame([OdooStockHold::GONE], OdooStockHold::query()->distinct()->pluck('state')->all());
    }

    public function test_a_shelf_that_is_not_shared_or_not_odoos_asks_nobody(): void
    {
        $this->assertTrue($this->startsToPay(units: 2));
        $this->openPlace();
        $this->assertTrue($this->startsToPay(units: 2));

        $this->assertSame([], $this->odoo->deeds());
        $this->assertSame(0, OdooStockHold::query()->count());
    }

    private function shared(): OdooStockPlace
    {
        return $this->openPlace(['sharing' => StockSharing::CentralHold, 'when_silent' => WhenOdooIsSilent::Refuse]);
    }

    private function startsToPay(int $units, int $customer = 1): bool
    {
        return app(UnitsHeldWhilePaying::class)->hold($this->basket($units, $customer));
    }

    private function basket(int $units, int $customer = 1): Collection
    {
        return collect([(new Cart())->forceFill(['customer_id' => $customer, 'is_guest' => 0, 'product_id' => self::PRODUCT, 'variant' => '', 'quantity' => $units])]);
    }

    private function reserved(): float
    {
        return (float) array_sum(array_column($this->odoo->records['stock.quant'], 'reserved_quantity'));
    }
}

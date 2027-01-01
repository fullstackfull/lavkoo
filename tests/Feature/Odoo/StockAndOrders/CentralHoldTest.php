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
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\TestCase;

class CentralHoldTest extends TestCase
{
    use TellsOfOrders;

    private const SHOPPER = ['customer_id' => 1, 'is_guest' => false];

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareOrdersWithOdoo([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        (require database_path('migrations/2027_04_03_100100_create_checkout_holds_table.php'))->up();
        (require database_path('migrations/2027_08_01_100900_keep_the_goods_for_a_code_as_long_as_the_shop_says.php'))->up();
        if (!Schema::hasColumn('orders', 'transaction_ref')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('transaction_ref')->nullable());
        }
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

    public function test_units_of_a_code_stay_at_odoo_as_long_as_the_code_and_go_with_it(): void
    {
        $this->shared();
        $held = app(UnitsHeldWhilePaying::class);
        $this->startsToPay(units: 2);
        $held->keepFor(attemptId: 'code', shopper: self::SHOPPER, until: now()->addHours(24));
        $held->letGo(shopperId: 1, isGuest: false);
        $this->startsToPay(units: 3);
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(5.0, $this->reserved(), 'another basket takes nothing from the code');

        $this->travel(5)->hours();
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(2.0, $this->reserved());

        $held->keepOnlyUntil(attemptId: 'code', until: now()->addHour());
        $this->travel(61)->minutes();
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(0.0, $this->reserved());
    }

    public function test_a_code_that_is_over_gives_its_units_back_to_the_other_shops_at_once(): void
    {
        $this->shared();
        $this->startsToPay(units: 2);
        app(UnitsHeldWhilePaying::class)->keepFor(attemptId: 'code', shopper: self::SHOPPER, until: now()->addHours(24));
        app(UnitsHeldWhilePaying::class)->letGoOfAttempt(attemptId: 'code');
        $this->artisan('odoo:let-holds-go');

        $this->assertSame([0.0, 0], [$this->reserved(), DB::table('checkout_holds')->count()]);
    }

    public function test_the_last_units_come_over_from_a_code_to_another_way_to_pay(): void
    {
        $this->knowsPayments();
        $this->shared();
        $this->startsToPay(units: 10);
        $held = app(UnitsHeldWhilePaying::class);
        $held->keepFor(attemptId: 'code', shopper: self::SHOPPER, until: now()->addHours(24));

        $this->assertFalse($held->hold($this->basket(units: 1, line: 8)), 'another basket of the same customer has to find units of its own');
        $this->assertTrue($this->startsToPay(units: 10));
        $held->letGoOfAttempt(attemptId: 'code');
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(10.0, $this->reserved());

        $this->travel(16)->minutes();
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(0.0, $this->reserved(), 'the other way keeps them for its own minutes');
    }

    public function test_a_payment_that_failed_may_be_tried_again_for_the_last_units(): void
    {
        $this->shared();
        $this->startsToPay(units: 10);
        app(UnitsHeldWhilePaying::class)->letGo(shopperId: 1, isGuest: false);

        $this->assertTrue($this->startsToPay(units: 10));
        $this->assertSame(10.0, $this->reserved());
    }

    public function test_an_order_takes_the_units_of_its_own_payment(): void
    {
        $this->knowsPayments();
        $this->shared();
        $held = app(UnitsHeldWhilePaying::class);
        $this->startsToPay(units: 2);
        $held->keepFor(attemptId: 'code', shopper: self::SHOPPER, until: now()->addHours(24));
        $this->travel(5)->hours();
        $held->hold($this->basket(units: 3, line: 8));

        $this->travel(1)->minutes();
        $this->place(orderId: 100, order: ['transaction_ref' => 'by-card'], line: ['qty' => 3]);
        $this->assertSame([null, [100]], OdooStockHold::query()->orderBy('id')->pluck('placed_orders')->all());

        $held->hold($this->basket(units: 1, line: 9));
        $this->place(orderId: 101, order: ['transaction_ref' => 'by-code']);
        $this->change(orderId: 101, order: ['order_status' => 'confirmed']);
        $held->letGoOfAttempt(attemptId: 'code');
        $this->assertSame([[101], [100], null], OdooStockHold::query()->orderBy('id')->pluck('placed_orders')->all());
        $this->assertSame([OdooStockHold::HELD], OdooStockHold::query()->distinct()->pluck('state')->all());
    }

    public function test_a_shelf_that_is_not_shared_or_not_odoos_asks_nobody(): void
    {
        $this->assertTrue($this->startsToPay(units: 2));
        $this->openPlace();
        $this->assertTrue($this->startsToPay(units: 2));

        $this->assertSame([], $this->odoo->deeds());
        $this->assertSame(0, OdooStockHold::query()->count());
    }

    /** One payment by a code, known by its reference. */
    private function knowsPayments(): void
    {
        foreach (['payment_requests' => ['transaction_id'], 'payment_attempts' => ['payment_request_id', 'subject']] as $table => $names) {
            Schema::create($table, static function (Blueprint $columns) use ($names): void {
                $columns->string('id')->primary();
                array_map($columns->string(...), $names);
            });
        }
        DB::table('payment_requests')->insert(['id' => 'paid', 'transaction_id' => 'by-code']);
        DB::table('payment_attempts')->insert(['id' => 'code', 'payment_request_id' => 'paid', 'subject' => 'basket:' . sha1('7')]);
    }

    private function shared(): OdooStockPlace
    {
        return $this->openPlace(['sharing' => StockSharing::CentralHold, 'when_silent' => WhenOdooIsSilent::Refuse]);
    }

    private function startsToPay(int $units, int $customer = 1): bool
    {
        return app(UnitsHeldWhilePaying::class)->hold($this->basket($units, $customer));
    }

    private function basket(int $units, int $customer = 1, int $line = 7): Collection
    {
        return collect([(new Cart())->forceFill(['id' => $line, 'customer_id' => $customer, 'is_guest' => 0, 'product_id' => self::PRODUCT, 'variant' => '', 'quantity' => $units])]);
    }

    private function reserved(): float
    {
        return (float) array_sum(array_column($this->odoo->records['stock.quant'], 'reserved_quantity'));
    }
}

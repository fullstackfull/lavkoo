<?php

namespace Tests\Feature\Reports;

use App\Models\Currency;
use App\Models\Order;
use App\Services\Admin\Reports\SaleRow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** An earning report reads a year of sales as rows, and an amount list asks for the currencies once: neither may answer anything else than what they stand for. */
class ASaleIsReadLightlyAndAsItsModelReadsItTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            foreach (['seller_id', 'is_shipping_free'] as $number) {
                $table->bigInteger($number)->nullable();
            }
            foreach (['order_status', 'seller_is', 'discount_type', 'coupon_discount_bearer', 'free_delivery_bearer', 'shipping_responsibility', 'currency_code'] as $name) {
                $table->string($name)->nullable();
            }
            foreach (['order_amount', 'refer_and_earn_discount', 'total_tax_amount', 'shipping_cost', 'admin_commission', 'discount_amount', 'extra_discount', 'currency_rate'] as $money) {
                $table->decimal($money, 40, 12)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'code', 'symbol', 'exchange_rate'] as $name) {
                $table->string($name)->nullable();
            }
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    public function test_a_row_answers_every_column_as_the_order_itself_does(): void
    {
        Order::query()->forceCreate([
            'order_status' => 'delivered', 'seller_id' => 7, 'seller_is' => 'seller', 'order_amount' => '120.50', 'shipping_cost' => '9.95', 'discount_amount' => '3.25',
            'extra_discount' => '9.95', 'is_shipping_free' => 1, 'total_tax_amount' => '15.10', 'admin_commission' => '6.02', 'coupon_discount_bearer' => 'seller',
        ]);
        $order = Order::query()->sole();

        $row = SaleRow::allOf(sales: Order::query(), period: "'03' as month")->sole();

        self::assertSame('03', $row['month']);
        self::assertGreaterThan(10, count($row->getAttributes()));
        foreach (array_diff_key($row->getAttributes(), ['month' => true]) as $column => $value) {
            self::assertSame($order->{$column}, $value, $column);
        }
    }

    public function test_the_list_of_currencies_is_read_once_and_again_after_a_currency_is_saved(): void
    {
        $currency = Currency::query()->forceCreate(['name' => 'Test dinar', 'code' => 'TDN', 'symbol' => 'TDN', 'exchange_rate' => 1, 'status' => 1]);
        self::assertTrue(getActiveCurrencies()->contains('code', 'TDN'));

        DB::enableQueryLog();
        getActiveCurrencies();
        self::assertSame([], DB::getQueryLog());

        $currency->update(['status' => 0]);
        self::assertFalse(getActiveCurrencies()->contains('code', 'TDN'));
    }
}

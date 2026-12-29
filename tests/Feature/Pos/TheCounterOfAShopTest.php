<?php

namespace Tests\Feature\Pos;

use App\Services\Pos\CounterOfAShop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The head of a shop's till: the shelves the shop has goods on, and the sales of its counter since midnight. */
class TheCounterOfAShopTest extends PosTillTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('orders', static function (Blueprint $table): void {
            foreach (['currency_code', 'currency_rate'] as $column) {
                Schema::hasColumn('orders', $column) || $table->string($column)->nullable();
            }
        });
    }

    public function test_a_shelf_stands_only_where_the_shop_sells_something_of_this_kind(): void
    {
        $this->shelfProduct(id: 1, stock: 5, till: self::VENDOR_TILL);
        $this->shelfProduct(id: 2, stock: 5, till: self::ADMIN_TILL);
        $this->shelfProduct(id: 3, stock: 5, till: self::VENDOR_TILL, productType: 'digital');
        foreach ([1 => 11, 2 => 12, 3 => 13] as $product => $category) {
            DB::table('products')->where('id', $product)->update(['category_id' => $category, 'status' => 1, 'request_status' => 1]);
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'digital_product'], ['value' => '1']);
        clearWebConfigCacheKeys();
        $categories = collect([11, 12, 13, 14])->map(static fn (int $id): array => ['id' => $id]);

        $this->assertSame([11], $this->counter()->shelves(sellerId: self::SELLER_ID, kind: 'physical', categories: $categories)->pluck('id')->all());
        $this->assertSame([13], $this->counter()->shelves(sellerId: self::SELLER_ID, kind: 'digital', categories: $categories)->pluck('id')->all());
    }

    public function test_the_day_counts_the_sales_of_this_counter_and_keeps_the_money_of_two_countries_apart(): void
    {
        $this->sale(amount: 10, currency: 'SAR');
        $this->sale(amount: 15, currency: 'SAR');
        $this->sale(amount: 7, currency: 'AED');
        $this->sale(amount: 100, currency: 'SAR', but: ['order_status' => 'canceled']);
        $this->sale(amount: 100, currency: 'SAR', but: ['order_status' => 'returned']);
        $this->sale(amount: 100, currency: 'SAR', but: ['order_type' => 'default_type']);
        $this->sale(amount: 100, currency: 'SAR', but: ['seller_id' => self::SELLER_ID + 1]);
        $this->sale(amount: 100, currency: 'SAR', but: ['seller_is' => 'admin']);
        $this->sale(amount: 100, currency: 'SAR', but: ['created_at' => now()->subDay()]);

        $day = $this->counter()->soldToday(sellerId: self::SELLER_ID);

        $this->assertSame(3, $day['many']);
        $this->assertCount(2, $day['sums']);
        $this->assertStringContainsString('25', implode(' ', $day['sums']));
        $this->assertStringContainsString('7', implode(' ', $day['sums']));
        $this->assertStringNotContainsString('32', implode(' ', $day['sums']));
    }

    public function test_a_day_without_a_sale_has_no_sum(): void
    {
        $this->assertSame(['many' => 0, 'sums' => []], $this->counter()->soldToday(sellerId: self::SELLER_ID));
    }

    private function counter(): CounterOfAShop
    {
        return app(CounterOfAShop::class);
    }

    private function sale(float $amount, string $currency, array $but = []): void
    {
        DB::table('orders')->insert([
            'id' => DB::table('orders')->max('id') + 1, 'seller_is' => 'seller', 'seller_id' => self::SELLER_ID, 'order_type' => 'POS', 'order_status' => 'delivered', 'order_amount' => $amount,
            'currency_code' => $currency, 'currency_rate' => 1, 'created_at' => now(), 'updated_at' => now(), ...$but,
        ]);
    }
}

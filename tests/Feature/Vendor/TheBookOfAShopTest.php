<?php

namespace Tests\Feature\Vendor;

use App\Contracts\Repositories\OrderTransactionRepositoryInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The book of a shop: its sums are those of the lines under them, and one currency is never added to another. */
class TheBookOfAShopTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table) {
            $table->id();
            foreach (['seller_id', 'order_id', 'customer_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            foreach (['order_amount', 'seller_amount', 'admin_commission', 'delivery_charge', 'tax', 'currency_rate'] as $column) {
                $table->decimal($column, 24, 8)->default(0);
            }
            foreach (['seller_is', 'status', 'transaction_id', 'currency_code'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        $this->write(sellerId: 1, currency: 'SAR', amount: 100, status: 'disburse', on: '2026-05-01 10:00:00');
        $this->write(sellerId: 1, currency: 'SAR', amount: 50, status: 'hold', on: '2026-05-20 23:59:59');
        $this->write(sellerId: 1, currency: 'KWD', amount: 7.5, status: 'disburse', on: '2026-05-02 10:00:00');
        $this->write(sellerId: 2, currency: 'SAR', amount: 900, status: 'disburse', on: '2026-05-02 10:00:00');
    }

    public function test_every_currency_is_summed_alone_and_the_one_with_the_most_sales_comes_first(): void
    {
        $this->assertSame([['SAR', 2, 150.0, 135.0], ['KWD', 1, 7.5, 6.75]], $this->sums());
    }

    public function test_the_sums_and_the_lines_are_narrowed_by_the_same_status_and_the_same_days(): void
    {
        $asked = ['status' => 'hold', 'created_between' => [now()->parse('2026-05-10')->startOfDay(), now()->parse('2026-05-20')->endOfDay()]];

        $this->assertSame([['SAR', 1, 50.0, 45.0]], $this->sums(filters: $asked));
        $this->assertSame([50.0], $this->book()->getListWhere(filters: ['seller_id' => 1] + $asked, dataLimit: 'all')->pluck('order_amount')->all());
    }

    public function test_a_book_without_a_line_has_no_page(): void
    {
        $this->assertSame([], $this->sums(filters: ['created_between' => ['2025-01-01', '2025-01-02']]));
        Schema::table('order_transactions', fn (Blueprint $table) => $table->dropColumn(['currency_code', 'currency_rate']));
        $this->assertSame([], $this->sums(filters: ['status' => 'refused']), 'a server whose lines do not say their currency yet');
        $this->assertSame([[null, 3, 157.5, 141.75]], $this->sums());
    }

    private function book(): OrderTransactionRepositoryInterface
    {
        return app(OrderTransactionRepositoryInterface::class);
    }

    private function sums(array $filters = []): array
    {
        return $this->book()->getSumsByCurrency(filters: ['seller_id' => 1] + $filters)
            ->map(fn (object $sum): array => [$sum->currency_code ?? null, (int) $sum->sales, (float) $sum->order_amount, (float) $sum->seller_amount])->all();
    }

    private function write(int $sellerId, string $currency, float $amount, string $status, string $on): void
    {
        DB::table('order_transactions')->insert([
            'seller_id' => $sellerId, 'seller_is' => 'seller', 'currency_code' => $currency, 'currency_rate' => 1, 'status' => $status,
            'order_amount' => $amount, 'seller_amount' => $amount * .9, 'admin_commission' => $amount * .1, 'created_at' => $on,
        ]);
    }
}

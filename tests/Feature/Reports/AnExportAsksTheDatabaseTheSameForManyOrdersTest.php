<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Vendor\Order\OrderController;
use App\Models\Seller;
use App\Models\Shop;
use App\Services\Admin\Reports\TransactionReportService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsATransactionReportRow;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * A sheet of 1,280 orders asked the database 5,136 questions: the lines of every order twice, and the coupon of every settlement. A sheet asks for
 * the lines of all its orders together, and for a coupon once.
 */
final class AnExportAsksTheDatabaseTheSameForManyOrdersTest extends TestCase
{
    use BuildsATransactionReportRow;
    use BuildsSellerMarketWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSellerMarketWorld();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerMarketWorld();
        parent::tearDown();
    }

    public function test_the_sheet_of_orders_reads_the_lines_of_all_its_orders_together(): void
    {
        $this->actingAs(Seller::find(self::SELLER), 'seller');
        Excel::fake();
        $few = $this->questionsAbout('order_details', fn () => $this->sheetOfOrders());

        foreach (range(500, 519) as $id) {
            $this->insertSellerMarketOrder(id: $id, sellerId: self::SELLER, country: 'SA', currency: 'SAR');
        }
        $many = $this->questionsAbout('order_details', fn () => $this->sheetOfOrders());

        $this->assertGreaterThan(0, $few);
        $this->assertSame($few, $many);
    }

    public function test_the_rows_of_the_transaction_report_ask_for_a_coupon_once(): void
    {
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'The in-house shop']), CACHE_FOR_3_HOURS);
        Schema::dropIfExists('coupons');
        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('coupon_type')->nullable();
            $table->string('coupon_bearer')->default('inhouse');
        });
        DB::table('coupons')->insert([
            ['code' => 'EID10', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'inhouse'],
            ['code' => 'SHOP5', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'seller'],
        ]);
        $transactions = collect(['EID10', 'SHOP5', 'EID10', 'GONE', 'EID10', 'GONE', ''])->map(function (string $code, int $place) {
            $transaction = $this->aTransaction(
                transaction: ['id' => $place + 1, 'order_id' => $place + 1],
                order: ['id' => $place + 1, 'coupon_code' => $code, 'discount_type' => 'coupon_discount', 'discount_amount' => 10],
            );
            $transaction->order->unsetRelation('coupon');

            return $transaction;
        });

        $asked = $this->questionsAbout('coupons', fn () => app(TransactionReportService::class)->getOrderTransactionListFormatedData($transactions));

        $this->assertSame(3, $asked);
        $this->assertSame(
            ['EID10', 'SHOP5', 'EID10', null, 'EID10', null, null],
            $transactions->map(static fn ($transaction) => $transaction->order->coupon?->code)->all(),
        );
    }

    private function sheetOfOrders(): void
    {
        app(OrderController::class)->exportList(Request::create('/vendor/orders/export-excel/all', 'GET'), 'all');
    }

    private function questionsAbout(string $table, callable $work): int
    {
        $asked = 0;
        $counting = true;
        Event::listen(QueryExecuted::class, static function (QueryExecuted $query) use ($table, &$asked, &$counting): void {
            $asked += (int) ($counting && preg_match('/from ["`]' . $table . '["`]/', $query->sql));
        });
        $work();
        $counting = false;

        return $asked;
    }
}

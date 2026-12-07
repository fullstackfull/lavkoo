<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Two deliveries settled at the same instant, against a real engine.
 *
 * The claim on the move to delivered stops ONE order being settled twice. It cannot help with two DIFFERENT orders: each settlement read
 * the wallet rows, worked the new totals out in PHP and wrote the whole figures back, so two deliveries of one shop -- or of two shops,
 * which share the platform's own row -- each computed from the same balance and one of the two credits was overwritten. No error, no
 * record: the money is simply not there afterwards.
 *
 * Both shapes are raced here, so what is measured is the fix against the defect in the same conditions: `deltas` is the settlement as it
 * is now, and `totals` reproduces the read-compute-write it replaced over the one column a shop's delivery credits.
 *
 * Needs a real MySQL or MariaDB — SQLite in memory is private to one process, so there is nothing to race.
 */
class SettlementConcurrencyTest extends TestCase
{
    use BuildsTheSettlementTables;
    use RestoresLanguageFiles;

    private const SHOP = 3;

    private const OTHER_SHOP = 4;

    private const ORDER = 100;

    private const SECOND_ORDER = 101;

    private const EARNED_BEFORE = 500.0;

    /** 100 ordered, 10 of commission, 5 of tax: what one delivery of these orders earns the shop. */
    private const EARNED_BY_A_DELIVERY = 95.0;

    private const COMMISSION = 10.0;

    private const HOLD_MICROSECONDS = 300000;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two settlements cannot race.');
        }

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Cache::flush();
        $this->dropTheWorld();
        $this->buildTheWorld();
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->dropTheWorld();
            $this->restoreLanguageFiles();
        }

        parent::tearDown();
    }

    public function test_two_deliveries_of_one_shop_settled_at_once_are_both_booked(): void
    {
        $this->placeOrder(self::SECOND_ORDER, self::SHOP);

        $reports = ConcurrentRunner::run('settlement.settle_a_delivery', [
            ['order_id' => self::ORDER, 'shape' => 'deltas', 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['order_id' => self::SECOND_ORDER, 'shape' => 'deltas', 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(
            self::EARNED_BEFORE + (2 * self::EARNED_BY_A_DELIVERY),
            $this->whatTheShopIsOwed(self::SHOP),
            'neither delivery carried the other away',
        );
        $this->assertSame(2 * self::COMMISSION, $this->theCommissionTaken(), 'the platform took its share of both');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /** Two shops, one platform wallet row: the contention is on the row both settlements add to. */
    public function test_two_deliveries_of_different_shops_at_once_both_pay_the_platform(): void
    {
        $this->placeOrder(self::SECOND_ORDER, self::OTHER_SHOP);

        $reports = ConcurrentRunner::run('settlement.settle_a_delivery', [
            ['order_id' => self::ORDER, 'shape' => 'deltas', 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['order_id' => self::SECOND_ORDER, 'shape' => 'deltas', 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(2 * self::COMMISSION, $this->theCommissionTaken(), 'the platform took its share of both');
        $this->assertSame(self::EARNED_BEFORE + self::EARNED_BY_A_DELIVERY, $this->whatTheShopIsOwed(self::SHOP));
        $this->assertSame(self::EARNED_BY_A_DELIVERY, $this->whatTheShopIsOwed(self::OTHER_SHOP));
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /**
     * The defect itself, measured rather than remembered: the same pair of deliveries through the read-compute-write this replaced
     * credits the shop for ONE of them.
     */
    public function test_the_read_and_write_it_replaced_loses_one_of_the_two_credits(): void
    {
        $this->placeOrder(self::SECOND_ORDER, self::SHOP);

        $reports = ConcurrentRunner::run('settlement.settle_a_delivery', [
            ['order_id' => self::ORDER, 'shape' => 'totals', 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['order_id' => self::SECOND_ORDER, 'shape' => 'totals', 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(
            self::EARNED_BEFORE + self::EARNED_BY_A_DELIVERY,
            $this->whatTheShopIsOwed(self::SHOP),
            'two deliveries, one credit: the second total was worked out from a balance the first had already moved',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    // ---- the world -------------------------------------------------------------------------------------------------------------------

    private function buildTheWorld(): void
    {
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('order_status')->default('pending');
            $table->string('payment_status')->default('unpaid');
            $table->string('payment_method')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->string('shipping_responsibility')->nullable();
            $table->string('coupon_code')->nullable();
            $table->string('coupon_discount_bearer')->nullable();
            $table->string('discount_type')->nullable();
            $table->string('free_delivery_bearer')->nullable();
            $table->boolean('is_shipping_free')->default(false);
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->decimal('discount_amount', 40, 20)->default(0);
            $table->decimal('extra_discount', 40, 20)->default(0);
            $table->decimal('refer_and_earn_discount', 40, 20)->default(0);
            $table->decimal('shipping_cost', 40, 20)->default(0);
            $table->decimal('total_tax_amount', 40, 20)->default(0);
            $table->decimal('edit_due_amount', 40, 20)->default(0);
            $table->decimal('edit_return_amount', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('order_details', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->integer('qty')->default(1);
            $table->decimal('price', 40, 20)->default(0);
            $table->decimal('discount', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('received_by')->nullable();
            $table->string('status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->string('delivered_by')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_earned', 40, 20)->default(0);
            $table->decimal('inhouse_earning', 40, 20)->default(0);
            $table->decimal('delivery_charge_earned', 40, 20)->default(0);
            $table->decimal('pending_amount', 40, 20)->default(0);
            $table->decimal('total_tax_collected', 40, 20)->default(0);
            $table->timestamps();
        });

        // `OrderDetail` loads its stored files with it, and the summary a settlement starts from reads the order's lines.
        Schema::create('storages', static function (Blueprint $table): void {
            $table->id();
            $table->string('data_type');
            $table->string('data_id', 100)->index();
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::create('shops', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('author_type')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        $this->createTheSettlementTables();

        DB::table('shops')->insert([
            ['id' => 2, 'seller_id' => self::SHOP, 'author_type' => 'vendor', 'name' => 'A shop', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'seller_id' => self::OTHER_SHOP, 'author_type' => 'vendor', 'name' => 'Another shop', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('seller_wallets')->insert([
            'seller_id' => self::SHOP, 'total_earning' => self::EARNED_BEFORE, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->placeOrder(self::ORDER, self::SHOP);
    }

    private function dropTheWorld(): void
    {
        foreach (['order_edit_histories', 'transactions', 'seller_wallets', 'shops', 'storages', 'admin_wallets', 'order_transactions', 'order_details', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** One line of 100 with 5 of tax and 10 of commission, delivered by the platform so the shop's earning is one figure. */
    private function placeOrder(int $id, int $shopId): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => 1, 'order_status' => 'confirmed', 'payment_status' => 'paid',
            'payment_method' => 'cash_on_delivery', 'seller_id' => $shopId, 'seller_is' => 'seller',
            'shipping_responsibility' => 'inhouse_shipping', 'order_amount' => 100, 'admin_commission' => self::COMMISSION,
            'total_tax_amount' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('order_details')->insert([
            'order_id' => $id, 'product_id' => 1, 'seller_id' => $shopId, 'qty' => 1, 'price' => 100, 'discount' => 0, 'tax' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function whatTheShopIsOwed(int $shopId): float
    {
        return (float) DB::table('seller_wallets')->where('seller_id', $shopId)->value('total_earning');
    }

    private function theCommissionTaken(): float
    {
        return (float) DB::table('admin_wallets')->where('admin_id', 1)->value('commission_earned');
    }

    /**
     * @param list<array<string, mixed>> $reports
     * @return list<string> what went wrong in each worker that did not finish, or nothing
     */
    private function problemsOf(array $reports): array
    {
        $problems = [];
        foreach ($reports as $index => $report) {
            if (!($report['ok'] ?? false)) {
                $problems[] = "worker {$index}: " . (string) ($report['error'] ?? '?') . ' ' . (string) ($report['message'] ?? '');
            }
        }

        return $problems;
    }
}

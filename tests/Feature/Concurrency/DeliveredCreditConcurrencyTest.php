<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsDeliveryManWithdrawSchema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * One order marked delivered twice at the same instant, against a real engine.
 *
 * All six screens that mark an order delivered decided on a READ -- `if ($order->order_status == 'delivered') return` -- and then credited
 * the courier's wallet with a figure worked out in PHP from another unheld read. Two submissions sent together both pass that check before
 * either writes, so both credit: the charge paid twice, the cash at the door counted twice, and two `deliveryman_charge` rows standing
 * against one delivery. The sequential case is caught by the read; this one is not, which is why it needs an engine that can hold a row.
 *
 * The move to delivered is the claim now: one conditional UPDATE of `orders.order_status`, which exactly one worker wins. Both workers are
 * held between the read and the claim on purpose, so neither can be said to have merely run second.
 *
 * Needs a real MySQL or MariaDB — SQLite in memory is private to one process, so there is nothing to race.
 */
class DeliveredCreditConcurrencyTest extends TestCase
{
    use BuildsDeliveryManWithdrawSchema;
    use RestoresLanguageFiles;

    private const COURIER = 7;

    private const SELLER = 3;

    private const ORDER = 100;

    private const SECOND_ORDER = 101;

    private const CHARGE = 20.0;

    private const COLLECTED_AT_THE_DOOR = 300.0;

    private const EARNED_BEFORE = 500.0;

    private const HELD_BEFORE = 2000.0;

    private const HOLD_MICROSECONDS = 300000;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two deliveries cannot race.');
        }

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Cache::flush();
        $this->buildDeliveryManWithdrawSchema();
        $this->buildTheOrdersADeliveryPaysFor();
        $this->useSingleCurrency();

        DB::table('delivery_men')->insert([
            'id' => self::COURIER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'email' => 'rider@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => self::COURIER, 'current_balance' => self::EARNED_BEFORE, 'cash_in_hand' => self::HELD_BEFORE,
            'pending_withdraw' => 0, 'total_withdraw' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->placeOrder(self::ORDER);
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            Schema::dropIfExists('orders');
            $this->dropDeliveryManWithdrawTables();
            $this->restoreLanguageFiles();
        }

        parent::tearDown();
    }

    private function buildTheOrdersADeliveryPaysFor(): void
    {
        Schema::dropIfExists('orders');
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('payment_method')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('deliveryman_charge', 40, 20)->default(0);
            $table->timestamps();
        });
    }

    private function placeOrder(int $id): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'order_status' => 'confirmed', 'payment_method' => 'cash_on_delivery', 'delivery_man_id' => self::COURIER,
            'order_amount' => self::COLLECTED_AT_THE_DOOR, 'deliveryman_charge' => self::CHARGE,
            'created_at' => now(), 'updated_at' => now(),
        ]);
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

    /** @param list<array<string, mixed>> $reports @return list<string> */
    private function outcomesOf(array $reports): array
    {
        $outcomes = array_map(static fn (array $report): string => (string) ($report['result']['delivery'] ?? '?'), $reports);
        sort($outcomes);

        return $outcomes;
    }

    /** @return array{earned: float, held: float, rows: int, filed: float} */
    private function theCouriersBooks(): array
    {
        $rows = DB::table('delivery_man_transactions')
            ->where(['delivery_man_id' => self::COURIER, 'transaction_type' => 'deliveryman_charge']);
        $wallet = DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->first();

        return [
            'earned' => (float) $wallet->current_balance,
            'held' => (float) $wallet->cash_in_hand,
            'rows' => $rows->count(),
            'filed' => (float) $rows->sum('credit'),
        ];
    }

    public function test_one_order_delivered_twice_at_once_pays_the_courier_once(): void
    {
        $reports = ConcurrentRunner::run('delivered_order.deliver_and_pay_courier', [
            ['order_id' => self::ORDER, 'seller_id' => self::SELLER, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['order_id' => self::ORDER, 'seller_id' => self::SELLER, 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(['already_delivered', 'paid'], $this->outcomesOf($reports), 'one delivery claimed the move and the other was told it was made');
        $this->assertSame(
            [
                'earned' => self::EARNED_BEFORE + self::CHARGE,
                'held' => self::HELD_BEFORE + self::COLLECTED_AT_THE_DOOR,
                'rows' => 1,
                'filed' => self::CHARGE,
            ],
            $this->theCouriersBooks(),
            'the courier was paid for one delivery, and the books say so once',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /**
     * The claim refuses a second delivery of ONE order; the wallet's row lock must not refuse a second delivery of ANOTHER. Both credits
     * land, and neither is worked out from a balance the other has already moved -- which is what the `+=` in PHP could not promise.
     */
    public function test_two_different_deliveries_at_once_are_both_paid(): void
    {
        $this->placeOrder(self::SECOND_ORDER);

        $reports = ConcurrentRunner::run('delivered_order.deliver_and_pay_courier', [
            ['order_id' => self::ORDER, 'seller_id' => self::SELLER, 'wallet_hold_microseconds' => self::HOLD_MICROSECONDS],
            ['order_id' => self::SECOND_ORDER, 'seller_id' => self::SELLER, 'wallet_hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(['paid', 'paid'], $this->outcomesOf($reports), 'two different deliveries both pay');
        $this->assertSame(
            [
                'earned' => self::EARNED_BEFORE + (2 * self::CHARGE),
                'held' => self::HELD_BEFORE + (2 * self::COLLECTED_AT_THE_DOOR),
                'rows' => 2,
                'filed' => 2 * self::CHARGE,
            ],
            $this->theCouriersBooks(),
            'neither credit carried the other away',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    public function test_the_order_is_left_delivered_whichever_worker_won(): void
    {
        ConcurrentRunner::run('delivered_order.deliver_and_pay_courier', [
            ['order_id' => self::ORDER, 'seller_id' => self::SELLER, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['order_id' => self::ORDER, 'seller_id' => self::SELLER, 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);

        $this->assertSame('delivered', DB::table('orders')->where('id', self::ORDER)->value('order_status'));
    }
}

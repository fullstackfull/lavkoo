<?php

namespace Tests\Feature\Concurrency;

use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * The same admin money or points action sent by several processes at the same instant, on a real MySQL or MariaDB.
 *
 * Each flow USED TO check a status, flag or reference and then write, with nothing holding the check, and these tests were written
 * to assert the outcome a fix must give -- one credit, one debit, one ledger row -- while being skipped until a fix existed. The
 * fix exists: `App\Services\Refund\RefundClaims` holds the four claims, each a conditional UPDATE that one process wins before
 * any money moves, merged to main at 287ae061. So these four are not pending tests of an unfixed defect; they are the proof of
 * the claims, and they pass.
 *
 * WHERE THEY HAVE PASSED, since a race proven on one engine is not proven on another:
 *
 *   - MySQL 8.0 and MariaDB 11.4.2, the two CI engines, in the `concurrency` group -- run 737 (47310119378), jobs 144964639854
 *     and 144964639921, 768 tests and 4,281/4,283 assertions each, the single skip unrelated (the installation dump is not in a
 *     CI checkout). That job sets EXPECT_DB_DRIVER=mysql, which makes `ConcurrentRunner::available()` ASSERT rather than skip,
 *     so a job that fell back to SQLite fails instead of reporting four green skips.
 *   - MariaDB 10.11.14, locally, 2026-12-04: 4 tests, 16 assertions, 25.5s. A third engine matters here and is not padding --
 *     `InvoiceNumberAllocator` exists because MariaDB 11.4.2 failed a gap-lock retry that 10.11.14 passed eight times, so these
 *     two MariaDB versions are not one engine for the purposes of a lock.
 *
 * What the platform SHOULD do in cases the claims make single-shot but whose intended behaviour is a business choice -- an automatic
 * refund of an admin-cancelled non-POS wallet-paid order, the points floor, the vendor-panel return credit -- was the owner's decision
 * E-13 (RF-01 to RF-11, LO-04) and no test here waits on it. The first of them has been answered, option C, and ships off
 * (docs/gcc/DECISIONS.md, financial decision 3), so its race is below beside the POS one, under the rule that would pay it (e:331).
 *
 * And a cancellation meets the REFUND DESK, which is not two requests for one claim but two payments of one order under two claims of
 * their own. What decides that one is the order's row: whichever of the two takes it first is seen by the other. Both orders are arranged
 * at a meeting point rather than left to the scheduler, and so is a move that makes an order live while its cancellation is paying. The desk
 * in them is the admin's own screen, the one that pays.
 *
 * The sequential halves run on SQLite in tests/Feature/Refund/RefundSequentialGuardCharacterizationTest.php. A skip from
 * `setUp()` below means only that this run has no real engine: SQLite in memory is private to one process, so a race against it
 * would prove nothing rather than prove the claims hold.
 */
class RefundConcurrencyTest extends TestCase
{
    private const WRITERS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        RefundFlows::dropTables();
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            RefundFlows::dropTables();
        }
        parent::tearDown();
    }

    /** RF-01: the refund is claimed by one conditional UPDATE before anything is paid, so only one of four requests pays it. */
    public function test_simultaneous_refunded_statuses_credit_the_wallet_and_debit_the_points_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();

        $reports = $this->race('refunds.mark_refunded', []);

        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->count());
        $this->assertSame(1, DB::table('loyalty_point_transactions')->where('transaction_type', 'refund_order')->count());
        $this->assertSame(1, DB::table('refund_transactions')->count());
        $this->assertSame(1, count(array_filter($reports, fn (array $report): bool => $report['result'] === true)));
    }

    /** RF-03: the return amount is claimed by zeroing it before the credit, so of four submissions one pays. */
    public function test_simultaneous_return_amount_submissions_credit_the_wallet_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: RefundFlows::RETURN_AMOUNT);

        $this->race('refunds.return_amount_to_wallet', ['amount' => RefundFlows::storedReturnAmount()]);

        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'return_order_amount_by_admin')->count());
        $this->assertEqualsWithDelta(RefundFlows::RETURN_AMOUNT, (float) DB::table('users')->where('id', RefundFlows::CUSTOMER_ID)->value('wallet_balance'), 0.0001);
    }

    /** RF-04: the move to `canceled` is the claim, so of four cancels arriving together one refunds and the others find nothing to claim. */
    public function test_simultaneous_pos_cancels_credit_the_wallet_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: 'POS', paymentMethod: 'wallet');

        $this->race('refunds.change_order_status', ['status' => 'canceled']);

        $this->assertSame(1, DB::table('wallet_transactions')->where('reference', 'pos_order_cancel_' . RefundFlows::ORDER_ID)->count());
    }

    /** e:331: the same four cancels of an order a checkout took from the wallet, under the option that gives it back. */
    public function test_simultaneous_cancels_of_a_wallet_order_from_a_checkout_give_its_debit_back_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', paymentMethod: 'pay_by_wallet');

        $this->race('refunds.change_order_status', ['status' => 'canceled', 'rule' => WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY]);

        $this->assertSame(['order_cancel_' . RefundFlows::ORDER_ID], DB::table('wallet_transactions')->pluck('reference')->all());
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }

    /** @return array<string, array{0: array<string, string>, 1: string, 2: string}> the order as it was paid, the rule, and its reference */
    public static function ordersACancellationPaysBack(): array
    {
        return [
            'a counter sale, as shipped' => [
                ['orderType' => 'POS', 'paymentMethod' => 'wallet'],
                WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY,
                'pos_order_cancel_' . RefundFlows::ORDER_ID,
            ],
            'an order from a checkout, under option C' => [
                ['paymentMethod' => 'pay_by_wallet'],
                WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY,
                'order_cancel_' . RefundFlows::ORDER_ID,
            ],
        ];
    }

    /**
     * The desk arrives while a cancellation has paid and has not committed. It waits for the row, finds the credit and refuses; one that
     * looked without taking the row would be told that nothing had been given back, and would give it back again.
     *
     * @param array<string, string> $paid
     */
    #[DataProvider('ordersACancellationPaysBack')]
    public function test_the_desk_that_comes_second_pays_nothing(array $paid, string $rule, string $reference): void
    {
        RefundFlows::seedOrderLine(...['orderStatus' => 'confirmed', 'sellerId' => 1] + $paid);
        RefundFlows::seedRefundRequest();

        [, $desk] = $this->meet(
            ['op' => 'refunds.cancel_while_another_arrives', 'rule' => $rule],
            ['op' => 'refunds.mark_refunded_after_a_cancellation'],
        );

        $this->assertFalse($desk['result'], 'the desk was refused');
        $this->assertSame([$reference], DB::table('wallet_transactions')->pluck('reference')->all());
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'paid once between the two of them');
        $this->assertSame('approved', DB::table('refund_requests')->value('status'), 'and the request is not marked paid');
        $this->assertSame(0, DB::table('refund_transactions')->count());
    }

    /**
     * The other way round: the cancellation arrives while the desk holds the order and has not paid. The claim waits for the row, and what
     * the desk gave back is read after the claim, so there is nothing left for the cancellation to pay.
     *
     * @param array<string, string> $paid
     */
    #[DataProvider('ordersACancellationPaysBack')]
    public function test_the_cancellation_that_comes_second_pays_nothing(array $paid, string $rule): void
    {
        RefundFlows::seedOrderLine(...['orderStatus' => 'confirmed', 'sellerId' => 1] + $paid);
        RefundFlows::seedRefundRequest();

        [$desk] = $this->meet(
            ['op' => 'refunds.mark_refunded_while_a_cancellation_arrives'],
            ['op' => 'refunds.cancel_after_the_desk_took_the_order', 'rule' => $rule],
        );

        $this->assertTrue($desk['result'], 'the desk was first and paid');
        $this->assertSame('refunded', DB::table('refund_requests')->value('status'));
        $this->assertSame('canceled', DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('order_status'));
        $this->assertSame(1, DB::table('wallet_transactions')->count());
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'paid once between the two of them');
    }

    /**
     * A panel that read the order while it was live moves it on after a cancellation has paid. The question whether it may was answered from
     * that reading, so the claim is what has to refuse it: the customer must not end up with the goods and the money.
     */
    #[DataProvider('ordersACancellationPaysBack')]
    public function test_an_order_paid_back_in_the_meantime_is_not_moved_on(array $paid, string $rule): void
    {
        RefundFlows::seedOrderLine(...['orderStatus' => 'pending'] + $paid);

        $this->meet(
            ['op' => 'refunds.cancel_while_another_arrives', 'rule' => $rule],
            ['op' => 'refunds.confirm_after_a_cancellation', 'rule' => $rule],
        );

        $this->assertSame('canceled', DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('order_status'));
        $this->assertSame(1, DB::table('wallet_transactions')->count());
    }

    /** IDEM-08: the reward is claimed before its points are credited, so four deliveries of one order credit them once. */
    public function test_simultaneous_delivered_statuses_credit_the_order_points_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed');

        $this->race('refunds.change_order_status', ['status' => 'delivered']);

        $this->assertSame(1, DB::table('loyalty_point_transactions')->where('transaction_type', 'order_place')->count());
    }

    /**
     * Two processes that do different things to one order, in the order their meeting point puts them in.
     *
     * @return list<array<string, mixed>>
     */
    private function meet(array $first, array $second): array
    {
        $reports = ConcurrentRunner::run('refunds.change_order_status', [$first, $second]);

        $this->assertSame([], array_values(array_filter($reports, fn (array $report): bool => !$report['ok'])), 'a worker failed');

        return $reports;
    }

    /** @return list<array<string, mixed>> */
    private function race(string $operation, array $args): array
    {
        $reports = ConcurrentRunner::run($operation, array_fill(0, self::WRITERS, $args));

        $this->assertSame([], array_values(array_filter($reports, fn (array $report): bool => !$report['ok'])), 'a worker failed');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the requests did not overlap, so the test proves nothing');

        return $reports;
    }
}

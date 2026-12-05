<?php

namespace Tests\Feature\Concurrency;

use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\WalletTopUpRegister;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * Six DIFFERENT top-up payments handed over at the same instant, against a real engine.
 *
 * **This is the other shape of the same question, and it is the one that was never asked.**
 * `WalletTopUpConcurrencyTest` hands ONE payment to six processes, so the six write the SAME key into the register's
 * unique index: five of them are a duplicate, which is what `INSERT IGNORE` is for, and the test proves the wallet is
 * credited once. Nothing had handed over six DIFFERENT payments at once -- six distinct keys into ONE index's gap --
 * and that is a different thing from a duplicate: `INSERT IGNORE` of a row that is NOT there leaves the gap of the
 * unique key locked until the statement commits, so processes inserting neighbouring keys into one gap form a lock
 * cycle and InnoDB answers the victim `1213 Deadlock` rather than ignoring it.
 *
 * That is not a hypothesis. It is what `insert into inventory_pools` did under four concurrent buyers
 * (`CountryPoolPublishTest`, CI run 46768518497 job 143075778042, and two runs in seven locally), where the method's
 * own docblock had ruled it out in the same words -- "the one that loses is ignored". Six bare `insertOrIgnore` calls
 * on uniquely-keyed tables are left in this tree after that fix, and the two on a money path are this register and the
 * gateway-confirmation one. So they are measured here rather than reasoned about, because the reasoning is exactly what
 * was wrong last time.
 *
 * What a pass means: six payments, six ledger rows, six register rows, every process reporting ok. A deadlock would
 * show as a process whose report is not ok, with 40001 in its message -- the way the pool defect showed.
 */
class ADifferentPaymentEachIsNotADeadlockTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    /** Six at once, the same number the sibling suite hands one payment to. */
    private const PAYMENTS = 6;

    private const AMOUNT = 100.0;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, and its gap locks are not InnoDB\'s.');
        }

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
    }

    public function test_six_different_payments_handed_over_at_once_are_all_credited_and_none_deadlocks(): void
    {
        $payloads = [];
        $customers = [];
        for ($index = 0; $index < self::PAYMENTS; $index++) {
            $customer = $this->aCustomer(balance: 0);
            $customers[] = $customer;
            $payloads[] = ['payment_request' => $this->aPaidTopUp(customer: $customer, amount: self::AMOUNT)->id];
        }

        $reports = ConcurrentRunner::run('wallet.hand_over_top_up', $payloads);

        $this->assertCount(self::PAYMENTS, array_unique(array_column($reports, 'pid')), 'six different processes');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');

        foreach ($reports as $index => $report) {
            $this->assertTrue(
                $report['ok'],
                "process {$index} failed, and a 40001 here is the gap-lock deadlock this suite exists to catch: " . ($report['message'] ?? ''),
            );
        }

        $this->assertSame(self::PAYMENTS, DB::table('wallet_transactions')->count(), 'one ledger row per payment');
        $this->assertSame(self::PAYMENTS, DB::table(WalletTopUpRegister::TABLE)->count(), 'one register row per payment');

        foreach ($customers as $customer) {
            $this->assertSame(self::AMOUNT, $this->walletBalanceOf($customer), 'each customer was credited their own top-up and nobody else\'s');
        }
    }

    /**
     * The second money register, measured the same way, and its key is the interesting one.
     *
     * `wallet_top_ups` is keyed on a char(36) UUID, so six concurrent inserts land six RANDOM places in the index and
     * rarely share a gap -- which is a reason the case above passes rather than a proof that the hazard is absent.
     * `gateway_confirmations` is keyed on (gateway, reference), and six confirmations of six different payments from ONE
     * gateway share that prefix, so their index entries ARE neighbours. That is the shape `inventory_pools` had: a small
     * composite key whose concurrent values are adjacent.
     */
    public function test_six_different_references_of_one_gateway_claimed_at_once_do_not_deadlock(): void
    {
        $this->installTheConfirmationRegister();

        $payloads = [];
        for ($index = 0; $index < self::PAYMENTS; $index++) {
            $payment = $this->aPaidTopUp(customer: $this->aCustomer(balance: 0), amount: self::AMOUNT);
            // Sequential references on ONE gateway: neighbours in the index, which is the whole point of the case.
            $payloads[] = ['gateway' => 'ssl_commerz', 'reference' => 'TXN-ADJACENT-' . $index, 'payment_request' => $payment->id];
        }

        $reports = ConcurrentRunner::run('wallet.claim_a_gateway_reference', $payloads);

        $this->assertCount(self::PAYMENTS, array_unique(array_column($reports, 'pid')), 'six different processes');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');

        foreach ($reports as $index => $report) {
            $this->assertTrue(
                $report['ok'],
                "process {$index} failed, and a 40001 here is the gap-lock deadlock this suite exists to catch: " . ($report['message'] ?? ''),
            );
        }

        $this->assertSame(self::PAYMENTS, DB::table(GatewayConfirmations::TABLE)->count(), 'one claim per reference, and none lost to a deadlock');
    }

    /**
     * **The case that actually matters, and the two above are its control.**
     *
     * A lone `INSERT IGNORE` can only deadlock against another lone one, which needs them to insert in opposite orders
     * and is hard to arrange with one statement each -- so the two cases above passing says less than it looks.
     * `SettlesAConfirmedPayment::settle` is what production runs and is a different thing: the claim is made INSIDE a
     * transaction that then UPDATEs `payment_requests`, so each process holds the confirmation index's gap lock while it
     * goes on to take a row lock. Two of those on two ADJACENT references is the shape a cycle closes around, and it is
     * the shape `inventory_pools` deadlocked in under four buyers.
     *
     * Six payments of one gateway, six sequential references, settled at the same instant: six settlements, six claims,
     * six payments marked paid, and no 40001.
     */
    public function test_six_confirmed_payments_settled_at_once_through_the_real_service_do_not_deadlock(): void
    {
        $this->installTheConfirmationRegister();

        $payloads = [];
        $payments = [];
        for ($index = 0; $index < self::PAYMENTS; $index++) {
            $payment = $this->aPaidTopUp(customer: $this->aCustomer(balance: 0), amount: self::AMOUNT);
            // The service settles a payment that is NOT yet paid, which is the state a gateway's callback finds it in.
            DB::table('payment_requests')->where('id', $payment->id)->update(['is_paid' => 0, 'payment_method' => 'ssl_commerz']);
            $payments[] = $payment->id;
            $payloads[] = [
                'gateway' => 'ssl_commerz',
                'reference' => 'TXN-SETTLE-' . $index,
                'payment_request' => $payment->id,
                'minor_units' => (int) round(self::AMOUNT * 100),
                'currency' => 'SAR',
            ];
        }

        $reports = ConcurrentRunner::run('wallet.settle_a_confirmed_payment', $payloads);

        $this->assertCount(self::PAYMENTS, array_unique(array_column($reports, 'pid')), 'six different processes');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');

        foreach ($reports as $index => $report) {
            $this->assertTrue(
                $report['ok'],
                "process {$index} failed, and a 40001 here is the gap-lock deadlock this suite exists to catch: " . ($report['message'] ?? ''),
            );
            $this->assertSame('settled', $report['result'] ?? null, "process {$index} settled nothing, so this case proves nothing about its locks");
        }

        $this->assertSame(self::PAYMENTS, DB::table(GatewayConfirmations::TABLE)->count(), 'one claim per reference');
        $this->assertSame(self::PAYMENTS, DB::table('payment_requests')->whereIn('id', $payments)->where('is_paid', 1)->count(), 'every payment was marked paid by its own settlement');
    }
}

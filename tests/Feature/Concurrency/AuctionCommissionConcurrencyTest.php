<?php

namespace Tests\Feature\Concurrency;

use App\Services\Payments\AuctionCommissionRegister;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\StandsInForTheAuctionAddon;
use Tests\TestCase;

/**
 * The commission of one auction product, paid by six processes at the same instant, against a real MySQL (axis-e:305).
 *
 * What holds them apart is the row of the product, which the real hook locks before it asks the register; SQLite in memory is private to one process and
 * cannot show it. Six reports of one payment leave one credit and nothing to pay back. Six payments leave one credit and five to pay back. Six products
 * paid at once are six credits, none of them lost and none of them refused by the database.
 */
class AuctionCommissionConcurrencyTest extends TestCase
{
    use StandsInForTheAuctionAddon;

    private const PROCESSES = 6;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->buildTheAuctionTables();
        $this->receiptsMigration()->up();
        $this->publishTheAuctionAddon();
    }

    protected function tearDown(): void
    {
        $this->withdrawTheAuctionAddon();
        $this->dropTheAuctionTables();

        parent::tearDown();
    }

    public function test_six_reports_of_one_payment_credit_one_commission(): void
    {
        $payment = $this->aPaymentOfTheCommission(auctionProductId: $this->anAuctionProduct(), reference: 'ref-1')->id;

        $this->handOverAtTheSameInstant(payments: array_fill(0, self::PROCESSES, $payment));

        $this->assertSame(112.5, $this->commissionEarned());
        $this->assertSame(['settled' => 1], $this->receiptsByState());
    }

    public function test_six_payments_credit_one_commission_and_leave_five_to_pay_back(): void
    {
        $product = $this->anAuctionProduct();
        $payments = array_map(fn (int $number): string => $this->aPaymentOfTheCommission(auctionProductId: $product, reference: "ref-{$number}")->id, range(1, self::PROCESSES));

        $this->handOverAtTheSameInstant(payments: $payments);

        $this->assertSame(112.5, $this->commissionEarned());
        $this->assertSame(['paid_again' => self::PROCESSES - 1, 'settled' => 1], $this->receiptsByState());
    }

    public function test_six_products_paid_at_once_are_six_commissions(): void
    {
        $payments = array_map(fn (int $number): string => $this->aPaymentOfTheCommission($this->anAuctionProduct(), "ref-{$number}")->id, range(1, self::PROCESSES));

        $this->handOverAtTheSameInstant(payments: $payments);

        $this->assertSame(100 + 12.5 * self::PROCESSES, $this->commissionEarned());
        $this->assertSame(['settled' => self::PROCESSES], $this->receiptsByState());
    }

    /** @param list<string> $payments */
    private function handOverAtTheSameInstant(array $payments): void
    {
        $reports = ConcurrentRunner::run('auction.hand_over_commission', array_map(
            fn (string $payment): array => ['payment_request' => $payment, 'installation' => $this->installation],
            $payments,
        ));

        $this->assertCount(self::PROCESSES, array_unique(array_column($reports, 'pid')), 'six different processes');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes ran at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} failed: " . ($report['message'] ?? ''));
        }
    }

    private function commissionEarned(): float
    {
        return (float) DB::table('admin_wallets')->where('admin_id', 1)->value('commission_earned');
    }

    /** @return array<string, int> */
    private function receiptsByState(): array
    {
        return DB::table(AuctionCommissionRegister::TABLE)->orderBy('state')->pluck('state')->countBy()->all();
    }
}

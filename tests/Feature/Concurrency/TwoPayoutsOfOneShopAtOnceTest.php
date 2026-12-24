<?php

namespace Tests\Feature\Concurrency;

use App\Models\VendorPayoutRequest;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * A shop that is paid twice at one instant, by two payouts or by a payout and a settlement, is given its money once.
 *
 * What may be withdrawn is read, compared with the amount and then reserved. Two requests that read before either of them had reserved both passed, and the
 * account went below nothing by the second amount. Needs a real engine: SQLite in memory is private to one process, so the file skips there.
 */
class TwoPayoutsOfOneShopAtOnceTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use BuildsWalletAndVendorLedgerSchema;
    use WritesSellerLedger;

    private const EARNED = 400.0;

    private const ASKED = 300.0;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->buildSellerLedgerWorld();
        DB::table('sellers')->insert(['id' => self::SELLER, 'status' => 'approved']);
    }

    /** @return array<string, array{bool}> */
    public static function switchPositions(): array
    {
        return ['the switch off, as shipped' => [false], 'chains kept apart' => [true]];
    }

    #[DataProvider('switchPositions')]
    public function test_two_requests_for_the_same_money_at_one_instant_reserve_it_once(bool $chainsApart): void
    {
        $this->earning(self::EARNED, 'SAR');

        $request = ['seller_id' => self::SELLER, 'amount' => self::ASKED, 'hold_microseconds' => 700_000, 'chains_apart' => $chainsApart];
        $reports = ConcurrentRunner::run('seller_payout.request', [$request, $request]);

        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} failed: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the two requests did not overlap');
        $this->assertEqualsCanonicalizing([null, 'amount_exceeds_available_balance'], array_column(array_column($reports, 'result'), 'reason'));
        $this->assertSame(1, VendorPayoutRequest::query()->count());
        $this->assertSame(self::EARNED - self::ASKED, app(VendorLedger::class)->withdrawable(sellerId: self::SELLER));
    }

    /** The other channel reads the same money. Whichever is first, the two together pay what was earned and no more. */
    public function test_a_settlement_and_a_payout_at_one_instant_pay_what_was_earned(): void
    {
        $this->createTheSettlementsTable();
        Schema::table('vendor_ledger_entries', static fn (Blueprint $table) => $table->unsignedBigInteger('settlement_id')->nullable());
        $this->earning(self::EARNED, 'SAR');

        $reports = ConcurrentRunner::run('seller_payout.request', [
            ['seller_id' => self::SELLER, 'amount' => self::ASKED, 'hold_microseconds' => 700_000],
            ['op' => 'seller_payout.settle', 'seller_id' => self::SELLER, 'delay_microseconds' => 300_000],
        ]);

        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} failed: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the two did not overlap');
        $asked = $reports[0]['result']['ok'] ? self::ASKED : 0.0;
        $this->assertSame(self::EARNED, $asked + $reports[1]['result']['net'], 'the payout took ' . $asked . ' and the settlement pays the rest');
    }
}

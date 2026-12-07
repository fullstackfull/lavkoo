<?php

namespace Tests\Feature\Security;

use App\Exceptions\AuditLineNotWrittenException;
use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Services\AuditLogger;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Every decision that moves a payout leaves a line, and every line says which market's money it was (G-14).
 *
 * Four of the five decisions already recorded themselves -- requested, approved, paid, failed, re-issued -- which is more than the recorded
 * gap for this criterion credited them with. **The one that recorded nothing was the REJECTION**, which is `releaseReservation()`: the
 * reject button's own action, and the method a failed-and-released payout goes through too. It moved the row out of its open state and
 * handed the reserved money back to available with nothing in the trail to say who decided it or why -- so of the five, the only one with
 * no trace was the one that gives money back.
 *
 * What NONE of them said was WHERE. Six markets share one trail, and a payout names no order, so the market is the SHOP'S:
 * `SellerMarketScope::soleMarketOfShop()`, whose rule is that a shop granted several markets or none belongs to no single one and is filed
 * under none rather than under the first found. While the market grants are switched off -- which is how the platform ships -- every shop
 * answers null, and that is the truth about a one-market platform rather than a gap here; the last market case pins it.
 *
 * And a line that CANNOT be written may now stop the money, for an operator who would rather refuse than pay untraceably:
 * `gcc.staff.sensitive_actions.money_required`, off as it ships, carried by `SensitiveAdminAction::performMoneyAction()` around each of the
 * four decisions that move a reservation.
 */
class EveryPayoutDecisionLeavesALineTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsSellerLedgerWorld;
    use RestoresLanguageFiles;

    private const SELLER = 3;

    private const AMOUNT = 400.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildSellerLedgerWorld();
        DB::table('sellers')->insert(['id' => self::SELLER, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->buildTheTrail();
        $this->buildTheMarketGrants();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerLedgerWorld();
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    /** The trail in the shape the platform has it, and then the migration that teaches it which market a line concerns. */
    private function buildTheTrail(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        DB::table('audit_logs')->delete();
        AuditLogger::forget();
    }

    /** The shop market grants, from their own migration, so the table a market is read out of is production's. */
    private function buildTheMarketGrants(): void
    {
        Schema::dropIfExists(SellerMarketScope::TABLE);
        (require database_path('migrations/2026_12_10_100000_create_seller_market_scopes_table.php'))->up();
    }

    /** Grants the shop its markets and switches the grants on, because an unswitched platform reads no grant at all. */
    private function giveTheShopTheMarkets(string ...$markets): void
    {
        config([SellerMarketScope::SWITCH => true]);

        foreach ($markets as $market) {
            DB::table(SellerMarketScope::TABLE)->insert([
                'seller_id' => self::SELLER,
                'staff_id' => SellerMarketScope::OWNER_STAFF_ID,
                'country' => $market,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        app()->forgetInstance(SellerMarketScope::class);
    }

    private function payouts(): PayoutService
    {
        return app(PayoutService::class);
    }

    /** A payout with its reservation on the ledger, as a seller's own request leaves it. */
    private function aPayoutWaitingToBeDecided(): VendorPayoutRequest
    {
        $this->ledger()->record(
            sellerId: self::SELLER,
            entryType: VendorLedgerEntry::TYPE_ORDER_EARNING,
            credit: 1000,
            status: VendorLedgerEntry::STATUS_AVAILABLE,
            referenceType: 'test_earning',
            referenceId: 1,
        );

        $result = $this->payouts()->requestPayout(sellerId: self::SELLER, amount: self::AMOUNT);
        $this->assertTrue($result['ok'] ?? false, 'the payout request itself has to succeed for a decision to be made on it');

        DB::table('audit_logs')->delete();

        return $result['request'];
    }

    /** @return array<string, mixed> */
    private function theLineOf(string $action): array
    {
        return (array) DB::table('audit_logs')->where('action', $action)->sole();
    }

    public function test_an_approval_leaves_a_line(): void
    {
        $payout = $this->aPayoutWaitingToBeDecided();

        $this->assertTrue($this->payouts()->review(request: $payout, approve: true, reviewer: 5, note: 'checked'));

        $line = $this->theLineOf('payout.approved');
        $this->assertSame((string) $payout->getKey(), $line['subject_id']);
        $this->assertSame((float) self::AMOUNT, (float) json_decode((string) $line['context'], true)['amount']);
    }

    /** The decision that recorded nothing: a payout rejected handed the money back in silence. */
    public function test_a_rejection_leaves_a_line_saying_what_it_was_and_what_it_became(): void
    {
        $payout = $this->aPayoutWaitingToBeDecided();

        $this->assertTrue($this->payouts()->releaseReservation(
            request: $payout,
            toStatus: VendorPayoutRequest::STATUS_REJECTED,
            note: 'the account details did not match',
        ));

        $line = $this->theLineOf('payout.released');
        $this->assertSame(['status' => VendorPayoutRequest::STATUS_REQUESTED], json_decode((string) $line['before'], true));
        $this->assertSame(['status' => VendorPayoutRequest::STATUS_REJECTED], json_decode((string) $line['after'], true));

        $context = json_decode((string) $line['context'], true);
        $this->assertSame('the account details did not match', $context['note']);
        $this->assertSame((float) self::AMOUNT, (float) $context['amount']);
    }

    public function test_a_payment_leaves_a_line(): void
    {
        $payout = $this->aPayoutWaitingToBeDecided();
        $this->payouts()->review(request: $payout, approve: true, reviewer: 5);
        DB::table('audit_logs')->delete();

        $this->assertTrue($this->payouts()->markPaid(request: $payout, paymentReference: 'TRF-1'));

        $this->assertSame('TRF-1', json_decode((string) $this->theLineOf('payout.paid')['context'], true)['payment_reference']);
    }

    public function test_a_transfer_the_bank_sent_back_leaves_a_line(): void
    {
        $payout = $this->aPayoutWaitingToBeDecided();
        $this->payouts()->review(request: $payout, approve: true, reviewer: 5);
        $this->payouts()->markPaid(request: $payout);
        DB::table('audit_logs')->delete();

        $this->assertTrue($this->payouts()->markFailed($payout, 'the bank returned it'));

        $this->assertSame(
            ['status' => VendorPayoutRequest::STATUS_FAILED],
            json_decode((string) $this->theLineOf('payout.failed')['after'], true),
        );
    }

    public function test_every_line_of_a_decided_payout_is_filed_under_the_shops_market(): void
    {
        $this->giveTheShopTheMarkets('AE');
        $payout = $this->aPayoutWaitingToBeDecided();

        $this->payouts()->review(request: $payout, approve: true, reviewer: 5);
        $this->payouts()->markPaid(request: $payout, paymentReference: 'TRF-2');

        $this->assertSame(['AE', 'AE'], DB::table('audit_logs')->orderBy('id')->pluck('storefront_country')->all());
    }

    /** A shop granted two markets belongs to neither, so its payout lines name none rather than the first one found. */
    public function test_a_shop_of_two_markets_leaves_its_lines_naming_none(): void
    {
        $this->giveTheShopTheMarkets('AE', 'KW');
        $payout = $this->aPayoutWaitingToBeDecided();

        $this->payouts()->review(request: $payout, approve: true, reviewer: 5);

        $this->assertNull($this->theLineOf('payout.approved')['storefront_country']);
    }

    /** As it ships: the grants are off, so no grant is read and no line names a market -- `SellerMarketScope`'s rule, pinned here. */
    public function test_with_the_market_grants_switched_off_the_lines_name_no_market(): void
    {
        $this->giveTheShopTheMarkets('AE');
        config([SellerMarketScope::SWITCH => false]);
        app()->forgetInstance(SellerMarketScope::class);
        $payout = $this->aPayoutWaitingToBeDecided();

        $this->payouts()->review(request: $payout, approve: true, reviewer: 5);

        $this->assertNull($this->theLineOf('payout.approved')['storefront_country']);
    }

    /** As it ships: a trail that cannot be written is a missing note and the money still goes back to the seller. */
    public function test_with_the_switch_off_a_rejection_whose_line_cannot_be_written_still_releases_the_money(): void
    {
        $payout = $this->aPayoutWaitingToBeDecided();
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $this->assertTrue($this->payouts()->releaseReservation(request: $payout, toStatus: VendorPayoutRequest::STATUS_REJECTED));

            $this->assertSame(VendorPayoutRequest::STATUS_REJECTED, VendorPayoutRequest::findOrFail($payout->getKey())->status);
            $this->assertSame(1, DB::table('vendor_ledger_entries')->where('reference_type', 'payout_release')->count());
        } finally {
            $this->buildTheTrail();
        }
    }

    /** With the switch on, the same host refuses the rejection instead, and the reservation still stands. */
    public function test_with_the_switch_on_a_rejection_whose_line_cannot_be_written_is_refused(): void
    {
        config()->set('gcc.staff.sensitive_actions.money_required', true);
        $payout = $this->aPayoutWaitingToBeDecided();
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $refused = null;

            try {
                $this->payouts()->releaseReservation(request: $payout, toStatus: VendorPayoutRequest::STATUS_REJECTED);
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused, 'the rejection is refused rather than made untraceably');
            $this->assertStringContainsString('payout.released', $refused->getMessage());
            $this->assertSame(VendorPayoutRequest::STATUS_REQUESTED, VendorPayoutRequest::findOrFail($payout->getKey())->status);
            $this->assertSame(0, DB::table('vendor_ledger_entries')->where('reference_type', 'payout_release')->count(), 'and no money went back');
        } finally {
            $this->buildTheTrail();
        }
    }
}

<?php

namespace Tests\Feature\Security;

use App\Events\WithdrawStatusUpdateEvent;
use App\Exceptions\AuditLineNotWrittenException;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An administrator releasing or refusing a seller's money leaves a line saying so (G-14, fourth criterion).
 *
 * `VendorController::withdrawStatus()` moves the seller's wallet -- an approval turns the reservation into `withdrawn` and mirrors a payout
 * into the vendor ledger, a denial hands the amount back to `total_earning` -- and recorded **nothing at all**. `WithdrawRequest` is in no
 * observer's subject map (`App\Services\AuditTrail::SUBJECTS`) and the screen called no logger, so a seller's money could be released or
 * refused and the only trace was the row itself, which says what it became and not who decided it.
 *
 * The line is written INSIDE the transaction that moves the wallet, after the row has been claimed, so a decision that loses the claim to
 * another request records nothing and a decision that is rolled back takes its line with it.
 *
 * A withdrawal names no ORDER, so the market the money belongs to is the SHOP'S -- `SellerMarketScope::soleMarketOfShop()`, whose rule is
 * that a shop granted several markets or none belongs to no single one and is filed under none rather than under the first found.
 *
 * Whether a line that cannot be written may STOP the decision is the operator's, and it ships as it is today: `record()` swallows a failure
 * because a missing note is better than a payout rolled back for want of one, and `gcc.staff.sensitive_actions.money_required` turns that
 * round for anybody who would rather refuse. The last two cases drive both settings on a host whose trail is gone.
 */
class AWithdrawalDecisionRecordsItselfTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsSellerWithdrawSchema;
    use RestoresLanguageFiles;

    private const SELLER = 4;

    private const REQUEST = 11;

    private const AMOUNT = 250.0;

    private const DECIDING_ADMIN = 9;

    private const APPROVE = 1;

    private const DENY = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Event::fake();
        $this->buildSellerWithdrawSchema();
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'single_currency', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sellers')->insert([
            'id' => self::SELLER, 'f_name' => 'Seller', 'email' => 'seller@example.test', 'password' => 'unused', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('seller_wallets')->insert([
            'seller_id' => self::SELLER, 'total_earning' => 800, 'pending_withdraw' => self::AMOUNT, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('withdraw_requests')->insert([
            'id' => self::REQUEST, 'seller_id' => self::SELLER, 'amount' => self::AMOUNT, 'approved' => 0,
            'withdrawal_method_fields' => json_encode(['method_name' => 'Bank']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->buildTheTrail();
        $this->buildTheMarketGrants();
    }

    protected function tearDown(): void
    {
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

    /** @return array<string, mixed> */
    private function theDecisionsLine(): array
    {
        return (array) DB::table('audit_logs')->where('action', 'seller.withdrawal_decided')->sole();
    }

    private function decide(int $approved, string $note = 'paid by bank transfer'): void
    {
        $request = Request::create('/admin/vendors/withdraw-status/' . self::REQUEST, 'POST', ['approved' => $approved, 'note' => $note]);
        app()->instance('request', $request);

        app(VendorController::class)->withdrawStatus($request, self::REQUEST);
    }

    private function signInAsTheDecidingAdmin(): void
    {
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', static function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->unsignedBigInteger('admin_role_id')->nullable();
                $table->timestamps();
            });
        }

        DB::table('admins')->updateOrInsert(
            ['id' => self::DECIDING_ADMIN],
            ['name' => 'The payouts desk', 'email' => 'payouts@example.test', 'admin_role_id' => 2],
        );

        $this->actingAs(Admin::query()->findOrFail(self::DECIDING_ADMIN), 'admin');
    }

    public function test_an_approval_leaves_a_line_saying_which_way_it_was_decided(): void
    {
        $this->decide(self::APPROVE);

        $line = $this->theDecisionsLine();
        $this->assertSame('withdraw_request', $line['subject_type']);
        $this->assertSame((string) self::REQUEST, $line['subject_id']);
        $this->assertSame(['approved' => 0], json_decode((string) $line['before'], true));
        $this->assertSame(['approved' => self::APPROVE], json_decode((string) $line['after'], true));
    }

    /**
     * The seller is told in the language their own app asked for.
     *
     * The push read `$withdraw->deliveryMan?->app_language`, and a seller's payout request names no delivery man, so every seller was
     * told in the platform's default language however their app was set.
     */
    public function test_the_seller_is_told_in_their_own_language(): void
    {
        DB::table('sellers')->where('id', self::SELLER)->update(['app_language' => 'ar', 'cm_firebase_token' => 'seller-device-token']);

        $this->decide(self::APPROVE);

        Event::assertDispatched(WithdrawStatusUpdateEvent::class, static fn (WithdrawStatusUpdateEvent $event): bool => $event->lang === 'ar'
            && $event->type === 'seller'
            && $event->fcmToken === 'seller-device-token');
    }

    public function test_a_denial_leaves_a_line_saying_it_was_refused(): void
    {
        $this->decide(self::DENY);

        $this->assertSame(['approved' => self::DENY], json_decode((string) $this->theDecisionsLine()['after'], true));
    }

    public function test_the_line_says_whose_money_it_was_how_much_and_why(): void
    {
        $this->decide(self::APPROVE, note: 'sent on 6 December');

        $context = json_decode((string) $this->theDecisionsLine()['context'], true);
        $this->assertSame(self::SELLER, $context['seller_id']);
        $this->assertSame(self::AMOUNT, (float) $context['amount']);
        $this->assertSame('sent on 6 December', $context['note']);
    }

    public function test_the_line_names_the_administrator_who_decided(): void
    {
        $this->signInAsTheDecidingAdmin();

        $this->decide(self::APPROVE);

        $line = $this->theDecisionsLine();
        $this->assertSame('admin', $line['actor_type']);
        $this->assertSame(self::DECIDING_ADMIN, (int) $line['actor_id']);
        $this->assertSame('The payouts desk', $line['actor_name']);
    }

    public function test_the_line_is_filed_under_the_one_market_the_shop_was_granted(): void
    {
        $this->giveTheShopTheMarkets('KW');

        $this->decide(self::APPROVE);

        $this->assertSame('KW', $this->theDecisionsLine()['storefront_country']);
    }

    /** A shop granted two markets belongs to neither, so the line names none rather than the first one found. */
    public function test_a_shop_of_two_markets_leaves_the_line_naming_none(): void
    {
        $this->giveTheShopTheMarkets('KW', 'AE');

        $this->decide(self::APPROVE);

        $this->assertNull($this->theDecisionsLine()['storefront_country']);
    }

    public function test_a_shop_granted_no_market_leaves_the_line_naming_none(): void
    {
        config([SellerMarketScope::SWITCH => true]);

        $this->decide(self::APPROVE);

        $this->assertNull($this->theDecisionsLine()['storefront_country']);
    }

    /**
     * As it ships: the market grants are off, so no grant is read and no line names a market.
     *
     * That is `SellerMarketScope`'s own rule and not a gap in this one -- while the platform is one market, every shop answering null is
     * the truth about it -- and it is pinned here so the day the grants are switched on, the market on these lines arrives with them.
     */
    public function test_with_the_market_grants_switched_off_the_line_names_no_market(): void
    {
        $this->giveTheShopTheMarkets('KW');
        config([SellerMarketScope::SWITCH => false]);
        app()->forgetInstance(SellerMarketScope::class);

        $this->decide(self::APPROVE);

        $this->assertNull($this->theDecisionsLine()['storefront_country']);
    }

    /** A request already decided is turned away before anything moves, so it records nothing: one withdrawal, one line. */
    public function test_a_decision_on_a_request_already_decided_writes_no_line(): void
    {
        $this->decide(self::APPROVE);

        $this->decide(self::DENY);

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'seller.withdrawal_decided')->count());
        $this->assertSame(self::APPROVE, (int) DB::table('withdraw_requests')->where('id', self::REQUEST)->value('approved'));
    }

    /** A posted status the screen's own select cannot produce is refused before the money moves, and records nothing. */
    public function test_a_status_outside_the_screens_own_choices_writes_no_line(): void
    {
        $this->decide(0);

        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    /** As it ships: a trail that cannot be written is a missing note and the seller is still paid. */
    public function test_with_the_switch_off_a_line_that_cannot_be_written_leaves_the_decision_standing(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $this->decide(self::APPROVE);

            $this->assertSame(self::APPROVE, (int) DB::table('withdraw_requests')->where('id', self::REQUEST)->value('approved'));
            $this->assertSame(self::AMOUNT, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER)->value('withdrawn'));
        } finally {
            $this->buildTheTrail();
        }
    }

    /** With the switch on, the same host refuses the decision instead, and the wallet is as it was. */
    public function test_with_the_switch_on_a_line_that_cannot_be_written_takes_the_decision_back(): void
    {
        config()->set('gcc.staff.sensitive_actions.money_required', true);
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $refused = null;

            try {
                $this->decide(self::APPROVE);
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused, 'the decision is refused rather than made untraceably');
            $this->assertStringContainsString('seller.withdrawal_decided', $refused->getMessage());
            $this->assertSame(0, (int) DB::table('withdraw_requests')->where('id', self::REQUEST)->value('approved'), 'and the request is still pending');
            $this->assertSame(0.0, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER)->value('withdrawn'), 'and no money was released');
            $this->assertSame(self::AMOUNT, (float) DB::table('seller_wallets')->where('seller_id', self::SELLER)->value('pending_withdraw'), 'and the reservation still stands');
        } finally {
            $this->buildTheTrail();
        }
    }
}

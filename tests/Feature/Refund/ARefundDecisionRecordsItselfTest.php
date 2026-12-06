<?php

namespace Tests\Feature\Refund;

use App\Exceptions\AuditLineNotWrittenException;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * An administrator handing back a customer's money leaves a line saying so (G-14, fourth criterion).
 *
 * The criterion asks that every sensitive action write a line with the actor, the country scope and before and after. A refund settled from
 * the panel is the plainest sensitive action the platform has -- somebody's money moves, on one person's decision -- and it wrote **no line
 * at all**: `RefundRequest` is not in `AuditTrail`'s subject map, so no observer watched it, and the screen called nothing. The trail
 * recorded a coupon's discount being edited and said nothing about a hundred being paid back. That is not the recorded gap for this
 * criterion, which said the money actions "record through `record()`, which swallows a failure"; they did not record at all, and the
 * difference matters, because a swallowed failure is a reliability problem and a missing call is a blind spot.
 *
 * The line is written INSIDE the transaction that moves the money, so a refund that is rolled back takes its line with it and no reader ever
 * sees a line for a refund that did not happen. It names the market of the ORDER, read off the order's own snapshot: a panel request is
 * bound to no storefront on purpose -- an administrator sees every country -- so without that a Kuwaiti refund would sit in a trail six
 * markets share with nothing to say which market it belonged to.
 *
 * **Whether a line that cannot be written may STOP the refund is the operator's decision, and it ships as it is today.** `record()` swallows
 * a failure because a missing note is better than a refund rolled back for want of one; `gcc.staff.sensitive_actions.money_required` turns
 * that round for anybody who would rather refuse. The two last cases drive both settings on a host whose trail is missing.
 */
class ARefundDecisionRecordsItselfTest extends TestCase
{
    use BuildsAuditLogTable;
    use RestoresLanguageFiles;

    private const DECIDING_ADMIN = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Event::fake();
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        $this->ordersCanRecordTheirMarket();
        $this->buildTheTrail();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    private function ordersCanRecordTheirMarket(): void
    {
        if (!Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }

        app()->forgetInstance(OrderStorefrontSnapshot::class);
    }

    /** The trail in the shape the platform has it, and then the migration that teaches it which market a line concerns. */
    private function buildTheTrail(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        DB::table('audit_logs')->delete();
        AuditLogger::forget();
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
            ['name' => 'The refunds desk', 'email' => 'refunds@example.test', 'admin_role_id' => 2],
        );

        $this->actingAs(Admin::query()->findOrFail(self::DECIDING_ADMIN), 'admin');
    }

    private function aRefundWaitingToBeSettled(?string $market = null): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();

        if ($market !== null) {
            DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update([OrderStorefrontSnapshot::COLUMN => $market]);
        }
    }

    /** @return array<string, mixed> */
    private function theDecisionsLine(): array
    {
        return (array) DB::table('audit_logs')->where('action', 'order.refund_decided')->sole();
    }

    public function test_a_refund_settled_from_the_panel_leaves_a_line_saying_which_way_it_was_decided(): void
    {
        $this->aRefundWaitingToBeSettled();

        $this->assertArrayHasKey('message', RefundFlows::markRefunded());

        $line = $this->theDecisionsLine();
        $this->assertSame('refund_request', $line['subject_type']);
        $this->assertSame((string) RefundFlows::REFUND_ID, $line['subject_id']);
        $this->assertSame(['status' => 'approved'], json_decode((string) $line['before'], true));
        $this->assertSame(['status' => 'refunded'], json_decode((string) $line['after'], true));
    }

    public function test_the_line_says_whose_money_moved_and_how_much(): void
    {
        $this->aRefundWaitingToBeSettled();

        RefundFlows::markRefunded();

        $context = json_decode((string) $this->theDecisionsLine()['context'], true);
        $this->assertSame(RefundFlows::CUSTOMER_ID, $context['customer_id']);
        $this->assertSame(RefundFlows::ORDER_ID, $context['order_id']);
        // Cast because a round amount does not survive the round trip as a float: PHP's `serialize_precision = -1` writes 100.0 as `100`,
        // and the trail stores the context as JSON. What the line has to carry is the amount, not the PHP type it was handed as.
        $this->assertSame(RefundFlows::ORDER_AMOUNT, (float) $context['amount']);
        $this->assertSame('customer_wallet', $context['payment_method']);
    }

    public function test_the_line_is_filed_under_the_market_of_the_order_that_was_refunded(): void
    {
        $this->aRefundWaitingToBeSettled(market: 'KW');

        RefundFlows::markRefunded();

        $this->assertSame('KW', $this->theDecisionsLine()['storefront_country'], 'a Kuwaiti refund is Kuwait\'s line, not the platform\'s');
    }

    /** An order written before the snapshot column names no market, and the line says so by saying nothing rather than by guessing Saudi Arabia. */
    public function test_an_order_that_names_no_market_leaves_the_line_naming_none(): void
    {
        $this->aRefundWaitingToBeSettled();

        RefundFlows::markRefunded();

        $this->assertNull($this->theDecisionsLine()['storefront_country']);
    }

    public function test_the_line_names_the_administrator_who_decided(): void
    {
        $this->signInAsTheDecidingAdmin();
        $this->aRefundWaitingToBeSettled();

        RefundFlows::markRefunded();

        $line = $this->theDecisionsLine();
        $this->assertSame('admin', $line['actor_type']);
        $this->assertSame(self::DECIDING_ADMIN, (int) $line['actor_id']);
        $this->assertSame('The refunds desk', $line['actor_name']);
    }

    /** A second decision on a refund already settled changes nothing, so it records nothing: one refund, one line. */
    public function test_a_decision_that_settles_nothing_writes_no_line(): void
    {
        $this->aRefundWaitingToBeSettled();
        RefundFlows::markRefunded();

        $this->assertArrayHasKey('error', RefundFlows::markRefunded());

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'order.refund_decided')->count());
    }

    /**
     * As it ships: a trail that cannot be written is a missing note and the customer still gets their money.
     *
     * This is `AuditLogger::record()`'s own trade and the reason the refusal is a switch rather than the default. The refund is driven on a
     * host whose trail is gone, which is the shape of every failure the trail can have.
     */
    public function test_with_the_switch_off_a_line_that_cannot_be_written_leaves_the_refund_standing(): void
    {
        $this->aRefundWaitingToBeSettled();
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $this->assertArrayHasKey('message', RefundFlows::markRefunded());

            $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'the customer is paid back');
            $this->assertSame('refunded', DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->value('status'));
        } finally {
            $this->buildTheTrail();
        }
    }

    /** The refusal ships off in the config AND in the example file every CI job and every installation copies. */
    public function test_the_refusal_ships_off(): void
    {
        $this->assertFalse(config('gcc.staff.sensitive_actions.money_required'));
        $this->assertMatchesRegularExpression(
            '/^GCC_ADMIN_MONEY_ACTION_AUDIT_REQUIRED=false$/m',
            (string) file_get_contents(base_path('.env.example')),
        );
    }

    /** With the switch on, the same host refuses the refund instead, and nothing of it is left behind. */
    public function test_with_the_switch_on_a_line_that_cannot_be_written_takes_the_refund_back(): void
    {
        config()->set('gcc.staff.sensitive_actions.money_required', true);
        $this->aRefundWaitingToBeSettled();
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $refused = null;

            try {
                RefundFlows::markRefunded();
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused, 'the refund is refused rather than made untraceably');
            $this->assertStringContainsString('order.refund_decided', $refused->getMessage(), 'and names the action it could not record');
            $this->assertSame(0.0, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'no money moved');
            $this->assertSame('approved', DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->value('status'), 'and the refund is still waiting');
            $this->assertSame(0, DB::table('wallet_transactions')->count(), 'and no ledger row was left behind');
        } finally {
            $this->buildTheTrail();
        }
    }
}

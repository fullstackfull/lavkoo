<?php

namespace Tests\Feature\Refund;

use App\Services\AuditLogger;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\Refund\OpensTheRefundDesk;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Cancelling an order that pays its customer back is a refund, and it is asked about like one (g:297).
 *
 * The order screen posts a status and nothing else, so a cancellation that gives money back asks for a typed reason, and from the amount of its
 * currency for a second person. The storyline is told on a counter sale of 100 riyals that was paid with the wallet, which is the cancellation
 * that gives money back in a shop as it ships ({@see WhenACancellationRefundsTheWallet}).
 */
class ACancellationThatRefundsWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use OpensTheRefundDesk;
    use RestoresLanguageFiles;

    private const CHANGE_THE_STATUS = '/admin/orders/status';

    private const CHANGE_MANY = '/admin/orders/bulk-status';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openTheRefundDesk();
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: 'POS', paymentMethod: 'wallet');
        $this->anotherOrderLikeIt();
    }

    protected function tearDown(): void
    {
        AuditLogger::forget();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the change the storyline is told of ------------------------------------------------------------------------------

    protected function makeTheChange(array $typed): string
    {
        return $this->toldBy($this->theStatusBecomes(typed: $typed));
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->toldBy($this->theStatusBecomes(typed: $typed, order: self::ANOTHER_ORDER));
    }

    protected function theChangeIsMade(): bool
    {
        return $this->isCancelledAndPaidBack(order: RefundFlows::ORDER_ID);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->isCancelledAndPaidBack(order: self::ANOTHER_ORDER);
    }

    protected function undoTheChange(): void
    {
        DB::table('orders')->update(['order_status' => 'confirmed']);
        DB::table('wallet_transactions')->delete();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->aSecondPersonApprovesFrom(RefundFlows::ORDER_AMOUNT);
    }

    protected function theProof(): array
    {
        return $this->theirReason();
    }

    protected function theProofWithoutAReason(): array
    {
        return [];
    }

    // ---- which cancellations are asked about ------------------------------------------------------------------------------

    /** The money goes back only where the order says so: any other cancellation is the click it always was. */
    public function test_a_cancellation_that_pays_nothing_back_is_asked_nothing(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        DB::table('orders')->update(['order_type' => 'default_type']);

        $this->makeTheChange([]);

        $this->assertSame('canceled', $this->statusOf(order: RefundFlows::ORDER_ID));
        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame(0, $this->howManyRequests());
    }

    public function test_any_other_status_of_the_same_order_is_asked_nothing(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();

        $this->theStatusBecomes(typed: [], status: 'processing');

        $this->assertSame('processing', $this->statusOf(order: RefundFlows::ORDER_ID));
        $this->assertSame(0, $this->howManyRequests());
    }

    /** With no password asked for anywhere, an amount that is set is enough to ask why: the shop said it wants to know about its refunds. */
    public function test_below_the_amount_it_asks_why_and_nobody_else(): void
    {
        $this->aSecondPersonApprovesFrom(RefundFlows::ORDER_AMOUNT + 1);

        $told = $this->makeTheChange([]);
        $this->assertFalse($this->theChangeIsMade());
        $this->assertStringContainsString(translate('type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer'), $told);

        $this->makeTheChange($this->theirReason());
        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** The amount another currency asks at is not this order's: it asks why, and nobody else. */
    public function test_the_amount_of_another_currency_asks_no_second_person(): void
    {
        $this->aSecondPersonApprovesFrom(1, currency: 'omr');

        $this->makeTheChange($this->theirReason());

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    public function test_a_refund_already_made_on_the_order_counts_towards_the_amount(): void
    {
        $this->aSecondPersonApprovesFrom(RefundFlows::ORDER_AMOUNT + 20);
        RefundFlows::seedRefundRequest();
        DB::table('refund_requests')->update(['status' => 'refunded', 'amount' => 20]);

        $this->makeTheChange($this->theirReason());

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(['amount' => 100.0, 'currency' => 'SAR', 'country' => 'SA'], $this->whatTheLastRequestIsWorth());
    }

    /** Under the rule that pays every cancelled order back, a card order is a refund like the counter sale is. */
    public function test_the_rule_the_shop_chose_decides_which_orders_are_refunds(): void
    {
        config()->set('gcc.refunds.when_a_cancellation_refunds_the_wallet', WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        $this->theShopAsksASecondPerson();
        DB::table('orders')->update(['order_type' => 'default_type', 'payment_method' => 'paymob_accept', 'paid_amount' => RefundFlows::ORDER_AMOUNT]);

        $this->makeTheChange($this->theirReason());

        $this->assertSame('confirmed', $this->statusOf(order: RefundFlows::ORDER_ID));
        $this->assertSame(1, $this->howManyRequests());
    }

    // ---- what is kept, and many at once -----------------------------------------------------------------------------------

    /** The words are kept beside the amount, in the market of the order: they are the only account anybody gives of this refund. */
    public function test_the_reason_is_kept_on_the_trail_with_the_amount(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        AuditLogger::forget();
        $this->askForThePasswordAgain();

        $this->makeTheChange($this->theirReason());

        $line = DB::table('audit_logs')->where('action', 'order.cancellation_with_a_refund_requested')->sole();
        $this->assertEquals(['amount' => 100, 'currency' => 'SAR', 'reason' => self::WHY], json_decode((string) $line->context, true));
        $this->assertSame((string) RefundFlows::ORDER_ID, (string) $line->subject_id);
        $this->assertSame('SA', $line->storefront_country);
        $this->assertSame($this->theOneWhoAsks(), (int) $line->actor_id);
    }

    /** Each order of the batch is asked about by itself, so the ones that pay nothing back are cancelled and the others are named. */
    public function test_many_orders_at_once_are_each_asked_about_by_themselves(): void
    {
        $this->theShopAsksASecondPerson();
        DB::table('orders')->where('id', self::ANOTHER_ORDER)->update(['order_type' => 'default_type']);

        $first = $this->cancelMany($this->theirReason());

        $this->assertSame('confirmed', $this->statusOf(order: RefundFlows::ORDER_ID), 'its money waits for a second person');
        $this->assertSame('canceled', $this->statusOf(order: self::ANOTHER_ORDER), 'and this one has no money to give back');
        $this->assertSame([RefundFlows::ORDER_ID], array_column($first->json('skipped'), 'id'));
        $this->assertStringContainsString($this->theLastRequest()->reference, $first->json('skipped.0.reason'));

        $this->approvedBy($this->theSecondPerson());
        $this->cancelMany([]);
        $this->assertTrue($this->theChangeIsMade(), 'what was approved from the list goes through from the list, once');
        $this->assertSame(1, $this->howManyRequests());
    }

    private function cancelMany(array $typed): TestResponse
    {
        return $this->signedInAs($this->theOneWhoAsks())
            ->postJson(self::CHANGE_MANY, ['ids' => [RefundFlows::ORDER_ID, self::ANOTHER_ORDER], 'order_status' => 'canceled'] + $typed);
    }

    private function theStatusBecomes(array $typed, int $order = RefundFlows::ORDER_ID, string $status = 'canceled'): TestResponse
    {
        return $this->signedInAs($this->theOneWhoAsks())->postJson(self::CHANGE_THE_STATUS, ['id' => $order, 'order_status' => $status] + $typed);
    }

    private function statusOf(int $order): string
    {
        return (string) DB::table('orders')->where('id', $order)->value('order_status');
    }

    private function isCancelledAndPaidBack(int $order): bool
    {
        return $this->statusOf(order: $order) === 'canceled'
            && DB::table('wallet_transactions')->where('reference', 'pos_order_cancel_' . $order)->where('credit', RefundFlows::ORDER_AMOUNT)->count() === 1;
    }
}

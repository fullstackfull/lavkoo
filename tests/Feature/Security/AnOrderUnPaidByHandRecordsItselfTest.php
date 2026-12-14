<?php

namespace Tests\Feature\Security;

use App\Exceptions\AuditLineNotWrittenException;
use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\Fulfillment\OrderPaymentStatusByHand;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An operator taking a recorded payment back out of the record leaves a line saying so (G-14, fourth criterion).
 *
 * **The table of who may write this column was already driven**, by {@see \Tests\Feature\Fulfillment\APaidOrderIsNotPutBackToUnpaidTest}:
 * four surfaces write `orders.payment_status`, the shop's three may only ever move it towards `paid`, and the admin panel is the one
 * surface that can put a paid order back. That right is deliberate and is pinned there. What was missing is the other half of it. `Order`
 * is in no subject map `AuditTrail` watches, so no observer wrote a line, and the screen called nothing: the trail recorded a coupon's
 * discount being edited and said nothing at all about a payment being un-recorded.
 *
 * **Why the power stays** is in {@see OrderPaymentStatusByHand}: a payment marked in error happens, and the person who has to correct it
 * is the operator. Taking the right away would leave a column the platform can write and never unwrite, and the correction would be made
 * in the database instead, where nothing records it at all. So the answer to "may an operator un-pay an order" is yes, and the answer to
 * "may they do it untraceably" is no.
 *
 * **What the change costs when it is wrong** is measured in that same Fulfillment test, in the two places that read the column and act on
 * it: the customer's digital download is refused outright, and a third-party courier is dispatched to collect the whole amount in cash on
 * an order already paid by card. Both are reasons the change needs a name against it.
 *
 * **Whether a line that cannot be written may STOP the correction is the operator's decision, and it ships as it is today.** The line
 * itself is unconditional -- `AuditLogger::record()` swallows a failure because a missing note is better than a correction an operator
 * cannot make -- and `gcc.staff.sensitive_actions.money_required` turns that round for anybody who would rather refuse. The last two cases
 * drive both settings on a host whose trail is missing.
 */
class AnOrderUnPaidByHandRecordsItselfTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsStaffOrderWorld;
    use RestoresLanguageFiles;

    /** A card payment the gateway captured, which is the money an un-paying operator takes back out of the record. */
    private const PAID_ORDER = 411;

    private const CORRECTING_ADMIN = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffOrderTables();
        $this->ordersCanRecordTheirMarket();
        $this->insertStaffOrder(id: self::PAID_ORDER, products: [1], extra: [
            'is_guest' => 0,
            'payment_status' => 'paid',
            'payment_method' => 'digital_payment',
            'order_status' => 'confirmed',
            'order_amount' => 240,
        ]);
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

    private function signInAsTheCorrectingAdmin(): void
    {
        $this->actingAs((new Admin())->forceFill(['id' => self::CORRECTING_ADMIN, 'name' => 'The payments desk']), 'admin');
    }

    private function setThePaymentStatus(string $word, int $order = self::PAID_ORDER)
    {
        return app(AdminOrderController::class)->updatePaymentStatus(
            Request::create('/admin/orders/payment-status', 'POST', ['id' => $order, 'payment_status' => $word]),
        );
    }

    private function theStatusOnRecord(): string
    {
        return (string) DB::table('orders')->where('id', self::PAID_ORDER)->value('payment_status');
    }

    /** @return array<string, mixed> */
    private function theOneLine(): array
    {
        return (array) DB::table('audit_logs')->sole();
    }

    private function theMarketOfTheOrderIs(?string $country): void
    {
        DB::table('orders')->where('id', self::PAID_ORDER)->update([OrderStorefrontSnapshot::COLUMN => $country]);
    }

    public function test_putting_a_paid_order_back_to_unpaid_leaves_a_line_saying_so(): void
    {
        $answer = $this->setThePaymentStatus('unpaid');

        $this->assertSame(1, $answer->getData(true)['status'], 'the correction is still made');
        $this->assertSame('unpaid', $this->theStatusOnRecord());

        $line = $this->theOneLine();
        $this->assertSame(OrderPaymentStatusByHand::UNRECORDED, $line['action']);
        $this->assertSame('order', $line['subject_type']);
        $this->assertSame((string) self::PAID_ORDER, $line['subject_id']);
        $this->assertSame('paid', json_decode((string) $line['before'], true)['payment_status']);
        $this->assertSame('unpaid', json_decode((string) $line['after'], true)['payment_status']);
    }

    /** The other direction, which the same one call records: money the platform now says it received where it did not before. */
    public function test_recording_a_payment_by_hand_leaves_a_line_of_its_own(): void
    {
        DB::table('orders')->where('id', self::PAID_ORDER)->update(['payment_status' => 'unpaid']);

        $this->setThePaymentStatus('paid');

        $line = $this->theOneLine();
        $this->assertSame(OrderPaymentStatusByHand::RECORDED, $line['action']);
        $this->assertSame('unpaid', json_decode((string) $line['before'], true)['payment_status']);
        $this->assertSame('paid', json_decode((string) $line['after'], true)['payment_status']);
        $this->assertNotSame(
            OrderPaymentStatusByHand::RECORDED,
            OrderPaymentStatusByHand::UNRECORDED,
            'a reader asking which orders were un-paid filters on the action, so the two directions are not one name',
        );
    }

    public function test_the_line_names_the_administrator_who_moved_it(): void
    {
        $this->signInAsTheCorrectingAdmin();

        $this->setThePaymentStatus('unpaid');

        $line = $this->theOneLine();
        $this->assertSame('admin', $line['actor_type']);
        $this->assertSame(self::CORRECTING_ADMIN, (int) $line['actor_id']);
    }

    /** What the change is ABOUT: the sum the platform no longer says it received, and the method it was taken by. */
    public function test_the_line_carries_the_sum_and_the_method_the_change_concerns(): void
    {
        $this->setThePaymentStatus('unpaid');

        $context = json_decode((string) $this->theOneLine()['context'], true);
        $this->assertSame(240.0, (float) $context['order_amount']);
        $this->assertSame('digital_payment', $context['payment_method']);
        $this->assertSame('confirmed', $context['order_status']);
    }

    /**
     * The market is the ORDER'S, read off its own snapshot rather than off the request.
     *
     * A panel request is bound to no storefront on purpose -- an administrator sees every country -- so without this the line of a
     * Kuwaiti order would be filed under no market at all, in a trail six markets share.
     */
    public function test_the_line_is_filed_under_the_market_of_the_order(): void
    {
        $this->theMarketOfTheOrderIs('KW');

        $this->setThePaymentStatus('unpaid');

        $this->assertSame('KW', $this->theOneLine()['storefront_country']);
    }

    /** An order written before the snapshot column, which names no market: the line then says so by saying nothing. */
    public function test_an_order_that_names_no_market_leaves_a_line_that_names_none(): void
    {
        $this->theMarketOfTheOrderIs(null);

        $this->setThePaymentStatus('unpaid');

        $this->assertNull($this->theOneLine()['storefront_country']);
        $this->assertSame('unpaid', $this->theStatusOnRecord(), 'and the correction is made either way');
    }

    /**
     * Asking for the word the order already holds decided nothing, so there is nothing to record.
     *
     * This screen answers `status_change_successfully` to such a request and always has -- unlike the vendor panel, which writes the
     * column no more once an order is paid -- and a line reading "paid to paid" would be noise in a trail somebody reads to answer a
     * question.
     */
    public function test_a_request_that_changes_nothing_records_nothing(): void
    {
        $answer = $this->setThePaymentStatus('paid');

        $this->assertSame(1, $answer->getData(true)['status'], 'the screen answers exactly as it always has');
        $this->assertSame('paid', $this->theStatusOnRecord());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    /** A refusal moved nothing, so it records nothing: neither the word that is not a status nor the order that is not there. */
    public function test_a_refusal_records_nothing(): void
    {
        $this->assertSame(422, $this->setThePaymentStatus('banana')->getStatusCode());
        $this->assertSame(404, $this->setThePaymentStatus('unpaid', order: 999)->getStatusCode());

        $this->assertSame('paid', $this->theStatusOnRecord());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    /** As it ships: a trail that cannot be written is a missing note, and the operator's correction stands. */
    public function test_with_the_switch_off_a_line_that_cannot_be_written_leaves_the_correction_standing(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $this->setThePaymentStatus('unpaid');

            $this->assertSame('unpaid', $this->theStatusOnRecord());
        } finally {
            $this->buildTheTrail();
        }
    }

    /** With the switch on, the same host refuses the correction instead, and the column says what it said. */
    public function test_with_the_switch_on_a_line_that_cannot_be_written_takes_the_correction_back(): void
    {
        config()->set('gcc.staff.sensitive_actions.money_required', true);
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $refused = null;

            try {
                $this->setThePaymentStatus('unpaid');
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf($thrownType = AuditLineNotWrittenException::class, $refused, 'the payment was un-recorded untraceably');
            $this->assertStringContainsString(OrderPaymentStatusByHand::UNRECORDED, $refused->getMessage(), $thrownType . ' says which line');
            $this->assertSame('paid', $this->theStatusOnRecord(), 'the money is on record exactly as it was');
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * No surface of the shop's was routed through the recorder, and that is the point of it being the admin's.
     *
     * The three refusals this programme put in those files stay where they are: a seller cannot reach this code at all, so there is no
     * reading of this change in which a shop gained the power and a line with it.
     */
    public function test_no_surface_of_the_shops_reaches_the_recorder(): void
    {
        foreach ([
            'app/Http/Controllers/Vendor/Order/OrderController.php',
            'app/Http/Controllers/RestAPI/v2/seller/OrderController.php',
            'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringNotContainsString('OrderPaymentStatusByHand', $source, $path . ' now writes the column through the panel\'s recorder');
            $this->assertStringContainsString(
                'paid_to_unpaid',
                $source,
                $path . ' no longer refuses to put a paid order back, which is the refusal this change leaves alone',
            );
        }

        $this->assertStringContainsString(
            'OrderPaymentStatusByHand',
            (string) file_get_contents(base_path('app/Http/Controllers/Admin/Order/OrderController.php')),
            'and the panel that may do it is the one that records it',
        );
    }
}

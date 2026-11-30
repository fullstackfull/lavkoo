<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\MonitoringNavigation;
use App\Services\Monitoring\Panels\PanelRegistry;
use App\Services\Monitoring\Panels\PaymentsPanel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\TestCase;

/**
 * The payments integrity panel finds the four contradictions between the gateway ledger, the orders table and the refund ledger, and
 * hands each of them to an operator with the rows behind the count (D2-10, D2-16).
 *
 * Every case is a PAIR: the row that must be reported beside the row that must not. A reconciliation that reports every payment is as
 * useless to the person on call as one that reports none, and three of these four findings are driven by a join whose both-sides state
 * is the whole question -- a capture with an order against it, an amount that agrees to the cent, a refund of an order that really was
 * paid. Without the negative half a finding that simply listed its whole input would pass.
 *
 * **THIS FILE CANNOT RUN ON SQLITE AND DOES NOT PRETEND TO.** Every one of these reads is guarded by
 * `PaymentsPanel::scannable()`, which asks `information_schema.TABLES` how large the table is before reading it, because
 * `payment_requests` carries no index and no primary key in the installed dump and an admin page must not be able to full-scan the
 * shop down. SQLite has no `information_schema`, so the guard catches the failure and every finding comes back as an unread
 * measurement rather than as a verdict -- which is the panel behaving correctly and proves nothing about the reconciliations. So the
 * cases skip there and are measured on MariaDB, where the guard answers.
 */
class TheIntegrityPanelListsTheMoneyThatDoesNotReconcileTest extends TestCase
{
    use BuildsPaymentRequestsTable;

    /** Older than PaymentsPanel::CAPTURE_GRACE_MINUTES, so a capture is lost money rather than a request still in flight. */
    private const SETTLED_LONG_AGO = 60;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('Every read on this panel is gated on information_schema.TABLES, which SQLite does not have: the MySQL and MariaDB jobs run these cases.');
        }

        $this->createThePanelsTables();
    }

    public function test_a_paid_gateway_row_that_no_order_carries_is_listed_and_one_an_order_carries_is_not(): void
    {
        $this->anOrder(id: 1, reference: 'ORD-MATCHED', amount: 100.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-MATCHED', amount: 100.00);
        $this->aCapture(reference: 'ORD-ORPHAN', amount: 250.00);

        $finding = $this->finding('captured_without_order');

        $this->assertSame('ok', $finding['state'], 'the guard must have answered, or this is a reading of nothing');
        $this->assertSame(1, $finding['count'], 'the capture an order carries is not money that went missing');
        $this->assertSame(['ORD-ORPHAN'], array_column($finding['rows'], 'reference'));
        $this->assertSame(250.00, $finding['rows'][0]['amount'], 'the operator is given the amount they have to refund or hand-write an order for');
    }

    public function test_a_capture_the_success_hook_has_not_had_time_to_answer_is_not_called_lost_money(): void
    {
        $this->aCapture(reference: 'ORD-IN-FLIGHT', amount: 90.00, minutesAgo: 2);

        $finding = $this->finding('captured_without_order');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(0, $finding['count'], 'the order is written by the success hook after the callback returns, so a capture seconds old is in flight');
    }

    public function test_an_unpaid_gateway_row_with_no_order_is_not_listed_as_money_taken(): void
    {
        $this->aCapture(reference: 'ORD-ABANDONED', amount: 70.00, paid: false);

        $finding = $this->finding('captured_without_order');

        $this->assertSame(0, $finding['count'], 'a customer who closed the tab was never charged');
    }

    public function test_a_gateway_amount_that_differs_from_the_order_total_is_listed_and_one_that_agrees_is_not(): void
    {
        $this->anOrder(id: 10, reference: 'ORD-AGREES', amount: 375.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-AGREES', amount: 375.00);
        $this->anOrder(id: 11, reference: 'ORD-DIFFERS', amount: 375.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-DIFFERS', amount: 275.00);

        $finding = $this->finding('gateway_amount_mismatch');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(1, $finding['count']);
        $this->assertSame(['11'], array_column($finding['rows'], 'reference'), 'the row points at the ORDER, which is what an operator opens');
        $this->assertSame(275.00, $finding['rows'][0]['amount'], 'what the gateway took');
        $this->assertSame(375.00, $finding['rows'][0]['expected'], 'what the order says it is worth');
    }

    public function test_two_paid_rows_carrying_one_order_reference_are_listed_and_a_single_row_is_not(): void
    {
        $this->anOrder(id: 20, reference: 'ORD-ONCE', amount: 100.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-ONCE', amount: 100.00);
        $this->anOrder(id: 21, reference: 'ORD-TWICE', amount: 100.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-TWICE', amount: 100.00);
        $this->aCapture(reference: 'ORD-TWICE', amount: 100.00);

        $finding = $this->finding('duplicate_capture');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(1, $finding['count']);
        $this->assertSame(['ORD-TWICE'], array_column($finding['rows'], 'reference'));
        $this->assertSame(200.00, $finding['rows'][0]['amount'], 'the total taken, which is the figure the refund is for');
        $this->assertSame(100.00, $finding['rows'][0]['expected'], 'beside what the order was worth');
    }

    public function test_a_refund_against_an_order_that_was_never_paid_is_listed_and_one_against_a_paid_order_is_not(): void
    {
        $this->anOrder(id: 30, reference: 'ORD-PAID', amount: 100.00, paymentStatus: 'paid');
        $this->aRefund(orderId: 30, amount: 40.00);
        $this->anOrder(id: 31, reference: 'ORD-UNPAID', amount: 100.00, paymentStatus: 'unpaid');
        $this->aRefund(orderId: 31, amount: 55.00);

        $finding = $this->finding('refund_without_payment');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(1, $finding['count']);
        $this->assertSame(['31'], array_column($finding['rows'], 'reference'));
        $this->assertStringContainsString('unpaid', (string) $finding['rows'][0]['detail'], 'the row says which of the three reasons it is');
    }

    public function test_a_refund_whose_order_does_not_exist_and_one_carrying_no_order_at_all_are_both_listed(): void
    {
        $this->aRefund(orderId: 909, amount: 12.00);
        $this->aRefund(orderId: null, amount: 13.00);

        $finding = $this->finding('refund_without_payment');

        $this->assertSame(2, $finding['count']);
        $details = array_column($finding['rows'], 'detail');
        $this->assertContains('No order exists with this id.', $details);
        $this->assertContains('The refund carries no order id at all.', $details);
    }

    public function test_each_of_the_four_findings_reaches_the_operator_with_what_it_means_and_what_to_do(): void
    {
        $this->anOrder(id: 40, reference: 'ORD-WRONG', amount: 500.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-WRONG', amount: 400.00);
        $this->aCapture(reference: 'ORD-WRONG', amount: 400.00);
        $this->aCapture(reference: 'ORD-GONE', amount: 11.00);
        $this->aRefund(orderId: null, amount: 9.00);

        $page = app(PanelRegistry::class)->data('payments', '24h', Request::create('/'));

        $this->assertSame('ok', $page['state'], 'the registry swallows a throwable into state failed, so this is what says the panel ran');

        foreach (['captured_without_order', 'gateway_amount_mismatch', 'duplicate_capture', 'refund_without_payment'] as $key) {
            $finding = $page['findings'][$key];

            $this->assertSame('ok', $finding['state'], "{$key} was not read");
            $this->assertGreaterThan(0, $finding['count'], "{$key} found nothing in a shop where it is wrong");
            $this->assertNotEmpty($finding['rows'], "{$key} published a count with no rows behind it");
            $this->assertNotEmpty($finding['means'], "{$key} tells the operator nothing about what it means");
            $this->assertNotEmpty($finding['action'], "{$key} tells the operator nothing to do");
            $this->assertNotEmpty($finding['source'], "{$key} does not name the tables it compared");
        }
    }

    public function test_the_section_an_operator_opens_is_the_one_these_findings_are_published_on(): void
    {
        $this->assertTrue(PanelRegistry::has('payments'), 'a section with no panel opens on the "not installed" page');
        $this->assertTrue(MonitoringNavigation::exists('payments'), 'a panel no navigation entry reaches is a page nobody can open');

        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($candidate) => $candidate->getName() === 'admin.monitoring.section');

        $this->assertNotNull($route, 'the monitoring section route is gone');
        $this->assertContains('module:system_settings', $route->gatherMiddleware(), 'the payments ledger of the whole shop must stay behind a permission');
    }

    public function test_a_table_that_could_not_be_read_is_reported_as_unread_and_never_as_nothing_wrong(): void
    {
        $this->anOrder(id: 50, reference: 'ORD-ANY', amount: 100.00, paymentStatus: 'paid');
        Schema::drop('payment_requests');

        $page = app(PanelRegistry::class)->data('payments', '24h', Request::create('/'));

        $this->assertSame('ok', $page['state']);

        foreach (['captured_without_order', 'gateway_amount_mismatch', 'duplicate_capture'] as $key) {
            $finding = $page['findings'][$key];

            $this->assertNotSame('ok', $finding['state'], "{$key} answered as though it had read the gateway ledger that is not there");
            $this->assertNull($finding['count'], "{$key} published a count for a table it never read");
        }

        $this->createThePaymentRequestsTableForTheNextTest();
    }

    /** @return array<string, mixed> */
    private function finding(string $key): array
    {
        $data = app(PaymentsPanel::class)->data('24h', Request::create('/'));

        $this->assertArrayHasKey($key, $data['findings'], "the payments panel publishes no finding named '{$key}'");

        return $data['findings'][$key];
    }

    private function anOrder(int $id, string $reference, float $amount, string $paymentStatus): void
    {
        DB::table('orders')->insert([
            'id' => $id,
            'payment_status' => $paymentStatus,
            'order_status' => 'confirmed',
            'payment_method' => 'paytabs',
            'transaction_ref' => $reference,
            'order_amount' => $amount,
            'paid_amount' => $paymentStatus === 'paid' ? $amount : 0,
            'admin_commission' => 0,
            'created_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
            'updated_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
        ]);
    }

    private function aCapture(string $reference, float $amount, bool $paid = true, ?int $minutesAgo = null): void
    {
        DB::table('payment_requests')->insert([
            'id' => (string) Str::uuid(),
            'payment_amount' => $amount,
            'currency_code' => 'SAR',
            'payment_method' => 'paytabs',
            'attribute' => 'order',
            'payment_platform' => 'web',
            'is_paid' => $paid,
            'transaction_id' => $reference,
            'created_at' => now()->subMinutes($minutesAgo ?? self::SETTLED_LONG_AGO),
            'updated_at' => now()->subMinutes($minutesAgo ?? self::SETTLED_LONG_AGO),
        ]);
    }

    private function aRefund(?int $orderId, float $amount): void
    {
        DB::table('refund_transactions')->insert([
            'order_id' => $orderId,
            'payment_method' => 'paytabs',
            'payment_status' => 'paid',
            'amount' => $amount,
            'created_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
            'updated_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
        ]);
    }

    /**
     * The five tables the nine reconciliations read.
     *
     * `orders.transaction_ref` is `varchar(30)`, which is the width the panel pins as REFERENCE_WIDTH and the reason it carries a
     * reference-too-long flag at all: `payment_requests.transaction_id` is wider, so a gateway reference an order could never have
     * held is a column-width fact rather than a finding. A fixture that widened this column would hide exactly that distinction.
     *
     * `payment_requests` is built by the shared trait, which reads its own money column's precision out of the migration that sets
     * it, so this suite cannot be the one that lets the harness drift away from the platform again.
     */
    private function createThePanelsTables(): void
    {
        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('payment_status')->default('unpaid');
            $table->string('order_status')->default('pending');
            $table->string('payment_method')->nullable();
            $table->string('transaction_ref', 30)->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('paid_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->timestamps();
        });

        $this->createThePaymentRequestsTableForTheNextTest();

        Schema::dropIfExists('refund_transactions');
        Schema::create('refund_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('payment_status')->nullable();
            $table->decimal('amount', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('offline_payments');
        Schema::create('offline_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->longText('payment_info')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('status')->nullable();
            $table->timestamps();
        });
    }

    private function createThePaymentRequestsTableForTheNextTest(): void
    {
        $this->createPaymentRequestsTable(fresh: true);
    }
}

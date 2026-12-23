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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\BuildsTheCommissionLedger;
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
    use BuildsTheCommissionLedger;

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

    public function test_a_gateway_amount_is_judged_to_the_smallest_coin_of_the_currency_it_was_taken_in(): void
    {
        foreach ([12 => ['ORD-FILS', 'KWD'], 13 => ['ORD-HALALA', 'SAR']] as $id => [$reference, $currency]) {
            $this->anOrder(id: $id, reference: $reference, amount: 3.750, paymentStatus: 'paid');
            $this->aCapture(reference: $reference, amount: 3.745, currency: $currency);
        }

        $finding = $this->finding('gateway_amount_mismatch');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(['12'], array_column($finding['rows'], 'reference'), 'five fils are money, and half a halala is what splitting a riyal leaves');
    }

    public function test_a_commission_is_judged_to_the_smallest_coin_of_its_orders_currency(): void
    {
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        $this->createTheCommissionLedgerTable(fresh: true);

        foreach ([14 => 'KWD', 15 => 'SAR'] as $id => $currency) {
            $this->anOrder(id: $id, reference: "ORD-{$id}", amount: 10.00, paymentStatus: 'paid');
            DB::table('orders')->where('id', $id)->update(['currency_code' => $currency, 'admin_commission' => 1.005]);
            DB::table('order_item_commissions')->insert([
                'order_id' => $id, 'order_details_id' => $id, 'seller_id' => 1, 'seller_is' => 'seller', 'commissionable_amount' => 10, 'commission_amount' => 1,
                'seller_net_amount' => 9, 'currency' => $currency, 'created_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
            ]);
        }

        $finding = $this->finding('commission_does_not_reconcile');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(['14'], array_column($finding['rows'], 'reference'));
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

    /**
     * Every word a writer of the platform puts on an order whose money no gateway took: the two checkouts, the three tills and a marketplace.
     *
     * @return array<string, array{0: string}>
     */
    public static function wordsNoGatewayTookPartIn(): array
    {
        return [
            'cash on delivery, both checkouts' => ['cash_on_delivery'],
            'a described transfer, both checkouts' => ['offline_payment'],
            'the wallet, both checkouts' => ['pay_by_wallet'],
            'cash at a counter' => ['cash'],
            'a card at a counter' => ['card'],
            'the wallet at a counter' => ['wallet'],
            'an order a marketplace was paid for' => ['marketplace_prepaid'],
        ];
    }

    #[DataProvider('wordsNoGatewayTookPartIn')]
    public function test_a_paid_order_no_gateway_took_part_in_is_not_called_paid_with_no_gateway_record_and_a_gateways_is(string $word): void
    {
        $this->anOrder(id: 70, reference: null, amount: 100.00, paymentStatus: 'paid', method: $word);
        $this->anOrder(id: 71, reference: 'ORD-NO-RECORD', amount: 80.00, paymentStatus: 'paid');
        $this->anOrder(id: 72, reference: 'ORD-RECORDED', amount: 60.00, paymentStatus: 'paid');
        $this->aCapture(reference: 'ORD-RECORDED', amount: 60.00);

        $finding = $this->finding('paid_without_gateway_record');

        $this->assertSame('ok', $finding['state'], 'the guard must have answered, or this is a reading of nothing');
        $this->assertSame(['71'], array_column($finding['rows'], 'reference'), "there is no gateway record to look for on an order paid by {$word}");
    }

    /**
     * Which orders get a settlement row when they are placed is a question of its own: the wallet of the website's checkout does, and a counter, a
     * marketplace and the two methods that are settled at the delivery do not.
     */
    #[DataProvider('wordsNoGatewayTookPartIn')]
    public function test_an_order_paid_as_it_was_placed_is_asked_for_its_settlement_row_and_no_other_is(string $word): void
    {
        $this->anOrder(id: 73, reference: null, amount: 100.00, paymentStatus: 'paid', method: $word);
        $this->anOrder(id: 74, reference: 'ORD-NOT-SETTLED', amount: 80.00, paymentStatus: 'paid');
        $this->anOrder(id: 75, reference: 'ORD-SETTLED', amount: 60.00, paymentStatus: 'paid');
        $this->aSettlement(orderId: 75, status: 'hold');

        $finding = $this->finding('paid_without_settlement');

        $this->assertSame('ok', $finding['state']);
        $listed = array_column($finding['rows'], 'reference');
        sort($listed);
        $this->assertSame($word === 'pay_by_wallet' ? ['73', '74'] : ['74'], $listed);
    }

    /** The cash a courier brings back is the money of a cash-on-delivery order and of nothing else, however the order was delivered. */
    #[DataProvider('wordsNoGatewayTookPartIn')]
    public function test_only_cash_a_courier_collected_is_asked_for_as_undisbursed(string $word): void
    {
        $this->anOrder(id: 76, reference: null, amount: 100.00, paymentStatus: 'paid', method: $word, orderStatus: 'delivered');
        $this->aSettlement(orderId: 76, status: 'hold');
        $this->anOrder(id: 77, reference: null, amount: 100.00, paymentStatus: 'paid', method: 'cash_on_delivery', orderStatus: 'delivered');
        $this->aSettlement(orderId: 77, status: 'disburse');

        $finding = $this->finding('delivered_cod_not_disbursed');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame($word === 'cash_on_delivery' ? ['76'] : [], array_column($finding['rows'], 'reference'));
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

    /**
     * **THE DEFECT THIS CASE RECORDED IS FIXED, AND THE PIN IS TURNED ROUND, 2026-12-01.**
     *
     * `PaymentsPanel::REFERENCE_WIDTH` is **100** in this tree, so the panel now truncates a capture's reference to the width the column
     * really has and no longer excludes a thirty-two character reference as unjoinable: such a capture with no order against it is
     * REPORTED, which is what an operator needs. This case asserted the old behaviour -- count 0 and a note explaining the exclusion by
     * "30 characters" -- and so it failed on MySQL 8 and on MariaDB 11.4.2 in CI run 697 while passing (skipped) on SQLite. The assertions
     * are now the corrected behaviour, and the history is kept on the line because the row class it reveals is new to whoever reads that
     * page: expect the count there to RISE once, and that is not a regression.
     *
     * What the old note said, for the record:
     *
     * `orders.transaction_ref` was `varchar(30)` and is now `varchar(100)`
     * (`2026_11_30_120000_widen_orders_transaction_ref`), because an OPP or HyperPay reference is thirty-two characters and the order
     * kept a cut copy of a reference `payment_requests.transaction_id` kept whole -- which is what made the original-payment refund's
     * join miss and the buyer be refunded at today's rate instead of the rate they paid.
     *
     * `PaymentsPanel::REFERENCE_WIDTH` still says 30, and it is used twice: the capture's reference is TRUNCATED to it before any
     * order is looked up, and a reference longer than it is flagged `reference_too_long` and EXCLUDED from
     * `captured_without_order` with the note "an order could not have been matched to them either way, so their absence is a
     * column-width fact rather than a finding". That reasoning was true at 30 and is false at 100.
     *
     * So the exact class of reference the owner has just fixed is the one the operator's page now hides: a thirty-two character
     * capture with no order against it -- money taken from a customer who has nothing -- is counted as unjoinable instead of being
     * listed as the most expensive row on the page.
     *
     * The lane that found it deliberately changed nothing, because which rows an operator is shown is not a lane's decision; the constant
     * was then raised to 100 on the owner's own widening, and this is the pin following the code rather than the other way about.
     */
    public function test_a_capture_with_a_thirty_two_character_reference_and_no_order_is_reported_now_that_the_column_holds_it(): void
    {
        $reference = str_repeat('A', 32);
        $this->assertGreaterThanOrEqual(32, self::referenceWidthTheMigrationDeclares(), 'the premise of this case is that the column holds such a reference');
        $this->anOrder(id: 60, reference: $reference, amount: 100.00, paymentStatus: 'paid');
        $this->assertSame($reference, DB::table('orders')->where('id', 60)->value('transaction_ref'), 'the column really keeps all 32 characters');
        DB::table('orders')->where('id', 60)->delete();

        $this->aCapture(reference: $reference, amount: 480.00);

        $finding = $this->finding('captured_without_order');

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(
            1,
            $finding['count'],
            'the gateway took 480.00 and no order carries the reference, so the panel has to say so: the column holds all 32 characters now '
            . 'and REFERENCE_WIDTH matches it, which is exactly the class of row the exclusion used to hide',
        );
        $this->assertStringNotContainsString(
            '30 characters',
            (string) $finding['note'],
            'the note still explains an exclusion by a width the column has not had since 2026_11_30_120000 widened it to 100',
        );
        $this->assertSame(
            100,
            self::referenceWidthThePanelUses(),
            'the panel reads a width that is not the column\'s, so a reference it could have joined would be cut before any order was looked for',
        );
    }

    /** The width the PANEL uses, read from its own source: a test that asserted the column's width alone could not see the two drift apart. */
    private static function referenceWidthThePanelUses(): int
    {
        $source = (string) file_get_contents(base_path('app/Services/Monitoring/Panels/PaymentsPanel.php'));

        return preg_match('/REFERENCE_WIDTH\s*=\s*(\d+)/', $source, $found) === 1 ? (int) $found[1] : 0;
    }

    /** @return array<string, mixed> */
    private function finding(string $key): array
    {
        $data = app(PaymentsPanel::class)->data('24h', Request::create('/'));

        $this->assertArrayHasKey($key, $data['findings'], "the payments panel publishes no finding named '{$key}'");

        return $data['findings'][$key];
    }

    private function anOrder(int $id, ?string $reference, float $amount, string $paymentStatus, string $method = 'paytabs', string $orderStatus = 'confirmed'): void
    {
        DB::table('orders')->insert([
            'id' => $id,
            'payment_status' => $paymentStatus,
            'order_status' => $orderStatus,
            'payment_method' => $method,
            'transaction_ref' => $reference,
            'order_amount' => $amount,
            'paid_amount' => $paymentStatus === 'paid' ? $amount : 0,
            'admin_commission' => 0,
            'created_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
            'updated_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
        ]);
    }

    private function aCapture(string $reference, float $amount, bool $paid = true, ?int $minutesAgo = null, string $currency = 'SAR'): void
    {
        DB::table('payment_requests')->insert([
            'id' => (string) Str::uuid(),
            'payment_amount' => $amount,
            'currency_code' => $currency,
            'payment_method' => 'paytabs',
            'attribute' => 'order',
            'payment_platform' => 'web',
            'is_paid' => $paid,
            'transaction_id' => $reference,
            'created_at' => now()->subMinutes($minutesAgo ?? self::SETTLED_LONG_AGO),
            'updated_at' => now()->subMinutes($minutesAgo ?? self::SETTLED_LONG_AGO),
        ]);
    }

    private function aSettlement(int $orderId, string $status): void
    {
        DB::table('order_transactions')->insert([
            'order_id' => $orderId,
            'seller_id' => 1,
            'seller_is' => 'admin',
            'order_amount' => 100,
            'seller_amount' => 100,
            'received_by' => 'admin',
            'status' => $status,
            'created_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
            'updated_at' => now()->subMinutes(self::SETTLED_LONG_AGO),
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
     * `orders.transaction_ref` is built at the width THE MIGRATION declares, read out of that migration rather than typed, so this
     * suite cannot be the one that lets the harness drift away from the platform. It was `varchar(30)` and
     * `2026_11_30_120000_widen_orders_transaction_ref` makes it 100 on the owner's decision, which is what the reproducer below is
     * about: the panel's own REFERENCE_WIDTH still says 30.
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
            $table->string('transaction_ref', self::referenceWidthTheMigrationDeclares())->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('paid_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('order_type')->default('default_type');
            $table->string('seller_is')->nullable();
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
            // The two the panel reads beside the status. Without them the read of this table failed whole, and the two findings about a settlement
            // answered "not read" to every case there was.
            $table->string('received_by');
            $table->string('delivered_by')->default('admin');
            $table->string('status')->nullable();
            $table->timestamps();
        });
    }

    private function createThePaymentRequestsTableForTheNextTest(): void
    {
        $this->createPaymentRequestsTable(fresh: true);
    }

    /**
     * The width `orders.transaction_ref` really has, read from the migration that sets it.
     *
     * Read rather than typed, for the reason `BuildsPaymentRequestsTable` gives about its own decimal column: a fixture narrower than
     * production understates the platform exactly as badly as one wider than it overstates it, and this is the column the owner has
     * just changed. A migration that stops naming the column is a failure here rather than a quiet fall back to the old width.
     */
    private static function referenceWidthTheMigrationDeclares(): int
    {
        $migration = (string) file_get_contents(database_path('migrations/2026_11_30_120000_widen_orders_transaction_ref.php'));

        if (preg_match('/private const WIDTH = (\\d+);/', $migration, $matches) !== 1) {
            throw new \RuntimeException('No migration says what width orders.transaction_ref has.');
        }

        return (int) $matches[1];
    }
}

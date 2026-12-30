<?php

namespace Tests\Feature\Concurrency;

use App\Models\StockMovement;
use App\Services\Marketplace\GoodsThatCameBack;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReturnReceiptSchema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * The two writers of an order line's stock, racing, against a real engine.
 *
 * A line's units are a budget (App\Services\Marketplace\RestockBudget): the return receipt spends what it
 * receives and the order status writer spends the remainder. Both read that budget before they spend it, so
 * without a lock two processes can read the same unspent units and both put them back. The line row is what
 * serialises them — the receipt locks it, and the status writer's conditional marker flip locks it too.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so the race cannot happen there.
 */
class RestockBudgetConcurrencyTest extends TestCase
{
    use BuildsReturnReceiptSchema;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        $this->buildReturnReceiptSchema();
        $this->buildOrdersTable();
        // A shop that has every returned order go straight back on the shelf: both writers then draw on one budget.
        DB::table('business_settings')->insert(['type' => GoodsThatCameBack::SWITCH, 'value' => '0']);
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            Schema::dropIfExists('orders');
            Schema::dropIfExists('order_details_rewards');
            $this->dropReturnReceiptSchema();
        }
        parent::tearDown();
    }

    /**
     * `orders` as the status writer reads it: an id, a payment method (the channel-order marker looks at it) and its lines.
     *
     * `Order::details()` orders its lines by `seller_id`, which the receipt schema does not carry, so the column is added
     * here rather than in the shared trait the return-receipt tests use. `products.status` likewise: the PANEL copy of the
     * writer loads `details.product`, and the Product relation is scoped to `status = 1` -- which only a real engine
     * reports, because SQLite skips every test in this file.
     */
    private function buildOrdersTable(): void
    {
        Schema::table('order_details', static fn (Blueprint $table) => $table->unsignedBigInteger('seller_id')->nullable());
        Schema::table('products', static fn (Blueprint $table) => $table->boolean('status')->default(1));

        // The columns the ORDER EDIT writer writes on a line, which the shared receipt schema does not infer. Added
        // here rather than in the worker: several workers run at the same instant and two of them adding one column
        // is `1060 Duplicate column name`, which is a fixture failing and not a race being measured.
        Schema::table('order_details', static function (Blueprint $table): void {
            $table->longText('product_details')->nullable();
            $table->string('digital_file_after_sell')->nullable();
            $table->unsignedBigInteger('shipping_method_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('price', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('tax_model')->nullable();
            $table->string('payment_status')->nullable();
            $table->text('variation')->nullable();
            $table->integer('refund_request')->default(0);
            $table->timestamp('refund_started_at')->nullable();
        });

        // The edit writer prunes this table by LINE (`whereNotIn order_details_id`), so the column is here and not
        // only the order id: without it SQLite would read the unresolvable name as a string and the condition would
        // always be true, which is the trap `RestockThroughTheRealRoutesTest` records against the same table.
        Schema::dropIfExists('order_details_rewards');
        Schema::create('order_details_rewards', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->string('reward_type')->nullable();
            $table->json('reward_details')->nullable();
            $table->decimal('reward_amount', 40, 20)->default(0);
            $table->boolean('reward_delivered')->default(false);
            $table->timestamps();
        });

        Schema::dropIfExists('orders');
        Schema::create('orders', static function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('order_status')->default('confirmed');
            $table->string('payment_status')->default('paid');
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });
        DB::table('orders')->insert(['id' => 1, 'payment_method' => 'cash_on_delivery', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stock(int $productId): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('current_stock');
    }

    private function assertEveryWorkerSucceeded(array $reports): void
    {
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    public function test_two_processes_marking_the_same_order_returned_restock_the_line_once(): void
    {
        // Three units left the shelf; one has already come back through a received return, so two are unspent.
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);
        app(\App\Services\Marketplace\ReturnLogisticsService::class)->receive($rma);
        $this->assertSame(11, $this->stock($rma->product_id));

        $reports = ConcurrentRunner::run('returns.change_order_status', array_fill(0, 2, ['order' => 1, 'hold_microseconds' => 300000]));

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(13, $this->stock($rma->product_id), 'three units left the shelf and three came back, however many processes marked the order returned');
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $rma->order_details_id)->value('is_stock_decreased'));
        $this->assertLanguageFilesUnchanged();
    }

    public function test_a_partial_receipt_racing_the_order_being_marked_returned_puts_back_exactly_what_left_the_shelf(): void
    {
        // Three units left the shelf. One comes back as a received return at the same instant as the whole
        // order is marked returned: between them they may put back three units and not one more.
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);

        $reports = ConcurrentRunner::run('returns.receive', [
            ['rma' => $rma->id, 'hold_microseconds' => 300000],
            ['op' => 'returns.change_order_status', 'order' => 1, 'hold_microseconds' => 300000],
        ]);

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(13, $this->stock($rma->product_id), 'whichever of the two got the line first, the shelf gained exactly the three units that left it');
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $rma->order_details_id)->value('is_stock_decreased'));
        $this->assertLessThanOrEqual(
            1,
            StockMovement::where('type', StockMovement::TYPE_RETURN)->where('reference_type', 'return_shipment')->where('reference_id', $rma->id)->count(),
            'the receipt wrote at most one movement row for the return',
        );
        $this->assertLanguageFilesUnchanged();
    }

    /** @return array<string, array{string}> the two copies of the status writer */
    public static function copiesOfTheWriter(): array
    {
        return ['the apps' => ['returns.change_order_status'], 'the panels' => ['returns.change_order_status_panel_copy']];
    }

    /** What ships: the goods of a returned order wait, and are the shop's own. */
    private function goodsWaitForALook(): void
    {
        DB::table('business_settings')->where('type', GoodsThatCameBack::SWITCH)->delete();
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('seller_is')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
        });
        DB::table('orders')->where('id', 1)->update(['seller_is' => 'seller', 'seller_id' => 5]);
        Schema::table('products', static fn (Blueprint $table) => $table->string('product_type')->default('physical'));
    }

    /** Two people take the order up again, two mark it returned again, two receive it: the second round moves three units each way, once. */
    #[DataProvider('copiesOfTheWriter')]
    public function test_two_people_at_every_step_of_a_second_round_move_its_units_once(string $change): void
    {
        $this->goodsWaitForALook();
        $first = $this->returnOf(lineQty: 3, returnQty: 3, stock: 10);
        app(\App\Services\Marketplace\ReturnLogisticsService::class)->receive($first);
        $this->assertSame(13, $this->stock($first->product_id));
        $two = static fn (array $asked): array => array_fill(0, 2, $asked + ['hold_microseconds' => 300000]);

        $this->assertEveryWorkerSucceeded(ConcurrentRunner::run($change, $two(['order' => 1, 'status' => 'processing'])));
        $this->assertSame(10, $this->stock($first->product_id), 'three went out once');

        $this->assertEveryWorkerSucceeded(ConcurrentRunner::run($change, $two(['order' => 1])));
        $waiting = DB::table('return_shipments')->where('created_by_type', GoodsThatCameBack::OPENED_BY)->sole();
        $this->assertSame([3, 10], [(int) $waiting->qty, $this->stock($first->product_id)], 'one return is waited for');

        $received = ConcurrentRunner::run('returns.receive', $two(['rma' => $waiting->id, 'is_fit_for_sale' => true]));
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($received));
        $this->assertSame(13, $this->stock($first->product_id), 'and put back once');
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $first->order_details_id)->value('is_stock_decreased'));
        $this->assertLanguageFilesUnchanged();
    }

    #[DataProvider('copiesOfTheWriter')]
    public function test_goods_that_wait_for_a_look_are_written_down_once_and_their_receipt_puts_back_what_it_says(string $change): void
    {
        $this->goodsWaitForALook();
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);

        $this->assertEveryWorkerSucceeded(ConcurrentRunner::run('returns.receive', [
            ['rma' => $rma->id, 'hold_microseconds' => 300000],
            ['op' => $change, 'order' => 1, 'hold_microseconds' => 300000],
        ]));
        $this->assertEveryWorkerSucceeded(ConcurrentRunner::run($change, array_fill(0, 2, ['order' => 1, 'hold_microseconds' => 300000])));

        $this->assertSame(11, $this->stock($rma->product_id), 'one unit was looked at; the other two are not on sale');
        $waiting = DB::table('return_shipments')->where('created_by_type', GoodsThatCameBack::OPENED_BY)->get();
        $this->assertSame([2, 5], [(int) $waiting->sum('qty'), (int) $waiting->first()->seller_id]);
        $this->assertCount(1, $waiting);
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $rma->order_details_id)->value('is_stock_decreased'));
        $this->assertLanguageFilesUnchanged();
    }

    public function test_two_receipts_of_one_line_at_one_instant_put_back_no_more_than_the_line_held(): void
    {
        $first = $this->returnOf(lineQty: 3, returnQty: 2, stock: 10);
        $second = $first->replicate();
        $second->reference = $first->reference . '-2';
        $second->save();

        $reports = ConcurrentRunner::run('returns.receive', [
            ['rma' => $first->id, 'hold_microseconds' => 300000],
            ['rma' => $second->id, 'hold_microseconds' => 300000],
        ]);

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(13, $this->stock($first->product_id), 'two and then the one unit that was left');
    }

    public function test_the_panel_copy_of_the_status_writer_restocks_the_line_once_when_raced_too(): void
    {
        // OrderRepository::updateStockOnOrderStatusChange is a second, near-identical copy of the same sixty
        // lines and it is the one the admin and vendor panels run. Only OrderManager was ever raced, so the
        // panel copy's lock discipline was unproven on a real engine -- and the two copies really do diverge
        // in coverage, which is what the first round's mutations M9 and M10 showed.
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);
        app(\App\Services\Marketplace\ReturnLogisticsService::class)->receive($rma);
        $this->assertSame(11, $this->stock($rma->product_id));

        $reports = ConcurrentRunner::run('returns.change_order_status_panel_copy', array_fill(0, 2, ['order' => 1, 'hold_microseconds' => 300000]));

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(13, $this->stock($rma->product_id), 'three units left the shelf and three came back, however many panels marked the order returned');
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $rma->order_details_id)->value('is_stock_decreased'));
        $this->assertLanguageFilesUnchanged();
    }

    public function test_a_partial_receipt_racing_the_panel_copy_puts_back_exactly_what_left_the_shelf(): void
    {
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);

        $reports = ConcurrentRunner::run('returns.receive', [
            ['rma' => $rma->id, 'hold_microseconds' => 300000],
            ['op' => 'returns.change_order_status_panel_copy', 'order' => 1, 'hold_microseconds' => 300000],
        ]);

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(13, $this->stock($rma->product_id), 'whichever of the two got the line first, the shelf gained exactly the three units that left it');
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $rma->order_details_id)->value('is_stock_decreased'));
        $this->assertLanguageFilesUnchanged();
    }

    // ---- the FOURTH writer: the order edit screen -------------------------------------------------------------------

    /**
     * Two people saving an edit of the same order at the same instant give the line's unspent units back ONCE.
     *
     * The order edit writer is the fourth writer of an order line's stock, reached by eight controllers, and it was
     * the one with no race at all: this suite raced the receipt and both copies of the status writer, and axis-M's
     * criterion named this as the next step.
     *
     * It is also the writer with the most to lose. It gives back the unspent units of every line it was HANDED --
     * the lines a controller loaded from the request, before any lock -- and then rebuilds the order's lines, which
     * DELETES the ones the edit dropped. So the second process judged a line the first had already removed, and its
     * two questions were asked of different worlds: the claim came from its own stale copy, and the budget from
     * `return_shipments`, which knows nothing about a line being deleted. **Measured before it was closed: 15 units
     * on a shelf that 13 had ever left, and 17 with four processes.** The repair is one locking read answering both
     * questions instead of one of them.
     */
    public function test_two_order_edits_of_one_order_give_the_lines_unspent_units_back_once(): void
    {
        // Three units are off the shelf; one has come back through a received return, so two are unspent.
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);
        app(\App\Services\Marketplace\ReturnLogisticsService::class)->receive($rma);
        $this->assertSame(11, $this->stock($rma->product_id));
        $other = $this->aSecondProduct(stock: 5);

        $reports = ConcurrentRunner::run('returns.edit_order_lines', array_fill(0, 2, [
            'order' => 1, 'product' => $other, 'qty' => 1, 'hold_microseconds' => 300000,
        ]));

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(
            13,
            $this->stock($rma->product_id),
            'three units left the shelf and three are back: the second edit must not give back units the first already did',
        );
        // AND A FINDING PINNED RATHER THAN CHANGED, because it is the other direction. Each save re-takes every
        // line it writes ("an edited line is live for all of its units again", which is OrderManager's rule too),
        // so two saves of one edit take the new line's unit TWICE: 5 - 1 - 1. The shelf UNDERSTATES, which cannot
        // oversell, and the alternative is a claim flag on a line the edit has just written -- the writer's own
        // design question and every edit path's business, not this race's. Recorded on axis-M's criterion.
        $this->assertSame(3, $this->stock($other), 'each save takes the new line again: the shelf understates, which cannot oversell');
        $this->assertLanguageFilesUnchanged();
    }

    /**
     * An edit racing a return receipt on a line that SURVIVES the edit: the shelf never gains more than left it.
     *
     * The receipt spends what it receives and the edit spends the remainder, which is the whole point of the budget.
     * What makes this the interesting pair is that the two lock in opposite directions by nature -- the receipt
     * takes its line and then the product, the edit takes every line and then every product -- so it is also the
     * pair that would show a lock cycle if the edit ever took a product before a line.
     *
     * The edit SHRINKS the line here rather than dropping it, which keeps the claim where both writers can read it.
     * Whichever of the two gets the line first, 13 is the ceiling: ten on the shelf and the three that left it.
     */
    public function test_an_order_edit_racing_a_receipt_never_puts_back_more_than_left_the_shelf(): void
    {
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);

        $reports = ConcurrentRunner::run('returns.receive', [
            ['rma' => $rma->id, 'hold_microseconds' => 300000],
            ['op' => 'returns.edit_order_lines', 'order' => 1, 'product' => $rma->product_id, 'qty' => 1, 'hold_microseconds' => 300000],
        ]);

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertLessThanOrEqual(
            13,
            $this->stock($rma->product_id),
            'ten on the shelf and three off it: whichever writer got the line first, the shelf cannot hold more than thirteen',
        );
        $this->assertLessThanOrEqual(
            1,
            StockMovement::where('type', StockMovement::TYPE_RETURN)->where('reference_type', 'return_shipment')->where('reference_id', $rma->id)->count(),
            'the receipt wrote at most one movement row for the return',
        );
        $this->assertLanguageFilesUnchanged();
    }

    /**
     * And the shape that is NOT closed, pinned with its number so nobody has to rediscover it: a receipt whose line
     * the edit has REMOVED puts its units back a second time.
     *
     * The three writers that keep a line record "these units are on the shelf" by setting the line's claim to 0.
     * The edit does not keep the line at all -- it deletes the ones the edit dropped -- so the record goes with it,
     * and a receipt that lands afterwards reads `return_shipments` alone, which says nothing was restocked for a
     * line that is gone. Fourteen units for thirteen that left.
     *
     * NOT repaired here, and the reason is that it is the SAME question the criterion already holds for the owner:
     * what a return naming no order line means (goods arriving without an order, or a mis-typed RMA). A deleted
     * line is that case, arrived at by editing rather than by typing. Refusing the restock would be a decision
     * about goods that have physically arrived, which is not a lock to tighten.
     */
    public function test_a_receipt_whose_line_the_edit_removed_still_puts_its_units_back(): void
    {
        $rma = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);
        $other = $this->aSecondProduct(stock: 5);

        $reports = ConcurrentRunner::run('returns.edit_order_lines', [
            ['order' => 1, 'product' => $other, 'qty' => 1, 'hold_microseconds' => 300000],
            ['op' => 'returns.receive', 'rma' => $rma->id, 'hold_microseconds' => 600000],
        ]);

        $this->assertEveryWorkerSucceeded($reports);
        $this->assertSame(
            14,
            $this->stock($rma->product_id),
            'TODAY: the edit gave back all three and the receipt of one, whose line is gone, gave back a fourth',
        );
        $this->assertNull(
            DB::table('order_details')->where('id', $rma->order_details_id)->first(),
            'and the line the receipt pointed at is the one the edit removed, which is why its claim could not be read',
        );
        $this->assertLanguageFilesUnchanged();
    }

    /**
     * The lock order of the edit writer, measured rather than reasoned about.
     *
     * `lockTheLinesThisEditGivesBack` takes EVERY line in id order before the first product row, and the reason
     * recorded beside it is that `adjustProductStock` holds each product lock until the edit's transaction commits,
     * so a line locked after a product would let one edit hold a product another writer is waiting for while it
     * waits for a line that writer holds. That reasoning had never been run, and a cycle is what an engine reports
     * as 1213.
     *
     * Four processes on one order of two lines and two products, four times over, with a receipt racing them. The
     * shelf arithmetic is the three cases above; this one is about whether anybody is rolled back.
     */
    public function test_four_order_edits_and_a_receipt_on_two_lines_deadlock_no_process(): void
    {
        $first = $this->returnOf(lineQty: 3, returnQty: 1, stock: 10);
        $second = $this->returnOf(lineQty: 2, returnQty: 1, stock: 10);
        $other = $this->aSecondProduct(stock: 40);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $reports = ConcurrentRunner::run('returns.edit_order_lines', [
                ['order' => 1, 'product' => $other, 'qty' => 1, 'hold_microseconds' => 300000],
                ['order' => 1, 'product' => $other, 'qty' => 1, 'hold_microseconds' => 300000],
                ['order' => 1, 'product' => $other, 'qty' => 1, 'hold_microseconds' => 300000],
                ['op' => 'returns.receive', 'rma' => $attempt === 1 ? $first->id : $second->id, 'hold_microseconds' => 300000],
            ]);

            foreach ($reports as $index => $report) {
                $this->assertStringNotContainsString(
                    '1213',
                    (string) ($report['message'] ?? ''),
                    "attempt {$attempt}, worker {$index} was rolled back as a deadlock victim: " . ($report['message'] ?? ''),
                );
                $this->assertTrue($report['ok'], "attempt {$attempt}, worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
            }
        }

        $this->assertLanguageFilesUnchanged();
    }

    /** A product the edit moves the order's lines ONTO, so the units given back are read on the line's own product alone. */
    private function aSecondProduct(int $stock): int
    {
        return (int) DB::table('products')->insertGetId(['current_stock' => $stock, 'variation' => null, 'status' => 1]);
    }
}

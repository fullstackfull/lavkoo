<?php

namespace Tests\Feature\Inventory;

use App\Models\Order;
use App\Models\ReturnShipment;
use App\Models\Seller;
use App\Services\Marketplace\GoodsThatCameBack;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Marketplace\WhatAReturnWithNoLineRestocks;
use App\Models\StockMovement;
use App\Services\Platform\Policy;
use App\Services\Returns\CrossBorderReturn;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Fulfillment\AdminPagesTestCase;

/**
 * The shelf can never gain more units than left it — proved on the routes a person actually works on.
 *
 * `POST admin/orders/status` (admin.orders.status) is the panel's order status change, and
 * `POST admin/marketplace/returns/{id}/receive` (admin.marketplace.returns.receive) is the returns queue
 * receiving goods. Both are driven here through the HTTP kernel with the real controllers, the real
 * repository and the real service: the first runs OrderRepository::updateStockOnOrderStatusChange, the
 * second ReturnLogisticsService::receive. Three ways the shelf used to gain units that never left it:
 *
 *  - re-opening a cancelled line drove the variant's quantity in products.variation negative, while
 *    current_stock beside it was floored at zero;
 *  - a partial return received and then the order marked returned put the whole line back on top of the
 *    part already returned (four units back for three that left);
 *  - a return typed for more units than the order line held put the typed figure on the shelf.
 *
 * Each reading below is the three figures that matter together — products.current_stock, the variant's
 * quantity inside products.variation, and the stock_movements rows — because the defects showed up in
 * different ones.
 */
class RestockThroughTheRealRoutesTest extends AdminPagesTestCase
{
    private const PRODUCT = 70;

    private const ORDER = 700;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheTablesTheseRoutesTouch();
        // The readings of a shop that has every returned order go straight back on the shelf. The last section asks what ships: they wait for a look.
        $this->returnedGoodsWaitForALook(false);
    }

    protected function returnedGoodsWaitForALook(bool $wait): void
    {
        app(Policy::class)->save([GoodsThatCameBack::SWITCH => $wait]);
    }

    /**
     * The platform's own tables these two routes read, which the fulfillment schema does not infer.
     *
     * `return_shipments` and `stock_movements` have no migration in this repository (they come from the
     * installation dump), so their columns are what ReturnShipment::$fillable and InventoryService::record()
     * write. The rest are the tables the status-change controller reads on its way past the stock writer,
     * with only the columns it asks for.
     */
    private function buildTheTablesTheseRoutesTouch(): void
    {
        require_once database_path('migrations/2021_04_17_134848_add_column_to_order_details_stock.php');
        (new \AddColumnToOrderDetailsStock())->up();

        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('email')->nullable();
            $table->decimal('wallet_balance', 40, 20)->default(0);
            $table->timestamps();
        });
        Schema::create('order_details_rewards', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            // The order-edit writer prunes this table BY LINE (OrderEditManager, whereNotIn
            // order_details_id). Without the column, SQLite quietly read the unresolvable
            // "order_details_id" as the STRING 'order_details_id' and the condition was always true, so
            // four of the tests below passed for the wrong reason; MariaDB said "Unknown column". The
            // real engine is the only one that reports this.
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->string('reward_type')->nullable();
            $table->json('reward_details')->nullable();
            $table->decimal('reward_amount', 40, 20)->default(0);
            $table->boolean('reward_delivered')->default(false);
            $table->timestamps();
        });
        Schema::create('order_status_histories', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('status')->nullable();
            $table->string('cause')->nullable();
            $table->timestamps();
        });
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('order_edit_histories', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('order_due_amount', 40, 20)->default(0);
            $table->decimal('order_return_amount', 40, 20)->default(0);
            $table->string('order_due_payment_status')->nullable();
            $table->string('order_due_payment_method')->nullable();
            $table->string('order_return_payment_status')->nullable();
            $table->timestamps();
        });
        Schema::create('referral_customers', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('delivered_notify')->default(false);
            $table->timestamps();
        });
        Schema::create('return_shipments', static function (Blueprint $table): void {
            $table->id();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->unsignedBigInteger('refund_request_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->integer('qty')->default(1);
            $table->string('reason')->nullable();
            $table->string('status', 20)->default(ReturnShipment::STATUS_AUTHORIZED);
            $table->boolean('restock')->default(1);
            $table->string('carrier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_type', 24)->nullable();
            $table->timestamp('round_closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_movements', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('type', 24);
            $table->integer('qty_change');
            $table->integer('balance_after')->nullable();
            $table->string('reason', 40)->nullable();
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('created_by_type', 24)->nullable();
            $table->timestamps();
        });
    }

    /** One paid order of `$quantity` units that have already left the shelf (is_stock_decreased = 1). */
    protected function soldLine(int $quantity, int $stock = 50, ?string $variant = null, ?array $variations = null): int
    {
        DB::table('products')->insert([
            'id' => self::PRODUCT, 'name' => 'Product', 'added_by' => 'admin', 'product_type' => 'physical',
            'current_stock' => $stock, 'variation' => json_encode($variations ?? []), 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('orders')->insert([
            'id' => self::ORDER, 'customer_id' => 1, 'is_guest' => 1, 'order_status' => 'confirmed',
            'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery', 'seller_is' => 'admin',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('order_details')->insertGetId([
            'order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => $quantity, 'price' => 10,
            'variant' => $variant, 'is_stock_decreased' => 1, 'delivery_status' => 'confirmed',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The panel's order status change: POST admin/orders/status. */
    protected function changeStatusThroughThePanel(string $status): void
    {
        $this->post(route('admin.orders.status'), ['id' => self::ORDER, 'order_status' => $status])
            ->assertOk()
            ->assertJson(['status' => 1]);
    }

    /** The returns queue receiving goods: POST admin/marketplace/returns/{id}/receive. */
    protected function receiveThroughThePanel(ReturnShipment $rma, bool $isFitForSale = true): void
    {
        $this->post(route('admin.marketplace.returns.receive', $rma->id), ['is_fit_for_sale' => (int) $isFitForSale])->assertRedirect();
    }

    /** The returns queue authorising a return: POST admin/marketplace/returns/store, exactly the form's own fields. */
    protected function authorizeThroughThePanel(array $fields): ReturnShipment
    {
        $this->post(route('admin.marketplace.returns.store'), $fields + ['qty' => 1, 'restock' => 1])->assertRedirect();

        return ReturnShipment::orderByDesc('id')->firstOrFail();
    }

    protected function authorizedReturn(int $quantity, int $lineId): ReturnShipment
    {
        return ReturnShipment::create([
            'reference' => 'RMA-' . $quantity . '-' . $lineId . '-' . (ReturnShipment::count() + 1),
            'order_id' => self::ORDER,
            'order_details_id' => $lineId,
            'product_id' => self::PRODUCT,
            'seller_id' => 7,
            'qty' => $quantity,
            'reason' => 'damaged_box',
            'status' => ReturnShipment::STATUS_AUTHORIZED,
            'restock' => true,
        ]);
    }

    private function beforeAReturnKnowsItsRound(): void
    {
        Schema::table('return_shipments', static fn (Blueprint $table) => $table->dropColumn('round_closed_at'));
    }

    /** The text of the toasts the last request flashed -- what the operator actually reads. */
    protected function toastsTheOperatorSees(): array
    {
        return array_map(
            static fn (array $toast): string => (string) ($toast['message'] ?? ''),
            array_values((array) session('laravel-toaster-magic::messages', [])),
        );
    }

    /** The shelf and the line's claim on it: [products.current_stock, order_details.is_stock_decreased]. */
    protected function shelfAndClaim(int $lineId): array
    {
        return [
            (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock'),
            (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'),
        ];
    }

    /** The three figures that matter: current_stock, the variant's quantity, and the product's movements as [qty_change, balance_after, note]. */
    protected function reading(?string $variant = null): array
    {
        $product = DB::table('products')->where('id', self::PRODUCT)->first();
        $variations = json_decode((string) $product->variation, true) ?: [];

        return [
            'current_stock' => (int) $product->current_stock,
            'variant_qty' => $variant === null ? null : (int) (collect($variations)->firstWhere('type', $variant)['qty'] ?? 0),
            'movements' => StockMovement::where('product_id', self::PRODUCT)->orderBy('id')
                ->get()
                ->map(static fn (StockMovement $m): array => [$m->type, (int) $m->qty_change, (int) $m->balance_after, $m->note])
                ->all(),
        ];
    }

    // ---- (a) re-opening a cancelled line ---------------------------------------------------------------------------------

    public function test_re_opening_a_cancelled_line_through_the_panel_never_drives_the_variant_below_zero(): void
    {
        $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);

        $this->changeStatusThroughThePanel('canceled');
        $cancelled = [StockMovement::TYPE_RETURN, 3, 53, 'canceled'];
        $this->assertSame(['current_stock' => 53, 'variant_qty' => 23, 'movements' => [$cancelled]], $this->reading('Red'));

        // Out of band, in the product form, the shelf is emptied while the order sits cancelled.
        DB::table('products')->where('id', self::PRODUCT)->update([
            'current_stock' => 1, 'variation' => json_encode([['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 1]]),
        ]);

        $this->changeStatusThroughThePanel('processing');

        $this->assertSame(
            ['current_stock' => 0, 'variant_qty' => 0, 'movements' => [$cancelled, [StockMovement::TYPE_RETURN, -1, 0, 'processing (3 asked for)']]],
            $this->reading('Red'),
            'one unit on the shelf cannot pay for three: both figures stop at zero, neither goes negative',
        );
    }

    /** @return array<string, array{string}> the two writers of a status: the panels' and the one the apps reach */
    public static function writersOfAStatus(): array
    {
        return ['the panel' => ['changeStatusThroughThePanel'], 'the apps' => ['changeStatusThroughAnApp']];
    }

    /** The history of a product adds up over a cancellation: what each row leaves is what the row before it left plus its own change. */
    #[DataProvider('writersOfAStatus')]
    public function test_a_cancelled_order_writes_what_it_put_back_and_whose_order_it_was(string $change): void
    {
        $this->soldLine(3);
        DB::table('products')->where('id', self::PRODUCT)->update(['added_by' => 'seller', 'user_id' => 7]);

        foreach (['canceled', 'canceled', 'processing'] as $status) {
            $this->{$change}($status);
        }

        $this->assertSame(
            [[StockMovement::TYPE_RETURN, 3, 53, 'canceled'], [StockMovement::TYPE_RETURN, -3, 50, 'processing']],
            $this->reading()['movements'],
            'a status set twice moves nothing the second time and writes nothing',
        );
        $this->assertSame([['order', self::ORDER, 7]], StockMovement::all()
            ->map(static fn (StockMovement $movement): array => [$movement->reference_type, $movement->reference_id, $movement->seller_id])->unique()->values()->all());
    }

    #[DataProvider('writersOfAStatus')]
    public function test_a_file_that_was_sold_writes_no_movement_when_its_order_is_cancelled(string $change): void
    {
        $this->soldLine(1);
        DB::table('products')->where('id', self::PRODUCT)->update(['product_type' => 'digital']);

        $this->{$change}('canceled');

        $this->assertSame([], $this->reading()['movements'], 'its sale wrote none');
    }

    private function changeStatusThroughAnApp(string $status): void
    {
        OrderManager::getStockUpdateOnOrderStatusChange(Order::findOrFail(self::ORDER), $status);
    }

    // ---- (b) a partial return, then the order marked returned ------------------------------------------------------------

    public function test_a_partial_return_then_the_order_marked_returned_puts_back_exactly_what_left_the_shelf(): void
    {
        $lineId = $this->soldLine(3);

        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->assertSame([
            'current_stock' => 51,
            'variant_qty' => null,
            'movements' => [[StockMovement::TYPE_RETURN, 1, 51, null]],
        ], $this->reading());
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'), 'a partial receipt leaves the marker for the status writer');

        $this->changeStatusThroughThePanel('returned');

        $this->assertSame([
            'current_stock' => 53,
            'variant_qty' => null,
            'movements' => [[StockMovement::TYPE_RETURN, 1, 51, null], [StockMovement::TYPE_RETURN, 2, 53, 'returned']],
        ], $this->reading(), 'three units left the shelf and three came back: 1 by the receipt and the remaining 2 by the status writer');
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'));
    }

    public function test_a_partial_return_received_after_the_order_was_marked_returned_puts_nothing_back(): void
    {
        $lineId = $this->soldLine(3);
        $this->changeStatusThroughThePanel('returned');
        $this->assertSame(53, $this->reading()['current_stock']);

        $this->receiveThroughThePanel($rma = $this->authorizedReturn(1, $lineId));

        $this->assertSame(53, $this->reading()['current_stock'], 'the status writer put the whole line back: a part of it cannot come back again');
        $this->assertSame([[StockMovement::TYPE_RETURN, 3, 53, 'returned']], $this->reading()['movements'], 'the receipt that put nothing back writes nothing');
        $this->assertSame(ReturnShipment::STATUS_RECEIVED, $rma->fresh()->status);
    }

    public function test_two_partial_returns_that_together_complete_the_line_leave_its_marker_claimed(): void
    {
        $lineId = $this->soldLine(3);

        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'), 'one of three units back: the line is still a line whose stock is taken');

        $this->receiveThroughThePanel($this->authorizedReturn(2, $lineId));

        $this->assertSame(53, $this->reading()['current_stock'], 'three units left the shelf and three came back, in two receipts');
        $this->assertSame(
            0,
            (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'),
            'the claim is on the cumulative returned quantity: the receipt that completes the line takes the marker, '
            . 'so the flag does not go on saying the units are off the shelf while they are on it',
        );

        // And the status writer, finding the marker already taken, adds nothing.
        $this->changeStatusThroughThePanel('returned');
        $this->assertSame(53, $this->reading()['current_stock']);
    }

    // ---- re-opening a line whose units have partly or wholly come back ------------------------------------------------------

    public function test_re_opening_a_line_after_a_return_takes_all_of_its_units_off_the_shelf_again(): void
    {
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->changeStatusThroughThePanel('returned');
        $this->assertSame(53, $this->reading()['current_stock']);

        $this->changeStatusThroughThePanel('processing');

        $this->assertSame(
            50,
            $this->reading()['current_stock'],
            'the order is live for three units again, so three come off the shelf -- bounding this direction by what '
            . 'returns had put back would leave the shelf offering units an open order has already promised',
        );
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'));
    }

    public function test_re_opening_a_line_whose_whole_quantity_came_back_takes_all_of_it_off_the_shelf_again(): void
    {
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(3, $lineId));
        $this->assertSame(53, $this->reading()['current_stock']);

        $this->changeStatusThroughThePanel('processing');

        $this->assertSame(50, $this->reading()['current_stock']);
    }

    public function test_going_round_the_cycle_again_puts_nothing_back_but_never_drains_the_shelf(): void
    {
        $this->beforeAReturnKnowsItsRound();
        // A known limitation and a defect that grew out of it, so both are pinned here. RestockBudget reads
        // return_shipments, a record over all time and not of the current cycle: once a line has been
        // re-opened, the units its returns put back have left the shelf again and nothing records that, so a
        // second trip round the cycle restores nothing where it should restore three. That is the limitation,
        // and it is in the safe direction -- the shelf understates what it holds, which cannot oversell.
        //
        // The DEFECT was what that restore of nothing did to the line's claim. is_stock_decreased is the claim
        // on the line's units: 1 means they are off the shelf. The status writer flipped it to 0 before it
        // knew it had nothing to put back, so the record said the units were on the shelf while they were with
        // the customer -- and the NEXT re-open took them off a second time. Round and round, the shelf lost
        // the line's quantity every cycle, without bound: 53, 50, 50, 47, 47, 44, 41. Now the claim is left
        // where it is, so the shelf stops at 50 and the re-open that follows finds the claim already taken and
        // moves nothing.
        //
        // Since `round_closed_at` the budget reads the current round: see the last section. This is the shop whose migration has not run.
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(3, $lineId));
        $this->assertSame(53, $this->reading()['current_stock']);

        for ($cycle = 1; $cycle <= 4; $cycle++) {
            $this->changeStatusThroughThePanel('processing');
            $this->assertSame([50, 1], $this->shelfAndClaim($lineId), "cycle {$cycle}: the line is live for three units again, so three are off the shelf");

            $this->changeStatusThroughThePanel('returned');
            $this->assertSame(
                [50, 1],
                $this->shelfAndClaim($lineId),
                "cycle {$cycle}: nothing is put back (the limitation), and the claim stays with the line so the "
                . 'next re-open cannot take the same units off the shelf a second time',
            );
        }
    }

    public function test_the_rest_api_copy_of_the_status_writer_never_drains_the_shelf_either(): void
    {
        $this->beforeAReturnKnowsItsRound();
        // OrderManager::getStockUpdateOnOrderStatusChange is the copy the REST API controllers run (customer
        // cancel, v2/v3 seller, delivery man) and it had the same defect. Driven directly, because no HTTP
        // route in this fixture reaches it; the panel's copy is driven through its route above.
        $lineId = $this->soldLine(3, stock: 10);
        $this->receiveThroughThePanel($this->authorizedReturn(3, $lineId));
        $this->assertSame(13, $this->reading()['current_stock']);

        for ($cycle = 1; $cycle <= 3; $cycle++) {
            OrderManager::getStockUpdateOnOrderStatusChange(Order::findOrFail(self::ORDER), 'processing');
            $this->assertSame([10, 1], $this->shelfAndClaim($lineId), "cycle {$cycle}: re-opened");

            OrderManager::getStockUpdateOnOrderStatusChange(Order::findOrFail(self::ORDER), 'returned');
            $this->assertSame([10, 1], $this->shelfAndClaim($lineId), "cycle {$cycle}: returned again");
        }
    }

    // ---- a receipt that can put nothing back must leave the line's claim alone -------------------------------------------

    public function test_a_second_genuine_return_of_a_re_opened_line_leaves_the_line_claimed(): void
    {
        $this->beforeAReturnKnowsItsRound();
        // The goods really are on the receiving desk a second time, and the budget has no room for them
        // (the limitation pinned above). What this must not do is take the line's claim on the way past:
        // the claim said the units were on the shelf while they were on the desk, and the order status
        // change that followed could not restore them either, because the claim was already gone.
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(3, $lineId));
        $this->changeStatusThroughThePanel('processing');
        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));

        $second = $this->authorizedReturn(3, $lineId);
        $this->receiveThroughThePanel($second);

        $this->assertSame([50, 1], $this->shelfAndClaim($lineId), 'nothing goes back, and the claim stays with the line');
        $this->assertSame(ReturnShipment::STATUS_RECEIVED, $second->fresh()->status, 'a receipt that restocked nothing is received, not restocked');
        $moved = [[StockMovement::TYPE_RETURN, 3, 53, null], [StockMovement::TYPE_RETURN, -3, 50, 'processing']];
        $this->assertSame($moved, $this->reading()['movements'], 'and writes no movement row for a non-event');

        $this->changeStatusThroughThePanel('returned');
        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));
        $this->assertSame($moved, $this->reading()['movements'], 'nor does the status that puts nothing back');
    }

    public function test_a_receipt_against_a_line_of_no_units_takes_neither_stock_nor_the_claim(): void
    {
        // A line of quantity zero holds no units, so there is nothing to put back. The claim used to be
        // flipped all the same, because "this return completes the line" is true of any return against a
        // line of nothing.
        $lineId = $this->soldLine(0);

        $this->receiveThroughThePanel($rma = $this->authorizedReturn(2, $lineId));

        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));
        $this->assertSame(ReturnShipment::STATUS_RECEIVED, $rma->fresh()->status);
    }

    public function test_a_partial_receipt_after_the_line_went_round_the_cycle_leaves_the_claim_alone(): void
    {
        $this->beforeAReturnKnowsItsRound();
        // Two partial receipts complete the line, the order is re-opened, and a third partial arrives.
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->receiveThroughThePanel($this->authorizedReturn(2, $lineId));
        $this->assertSame([53, 0], $this->shelfAndClaim($lineId));

        $this->changeStatusThroughThePanel('processing');
        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));

        $this->receiveThroughThePanel($third = $this->authorizedReturn(1, $lineId));

        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));
        $this->assertSame(ReturnShipment::STATUS_RECEIVED, $third->fresh()->status);
        $this->assertSame([1, 2, -3], array_column($this->reading()['movements'], 1), 'the two receipts that put units back and the order opened again, and no row for the third receipt');
    }

    // ---- the route a person creates a return on --------------------------------------------------------------------------

    public function test_a_return_authorized_in_the_panel_puts_back_what_left_the_shelf_and_no_more(): void
    {
        // The returns queue's form (admin-views/marketplace/returns.blade.php) offers an order and a product
        // and NO line, so every return authorised by hand carried order_details_id = null -- and with no line
        // there is no budget, no cap and no claim. The receipt put its typed quantity on the shelf and the
        // order status writer then put the whole line back on top of it: 50 -> 53 -> 56 for three units that
        // left. The whole mechanism was dormant on the one route that creates returns by hand.
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);

        $rma = $this->authorizeThroughThePanel(['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 3]);

        $this->assertSame($lineId, (int) $rma->order_details_id, 'the order and the product name exactly one line, so the return is for that line');

        $this->receiveThroughThePanel($rma);
        $this->assertSame(['current_stock' => 53, 'variant_qty' => 23, 'movements' => [[StockMovement::TYPE_RETURN, 3, 53, null]]], $this->reading('Red'));

        $this->changeStatusThroughThePanel('returned');

        $this->assertSame(
            ['current_stock' => 53, 'variant_qty' => 23, 'movements' => [[StockMovement::TYPE_RETURN, 3, 53, null]]],
            $this->reading('Red'),
            'three units left the shelf and three came back -- not six, and the variant moves with current_stock',
        );
        $this->assertSame([53, 0], $this->shelfAndClaim($lineId));
    }

    public function test_a_partial_return_is_a_shape_the_panel_can_create_and_it_restocks_once(): void
    {
        // Criterion 5's case (b) end to end on production routes, without a hand-built RMA anywhere: the
        // operator authorises a return for ONE unit of a line of three in the returns queue, receives it, and
        // marks the order returned. Both figures come from the two routes and the quantity from the form.
        //
        // Until the line was identified this shape could not be created at all -- the panel's form produced
        // no line, and the two refund-driven creators pass the line's whole quantity -- so a reviewer was
        // right that nothing in production could make a partial return against a known line. It can now.
        $lineId = $this->soldLine(3);

        $partial = $this->authorizeThroughThePanel(['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 1]);
        $this->assertSame([$lineId, 1], [(int) $partial->order_details_id, (int) $partial->qty], 'a partial return of a known line, made by the form');

        $this->receiveThroughThePanel($partial);
        $this->assertSame([51, 1], $this->shelfAndClaim($lineId));

        $this->changeStatusThroughThePanel('returned');

        $this->assertSame([53, 0], $this->shelfAndClaim($lineId), 'three units left the shelf: one back by the receipt, two by the status writer');
        $this->assertSame([[StockMovement::TYPE_RETURN, 1, 51, null], [StockMovement::TYPE_RETURN, 2, 53, 'returned']], $this->reading()['movements']);
    }

    public function test_a_return_above_the_lines_quantity_is_a_shape_the_panel_can_create_and_it_is_clamped(): void
    {
        // Criterion 5's case (c), likewise through the form: the operator types 5 against a line of 2.
        $lineId = $this->soldLine(2);

        $tooMany = $this->authorizeThroughThePanel(['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 5]);
        $this->assertSame([$lineId, 5], [(int) $tooMany->order_details_id, (int) $tooMany->qty]);

        $this->receiveThroughThePanel($tooMany);

        $this->assertSame([52, 0], $this->shelfAndClaim($lineId), 'two units left the shelf, so two came back');
        $this->assertSame([[StockMovement::TYPE_RETURN, 2, 52, 'asked for 5, the line held 2']], $this->reading()['movements']);
        $this->assertSame(5, (int) $tooMany->fresh()->qty, 'what the operator typed is kept on the record');
        $this->assertContains(
            translate('more_units_were_asked_for_than_the_line_held_only_the_lines_units_were_restocked') . ': 5 → 2',
            $this->toastsTheOperatorSees(),
        );
    }

    public function test_a_line_belonging_to_another_order_is_not_the_line_a_return_is_for(): void
    {
        // Nothing validated the line id, so a mistyped one clamped this return against a stranger's line and
        // flipped THAT order's claim -- after which the stranger's own return could restore nothing.
        $lineId = $this->soldLine(3);
        DB::table('orders')->insert([
            'id' => 701, 'customer_id' => 1, 'is_guest' => 1, 'order_status' => 'confirmed', 'payment_status' => 'paid',
            'payment_method' => 'cash_on_delivery', 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $strangersLine = (int) DB::table('order_details')->insertGetId([
            'order_id' => 701, 'product_id' => self::PRODUCT, 'qty' => 1, 'price' => 10, 'is_stock_decreased' => 1,
            'delivery_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $rma = $this->authorizeThroughThePanel([
            'order_id' => self::ORDER, 'order_details_id' => $strangersLine, 'product_id' => self::PRODUCT, 'qty' => 3,
        ]);

        $this->assertSame($lineId, (int) $rma->order_details_id, "a line id from order 701 is not used for a return on order 700");

        $this->receiveThroughThePanel($rma);

        $this->assertSame([53, 0], $this->shelfAndClaim($lineId), 'the three units of this order came back, uncapped by a stranger of quantity one');
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $strangersLine)->value('is_stock_decreased'), "the other order's claim on its own unit is untouched");
    }

    /** A line of another product, in the order of the soldLine() above it unless another order is named. */
    private function aLineOfAnotherProduct(int $quantity, int $orderId = self::ORDER): int
    {
        DB::table('products')->insert([
            'id' => 71, 'name' => 'Other', 'added_by' => 'admin', 'product_type' => 'physical', 'current_stock' => 5,
            'variation' => json_encode([]), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('order_details')->insertGetId([
            'order_id' => $orderId, 'product_id' => 71, 'qty' => $quantity, 'price' => 10, 'is_stock_decreased' => 1,
            'delivery_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function claimOf(int $lineId): int
    {
        return (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased');
    }

    /** @return array<string, array{string}> */
    public static function eitherReadingOfAReturnWithNoLine(): array
    {
        return ['as it ships' => [WhatAReturnWithNoLineRestocks::AS_TODAY], 'decided' => [WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT]];
    }

    /** The line says how many units went out and carries the claim on them, so a line of another product can answer for neither. */
    #[DataProvider('eitherReadingOfAReturnWithNoLine')]
    public function test_a_line_of_another_product_of_the_order_is_not_the_line_a_return_is_for(string $reading): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => $reading]);
        $lineId = $this->soldLine(2);
        $ofTheOther = $this->aLineOfAnotherProduct(quantity: 9);

        $rma = $this->authorizeThroughThePanel([
            'order_id' => self::ORDER, 'order_details_id' => $ofTheOther, 'product_id' => self::PRODUCT, 'qty' => 9,
        ]);
        $this->assertSame($lineId, (int) $rma->order_details_id, 'the order has one line of the product that comes back');
        $this->receiveThroughThePanel($rma);

        $this->assertSame([52, 0], $this->shelfAndClaim($lineId), 'two units were sold and two came back, whatever another line holds');
        $this->assertSame(1, $this->claimOf($ofTheOther), 'and the other product keeps the claim on its own units');
    }

    #[DataProvider('eitherReadingOfAReturnWithNoLine')]
    public function test_a_line_given_with_no_order_is_used_only_when_it_holds_the_returned_product(string $reading): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => $reading]);
        $lineId = $this->soldLine(2);
        $ofTheOther = $this->aLineOfAnotherProduct(quantity: 9);

        $ofItsOwn = $this->authorizeThroughThePanel(['order_details_id' => $lineId, 'product_id' => self::PRODUCT, 'qty' => 5]);
        $this->assertSame($lineId, (int) $ofItsOwn->order_details_id);
        $this->receiveThroughThePanel($ofItsOwn);
        $this->assertSame([52, 0], $this->shelfAndClaim($lineId), 'the line held two');

        $ofAnother = $this->authorizeThroughThePanel(['order_details_id' => $ofTheOther, 'product_id' => self::PRODUCT, 'qty' => 5]);
        $this->assertNull($ofAnother->order_details_id, 'the given line holds another product and no order names a better one');
        $this->receiveThroughThePanel($ofAnother);

        $restocksNothing = $reading === WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT;
        $this->assertSame($restocksNothing ? 52 : 57, $this->reading()['current_stock'], 'it is a return that names no line, and is received as one');
        $this->assertSame(1, $this->claimOf($ofTheOther));
    }

    /** A return that was recorded before its line was checked is checked when its goods arrive. */
    #[DataProvider('eitherReadingOfAReturnWithNoLine')]
    public function test_a_return_already_recorded_against_another_products_line_is_received_against_its_own(string $reading): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => $reading]);
        $lineId = $this->soldLine(2);
        $ofTheOther = $this->aLineOfAnotherProduct(quantity: 9);

        $this->receiveThroughThePanel($rma = $this->authorizedReturn(9, $ofTheOther));

        $this->assertSame([52, 0], $this->shelfAndClaim($lineId));
        $this->assertSame($lineId, (int) $rma->fresh()->order_details_id, 'the units are counted against the line they came back from');
        $this->changeStatusThroughThePanel('returned');
        $this->assertSame(52, $this->reading()['current_stock'], 'the status change finds nothing left to put back');
        $this->assertSame(14, (int) DB::table('products')->where('id', 71)->value('current_stock'), 'and puts all nine units of the other product back');
    }

    #[DataProvider('eitherReadingOfAReturnWithNoLine')]
    public function test_a_return_already_recorded_against_another_products_line_with_no_order_is_received_as_one_with_no_line(string $reading): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => $reading]);
        $this->soldLine(2);
        $ofTheOther = $this->aLineOfAnotherProduct(quantity: 9);
        $rma = $this->authorizedReturn(4, $ofTheOther);
        $rma->update(['order_id' => null]);

        $received = app(ReturnLogisticsService::class)->receive($rma);

        $restocksNothing = $reading === WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT;
        $this->assertSame($restocksNothing ? 50 : 54, $this->reading()['current_stock']);
        $this->assertSame($restocksNothing ? WhatAReturnWithNoLineRestocks::NO_LINE_NAMES_THE_UNITS : null, $received['refused']);
        $this->assertNull($rma->fresh()->order_details_id, 'units of this product are not counted as units of the other line');
        $this->assertSame(1, $this->claimOf($ofTheOther));
    }

    public function test_two_lines_of_one_product_in_one_order_are_left_alone_rather_than_guessed_at(): void
    {
        $this->soldLine(3, variant: 'Red');
        DB::table('order_details')->insert([
            'order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 2, 'price' => 10, 'variant' => 'Blue',
            'is_stock_decreased' => 1, 'delivery_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $rma = $this->authorizeThroughThePanel(['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 1]);

        $this->assertNull($rma->order_details_id, 'the order and the product do not name one line, so none is chosen');
    }

    public function test_a_return_naming_only_a_product_reaches_into_no_order(): void
    {
        // A product on its own must not be attached to whatever order happens to hold the only line of it.
        $this->soldLine(3);

        $rma = $this->authorizeThroughThePanel(['product_id' => self::PRODUCT, 'qty' => 1]);

        $this->assertNull($rma->order_details_id);
    }

    // ---- a return that names NO line: the one case the budget cannot cap (decision of 2026-12-21) ---------------------------
    //
    // TEETH, each mutation applied and restored: removing the no-line branch from ReturnLogisticsService -> 2 red; making an
    // unrecognised setting value refuse instead of reading as the default -> 1 red.

    /**
     * A return with two candidate lines, so the resolver names none. Built through the panel's own form, which is how the shape arises.
     */
    private function aReturnNamingNoLine(int $quantity): ReturnShipment
    {
        $this->soldLine(3, variant: 'Red');
        DB::table('order_details')->insert([
            'order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 2, 'price' => 10, 'variant' => 'Blue',
            'is_stock_decreased' => 1, 'delivery_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $rma = $this->authorizeThroughThePanel(['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => $quantity]);
        $this->assertNull($rma->order_details_id, 'the world is only worth testing while no line is named');

        return $rma;
    }

    /**
     * AS IT SHIPS: the typed quantity goes on the shelf, however much the order actually held.
     *
     * The order holds five units of this product across two lines and the return is typed for fourteen; fourteen go back. This is the
     * defect the owner's register names -- stock created from nothing -- and it is pinned here rather than left to be rediscovered,
     * because the decision ships behind a switch that is OFF and this is therefore still what a shop gets.
     */
    public function test_as_it_ships_a_return_naming_no_line_puts_the_typed_quantity_back_however_large(): void
    {
        $rma = $this->aReturnNamingNoLine(14);

        $this->receiveThroughThePanel($rma);

        $this->assertSame(64, $this->reading()['current_stock'], 'fourteen went back onto a shelf that had let five out: nine invented');
        $this->assertSame(ReturnShipment::STATUS_RESTOCKED, $rma->fresh()->status);
    }

    /** With the decision in force the goods are RECEIVED and the shelf is left alone -- the same shape as the cross-border refusal. */
    public function test_with_the_decision_in_force_a_return_naming_no_line_restocks_nothing(): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT]);
        $rma = $this->aReturnNamingNoLine(14);

        $this->receiveThroughThePanel($rma);

        $this->assertSame(50, $this->reading()['current_stock'], 'nothing was invented');
        $this->assertSame([], $this->reading()['movements'], 'and no movement claims units reached the shelf');
        $this->assertSame(ReturnShipment::STATUS_RECEIVED, $rma->fresh()->status, 'the goods ARE received; it is the shelf that is refused');
    }

    /** And the operator is told why, by name, rather than left to wonder where the units went. */
    public function test_the_receipt_reports_why_no_shelf_would_take_a_return_that_names_no_line(): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT]);
        $rma = $this->aReturnNamingNoLine(4);

        $result = app(ReturnLogisticsService::class)->receive($rma);

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['restocked']);
        $this->assertSame(WhatAReturnWithNoLineRestocks::NO_LINE_NAMES_THE_UNITS, $result['refused']);
        $this->assertSame(0, $result['restocked_units']);
    }

    /**
     * The other way a return comes to name no line: it named one, and an order edit deleted it. The edit gave the line's units back as it took
     * the line away, so units the receipt added would be counted twice, and with the line went everything that could say so. The shelf stays
     * where the edit left it.
     */
    public function test_with_the_decision_in_force_a_return_whose_line_an_edit_deleted_restocks_nothing_and_says_why(): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT]);
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3, stock: 10);
        $rma = $this->authorizeThroughThePanel(['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 1]);
        $this->assertSame($lineId, (int) $rma->order_details_id, 'the return names the line it is for');
        DB::table('products')->insert([
            'id' => 71, 'name' => 'Other', 'added_by' => 'admin', 'product_type' => 'physical', 'current_stock' => 5,
            'variation' => json_encode([]), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $writer->addAndUpdateProductsInOrderDetails(
            Order::with('details')->findOrFail(self::ORDER),
            $this->editedLine(1, null, 71),
            ['applied_tax_cart_list' => []],
        );
        $this->assertNull(DB::table('order_details')->where('id', $lineId)->first(), 'the edit deleted the line');
        $this->assertSame(13, $this->reading()['current_stock'], 'and gave back the three units it was sold for');

        $this->receiveThroughThePanel($rma);

        $this->assertSame(
            ['current_stock' => 13, 'variant_qty' => null, 'movements' => [[StockMovement::TYPE_RETURN, 3, 13, 'order_edited']]],
            $this->reading(),
            'ten on the shelf and three that left it: the receipt has nothing to add to the thirteen',
        );
        $this->assertSame(ReturnShipment::STATUS_RECEIVED, $rma->fresh()->status);
        $this->assertContains(
            'No order line says how many units this return may put back, so none were added to the stock',
            $this->toastsTheOperatorSees(),
        );
    }

    /** Whatever keeps a return off the shelf, the operator reads it in words, in each language the panel speaks. */
    public function test_every_refusal_of_a_restock_has_words_in_every_language(): void
    {
        $refusals = [WhatAReturnWithNoLineRestocks::NO_LINE_NAMES_THE_UNITS, CrossBorderReturn::REFUSAL_SHELF_BELONGS_TO_ANOTHER_MARKET];

        foreach (glob(resource_path('lang/*/new-messages.php')) as $file) {
            $words = require $file;
            foreach ($refusals as $refusal) {
                $this->assertGreaterThan(20, mb_strlen($words[$refusal] ?? ''), $refusal . ' has no words in ' . $file);
                $this->assertNotSame(ucfirst(str_replace('_', ' ', $refusal)), $words[$refusal], $refusal . ' reads as its own key in ' . $file);
            }
        }
    }

    /**
     * THE SWITCH TOUCHES NOTHING ELSE: a return that names its line is capped by the budget on either reading.
     *
     * Without this case the decision could be read as "returns restock less now", which it is not -- it refuses only the restock the
     * platform cannot put a number on.
     */
    public function test_with_the_decision_in_force_a_return_that_names_its_line_is_still_capped_by_the_budget(): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT]);
        $lineId = $this->soldLine(2);

        $this->receiveThroughThePanel($rma = $this->authorizedReturn(5, $lineId));

        $this->assertSame(52, $this->reading()['current_stock'], 'the line held two, so two came back, exactly as on the default reading');
        $this->assertSame(ReturnShipment::STATUS_RESTOCKED, $rma->fresh()->status);
    }

    /** A typo in the setting reads as the default, so a misspelling never silently refuses a restock a shop expects. */
    public function test_an_unrecognised_reading_is_the_default_and_not_a_refusal(): void
    {
        config(['gcc.refunds.what_a_return_with_no_line_restocks' => 'nothing_untill_a_line_names_it']);

        $this->assertSame(WhatAReturnWithNoLineRestocks::AS_TODAY, app(WhatAReturnWithNoLineRestocks::class)->reading());
        $this->assertFalse(app(WhatAReturnWithNoLineRestocks::class)->restocksNothing());
    }

    // ---- (c) a return for more units than the line held --------------------------------------------------------------------

    public function test_a_return_for_more_units_than_the_line_held_restocks_the_lines_quantity_and_says_so(): void
    {
        $lineId = $this->soldLine(2);

        $this->receiveThroughThePanel($rma = $this->authorizedReturn(5, $lineId));

        $this->assertSame([
            'current_stock' => 52,
            'variant_qty' => null,
            'movements' => [[StockMovement::TYPE_RETURN, 2, 52, 'asked for 5, the line held 2']],
        ], $this->reading(), 'two units left the shelf, so two came back — and the movement row records the figure asked for');
        $this->assertSame(ReturnShipment::STATUS_RESTOCKED, $rma->fresh()->status);
        $this->assertSame(5, (int) $rma->fresh()->qty, 'what the operator typed is kept on the return itself');
    }


    // ---- what the operator is told when fewer units go back than were asked for -------------------------------------------

    public function test_a_clamp_caused_by_units_already_back_says_that_and_not_something_untrue(): void
    {
        // Two receipts of 2 against a line of 3. The second is clamped to 1 -- not because 2 is more than the
        // line held (it is not) but because 2 of the line's 3 units were already back. The report said "more
        // units were asked for than the order line held", which is the opposite of the truth, and carried no
        // figure an operator could use to see why.
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(2, $lineId));
        $this->assertSame(52, $this->reading()['current_stock']);

        $this->receiveThroughThePanel($this->authorizedReturn(2, $lineId));

        $this->assertSame(53, $this->reading()['current_stock'], 'one unit of the three was still off the shelf, so one went back');
        $this->assertSame(
            [[StockMovement::TYPE_RETURN, 2, 52, null], [StockMovement::TYPE_RETURN, 1, 53, "asked for 2, 2 of the line's 3 units were already back"]],
            $this->reading()['movements'],
        );
        $this->assertContains(
            translate('some_of_the_lines_units_were_already_back_so_only_the_rest_were_restocked') . ': 2 → 1',
            $this->toastsTheOperatorSees(),
            'the operator is warned, and the warning names the bound that applied',
        );
        $this->assertNotContains(
            translate('more_units_were_asked_for_than_the_line_held_only_the_lines_units_were_restocked') . ': 2 → 1',
            $this->toastsTheOperatorSees(),
        );
    }

    public function test_a_clamp_caused_by_the_lines_size_still_says_so_and_warns_the_operator(): void
    {
        $lineId = $this->soldLine(2);

        $this->receiveThroughThePanel($this->authorizedReturn(5, $lineId));

        $this->assertSame([[StockMovement::TYPE_RETURN, 2, 52, 'asked for 5, the line held 2']], $this->reading()['movements']);
        $this->assertContains(
            translate('more_units_were_asked_for_than_the_line_held_only_the_lines_units_were_restocked') . ': 5 → 2',
            $this->toastsTheOperatorSees(),
        );
    }

    public function test_a_receipt_clamped_all_the_way_to_zero_is_still_reported(): void
    {
        // The clamp's worst case, and the one it used to be silent about: goods are on the receiving desk
        // and not one unit of them can go on the shelf. `clamped` was nulled unless something was restocked,
        // so the operator saw only "Return received" and the audit record carried nothing.
        $lineId = $this->soldLine(2);
        $this->receiveThroughThePanel($this->authorizedReturn(5, $lineId));
        $this->assertSame(52, $this->reading()['current_stock']);

        $second = $this->authorizedReturn(5, $lineId);
        $result = app(ReturnLogisticsService::class)->receive($second);

        $this->assertFalse($result['restocked']);
        $this->assertSame(0, $result['restocked_units']);
        $this->assertSame(
            ['asked' => 5, 'restocked' => 0, 'already_back' => 2, 'line_held' => 2],
            $result['clamped'],
            'already_back is 2 and not the 5 the first return was typed for: what reached the shelf, not what was asked',
        );
        $this->assertSame(52, $this->reading()['current_stock']);
    }

    public function test_the_panel_warns_the_operator_about_a_receipt_clamped_to_nothing(): void
    {
        $lineId = $this->soldLine(2);
        $this->receiveThroughThePanel($this->authorizedReturn(5, $lineId));

        $this->receiveThroughThePanel($this->authorizedReturn(5, $lineId));

        $this->assertContains(
            translate('some_of_the_lines_units_were_already_back_so_only_the_rest_were_restocked') . ': 5 → 0',
            $this->toastsTheOperatorSees(),
            'goods on the desk that the shelf will not take: the operator is the only one who can correct the return',
        );
    }

    public function test_one_lines_return_does_not_spend_another_lines_budget(): void
    {
        // The budget is keyed by the order line. Nothing asserted that, and it is the key the whole mechanism
        // rests on: without it one line's returns would eat every other line's units, including other
        // customers' orders of the same product.
        $red = $this->soldLine(3, variant: 'Red');
        $blue = (int) DB::table('order_details')->insertGetId([
            'order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 2, 'price' => 10, 'variant' => 'Blue',
            'is_stock_decreased' => 1, 'delivery_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->receiveThroughThePanel($this->authorizedReturn(3, $red));
        $this->assertSame([53, 0], $this->shelfAndClaim($red));
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $blue)->value('is_stock_decreased'), "the other line's claim is its own");

        $this->changeStatusThroughThePanel('returned');

        $this->assertSame(
            55,
            $this->reading()['current_stock'],
            'five units left the shelf across two lines and five came back: three through the return, two '
            . "through the status change -- the red line's return spent only the red line's budget",
        );
        $this->assertSame(0, (int) DB::table('order_details')->where('id', $blue)->value('is_stock_decreased'));
    }

    public function test_a_return_that_points_at_no_order_line_still_restocks_its_whole_quantity(): void
    {
        // The returns queue lets a return name a product and no line (ReturnLogisticsController::store makes
        // order_details_id optional). There is no line, so there is no budget to bound it and nothing to clamp.
        $this->soldLine(2);
        $rma = ReturnShipment::create([
            'reference' => 'RMA-no-line', 'product_id' => self::PRODUCT, 'qty' => 4,
            'status' => ReturnShipment::STATUS_AUTHORIZED, 'restock' => true,
        ]);

        $this->receiveThroughThePanel($rma);

        $this->assertSame([
            'current_stock' => 54,
            'variant_qty' => null,
            'movements' => [[StockMovement::TYPE_RETURN, 4, 54, null]],
        ], $this->reading(), 'a return with no line behaves exactly as it did before: its own quantity, no cap, no note');
        $this->assertSame(ReturnShipment::STATUS_RESTOCKED, $rma->fresh()->status);
    }

    // ---- the shape of the column the restock writes to --------------------------------------------------------------------

    public function test_a_status_change_leaves_the_variation_column_in_the_shape_it_found_it(): void
    {
        // products.variation is an object keyed by variant name in some installations and a list in others.
        // The status writers rebuilt it as a list, so the keyed kind lost its keys -- and the return receipt
        // beside them deliberately preserves them (ReturnReceiptTest pins that), so one event written by two
        // writers left the column in two different shapes.
        $this->soldLine(3, variant: 'Red-L');
        DB::table('products')->where('id', self::PRODUCT)->update([
            'variation' => json_encode(['blue' => ['type' => 'Blue-M', 'qty' => 5], 'red' => ['type' => 'Red-L', 'qty' => 4]]),
        ]);

        $this->changeStatusThroughThePanel('canceled');

        $this->assertSame(
            '{"blue":{"type":"Blue-M","qty":5},"red":{"type":"Red-L","qty":7}}',
            (string) DB::table('products')->where('id', self::PRODUCT)->value('variation'),
            'the keys survive and the returned units land on the right option',
        );
    }

    public function test_the_rest_api_copy_of_the_status_writer_keeps_the_keys_too(): void
    {
        // Two mutations of this survived the first run of my own tests: the route test drives the panel, so
        // OrderManager's copy (the REST API controllers) and the edit writer's copy were unproven.
        $this->soldLine(3, variant: 'Red-L');
        DB::table('products')->where('id', self::PRODUCT)->update([
            'variation' => json_encode(['blue' => ['type' => 'Blue-M', 'qty' => 5], 'red' => ['type' => 'Red-L', 'qty' => 4]]),
        ]);

        OrderManager::getStockUpdateOnOrderStatusChange(Order::findOrFail(self::ORDER), 'canceled');

        $this->assertSame(
            '{"blue":{"type":"Blue-M","qty":5},"red":{"type":"Red-L","qty":7}}',
            (string) DB::table('products')->where('id', self::PRODUCT)->value('variation'),
        );
    }

    public function test_the_order_edit_writer_keeps_the_keys_too(): void
    {
        $writer = $this->orderEditWriter();
        $this->soldLine(3, variant: 'Red-L');
        DB::table('products')->where('id', self::PRODUCT)->update([
            'variation' => json_encode(['blue' => ['type' => 'Blue-M', 'qty' => 5], 'red' => ['type' => 'Red-L', 'qty' => 4]]),
        ]);

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(3, 'Red-L'), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            '{"blue":{"type":"Blue-M","qty":5},"red":{"type":"Red-L","qty":4}}',
            (string) DB::table('products')->where('id', self::PRODUCT)->value('variation'),
            'given back and taken again leaves the figure where it was, and the keys where they were',
        );
    }

    public function test_a_status_change_leaves_a_list_of_variations_a_list(): void
    {
        $this->soldLine(3, variant: 'Red-L', variations: [['type' => 'Blue-M', 'qty' => 5], ['type' => 'Red-L', 'qty' => 4]]);

        $this->changeStatusThroughThePanel('canceled');

        $this->assertSame(
            '[{"type":"Blue-M","qty":5},{"type":"Red-L","qty":7}]',
            (string) DB::table('products')->where('id', self::PRODUCT)->value('variation'),
        );
    }

    // ---- the fourth writer of the same shelf: the order edit screen -------------------------------------------------------

    /**
     * The columns the order-edit writer writes that the fulfillment schema does not infer, and a stand-in
     * for the trait so the real method can be driven without one of its eight controllers' request stacks.
     */
    private function orderEditWriter(): object
    {
        Schema::table('order_details', static function (Blueprint $table): void {
            $table->string('digital_file_after_sell')->nullable();
            $table->unsignedBigInteger('shipping_method_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->boolean('refund_request')->default(0);
            $table->timestamp('refund_started_at')->nullable();
        });

        return new class {
            use \App\Traits\OrderEditManager;
        };
    }

    /** One edited line of the product, as the edit screens hand it to the writer. */
    private function editedLine(int $quantity, ?string $variant = null, int $productId = self::PRODUCT): array
    {
        return [[
            'product_id' => $productId, 'variant' => $variant, 'qty' => $quantity, 'price' => 10, 'discount' => 0,
            'seller_id' => null, 'product_details' => null, 'tax_model' => 'exclude',
            'delivery_status' => 'confirmed', 'payment_status' => 'paid', 'variation' => null,
        ]];
    }

    public function test_the_order_edit_writer_does_not_give_back_units_a_return_already_put_on_the_shelf(): void
    {
        // A FOURTH writer of an order line's stock, reached from the order edit screen by eight controllers.
        // It gave every current line's units back unconditionally before rebuilding the lines, so a line whose
        // goods had already come back was given back a second time. With the quantity unchanged the pair
        // netted zero on the shelf while the line's claim went back to 1 -- the same three units counted as
        // both on the shelf and promised to the customer, which is an oversell by the record.
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);
        $this->receiveThroughThePanel($this->authorizedReturn(3, $lineId));
        $this->assertSame([53, 0], $this->shelfAndClaim($lineId), 'three units left the shelf and three came back');

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(3, 'Red'), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            ['current_stock' => 50, 'variant_qty' => 20, 'movements' => [[StockMovement::TYPE_RETURN, 3, 53, null], [StockMovement::TYPE_RETURN, -3, 50, 'order_edited']]],
            $this->reading('Red'),
            'the edited line is live for three units, so three come off the shelf -- they are not given back first',
        );
        $this->assertSame(1, (int) DB::table('order_details')->where('order_id', self::ORDER)->value('is_stock_decreased'));
    }

    public function test_an_edit_that_drops_a_returned_line_puts_no_units_on_the_shelf(): void
    {
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);
        $this->receiveThroughThePanel($this->authorizedReturn(3, $lineId));
        DB::table('products')->insert([
            'id' => 71, 'name' => 'Other', 'added_by' => 'admin', 'product_type' => 'physical', 'current_stock' => 5,
            'variation' => json_encode([]), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(1, null, 71), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            ['current_stock' => 53, 'variant_qty' => 23, 'movements' => [[StockMovement::TYPE_RETURN, 3, 53, null]]],
            $this->reading('Red'),
            'the three returned units are already on the shelf: dropping the line must not put them there twice',
        );
        $this->assertSame(4, (int) DB::table('products')->where('id', 71)->value('current_stock'), 'and the product the edit bought instead is taken from');
    }

    public function test_an_edit_that_drops_a_line_the_status_writer_already_restored_puts_no_units_on_the_shelf(): void
    {
        // The claim is the only record of this restore. Marking the order returned puts the line back with no
        // return_shipments row behind it, so the budget -- which reads those rows -- still answers "three
        // unspent"; what says the units are already on the shelf is `is_stock_decreased` 0. An edit that
        // asked the budget alone would give the same three units back a second time.
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);
        $this->changeStatusThroughThePanel('returned');
        $this->assertSame([53, 0], $this->shelfAndClaim($lineId), 'the status writer put the whole line back and released its claim');
        DB::table('products')->insert([
            'id' => 71, 'name' => 'Other', 'added_by' => 'admin', 'product_type' => 'physical', 'current_stock' => 5,
            'variation' => json_encode([]), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(1, null, 71), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            ['current_stock' => 53, 'variant_qty' => 23, 'movements' => [[StockMovement::TYPE_RETURN, 3, 53, 'returned']]],
            $this->reading('Red'),
            'the three units are on the shelf already: dropping the line must not put them there twice',
        );
    }

    public function test_the_order_edit_writer_does_not_give_back_units_a_partial_return_already_put_on_the_shelf(): void
    {
        // The fourth writer asked a question of its own -- "is the line's claim still taken?" -- instead of
        // asking how many of the line's units are still off the shelf. A PARTIAL return leaves the claim with
        // the line (only the receipt that completes it takes the claim), so the guard saw 1, read it as "the
        // whole line is still with the customer" and gave back all three units when only two were.
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);
        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->assertSame([51, 1], $this->shelfAndClaim($lineId), 'one of the three units came back and the claim stays with the line');
        DB::table('products')->insert([
            'id' => 71, 'name' => 'Other', 'added_by' => 'admin', 'product_type' => 'physical', 'current_stock' => 5,
            'variation' => json_encode([]), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(1, null, 71), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            ['current_stock' => 53, 'variant_qty' => 23, 'movements' => [[StockMovement::TYPE_RETURN, 1, 51, null], [StockMovement::TYPE_RETURN, 2, 53, 'order_edited']]],
            $this->reading('Red'),
            'two of the three units are still with the customer: dropping the line puts back those two and not the one already back',
        );
    }

    public function test_an_edit_that_shrinks_a_partly_returned_line_gives_back_only_what_is_still_off_the_shelf(): void
    {
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);
        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(1, 'Red'), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            ['current_stock' => 52, 'variant_qty' => 22, 'movements' => [[StockMovement::TYPE_RETURN, 1, 51, null], [StockMovement::TYPE_RETURN, 1, 52, 'order_edited']]],
            $this->reading('Red'),
            'the two units still off the shelf come back and the edited line of one goes off it again: 51 + 2 - 1',
        );
        $this->assertSame(1, (int) DB::table('order_details')->where('id', $lineId)->value('is_stock_decreased'));
    }

    public function test_the_order_edit_writer_floors_the_variant_at_zero(): void
    {
        // The same defect as (a), in the third copy of it: current_stock was floored and the variant's
        // quantity inside products.variation was not.
        $writer = $this->orderEditWriter();
        $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);
        DB::table('products')->where('id', self::PRODUCT)->update([
            'current_stock' => 1, 'variation' => json_encode([['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 1]]),
        ]);

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(10, 'Red'), ['applied_tax_cart_list' => []]);

        $this->assertSame(
            ['current_stock' => 0, 'variant_qty' => 0, 'movements' => [[StockMovement::TYPE_RETURN, -1, 0, 'order_edited']]],
            $this->reading('Red'),
            'four units on the shelf cannot pay for ten: both figures stop at zero',
        );
    }

    public function test_the_seller_app_is_told_the_same_thing_the_panel_is(): void
    {
        $lineId = $this->soldLine(2);
        $rma = $this->authorizedReturn(5, $lineId);
        $rma->update(['seller_id' => 5]);

        // POST api/v3/seller/returns/{id}/receive, as SellerApiAuthMiddleware hands it to the controller.
        $request = Request::create('/api/v3/seller/returns/' . $rma->id . '/receive', 'POST', ['restock' => true]);
        $request['seller'] = (new Seller())->forceFill(['id' => 5]);
        $answer = app(\App\Http\Controllers\RestAPI\v3\seller\SellerReturnController::class)->receive($request, $rma->id);

        $this->assertSame(200, $answer->status());
        $body = $answer->getData(true);
        $this->assertSame(2, $body['restocked_units']);
        $this->assertSame(['asked' => 5, 'restocked' => 2, 'already_back' => 0, 'line_held' => 2], $body['clamped']);
        $this->assertSame(52, $this->reading()['current_stock']);
    }

    // ---- goods that came back wait until somebody looks at them (OPS-03, OPS-20) ------------------------------------------

    /** @return array<string, array{string, string}> each status that brings goods back, by each of the two writers */
    public static function statusesThatBringGoodsBack(): array
    {
        return [
            'returned, in the panel' => ['changeStatusThroughThePanel', 'returned'],
            'failed, in the panel' => ['changeStatusThroughThePanel', 'failed'],
            'returned, by an app' => ['changeStatusThroughAnApp', 'returned'],
            'failed, by an app' => ['changeStatusThroughAnApp', 'failed'],
        ];
    }

    #[DataProvider('statusesThatBringGoodsBack')]
    public function test_goods_of_a_returned_order_stay_off_sale_until_somebody_says_they_are_fit(string $change, string $status): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3, variant: 'Red', variations: [['type' => 'Red', 'price' => 10, 'sku' => 'R', 'qty' => 20]]);

        $this->{$change}($status);
        $this->{$change}($status);

        $this->assertSame(['current_stock' => 50, 'variant_qty' => 20, 'movements' => []], $this->reading('Red'), 'nobody has seen the goods');
        $this->assertSame($status, DB::table('order_details')->where('id', $lineId)->value('delivery_status'));
        $waiting = ReturnShipment::where('order_details_id', $lineId)->get();
        $this->assertCount(1, $waiting, 'a status set twice opens one return');
        $this->assertSame([3, false, true], [$waiting[0]->qty, $waiting[0]->restock, $waiting[0]->isOpen()]);

        $this->receiveThroughThePanel($waiting[0]);

        $this->assertSame(53, $this->reading('Red')['current_stock']);
        $this->assertSame(23, $this->reading('Red')['variant_qty']);
        $this->assertSame([53, 0], $this->shelfAndClaim($lineId));
    }

    #[DataProvider('statusesThatBringGoodsBack')]
    public function test_goods_that_are_not_fit_never_reach_the_shelf_whatever_the_order_is_marked_next(string $change, string $status): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $this->{$change}($status);
        $rma = ReturnShipment::where('order_details_id', $lineId)->sole();

        $this->post(route('admin.marketplace.returns.receive', $rma->id), ['is_fit_for_sale' => 0, 'note' => 'the seal is broken'])->assertRedirect();

        $this->assertSame([ReturnShipment::STATUS_RECEIVED, 'the seal is broken'], [$rma->fresh()->status, $rma->fresh()->note]);
        foreach (['canceled', 'returned', 'failed'] as $next) {
            $this->{$change}($next);
            $this->assertSame([50, 0], $this->shelfAndClaim($lineId), $next);
        }

        $this->{$change}('processing');
        $this->assertSame([47, 1], $this->shelfAndClaim($lineId), 'three other pieces have to be sent now');
    }

    public function test_whoever_marks_the_order_returned_with_the_goods_in_hand_says_it_there(): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);

        $this->post(route('admin.orders.status'), ['id' => self::ORDER, 'order_status' => 'returned', GoodsThatCameBack::FIELD => 1])->assertOk()->assertJson(['status' => 1]);

        $this->assertSame([53, 0], $this->shelfAndClaim($lineId));
        $this->assertSame(0, ReturnShipment::count());
    }

    #[DataProvider('writersOfAStatus')]
    public function test_an_order_taken_up_again_while_its_goods_are_waited_for_keeps_the_figure_of_the_shelf(string $change): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);

        foreach ([1, 2] as $round) {
            $this->{$change}('returned');
            $this->{$change}('processing');
            $this->assertSame([50, 1], $this->shelfAndClaim($lineId), "round {$round}");
            $this->assertSame('processing', DB::table('order_details')->where('id', $lineId)->value('delivery_status'));
            $this->assertSame(0, ReturnShipment::whereIn('status', [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT])->count(), 'nothing is waited for any more');
        }
    }

    #[DataProvider('writersOfAStatus')]
    public function test_a_line_whose_goods_came_back_in_two_conditions_puts_only_the_good_ones_on_the_shelf(string $change): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId), isFitForSale: false);
        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));

        $this->{$change}('returned');
        $rest = ReturnShipment::where('created_by_type', GoodsThatCameBack::OPENED_BY)->sole();
        $this->assertSame(2, $rest->qty, 'one of the three was looked at already');

        $this->receiveThroughThePanel($rest);
        $this->assertSame([52, 0], $this->shelfAndClaim($lineId));

        $this->{$change}('processing');
        $this->assertSame([49, 1], $this->shelfAndClaim($lineId), 'the order is live for three again');
    }

    #[DataProvider('writersOfAStatus')]
    public function test_a_cancelled_order_puts_its_goods_back_at_once_unless_they_are_on_their_way(string $change): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $this->{$change}('canceled');
        $this->assertSame([53, 0], $this->shelfAndClaim($lineId), 'they never left');

        $this->{$change}('processing');
        $this->authorizedReturn(3, $lineId);
        $this->{$change}('canceled');
        $this->assertSame([50, 1], $this->shelfAndClaim($lineId), 'they come back through their return');
    }

    public function test_the_panel_receives_nothing_until_it_is_said_whether_the_goods_are_fit(): void
    {
        $lineId = $this->soldLine(2);
        $rma = $this->authorizedReturn(2, $lineId);

        foreach ([[], ['is_fit_for_sale' => ''], ['is_fit_for_sale' => 'perhaps']] as $answer) {
            $this->post(route('admin.marketplace.returns.receive', $rma->id), $answer)->assertRedirect();
        }

        $this->assertTrue($rma->fresh()->isOpen());
        $this->assertSame([50, 1], $this->shelfAndClaim($lineId));
    }

    public function test_a_seller_app_that_does_not_say_the_goods_are_fit_keeps_them_off_the_shelf(): void
    {
        $lineId = $this->soldLine(2);
        $rma = $this->authorizedReturn(2, $lineId);
        $rma->update(['seller_id' => 5]);
        $request = Request::create('/api/v3/seller/returns/' . $rma->id . '/receive', 'POST');
        $request['seller'] = (new Seller())->forceFill(['id' => 5]);

        $answer = app(\App\Http\Controllers\RestAPI\v3\seller\SellerReturnController::class)->receive($request, $rma->id);

        $this->assertSame([200, false, 0], [$answer->status(), $answer->getData(true)['restocked'], $answer->getData(true)['restocked_units']]);
        $this->assertSame(50, $this->reading()['current_stock']);
    }

    public function test_a_return_expects_no_goods_on_the_shelf_unless_somebody_says_so(): void
    {
        $this->soldLine(2);

        $this->post(route('admin.marketplace.returns.store'), ['order_id' => self::ORDER, 'product_id' => self::PRODUCT, 'qty' => 1])->assertRedirect();

        $this->assertFalse(ReturnShipment::sole()->restock);
    }

    public function test_where_the_installation_does_not_say_a_return_nobody_can_count_puts_nothing_on_the_shelf(): void
    {
        $settings = Env::getRepository();
        $said = $settings->get('GCC_WHAT_A_RETURN_WITH_NO_LINE_RESTOCKS');
        $settings->clear('GCC_WHAT_A_RETURN_WITH_NO_LINE_RESTOCKS');

        try {
            $shipped = (require config_path('gcc.php'))['refunds']['what_a_return_with_no_line_restocks'];
        } finally {
            $said === null || $settings->set('GCC_WHAT_A_RETURN_WITH_NO_LINE_RESTOCKS', $said);
        }

        $this->assertSame(WhatAReturnWithNoLineRestocks::NOTHING_UNTIL_A_LINE_NAMES_IT, $shipped);
    }

    public function test_goods_wait_for_a_look_where_nobody_decided_otherwise(): void
    {
        DB::table('business_settings')->where('type', GoodsThatCameBack::SWITCH)->delete();
        cache()->flush();
        $this->app->forgetInstance(Policy::class);

        $this->assertTrue($this->app->make(GoodsThatCameBack::class)->waitForALook());
    }

    // ---- an order that goes out a second time comes back a second time ----------------------------------------------------

    /** @return array<string, array{string, bool}> both writers of a status, in a shop that looks at the goods and in one that does not */
    public static function writersInBothShops(): array
    {
        return [
            'the panel, goods wait' => ['changeStatusThroughThePanel', true], 'the apps, goods wait' => ['changeStatusThroughAnApp', true],
            'the panel, straight back' => ['changeStatusThroughThePanel', false], 'the apps, straight back' => ['changeStatusThroughAnApp', false],
        ];
    }

    #[DataProvider('writersInBothShops')]
    public function test_goods_that_come_back_a_second_time_are_asked_about_and_put_back_again(string $change, bool $theyWait): void
    {
        $this->returnedGoodsWaitForALook($theyWait);
        $lineId = $this->soldLine(3);

        foreach ([1, 2, 3] as $round) {
            $this->{$change}('returned');
            if ($theyWait) {
                $this->assertSame([50, 1], $this->shelfAndClaim($lineId), "round {$round}: nobody has seen the goods");
                $this->receiveThroughThePanel($this->whatIsWaitedFor(units: 3));
            }
            $this->assertSame([53, 0], $this->shelfAndClaim($lineId), "round {$round}: all three are here");

            $this->{$change}('processing');
            $this->{$change}('confirmed');
            $this->assertSame([50, 1], $this->shelfAndClaim($lineId), "round {$round}: all three are out again");
        }
    }

    #[DataProvider('writersOfAStatus')]
    public function test_the_two_rounds_of_a_line_come_back_in_other_quantities(string $change): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);

        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->{$change}('returned');
        $this->receiveThroughThePanel($this->whatIsWaitedFor(units: 2), isFitForSale: false);
        $this->assertSame([51, 0], $this->shelfAndClaim($lineId), 'one of the three was good');

        $this->{$change}('processing');
        $this->assertSame([48, 1], $this->shelfAndClaim($lineId), 'three others went out');

        $this->receiveThroughThePanel($this->authorizedReturn(2, $lineId));
        $this->{$change}('failed');
        $this->receiveThroughThePanel($this->whatIsWaitedFor(units: 1));
        $this->assertSame([51, 0], $this->shelfAndClaim($lineId), 'all of the second three are back, and not one more');
        $this->{$change}('returned');
        $this->assertSame([51, 0], $this->shelfAndClaim($lineId));
    }

    #[DataProvider('writersOfAStatus')]
    public function test_the_replacement_of_damaged_goods_that_comes_back_whole_goes_on_the_shelf(string $change): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $this->{$change}('returned');
        $this->receiveThroughThePanel($this->whatIsWaitedFor(units: 3), isFitForSale: false);
        $this->{$change}('processing');
        $this->assertSame([47, 1], $this->shelfAndClaim($lineId));

        $this->{$change}('returned');
        $this->receiveThroughThePanel($this->whatIsWaitedFor(units: 3));

        $this->assertSame([50, 0], $this->shelfAndClaim($lineId));
    }

    public function test_whoever_has_the_goods_in_hand_a_second_time_says_it_there_again(): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $this->changeStatusThroughThePanel('returned');
        $this->receiveThroughThePanel($this->whatIsWaitedFor(units: 3));
        $this->changeStatusThroughThePanel('processing');

        $this->post(route('admin.orders.status'), ['id' => self::ORDER, 'order_status' => 'returned', GoodsThatCameBack::FIELD => 1])->assertOk();

        $this->assertSame([53, 0], $this->shelfAndClaim($lineId));
    }

    /** An edited line is live for all of its units, the one a return had put back among them. */
    public function test_an_edited_line_that_is_cancelled_gives_back_all_of_its_units(): void
    {
        $writer = $this->orderEditWriter();
        $lineId = $this->soldLine(3);
        $this->receiveThroughThePanel($this->authorizedReturn(1, $lineId));
        $this->assertSame([51, 1], $this->shelfAndClaim($lineId));

        $writer->addAndUpdateProductsInOrderDetails(Order::with('details')->findOrFail(self::ORDER), $this->editedLine(3), ['applied_tax_cart_list' => []]);
        $this->assertSame(50, $this->reading()['current_stock']);
        $this->changeStatusThroughThePanel('canceled');

        $this->assertSame(53, $this->reading()['current_stock']);
    }

    // ---- small things around a return ------------------------------------------------------------------------------------

    /** @return array<string, array{bool, int}> what is said of the piece that was on its way, and the shelf after it */
    public static function endsOfAReturn(): array
    {
        return ['it is fit' => [true, 53], 'it is not' => [false, 52]];
    }

    #[DataProvider('endsOfAReturn')]
    public function test_the_rest_of_a_cancelled_order_goes_back_when_the_piece_on_its_way_has_come(bool $isFit, int $shelf): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $rma = $this->authorizedReturn(1, $lineId);
        $this->changeStatusThroughThePanel('canceled');

        $this->receiveThroughThePanel($rma, isFitForSale: $isFit);

        $this->assertSame([$shelf, 0], $this->shelfAndClaim($lineId));
    }

    public function test_a_return_that_was_received_meanwhile_is_not_rejected_from_an_older_page(): void
    {
        $rma = $this->authorizedReturn(3, $this->soldLine(3));
        $olderPage = ReturnShipment::find($rma->id);
        $this->receiveThroughThePanel($rma);

        $said = app(ReturnLogisticsService::class)->reject($olderPage);

        $this->assertFalse($said['ok']);
        $this->assertSame(ReturnShipment::STATUS_RESTOCKED, $rma->fresh()->status);
    }

    public function test_a_refund_of_an_order_that_was_marked_returned_joins_the_return_that_waits(): void
    {
        $this->returnedGoodsWaitForALook(true);
        $lineId = $this->soldLine(3);
        $refund = static fn (int $id): ?ReturnShipment => app(ReturnLogisticsService::class)->authorizeForRefund(
            refundRequestId: $id,
            data: ['order_id' => self::ORDER, 'order_details_id' => $lineId, 'product_id' => self::PRODUCT, 'qty' => 3],
        );
        $this->changeStatusThroughThePanel('returned');
        $waiting = $this->whatIsWaitedFor(units: 3);

        $this->assertSame([$waiting->id, 41], [$refund(41)->id, $waiting->fresh()->refund_request_id]);
        $this->assertSame(1, ReturnShipment::count(), 'the goods come back once');

        $this->receiveThroughThePanel($waiting);
        $this->changeStatusThroughThePanel('processing');
        $this->assertNotSame($waiting->id, $refund(42)->id, 'a refund of the next round is about other goods');
    }

    private function whatIsWaitedFor(int $units): ReturnShipment
    {
        $waiting = ReturnShipment::where('created_by_type', GoodsThatCameBack::OPENED_BY)
            ->whereIn('status', [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT])->sole();
        $this->assertSame($units, $waiting->qty);

        return $waiting;
    }

    public function test_the_order_page_asks_for_the_goods_and_the_queue_offers_both_answers(): void
    {
        $this->returnedGoodsWaitForALook(true);
        $asked = view('partials._are-the-goods-fit-for-sale')->render();
        $this->assertStringContainsString('name="' . GoodsThatCameBack::FIELD . '"', $asked);
        $this->assertStringContainsString('data-statuses="returned,failed"', $asked);

        $this->returnedGoodsWaitForALook(false);
        $this->assertStringNotContainsString(GoodsThatCameBack::FIELD, view('partials._are-the-goods-fit-for-sale')->render());

        $this->authorizedReturn(1, $this->soldLine(1));
        ReturnShipment::query()->update(['seller_id' => null]);
        $queue = (string) $this->get(route('admin.marketplace.returns.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<select name="is_fit_for_sale"[^>]*required/', $queue);
        $this->assertStringContainsString('<option value="1">', $queue);
        $this->assertStringContainsString('<option value="0">', $queue);
        $this->assertMatchesRegularExpression('/<label[^>]*for="fit-\d+"[^>]*>\s*Are the goods here/i', $queue, 'the question stands above its answers');
        $this->assertStringContainsString('Save the receipt of the goods', $queue, 'what sends is not called like what opens');
        $this->assertStringContainsString('Still with the customer', $queue);

        ReturnShipment::query()->update(['created_by_type' => GoodsThatCameBack::OPENED_BY]);
        $queue = (string) $this->get(route('admin.marketplace.returns.index'))->assertOk()->getContent();
        $this->assertStringContainsString('With whoever carried it', $queue);
        $this->assertStringNotContainsString('Still with the customer', $queue, 'who never had the goods does not hold them');
    }
}

<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Events\OrderChangedStatus;
use App\Models\Odoo\OdooEvent;
use App\Models\OdooDelivery;
use App\Models\ReturnShipment;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Returns\RecordsReturns;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use PDOException;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\Support\BuildsReturnDumpTables;
use Tests\TestCase;

class DeliveriesAndReturnsTest extends TestCase
{
    use BuildsReturnDumpTables;
    use TellsOfOrders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareOrdersWithOdoo([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->createReturnDumpTables();
        if (!Schema::hasColumn('order_details', 'refund_request')) {
            Schema::table('order_details', static fn (Blueprint $table) => $table->integer('refund_request')->default(0));
        }
        foreach ([OdooDomain::Fulfilment, OdooDomain::Returns] as $domain) {
            $this->setOdooPolicy($this->scope, $domain, SyncDirection::Both, ['operations' => [StepsDeclared::SEND_DELIVERY, StepsDeclared::RECEIVE_RETURN]]);
        }
    }

    public function test_a_split_shipment_and_what_waits_are_rows_of_their_own_and_their_numbers_reach_the_order_in_silence(): void
    {
        Event::fake([OrderChangedStatus::class]);
        $this->openPlace();
        [$sale, $first] = $this->confirmed();
        $this->odoo->put('stock.picking', ['carrier_tracking_ref' => 'T-1'], $first);
        $second = $this->odoo->validate($first, [self::REMOTE_PRODUCT => 1]);
        $this->hearAll();

        $this->assertSame([['done', 'T-1', null], ['assigned', null, $first]], OdooDelivery::query()->orderBy('remote_id')->get()->map(static fn (OdooDelivery $row): array => [$row->state, $row->tracking_number, $row->backorder_of])->all());
        $this->assertSame(['T-1', 'pending'], $this->parcelOfTheOrder());

        $this->odoo->put('stock.picking', ['carrier_tracking_ref' => 'T-2'], $second);
        $this->odoo->validate($second);
        for ($time = 1; $time <= 10; $time++) {
            $this->hearAll();
            $this->tell();
        }
        $this->assertSame(['T-1, T-2', 'pending'], $this->parcelOfTheOrder());
        $this->assertSame(2, OdooDelivery::query()->count());
        $this->assertSame(['sale.order.create', 'sale.order.action_confirm'], $this->odoo->deeds(), 'our own number of the parcel is not sent back as news');
        Event::assertNotDispatched(OrderChangedStatus::class);
        $this->assertSame(8, $this->inTheStore());
    }

    public function test_a_number_somebody_typed_here_is_not_written_over(): void
    {
        $this->openPlace();
        [, $picking] = $this->confirmed();
        DB::table('orders')->update(['third_party_delivery_tracking_id' => 'TYPED']);
        $this->odoo->put('stock.picking', ['carrier_tracking_ref' => 'T-1'], $picking);
        $this->hearAll();

        $this->assertSame('TYPED', $this->parcelOfTheOrder()[0]);
    }

    public function test_when_the_shop_ships_the_delivery_odoo_has_is_named_and_done_and_no_second_one_is_made(): void
    {
        $this->openPlace(['shipping_owner' => KeptBy::Shop]);
        [, $picking] = $this->confirmed();
        $this->change(100, ['third_party_delivery_tracking_id' => 'S-1', 'order_status' => 'processing']);
        $this->tell();
        $this->assertSame(['S-1', 'assigned'], [$this->odoo->records['stock.picking'][$picking]['carrier_tracking_ref'], $this->odoo->records['stock.picking'][$picking]['state']]);

        $this->change(100, ['order_status' => 'out_for_delivery']);
        $this->tell();
        $this->change(100, ['order_status' => 'delivered']);
        $this->tell();
        $this->assertSame('done', $this->odoo->records['stock.picking'][$picking]['state']);
        $this->assertCount(1, $this->odoo->records['stock.picking']);
        $this->assertSame(1, count(array_keys($this->odoo->deeds(), 'stock.picking.button_validate', true)));
    }

    public function test_odoo_ships_nothing_on_our_word_while_its_switch_is_closed_or_nobody_decided_who_ships(): void
    {
        $this->openPlace(['shipping_owner' => KeptBy::Shop]);
        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::Both, ['operations' => []]);
        [, $picking] = $this->confirmed();
        $this->change(100, ['order_status' => 'delivered']);
        $this->assertSame(['told' => 2], $this->tell());

        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::Both, ['operations' => [StepsDeclared::SEND_DELIVERY]]);
        DB::table('odoo_stock_places')->update(['shipping_owner' => 'undecided']);
        $this->change(100);
        $this->tell();
        $this->assertSame('assigned', $this->odoo->records['stock.picking'][$picking]['state']);
    }

    public function test_goods_that_left_here_and_are_not_there_are_not_covered_by_a_part_of_a_delivery(): void
    {
        $this->openPlace(['shipping_owner' => KeptBy::Shop]);
        $this->odoo->records['stock.quant'] = [];
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 1);
        [, $picking] = $this->confirmed();
        $this->change(100, ['order_status' => 'out_for_delivery']);
        $this->tell();

        $this->assertSame('left_here_short_there', $this->reasonAside('delivery:' . $picking));
        $this->assertCount(1, $this->odoo->records['stock.picking']);
    }

    public function test_goods_that_left_there_for_an_order_cancelled_here_are_shown_to_a_person(): void
    {
        $this->openPlace();
        [, $picking] = $this->confirmed();
        DB::table('orders')->update(['order_status' => 'canceled']);
        $this->odoo->validate($picking);
        $this->hearAll();

        $this->assertSame('left_there_cancelled_here', $this->reasonAside('delivery:' . $picking));
    }

    public function test_a_return_received_here_goes_back_there_bound_to_its_delivery_and_the_units_are_counted_once(): void
    {
        $place = $this->openPlace(['receiving_owner' => KeptBy::Shop]);
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        $this->hearAll();
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());

        $return = $this->openReturn(units: 1);
        $this->assertTrue(app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true)['ok']);
        $this->assertSame(8, $this->inTheStore(), 'for sale once Odoo has it, and not before');
        $this->tell();
        $back = array_key_last($this->odoo->records['stock.picking']);
        $move = array_values($this->odoo->movesOf($back))[0];
        $this->assertSame(['done', self::STOCK, array_key_first($this->odoo->movesOf($picking))], [$this->odoo->records['stock.picking'][$back]['state'], $move['location_dest_id'], $move['origin_returned_move_id']]);
        $this->assertEquals([1], array_values(array_filter(array_column($this->odoo->records['sale.order.line'], 'qty_delivered'))), 'one of the two is no longer counted as delivered');

        for ($time = 1; $time <= 10; $time++) {
            $this->hearAll();
            $this->hear($place);
            $this->tell();
            $this->assertSame(9, $this->inTheStore());
        }
        $this->assertCount(2, $this->odoo->records['stock.picking']);
    }

    public function test_where_the_shop_counts_its_deliveries_and_returns_are_told_and_the_status_of_the_order_stays_its_own(): void
    {
        [$sale, $picking] = $this->confirmed();
        $this->assertNull($this->reasonAside());
        $this->change(100, ['order_status' => 'out_for_delivery']);
        $this->tell();
        $this->hearAll();
        $this->assertSame(['done', 'out_for_delivery', 8], [$this->odoo->records['stock.picking'][$picking]['state'], $this->parcelOfTheOrder()[1], $this->inTheStore()]);

        $return = $this->openReturn(units: 1);
        app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true);
        $this->tell();
        $this->hearAll();
        $this->tell();
        $back = array_key_last($this->odoo->records['stock.picking']);
        $move = array_values($this->odoo->movesOf($back))[0];
        $this->assertSame(['done', 1, self::CUSTOMERS, self::STOCK, array_key_first($this->odoo->movesOf($picking))], [
            $this->odoo->records['stock.picking'][$back]['state'], $this->odoo->records['stock.picking'][$back]['picking_type_id'], $move['location_id'], $move['location_dest_id'], $move['origin_returned_move_id'],
        ]);
        $this->assertCount(2, $this->odoo->records['stock.picking']);
        $this->assertSame(9, $this->inTheStore(), 'the shop put it back on its own shelf, and the figure of Odoo moves nothing here');

        $damaged = $this->openReturn(units: 1);
        app(ReturnLogisticsService::class)->receive(rma: $damaged, isFitForSale: false);
        $this->tell();
        $this->assertSame('no_place_for_unfit_goods', $this->reasonAside('return:' . $damaged->id));
    }

    public function test_goods_are_received_when_the_note_for_odoo_fails_and_the_hourly_look_notes_them_once(): void
    {
        $this->confirmed();
        $outbox = app(ShopOutbox::class);
        $this->app->instance(ShopOutbox::class, new class () implements ShopOutbox {
            public function record(ShopEvent $event): void
            {
                throw new QueryException('mysql', 'insert ignore into `odoo_events`', [], new PDOException('Data too long for column'));
            }
        });
        Exceptions::fake();
        $return = $this->openReturn(units: 1);
        $this->assertTrue(app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true)['ok']);
        $this->assertSame([ReturnShipment::STATUS_RESTOCKED, 0], [$return->fresh()->status, OdooEvent::query()->where('name', RecordsReturns::RECEIVED)->count()]);

        $this->app->instance(ShopOutbox::class, $outbox);
        $this->artisan('odoo:note-sales');
        $this->artisan('odoo:note-sales');
        $this->assertSame([(string) $return->id], OdooEvent::query()->where('name', RecordsReturns::RECEIVED)->pluck('local_id')->all());
    }

    public function test_of_two_lines_alike_the_one_the_customer_sends_back_is_the_one_that_comes_back_there(): void
    {
        $this->openPlace(['receiving_owner' => KeptBy::Shop]);
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]);
        $this->place(100, ['order_amount' => '4.750', 'discount_amount' => 0, 'shipping_cost' => 0, 'total_tax_amount' => 0], ['discount' => 0, 'tax' => 0]);
        DB::table('order_taxes')->delete();
        $second = DB::table('order_details')->insertGetId(['order_id' => 100, 'product_id' => self::PRODUCT, 'variant' => '', 'qty' => 1, 'price' => '2.250', 'discount' => 0, 'tax' => 0, 'is_stock_decreased' => 1]);
        $this->change(100);
        $this->tell();
        $this->assertNull($this->reasonAside());
        $this->odoo->validate($this->odoo->pickingOf($this->saleOf(Refs::order(100))['id']));
        $this->hearAll();

        $return = $this->openReturn(units: 1);
        $return->update(['order_details_id' => $second]);
        $this->assertTrue(app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true)['ok']);
        $this->tell();
        $line = app(LinkBook::class)->remoteOf($this->scope, Refs::order(100, line: (string) $second), Refs::SALE_LINE)->id;
        $back = array_values($this->odoo->movesOf(array_key_last($this->odoo->records['stock.picking'])))[0];
        $this->assertSame([$line, 2.25], [$back['sale_line_id'], (float) $this->odoo->records['sale.order.line'][$line]['price_unit']]);
    }

    public function test_damaged_goods_go_to_their_own_shelf_and_are_not_for_sale(): void
    {
        $place = $this->openPlace(['receiving_owner' => KeptBy::Shop]);
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        app(ReturnLogisticsService::class)->receive(rma: $this->openReturn(units: 2), isFitForSale: false);
        $this->tell();
        $this->hear($place);

        $this->assertSame(2.0, (float) collect($this->odoo->records['stock.quant'])->firstWhere('location_id', self::DAMAGED)['quantity']);
        $this->assertSame(8, $this->inTheStore());
    }

    public function test_more_than_odoo_sent_cannot_go_back_there(): void
    {
        $this->openPlace(['receiving_owner' => KeptBy::Shop]);
        $this->confirmed();
        $return = $this->openReturn(units: 2);
        app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true);
        $this->tell();

        $this->assertSame('nothing_left_there_to_return', $this->reasonAside('return:' . $return->id));
        $this->assertCount(1, $this->odoo->records['stock.picking']);
    }

    public function test_what_went_back_already_cannot_go_back_again(): void
    {
        $this->openPlace(['receiving_owner' => KeptBy::Shop]);
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        $returns = [$this->openReturn(units: 1), $this->openReturn(units: 2)];
        foreach ($returns as $return) {
            app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true);
            $this->tell();
        }

        $this->assertSame([null, 'nothing_left_there_to_return'], array_map(fn (ReturnShipment $return): ?string => $this->reasonAside('return:' . $return->id), $returns));
        $this->assertCount(2, $this->odoo->records['stock.picking']);
    }

    public function test_money_given_back_moves_no_goods(): void
    {
        $this->openPlace(['receiving_owner' => KeptBy::Shop]);
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        $before = $this->odoo->deeds();
        $this->change(100, ['payment_status' => 'refunded', 'order_status' => 'returned'], ['refund_request' => 4]);
        $this->openReturn(units: 2);
        $this->tell();

        $this->assertSame($before, $this->odoo->deeds());
    }

    public function test_goods_odoo_received_close_the_one_return_that_is_for_them_and_go_back_on_sale_once(): void
    {
        $place = $this->openPlace();
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        $this->hearAll();
        $return = $this->openReturn(units: 2);
        $back = $this->odooTakesBack($picking, units: 2, to: self::STOCK);
        for ($time = 1; $time <= 10; $time++) {
            $this->hearAll();
            $this->hear($place);
            $this->tell();
        }

        $this->assertSame([ReturnShipment::STATUS_RESTOCKED, 10], [$return->fresh()->status, $this->inTheStore()]);
        $this->assertSame($return->id, OdooDelivery::query()->where('remote_id', $back)->value('return_shipment_id'));
        $this->assertCount(2, $this->odoo->records['stock.picking'], 'what Odoo told us is not told back to it');
    }

    public function test_goods_odoo_put_with_the_damaged_are_received_as_not_for_sale(): void
    {
        $place = $this->openPlace();
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        $this->hearAll();
        $return = $this->openReturn(units: 2);
        $this->odooTakesBack($picking, units: 2, to: self::DAMAGED);
        $this->hearAll();
        $this->hear($place);

        $this->assertSame([ReturnShipment::STATUS_RECEIVED, 8], [$return->fresh()->status, $this->inTheStore()]);
    }

    public function test_goods_that_came_back_without_a_return_of_ours_or_in_another_number_wait_for_a_person(): void
    {
        $this->openPlace();
        [, $picking] = $this->confirmed();
        $this->odoo->validate($picking);
        $this->hearAll();
        $return = $this->openReturn(units: 2);
        $back = $this->odooTakesBack($picking, units: 1, to: self::STOCK);
        $this->hearAll();

        $this->assertSame('return_without_a_case', $this->reasonAside('transfer:' . $back));
        $this->assertSame(ReturnShipment::STATUS_AUTHORIZED, $return->fresh()->status);
    }

    /** @return array{0: int, 1: int} the sale and its delivery there */
    private function confirmed(): array
    {
        $this->place();
        $this->tell();
        $sale = $this->saleOf(Refs::order(100))['id'];

        return [$sale, $this->odoo->pickingOf($sale)];
    }

    private function hearAll(): void
    {
        app(HearingRun::class)->run(evenIfNotDue: true);
    }

    private function openReturn(int $units): ReturnShipment
    {
        return ReturnShipment::create(['order_id' => 100, 'order_details_id' => DB::table('order_details')->value('id'), 'product_id' => self::PRODUCT, 'qty' => $units, 'status' => ReturnShipment::STATUS_AUTHORIZED, 'restock' => true]);
    }

    private function odooTakesBack(int $picking, int $units, int $to): int
    {
        $back = $this->odoo->put('stock.picking', ['name' => 'IN/9', 'state' => 'assigned', 'picking_type_code' => 'incoming', 'company_id' => 1, 'sale_id' => false, 'location_id' => self::CUSTOMERS, 'location_dest_id' => $to]);
        $this->odoo->move(picking: $back, product: self::REMOTE_PRODUCT, units: $units, from: self::CUSTOMERS, to: $to, returned: array_key_first($this->odoo->movesOf($picking)));
        $this->odoo->validate($back);

        return $back;
    }

    /** @return array{0: string|null, 1: string} */
    private function parcelOfTheOrder(): array
    {
        $order = DB::table('orders')->where('id', 100)->first();

        return [$order->third_party_delivery_tracking_id, $order->order_status];
    }
}

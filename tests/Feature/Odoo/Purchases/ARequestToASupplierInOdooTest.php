<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\DirectSupply\GoodsSource;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\DirectOrder;
use App\Models\ExternalOrderMapping;
use App\Models\Odoo\OdooEvent;
use App\Models\Supplier;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Purchases\DirectShipmentsInOdoo;
use App\Services\Odoo\Purchases\RequestsInOdoo;
use Illuminate\Support\Facades\DB;

/** The request the rule of Odoo made is found and tied; only where the owner set that the shop makes it is one made, once; and what Odoo says moves no stock here. */
class ARequestToASupplierInOdooTest extends PurchasesInOdooTestCase
{
    /** @return array{0: ExternalOrderMapping, 1: DirectOrder, 2: DirectOrder} a sale from our shelf (50) and two suppliers (51, 52), whose sale stands in Odoo */
    private function mixedSale(string $sentBy = 'shop'): array
    {
        [$one, $two] = [$this->supplier('One'), $this->supplier('Two')];
        $this->agreement($one, ['request_sent_by' => $sentBy]);
        $this->agreement($two);
        $mapping = $this->channelSale('100');
        $this->addLine($mapping, 51, '80');
        $this->addLine($mapping, 52, '20', quantity: 2);
        $sale = $this->sale($mapping);
        $this->tied('channel_order', $mapping->id, 'sale.order', ['partner_shipping_id' => 900, 'company_id' => 1]);
        foreach ($sale->lines as $index => $line) {
            $this->tied('product', $line->productId, 'product.product');
            $this->tied('channel_order', $mapping->id, 'sale.order.line', ['company_id' => 1], line: (string) $line->targetId);
            app(SourcesOfLines::class)->say($sale, $line, $index === 0 ? GoodsSource::OwnWarehouse : GoodsSource::SupplierDirect, [null, $one->id, $two->id][$index], adminId: 1);
        }
        $this->tied('supplier', $one->id, 'res.partner');
        $this->tied('supplier', $two->id, 'res.partner');
        $orders = app(DirectOrders::class)->prepare($sale, adminId: 1, unitCosts: ['channel_order_line:' . $sale->lines[1]->targetId => '40', 'channel_order_line:' . $sale->lines[2]->targetId => '6']);

        return [$mapping, $orders->firstWhere('supplier_id', $one->id), $orders->firstWhere('supplier_id', $two->id)];
    }

    /** What the rule of Odoo writes for a line of the sale. */
    private function madeByTheRule(DirectOrder $order): int
    {
        $line = $order->lines->sole();

        return $this->odoo->put('purchase.order', ['partner_id' => $this->remoteOf('supplier', $order->supplier_id, 'res.partner'), 'company_id' => 1, 'origin' => 'S00042', 'order_line' => [[0, 0, [
            'product_id' => $this->remoteOf('product', $line->product_id, 'product.product'), 'product_qty' => $line->quantity, 'price_unit' => 40,
            'sale_line_id' => $this->remoteOf('channel_order', $order->sale_id, 'sale.order.line', (string) $line->line_id),
        ]]]]);
    }

    public function test_the_order_the_rule_made_is_tied_and_the_other_one_is_made_once_with_nothing_of_our_own_line(): void
    {
        [, $first, $second] = $this->mixedSale();
        $made = $this->madeByTheRule($first);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($first));
        foreach (range(1, 9) as $time) {
            $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($first, ShopNews::REQUEST_READY));
        }
        $this->assertSame(0, $this->odoo->countCalls('create'), 'The rule had asked this supplier: nothing is written beside it.');
        $this->assertSame([$made], array_keys($this->odoo->records['purchase.order']));

        $this->assertSame([OdooEvent::HELD, 'waits_for_the_rule_of_odoo'], $this->work($second));
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'shop']);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($second));
        foreach (range(1, 9) as $time) {
            $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($second, ShopNews::REQUEST_READY));
        }
        $this->assertSame(1, $this->odoo->countCalls('create'));
        $written = $this->there('purchase.order')[1];
        $this->assertSame([self::DROPSHIP, 900, 1, 12.0], [$written['picking_type_id'], $written['dest_address_id'], $written['company_id'], $written['amount_untaxed']]);
        $this->assertCount(1, $written['order_line'], 'Only the line of this supplier, none of our own shelf and none of the other supplier.');
        $this->assertEquals([2, 6], [$written['order_line'][0][2]['product_qty'], $written['order_line'][0][2]['price_unit']]);
        $this->assertSame([2, 2], [count($this->there('purchase.order')), DirectOrder::query()->count()]);
        $this->assertSame(0, DB::table('stock_movements')->count() + DB::table('purchase_orders')->count());
    }

    public function test_nothing_is_written_while_something_is_unknown(): void
    {
        [, $first] = $this->mixedSale();
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => null]);
        $this->assertSame([OdooEvent::HELD, 'purchase_order_made_by_not_set'], $this->work($first));
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'shop']);
        $this->odoo->records['stock.picking.type'][self::DROPSHIP]['code'] = 'incoming';
        $this->assertSame([OdooEvent::HELD, 'operation_is_not_dropship'], $this->work($first));
        $this->odoo->records['stock.picking.type'][self::DROPSHIP]['code'] = 'dropship';
        DB::table('odoo_links')->where('model', 'sale.order.line')->update(['local_type' => 'not_tied']);
        $this->assertSame([OdooEvent::HELD, 'sale_line_not_there_yet'], $this->work($first));
        DB::table('direct_order_lines')->update(['unit_cost' => null]);
        $this->assertSame([OdooEvent::HELD, 'supplier_cost_unknown'], $this->work($first));
        $this->assertSame(0, $this->odoo->countCalls('create'));
    }

    public function test_a_lost_answer_is_found_again_and_not_asked_a_second_time(): void
    {
        [, $first] = $this->mixedSale();
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'shop']);
        $this->odoo->nextWrites = ['lost_after'];
        $this->work($first);
        $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($first, ShopNews::REQUEST_READY));

        $this->assertSame(1, $this->odoo->countCalls('create') - 1, 'One of each supplier.');
        $this->assertCount(2, $this->there('purchase.order'));
    }

    public function test_confirming_waits_for_its_switch_and_for_a_person(): void
    {
        [, $first] = $this->mixedSale();
        $document = $this->madeByTheRule($first);
        $this->policy(OdooDomain::Dropship, ['confirm_requests' => true]);
        $this->assertSame([OdooEvent::HELD, 'operation_closed'], $this->work($first));
        $this->policy(OdooDomain::Dropship, operations: ['dropship.confirm_request']);
        $this->assertSame([OdooEvent::HELD, 'needs_approval'], $this->work($first));
        $this->assertSame(['40.000000', 'SAR'], $this->shownToThePerson());
        $this->assertSame('draft', $this->odoo->records['purchase.order'][$document]['state']);
        $this->approve('dropship.confirm_request');
        $this->assertSame([OdooEvent::TOLD, null], $this->work($first));
        $this->assertSame('purchase', $this->odoo->records['purchase.order'][$document]['state']);
    }

    /** @return array{0: string, 1: string} */
    private function shownToThePerson(): array
    {
        $asked = DB::table('odoo_approvals')->sole();

        return [number_format((float) $asked->amount, 6, '.', ''), $asked->currency];
    }

    public function test_an_order_two_sales_share_is_neither_confirmed_nor_cancelled_from_here(): void
    {
        [, $first] = $this->mixedSale();
        $document = $this->madeByTheRule($first);
        $this->odoo->put('purchase.order.line', ['order_id' => $document, 'company_id' => 1, 'sale_line_id' => 5555]);
        $this->policy(OdooDomain::Dropship, ['confirm_requests' => true], ['dropship.confirm_request', 'dropship.cancel_request']);
        $this->assertSame([OdooEvent::HELD, 'request_holds_another_sale'], $this->work($first));
        $this->policy(OdooDomain::Dropship, ['confirm_requests' => false]);
        $this->work($first);

        app(DirectOrders::class)->callOff($first, [], 'Not wanted any more', supplierAgreed: true, adminId: 1);
        $this->assertSame([OdooEvent::HELD, 'a_person_changes_it_there'], $this->work($first));
        $this->assertSame('draft', $this->odoo->records['purchase.order'][$document]['state']);
    }

    public function test_a_request_that_was_called_off_is_cancelled_there_once_a_person_agrees(): void
    {
        [, $first] = $this->mixedSale();
        $document = $this->madeByTheRule($first);
        $this->work($first);
        app(DirectOrders::class)->callOff($first, [], 'Not wanted any more', supplierAgreed: true, adminId: 1);
        $this->policy(OdooDomain::Dropship, operations: ['dropship.cancel_request']);
        $this->assertSame([OdooEvent::HELD, 'needs_approval'], $this->work($first));
        $this->approve('dropship.cancel_request');
        $this->assertSame([OdooEvent::TOLD, null], $this->work($first));
        $this->assertSame('cancel', $this->odoo->records['purchase.order'][$document]['state']);
    }

    public function test_what_odoo_asked_and_sent_is_taken_in_without_touching_stock(): void
    {
        [$mapping, $first] = $this->mixedSale(sentBy: 'odoo');
        $document = $this->madeByTheRule($first);
        $this->work($first);
        $line = array_key_last($this->odoo->records['purchase.order.line']);
        $hears = app(RequestsInOdoo::class);
        $record = fn () => $this->read('purchase.order.line', $line, $hears->fields($this->scope));
        $this->assertSame(InboundResult::Unchanged, $hears->take($this->scope, $record()), 'A draft over there asked nobody.');
        $this->odoo->put('purchase.order', ['state' => 'purchase'], $document);
        $this->assertSame(InboundResult::Updated, $hears->preview($this->scope, $record()));
        $this->assertSame('waits_for_odoo', $first->fresh()->state, 'A preview changes nothing.');
        $this->assertSame([InboundResult::Updated, InboundResult::Unchanged], [$hears->take($this->scope, $record()), $hears->take($this->scope, $record())]);
        $this->assertSame('sent', $first->fresh()->state);

        $move = $this->odoo->put('stock.move', ['purchase_line_id' => $line, 'state' => 'done', 'quantity' => 1.0, 'date' => '2026-11-07 10:00:00', 'company_id' => 1]);
        $shipments = app(DirectShipmentsInOdoo::class);
        $moved = $this->read('stock.move', $move, $shipments->fields($this->scope));
        $this->assertSame([InboundResult::Created, InboundResult::Unchanged], [$shipments->take($this->scope, $moved), $shipments->take($this->scope, $moved)]);
        $this->assertSame(['shipped', 1], [$first->fresh()->state, DB::table('direct_deliveries')->count()]);
        $this->assertSame(0, DB::table('stock_movements')->count() + DB::table('inventory_cost_layers')->count());
        $this->assertSame('delivered', $mapping->fresh()->status, 'The sale is as it was.');

        $this->odoo->put('purchase.order', ['state' => 'cancel'], $document);
        $this->assertSame(InboundResult::Conflict, $hears->take($this->scope, $record()), 'A cancellation there is shown to a person and cancels nothing here.');
        $this->assertSame('shipped', $first->fresh()->state);
        $another = new OdooScope(id: $this->scope->id, installation: $this->scope->installation, accountId: $this->scope->accountId, database: $this->scope->database, companyId: 2);
        $this->assertSame(InboundResult::OutOfScope, $hears->take($another, $record()));
    }

    public function test_what_the_shop_only_mediates_is_never_a_purchase_in_odoo(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier, ['role' => 'mediates', 'commission_percent' => 10]);
        $order = $this->requested($this->channelSale('100'), $supplier, unitCost: null);
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'shop']);
        $this->work($order);

        $this->assertSame(0, $this->odoo->countCalls('create'));
    }

    public function test_with_the_engine_off_nothing_is_kept_and_nobody_is_called(): void
    {
        $this->buildOdooEngineOff();
        $calls = count($this->odoo->calls);
        $this->mixedSale();

        $this->assertSame(0, OdooEvent::query()->count());
        $this->assertCount($calls, $this->odoo->calls);
    }
}

<?php

namespace Tests\Feature\Odoo\Purchases;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\DirectOrder;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooScopeRow;
use App\Models\OperationalCostInvoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Accounting\Odoo\OdooXmlRpc;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SupplierBills;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Purchases\BillsInOdoo;
use App\Services\Odoo\Purchases\DirectShipmentsInOdoo;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The journeys of a purchase against the laboratory, a real Odoo with invented data (`docs/odoo/lab/README.md`). Left out where none runs:
 *
 *     scripts/odoo-lab/lab.sh where 19.0 > lab.json
 *     ODOO_LAB_WHERE=lab.json vendor/bin/phpunit tests/Feature/Odoo/Purchases/AgainstARealOdooTest.php
 */
class AgainstARealOdooTest extends PurchasesInOdooTestCase
{
    /** @var array<string, mixed> */
    private array $lab;

    private int $company;

    protected function setUp(): void
    {
        parent::setUp();
        $file = getenv('ODOO_LAB_WHERE');
        if ($file === false || !is_file($file)) {
            $this->markTestSkipped('No laboratory: see docs/odoo/lab/README.md.');
        }
        $this->lab = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        OdooScopeRow::query()->delete();
        Http::swap(new Factory());
        $this->company = $this->lab['companies']['north'];
        $account = $this->odooEngineConnection($this->lab['release'] === '19.0' ? OdooTransport::Json2 : OdooTransport::XmlRpc);
        $account->update(['settings' => ['base_url' => $this->lab['base_url'], 'database' => $this->lab['database'], 'login' => 'shop']]);
        $store = app(ChannelCredentialStore::class);
        $store->save($account, ['api_key' => $this->lab['users']['shop']['key']]);
        $store->putRuntime($account, 'transport', $this->lab['release'] === '19.0' ? OdooTransport::Json2->value : OdooTransport::XmlRpc->value);
        $store->putRuntime($account, 'uid', (string) $this->lab['users']['shop']['id']);
        $this->scope = $this->openOdooScope(account: $account->fresh(), companyId: $this->company);
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'odoo_rule', 'operation_type' => $this->ask('stock.picking.type', 'search', ['domain' => [['code', '=', 'dropship'], ['company_id', '=', $this->company]]])[0]]);
        $this->policy(OdooDomain::Purchasing, ['purchase_journal' => $this->ask('account.journal', 'search', ['domain' => [['type', '=', 'purchase'], ['company_id', '=', $this->company]]])[0]]);
    }

    /** What the parts for sales and stock, or a person at the screen, do over there. */
    private function ask(string $model, string $method, array $named = []): mixed
    {
        $named += ['context' => ['allowed_company_ids' => [$this->company]]];
        if ($this->lab['release'] !== '19.0') {
            $first = $named['ids'] ?? $named['domain'] ?? $named['vals_list'];
            $user = $this->lab['users']['shop'];
            $call = [$this->lab['database'], $user['id'], $user['key'], $model, $method, [$first], array_diff_key($named, ['ids' => true, 'domain' => true, 'vals_list' => true])];

            return OdooXmlRpc::response(Http::withBody(OdooXmlRpc::request('execute_kw', $call), 'text/xml')->post($this->lab['base_url'] . '/xmlrpc/2/object')->throw()->body());
        }

        return Http::withToken($this->lab['users']['shop']['key'])->withHeaders(['X-Odoo-Database' => $this->lab['database']])->post($this->lab['base_url'] . '/json/2/' . $model . '/' . $method, $named)->throw()->json();
    }

    private function tie(string $type, int $id, string $model, int $remote, string $line = ''): void
    {
        app(LinkBook::class)->tie($this->scope, new LocalRef($type, (string) $id, $line), new RemoteRef($model, $remote));
    }

    /** One perfume for 100 that the supplier sends, sold over there too, and asked for here at 60. */
    private function sold(bool $isConfirmedThere): DirectOrder
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $mapping = $this->channelSale('100');
        $order = $this->requested($mapping, $supplier);
        $sale = $this->ask('sale.order', 'create', ['vals_list' => [[
            'partner_id' => $this->lab['partners']['customer'], 'company_id' => $this->company, 'order_line' => [[0, 0, ['product_id' => $this->lab['products']['dropship'], 'product_uom_qty' => 1, 'price_unit' => 100]]],
        ]]])[0];
        $this->tie('supplier', $supplier->id, 'res.partner', $this->lab['partners']['supplier']);
        $this->tie('product', 50, 'product.product', $this->lab['products']['dropship']);
        $this->tie('channel_order', $mapping->id, 'sale.order', $sale);
        $this->tie('channel_order', $mapping->id, 'sale.order.line', $this->ask('sale.order.line', 'search', ['domain' => [['order_id', '=', $sale]]])[0], (string) $order->lines->sole()->line_id);
        if ($isConfirmedThere) {
            $this->ask('sale.order', 'action_confirm', ['ids' => [$sale]]);
        }

        return $order;
    }

    /** @return list<array<string, mixed>> the purchase orders that stand on the line of the sale */
    private function askedThere(DirectOrder $order): array
    {
        $line = $this->remoteOf('channel_order', $order->sale_id, 'sale.order.line', (string) $order->lines->sole()->line_id);
        $lines = $this->ask('purchase.order.line', 'search_read', ['domain' => [['sale_line_id', '=', $line]], 'fields' => ['order_id', 'price_unit', 'product_qty', 'qty_invoiced', 'qty_received']]);

        return array_map(fn (array $found): array => $found + $this->ask('purchase.order', 'search_read', ['domain' => [['id', '=', $found['order_id'][0]]], 'fields' => ['state', 'origin', 'amount_total', 'dest_address_id', 'invoice_ids']])[0], $lines);
    }

    private function onOurShelf(): float
    {
        return $this->ask('product.product', 'search_read', ['domain' => [['id', '=', $this->lab['products']['dropship']]], 'fields' => ['qty_available']])[0]['qty_available'];
    }

    private function billed(Supplier $supplier, DirectOrder $order, string $number): OperationalCostInvoice
    {
        $bills = app(SupplierBills::class);
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60, 'tax_amount' => 0], ['kind' => 'shipping', 'quantity' => 1, 'amount' => 5, 'tax_amount' => 0]], $number);
        $items = $bill->items()->orderBy('line_no')->get();
        $bills->divide($items[0], [['line_id' => $order->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->divideByCost($items[1], [$order->lines->sole()->id], adminId: 1);
        $bills->approve($bill, adminId: 1);

        return $bill->fresh();
    }

    public function test_the_order_of_the_rule_is_tied_confirmed_sent_and_billed_without_a_second_one_or_a_unit_on_our_shelf(): void
    {
        $shelf = $this->onOurShelf();
        $order = $this->sold(isConfirmedThere: true);
        $this->assertCount(1, $this->askedThere($order), 'The rule of Odoo asked the supplier.');
        $this->policy(OdooDomain::Dropship, ['confirm_requests' => true], ['dropship.confirm_request']);
        $this->assertSame([OdooEvent::HELD, 'needs_approval'], $this->work($order));
        $this->approve('dropship.confirm_request');
        $this->assertSame([OdooEvent::TOLD, null], $this->work($order));
        $asked = $this->askedThere($order);
        $this->assertSame([1, 'purchase', 60], [count($asked), $asked[0]['state'], (int) $asked[0]['amount_total']]);

        $bill = $this->billed(Supplier::query()->findOrFail($order->supplier_id), $order, 'LAB-' . uniqid());
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        $move = $this->remoteOf('supplier_bill', $bill->id, 'account.move');
        $read = fn (): array => $this->ask('account.move', 'search_read', ['domain' => [['id', '=', $move]], 'fields' => ['state', 'amount_total', 'amount_tax', 'ref', 'move_type', 'invoice_date']])[0];
        $this->assertEquals(['draft', 65, 0, $bill->invoice_number, 'in_invoice'], [$read()['state'], $read()['amount_total'], $read()['amount_tax'], $read()['ref'], $read()['move_type']]);
        $asked = $this->askedThere($order);
        $this->assertSame([[$move], 1], [$asked[0]['invoice_ids'], (int) $asked[0]['qty_invoiced']], 'Odoo itself counts the unit of the order as billed.');

        $delivery = $this->ask('stock.picking', 'search', ['domain' => [['picking_type_id.code', '=', 'dropship'], ['origin', '=', $this->ask('purchase.order', 'search_read', ['domain' => [['id', '=', $asked[0]['order_id'][0]]], 'fields' => ['name']])[0]['name']]]]);
        $this->ask('stock.picking', 'button_validate', ['ids' => $delivery]);
        $hears = app(DirectShipmentsInOdoo::class);
        $moves = iterator_to_array(app(ReadsOdoo::class)->all($this->scope, 'stock.move', [...$hears->where($this->scope), ['picking_id', 'in', $delivery]], $hears->fields($this->scope)), false);
        $this->assertCount(1, $moves);
        $this->assertSame(InboundResult::Unchanged, $hears->take($this->scope, $moves[0]), 'We asked the supplier, so their own parcel tells it here.');
        DB::table('direct_orders')->update(['request_sent_by' => 'odoo']);
        $this->assertSame([InboundResult::Created, InboundResult::Unchanged], [$hears->take($this->scope, $moves[0]), $hears->take($this->scope, $moves[0])]);
        $this->assertSame(['shipped', 1], [$order->fresh()->state, DB::table('direct_deliveries')->count()]);
        $this->assertSame([$shelf, 0], [$this->onOurShelf(), DB::table('stock_movements')->count() + DB::table('inventory_cost_layers')->count()]);

        $this->policy(OdooDomain::Purchasing, ['post_bills' => true], ['purchasing.post_bill']);
        $this->tellAgain($bill, 'purchasing.supplier_bill_approved');
        $this->approve('purchasing.post_bill');
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));
        $this->assertSame('posted', $read()['state']);
        $this->assertSame(InboundResult::Unchanged, app(BillsInOdoo::class)->take($this->scope, $this->read('account.move', $move, app(BillsInOdoo::class)->fields($this->scope))));
    }

    public function test_where_the_shop_makes_it_one_is_made_that_goes_straight_to_the_customer_and_can_be_taken_back(): void
    {
        $order = $this->sold(isConfirmedThere: false);
        $this->assertSame([OdooEvent::HELD, 'waits_for_the_rule_of_odoo'], $this->work($order));
        $this->policy(OdooDomain::Dropship, ['purchase_order_made_by' => 'shop']);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($order));
        $this->assertSame([OdooEvent::TOLD, null], $this->tellAgain($order, 'dropship.request_ready'));
        $asked = $this->askedThere($order);
        $this->assertSame([1, 'draft', 60, $this->lab['partners']['customer']], [count($asked), $asked[0]['state'], (int) $asked[0]['price_unit'], $asked[0]['dest_address_id'][0]]);

        app(DirectOrders::class)->callOff($order, [], 'Not wanted any more', supplierAgreed: true, adminId: 1);
        $this->policy(OdooDomain::Dropship, operations: ['dropship.cancel_request']);
        $this->work($order);
        $this->approve('dropship.cancel_request');
        $this->assertSame([OdooEvent::TOLD, null], $this->work($order));
        $this->assertSame('cancel', $this->askedThere($order)[0]['state']);
    }

    public function test_a_bill_typed_in_there_is_found_and_a_tax_that_was_decided_goes_with_ours(): void
    {
        $supplier = $this->supplier();
        $this->tie('supplier', $supplier->id, 'res.partner', $this->lab['partners']['supplier']);
        $bills = app(SupplierBills::class);
        $bill = $this->bill($supplier, [['quantity' => 3, 'unit_price' => 20, 'tax_amount' => 6]], 'LAB-TAX-' . uniqid());
        $bills->approve($bill, adminId: 1);
        $bills->decideTax(SupplierBill::query()->sole(), SupplierBills::TAX_NOT_A_COST, adminId: 1);
        $typed = $this->ask('account.move', 'create', ['vals_list' => [[
            'move_type' => 'in_invoice', 'partner_id' => $this->lab['partners']['supplier'], 'ref' => strtolower($bill->invoice_number), 'invoice_date' => '2026-11-06',
            'invoice_line_ids' => [[0, 0, ['name' => 'By hand', 'quantity' => 1, 'price_unit' => 60, 'tax_ids' => [[6, 0, [$this->lab['taxes']['north.purchase.excluded']]]]]]],
        ]]])[0];
        $this->policy(OdooDomain::Purchasing, ['purchase_tax' => $this->lab['taxes']['north.purchase.excluded']]);
        $this->assertSame([OdooEvent::TOLD, null], $this->work($bill));

        $this->assertSame($typed, $this->remoteOf('supplier_bill', $bill->id, 'account.move'));
        $this->assertCount(1, $this->ask('account.move', 'search', ['domain' => [['ref', '=ilike', $bill->invoice_number]]]));
    }
}

<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WhenOdooIsSilent;
use App\Models\Cart;
use App\Models\OdooDelivery;
use App\Models\ReturnShipment;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Checkout\UnitsHeldWhilePaying;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Odoo\StockAndOrders\Support\NamesTheLinesOfASale;
use Tests\Feature\Odoo\StockAndOrders\Support\TellsOfOrders;
use Tests\Support\BuildsReturnDumpTables;
use Tests\TestCase;

/**
 * The same shop against a real Odoo of the lab, with a product made for the test, so it may be run again and again:
 *
 *     scripts/odoo-lab/lab.sh start 18.0
 *     ODOO_LAB_WHERE="$(scripts/odoo-lab/lab.sh where 18.0)" vendor/bin/phpunit tests/Feature/Odoo/StockAndOrders/OnARealOdooTest.php
 */
class OnARealOdooTest extends TestCase
{
    use BuildsReturnDumpTables;
    use NamesTheLinesOfASale;
    use TellsOfOrders;

    /** @var array<string, mixed> */
    private array $lab;

    private int $product;

    private int $shelf;

    private int $damaged;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lab = json_decode((string) getenv('ODOO_LAB_WHERE'), true) ?? [];
        if (parse_url($this->lab['base_url'] ?? '', PHP_URL_HOST) !== '127.0.0.1') {
            $this->markTestSkipped('No Odoo of the lab was named.');
        }
        $this->prepareTheShop();
        $this->giveOrdersTheirAmounts();
        $this->createReturnDumpTables();
        (require database_path('migrations/2027_04_03_100100_create_checkout_holds_table.php'))->up();
        $this->connect();
        $this->stockTheShelf();
    }

    public function test_two_of_ten_sold_is_eight_before_and_after_odoo_has_them_and_after_a_split_delivery(): void
    {
        $place = $this->openPlace($this->shelfThere());
        $this->place(...$this->saleOfTheLab());
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());
        $this->tell();
        $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside()]);
        $sale = $this->saleThere();
        $this->assertEquals(['sale', 3.409], [$sale['state'], $sale['amount_total']]);

        $picking = $sale['picking_ids'][0];
        $backorder = $this->validate($picking, units: 1);
        for ($time = 1; $time <= 3; $time++) {
            $this->hearAll();
            $this->hear($place);
            $this->tell();
            $this->assertSame(8, $this->inTheStore());
        }
        $this->assertSame([['done', null], ['assigned', $picking]], OdooDelivery::query()->orderBy('remote_id')->get()->map(static fn (OdooDelivery $row): array => [$row->state, $row->backorder_of])->all());
        $this->validate($backorder, units: 1);
        $this->hearAll();
        $this->hear($place);
        $this->assertSame([8, 8.0], [$this->inTheStore(), $this->quant($this->shelf)['quantity']]);
        $this->assertCount(2, $this->saleThere()['picking_ids']);
    }

    public function test_a_cancelled_sale_gives_its_units_back_once(): void
    {
        $place = $this->openPlace($this->shelfThere());
        $this->place(...$this->saleOfTheLab());
        $this->tell();
        $this->assertSame(2.0, $this->quant($this->shelf)['reserved_quantity']);

        DB::table('products')->where('id', self::PRODUCT)->increment('current_stock', 2);
        $this->change(100, ['order_status' => 'canceled'], ['is_stock_decreased' => 0]);
        $this->tell();
        $this->assertSame([null, 'cancel', 0.0], [$this->lastReason(), $this->saleThere()['state'], $this->quant($this->shelf)['reserved_quantity']]);
        $this->hear($place);
        $this->assertSame(10, $this->inTheStore());
    }

    public function test_when_the_shop_ships_and_receives_odoo_does_its_own_delivery_and_its_own_return(): void
    {
        $place = $this->openPlace(['shipping_owner' => KeptBy::Shop, 'receiving_owner' => KeptBy::Shop] + $this->shelfThere());
        $this->place(...$this->saleOfTheLab());
        $this->tell();
        $this->change(100, ['order_status' => 'out_for_delivery']);
        $this->tell();
        $this->assertSame([null, 8.0], [$this->lastReason(), $this->quant($this->shelf)['quantity']]);

        foreach ([true, false] as $isFitForSale) {
            $return = ReturnShipment::create(['order_id' => 100, 'order_details_id' => DB::table('order_details')->value('id'), 'product_id' => self::PRODUCT, 'qty' => 1, 'status' => ReturnShipment::STATUS_AUTHORIZED, 'restock' => true]);
            $this->assertTrue(app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: $isFitForSale)['ok']);
            $this->tell();
            $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside('return:' . $return->id)]);
        }
        $this->hearAll();
        $this->hear($place);
        $this->assertSame([9.0, 1.0, 9], [$this->quant($this->shelf)['quantity'], $this->quant($this->damaged)['quantity'], $this->inTheStore()]);
        $this->assertSame([], $this->there('account.move', 'search', [[['invoice_origin', '=', $this->saleThere()['name']]]]), 'goods that came back make no credit note');
        $this->assertEquals(0, $this->there('sale.order.line', 'search_read', [[['order_id', '=', $this->saleThere()['id']], ['product_id', '=', $this->product]]], ['fields' => ['qty_delivered']])[0]['qty_delivered']);
    }

    public function test_where_the_shop_counts_a_sale_follows_it_from_the_order_to_the_return_and_no_shelf_is_opened(): void
    {
        $this->salesPolicy($this->settingsOfTheSale());
        $this->place(...$this->saleOfTheLab());
        $this->tell();
        $this->change(100, ['order_amount' => '4.409', 'shipping_cost' => '2.000']);
        $this->tell();
        $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside()]);
        $sale = $this->saleThere();
        $this->assertEquals(['sale', 4.409], [$sale['state'], $sale['amount_total']]);

        $this->change(100, ['order_status' => 'out_for_delivery']);
        $this->tell();
        $return = ReturnShipment::create(['order_id' => 100, 'order_details_id' => DB::table('order_details')->value('id'), 'product_id' => self::PRODUCT, 'qty' => 1, 'status' => ReturnShipment::STATUS_AUTHORIZED, 'restock' => true]);
        $this->assertTrue(app(ReturnLogisticsService::class)->receive(rma: $return, isFitForSale: true)['ok']);
        $this->tell();
        $this->hearAll();
        $this->assertSame([null, null], [$this->lastReason(), $this->reasonAside('return:' . $return->id)]);
        $this->assertSame([9.0, 9, 'out_for_delivery'], [$this->quant($this->shelf)['quantity'], $this->inTheStore(), DB::table('orders')->where('id', 100)->value('order_status')]);
        $back = $this->there('stock.move', 'search_read', [[['product_id', '=', $this->product], ['origin_returned_move_id', '!=', false]]], ['fields' => ['state', 'picking_type_id']]);
        $receipts = $this->there('stock.warehouse', 'read', [[$this->lab['warehouses']['gulf']]], ['fields' => ['in_type_id']])[0]['in_type_id'][0];
        $this->assertSame([['done', $receipts]], array_map(static fn (array $move): array => [$move['state'], $move['picking_type_id'][0]], $back));
    }

    public function test_a_sale_that_was_invoiced_is_not_written_again_and_its_cancellation_leaves_the_invoice_to_its_note(): void
    {
        $this->salesPolicy($this->settingsOfTheSale());
        $this->place(...$this->saleOfTheLab());
        $this->tell();
        $delivery = app(LinkBook::class)->remoteOf($this->scope, Refs::order(100, line: 'shipping'), Refs::SALE_LINE)->id;
        $invoice = $this->there('account.move', 'create', [['move_type' => 'out_invoice', 'company_id' => $this->lab['companies']['gulf'], 'partner_id' => $this->lab['partners']['customer'], 'invoice_line_ids' => [
            [0, 0, ['name' => 'Delivery', 'quantity' => 1, 'price_unit' => 1, 'tax_ids' => [[6, 0, []]], 'sale_line_ids' => [[6, 0, [$delivery]]]]],
        ]]]);
        $this->there('account.move', 'action_post', [[$invoice]], mayAnswerNothing: true);

        $this->change(100, ['order_amount' => '4.409', 'shipping_cost' => '2.000']);
        $this->tell();
        $this->assertSame('changed_after_it_was_invoiced', $this->reasonAside());
        $this->assertEquals(['sale', 3.409], [$this->saleThere()['state'], $this->saleThere()['amount_total']]);

        $this->change(100, ['order_status' => 'canceled']);
        $this->tell();
        $this->assertSame([null, 'cancel'], [$this->reasonAside(), $this->saleThere()['state']]);
        $this->assertSame('posted', $this->there('account.move', 'read', [[$invoice]], ['fields' => ['state']])[0]['state']);
    }

    public function test_units_kept_while_paying_are_reserved_there_and_given_back(): void
    {
        $place = $this->openPlace(['sharing' => StockSharing::CentralHold, 'when_silent' => WhenOdooIsSilent::Refuse] + $this->shelfThere());
        $basket = static fn (int $units, int $customer): mixed => collect([(new Cart())->forceFill(['customer_id' => $customer, 'is_guest' => 0, 'product_id' => self::PRODUCT, 'variant' => '', 'quantity' => $units])]);
        $holds = app(UnitsHeldWhilePaying::class);
        $this->assertTrue($holds->hold($basket(4, 1)));
        $this->assertSame(4.0, $this->quant($this->shelf)['reserved_quantity']);
        $this->assertFalse($holds->hold($basket(7, 2)));
        $holds->letGo(shopperId: 1, isGuest: false);
        $this->artisan('odoo:let-holds-go');
        $this->assertSame(0.0, $this->quant($this->shelf)['reserved_quantity']);
        $this->hear($place);
        $this->assertSame(10, $this->inTheStore());
    }

    public function test_two_lines_alike_an_added_and_a_cancelled_one_keep_their_own_line_there(): void
    {
        $this->twoAlikeAnAddedAndACancelledLine();
    }

    public function test_the_lines_of_a_sale_sent_before_they_had_names_are_tied_later_without_a_second_sale(): void
    {
        $this->linesSentBeforeTheyHadNamesAreTiedLater();
    }

    public function test_two_lines_alike_sent_before_they_had_names_wait_for_a_person_who_names_them(): void
    {
        $this->twoAlikeSentBeforeTheyHadNamesWaitForAPerson();
    }

    public function test_an_invoice_on_the_lines_stands_on_the_sale_and_leaves_nothing_to_invoice(): void
    {
        $this->theInvoiceStandsOnTheSale();
    }

    protected function person(string $model, string $method, array $ids = [], array $values = []): mixed
    {
        return $this->there($model, $method, match ($method) { 'create' => [$values], 'write' => [$ids, $values], default => [$ids] }, mayAnswerNothing: !in_array($method, ['create', 'write'], true));
    }

    protected function seenByAPerson(string $model, array $domain, array $fields): array
    {
        return $this->there($model, 'search_read', [$domain], ['fields' => $fields, 'order' => 'id']);
    }

    protected function whereItIs(): array
    {
        return $this->lab;
    }

    private function connect(): void
    {
        $isNew = $this->lab['release'] === '19.0';
        $account = $this->odooEngineConnection($isNew ? OdooTransport::Json2 : OdooTransport::XmlRpc);
        $account->update(['settings' => ['base_url' => $this->lab['base_url'], 'database' => $this->lab['database'], 'login' => 'shop']]);
        $store = app(ChannelCredentialStore::class);
        $store->save($account, ['api_key' => $this->lab['users']['shop']['key']]);
        $store->putRuntime($account, 'transport', ($isNew ? OdooTransport::Json2 : OdooTransport::XmlRpc)->value);
        $store->putRuntime($account, 'uid', (string) $this->lab['users']['shop']['id']);
        $this->scope = $this->openOdooScope(account: $account->fresh(), companyId: $this->lab['companies']['gulf']);
        $this->setOdooPolicy($this->scope, OdooDomain::Stock, SyncDirection::Both);
        foreach ([OdooDomain::Fulfilment, OdooDomain::Returns] as $domain) {
            $this->setOdooPolicy($this->scope, $domain, SyncDirection::Both, ['operations' => [StepsDeclared::SEND_DELIVERY, StepsDeclared::RECEIVE_RETURN]]);
        }
        $this->salesPolicy([SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::CANCEL_CONFIRMED => SalePolicy::CANCEL] + $this->settingsOfTheSale());
        app(LinkBook::class)->tie($this->scope, Refs::customer(id: self::CUSTOMER), new RemoteRef(model: Refs::PARTNER, id: $this->lab['partners']['customer']));
        app(LinkBook::class)->tie($this->scope, Refs::tax(id: self::TAX), new RemoteRef(model: Refs::TAX, id: $this->lab['taxes']['gulf.sale.excluded']));
    }

    /** Ten units of a product of this test alone, and a shelf for the damaged. */
    private function stockTheShelf(): void
    {
        $this->shelf = $this->lab['stock_locations']['gulf'];
        $kept = $this->lab['release'] === '17.0' ? ['detailed_type' => 'product'] : ['type' => 'consu', 'is_storable' => true];
        $this->product = $this->there('product.product', 'create', [['name' => 'Lab test ' . uniqid(), 'taxes_id' => [[6, 0, []]]] + $kept]);
        $this->damaged = $this->there('stock.location', 'create', [['name' => 'Damaged ' . uniqid(), 'usage' => 'internal', 'location_id' => $this->shelf, 'company_id' => $this->lab['companies']['gulf']]]);
        $quant = $this->there('stock.quant', 'create', [['product_id' => $this->product, 'location_id' => $this->shelf, 'inventory_quantity' => 10]], ['context' => ['inventory_mode' => true]]);
        $this->there('stock.quant', 'action_apply_inventory', [[$quant]], mayAnswerNothing: true);
        $this->storeProduct(self::PRODUCT, provider: null, stock: 10);
        $this->tieProduct(self::PRODUCT, $this->product);
    }

    /** @return array<string, mixed> */
    private function shelfThere(): array
    {
        $warehouse = $this->there('stock.warehouse', 'read', [[$this->lab['warehouses']['gulf']]], ['fields' => ['out_type_id', 'in_type_id']])[0];

        return [
            'remote_location_id' => $this->shelf, 'remote_unfit_location_id' => $this->damaged, 'remote_delivery_type_id' => $warehouse['out_type_id'][0], 'remote_receipt_type_id' => $warehouse['in_type_id'][0],
            'remote_customer_location_id' => $this->there('stock.location', 'search', [[['usage', '=', 'customer']]], ['limit' => 1])[0],
        ];
    }

    /** @return array<string, mixed> */
    private function saleThere(): array
    {
        $id = app(LinkBook::class)->remoteOf($this->scope, Refs::order(100), Refs::SALE)?->id;
        $this->assertNotNull($id, 'the sale is not in Odoo');

        return $this->there('sale.order', 'read', [[$id]], ['fields' => ['name', 'state', 'amount_total', 'picking_ids']])[0];
    }

    /** A person in the warehouse sends this many; what waits is its own delivery. */
    private function validate(int $picking, int $units): ?int
    {
        foreach ($this->there('stock.move', 'search', [[['picking_id', '=', $picking]]]) as $move) {
            $this->there('stock.move', 'write', [[$move], ['quantity' => $units, 'picked' => true]]);
        }
        $this->there('stock.picking', 'button_validate', [[$picking]], ['context' => ['skip_backorder' => true]], mayAnswerNothing: true);

        return $this->there('stock.picking', 'search', [[['backorder_id', '=', $picking]]])[0] ?? null;
    }

    /** @return array{quantity: float, reserved_quantity: float} */
    private function quant(int $location): array
    {
        $rows = $this->there('stock.quant', 'search_read', [[['product_id', '=', $this->product], ['location_id', '=', $location]]], ['fields' => ['quantity', 'reserved_quantity']]);

        return ['quantity' => (float) array_sum(array_column($rows, 'quantity')), 'reserved_quantity' => (float) array_sum(array_column($rows, 'reserved_quantity'))];
    }

    private function hearAll(): void
    {
        app(HearingRun::class)->run(evenIfNotDue: true);
    }

    /** What a person does in Odoo, and never what the shop does. */
    private function there(string $model, string $method, array $arguments, array $named = [], bool $mayAnswerNothing = false): mixed
    {
        $person = $this->lab['users']['catalogue'];
        $named['context'] = ($named['context'] ?? []) + ['allowed_company_ids' => [$this->lab['companies']['gulf']]];
        $answer = Http::post($this->lab['base_url'] . '/jsonrpc', ['jsonrpc' => '2.0', 'method' => 'call', 'id' => 1, 'params' => [
            'service' => 'object', 'method' => 'execute_kw', 'args' => [$this->lab['database'], $person['id'], $person['key'], $model, $method, $arguments, $named],
        ]])->json();
        if (!$mayAnswerNothing) {
            $this->assertArrayNotHasKey('error', $answer, "{$model}.{$method}: " . json_encode($answer['error']['data']['message'] ?? null));
        }

        return $answer['result'] ?? null;
    }
}

<?php

namespace Tests\Feature\Odoo\Lab\Acceptance;

use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Product;
use App\Models\ReturnShipment;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Orders\SalesFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\FiguresFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaceDesk;
use App\Services\Odoo\StockAndOrders\Support\StepsDeclared;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\Odoo\OdooHand;
use Tests\Support\Odoo\StandsOnAnOdoo;
use Tests\TestCase;

/** One order all the way there and back, through the parts as they stand together and not each with a fake of the others. */
class JourneyOfAnOrderTest extends TestCase
{
    use BuildsOdooDocuments;
    use StandsOnAnOdoo;

    private string $release;

    private OdooHand $warehouse;

    private string $mark;

    protected function connectTo(bool $isSeventeen): void
    {
        $this->meetAnOdoo($this->release);
    }

    private function stand(string $release): void
    {
        $this->release = $release;
        $this->mark = 'JRN-' . strtoupper(bin2hex(random_bytes(4)));
        $structure = json_decode((string) file_get_contents(base_path('tests/Fixtures/whole-shop-structure.json')), associative: true)['tables'];
        $this->tablesOfTheShop = array_values(array_filter(array_keys($structure), static fn (string $table): bool => !str_starts_with($table, 'odoo_')));
        $this->buildOdooDocuments();
        foreach (['2027_07_02_100000_create_the_trade_with_odoo', '2027_07_03_100000_create_the_stock_and_the_orders_shared_with_odoo'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('currencies')->insert(['id' => 91, 'name' => 'Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency'], ['type' => 'system_default_currency', 'value' => '91']]);
        cache()->flush();
        DB::table('categories')->insert(['id' => 10, 'name' => 'Make-up', 'parent_id' => 0, 'position' => 0]);
        DB::table('users')->insert(['id' => 5, 'f_name' => 'Somebody', 'l_name' => $this->mark, 'email' => 'buyer@lab.invalid']);
        $this->warehouse = $this->hand('catalogue');
        $this->scope = $this->openOdooScope(account: $this->connectionOf('shop'), companyId: $this->here['companies']['north'], country: 'SA', legalEntityId: 1);
    }

    private function hear(): void
    {
        $this->travel(1)->minutes();
        $ended = app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertArrayNotHasKey('failed', $ended, (string) DB::table('odoo_heard')->where('state', 'failed')->value('reason'));
    }

    /** An article with two variants, ten of each, is made in Odoo and comes into the shop. @return array{0: Product, 1: list<array<string, mixed>>, 2: array<string, string>} */
    private function articleThatCameFromOdoo(string $release): array
    {
        $attribute = $this->warehouse->create('product.attribute', ['name' => "Shade {$this->mark}", 'create_variant' => 'always']);
        $shades = array_map(fn (string $name): int => $this->warehouse->create('product.attribute.value', ['name' => $name, 'attribute_id' => $attribute]), ['Red', 'Rose']);
        $kind = (int) $release >= 18 ? ['is_storable' => true, 'type' => 'consu'] : ['detailed_type' => 'product'];
        $template = $this->warehouse->create('product.template', $kind + [
            'name' => "Lipstick {$this->mark}", 'list_price' => 100, 'invoice_policy' => 'order', 'taxes_id' => [[6, 0, []]],
            'attribute_line_ids' => [[0, 0, ['attribute_id' => $attribute, 'value_ids' => [[6, 0, $shades]]]]],
        ]);
        $variants = $this->warehouse->find('product.product', [['product_tmpl_id', '=', $template]], ['display_name']);
        $this->assertCount(2, $variants);
        foreach ($variants as $number => $variant) {
            $this->warehouse->write('product.product', $variant['id'], ['default_code' => "{$this->mark}-{$number}"]);
            $quant = $this->warehouse->create('stock.quant', ['product_id' => $variant['id'], 'location_id' => $this->here['stock_locations']['north'], 'inventory_quantity' => 10], ['inventory_mode' => true]);
            $this->warehouse->call('stock.quant', 'action_apply_inventory', [$quant]);
        }
        $unit = $this->warehouse->one('product.template', $template, ['uom_id'])['uom_id'][0];
        app(LinkBook::class)->tie($this->scope, new LocalRef(type: 'unit', id: 'pc'), new RemoteRef(model: 'uom.uom', id: $unit));
        $this->setOdooPolicy($this->scope, OdooDomain::Catalogue, SyncDirection::FromOdoo, ['settings' => ['bring_in_products' => true, 'category_for_new' => 10]]);
        $this->hear();

        $product = Product::withoutGlobalScopes()->where('name', "Lipstick {$this->mark}")->sole();
        $lines = array_column(json_decode($product->variation, true), 'type', 'sku');
        $this->assertSame(["{$this->mark}-0", "{$this->mark}-1"], array_keys($lines));

        return [$product, $variants, $lines];
    }

    /** The shelf is the one Odoo counts, holds on and takes back to. */
    private function openTheShelf(KeptBy $shipsFrom): void
    {
        $house = $this->warehouse->one('stock.warehouse', $this->here['warehouses']['north'], ['in_type_id', 'out_type_id']);
        $this->setOdooPolicy($this->scope, OdooDomain::Stock, SyncDirection::FromOdoo);
        $desk = app(StockPlaceDesk::class);
        $place = $desk->open($desk->save(locationId: app(InventoryLocationService::class)->ensureDefaults()[2]->id, values: [
            'scope_id' => $this->scope->id, 'remote_location_id' => $this->here['stock_locations']['north'], 'remote_customer_location_id' => $this->warehouse->find('stock.location', [['usage', '=', 'customer']], ['name'])[0]['id'],
            'remote_unfit_location_id' => null, 'remote_delivery_type_id' => $house['out_type_id'][0], 'remote_receipt_type_id' => $house['in_type_id'][0], 'sharing' => StockSharing::OwnLocation, 'longest_age_minutes' => 60,
            'balance_owner' => KeptBy::Odoo, 'hold_owner' => KeptBy::Odoo, 'shipping_owner' => $shipsFrom, 'receiving_owner' => KeptBy::Odoo,
        ]));
        app(FiguresFromOdoo::class)->refresh(scope: $this->scope, place: $place);
    }

    /** @return list<float> what lies there, and what of it is kept for somebody */
    private function shelf(int $variant): array
    {
        $quant = $this->warehouse->find('stock.quant', [['product_id', '=', $variant], ['location_id', '=', $this->here['stock_locations']['north']]], ['quantity', 'reserved_quantity'])[0];

        return [(float) $quant['quantity'], (float) $quant['reserved_quantity']];
    }

    /** Stands in for a part: the sale is made by one part and read line by line by two others, and none ties the line. Goes as soon as one does. */
    private function tieTheLineThatNobodyTies(int $sale): void
    {
        $line = $this->warehouse->find('sale.order.line', [['order_id', '=', $sale]], ['qty_invoiced'])[0]['id'];
        app(LinkBook::class)->tie($this->scope, new LocalRef(type: 'order', id: '100', line: '1000'), new RemoteRef(model: 'sale.order.line', id: $line));
    }

    /** Stands in for a part: until the taxes answer here, every invoice waits. Goes as soon as they do. */
    private function decideThatThereIsNoTax(): void
    {
        $this->app->instance(SaysTheTaxOfALine::class, new class () implements SaysTheTaxOfALine {
            public function of(OdooScope $scope, PaidOrder $order, PaidLine $line, LocalRef $ref): ?LineTax
            {
                return new LineTax(net: (string) $line->paid, tax: '0', odooTaxIds: [], isInThePriceThere: false);
            }
        });
    }

    private function tellAll(): void
    {
        for ($time = 0; $time < 6 && OdooEvent::query()->where('state', OdooEvent::WAITING)->exists(); $time++) {
            OdooEvent::query()->update(['due_at' => now()]);
            app(TellingRun::class)->run();
        }
        $this->assertSame([], OdooEvent::query()->where('state', '!=', OdooEvent::TOLD)->get(['name', 'state', 'reason'])->toArray(), json_encode(DB::table('odoo_writes')->whereNotIn('state', ['done', 'found'])->get(['name', 'state', 'reason'])));
    }

    #[DataProvider('releasesAtHand')]
    public function test_from_an_article_of_odoo_over_an_order_of_the_shop_to_a_matching_result(string $release): void
    {
        $this->stand($release);
        $links = app(LinkBook::class);

        [$product, $variants, $lines] = $this->articleThatCameFromOdoo($release);

        // A customer buys two of the first.
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::ToOdoo, ['settings' => ['every_customer' => true]]);
        $links->tie($this->scope, new LocalRef(type: 'customer', id: '5'), new RemoteRef(model: 'res.partner', id: $this->here['partners']['customer']));
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::ToOdoo, ['settings' => [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::UNRECORDED_TAX => SalePolicy::NO_TAX]]);
        $this->sold(lines: [['product_id' => $product->id, 'qty' => 2, 'price' => 100, 'variant' => $lines["{$this->mark}-0"], 'delivery_status' => 'pending']], as: [
            'order_amount' => 200, 'order_status' => 'confirmed', 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(RecordsSales::class)->orderMoved(orderId: 100);
        $this->tellAll();

        $sale = $links->remoteOf($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order');
        $this->assertNotNull($sale);
        $there = $this->warehouse->one('sale.order', $sale->id, ['state', 'amount_total', 'picking_ids', 'invoice_ids']);
        $this->assertEquals(['sale', 200.0, []], [$there['state'], $there['amount_total'], $there['invoice_ids']]);
        $this->assertCount(1, $there['picking_ids']);
        $this->tieTheLineThatNobodyTies($sale->id);
        $this->assertSame([10.0, 2.0], $this->shelf($variants[0]['id']));

        $this->openTheShelf(shipsFrom: KeptBy::Odoo);

        // The warehouse sends it, and the shop hears of it.
        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::FromOdoo);
        $move = $this->warehouse->find('stock.move', [['picking_id', '=', $there['picking_ids'][0]]], ['product_uom_qty'])[0];
        $this->warehouse->write('stock.move', $move['id'], ['quantity' => 2, 'picked' => true]);
        $this->warehouse->call('stock.picking', 'button_validate', [$there['picking_ids'][0]]);
        $this->hear();
        $this->hear();
        $this->assertSame([['done', 100]], DB::table('odoo_deliveries')->get(['state', 'sale_id'])->map(static fn (object $row): array => [$row->state, (int) $row->sale_id])->all());
        $this->assertSame([8.0, 0.0], $this->shelf($variants[0]['id']));

        $this->decideThatThereIsNoTax();

        // It is delivered here, and its invoice stands in Odoo once.
        $journal = $this->warehouse->find('account.journal', [['type', '=', 'sale'], ['company_id', '=', $this->scope->companyId]], ['name'])[0]['id'];
        $this->setOdooPolicy($this->scope, OdooDomain::Invoicing, SyncDirection::ToOdoo, ['settings' => ['issuer' => 'odoo', 'sale_journal' => $journal, 'post_without_asking' => true]]);
        $this->setOdooPolicy($this->scope, OdooDomain::Returns, SyncDirection::ToOdoo, ['settings' => ['post_without_asking' => true]]);
        $this->openIn($this->scope, DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE, DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE);
        DB::table('orders')->where('id', 100)->update(['order_status' => 'delivered', 'payment_status' => 'paid', 'updated_at' => now()]);
        foreach (range(1, 3) as $ignored) {
            app(RecordsMoney::class)->askAgain(orderId: 100);
            $this->tellAll();
        }
        $papers = fn (string $type): array => array_map(
            static fn (array $paper): array => [(float) $paper['amount_total'], $paper['state']],
            $this->warehouse->find('account.move', [['move_type', '=', $type], ['invoice_origin', '=', '100'], ['invoice_line_ids.product_id', '=', $variants[0]['id']]], ['amount_total', 'state']),
        );
        $this->assertSame([[200.0, 'posted']], $papers('out_invoice'), json_encode(DB::table('odoo_documents')->get()));
        $this->assertCount(1, $this->warehouse->one('sale.order', $sale->id, ['invoice_ids'])['invoice_ids']);

        // One comes back to the warehouse, for which the shop has a case, and half of the money goes back.
        $this->setOdooPolicy($this->scope, OdooDomain::Returns, SyncDirection::Both, ['settings' => ['post_without_asking' => true], 'operations' => [DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE]]);
        $case = ReturnShipment::create(['order_id' => 100, 'order_details_id' => 1000, 'product_id' => $product->id, 'qty' => 1, 'status' => ReturnShipment::STATUS_AUTHORIZED, 'restock' => true]);
        $context = ['active_id' => $there['picking_ids'][0], 'active_ids' => $there['picking_ids'], 'active_model' => 'stock.picking'];
        $window = $this->warehouse->create('stock.return.picking', ['picking_id' => $there['picking_ids'][0]], $context);
        $this->warehouse->write('stock.return.picking.line', $this->warehouse->find('stock.return.picking.line', [['wizard_id', '=', $window]], ['quantity'])[0]['id'], ['quantity' => 1]);
        $this->warehouse->call('stock.return.picking', (int) $release >= 18 ? 'action_create_returns' : 'create_returns', [$window], $context);
        $back = $this->warehouse->find('stock.move', [['origin_returned_move_id', '=', $move['id']]], ['picking_id'])[0];
        $this->warehouse->write('stock.move', $back['id'], ['quantity' => 1, 'picked' => true]);
        $this->warehouse->call('stock.picking', 'button_validate', [$back['picking_id'][0]]);
        $this->hear();
        $this->hear();
        $this->assertSame([9.0, 0.0], $this->shelf($variants[0]['id']));
        $this->assertSame(ReturnShipment::STATUS_RESTOCKED, $case->fresh()->status, DB::table('odoo_set_aside')->get()->toJson());
        $this->givenBack(id: 1, order: 100, line: 1000, amount: '100', quantity: 1, on: now()->toDateTimeString());
        foreach (range(1, 3) as $ignored) {
            app(RecordsMoney::class)->askAgain(orderId: 100);
            $this->tellAll();
        }
        $this->assertSame([[100.0, 'posted']], $papers('out_refund'), json_encode(DB::table('odoo_documents')->get()));
        $this->assertSame([[200.0, 'posted']], $papers('out_invoice'));

        // Everything once more, and nothing is there twice.
        app(RecordsSales::class)->orderMoved(orderId: 100);
        app(RecordsMoney::class)->askAgain(orderId: 100);
        $this->tellAll();
        $this->hear();
        $this->assertSame([[[200.0, 'posted']], [[100.0, 'posted']], [9.0, 0.0]], [$papers('out_invoice'), $papers('out_refund'), $this->shelf($variants[0]['id'])]);
        $this->assertSame(1, count($this->warehouse->find('sale.order', [['order_line.product_id', '=', $variants[0]['id']]], ['name'])));

        // Both sides say the same of the sale, its pieces, the invoice and the note. The money is told by nobody, for payments are not switched on, and stands as what Odoo lacks.
        $sides = ['shop' => [], 'odoo' => []];
        foreach ($this->app->tagged('odoo.matching') as $part) {
            if ($part->kind() === 'orders') {
                foreach ($part->rowsOf($this->scope, new LocalRef(type: 'order', id: '100')) as $row) {
                    /** @var MatchingRow $row */
                    $pieces = array_map(static fn (string $figure): string => Money::of($figure)->toStorage(), array_intersect_key($row->figures, ['delivered' => 1, 'returned' => 1]));
                    $sides[$row->side][] = [$part::class, $row->event, $row->figures['document'] ?? 'sale', $row->currency, Money::of($row->amount)->toStorage(), $pieces];
                }
            }
        }
        $this->assertSame($sides['odoo'], array_slice($sides['shop'], 0, 3));
        $this->assertSame([['refund', '-100.000000'], ['payment', '200.000000']], array_map(static fn (array $row): array => [$row[2], $row[4]], array_slice($sides['shop'], 3)));
        $this->assertSame([['sale', '200.000000'], ['invoice', '200.000000'], ['credit_note', '-100.000000']], array_map(static fn (array $row): array => [$row[2], $row[4]], $sides['odoo']));
    }

    #[DataProvider('releasesAtHand')]
    public function test_an_order_of_a_named_channel_that_began_in_odoo_is_made_here_and_its_parcel_is_told_back_once(string $release): void
    {
        $this->stand($release);
        [$product, $variants, $lines] = $this->articleThatCameFromOdoo($release);
        $this->openTheShelf(shipsFrom: KeptBy::Shop);
        app(LinkBook::class)->tie($this->scope, new LocalRef(type: 'customer', id: '5'), new RemoteRef(model: 'res.partner', id: $this->here['partners']['customer']));
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::Both, ['settings' => Arr::undot([
            SalesFromOdoo::MARK_FIELD => 'origin', SalesFromOdoo::MARK_VALUE => $this->mark, SalesFromOdoo::MAKES_ORDERS => true,
        ])]);
        $this->setOdooPolicy($this->scope, OdooDomain::Fulfilment, SyncDirection::Both, ['operations' => [StepsDeclared::SEND_DELIVERY]]);

        $order = fn (string $origin): array => ['company_id' => $this->scope->companyId, 'partner_id' => $this->here['partners']['customer'], 'origin' => $origin, 'order_line' => [[0, 0, ['product_id' => $variants[1]['id'], 'product_uom_qty' => 3, 'price_unit' => 80]]]];
        $ofTheChannel = $this->warehouse->create('sale.order', $order($this->mark));
        $ofAnother = $this->warehouse->create('sale.order', $order("{$this->mark} of another"));
        $this->warehouse->call('sale.order', 'action_confirm', [$ofTheChannel]);
        $this->hear();
        $this->hear();

        $here = DB::table('orders')->get(['id', 'order_amount', 'customer_id']);
        $this->assertCount(1, $here, DB::table('odoo_set_aside')->get()->toJson());
        $this->assertSame([240.0, 5], [(float) $here[0]->order_amount, (int) $here[0]->customer_id]);
        $sold = DB::table('order_details')->sole();
        $this->assertSame([$product->id, 3, $lines["{$this->mark}-1"]], [(int) $sold->product_id, (int) $sold->qty, $sold->variant]);
        $this->assertNull(app(LinkBook::class)->localOf($this->scope, new RemoteRef(model: 'sale.order', id: $ofAnother), 'order'));
        $this->assertSame([10.0, 3.0], $this->shelf($variants[1]['id']));

        for ($time = 1; $time <= 10; $time++) {
            DB::table('orders')->update(['order_status' => 'out_for_delivery', 'third_party_delivery_tracking_id' => "T-{$this->mark}", 'updated_at' => now()->addSeconds($time)]);
            app(RecordsSales::class)->orderMoved(orderId: $here[0]->id);
            $this->tellAll();
        }
        $this->hear();
        $parcels = $this->warehouse->find('stock.picking', [['sale_id', '=', $ofTheChannel]], ['state']);
        $this->assertSame(['done'], array_column($parcels, 'state'));
        $this->assertSame([7.0, 0.0], $this->shelf($variants[1]['id']));
        $this->assertSame([1, 2], [DB::table('orders')->count(), count($this->warehouse->find('sale.order', [['order_line.product_id', '=', $variants[1]['id']]], ['name']))]);
    }
}

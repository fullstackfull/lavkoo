<?php

namespace Tests\Feature\Odoo\Lab\Acceptance;

use App\Enums\DirectSupply\GoodsSource;
use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\StockSharing;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Product;
use App\Models\ReturnShipment;
use App\Models\SalesChannelAccount;
use App\Models\Supplier;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\SupplyAgreements;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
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
use App\Services\Odoo\Taxes\TaxPolicies;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Ties\OdooTaxBook;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\BuildsTaxFiles;
use Tests\Support\Odoo\OdooHand;
use Tests\Support\Odoo\StandsOnAnOdoo;
use Tests\TestCase;

/** One order all the way there and back, through the parts as they stand together and not each with a fake of the others. */
class JourneyOfAnOrderTest extends TestCase
{
    use BuildsOdooDocuments, BuildsTaxFiles {
        BuildsOdooDocuments::assertMoney insteadof BuildsTaxFiles;
    }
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
        $this->buildTaxTables();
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

    /** The invoice and the request to a supplier find their line by this tie. */
    private function assertTheLineIsTied(int $sale, string $line, int $variant): void
    {
        $there = $this->warehouse->find('sale.order.line', [['order_id', '=', $sale], ['product_id', '=', $variant]], ['qty_invoiced'])[0]['id'];
        $this->assertSame($there, app(LinkBook::class)->remoteOf($this->scope, new LocalRef(type: 'order', id: '100', line: $line), 'sale.order.line')?->id);
    }

    /** The company is registered, has one rule of ten per cent of which a person said that it is this tax of Odoo, and the shop says the tax. */
    private function tenPerCent(string $release): void
    {
        DB::table('legal_entities')->updateOrInsert(['id' => self::COMPANY], ['legal_name' => 'Lab North', 'country' => 'SA']);
        $this->taxesAreOn(self::COMPANY, TaxSwitches::DECIDE);
        $this->registeredFor(['country' => 'SA', 'currency' => 'SAR']);
        $rule = $this->taxRule(['country' => 'SA', 'rounding' => $release === '19.0' ? 'document' : 'line']);
        app(TaxPolicies::class)->save(legalEntityId: self::COMPANY, answers: ['day' => TaxPolicies::PLACED]);
        $this->ownerSaysOurCompanySellsAndPays('SA');
        $taxThere = $this->here['taxes']['north.sale.excluded'];
        $this->assertSame([], app(OdooTaxBook::class)->tie(scope: $this->scope, rule: $rule, taxId: $taxThere, positionId: null, by: 1)->differences);
        app(LinkBook::class)->tie($this->scope, new LocalRef(type: 'tax', id: '1'), new RemoteRef(model: 'account.tax', id: $taxThere));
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
        $this->tenPerCent($release);
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::ToOdoo, ['settings' => ['every_customer' => true]]);
        $links->tie($this->scope, new LocalRef(type: 'customer', id: '5'), new RemoteRef(model: 'res.partner', id: $this->here['partners']['customer']));
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::ToOdoo, ['settings' => [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED]]);
        $this->sold(lines: [['product_id' => $product->id, 'qty' => 2, 'price' => 100, 'tax' => 20, 'variant' => $lines["{$this->mark}-0"], 'delivery_status' => 'pending']], as: [
            'order_amount' => 220, 'total_tax_amount' => 20, 'order_status' => 'confirmed', 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_taxes')->insert(['order_id' => 100, 'tax_id' => 1, 'tax_on' => 'basic', 'tax_rate' => 10, 'tax_amount' => 20, 'before_tax_amount' => 200, 'after_tax_amount' => 220, 'quantity' => 2]);
        app(RecordsSales::class)->orderMoved(orderId: 100);
        $this->tellAll();

        $sale = $links->remoteOf($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order');
        $this->assertNotNull($sale);
        $there = $this->warehouse->one('sale.order', $sale->id, ['state', 'amount_total', 'picking_ids', 'invoice_ids']);
        $this->assertEquals(['sale', 220.0, []], [$there['state'], $there['amount_total'], $there['invoice_ids']]);
        $this->assertCount(1, $there['picking_ids']);
        $this->assertTheLineIsTied($sale->id, '1000', $variants[0]['id']);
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
        $this->assertSame([[220.0, 'posted']], $papers('out_invoice'), json_encode(DB::table('odoo_documents')->get()));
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
        $this->givenBack(id: 1, order: 100, line: 1000, amount: '110', quantity: 1, on: now()->toDateTimeString());
        foreach (range(1, 3) as $ignored) {
            app(RecordsMoney::class)->askAgain(orderId: 100);
            $this->tellAll();
        }
        $this->assertSame([[110.0, 'posted']], $papers('out_refund'), json_encode(DB::table('odoo_documents')->get()));
        $this->assertSame([[220.0, 'posted']], $papers('out_invoice'));

        // Everything once more, and nothing is there twice.
        app(RecordsSales::class)->orderMoved(orderId: 100);
        app(RecordsMoney::class)->askAgain(orderId: 100);
        $this->tellAll();
        $this->hear();
        $this->assertSame([[[220.0, 'posted']], [[110.0, 'posted']], [9.0, 0.0]], [$papers('out_invoice'), $papers('out_refund'), $this->shelf($variants[0]['id'])]);
        $this->assertSame(1, count($this->warehouse->find('sale.order', [['order_line.product_id', '=', $variants[0]['id']]], ['name'])));

        // Both sides say the same of the sale, its pieces, the invoice and the note. The money is told by nobody, for payments are not switched on, and stands as what Odoo lacks.
        $sides = ['shop' => [], 'odoo' => []];
        foreach ($this->app->tagged('odoo.matching') as $part) {
            if (in_array($part->kind(), ['sales', 'order_documents'], true)) {
                foreach ($part->rowsOf($this->scope, new LocalRef(type: 'order', id: '100')) as $row) {
                    /** @var MatchingRow $row */
                    $pieces = array_map(static fn (string $figure): string => Money::of($figure)->toStorage(), array_intersect_key($row->figures, ['delivered' => 1, 'returned' => 1]));
                    $sides[$row->side][] = [$part::class, $row->event, $row->figures['document'] ?? 'sale', $row->currency, Money::of($row->amount)->toStorage(), $pieces];
                }
            }
        }
        $this->assertSame($sides['odoo'], array_slice($sides['shop'], 0, 3));
        $this->assertSame([['refund', '-110.000000'], ['payment', '220.000000']], array_map(static fn (array $row): array => [$row[2], $row[4]], array_slice($sides['shop'], 3)));
        $this->assertSame([['sale', '220.000000'], ['invoice', '220.000000'], ['credit_note', '-110.000000']], array_map(static fn (array $row): array => [$row[2], $row[4]], $sides['odoo']));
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

    #[DataProvider('releasesAtHand')]
    public function test_two_shops_of_two_companies_sell_one_article_of_one_odoo_and_neither_touches_the_other(string $release): void
    {
        $this->stand($release);
        [$product, $variants, $lines] = $this->articleThatCameFromOdoo($release);
        $variant = $variants[0]['id'];
        $north = $this->scope;
        $gulf = $this->openOdooScope(account: SalesChannelAccount::query()->findOrFail($north->accountId), companyId: $this->here['companies']['gulf'], country: 'KW', legalEntityId: 2);
        $hands = ['north' => $this->warehouse, 'gulf' => $this->hand('catalogue', 'gulf')];
        $quant = $hands['gulf']->create('stock.quant', ['product_id' => $variant, 'location_id' => $this->here['stock_locations']['gulf'], 'inventory_quantity' => 5], ['inventory_mode' => true]);
        $hands['gulf']->call('stock.quant', 'action_apply_inventory', [$quant]);

        // Each shop has a catalogue of its own: the one article of Odoo is one article in each, and hearing it again makes no third.
        $unit = app(LinkBook::class)->remoteOf($north, new LocalRef(type: 'unit', id: 'pc'), 'uom.uom');
        app(LinkBook::class)->tie($gulf, new LocalRef(type: 'unit', id: 'pc'), $unit);
        $this->setOdooPolicy($gulf, OdooDomain::Catalogue, SyncDirection::FromOdoo, ['settings' => ['bring_in_products' => true, 'category_for_new' => 10]]);
        $this->hear();
        $this->hear();
        $articles = Product::withoutGlobalScopes()->where('name', $product->name)->pluck('id', 'storefront_country')->all();
        $this->assertSame(['SA', 'KW'], array_keys($articles));

        // 17.0 as it is installed keeps two decimals of a price: such a sale would come to 24.70 and is left a draft, which the next test shows.
        $inDinars = $release === '17.0' ? 12.34 : 12.345;

        // Each sells two of the red one, at its own price and in its own currency, to a customer both know.
        $shops = [
            'north' => ['scope' => $north, 'order' => 100, 'country' => 'SA', 'currency' => 'SAR', 'entity' => 1, 'price' => 100],
            'gulf' => ['scope' => $gulf, 'order' => 101, 'country' => 'KW', 'currency' => 'KWD', 'entity' => 2, 'price' => $inDinars],
        ];
        DB::table('currencies')->insert(['id' => 92, 'name' => 'Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1]);
        foreach ($shops as $company => $shop) {
            app(LinkBook::class)->tie($shop['scope'], new LocalRef(type: 'customer', id: '5'), new RemoteRef(model: 'res.partner', id: $this->here['partners']['customer']));
            $this->setOdooPolicy($shop['scope'], OdooDomain::Partners, SyncDirection::ToOdoo, ['settings' => ['every_customer' => true]]);
            $this->setOdooPolicy($shop['scope'], OdooDomain::Sales, SyncDirection::ToOdoo, ['settings' => [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::UNRECORDED_TAX => SalePolicy::NO_TAX]]);
            $this->sold(id: $shop['order'], lines: [['product_id' => $articles[$shop['country']], 'qty' => 2, 'price' => $shop['price'], 'variant' => 'Red', 'delivery_status' => 'pending']], as: [
                'order_amount' => 2 * $shop['price'], 'order_status' => 'confirmed', 'payment_status' => 'unpaid', 'storefront_country' => $shop['country'], 'currency_code' => $shop['currency'],
                'legal_entity_id' => $shop['entity'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(RecordsSales::class)->orderMoved(orderId: $shop['order']);
            app(RecordsSales::class)->orderMoved(orderId: $shop['order']);
        }
        $this->tellAll();

        $sales = [];
        foreach ($shops as $company => $shop) {
            $sale = app(LinkBook::class)->remoteOf($shop['scope'], new LocalRef(type: 'order', id: (string) $shop['order']), 'sale.order');
            $there = $hands[$company]->one('sale.order', $sale->id, ['company_id', 'currency_id', 'warehouse_id', 'amount_total', 'state']);
            $this->assertEquals(
                [$this->here['companies'][$company], $shop['currency'], $this->here['warehouses'][$company], 2 * $shop['price'], 'sale'],
                [$there['company_id'][0], $there['currency_id'][1], $there['warehouse_id'][0], $there['amount_total'], $there['state']],
            );
            $sales[$company] = $sale->id;
        }
        $kept = fn (string $company): array => array_values(array_map(floatval(...), array_intersect_key(
            $hands[$company]->find('stock.quant', [['product_id', '=', $variant], ['location_id', '=', $this->here['stock_locations'][$company]]], ['quantity', 'reserved_quantity'])[0], ['quantity' => 1, 'reserved_quantity' => 1],
        )));
        $this->assertSame([[10.0, 2.0], [5.0, 2.0]], [$kept('north'), $kept('gulf')]);

        // The first takes its sale back. The other does not notice.
        $this->setOdooPolicy($north, OdooDomain::Sales, SyncDirection::ToOdoo, ['settings' => [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::UNRECORDED_TAX => SalePolicy::NO_TAX, SalePolicy::CANCEL_CONFIRMED => SalePolicy::CANCEL]]);
        DB::table('orders')->where('id', 100)->update(['order_status' => 'canceled', 'updated_at' => now()->addMinute()]);
        app(RecordsSales::class)->orderMoved(orderId: 100);
        $this->tellAll();
        $this->assertSame(['cancel', 'sale'], [$hands['north']->one('sale.order', $sales['north'], ['state'])['state'], $hands['gulf']->one('sale.order', $sales['gulf'], ['state'])['state']]);
        $this->assertSame([[10.0, 0.0], [5.0, 2.0]], [$kept('north'), $kept('gulf')]);
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_sale_whose_price_odoo_rounds_is_left_a_draft_and_keeps_no_goods(string $release): void
    {
        $this->stand($release);
        $gulf = $this->openOdooScope(account: SalesChannelAccount::query()->findOrFail($this->scope->accountId), companyId: $this->here['companies']['gulf'], country: 'KW', legalEntityId: 2);
        DB::table('currencies')->insert(['id' => 92, 'name' => 'Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1]);
        app(LinkBook::class)->tie($gulf, new LocalRef(type: 'customer', id: '5'), new RemoteRef(model: 'res.partner', id: $this->here['partners']['customer']));
        app(LinkBook::class)->tie($gulf, new LocalRef(type: 'product', id: '77'), new RemoteRef(model: 'product.product', id: $this->here['products']['cream']));
        $this->setOdooPolicy($gulf, OdooDomain::Partners, SyncDirection::ToOdoo, ['settings' => ['every_customer' => true]]);
        $this->setOdooPolicy($gulf, OdooDomain::Sales, SyncDirection::ToOdoo, ['settings' => [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::UNRECORDED_TAX => SalePolicy::NO_TAX]]);
        $this->sold(id: 101, lines: [['product_id' => 77, 'qty' => 2, 'price' => 12.345, 'delivery_status' => 'pending']], as: [
            'order_amount' => 24.69, 'order_status' => 'confirmed', 'payment_status' => 'unpaid', 'storefront_country' => 'KW', 'currency_code' => 'KWD', 'legal_entity_id' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(RecordsSales::class)->orderMoved(orderId: 101);
        $this->tellAll();

        $sale = app(LinkBook::class)->remoteOf($gulf, new LocalRef(type: 'order', id: '101'), 'sale.order');
        $there = $this->hand('shop', 'gulf')->one('sale.order', $sale->id, ['amount_total', 'state', 'picking_ids']);
        $expected = $release === '17.0' ? [24.7, 'draft', 0] : [24.69, 'sale', 1];
        $this->assertEquals($expected, [$there['amount_total'], $there['state'], count($there['picking_ids'])]);
        $this->assertSame($release === '17.0' ? 1 : 0, DB::table('odoo_set_aside')->count());
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_basket_of_our_piece_a_piece_the_supplier_sends_and_the_piece_of_another_seller(string $release): void
    {
        $this->stand($release);
        [$product, $variants, $lines] = $this->articleThatCameFromOdoo($release);
        $links = app(LinkBook::class);
        (require database_path('migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php'))->up();
        $sentBySupplier = $this->here['products']['dropship'];
        $ofTheSupplier = (int) $links->localOf($this->scope, new RemoteRef(model: 'product.product', id: $sentBySupplier), 'product')->id;
        $supplier = Supplier::query()->create(['name' => 'Lab supplier that ships', 'status' => 'active']);
        $links->tie($this->scope, new LocalRef(type: 'supplier', id: (string) $supplier->id), new RemoteRef(model: 'res.partner', id: $this->here['partners']['supplier']));
        $links->tie($this->scope, new LocalRef(type: 'customer', id: '5'), new RemoteRef(model: 'res.partner', id: $this->here['partners']['customer']));
        $this->setOdooPolicy($this->scope, OdooDomain::Partners, SyncDirection::ToOdoo, ['settings' => ['every_customer' => true]]);
        $this->setOdooPolicy($this->scope, OdooDomain::Sales, SyncDirection::ToOdoo, ['settings' => [SalePolicy::CONFIRM_WHEN => SalePolicy::PLACED, SalePolicy::UNRECORDED_TAX => SalePolicy::NO_TAX]]);
        $way = $this->warehouse->find('stock.picking.type', [['code', '=', 'dropship'], ['company_id', '=', $this->scope->companyId]], ['name'])[0]['id'];
        $this->setOdooPolicy($this->scope, OdooDomain::Dropship, SyncDirection::Both, ['settings' => ['purchase_order_made_by' => 'odoo_rule', 'operation_type' => $way]]);
        foreach (SupplySwitches::ALL as $switch) {
            DB::table('business_settings')->insert(['type' => $switch, 'value' => '1']);
        }
        clearWebConfigCacheKeys();
        $agreements = app(SupplyAgreements::class);
        $agreements->approve($agreements->draft(['supplier_id' => $supplier->id, 'role' => 'buys_and_sells', 'starts_on' => '2026-01-01'], adminId: 1), adminId: 2);

        $this->setOdooPolicy($this->scope, OdooDomain::Invoicing, SyncDirection::ToOdoo, ['settings' => [DocumentChoices::SELLER_SALES => DocumentChoices::AGENT]]);
        $asPlaced = ['order_group_id' => 'basket', 'order_status' => 'confirmed', 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()];
        $this->sold(id: 100, lines: [
            ['product_id' => $product->id, 'qty' => 1, 'price' => 100, 'variant' => $lines["{$this->mark}-0"], 'delivery_status' => 'pending'],
            ['product_id' => $ofTheSupplier, 'qty' => 1, 'price' => 100, 'delivery_status' => 'pending'],
        ], as: $asPlaced + ['order_amount' => 200]);
        $this->sold(id: 101, lines: [['product_id' => 900, 'seller_id' => 9, 'qty' => 1, 'price' => 70, 'delivery_status' => 'pending']], as: $asPlaced + ['order_amount' => 70, 'seller_is' => 'seller', 'seller_id' => 9]);

        foreach ([100, 101] as $order) {
            app(RecordsSales::class)->orderMoved(orderId: $order);
        }
        $this->tellAll();
        $sale = $links->remoteOf($this->scope, new LocalRef(type: 'order', id: '100'), 'sale.order');
        $this->assertNull($links->remoteOf($this->scope, new LocalRef(type: 'order', id: '101'), 'sale.order'), 'The sale of another seller is not ours.');
        $there = $this->warehouse->one('sale.order', $sale->id, ['amount_total', 'state', 'order_line']);
        $this->assertEquals([200.0, 'sale', 2], [$there['amount_total'], $there['state'], count($there['order_line'])]);
        $this->assertTheLineIsTied($sale->id, '1000', $variants[0]['id']);
        $this->assertTheLineIsTied($sale->id, '1001', $sentBySupplier);
        $this->assertSame([10.0, 1.0], $this->shelf($variants[0]['id']));

        // The rule of Odoo asked the supplier for its piece alone. The shop says the same, and no second request comes of it.
        $document = app(SaleDocumentReader::class)->forOrder(orderId: 100);
        $costs = [];
        foreach ($document->lines as $line) {
            if ($line->targetId === 1001) {
                app(SourcesOfLines::class)->say($document, $line, GoodsSource::SupplierDirect, $supplier->id, adminId: 1);
                $costs["{$line->targetType}:{$line->targetId}"] = '60';
            }
        }
        $this->assertCount(1, $costs);
        $request = app(DirectOrders::class)->prepare($document, adminId: 1, unitCosts: $costs)->sole();
        app(DirectOrders::class)->sent($request, supplierNumber: $this->mark, adminId: 1);
        $this->tellAll();
        $asked = fn (): array => $this->warehouse->find('purchase.order.line', [['sale_order_id', '=', $sale->id]], ['product_id', 'product_qty', 'price_unit']);
        $this->assertEquals([[$sentBySupplier, 1, 60]], array_map(static fn (array $line): array => [$line['product_id'][0], $line['product_qty'], $line['price_unit']], $asked()));
        $this->assertEquals($asked()[0]['id'], $links->remoteOf($this->scope, new LocalRef(type: 'direct_order', id: (string) $request->id, line: (string) $request->lines()->sole()->id), 'purchase.order.line')?->id);

        // Everything told again: one sale, one request, one piece kept.
        foreach ([100, 101, 100] as $order) {
            app(RecordsSales::class)->orderMoved(orderId: $order);
        }
        $this->tellAll();
        $this->assertCount(1, $asked());
        $this->assertCount(1, $this->warehouse->find('sale.order', [['order_line.product_id', '=', $variants[0]['id']]], ['name']));
        $this->assertSame([10.0, 1.0], $this->shelf($variants[0]['id']));
    }
}

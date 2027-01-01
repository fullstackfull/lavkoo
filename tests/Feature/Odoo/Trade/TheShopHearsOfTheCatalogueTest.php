<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\TradeQuestion;
use App\Models\Product;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Catalogue\Packs;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Catalogue\Units;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsTradeWithOdoo;
use Tests\TestCase;

class TheShopHearsOfTheCatalogueTest extends TestCase
{
    use BuildsTradeWithOdoo;

    private const PROTECTED = ['details', 'slug', 'meta_title', 'meta_description', 'purchase_price', 'current_stock', 'request_status', 'featured', 'added_by', 'user_id'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTrade();
        $this->tieUnitAndCategory();
    }

    public function test_our_own_write_coming_back_is_an_echo(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $template = $this->templateOf(1);

        $this->assertSame(InboundResult::Echo, $this->hear($template));
        $this->assertSame(InboundResult::Echo, $this->hear($this->variantOf(1)));
        $this->assertSame(0, TradeQuestion::count());
    }

    public function test_what_changed_there_is_taken_and_the_words_of_the_shop_stay(): void
    {
        $this->lamp(extra: ['details' => 'Our words', 'meta_title' => 'Our title', 'weight_grams' => 500, 'purchase_price' => 12]);
        $this->tellTheProduct(1);
        $before = (array) DB::table('products')->first(self::PROTECTED);
        $this->odoo->edit(ref: $this->templateOf(1), values: ['weight' => '0.65', 'name' => 'Their name', 'description_sale' => 'Their words', 'list_price' => '1', 'standard_price' => '2']);
        $this->odoo->edit(ref: $this->variantOf(1), values: ['default_code' => 'NEW-1', 'barcode' => '6281000000024']);

        $this->assertSame(InboundResult::Updated, $this->wouldHear($this->templateOf(1)));
        $this->assertSame(500, (int) DB::table('products')->value('weight_grams'));
        $this->assertSame(InboundResult::Updated, $this->hear($this->templateOf(1)));
        $this->assertSame(InboundResult::Updated, $this->hear($this->variantOf(1)));

        $product = Product::withoutGlobalScopes()->first();
        $this->assertSame([650, 'Desk lamp', 'NEW-1', '6281000000024'], [(int) $product->weight_grams, $product->getRawOriginal('name'), $product->code, $product->barcode]);
        $this->assertSame($before, (array) DB::table('products')->first(self::PROTECTED));
    }

    public function test_the_name_is_taken_only_where_somebody_said_so(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $this->odoo->edit(ref: $this->templateOf(1), values: ['name' => 'Their name']);
        $this->odoo->settings['names_from_odoo'] = true;

        $this->hear($this->templateOf(1));

        $this->assertSame('Their name', DB::table('products')->value('name'));
        $this->assertSame('Desk lamp', DB::table('translations')->value('value'));
    }

    public function test_the_same_field_changed_on_both_sides_is_a_conflict_with_both_values(): void
    {
        $this->lamp(extra: ['weight_grams' => 500]);
        $this->tellTheProduct(1);
        $this->odoo->edit(ref: $this->templateOf(1), values: ['weight' => '0.7']);
        DB::table('products')->update(['weight_grams' => 900]);

        $this->assertSame(InboundResult::Conflict, $this->hear($this->templateOf(1)));
        $this->assertSame(InboundResult::Conflict, $this->hear($this->templateOf(1)));
        $question = TradeQuestion::sole();
        $this->assertSame(['agreed' => '0.5', 'odoo' => '0.7', 'shop' => '0.9'], collect($question->details['fields']['weight'])->sortKeys()->all());
        $this->assertSame(900, (int) DB::table('products')->value('weight_grams'));

        $question->update(['state' => TradeQuestion::DECIDED, 'decision' => ['sides' => ['weight' => 'odoo']]]);
        $this->assertSame(InboundResult::Updated, $this->hear($this->templateOf(1)));
        $this->assertSame(700, (int) DB::table('products')->value('weight_grams'));
        $this->assertSame(TradeQuestion::CLOSED, $question->fresh()->state);
    }

    public function test_an_empty_answer_empties_nothing(): void
    {
        $this->lamp(extra: ['weight_grams' => 500, 'hs_code' => '940520', 'barcode' => '6281000000017']);
        $this->tellTheProduct(1);
        $this->odoo->edit(ref: $this->templateOf(1), values: ['weight' => '0', 'hs_code' => false, 'categ_id' => false]);
        $this->odoo->edit(ref: $this->variantOf(1), values: ['barcode' => false, 'default_code' => false]);

        $this->hear($this->templateOf(1));
        $this->hear($this->variantOf(1));

        $row = DB::table('products')->first();
        $this->assertSame([500, '940520', '6281000000017', 'LAMP1', '10'], [(int) $row->weight_grams, $row->hs_code, $row->barcode, $row->code, (string) $row->category_id]);
    }

    public function test_an_article_put_away_there_is_hidden_here_and_never_shown_again_by_itself(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $this->odoo->edit(ref: $this->templateOf(1), values: ['active' => false]);
        $this->assertSame(InboundResult::Updated, $this->hear($this->templateOf(1)));
        $this->assertSame(0, (int) DB::table('products')->value('status'));

        $this->odoo->edit(ref: $this->templateOf(1), values: ['active' => true]);
        $this->hear($this->templateOf(1));
        $this->assertSame(0, (int) DB::table('products')->value('status'));

        $this->odoo->writes = [];
        $this->odoo->edit(ref: $this->templateOf(1), values: ['active' => false]);
        $this->hear($this->templateOf(1));
        $this->tellTheProduct(1);
        $this->assertSame([], $this->odoo->writes);
    }

    public function test_an_article_nobody_tied_is_proposed_and_changes_nothing(): void
    {
        $this->lamp(extra: ['barcode' => '6281000000017']);
        $article = $this->article(name: 'A lamp', variants: [['default_code' => 'LAMP1', 'barcode' => '6281000000017']]);

        $this->assertSame(InboundResult::NeedsTying, $this->wouldHear($article));
        $this->assertSame(0, TradeQuestion::count());
        for ($time = 0; $time < 10; $time++) {
            $this->assertSame(InboundResult::NeedsTying, $this->hear($article));
        }

        $question = TradeQuestion::sole();
        $this->assertSame('one_here_has_its_code', $question->reason);
        $this->assertSame(1, $question->details['sure']['product_id']);
        $this->assertNull($this->odoo->localOf(scope: $this->scope, remote: $article, type: 'product'));
    }

    public function test_a_sure_one_is_tied_by_itself_only_where_the_scope_says_so_and_its_variants_with_it(): void
    {
        $this->lampOfManyKinds();
        $article = $this->article(name: 'A lamp', variants: [['default_code' => 'MANY2-2'], ['default_code' => 'MANY2-0'], ['default_code' => 'MANY2-3']]);
        $this->odoo->settings['tie_by_code'] = true;

        $this->assertSame(InboundResult::Updated, $this->hear($article));

        $this->assertSame('2', $this->odoo->localOf(scope: $this->scope, remote: $article, type: 'product')->id);
        $lines = array_map(fn (int $id): string => $this->odoo->localOf(scope: $this->scope, remote: new RemoteRef('product.product', $id), type: 'product')->line, array_keys($this->odoo->records['product.product']));
        $this->assertSame(['Dark Red-S', 'Black-S', 'Dark Red-X-L'], $lines);
    }

    public function test_a_repeated_barcode_ties_nothing(): void
    {
        $this->odoo->settings['tie_by_code'] = true;
        $this->lamp(id: 1, extra: ['barcode' => '6281000000017']);
        $first = $this->article(name: 'One', variants: [['default_code' => 'LAMP1', 'barcode' => '6281000000017']]);
        $this->article(name: 'Two', variants: [['default_code' => 'OTHER', 'barcode' => '6281000000017']]);

        $this->assertSame(InboundResult::NeedsTying, $this->hear($first));

        $this->lamp(id: 3, extra: ['barcode' => 'SHARED']);
        $this->lamp(id: 4, extra: ['barcode' => 'SHARED']);
        $shared = $this->article(name: 'Three', variants: [['default_code' => 'NOBODY', 'barcode' => 'SHARED']]);
        $this->assertSame(InboundResult::NeedsTying, $this->hear($shared));
        $this->assertSame('several_may_be_it', TradeQuestion::where('remote_id', $shared->id)->value('reason'));
    }

    public function test_a_code_of_another_market_is_no_candidate(): void
    {
        $this->lamp(extra: ['storefront_country' => 'KW']);
        $article = $this->article(name: 'A lamp', variants: [['default_code' => 'LAMP1']]);

        $this->hear($article);

        $this->assertSame('nothing_here_has_its_code', TradeQuestion::sole()->reason);
    }

    public function test_an_article_is_brought_in_hidden_without_price_and_pieces_with_every_variant_tied(): void
    {
        $this->odoo->settings['bring_in_products'] = true;
        $this->lampOfManyKinds();
        $this->tellTheProduct(2);
        $told = $this->templateOf(2);
        // The same article in the books of another scope that knows nothing of it.
        $this->scope = new OdooScope(id: 2, installation: 'shop', accountId: 5, database: 'books', companyId: 1, storefrontCountry: 'KW');
        $this->tieInTheOtherScope();

        $this->assertSame(InboundResult::Created, $this->wouldHear($told));
        $this->assertSame(1, DB::table('products')->count());
        $this->assertSame(InboundResult::Created, $this->hear($told));
        $this->assertNotSame(InboundResult::Created, $this->hear($told));

        $made = DB::table('products')->where('storefront_country', 'KW')->sole();
        $this->assertSame([0, 1, 0, '0'], [(int) $made->status, (int) $made->request_status, (int) $made->current_stock, bcadd((string) $made->unit_price, '0', 0)]);
        $variation = array_column(json_decode($made->variation, true), 'sku', 'type');
        $this->assertSame(['Black-S' => 'MANY2-0', 'Black-X-L' => 'MANY2-1', 'DarkRed-S' => 'MANY2-2', 'DarkRed-X-L' => 'MANY2-3'], $variation);
        foreach (array_keys($variation) as $line) {
            $this->assertNotNull($this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref(productId: $made->id, line: $line), model: 'product.product'));
        }
    }

    public function test_what_is_no_goods_of_the_shop_is_not_brought_in(): void
    {
        $this->odoo->settings['bring_in_products'] = true;
        $this->odoo->lacksModels = [];
        $kit = $this->article(name: 'A set', variants: [['default_code' => 'SET']]);
        $this->odoo->put(model: 'mrp.bom', values: ['product_tmpl_id' => $kit->id, 'type' => 'phantom']);
        $expected = [
            [$this->article(name: 'A gift', variants: [['default_code' => 'GIFT']], more: ['sale_ok' => false]), InboundResult::OutOfScope, null],
            [$this->article(name: 'Put away', variants: [['default_code' => 'OLD']], more: ['active' => false]), InboundResult::OutOfScope, null],
            [$this->article(name: 'Of others', variants: [['default_code' => 'THEIRS']], more: ['company_id' => [2, 'Other company']]), InboundResult::OutOfScope, null],
            [$this->article(name: 'Fitting', variants: [['default_code' => 'FIT']], more: ['type' => 'service']), InboundResult::Refused, 'a_service_is_not_goods'],
            [$this->article(name: 'A choice', variants: [['default_code' => 'CHOICE']], more: ['type' => 'combo']), InboundResult::Refused, 'it_is_a_choice_of_several_articles'],
            [$kit, InboundResult::Refused, 'it_is_a_set_of_parts'],
            [$this->article(name: 'By the metre', variants: [['default_code' => 'ROPE']], more: ['uom_id' => [55, 'm']]), InboundResult::Refused, 'its_unit_is_not_tied'],
            [$this->article(name: 'Of a strange shelf', variants: [['default_code' => 'SHELF']], more: ['categ_id' => [56, 'All']]), InboundResult::Refused, 'its_category_is_not_tied'],
        ];
        foreach ($expected as [$article, $result, $reason]) {
            $this->assertSame($result, $this->hear($article));
            $this->assertSame($reason, TradeQuestion::where('remote_id', $article->id)->value('reason'));
        }
        $this->assertSame(0, DB::table('products')->count());
    }

    public function test_a_code_another_product_has_is_not_taken(): void
    {
        $this->lamp(id: 1);
        $this->lamp(id: 3, extra: ['code' => 'TAKEN']);
        $this->tellTheProduct(1);
        $this->odoo->edit(ref: $this->variantOf(1), values: ['default_code' => 'TAKEN']);

        $this->assertSame(InboundResult::Refused, $this->hear($this->variantOf(1)));
        $this->assertSame('LAMP1', DB::table('products')->where('id', 1)->value('code'));
    }

    public function test_the_barcode_of_a_variant_and_of_a_pack_says_what_was_scanned_and_how_many(): void
    {
        $this->lampOfManyKinds();
        $this->tellTheProduct(2);
        $variant = $this->variantOf(2, 'Dark Red-S');
        $this->odoo->edit(ref: $variant, values: ['barcode' => '6281000000031']);
        $this->hear($variant);
        $this->hear($this->odoo->put(model: 'uom.uom', values: ['name' => 'Units', 'factor' => 1.0, 'parent_path' => '1/'], id: 1));
        $this->hear($this->odoo->put(model: 'uom.uom', values: ['name' => 'Dozens', 'factor' => 12.0, 'parent_path' => '1/2/'], id: 2));
        $this->hear($this->odoo->put(model: 'uom.uom', values: ['name' => 'Thirds', 'factor' => 0.333333, 'parent_path' => '1/3/'], id: 3));
        $this->assertSame(InboundResult::Created, $this->hear($this->odoo->put(model: 'product.uom', values: ['product_id' => [$variant->id, 'x'], 'uom_id' => [2, 'Dozens'], 'barcode' => 'BOX12'])));
        $this->assertSame(InboundResult::Refused, $this->hear($this->odoo->put(model: 'product.uom', values: ['product_id' => [$variant->id, 'x'], 'uom_id' => [3, 'Thirds'], 'barcode' => 'THIRD'])));

        $packs = $this->app->make(Packs::class);
        $this->assertEquals(['of' => new LocalRef(type: 'product', id: '2', line: 'Dark Red-S'), 'quantity' => '1'], $packs->standsFor(scope: $this->scope, barcode: '6281000000031'));
        $this->assertSame('12', $packs->standsFor(scope: $this->scope, barcode: 'BOX12')['quantity']);
        $this->assertNull($packs->standsFor(scope: $this->scope, barcode: 'THIRD'));
        $this->assertSame('30', $this->app->make(Units::class)->piecesOf(scope: $this->scope, shopUnit: 'pc', quantity: '2.5', from: 2));
        $this->assertNull($this->app->make(Units::class)->piecesOf(scope: $this->scope, shopUnit: 'pc', quantity: '0.1', from: 2));
    }

    public function test_units_of_17_and_18_are_read_by_their_category(): void
    {
        $this->odoo->lacks = ['uom.uom' => ['parent_path']];
        $this->hear($this->odoo->put(model: 'uom.uom', values: ['name' => 'Units', 'category_id' => [1, 'Unit'], 'uom_type' => 'reference', 'factor' => 1.0, 'factor_inv' => 1.0], id: 1));
        $this->hear($this->odoo->put(model: 'uom.uom', values: ['name' => 'Dozens', 'category_id' => [1, 'Unit'], 'uom_type' => 'bigger', 'factor' => 0.0833333333, 'factor_inv' => 12.0], id: 2));
        $this->hear($this->odoo->put(model: 'uom.uom', values: ['name' => 'g', 'category_id' => [2, 'Weight'], 'uom_type' => 'smaller', 'factor' => 1000.0, 'factor_inv' => 0.001], id: 3));

        $units = $this->app->make(Units::class);
        $this->assertSame('24', $units->convert(scope: $this->scope, quantity: '2', from: 2, to: 1));
        $this->assertSame('0.5', $units->convert(scope: $this->scope, quantity: '6', from: 1, to: 2, decimals: 2));
        $this->assertNull($units->convert(scope: $this->scope, quantity: '1', from: 1, to: 2, decimals: 6));
        $this->assertNull($units->convert(scope: $this->scope, quantity: '1', from: 3, to: 1));
    }

    public function test_nothing_is_heard_where_the_policy_only_writes(): void
    {
        $this->lamp(extra: ['weight_grams' => 500]);
        $this->tellTheProduct(1);
        $this->odoo->directions = ['catalogue' => SyncDirection::ToOdoo];
        $this->odoo->edit(ref: $this->templateOf(1), values: ['weight' => '3', 'active' => false]);

        $this->hear($this->templateOf(1));

        $this->assertSame([500, 1], [(int) DB::table('products')->value('weight_grams'), (int) DB::table('products')->value('status')]);
    }

    private function tieInTheOtherScope(): void
    {
        foreach ([['unit', 'pc', 'uom.uom', 1], ['category', '10', 'product.category', 7]] as [$type, $id, $model, $remote]) {
            $this->odoo->tie(scope: $this->scope, local: new LocalRef(type: $type, id: $id), remote: new RemoteRef(model: $model, id: $remote));
        }
    }

    /** @param list<array<string, mixed>> $variants @param array<string, mixed> $more */
    private function article(string $name, array $variants, array $more = []): RemoteRef
    {
        $template = $this->odoo->put(model: 'product.template', values: $more + [
            'name' => $name, 'sale_ok' => true, 'type' => 'consu', 'is_storable' => true, 'categ_id' => [7, 'Lamps'], 'uom_id' => [1, 'Units'], 'weight' => 0.0, 'weight_uom_name' => 'kg',
        ]);
        foreach ($variants as $variant) {
            $this->odoo->put(model: 'product.product', values: $variant + ['product_tmpl_id' => $template->id, 'product_template_attribute_value_ids' => [], 'default_code' => false, 'barcode' => false]);
        }

        return $template;
    }

    private function tellTheProduct(int $id): void
    {
        $this->tell(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_CHANGED, type: 'product', id: $id);
    }

    private function templateOf(int $id): RemoteRef
    {
        return $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref($id), model: 'product.template');
    }

    private function variantOf(int $id, string $line = ''): RemoteRef
    {
        return $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref(productId: $id, line: $line), model: 'product.product');
    }
}

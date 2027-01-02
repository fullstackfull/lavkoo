<?php

namespace Tests\Feature\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Models\Odoo\TradeQuestion;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsTradeWithOdoo;
use Tests\TestCase;

class OdooIsToldOfTheCatalogueTest extends TestCase
{
    use BuildsTradeWithOdoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheTrade();
        $this->tieUnitAndCategory();
    }

    public function test_a_product_becomes_an_article_with_its_code_and_barcode(): void
    {
        $this->lamp(extra: ['barcode' => '6281000000017', 'weight_grams' => 1250]);

        $this->tellTheProduct(1);

        $template = $this->templateOf(1);
        $this->assertSame(['Desk lamp', 7, 1, '1.25', 'consu', true], [$template['name'], $template['categ_id'], $template['uom_id'], $template['weight'], $template['type'], $template['is_storable']]);
        $variant = $this->variantsOf(1)[0];
        $this->assertSame(['LAMP1', '6281000000017'], [$variant['default_code'], $variant['barcode']]);
        $this->assertSame(['catalogue.create_product', 'catalogue.change_variant'], $this->namesOfWrites());
    }

    public function test_the_same_product_told_ten_times_is_one_article_and_no_further_write(): void
    {
        $this->lamp();
        for ($time = 0; $time < 10; $time++) {
            $this->tellTheProduct(1);
        }

        $this->assertCount(1, $this->odoo->records['product.template']);
        $this->assertCount(2, $this->odoo->writes);
    }

    public function test_each_variant_is_tied_by_what_it_stands_for_though_a_value_holds_a_dash(): void
    {
        $this->lampOfManyKinds();

        $this->tellTheProduct(2);

        $codes = [];
        foreach (['Black-S', 'Black-X-L', 'Dark Red-S', 'Dark Red-X-L'] as $line) {
            $remote = $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref(productId: 2, line: $line), model: 'product.product');
            $values = array_map(
                fn (int $id): string => $this->odoo->records['product.attribute.value'][$this->odoo->records['product.template.attribute.value'][$id]['product_attribute_value_id']]['name'],
                $this->odoo->records['product.product'][$remote->id]['product_template_attribute_value_ids'],
            );
            $codes[$line] = [$this->odoo->records['product.product'][$remote->id]['default_code'], ...$values];
        }
        $this->assertSame([
            'Black-S' => ['MANY2-0', 'Black', 'S'], 'Black-X-L' => ['MANY2-1', 'Black', 'X-L'], 'Dark Red-S' => ['MANY2-2', 'Dark Red', 'S'], 'Dark Red-X-L' => ['MANY2-3', 'Dark Red', 'X-L'],
        ], $codes);
    }

    public function test_a_new_size_is_added_and_one_that_is_gone_is_archived_and_never_deleted(): void
    {
        $product = $this->lampOfManyKinds();
        $this->tellTheProduct(2);
        $variation = json_decode($product->variation, true);
        $variation[0] = ['type' => 'Black-M', 'price' => 60, 'sku' => 'MANY2-9', 'qty' => 1];
        DB::table('products')->where('id', 2)->update(['variation' => json_encode($variation), 'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['S', 'X-L', 'M']]])]);

        $this->tellTheProduct(2);

        $byCode = array_column($this->variantsOf(2), 'active', 'default_code');
        $this->assertFalse($byCode['MANY2-0']);
        $this->assertTrue($byCode['MANY2-9']);
        $this->assertCount(1, $this->odoo->records['product.template']);
    }

    public function test_a_code_that_is_already_there_waits_for_a_person_and_makes_no_second_article(): void
    {
        $this->lamp();
        $there = $this->odoo->put(model: 'product.template', values: ['name' => 'A lamp']);
        $this->odoo->put(model: 'product.product', values: ['product_tmpl_id' => $there->id, 'default_code' => 'LAMP1', 'display_name' => 'A lamp']);

        $this->tellTheProduct(1);

        $this->assertSame([], $this->odoo->writes);
        $question = TradeQuestion::sole();
        $this->assertSame([TradeQuestion::KIND_TIE, 'its_code_is_already_in_odoo', '1', $there->id], [$question->kind, $question->reason, $question->local_id, $question->details['remote'][0]['id']]);

        $question->update(['state' => TradeQuestion::DECIDED, 'decision' => ['do' => 'create']]);
        $this->tellTheProduct(1);
        $this->assertCount(2, $this->odoo->records['product.template']);
        $this->assertSame(TradeQuestion::CLOSED, $question->fresh()->state);
    }

    public function test_only_what_changed_here_is_written_and_what_both_changed_is_asked(): void
    {
        $this->lamp(extra: ['weight_grams' => 500]);
        $this->tellTheProduct(1);
        $template = $this->refOf(1);
        $this->odoo->edit(ref: $template, values: ['weight' => '0.75', 'name' => 'Renamed there']);
        DB::table('products')->where('id', 1)->update(['name' => 'Renamed here']);
        $this->odoo->writes = [];

        $this->tellTheProduct(1);

        $this->assertSame([], $this->odoo->writes);
        $question = TradeQuestion::sole();
        $this->assertEquals(['name' => ['shop' => 'Renamed here', 'odoo' => 'Renamed there', 'agreed' => 'Desk lamp']], $question->details['fields']);

        $question->update(['state' => TradeQuestion::DECIDED, 'decision' => ['sides' => ['name' => 'shop']]]);
        $this->tellTheProduct(1);
        $this->assertSame([['name' => 'catalogue.change_product', 'values' => ['name' => 'Renamed here'], 'on' => $template->id]], $this->odoo->writes);
        $this->assertSame('0.75', $this->templateOf(1)['weight']);
    }

    public function test_a_choice_made_about_two_values_is_not_used_for_a_third(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $this->odoo->edit(ref: $this->refOf(1), values: ['name' => 'Renamed there']);
        DB::table('products')->where('id', 1)->update(['name' => 'Renamed here']);
        $this->tellTheProduct(1);
        TradeQuestion::sole()->update(['state' => TradeQuestion::DECIDED, 'decision' => ['sides' => ['name' => 'shop']]]);
        $this->odoo->edit(ref: $this->refOf(1), values: ['name' => 'Renamed again']);

        $this->tellTheProduct(1);

        $this->assertSame('Renamed again', $this->templateOf(1)['name']);
        $this->assertSame(TradeQuestion::OPEN, TradeQuestion::sole()->state);
    }

    public function test_an_answer_that_is_not_known_stops_the_rest_and_the_next_attempt_finds_what_was_made(): void
    {
        $this->lamp();
        $this->odoo->answers = ['catalogue.change_variant' => WriteResult::Unknown];
        $this->tellTheProduct(1);
        $this->assertSame(['catalogue.create_product'], $this->namesOfWrites());

        $this->odoo->answers = [];
        $this->tellTheProduct(1);
        $this->assertCount(1, $this->odoo->records['product.template']);
        $this->assertSame('LAMP1', $this->variantsOf(1)[0]['default_code']);
    }

    public function test_a_product_that_was_deleted_is_archived_and_one_that_came_back_is_in_use_again(): void
    {
        $product = $this->lamp();
        $this->tellTheProduct(1);
        $row = (array) DB::table('products')->first();
        $product->delete();
        $this->tell(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_GONE, type: 'product', id: 1);
        $this->assertFalse($this->odoo->records['product.template'][array_key_first($this->odoo->records['product.template'])]['active']);

        DB::table('products')->insert($row);
        $this->tellTheProduct(1);
        $this->assertTrue($this->templateOf(1)['active']);
    }

    public function test_goods_of_a_seller_of_another_market_and_of_an_untied_unit_are_not_told(): void
    {
        $this->lamp(id: 1, extra: ['added_by' => 'seller', 'user_id' => 9]);
        $this->lamp(id: 2, extra: ['storefront_country' => 'KW']);
        $this->lamp(id: 3, extra: ['unit' => 'kg']);
        foreach ([1, 2, 3] as $id) {
            $this->tellTheProduct($id);
        }

        $this->assertSame([], $this->odoo->writes);
        $this->assertSame(['its_unit_is_not_tied'], TradeQuestion::pluck('reason')->all());
    }

    public function test_nothing_is_told_where_the_policy_only_reads_or_no_day_was_named(): void
    {
        $this->lamp();
        $this->tellTheProduct(1);
        $this->odoo->writes = [];
        DB::table('products')->update(['name' => 'Another name', 'code' => 'OTHER']);

        $this->odoo->directions = ['catalogue' => SyncDirection::FromOdoo];
        $this->tellTheProduct(1);
        $this->odoo->directions = [];
        $this->odoo->startsOn = null;
        $this->tellTheProduct(1);
        $this->odoo->startsOn = '2999-01-01';
        $this->tellTheProduct(1);

        $this->assertSame([], $this->odoo->writes);
    }

    public function test_odoo_17_is_told_the_kind_of_goods_in_its_own_word(): void
    {
        $this->odoo->lacks = ['product.template' => ['is_storable']];
        $this->lamp();

        $this->tellTheProduct(1);

        $this->assertSame('product', $this->templateOf(1)['detailed_type']);
        $this->assertArrayNotHasKey('type', $this->templateOf(1));
    }

    public function test_the_name_is_told_in_the_languages_somebody_named(): void
    {
        $this->lamp();
        DB::table('translations')->where('translationable_id', 1)->update(['value' => 'مصباح']);
        $this->odoo->settings['languages'] = ['ar' => 'ar_001'];

        $this->tellTheProduct(1);
        $this->tellTheProduct(1);

        $named = array_values(array_filter($this->odoo->writes, static fn (array $write): bool => $write['name'] === 'catalogue.name_product'));
        $this->assertSame([['field_name' => 'name', 'translations' => ['ar_001' => 'مصباح']]], array_column($named, 'values'));
    }

    public function test_a_change_is_noted_once_and_a_sold_piece_is_no_change(): void
    {
        $product = $this->lampOfManyKinds();
        $variation = json_decode($product->variation, true);
        $variation[0]['qty'] = 1;
        $product->update(['variation' => json_encode($variation), 'current_stock' => 4, 'details' => 'More words']);
        $this->assertSame([], $this->odoo->events);

        $product->update(['name' => 'B']);
        $product->update(['name' => 'Lamp of many kinds']);
        $product->update(['name' => 'B']);
        $this->assertSame(['product.changed'], array_values(array_unique(array_column($this->odoo->events, 'name'))));
        $this->assertCount(3, array_unique(array_map(static fn (object $event): string => $event->of->version, $this->odoo->events)));

        $variation[0]['price'] = 61;
        $this->odoo->events = [];
        $product->update(['variation' => json_encode($variation)]);
        $this->assertSame(['prices.changed'], array_column($this->odoo->events, 'name'));
    }

    private function tellTheProduct(int $id): void
    {
        $this->tell(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_CHANGED, type: 'product', id: $id);
    }

    private function refOf(int $id): RemoteRef
    {
        return $this->odoo->remoteOf(scope: $this->scope, local: TellsCatalogue::ref($id), model: 'product.template');
    }

    /** @return array<string, mixed> */
    private function templateOf(int $id): array
    {
        return $this->odoo->records['product.template'][$this->refOf($id)->id];
    }

    /** @return list<array<string, mixed>> */
    private function variantsOf(int $id): array
    {
        $template = $this->refOf($id)->id;

        return array_values(array_filter($this->odoo->records['product.product'], static fn (array $variant): bool => $variant['product_tmpl_id'] === $template));
    }
}

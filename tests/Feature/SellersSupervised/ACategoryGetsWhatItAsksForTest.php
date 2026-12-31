<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\CategoryGovernance;
use App\Services\Marketplace\CategoryGovernanceService;
use App\Services\SellerIntelligence\Producers\CatalogIntegrityProducer;
use App\Services\Shipping\RegulatedShippingGate;
use App\Services\Shipping\ShippingRefusal;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;

/** The rules of a category count: what its products must have is chosen from the attributes of the shop and asked for, and what needs a permit does not cross a border without one. */
class ACategoryGetsWhatItAsksForTest extends SupervisedSellersTestCase
{
    use SavesProductsAsASeller;

    private const SIZE = 71;

    protected function setUp(): void
    {
        parent::setUp();
        $this->layAPlainProduct();
        DB::table('attributes')->insertOrIgnore(['id' => self::SIZE, 'name' => 'Strength']);
        DB::table('category_governance')->delete();
    }

    /** @param array<string, mixed> $rules */
    private function theCategoryAsks(array $rules, int $category = 1): void
    {
        CategoryGovernance::query()->updateOrCreate(['category_id' => $category], $rules);
    }

    /** @return array<string, mixed> one size of the attribute that is asked for, as each door sends it */
    private function withASize(string $door): array
    {
        $lists = ['choice_no' => [self::SIZE], 'choice' => ['Strength'], 'choice_attributes' => [self::SIZE]];

        return ($door === 'v3' ? array_map(json_encode(...), $lists) : $lists) + ['choice_options_' . self::SIZE => ['5%'], 'price_5%' => 100, 'qty_5%' => 5, 'sku_5%' => 'S-5'];
    }

    #[DataProvider('everyDoor')]
    public function test_a_new_product_without_it_is_refused_and_one_with_it_is_saved(string $door): void
    {
        $this->theCategoryAsks(['required_attributes' => [self::SIZE]]);
        $products = DB::table('products')->count();

        try {
            $this->add($door, []);
            $this->fail('saved without what its category asks for');
        } catch (\PHPUnit\Framework\ExpectationFailedException $refused) {
            $this->assertStringContainsString('Strength', $refused->getMessage());
        }
        $this->assertSame($products, DB::table('products')->count());

        $this->assertStringContainsString((string) self::SIZE, $this->add($door, $this->withASize($door))->attributes);
    }

    #[DataProvider('everyDoor')]
    public function test_a_rule_that_came_later_stops_nobodys_work_but_a_move_into_the_category_is_asked(string $door): void
    {
        $this->theCategoryAsks(['required_attributes' => [self::SIZE]]);
        $this->save($door, ['unit_price' => 90]);
        $this->assertSame(90.0, (float) DB::table('products')->where('id', WholeShop::PRODUCT)->value('unit_price'));

        $this->theCategoryAsks(['required_attributes' => [self::SIZE]], category: 2);
        $this->theCategoryAsks(['required_attributes' => null]);
        $this->assertStringContainsString('Strength', (string) $this->save($door, ['category_id' => 2, 'unit_price' => 80])->getContent());
        $this->assertSame(1, (int) DB::table('products')->where('id', WholeShop::PRODUCT)->value('category_id'));
    }

    public function test_a_line_of_a_sheet_waits_and_is_not_approved_before_it_has_it(): void
    {
        $this->theCategoryAsks(['required_attributes' => [self::SIZE]]);
        $id = $this->add('the sheet', [])->id;
        $state = static fn (): int => (int) DB::table('products')->where('id', $id)->value('request_status');
        $this->assertSame(0, $state());

        $this->asTheOwner()->post('/admin/products/approve-status', ['id' => $id])->assertStatus(422)->assertJsonPath('message', 'A product of this category must have: Strength');
        $this->post('/admin/marketplace/product-moderation/moderate', ['product_id' => $id, 'action' => 'approved']);
        $this->post('/admin/marketplace/product-moderation/bulk', ['product_ids' => [$id], 'action' => 'approved']);
        $this->assertSame(0, $state());

        DB::table('products')->where('id', $id)->update(['attributes' => json_encode([(string) self::SIZE])]);
        $this->post('/admin/products/approve-status', ['id' => $id])->assertOk();
        $this->assertSame(1, $state());
    }

    public function test_the_seller_is_told_only_of_products_that_lack_it(): void
    {
        $this->theCategoryAsks(['required_attributes' => [self::SIZE]]);
        $told = static fn (): array => collect(iterator_to_array(app(CatalogIntegrityProducer::class)->produce(WholeShop::SHOP_ID), false))
            ->firstWhere('title', 'insight_missing_required_attributes')?->metadata['sample'] ?? [];
        $this->assertSame(['Strength'], $told()[WholeShop::PRODUCT] ?? null);

        DB::table('products')->update(['attributes' => json_encode([(string) self::SIZE])]);
        $this->assertSame([], $told());
    }

    public function test_goods_that_need_a_permit_do_not_leave_the_country_without_one(): void
    {
        $gate = app(RegulatedShippingGate::class);
        $this->assertNull($gate->refusalFor(productId: WholeShop::PRODUCT, source: 'SA', destination: 'KW'));

        $this->theCategoryAsks(['shipping_restricted' => true]);
        $this->assertSame(ShippingRefusal::REGULATED_NEEDS_CLEARANCE, $gate->refusalFor(productId: WholeShop::PRODUCT, source: 'SA', destination: 'KW'));
        $this->assertTrue($gate->needsClearance(productId: WholeShop::PRODUCT, source: 'SA', destination: 'KW'));
        $this->assertNull($gate->refusalFor(productId: WholeShop::PRODUCT, source: 'SA', destination: 'SA'));

        $this->theCategoryAsks(['shipping_restricted' => false]);
        $this->assertNull($gate->refusalFor(productId: WholeShop::PRODUCT, source: 'SA', destination: 'KW'));
    }

    public function test_the_owner_chooses_from_the_attributes_and_every_change_is_written_down(): void
    {
        $save = fn (array $rules) => $this->asTheOwner()->post('/admin/marketplace/category-governance/update', ['category_id' => 1, 'return_window_days' => '', 'restriction_note' => ''] + $rules);
        $save(['required_attributes' => [987654]])->assertSessionHasErrors('required_attributes.0');
        $save(['required_attributes' => [(string) self::SIZE]])->assertSessionHasNoErrors();
        $save(['shipping_restricted' => 1])->assertSessionHasNoErrors();

        $lines = $this->trailOf('category.governance_updated');
        $this->assertSame([null, [self::SIZE]], [$lines[0]->before, $lines[0]->after['required_attributes']]);
        $this->assertSame([[self::SIZE], null, false, true], [$lines[1]->before['required_attributes'], $lines[1]->after['required_attributes'], $lines[1]->before['shipping_restricted'], $lines[1]->after['shipping_restricted']]);

        $this->theCategoryAsks(['required_attributes' => ['strength', self::SIZE]]);
        $this->assertSame([self::SIZE], app(CategoryGovernanceService::class)->requiredAttributes(categoryId: 1), 'a word once typed asks for nothing');
        $this->get('/admin/marketplace/category-governance')->assertOk()->assertSee('value="' . self::SIZE . '" checked', false);
    }

    public function test_the_tax_class_of_a_category_is_kept_and_shown_and_said_to_count_for_nothing(): void
    {
        $save = fn (array $rules) => $this->asTheOwner()->post('/admin/marketplace/category-governance/update', ['category_id' => 1, 'return_window_days' => '', 'restriction_note' => ''] + $rules)->assertSessionHasNoErrors();
        $save(['tax_class' => 'reduced rate']);
        $this->assertSame('reduced rate', CategoryGovernance::query()->where('category_id', 1)->value('tax_class'));
        $this->get('/admin/marketplace/category-governance')->assertOk()
            ->assertSeeInOrder(['Tax class: reduced rate', 'name="tax_class"', 'value="reduced rate"', 'no tax is counted from it']);

        $save(['tax_class' => '']);
        $this->assertSame(['reduced rate', null], [$this->trailOf('category.governance_updated')[1]->before['tax_class'], $this->trailOf('category.governance_updated')[1]->after['tax_class']]);
    }
}

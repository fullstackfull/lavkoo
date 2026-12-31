<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\CommissionRule;
use App\Services\Marketplace\CategoriesUpwards;
use App\Services\Marketplace\CommissionEngine;
use App\Services\Marketplace\CommissionRulesInTheirOrder;
use App\Services\Marketplace\FeeSimulatorService;
use App\Services\Money\MoneyRules;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/**
 * As shipped only the rule of a main category is taken. Where the owner switched it on, a rule holds for the products of every category beneath its own and the
 * nearest has the say. And a rule is made by choosing from what there is.
 */
class ACommissionRuleReachesWhatLiesBeneathItsCategoryTest extends SupervisedSellersTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('commission_rules')->delete();
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['category_id' => 1, 'sub_category_id' => 2, 'sub_sub_category_id' => 3, 'unit_price' => 100, 'discount' => 0]);
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['sales_commission_percentage' => null]);
    }

    private function rule(string $scope, ?int $id, float $percentage, int $priority = 10): int
    {
        return CommissionRule::query()->create(['scope_type' => $scope, 'scope_id' => $id, 'rate_type' => 'percentage', 'percentage' => $percentage, 'priority' => $priority, 'is_active' => 1])->id;
    }

    private function taken(): float
    {
        return app(FeeSimulatorService::class)->simulate(sellerId: WholeShop::SHOP_ID, input: ['product_id' => WholeShop::PRODUCT])['commission_amount'];
    }

    private function letTheRulesReachBeneath(bool $on = true): void
    {
        $this->say([MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH => (int) $on]);
    }

    /** @return array{?int, float} the rule a sold line keeps, and what it was charged */
    private function sell(int $line): array
    {
        OrderManager::recordOrderItemCommission(
            orderId: 990, orderDetailsId: $line, cartItem: ['product_id' => WholeShop::PRODUCT, 'seller_id' => WholeShop::SHOP_ID, 'seller_is' => 'seller'],
            product: (array) DB::table('products')->where('id', WholeShop::PRODUCT)->first(), netLineAmount: 100,
        );
        $sold = DB::table('order_item_commissions')->where('order_details_id', $line)->first();

        return [$sold->commission_rule_id === null ? null : (int) $sold->commission_rule_id, (float) $sold->commission_amount];
    }

    public function test_as_shipped_a_rule_of_a_subcategory_takes_nothing_from_any_sale(): void
    {
        $this->rule('category', 3, 7);
        $this->rule('category', 2, 8, 500);
        $this->assertSame([10.0, [null, 10.0]], [$this->taken(), $this->sell(line: 9901)], 'the rate for all');

        $main = $this->rule('category', 1, 9, 5);
        $this->assertSame([9.0, [$main, 9.0]], [$this->taken(), $this->sell(line: 9902)]);
        $this->assertSame(9.0, app(FeeSimulatorService::class)->simulate(sellerId: WholeShop::SHOP_ID, input: ['category_id' => 3, 'unit_price' => 100])['commission_amount'], 'what a product there would be charged');
        $this->assertSame(1, CategoriesUpwards::ofALine(copy: '{"category_id":1,"sub_category_id":2}', productId: WholeShop::PRODUCT));

        $this->letTheRulesReachBeneath();
        $this->assertSame(8.0, $this->taken());
        $this->letTheRulesReachBeneath(on: false);
        $this->assertSame(9.0, $this->taken());
    }

    public function test_the_page_says_which_rules_do_not_count_yet_and_leads_to_the_switch(): void
    {
        $inner = $this->rule('category', 2, 8);
        $outer = $this->rule('category', 1, 9);
        $listed = static fn (): array => array_map(
            static fn ($rules): array => $rules->pluck('id')->all(),
            array_slice(CommissionRulesInTheirOrder::of(rules: CommissionRule::query()->orderByDesc('priority')->orderByDesc('id')->get()), 0, 2),
        );
        $toTheSwitch = '/admin/settings/policies/money#' . MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH . '_label';

        $this->assertSame(['running' => [$outer], 'beneath' => [$inner]], $listed());
        $this->asTheOwner()->get('/admin/marketplace/commission-rules')->assertOk()
            ->assertSeeInOrder(['Rules that do not count yet', '(1)', 'These rules are for subcategories', $toTheSwitch, '#2</small>'], false);
        $this->get('/admin/settings/policies/money')->assertOk()->assertSee(MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH . '_label', false);

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['category_id' => 2]);
        $this->assertSame([], $listed()['beneath'], 'a category a product names as its main one counts');

        $this->letTheRulesReachBeneath();
        $this->assertSame(['running' => [$inner, $outer], 'beneath' => []], $listed());
        $this->get('/admin/marketplace/commission-rules')->assertOk()->assertDontSee('Rules that do not count yet')->assertDontSee($toTheSwitch, false);
    }

    public function test_the_nearest_category_has_the_say_and_a_higher_priority_beats_it(): void
    {
        $this->letTheRulesReachBeneath();
        $this->rule('category', 3, 7);
        $this->assertSame(7.0, $this->taken());

        $this->rule('category', 2, 8);
        $this->rule('category', 1, 9);
        $this->assertSame(7.0, $this->taken(), 'whichever was written last');

        CommissionRule::query()->where('scope_id', 3)->update(['is_active' => 0]);
        $this->assertSame(8.0, $this->taken());

        $this->rule('category', 1, 5, 500);
        $this->assertSame(5.0, $this->taken());
        $this->rule('product', WholeShop::PRODUCT, 3, 600);
        $this->assertSame(3.0, $this->taken());
    }

    public function test_a_sold_line_is_charged_by_the_rule_of_its_subcategory_and_keeps_it(): void
    {
        $this->letTheRulesReachBeneath();
        $rule = $this->rule('category', 2, 8);
        $this->assertSame([$rule, 8.0], $this->sell(line: 9901));

        $this->rule('category', 3, 20);
        $this->letTheRulesReachBeneath(on: false);
        $sold = DB::table('order_item_commissions')->where('order_details_id', 9901)->first();
        $this->assertSame([$rule, 8.0], [(int) $sold->commission_rule_id, (float) $sold->commission_amount]);
    }

    public function test_the_category_of_a_line_is_read_from_its_own_copy(): void
    {
        $this->letTheRulesReachBeneath();
        $this->assertSame(2, CategoriesUpwards::ofALine(copy: '{"category_id":1,"sub_category_id":"2","sub_sub_category_id":null}', productId: WholeShop::PRODUCT));
        $this->assertSame(3, CategoriesUpwards::ofALine(copy: null, productId: WholeShop::PRODUCT));
        $this->assertNull(CategoriesUpwards::ofALine(copy: null, productId: 0));
        $this->assertSame([3, 2, 1], CategoriesUpwards::from(categoryId: 3));
    }

    public function test_the_page_lists_the_rules_in_the_order_they_are_asked(): void
    {
        $this->letTheRulesReachBeneath();
        $inner = $this->rule('category', 2, 8);
        $this->rule('global', null, 1);
        $outer = $this->rule('category', 1, 9);
        $running = CommissionRulesInTheirOrder::of(rules: CommissionRule::query()->orderByDesc('priority')->orderByDesc('id')->get())['running'];

        $this->assertSame([$inner, $outer], $running->pluck('id')->take(2)->all());
        $this->assertSame($inner, app(CommissionEngine::class)->resolveRule(line: ['category_id' => 3])->id);
    }

    public function test_a_rule_is_for_something_chosen_from_what_there_is(): void
    {
        $this->asTheOwner();
        $find = fn (string $of, string $words): array => array_column($this->getJson("/admin/marketplace/commission-rules/find?of=$of&q=" . urlencode($words))->assertOk()->json('goods'), 'id');
        $this->assertSame([2], $find('category', DB::table('categories')->where('id', 2)->value('name')));
        $this->assertContains(WholeShop::SHOP_ID, $find('vendor', DB::table('shops')->where('seller_id', WholeShop::SHOP_ID)->value('name')));
        $this->assertContains(WholeShop::PRODUCT, $find('product', (string) WholeShop::PRODUCT));

        $write = fn (array $scope) => $this->post('/admin/marketplace/commission-rules', $scope + ['rate_type' => 'percentage', 'percentage' => 5, 'is_active' => 1]);
        $write(['scope_type' => 'category', 'scope' => ['category' => 2, 'product' => WholeShop::PRODUCT]])->assertSessionHasNoErrors();
        $this->assertSame(['category', 2], array_values(CommissionRule::query()->sole()->only(['scope_type', 'scope_id'])));
        foreach (['category', 'vendor', 'product'] as $scope) {
            $write(['scope_type' => $scope, 'scope' => [$scope => 987654]])->assertSessionHasErrors('scope_id');
        }
        $this->assertSame(1, CommissionRule::query()->count());
        $this->get('/admin/marketplace/commission-rules?preview_amount=100&preview_product_id=' . WholeShop::PRODUCT)->assertOk()->assertSee('data-k-find-known', false);
    }
}

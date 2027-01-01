<?php

namespace Tests\Feature\PaymentEngine\PayPlans;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Panel\PaymentPanelSwitch;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakePlans;
use Tests\Support\Payments\ShowsPayPlans;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/** The page of a product, quick view, the basket and the answer for the app, over a whole shop. The provider is invented. */
class ThePlansOfAPageTest extends TestCase
{
    use BuildsPaymentEngineWorld;
    use OpensTheWholeShop;
    use ShowsPayPlans;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const GATEWAY = 'halves_trial';

    private const ENGINE_MARKS = ['payment_account_assignments', 'payment_gateway_offers', 'payment_gateway_stops', 'payment_gateway_moves', 'payment_gateway_accounts', 'payment_settings_versions',
        'payment_seller_appointments', 'payment_collection_mandates', 'payment_routing_rules', 'legal_entities', 'pay_plan_versions', 'pay_plan_drafts', 'pay_plan_papers', 'pay_plan_marks', 'carts'];

    private FakePlans $plans;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheWholeShop();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        array_map(static fn (string $table): int => DB::table($table)->delete(), self::ENGINE_MARKS);
        DB::table('flash_deals')->delete();
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update([
            'unit_price' => 100, 'discount' => 10, 'discount_type' => 'percent', 'minimum_order_qty' => 1, 'storefront_country' => 'SA', 'current_stock' => 50, 'colors' => '["#FF0000"]',
            'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['50 ml', '100 ml']]]),
            'variation' => json_encode([['type' => 'Red-50ml', 'price' => 120, 'sku' => 'a', 'qty' => 20], ['type' => 'Red-100ml', 'price' => 200.5, 'sku' => 'b', 'qty' => 20]]),
        ]);

        $this->turnCompanyAccountsOn();
        $this->connectors(new FakeConnector(['key' => self::GATEWAY, 'words' => self::GATEWAY, 'methods' => [PaymentMethodKind::PAY_LATER]]));
        $company = $this->aCompanyIn('SA');
        $account = $this->aMerchant(company: $company, country: 'SA', gateway: self::GATEWAY);
        $this->isOffered(market: 'SA', gateway: self::GATEWAY);
        $this->anAssignment(account: $account, market: 'SA', company: $company, currency: 'SAR', instead: ['methods' => [PaymentMethodKind::PAY_LATER->value]]);
        $this->plansComeFrom($this->plans = new FakePlans(self::GATEWAY, fn (PriceShown $price) => $this->aPlan(self::GATEWAY, $price->currency, $price->amount, [])));
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    #[Test]
    public function a_page_of_a_shop_that_shows_nothing_is_the_page_it_was(): void
    {
        $this->assertSame(0, substr_count($this->page(), '<lk-later'));
        $this->assertSame(['order' => [], 'waiting' => [], 'providers' => []], $this->getJson($this->address())->assertOk()->json());
        $this->assertSame([], $this->plans->asked);
    }

    #[Test]
    public function the_part_stands_once_on_the_page_and_once_in_quick_view(): void
    {
        $this->marketShows('SA', [self::GATEWAY => ['product' => true]]);

        $page = $this->page();
        $this->assertSame(1, substr_count($page, '<lk-later'));
        $this->assertLessThan(strpos($page, 'product-add-and-buy-section'), strpos($page, '<lk-later'), 'it stands before the button to buy');

        $quickView = $this->get('/quick-view?product_id=' . WholeShop::IN_HOUSE_PRODUCT, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('view');
        $this->assertSame(1, substr_count($quickView, '<lk-later'));
        $this->assertSame([], $this->plans->asked, 'drawing a page asks no provider');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function choices(): array
    {
        return [
            'the small one' => [['color' => '#FF0000', 'choice_1' => '50 ml', 'quantity' => 1]],
            'the large one' => [['color' => '#FF0000', 'choice_1' => '100 ml', 'quantity' => 1]],
            'three large ones' => [['color' => '#FF0000', 'choice_1' => '100 ml', 'quantity' => 3]],
        ];
    }

    /** @param array<string, mixed> $chosen */
    #[Test]
    #[DataProvider('choices')]
    public function the_price_is_the_one_the_page_shows_and_never_the_one_that_was_sent(array $chosen): void
    {
        $this->marketShows('SA', [self::GATEWAY => ['product' => true]]);
        $code = 'Red-' . str_replace(' ', '', $chosen['choice_1']);
        $shown = $this->postJson('/cart/variant_price', ['id' => WholeShop::IN_HOUSE_PRODUCT, 'product_variation_code' => $code, ...$chosen])->assertOk()->json('price');

        $said = $this->getJson($this->address($chosen + ['price' => '1', 'amount' => '1', 'currency' => 'KWD', 'market' => 'KW']))->assertOk()->json();

        $this->assertSame([self::GATEWAY], $said['order']);
        $this->assertSame('SAR', $said['currency']);
        $this->assertSame(preg_replace('/[^\d.]/', '', strip_tags($shown)), preg_replace('/[^\d.]/', '', $said['amount']['text']));
        $this->assertSame($said['amount']['value'], $this->plans->asked[0]->amount);
    }

    #[Test]
    public function a_variant_that_does_not_exist_has_no_plan(): void
    {
        $this->marketShows('SA', [self::GATEWAY => ['product' => true]]);

        $this->assertSame([], $this->getJson($this->address(['color' => '#FF0000', 'choice_1' => '5 l']))->assertOk()->json('order'));
        $this->assertSame([], $this->getJson('/pay-plans/product/999999')->assertOk()->json('order'));
    }

    #[Test]
    public function the_app_reads_the_same_figures(): void
    {
        $this->marketShows('SA', [self::GATEWAY => ['product' => true]]);

        $plan = $this->getJson('/api/v1/pay-plans/product/' . WholeShop::IN_HOUSE_PRODUCT . '?variant=Red-50ml&quantity=2&guest_id=' . WholeShop::GUEST_ID)->assertOk()->json('providers.0.plans.0');

        $this->assertSame('216.00', $plan['total']['value']);
        $this->assertStringContainsString('SAR', $plan['total']['text']);
    }

    #[Test]
    public function looking_begins_no_payment_and_writes_nothing(): void
    {
        $this->marketShows('SA', [self::GATEWAY => ['product' => true]]);
        $before = [DB::table('payment_requests')->count(), DB::table('payment_attempts')->count()];
        $written = [];
        DB::listen(static function ($query) use (&$written): void {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1) {
                $written[] = $query->sql;
            }
        });

        $this->getJson($this->address(['color' => '#FF0000', 'choice_1' => '50 ml']))->assertOk();

        $this->assertSame($before, [DB::table('payment_requests')->count(), DB::table('payment_attempts')->count()]);
        $this->assertSame([], preg_grep('/pay/i', $written));
    }

    #[Test]
    public function the_basket_shows_a_plan_of_what_the_chosen_lines_cost(): void
    {
        $this->marketShows('SA', [self::GATEWAY => ['product' => true, 'cart' => false]]);
        $this->postJson('/cart/add', ['id' => WholeShop::IN_HOUSE_PRODUCT, 'color' => '#FF0000', 'choice_1' => '100 ml', 'quantity' => 2])->assertOk();
        $this->assertSame([], $this->postJson('/pay-plans/basket')->assertOk()->json('order'), 'the basket has a switch of its own');

        $this->marketShows('SA', [self::GATEWAY => ['product' => false, 'cart' => true]]);
        $this->assertSame([self::GATEWAY], $this->postJson('/pay-plans/basket')->assertOk()->json('order'));
        $asked = end($this->plans->asked);
        $this->assertSame([PriceShown::CART, 'SAR'], [$asked->place, $asked->currency]);
        $this->assertGreaterThanOrEqual(360.9, (float) $asked->amount, 'two of 200.50 with a tenth off, and what delivery and tax add');
        $this->assertSame([], $this->getJson($this->address())->assertOk()->json('order'));
    }

    #[Test]
    public function an_app_is_told_where_plans_stand_and_nothing_where_there_are_none(): void
    {
        $this->assertArrayNotHasKey('pay_plans', $this->getJson('/api/v1/config')->assertOk()->json());

        $this->marketShows('SA', [self::GATEWAY => ['product' => true, 'cart' => false]]);
        $this->assertSame(['product' => true, 'cart' => false], $this->getJson('/api/v1/config')->assertOk()->json('pay_plans'));
    }

    #[Test]
    public function the_preview_of_the_panel_draws_the_draft_with_the_part_of_the_website(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => PaymentPanelSwitch::SETTING], ['value' => '1']);
        Cache::flush();
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        $preview = '/admin/payments/plans/preview';
        $asked = '?' . http_build_query(['market' => 'SA', 'product' => WholeShop::IN_HOUSE_PRODUCT, 'variant' => 'Red-50ml', 'quantity' => 2]);
        $this->post('/admin/payments/gateways/' . self::GATEWAY . '/plans/propose', ['market' => 'SA', 'show' => '1'])->assertRedirect();

        $this->assertSame([self::GATEWAY], $this->getJson("$preview/answer$asked&of=draft")->assertOk()->json('order'));
        $this->assertSame('216.00', end($this->plans->asked)->amount);
        $this->assertSame([], $this->getJson("$preview/answer$asked&of=in_force")->assertOk()->json('order'), 'customers see what is in force');
        $this->assertSame([], $this->getJson($this->address())->assertOk()->json('order'));

        $this->getJson("$preview/answer$asked&of=draft&sale_price=80.25")->assertOk();
        $this->assertSame('160.50', end($this->plans->asked)->amount);

        $this->assertStringContainsString('<iframe', $this->get($preview . $asked)->assertOk()->getContent());
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true], ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
        ])]);
        Cache::flush();
        clearWebConfigCacheKeys();
        $arabic = $this->get("$preview/frame$asked&language=sa")->assertOk()->getContent();
        $this->assertSame(1, substr_count($arabic, '<lk-later'));
        $this->assertStringContainsString('dir="rtl"', $arabic);
        $this->assertStringContainsString('dir="ltr"', $this->get("$preview/frame$asked&language=en")->assertOk()->getContent());
    }

    /** @param array<string, mixed> $chosen */
    private function address(array $chosen = []): string
    {
        return '/pay-plans/product/' . WholeShop::IN_HOUSE_PRODUCT . '?' . http_build_query($chosen);
    }

    private function page(): string
    {
        return (string) $this->get('/product/' . DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->value('slug'))->assertOk()->getContent();
    }
}

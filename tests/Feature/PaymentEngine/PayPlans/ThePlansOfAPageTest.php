<?php

namespace Tests\Feature\PaymentEngine\PayPlans;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use Illuminate\Routing\Middleware\ThrottleRequests;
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

        $plan = $this->getJson('/api/v1/pay-plans/product/' . WholeShop::IN_HOUSE_PRODUCT . '?variant=Red-50ml&quantity=2&guest_id=' . WholeShop::GUEST_ID)->assertOk()->json('providers.0.plan');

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

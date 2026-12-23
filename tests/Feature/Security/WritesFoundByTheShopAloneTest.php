<?php

namespace Tests\Feature\Security;

use App\Models\Seller;
use App\Models\SellerAutomationRule;
use App\Models\SellerStaff;
use App\Services\Marketplace\SellerApiKeyService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Marketplace\SellerWebhookDispatcher;
use App\Services\SellerAutomation\AutomationEngine;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerIssueTables;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * k:206 and k:207 for a request that names no market at all, which the gate has nothing to refuse in: the acts that used to find their row, or the whole
 * shop, by the seller alone. The shop here sells in Saudi Arabia and the Emirates; its owner holds both and the staff member holds Saudi Arabia.
 */
class WritesFoundByTheShopAloneTest extends TestCase
{
    use BuildsSellerIssueTables;
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const STAFF_TOKEN = 'staff-of-saudi-arabia-token-that-is-longer-than-thirty-characters';

    private const EVERY_PERMISSION = ['products.view', 'products.manage', 'orders.view', 'orders.manage', 'promotions.manage', 'finance.view', 'payouts.request', 'shop_settings.manage'];

    private const SAUDI_PRODUCT = 501;

    private const EMIRATI_PRODUCT = 502;

    private const EMIRATI_ORDER = 102;

    private int $staffId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerCentreTables();
        $this->createSellerWebhookTables();
        $this->createTheTrailOfTheRules();
        Schema::table('shipping_methods', static function (Blueprint $table): void {
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->nullable();
            $table->string('duration')->nullable();
            $table->decimal('cost', 40, 20)->default(0);
            $table->boolean('status')->default(true);
            $table->string('storefront_country', 2)->nullable();
        });
        $this->switchMarketScopesOn();

        $this->insertSellerProduct(id: self::SAUDI_PRODUCT, sellerId: self::SELLER, market: 'SA', stock: 3, unitPrice: 10);
        $this->insertSellerProduct(id: self::EMIRATI_PRODUCT, sellerId: self::SELLER, market: 'AE', stock: 3, unitPrice: 10);
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $this->insertRole(self::SELLER, 'All', self::EVERY_PERMISSION), token: self::STAFF_TOKEN);
        $this->grantMarket(sellerId: self::SELLER, market: 'SA', staffId: $this->staffId);
    }

    protected function tearDown(): void
    {
        foreach (['seller_automation_actions', 'seller_webhook_deliveries', 'seller_webhooks'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function actsOnTheWholeShop(): array
    {
        return [
            'what the shop is called' => ['PUT', 'shop-update'],
            'closing it for a holiday' => ['PUT', 'vacation-add'],
            'closing it for now' => ['PUT', 'temporary-close'],
            'a withdrawal' => ['POST', 'balance-withdraw'],
            'another amount of it' => ['POST', 'balance-withdraw-update'],
            'taking it back' => ['DELETE', 'close-withdraw-request'],
            'the clearance sale' => ['POST', 'clearance-sale/config-status-update'],
            'the figures of it' => ['POST', 'clearance-sale/config-data-update'],
            'who delivers' => ['GET', 'shipping/selected-shipping-method?shipping_type=order_wise'],
            'the price floor' => ['PUT', 'seller-center/finance/pricing-policy'],
            'an endpoint that is told of every market' => ['POST', 'seller-center/integrations/webhooks'],
        ];
    }

    /** One thing for every market of the shop, so it is for whoever holds them all, and the owner of a shop of two markets does. */
    #[DataProvider('actsOnTheWholeShop')]
    public function test_an_act_on_the_whole_shop_is_for_whoever_holds_all_its_markets(string $method, string $uri): void
    {
        $shop = DB::table('shops')->where('seller_id', self::SELLER)->first();

        $refused = $this->asTheStaffMember($method, $uri);
        $this->assertSame([403, ['market_scope']], [$refused->status(), $refused->json('errors.*.code')]);
        $this->assertEquals($shop, DB::table('shops')->where('seller_id', self::SELLER)->first());

        $this->assertNotContains('market_scope', (array) $this->sellerApi($method, $uri)->json('errors.*.code'));

        $this->grantMarket(sellerId: self::SELLER, market: 'AE', staffId: $this->staffId);
        $this->assertNotContains('market_scope', (array) $this->asTheStaffMember($method, $uri)->json('errors.*.code'));
    }

    public function test_the_lines_of_an_order_of_another_market_are_not_edited(): void
    {
        foreach (['orders/edit-order-submit', 'orders/edit-order-validation'] as $uri) {
            $answer = $this->asTheStaffMember('POST', $uri, ['order_id' => self::EMIRATI_ORDER, 'products' => []]);
            $this->assertSame([404, ['order']], [$answer->status(), $answer->json('errors.*.code')], $uri);

            $this->assertNotSame(['order'], $this->sellerApi('POST', $uri, ['order_id' => self::EMIRATI_ORDER, 'products' => []])->json('errors.*.code'), $uri);
        }
    }

    public function test_a_delivery_method_of_another_market_is_not_seen_changed_or_deleted(): void
    {
        foreach ([1 => null, 2 => 'SA', 3 => 'AE'] as $id => $market) {
            DB::table('shipping_methods')->insert(['id' => $id, 'title' => 'Method ' . $id, 'creator_id' => self::SELLER, 'creator_type' => 'seller', 'cost' => 5, 'storefront_country' => $market]);
        }
        $itsOwn = DB::table('shipping_methods')->find(3);

        $this->assertSame([1, 2], array_column($this->asTheStaffMember('GET', 'shipping-method/list')->json(), 'id'), 'one that names no market is the default store\'s');
        $this->assertNull($this->asTheStaffMember('GET', 'shipping-method/edit/3')->json('id'));
        $this->asTheStaffMember('PUT', 'shipping-method/status', ['id' => 3, 'status' => 0]);
        $this->asTheStaffMember('PUT', 'shipping-method/update/3', ['title' => 'Theirs now', 'duration' => '1', 'cost' => 1]);
        $this->asTheStaffMember('DELETE', 'shipping-method/delete/3', ['id' => 3]);
        $this->assertEquals($itsOwn, DB::table('shipping_methods')->find(3));

        $this->sellerApi('DELETE', 'shipping-method/delete/3', ['id' => 3]);
        $this->assertNull(DB::table('shipping_methods')->find(3));
    }

    public function test_a_new_delivery_method_is_of_the_market_of_whoever_made_it(): void
    {
        $method = ['title' => 'By hand', 'duration' => '2 days', 'cost' => 5];

        $this->asTheStaffMember('POST', 'shipping-method/add', $method)->assertOk();
        $this->assertSame('SA', DB::table('shipping_methods')->sole()->storefront_country);

        $this->sellerApi('POST', 'shipping-method/add', $method)->assertForbidden();
        $this->sellerApi('POST', 'shipping-method/add', $method, headers: ['X-Storefront' => 'AE'])->assertOk();
        $this->assertSame(['AE', 'SA'], DB::table('shipping_methods')->orderBy('storefront_country')->pluck('storefront_country')->all(), 'with two markets and none named nothing was written');
    }

    /** The scheduler runs a rule for nobody. It reaches what its author may reach on the day it runs, and not what they could on the day they wrote it. */
    public function test_a_rule_changes_only_the_products_of_the_markets_its_author_holds(): void
    {
        $rule = $this->ruleWrittenBy(staffId: $this->staffId);
        $this->runTheScheduler();
        $this->assertSame([self::SAUDI_PRODUCT => 0, self::EMIRATI_PRODUCT => 1], $this->shown());

        $this->showEverything();
        DB::table(SellerMarketScope::TABLE)->where('staff_id', $this->staffId)->update(['country' => 'AE']);
        $this->runTheScheduler();
        $this->assertSame([self::SAUDI_PRODUCT => 1, self::EMIRATI_PRODUCT => 0], $this->shown());

        $this->showEverything();
        DB::table('seller_automation_rules')->where('id', $rule)->update(['created_by_staff_id' => null]);
        $this->runTheScheduler();
        $this->assertSame([self::SAUDI_PRODUCT => 0, self::EMIRATI_PRODUCT => 0], $this->shown(), 'the owner\'s rule reaches both');
        $this->assertNull(app(SellerMarketScope::class)->boundGrant(), 'and nothing of a rule is left bound after it');
    }

    /** Rewriting the owner's rule would be reaching the other market with the owner's hand. Running it by hand reaches what both of them may. */
    public function test_a_rule_that_reaches_another_market_is_not_changed_by_whoever_does_not_hold_it(): void
    {
        $ofTheOwner = $this->ruleWrittenBy(staffId: null);
        $ofTheStaffMember = $this->ruleWrittenBy(staffId: $this->staffId);
        $before = DB::table('seller_automation_rules')->find($ofTheOwner);

        foreach ([['PUT', ''], ['PUT', '/status'], ['DELETE', '']] as [$method, $act]) {
            $answer = $this->asTheStaffMember($method, "seller-center/automation/rules/{$ofTheOwner}{$act}", ['status' => 'paused']);
            $this->assertSame([403, ['market_scope']], [$answer->status(), $answer->json('errors.*.code')], $method . $act);
        }
        $this->assertEquals($before, DB::table('seller_automation_rules')->find($ofTheOwner));

        $this->assertSame([self::SAUDI_PRODUCT], array_column($this->asTheStaffMember('GET', "seller-center/automation/rules/{$ofTheOwner}/preview")->json('subjects'), 'subject_id'));
        $this->asTheStaffMember('POST', "seller-center/automation/rules/{$ofTheOwner}/run")->assertOk();
        $this->assertSame([self::SAUDI_PRODUCT => 0, self::EMIRATI_PRODUCT => 1], $this->shown());

        $this->asTheStaffMember('PUT', "seller-center/automation/rules/{$ofTheStaffMember}/status", ['status' => 'paused'])->assertOk();
        $this->sellerApi('PUT', "seller-center/automation/rules/{$ofTheOwner}/status", ['status' => 'paused'])->assertOk();
    }

    /** A key is a way to work without signing in, so it works where whoever issued it does, and stops when they do. */
    public function test_a_key_works_in_the_markets_of_whoever_issued_it(): void
    {
        $keys = app(SellerApiKeyService::class);
        $seller = Seller::query()->findOrFail(self::SELLER);
        $ofTheOwner = $keys->issue(SellerPrincipal::owner($seller), 'Owner', ['orders.view', 'shop_settings.manage']);
        $ofTheStaffMember = $keys->issue(
            SellerPrincipal::staff($seller, SellerStaff::query()->findOrFail($this->staffId), self::EVERY_PERMISSION),
            'Staff',
            ['orders.view', 'shop_settings.manage'],
        );

        $this->assertEqualsCanonicalizing([101, 102, 104, 105], $this->ordersSeenBy($ofTheOwner['plaintext']));
        $this->assertEqualsCanonicalizing([101, 104, 105], $this->ordersSeenBy($ofTheStaffMember['plaintext']));
        $this->sellerApi('POST', 'orders/list', ['limit' => 20, 'offset' => 1], $ofTheStaffMember['plaintext'], ['X-Storefront' => 'AE'])->assertForbidden();
        $this->flushHeaders();

        $this->assertSame(['Staff'], array_column($this->asTheStaffMember('GET', 'seller-center/integrations/keys')->json('keys'), 'name'));
        $this->asTheStaffMember('DELETE', 'seller-center/integrations/keys/' . $ofTheOwner['key']->id)->assertNotFound();
        $this->assertCount(2, $this->sellerApi('GET', 'seller-center/integrations/keys')->json('keys'));

        DB::table('seller_staff')->where('id', $this->staffId)->update(['status' => 'inactive']);
        $this->assertSame([], $this->ordersSeenBy($ofTheStaffMember['plaintext']), 'it sees nothing, names no market it may work in, and makes nothing');
        $this->sellerApi('POST', 'orders/list', ['limit' => 20, 'offset' => 1], $ofTheStaffMember['plaintext'], ['X-Storefront' => 'SA'])->assertForbidden();
        $this->flushHeaders();
        $this->sellerApi('POST', 'shipping-method/add', ['title' => 'By hand', 'duration' => '2 days', 'cost' => 5], $ofTheStaffMember['plaintext'])->assertForbidden();
        $this->assertSame(0, DB::table('shipping_methods')->count());
    }

    /** An endpoint holds no token, so nothing after the sending could hold back what a shop is not granted. */
    public function test_an_endpoint_is_told_nothing_of_a_market_the_shop_is_not_granted(): void
    {
        DB::table('seller_webhooks')->insert(['seller_id' => self::SELLER, 'url' => 'https://shop.example.test/hook', 'events' => json_encode(['order.placed']), 'secret' => encrypt('a')]);
        $tell = fn (?string $market): int => app(SellerWebhookDispatcher::class)->dispatch(self::SELLER, 'order.placed', ['order_id' => 1], market: $market);

        $this->assertSame([1, 1, 0, 1, 1], [$tell('SA'), $tell('AE'), $tell('KW'), $tell(''), $tell(null)], 'a record that names no market is the default store\'s');

        config([SellerMarketScope::SWITCH => false]);
        $this->assertSame(1, $tell('KW'), 'off, as before');
    }

    /** As the platform ships, the same requests are answered the way they were. */
    public function test_while_the_feature_is_off_a_stored_grant_narrows_none_of_this(): void
    {
        config([SellerMarketScope::SWITCH => false]);
        DB::table('shipping_methods')->insert(['id' => 3, 'title' => 'Emirati', 'creator_id' => self::SELLER, 'creator_type' => 'seller', 'cost' => 5, 'storefront_country' => 'AE']);

        foreach (self::actsOnTheWholeShop() as $what => [$method, $uri]) {
            $this->assertNotContains('market_scope', (array) $this->asTheStaffMember($method, $uri)->json('errors.*.code'), $what);
        }
        $this->assertSame([3], array_column($this->asTheStaffMember('GET', 'shipping-method/list')->json(), 'id'));

        $this->ruleWrittenBy(staffId: $this->staffId);
        $this->runTheScheduler();
        $this->assertSame([self::SAUDI_PRODUCT => 0, self::EMIRATI_PRODUCT => 0], $this->shown());
    }

    private function asTheStaffMember(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->sellerApi($method, $uri, $data, self::STAFF_TOKEN);
    }

    /** @return list<int> */
    private function ordersSeenBy(string $token): array
    {
        return array_column((array) $this->sellerApi('POST', 'orders/list', ['limit' => 20, 'offset' => 1], $token)->json('orders'), 'id');
    }

    private function ruleWrittenBy(?int $staffId): int
    {
        $id = 1 + (int) DB::table('seller_automation_rules')->max('id');
        $this->insertAutomationRule(id: $id, sellerId: self::SELLER, productIds: [self::SAUDI_PRODUCT, self::EMIRATI_PRODUCT]);
        DB::table('seller_automation_rules')->where('id', $id)->update(['created_by_staff_id' => $staffId]);

        return $id;
    }

    private function runTheScheduler(): void
    {
        DB::table('seller_automation_rules')->update(['last_run_at' => null, 'last_fired_at' => null]);
        app(AutomationEngine::class)->runDue();
        $this->assertSame(0, DB::table('seller_automation_rules')->where('status', SellerAutomationRule::STATUS_SUSPENDED)->count());
    }

    private function showEverything(): void
    {
        DB::table('products')->update(['status' => 1]);
    }

    /** @return array<int, int> */
    private function shown(): array
    {
        return DB::table('products')->orderBy('id')->pluck('status', 'id')->map(static fn ($status): int => (int) $status)->all();
    }

    /** What the engine writes down about each thing a rule did: it applies nothing it cannot write down. */
    private function createTheTrailOfTheRules(): void
    {
        Schema::create('seller_automation_actions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('run_id');
            $table->unsignedBigInteger('rule_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label')->nullable();
            $table->string('action');
            $table->string('status');
            $table->string('reason')->nullable();
            $table->longText('before')->nullable();
            $table->longText('after')->nullable();
            $table->timestamp('reverted_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
        });
    }
}

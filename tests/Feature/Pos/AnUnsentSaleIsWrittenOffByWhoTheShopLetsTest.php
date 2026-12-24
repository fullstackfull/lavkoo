<?php

namespace Tests\Feature\Pos;

use App\Models\Seller;
use App\Services\Marketplace\SellerApiKeyService;
use App\Services\Marketplace\SellerPermissionService;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Pos\UnsentSaleWriteOff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * A till sale that a phone could not send and that has waited two days is the shop's to account for (K-06/K-12, `k:468`): the owner writes it off, or
 * somebody the owner gave the permission in the market of the sale, and nobody else. Every case goes through the seller API's own route.
 */
class AnUnsentSaleIsWrittenOffByWhoTheShopLetsTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use GrantsSellerMarkets;

    private const ROUTE = 'pos/unsent-sales/write-off';

    private const STAFF_TOKEN = 'staff-manager-token-that-is-longer-than-thirty-characters';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheSellerCentreTables();
        (require database_path('migrations/2026_11_23_110000_create_pos_sale_idempotency_keys_table.php'))->up();
        config(['gcc.seller.unsent_sales_can_be_written_off' => true]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('pos_sale_idempotency_keys');
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_owner_writes_a_sale_off_and_one_line_says_who_and_why(): void
    {
        $this->writeOff()->assertOk()->assertExactJson(['written_off' => true]);

        $line = DB::table('audit_logs')->sole();
        $this->assertSame([UnsentSaleWriteOff::AUDIT_ACTION, 'seller', self::SELLER, 'seller', self::SELLER], [
            $line->action, $line->actor_type, (int) $line->actor_id, $line->subject_type, (int) $line->subject_id,
        ]);
        $this->assertEquals(
            ['amount' => 12.5, 'amount_as_shown' => 'KD 12.500', 'taken_at' => '2026-12-19T09:00:00', 'taken_by_staff_id' => 4, 'reason' => 'The customer returned the goods'],
            json_decode($line->after, true),
        );
        $this->assertSame('sale-1', json_decode($line->context, true)['sale_key']);
        $this->assertNull(DB::table('pos_sale_idempotency_keys')->sole()->order_id, 'the key is taken, so the sale is never recorded afterwards');
    }

    public function test_asking_twice_writes_one_line(): void
    {
        $this->writeOff()->assertOk();
        $this->writeOff()->assertOk()->assertExactJson(['written_off' => true]);

        $this->assertSame(1, DB::table('audit_logs')->count());
    }

    public function test_a_sale_that_reached_the_server_after_all_is_not_written_off_and_is_named(): void
    {
        DB::table('pos_sale_idempotency_keys')->insert(['seller_id' => self::SELLER, 'idempotency_key' => 'sale-1', 'order_id' => 100_045]);

        $this->writeOff()->assertStatus(409)->assertExactJson(['written_off' => false, 'order_id' => 100_045]);

        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_the_same_key_in_another_shop_is_another_sale(): void
    {
        DB::table('pos_sale_idempotency_keys')->insert(['seller_id' => self::OTHER_SELLER, 'idempotency_key' => 'sale-1', 'order_id' => 100_045]);

        $this->writeOff()->assertOk();

        $this->assertSame(2, DB::table('pos_sale_idempotency_keys')->count());
    }

    public function test_a_cashier_is_refused_and_a_manager_is_not(): void
    {
        $roleId = $this->insertRole(sellerId: self::SELLER, name: 'Cashier', permissions: ['orders.view', 'orders.manage']);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $roleId, token: self::STAFF_TOKEN);

        $this->writeOff(token: self::STAFF_TOKEN)->assertStatus(403);
        $this->assertSame([0, 0], [DB::table('audit_logs')->count(), DB::table('pos_sale_idempotency_keys')->count()], 'orders.manage does not hold it');

        DB::table('seller_roles')->where('id', $roleId)->update(['permissions' => json_encode([UnsentSaleWriteOff::PERMISSION])]);
        $this->writeOff(token: self::STAFF_TOKEN)->assertOk();

        $this->assertSame(['seller_staff', $staffId], [DB::table('audit_logs')->value('actor_type'), (int) DB::table('audit_logs')->value('actor_id')]);
    }

    public function test_the_permission_is_the_one_held_in_the_market_of_the_sale(): void
    {
        $this->createTheMarketGrantTable();
        $this->switchMarketScopesOn();
        $cashier = $this->insertRole(sellerId: self::SELLER, name: 'Cashier', permissions: ['orders.manage']);
        $manager = $this->insertRole(sellerId: self::SELLER, name: 'Manager', permissions: ['orders.manage', UnsentSaleWriteOff::PERMISSION]);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $cashier, token: self::STAFF_TOKEN);
        foreach (['SA' => $cashier, 'KW' => $manager] as $market => $roleId) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
            $this->grantMarket(sellerId: self::SELLER, market: $market, staffId: $staffId, roleId: $roleId);
        }

        $this->writeOff(token: self::STAFF_TOKEN, market: 'SA')->assertStatus(403);
        $this->writeOff(token: self::STAFF_TOKEN, market: 'KW')->assertOk();

        $this->assertSame(1, DB::table('audit_logs')->count());
    }

    public function test_a_reason_and_a_key_are_asked_for(): void
    {
        $this->writeOff(['reason' => ''])->assertStatus(422);
        $this->writeOff(['sale_key' => null])->assertStatus(422);

        $this->assertSame(0, DB::table('pos_sale_idempotency_keys')->count());
    }

    /** A sale that left the phone with nothing written down is the harm this exists to end. */
    public function test_a_line_that_cannot_be_written_takes_the_write_off_back(): void
    {
        Schema::drop('audit_logs');

        $this->writeOff()->assertStatus(500);

        $this->assertSame(0, DB::table('pos_sale_idempotency_keys')->count());
    }

    public function test_the_app_is_told_that_a_write_off_exists_only_while_it_does(): void
    {
        $me = $this->sellerApi('GET', 'seller-center/security/me')->assertOk();
        $this->assertTrue($me->json('unsent_sales_can_be_written_off'));
        $this->assertContains(UnsentSaleWriteOff::PERMISSION, $me->json('permissions'));

        config(['gcc.seller.unsent_sales_can_be_written_off' => false]);

        $me = $this->sellerApi('GET', 'seller-center/security/me')->assertOk();
        $this->assertArrayNotHasKey('unsent_sales_can_be_written_off', $me->json());
        $this->assertNotContains(UnsentSaleWriteOff::PERMISSION, $me->json('permissions'));
        $this->assertNotContains(UnsentSaleWriteOff::PERMISSION, app(SellerPermissionService::class)->allKeys(), 'no role form offers it');
        $this->writeOff()->assertNotFound();
        $this->assertSame([0, 0], [DB::table('audit_logs')->count(), DB::table('pos_sale_idempotency_keys')->count()]);
    }

    /** Whoever lets a sale go answers for it by name, and a key is nobody. */
    public function test_an_api_key_is_never_given_the_permission_and_is_refused_with_it(): void
    {
        $issued = app(SellerApiKeyService::class)->issue(
            principal: SellerPrincipal::owner(Seller::find(self::SELLER)), name: 'Reports', scopes: ['orders.manage', UnsentSaleWriteOff::PERMISSION],
        );
        $this->assertSame(['orders.manage'], $issued['key']->scopes);
        DB::table('audit_logs')->delete();
        DB::table('seller_api_keys')->update(['scopes' => json_encode([UnsentSaleWriteOff::PERMISSION])]);

        $this->writeOff(token: $issued['plaintext'])->assertStatus(403)->assertJsonPath('errors.0.code', 'api_key');

        $this->assertSame([0, 0], [DB::table('audit_logs')->count(), DB::table('pos_sale_idempotency_keys')->count()]);
    }

    /** @param array<string, mixed> $body */
    private function writeOff(array $body = [], string $token = self::SELLER_TOKEN, ?string $market = null): TestResponse
    {
        $this->flushHeaders();
        if ($market !== null) {
            $this->withHeader('X-Storefront', $market);
        }

        return $this->sellerApi('POST', self::ROUTE, $body + [
            'sale_key' => 'sale-1', 'amount' => 12.5, 'amount_as_shown' => 'KD 12.500', 'taken_at' => '2026-12-19T09:00:00', 'taken_by_staff_id' => 4,
            'reason' => 'The customer returned the goods',
        ], token: $token);
    }
}

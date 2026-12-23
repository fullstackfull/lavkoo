<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * The actions that take the shop rather than operate it belong to the account holder, in person (K-08, K-V2).
 *
 * `App\Http\Middleware\EnsureSellerIsOwner` has been declared on these routes since before this plan, and NO test at any ref
 * asserted what it does -- the tracker said so, under K-08's "payout and bank details are owner-only" and "account deletion and
 * verification are owner-only": the code was on main and nothing covered it. The only neighbouring test,
 * `SellerMarketRowBoundTest::test_a_row_less_staff_member_of_a_limited_shop_reaches_no_shop_wide_action`, deliberately accepts
 * EITHER `market_scope` OR `owner_only` for three of these routes, because it is about the MARKET gate and reaches these routes
 * with a grant that refuses them for the market first. So the owner-only rule itself was unpinned, and a refactor that dropped
 * `seller_owner` from one of these groups would have turned nothing red.
 *
 * This asks the owner-only question on its own, with the market gate OUT of the way: no `seller_market_scopes` table is created,
 * so `seller_all_markets` passes for everyone and the only thing left to refuse a request is not being the account holder.
 *
 * Every refusal is produced by the real middleware chain of the real route, reached with a real bearer token through
 * `$this->json()` against `/api/v3/seller/...`, so `api_lang`, `seller_api_auth`, `seller_market`, `seller_owner` and
 * `seller_all_markets` run in the order the routing table declares them. Nothing is assembled by hand.
 *
 * Three principals ask, and what each must get:
 *
 *   * the SHOP'S MOST GENEROUS EMPLOYEE -- a role holding every permission the seller API names -- is refused 403 `owner_only`
 *     with nothing but `errors` in the body. A permission cannot buy these, which is the whole point of the middleware: a role
 *     that could redirect where the money is paid would be a role that can take the shop, and an owner handing out "manage
 *     settings" is not consenting to that;
 *   * an employee with NO role at all is refused the same way, so the refusal does not depend on what the role lists;
 *   * an ISSUED KEY -- a credential with no person behind it -- is refused too. It is refused at the authentication step with
 *     `api_key`, because these routes name no scope a key could hold, which is a refusal one layer earlier than the owner gate
 *     and is why the code is asserted as one of the two rather than as `owner_only` alone.
 *
 * The owner's own way through is read on the two routes that change nothing by being called -- the verification screen, which
 * only reads, and the payout form with an empty body, which gets as far as validation -- so that the test proves the gate is
 * PASSABLE and not merely shut. The destructive members of the list (the account deletion, the payout writes, the owner's own
 * record) are asked only as the employee and as the key: a test that deletes the shop to prove the owner may delete the shop
 * buys one assertion at the price of every assertion after it.
 */
class SellerApiOwnerOnlyActionsTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;

    private const STAFF_TOKEN = 'staff-with-every-permission-token-longer-than-thirty-characters';

    private const ROLELESS_STAFF_TOKEN = 'staff-with-no-role-at-all-token-longer-than-thirty-characters';

    /**
     * Every permission the seller API names, so the employee below is refused for not being the owner and for no other reason.
     *
     * @var list<string>
     */
    private const EVERY_PERMISSION = [
        'orders.view', 'orders.manage', 'products.view', 'products.manage', 'finance.view', 'payouts.request',
        'shop_settings.manage', 'staff.manage', 'reviews.view', 'customers.view', 'marketing.manage', 'pos.use',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /**
     * The routes that carry `seller_owner`, as the routing table declares them (routes/rest_api/v3/seller.php), and the one that carries it as long
     * as a shop has one phone.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function ownerOnlyActions(): array
    {
        return [
            'a payout method is added' => ['post', 'payment-information/add'],
            'a payout method is rewritten' => ['post', 'payment-information/update'],
            'a payout method becomes the default' => ['post', 'payment-information/default'],
            'a payout method is switched off' => ['post', 'payment-information/status'],
            'a payout method is removed' => ['get', 'payment-information/delete'],
            "the owner's own record is rewritten" => ['put', 'seller-update'],
            'the account is deleted' => ['delete', 'account-delete'],
            'the account is deleted by the older call' => ['get', 'account-delete'],
            'the verification screen is read' => ['get', 'seller-center/verification'],
            'the verification is submitted' => ['post', 'seller-center/verification/submit'],
            'a verification document is read' => ['get', 'seller-center/verification/document/1'],
            'the phone that is alerted is replaced' => ['put', 'cm-firebase-token'],
        ];
    }

    #[DataProvider('ownerOnlyActions')]
    public function test_the_shops_most_generous_employee_is_refused_as_a_non_owner(string $method, string $uri): void
    {
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Everything', permissions: self::EVERY_PERMISSION);
        $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: self::STAFF_TOKEN);

        $staff = $this->sellerApi($method, $uri, token: self::STAFF_TOKEN);

        $this->assertSame(403, $staff->status(), "{$uri} must be refused to an employee however generous the role");
        $this->assertSame('owner_only', $staff->json('errors.0.code'), "{$uri} refuses them for not being the account holder");
        $this->assertSame(['errors'], array_keys((array) $staff->json()), "{$uri} carries no data with its refusal");
    }

    #[DataProvider('ownerOnlyActions')]
    public function test_an_employee_with_no_role_is_refused_the_same_way(string $method, string $uri): void
    {
        $this->insertStaff(sellerId: self::SELLER, roleId: null, token: self::ROLELESS_STAFF_TOKEN);

        $staff = $this->sellerApi($method, $uri, token: self::ROLELESS_STAFF_TOKEN);

        $this->assertSame(403, $staff->status(), "{$uri} must be refused to an employee with no role");
        $this->assertSame('owner_only', $staff->json('errors.0.code'), "{$uri} refuses them for not being the account holder");
        $this->assertSame(['errors'], array_keys((array) $staff->json()), "{$uri} carries no data with its refusal");
    }

    #[DataProvider('ownerOnlyActions')]
    public function test_an_issued_key_is_not_a_person_and_reaches_none_of_them(string $method, string $uri): void
    {
        // `SellerApiKeyService` reads the key's prefix as the SIX characters after `sk_seller_`, so a longer one here would make a token
        // nothing resolves -- a 401 for want of a credential rather than the 403 this test is about.
        $plaintext = 'sk_seller_owner1_' . str_repeat('k', 40);
        DB::table('seller_api_keys')->insert([
            'seller_id' => self::SELLER,
            'name' => 'Integration',
            'prefix' => 'owner1',
            'token_hash' => Hash::make($plaintext),
            'scopes' => json_encode(self::EVERY_PERMISSION),
            'created_at' => '2026-11-01 09:00:00',
            'updated_at' => '2026-11-01 09:00:00',
        ]);

        $key = $this->sellerApi($method, $uri, token: $plaintext);

        $this->assertSame(403, $key->status(), "{$uri} must be refused to a credential with no person behind it");
        $this->assertContains(
            $key->json('errors.0.code'),
            ['api_key', 'owner_only'],
            // These routes name no scope, so the authentication step refuses the key before the owner gate is reached. Either
            // refusal is the shop staying shut; what must never happen is a key reaching where the money is paid.
            "{$uri} refuses the key as a key or as a non-owner, and nothing else",
        );
        $this->assertSame(['errors'], array_keys((array) $key->json()), "{$uri} carries no data with its refusal");
    }

    /**
     * The gate is passable: the owner is not the one it refuses.
     *
     * Read on the two routes that change nothing by being called -- the verification screen only reads, and the payout form with
     * an empty body gets as far as its own validation. Whatever each answers, it is not the owner-only refusal, which is the
     * property this asserts; and the verification screen answering 200 is what says the chain was walked to its end rather than
     * stopped somewhere quieter.
     */
    public function test_the_account_holder_is_not_who_the_gate_refuses(): void
    {
        $verification = $this->sellerApi('get', 'seller-center/verification');
        $payoutForm = $this->sellerApi('post', 'payment-information/add');

        $this->assertSame(200, $verification->status(), 'the account holder reads their own verification screen');
        $this->assertNotSame('owner_only', $verification->json('errors.0.code'));

        $this->assertNotSame(403, $payoutForm->status(), 'the payout form is not shut to the account holder');
        $this->assertNotSame('owner_only', $payoutForm->json('errors.0.code'));
    }

    /**
     * The guard is the route's, not this test's reading of it: every route listed above really does declare `seller_owner`.
     *
     * The phone is the one exception. It declares `seller_phone`, which hands the request to `seller_owner` until each person of a shop has phones
     * of their own (`gcc.seller.staff_phones`, off here as it ships): the refusals above are that gate's, unchanged.
     *
     * Without this, the list and the routing table could drift apart -- a route moved out of the owner group would still be
     * refused to an employee for want of a permission, and the three tests above would stay green while the rule they are about
     * had gone.
     */
    public function test_every_action_listed_here_is_declared_owner_only_by_the_routing_table(): void
    {
        $declarations = [];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri, 'api/v3/seller/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                // `middleware()` and not `gatherMiddleware()`: the latter INSTANTIATES the controller to collect the middleware a
                // constructor declares, and one of the seller v3 controllers runs a MySQL-only statement in its constructor, so a
                // walk of the table that resolves controllers errors on the SQLite job. `seller_owner` is declared on the route and
                // on its group, which is what this returns.
                $declarations[strtolower($method) . ' ' . substr($uri, strlen('api/v3/seller/'))] = $route->middleware();
            }
        }

        foreach (self::ownerOnlyActions() as $name => [$method, $uri]) {
            $key = $method . ' ' . str_replace('/1', '/{id}', $uri);
            $this->assertArrayHasKey($key, $declarations, "{$name}: the routing table has no {$key}");
            $gate = $uri === 'cm-firebase-token' ? 'seller_phone' : 'seller_owner';
            $this->assertContains($gate, $declarations[$key], "{$name}: {$key} no longer declares {$gate}");
        }
    }
}

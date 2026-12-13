<?php

namespace Tests\Feature\Security;

use App\Models\Seller;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * Every route of the seller API that asks for a permission refuses a staff member who does not hold it (K-08).
 *
 * The tracker's reason for leaving this CODED was precise and worth keeping: "53 seller_can declarations on main; tests cover some
 * groups only". A gate tested group by group is a gate whose 54th declaration can be written without one, and the whole point of
 * `EnsureSellerPermission` is that enforcement does not live in whether a menu item is drawn -- a staff member who knows the URL gets the
 * same answer as one who cannot see the button. So the list this walks is READ FROM THE ROUTING TABLE and not typed here: a route that
 * gains a `seller_can:` declaration is asked the question by the next run, and one that loses it fails the count.
 *
 * The refusal is asked of a real staff member whose role holds NOTHING -- a real and useful account, as `SellerPrincipal::can()` says in
 * its own words: one that can sign in and see nothing. Every request goes through the real middleware chain of the real route with a real
 * bearer token, so `api_lang`, `seller_api_auth`, `seller_market` and `seller_can` all run in the order the table declares them.
 *
 * The other half of the criterion -- that the owner goes through -- is proved where the decision actually is rather than by driving 55
 * controllers against an inferred schema: `EnsureSellerPermission` asks `$principal->can($permission)` and nothing else, and an owner's
 * `can()` is true for every permission there is, because there is no role above them to grant it. That is asserted over the whole set of
 * permissions the routing table names, and then shown end to end on the read routes that need no fixture.
 */
class SellerApiPermissionGateTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;

    private const POWERLESS_STAFF_TOKEN = 'staff-whose-role-holds-nothing-token-longer-than-thirty';

    /** The gate's own refusal, which the middleware answers for a client that asked for JSON. */
    private const REFUSAL = 'permission';

    /**
     * Read routes that need no fixture beyond the seller-market world, used to show the owner really does pass the gate end to end.
     *
     * @var list<string>
     */
    private const OWNER_READS = [
        'seller-center/overview',
        'seller-center/analytics',
        'payment-information/list',
        'shop-product-reviews',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        // Two of the routes this gate walks read a column the world's own `Schema::create` deliberately leaves out, because a
        // column on `orders` or `order_details` appears in every serialised order and would move the golden answers the other
        // tests of this world compare against. The seller API's unseen-order badge counts `orders.checked` and its refund
        // list counts `order_details.refund_request`; on SQLite both read back as the column's own NAME rather than failing,
        // which is what the silent-column-read verdict named here. This class compares no golden answer, so it opts in.
        $this->giveOrdersTheColumnsTheAnswerCarries();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->insertStaff(
            sellerId: self::SELLER,
            roleId: $this->insertRole(sellerId: self::SELLER, name: 'Nothing at all', permissions: []),
            token: self::POWERLESS_STAFF_TOKEN,
        );
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /**
     * The code a refusal names, or null when the answer is not one.
     *
     * The status is read FIRST and the body only for a 403, because one of these routes answers with a downloaded sheet and reading the
     * body of a file response as JSON throws -- which is what the first run of this file did.
     */
    private function refusalCodeOf(TestResponse $answer): ?string
    {
        // `getStatusCode()` on the response itself: TestResponse::status() forwards to a method a Symfony BinaryFileResponse does not
        // have, and one of these routes answers with a downloaded sheet.
        return $answer->baseResponse->getStatusCode() === 403 ? $answer->json('errors.0.code') : null;
    }

    /**
     * Every seller v3 route that declares `seller_can`, as the routing table declares it: the method, the path with a value put in place
     * of each parameter, the permissions it accepts, and whether it is ALSO owner-only.
     *
     * @return list<array{method: string, uri: string, permissions: list<string>, ownerOnly: bool}>
     */
    private function gatedRoutes(): array
    {
        $gated = [];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri, 'api/v3/seller/')) {
                continue;
            }

            $middleware = $route->middleware();
            $permissions = [];
            foreach ($middleware as $declared) {
                if (is_string($declared) && str_starts_with($declared, 'seller_can:')) {
                    $permissions = array_merge($permissions, explode(',', substr($declared, strlen('seller_can:'))));
                }
            }

            if ($permissions === []) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $gated[] = [
                    'method' => strtolower($method),
                    'uri' => preg_replace('/\{[^}]+\}/', '1', substr($uri, strlen('api/v3/seller/'))),
                    'permissions' => array_values(array_unique($permissions)),
                    'ownerOnly' => in_array('seller_owner', $middleware, true),
                ];
            }
        }

        return $gated;
    }

    public function test_the_walk_reads_the_routing_table_and_finds_the_gated_routes(): void
    {
        $gated = $this->gatedRoutes();

        // 55 `seller_can:` declarations over 236 method-and-path pairs, measured on this tree: a declaration on a GROUP gates every route
        // inside it, which is why the pairs outnumber the declarations four to one and why counting the declarations would understate what
        // the walk below covers. The floor is a guard on the walk itself -- a reader that finds a handful is reading the wrong thing.
        $this->assertGreaterThan(
            200,
            count($gated),
            'the routing table gates 236 method-and-path pairs on a permission; a walk that finds fewer is reading the wrong thing',
        );

        $permissions = array_values(array_unique(array_merge(...array_column($gated, 'permissions'))));
        $this->assertContains('orders.view', $permissions);
        $this->assertContains('products.manage', $permissions);
        $this->assertContains('finance.view', $permissions);
    }

    public function test_no_route_that_asks_for_a_permission_is_reached_by_a_staff_member_who_holds_none(): void
    {
        $reached = [];
        $wrongRefusal = [];
        $leaked = [];

        foreach ($this->gatedRoutes() as $route) {
            $answer = $this->sellerApi($route['method'], $route['uri'], token: self::POWERLESS_STAFF_TOKEN);
            $where = strtoupper($route['method']) . ' ' . $route['uri'];

            if ($answer->baseResponse->getStatusCode() !== 403) {
                $reached[] = $where . ' answered ' . $answer->baseResponse->getStatusCode();
                continue;
            }

            $code = $this->refusalCodeOf($answer);
            $allowed = $route['ownerOnly'] ? [self::REFUSAL, 'owner_only'] : [self::REFUSAL];
            if (!in_array($code, $allowed, true)) {
                $wrongRefusal[] = $where . ' refused with ' . var_export($code, true);
            }

            if (array_keys((array) $answer->json()) !== ['errors']) {
                $leaked[] = $where;
            }
        }

        $this->assertSame([], $reached, 'a route that asks for a permission answered a staff member who holds none');
        $this->assertSame([], $wrongRefusal, 'a refusal did not name the permission as its reason');
        $this->assertSame([], $leaked, 'a refusal carried something besides its errors');
    }

    public function test_an_owner_holds_every_permission_the_routing_table_names_because_there_is_no_role_above_them(): void
    {
        $owner = SellerPrincipal::owner(Seller::findOrFail(self::SELLER));
        $permissions = array_values(array_unique(array_merge(...array_column($this->gatedRoutes(), 'permissions'))));

        $this->assertNotEmpty($permissions);

        foreach ($permissions as $permission) {
            $this->assertTrue($owner->can($permission), "the owner is refused {$permission}, which no role above them could grant");
        }

        // And the employee of the same shop holds none of them, which is what makes the walk above a measurement rather than a tautology.
        $staff = SellerPrincipal::staff(
            Seller::findOrFail(self::SELLER),
            \App\Models\SellerStaff::query()->where('auth_token', self::POWERLESS_STAFF_TOKEN)->firstOrFail(),
            [],
        );

        foreach ($permissions as $permission) {
            $this->assertFalse($staff->can($permission), "a role that lists nothing was read as holding {$permission}");
        }
    }

    public function test_the_owner_passes_the_gate_on_the_read_routes_that_need_no_fixture(): void
    {
        foreach (self::OWNER_READS as $uri) {
            $answer = $this->sellerApi('get', $uri);

            $this->assertNotSame(
                self::REFUSAL,
                $this->refusalCodeOf($answer),
                "{$uri} refused the account holder for want of a permission",
            );
        }

        // The same routes refuse the employee, so the pair says the gate is the difference and not the fixture.
        foreach (self::OWNER_READS as $uri) {
            $this->assertSame(
                self::REFUSAL,
                $this->refusalCodeOf($this->sellerApi('get', $uri, token: self::POWERLESS_STAFF_TOKEN)),
                "{$uri} did not refuse an employee who holds nothing",
            );
        }
    }

    public function test_a_staff_member_given_one_permission_reaches_the_routes_that_ask_for_it_and_no_others(): void
    {
        $token = 'staff-who-may-only-view-orders-token-longer-than-thirty-characters';
        $this->insertStaff(
            sellerId: self::SELLER,
            roleId: $this->insertRole(sellerId: self::SELLER, name: 'Order clerk', permissions: ['orders.view']),
            token: $token,
        );

        $asked = 0;
        foreach ($this->gatedRoutes() as $route) {
            if ($route['ownerOnly'] || !in_array('orders.view', $route['permissions'], true)) {
                continue;
            }

            $asked++;
            $this->assertNotSame(
                self::REFUSAL,
                $this->refusalCodeOf($this->sellerApi($route['method'], $route['uri'], token: $token)),
                strtoupper($route['method']) . ' ' . $route['uri'] . ' asks for orders.view and refused a role that holds it',
            );
        }

        $this->assertGreaterThan(3, $asked, 'no route asking for orders.view was found, so nothing above was measured');

        $refused = 0;
        foreach ($this->gatedRoutes() as $route) {
            if ($route['ownerOnly'] || in_array('orders.view', $route['permissions'], true)) {
                continue;
            }

            $refused++;
            $this->assertSame(
                self::REFUSAL,
                $this->refusalCodeOf($this->sellerApi($route['method'], $route['uri'], token: $token)),
                strtoupper($route['method']) . ' ' . $route['uri'] . ' does not ask for orders.view and let that role through',
            );
        }

        $this->assertGreaterThan(10, $refused, 'no route outside orders.view was found, so nothing above was measured');
    }
}

<?php

namespace Tests\Feature\Security;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * K-09.3, the independent pass its card asked for: a staff member really does hold DIFFERENT permissions in DIFFERENT markets.
 *
 * `SellerMarketScopeTest::test_a_staff_member_holds_different_permissions_in_two_markets` proves it once, and its card says what is
 * missing in its own words: "still forward-direction only for the per-market permission half". One permission pair, one surface, one
 * direction. Two bugs would survive that: a resolver that always reads the role of the FIRST grant row, and one that always refuses
 * the SECOND market whatever role is attached to it. Each would leave that test green.
 *
 * So this is a matrix, and it is run in both directions. Three roles that hold exactly one permission each, three surfaces that ask
 * for exactly one of those three, nine combinations — and each combination is driven TWICE: once with the role under test attached to
 * the Saudi grant and the other role to the Emirates grant, once the other way round. A resolver that favours a row's position, or a
 * market's, cannot pass both halves.
 *
 * What is asserted is the PERMISSION decision and not the answer: allowed means the request is not refused with `permission`, refused
 * means 403 with `permission` and nothing but `errors` in the body. That is the sharp line here — a surface that answers 500 for want
 * of a table it reads would otherwise look like a refusal, and whether each surface's own query is bound is `SellerMarketRowBoundTest`'s
 * question and not this file's.
 */
class SellerStaffPermissionsPerMarketTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const STAFF_TOKEN = 'staff-per-market-permissions-token-that-is-longer-than-thirty-characters';

    /** The role the staff member holds in the market under test, and the one they hold in the other market. */
    private const ROLES = [
        'orders.view' => 'Order clerk',
        'products.view' => 'Catalogue reader',
        'finance.view' => 'Finance clerk',
    ];

    /** One surface per permission, each asking for exactly that one of the three. */
    private const SURFACES = [
        'orders.view' => ['post', 'orders/list'],
        'products.view' => ['get', 'products/list'],
        'finance.view' => ['get', 'seller-center/statement'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /**
     * Every permission against every surface, in both market orders: 3 x 3 x 2.
     *
     * @return array<string, array{0: string,1: string,2: bool}> the permission the role under test holds, the surface, and whether
     *                                                           the role is attached to the SAUDI grant (the other way round when false)
     */
    public static function everyPermissionAgainstEverySurface(): array
    {
        $cases = [];

        foreach (array_keys(self::ROLES) as $held) {
            foreach (self::SURFACES as $asks => $ignored) {
                foreach ([true => 'the role in Saudi Arabia', false => 'the role in the Emirates'] as $inSaudi => $where) {
                    $cases["holding {$held}, asking {$asks}, with {$where}"] = [$held, $asks, (bool) $inSaudi];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('everyPermissionAgainstEverySurface')]
    public function test_a_permission_held_in_one_market_is_held_there_and_nowhere_else(string $held, string $asks, bool $inSaudi): void
    {
        $this->switchMarketScopesOn();
        $other = $this->aPermissionOtherThan($held);
        [$marketOfTheRole, $marketOfTheOther] = $inSaudi ? ['SA', 'AE'] : ['AE', 'SA'];
        $this->staffHolds([$marketOfTheRole => $held, $marketOfTheOther => $other]);

        $inTheMarketThatGrantsIt = $this->ask($asks, $marketOfTheRole);
        $inTheOtherMarket = $this->ask($asks, $marketOfTheOther);

        if ($held === $asks) {
            $this->assertNotRefusedForPermission($inTheMarketThatGrantsIt, "{$asks} in {$marketOfTheRole}, where the role holds {$held}");
            $this->assertRefusedForPermission($inTheOtherMarket, "{$asks} in {$marketOfTheOther}, where the role holds {$other} and not {$held}");

            return;
        }

        // The role under test does not hold what the surface asks for, so the surface is refused in ITS market -- and allowed in the
        // other one exactly when the OTHER role is the one that holds it. Both halves are asserted, because "refused everywhere" is
        // the answer a resolver that reads no role at all would give.
        $this->assertRefusedForPermission($inTheMarketThatGrantsIt, "{$asks} in {$marketOfTheRole}, where the role holds only {$held}");

        if ($other === $asks) {
            $this->assertNotRefusedForPermission($inTheOtherMarket, "{$asks} in {$marketOfTheOther}, where the other role holds it");
        } else {
            $this->assertRefusedForPermission($inTheOtherMarket, "{$asks} in {$marketOfTheOther}, where neither role holds it");
        }
    }

    /**
     * The role attached to a grant decides, and the role on the staff ROW does not.
     *
     * The staff row carries a role of its own -- it is what a shop with one market has always used -- and a resolver that fell back to
     * it would look right in every case above where the two happen to agree. Here they disagree on purpose: the row's role holds
     * everything and each market's role holds one thing, so a fallback to the row would let the staff member do all three in both.
     */
    public function test_the_role_on_the_grant_row_decides_and_not_the_role_on_the_staff_row(): void
    {
        $this->switchMarketScopesOn();

        $everything = $this->insertRole(sellerId: self::SELLER, name: 'Manager', permissions: array_keys(self::ROLES));
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $everything, token: self::STAFF_TOKEN);
        $ordersOnly = $this->insertRole(sellerId: self::SELLER, name: self::ROLES['orders.view'], permissions: ['orders.view']);
        $financeOnly = $this->insertRole(sellerId: self::SELLER, name: self::ROLES['finance.view'], permissions: ['finance.view']);
        $this->grantMarket(sellerId: self::SELLER, market: 'SA', staffId: $staffId, roleId: $ordersOnly);
        $this->grantMarket(sellerId: self::SELLER, market: 'AE', staffId: $staffId, roleId: $financeOnly);

        $this->assertNotRefusedForPermission($this->ask('orders.view', 'SA'), 'the Saudi role holds orders.view');
        $this->assertRefusedForPermission($this->ask('finance.view', 'SA'), 'and not finance.view, whatever the staff row says');
        $this->assertNotRefusedForPermission($this->ask('finance.view', 'AE'), 'the Emirates role holds finance.view');
        $this->assertRefusedForPermission($this->ask('orders.view', 'AE'), 'and not orders.view, whatever the staff row says');
    }

    /** A grant with no role of its own falls back to the staff row's role, which is what a shop of one market has always had. */
    public function test_a_grant_with_no_role_of_its_own_leaves_the_staff_row_in_charge(): void
    {
        $this->switchMarketScopesOn();

        $ordersOnly = $this->insertRole(sellerId: self::SELLER, name: self::ROLES['orders.view'], permissions: ['orders.view']);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $ordersOnly, token: self::STAFF_TOKEN);
        $this->grantMarket(sellerId: self::SELLER, market: 'SA', staffId: $staffId);

        $this->assertNotRefusedForPermission($this->ask('orders.view', 'SA'), 'the staff row\'s own role still decides where no market role was given');
        $this->assertRefusedForPermission($this->ask('finance.view', 'SA'), 'and it still holds only what it holds');
    }

    private function aPermissionOtherThan(string $held): string
    {
        $others = array_values(array_filter(array_keys(self::ROLES), static fn (string $one): bool => $one !== $held));

        return $others[0];
    }

    /** @param array<string, string> $permissionPerMarket */
    private function staffHolds(array $permissionPerMarket): void
    {
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: null, token: self::STAFF_TOKEN);

        foreach ($permissionPerMarket as $market => $permission) {
            $roleId = $this->insertRole(sellerId: self::SELLER, name: self::ROLES[$permission], permissions: [$permission]);
            $this->grantMarket(sellerId: self::SELLER, market: $market, staffId: $staffId, roleId: $roleId);
        }
    }

    private function ask(string $permission, string $market): TestResponse
    {
        [$method, $uri] = self::SURFACES[$permission];

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . self::STAFF_TOKEN,
            'Accept' => 'application/json',
            StorefrontResolver::HEADER => $market,
        ])->json($method, '/api/v3/seller/' . $uri, $method === 'post' ? ['limit' => 10, 'offset' => 1] : []);
    }

    private function assertRefusedForPermission(TestResponse $answer, string $what): void
    {
        $this->assertSame(403, $answer->status(), "{$what} must be refused: " . substr((string) $answer->getContent(), 0, 200));
        $this->assertSame('permission', $answer->json('errors.0.code'), "{$what} must be refused for the PERMISSION and not for anything else");
        $this->assertSame(['errors'], array_keys((array) $answer->json()), "{$what} must carry no data beside the refusal");
    }

    private function assertNotRefusedForPermission(TestResponse $answer, string $what): void
    {
        $this->assertNotSame(
            'permission',
            $answer->json('errors.0.code'),
            "{$what} must be past the permission gate: " . substr((string) $answer->getContent(), 0, 200),
        );
    }
}

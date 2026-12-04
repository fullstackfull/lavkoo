<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * How to turn the seller market scopes OFF AGAIN once a shop has been granted one market and not another (M1-18).
 *
 * `gcc.seller.market_scopes` off means "read no grant at all", which is the right answer for the platform of today -- one market, every
 * seller in it -- and the WRONG answer after the switch has been used: every row that was written stops being read, so the shop held to
 * Dubai reads Riyadh's products, orders, stock and money again. The first test below is that measurement, and it is why M1-18's criterion
 * could not be called met on this one switch while it was met on the other four: turning this off was never a way of stopping the feature,
 * it was a way of handing every shop every market.
 *
 * `gcc.seller.off_is_one_market` is the answer, in the shape `gcc.staff.off_is_one_market` and `gcc.catalog.off_is_one_market` already
 * have ({@see \Tests\Feature\StaffScope\StaffScopeKillSwitchTest}, {@see \Tests\Feature\Catalog\CodeScopeKillSwitchTest}). It ships OFF,
 * and the first section is that with it off nothing changed -- including the SHAPE of the answer a caller reads, where `null` is "this
 * request is not narrowed" and `[]` is "this request may see nothing", and a dormant switch must keep answering the first.
 *
 * With it on, off means ONE MARKET: a seller principal works in `storefronts.default_country` and in no other, and one whose rows never
 * named that market works in NONE, because this branch may only narrow and a switch being turned off is not a grant. Nothing is deleted
 * and no row is rewritten, so turning the feature back on restores exactly what was granted.
 *
 * The refusals are produced by the real middleware chain of the real route, reached with a real bearer token, for the reason
 * SellerMarketScopeTest gives: a test that assembles the conditions proves its own assembly and not the server.
 */
class SellerMarketScopeKillSwitchTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    /** The market the platform is left with: `gcc.storefronts.default_country`. */
    private const MARKET_LEFT_BEHIND = 'SA';

    /** The market that was added after the switch was turned on, and whose rows must not come back into view. */
    private const MARKET_ADDED = 'AE';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->insertSellerProduct(id: 921, sellerId: self::SELLER, market: self::MARKET_LEFT_BEHIND, stock: 5, unitPrice: 10);
        $this->insertSellerProduct(id: 922, sellerId: self::SELLER, market: self::MARKET_ADDED, stock: 2, unitPrice: 10);
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    private function offMeansOneMarket(): void
    {
        config([SellerMarketScope::SWITCH => false, SellerMarketScope::OFF_IS_ONE_MARKET => true]);
        $this->switchStorefrontsOn();
    }

    /** What the seller API counts as the shop's own stock: the products of the markets the request reaches. */
    private function productsTheApiCounts(): int
    {
        return (int) $this->sellerApi('get', 'seller-center/inventory/overview')->assertStatus(200)->json()['products'];
    }

    /** @return array{0: string, 1: list<string>|null} the scope and the markets the token's own `me` answer carries */
    private function whatTheTokenIsToldItHolds(): array
    {
        $me = $this->sellerApi('get', 'seller-center/security/me')->assertStatus(200)->json();

        return [$me['market_scope'], $me['allowed_markets']];
    }

    // ---- as it ships: off is today's seller API, down to the shape of the answer ---------------------------------------------------

    public function test_the_kill_switch_ships_off(): void
    {
        $this->assertFalse(
            (bool) config(SellerMarketScope::OFF_IS_ONE_MARKET),
            'every GCC capability ships off; this one changes what a seller reaches, so it ships off twice over',
        );
    }

    public function test_turning_the_scopes_off_hands_a_restricted_shop_every_market_so_it_is_not_a_kill_switch(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_ADDED);
        config([SellerMarketScope::SWITCH => false]);

        $this->assertSame(2, $this->productsTheApiCounts(), 'this is the defect the kill switch exists for, recorded rather than assumed');
        $this->assertSame(['unrestricted', null], $this->whatTheTokenIsToldItHolds());
    }

    public function test_with_the_kill_switch_off_a_shop_with_no_grant_is_still_not_narrowed_and_the_answer_is_still_null(): void
    {
        config([SellerMarketScope::SWITCH => false, SellerMarketScope::OFF_IS_ONE_MARKET => false]);

        $this->assertSame(2, $this->productsTheApiCounts());
        $this->assertSame(
            ['unrestricted', null],
            $this->whatTheTokenIsToldItHolds(),
            'null is "not narrowed" and [] is "may see nothing"; a dormant switch must keep answering the first',
        );
    }

    public function test_with_the_kill_switch_off_the_grant_table_is_not_even_looked_at(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_ADDED);
        config([SellerMarketScope::SWITCH => false, SellerMarketScope::OFF_IS_ONE_MARKET => false]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->productsTheApiCounts();
        $statements = DB::getRawQueryLog();
        DB::disableQueryLog();

        $read = array_filter(
            array_column($statements, 'raw_query'),
            static fn (string $sql): bool => str_contains($sql, SellerMarketScope::TABLE),
        );

        $this->assertSame([], array_values($read), 'a platform running as it ships pays for none of this');
    }

    // ---- with it on: off means one market, and only ever narrows ---------------------------------------------------------------------

    public function test_off_means_one_market_so_the_added_market_s_products_stay_out_of_the_seller_api(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_LEFT_BEHIND);
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_ADDED);
        $this->offMeansOneMarket();

        $this->assertSame(1, $this->productsTheApiCounts(), 'the market that was added cannot be read by the market that remains');
        $this->assertSame([self::MARKET_LEFT_BEHIND], $this->whatTheTokenIsToldItHolds()[1]);
    }

    public function test_a_shop_granted_only_the_added_market_reaches_none_because_a_switch_being_turned_off_is_not_a_grant(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_ADDED);
        $this->offMeansOneMarket();

        $this->assertSame(0, $this->productsTheApiCounts(), 'it was never granted the market that remains, so it holds nothing');
        $this->assertSame(['limited', []], $this->whatTheTokenIsToldItHolds(), '[] is a grant of nothing and is never read as no limit');
    }

    public function test_a_shop_with_no_grant_row_is_held_to_the_one_market_like_every_seller_of_a_one_market_platform(): void
    {
        $this->offMeansOneMarket();

        $this->assertSame(1, $this->productsTheApiCounts());
        $this->assertSame([self::MARKET_LEFT_BEHIND], $this->whatTheTokenIsToldItHolds()[1]);
    }

    public function test_a_staff_member_of_the_shop_is_held_to_the_one_market_too(): void
    {
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Stock clerk', permissions: ['products.view', 'orders.view']);
        $token = 'staff-kill-switch-token-that-is-longer-than-thirty-characters';
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: $token);
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_ADDED, staffId: $staffId, roleId: $role);
        $this->offMeansOneMarket();

        $overview = $this->sellerApi('get', 'seller-center/inventory/overview', token: $token)->assertStatus(200)->json();

        $this->assertSame(0, (int) $overview['products'], 'a staff member granted the added market alone reaches nothing either');
    }

    public function test_it_is_inert_before_the_grant_table_exists(): void
    {
        $this->dropTheMarketGrantTable();
        $this->offMeansOneMarket();

        $this->assertSame(2, $this->productsTheApiCounts(), 'a platform that never ran the K-09 migration is untouched by this switch');
        $this->assertSame(['unrestricted', null], $this->whatTheTokenIsToldItHolds());

        $this->createTheMarketGrantTable();
    }

    public function test_turning_the_scopes_on_again_restores_exactly_what_was_granted(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: self::MARKET_ADDED);
        $rowsBefore = DB::table(SellerMarketScope::TABLE)->orderBy('id')->get()->toArray();

        $this->offMeansOneMarket();
        $this->assertSame(0, $this->productsTheApiCounts());

        $this->switchMarketScopesOn();

        $this->assertSame(1, $this->productsTheApiCounts(), 'the grant it always had is what it reaches again');
        $this->assertSame([self::MARKET_ADDED], $this->whatTheTokenIsToldItHolds()[1]);
        $this->assertEquals($rowsBefore, DB::table(SellerMarketScope::TABLE)->orderBy('id')->get()->toArray(), 'no row was deleted or rewritten');
    }
}

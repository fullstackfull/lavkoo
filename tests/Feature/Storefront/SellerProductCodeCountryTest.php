<?php

namespace Tests\Feature\Storefront;

use App\Models\Seller;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Validator;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * A seller's new SKU is held against the catalogue of the market the row is written INTO (GCC-14b, K-04).
 *
 * The two halves of this feature were asking different questions. The v3 seller API and the vendor panel both write
 * `SellerMarketScope::newProductAttributes()` -- the market the shop was granted -- while the check the code goes through,
 * `ProductCodeScope::countryOfNewProduct(addedBy: 'seller')`, answered the table default for every seller. So a shop granted
 * Dubai alone had its code held against the SAUDI catalogue and then written into Dubai: a code an existing Dubai product
 * already held passed, which is the one thing the country-scoped codes switch promises cannot happen, and a code only a Saudi
 * product held was refused for nothing.
 *
 * Measured at the scope with the panel's guard signed in, as VendorPanelProductMarketTest measures the insert, and then through
 * the validator the controllers build -- because the rule is what a seller actually meets, and nothing but a test keeps the rule
 * and the insert reading the same column.
 *
 * The LEGACY seller API (v2) is deliberately left out, and a test says why: it resolves its shop from `sellers.auth_token`, so no
 * principal and no panel guard exist for a grant to be read from, and its own insert names no market either -- check and write
 * still agree there, on the table default. Teaching that one write to stamp a market would be the half-state
 * Tests\Feature\Security\TheLegacySellerApiIsOutsideTheMarketGateTest pins against: every READ of that surface answers every
 * market to the same token, so a product stamped AE is one the same token then reads, prices and edits through the ungated reads
 * anyway. That surface is closed as a surface or not at all.
 */
class SellerProductCodeCountryTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    /** Held by a product of the market the seller was granted. */
    private const CODE_IN_THE_GRANTED_MARKET = 'CODE601';

    /** Held by a product of the table's own default market, and of no other. */
    private const CODE_IN_THE_DEFAULT_MARKET = 'CODE602';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->insertSellerProduct(id: 601, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10.0);
        $this->insertSellerProduct(id: 602, sellerId: self::SELLER, market: ProductCodeScope::TABLE_DEFAULT_COUNTRY, stock: 5, unitPrice: 10.0);
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_check_asks_the_market_the_sellers_product_will_be_written_into(): void
    {
        $this->sellerWorksIn('AE');

        $this->assertSame('AE', $this->countryTheCodeIsHeldAgainst());
        $this->assertSame('AE', app(SellerMarketScope::class)->newProductAttributes()[StorefrontCatalog::COLUMN] ?? null, 'and it is the market the insert writes');
    }

    public function test_a_code_the_granted_markets_catalogue_already_holds_is_refused(): void
    {
        $this->sellerWorksIn('AE');
        $this->scopeCodesByCountry();

        $this->assertTrue($this->codeIsRefused(self::CODE_IN_THE_GRANTED_MARKET), 'two products of Dubai cannot share a code');
    }

    public function test_a_code_only_the_default_market_holds_is_free_for_the_sellers_market(): void
    {
        $this->sellerWorksIn('AE');
        $this->scopeCodesByCountry();

        $this->assertFalse($this->codeIsRefused(self::CODE_IN_THE_DEFAULT_MARKET), 'a Saudi product\'s code is not Dubai\'s');
    }

    public function test_with_the_codes_switch_off_a_code_is_one_product_everywhere_as_before(): void
    {
        $this->sellerWorksIn('AE');

        $this->assertTrue($this->codeIsRefused(self::CODE_IN_THE_GRANTED_MARKET));
        $this->assertTrue($this->codeIsRefused(self::CODE_IN_THE_DEFAULT_MARKET), 'the switch off holds a code against the whole catalogue');
    }

    public function test_a_seller_with_no_grant_is_held_against_the_table_default_as_before(): void
    {
        $this->switchMarketScopesOn();
        $this->actingAsTheShopInThePanel();
        $this->scopeCodesByCountry();

        $this->assertSame(ProductCodeScope::TABLE_DEFAULT_COUNTRY, $this->countryTheCodeIsHeldAgainst());
        $this->assertTrue($this->codeIsRefused(self::CODE_IN_THE_DEFAULT_MARKET));
        $this->assertFalse($this->codeIsRefused(self::CODE_IN_THE_GRANTED_MARKET), 'nothing narrows the request, so the default market is the question');
    }

    public function test_the_market_grants_being_off_is_the_answer_it_always_was(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->actingAsTheShopInThePanel();
        $this->scopeCodesByCountry();

        $this->assertSame(ProductCodeScope::TABLE_DEFAULT_COUNTRY, $this->countryTheCodeIsHeldAgainst(), 'the grant is not read while the switch is off');
    }

    public function test_a_seller_still_cannot_name_the_market_their_code_is_checked_in(): void
    {
        $this->sellerWorksIn('AE');

        $this->assertSame('AE', app(ProductCodeScope::class)->countryOfNewProduct(addedBy: 'seller', requestedCountry: 'KW'), 'the grant decides, never the request');
    }

    private function sellerWorksIn(string $market): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: $market);
        $this->actingAsTheShopInThePanel();
    }

    /** Signed in on the panel's own guard, which is what the panel gives both the rule and the insert. */
    private function actingAsTheShopInThePanel(): void
    {
        $this->actingAs(Seller::findOrFail(self::SELLER), 'seller');
    }

    private function scopeCodesByCountry(): void
    {
        config([ProductCodeScope::FLAG => true]);
        StorefrontCatalog::flush();
    }

    private function countryTheCodeIsHeldAgainst(): string
    {
        return app(ProductCodeScope::class)->countryOfNewProduct(addedBy: 'seller');
    }

    /** The rule the seller controllers put on `code`, asked of the country they ask it for. */
    private function codeIsRefused(string $code): bool
    {
        $scope = app(ProductCodeScope::class);

        return Validator::make(
            ['code' => $code],
            ['code' => [$scope->uniqueRuleForCode(country: $scope->countryOfNewProduct(addedBy: 'seller'))]],
        )->fails();
    }
}

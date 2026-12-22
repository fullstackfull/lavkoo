<?php

namespace Tests\Feature\Marketplace;

use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerPricingPolicy;
use App\Services\Marketplace\Bulk\BulkPriceOperation;
use App\Services\Marketplace\PricingPolicyService;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\SellerAutomation\Actions\SetDiscountAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * The prices the platform works out for a seller — many changed at once, the floor under them, a rule that marks slow stock down — keep the decimals of the
 * money the product is sold in (d:146).
 *
 * Each was cut to two. A dinar price of 12.345 less 10% came back as 11.11 where it is 11.111, a discount of 0.125 typed beside a price was saved as 0.13,
 * and a price eight fils under its floor went through, because both were 12.24. A riyal price has two decimals, and nothing of it moves.
 */
class APriceWorkedOutInDinarsKeepsItsFilsTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use GrantsSellerMarkets;

    private const IN_KUWAIT = 901;

    private const IN_SAUDI_ARABIA = 902;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheDigitalCatalogueTables();
        $this->giveProductsTheirStockColumns();
        $this->switchStorefrontsOn();
        config(['gcc.storefronts.currency.enabled' => true]);
        DB::table('currencies')->insert(['code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]);
        $this->insertSellerProduct(id: self::IN_KUWAIT, sellerId: self::SELLER, market: 'KW', stock: 5, unitPrice: 12.345);
        $this->insertSellerProduct(id: self::IN_SAUDI_ARABIA, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 100.55);

        // No migration of this repository makes the table: these are the columns its model writes.
        Schema::dropIfExists('seller_pricing_policies');
        Schema::create('seller_pricing_policies', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('updated_by_staff_id')->nullable();
            $table->decimal('min_margin_percent', 8, 2)->nullable();
            $table->decimal('min_price', 24, 4)->nullable();
            $table->boolean('enforce')->default(false);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('seller_pricing_policies');
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_a_price_lowered_by_a_percentage_is_a_price_of_its_own_currency(): void
    {
        $this->assertSame([11.111, 0.125], $this->lowerByTenPercent(self::IN_KUWAIT, discount: 0.125));
        $this->assertSame([90.5, 0.13], $this->lowerByTenPercent(self::IN_SAUDI_ARABIA, discount: 0.125));
    }

    /** With a market's own currency switched off its products are priced in the store's, as they were. */
    public function test_a_market_that_does_not_trade_in_its_own_money_keeps_two_decimals(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->assertSame([11.11, 0.13], $this->lowerByTenPercent(self::IN_KUWAIT, discount: 0.125));
    }

    public function test_a_dinar_price_is_held_to_its_floor_by_the_fils(): void
    {
        $this->setAFloorOf(marginPercent: 10);
        DB::table('products')->where('id', self::IN_KUWAIT)->update(['purchase_price' => 11.131]);
        $product = Product::findOrFail(self::IN_KUWAIT);

        $this->assertSame(['ok' => true], app(PricingPolicyService::class)->check(product: $product, unitPrice: 12.369, discount: 0.125, discountType: 'flat'));
        $this->assertSame(
            ['ok' => false, 'reason' => 'pricing_reason_below_your_floor', 'floor' => 12.244, 'price' => 12.236],
            app(PricingPolicyService::class)->check(product: $product, unitPrice: 12.361, discount: 0.125, discountType: 'flat'),
        );
    }

    public function test_the_floor_under_a_riyal_price_is_to_the_cent_as_it_was(): void
    {
        $this->setAFloorOf(marginPercent: 10);
        DB::table('products')->where('id', self::IN_SAUDI_ARABIA)->update(['purchase_price' => 90.55]);

        $this->assertSame(
            ['ok' => false, 'reason' => 'pricing_reason_below_your_floor', 'floor' => 99.61, 'price' => 95.52],
            app(PricingPolicyService::class)->check(product: Product::findOrFail(self::IN_SAUDI_ARABIA), unitPrice: 100.55, discount: 5, discountType: 'percent'),
        );
    }

    public function test_a_rule_that_marks_stock_down_says_what_the_price_will_be(): void
    {
        $this->assertSame(11.481, $this->priceAfterARuleOfSevenPercent(self::IN_KUWAIT));
        $this->assertSame(93.51, $this->priceAfterARuleOfSevenPercent(self::IN_SAUDI_ARABIA));
    }

    /** @return array{float, float} the price and the discount the product is left with */
    private function lowerByTenPercent(int $productId, float $discount): array
    {
        $result = app(BulkPriceOperation::class)->apply(
            product: Product::findOrFail($productId),
            settings: ['mode' => BulkPriceOperation::MODE_DECREASE_PERCENT, 'value' => 10, 'discount' => $discount, 'discount_type' => 'flat'],
            principal: $this->owner(),
        );
        $this->assertTrue($result['ok'], $result['reason'] ?? '');

        $saved = DB::table('products')->where('id', $productId)->sole();

        return [(float) $saved->unit_price, (float) $saved->discount];
    }

    private function priceAfterARuleOfSevenPercent(int $productId): float
    {
        return app(SetDiscountAction::class)->preview(
            subject: Product::findOrFail($productId),
            settings: ['discount_type' => 'percent', 'discount_value' => 7, 'min_price_after_discount' => 1],
        )['after']['price_after_discount'];
    }

    private function setAFloorOf(float $marginPercent): void
    {
        SellerPricingPolicy::create(['seller_id' => self::SELLER, 'min_margin_percent' => $marginPercent, 'enforce' => true]);
    }

    private function owner(): SellerPrincipal
    {
        return SellerPrincipal::owner(Seller::findOrFail(self::SELLER));
    }
}

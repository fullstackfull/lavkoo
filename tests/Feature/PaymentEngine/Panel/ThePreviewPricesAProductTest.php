<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Services\Payments\Panel\BasketOfAPreview;
use App\Services\Payments\Panel\Data\PreviewedBasket;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** The server prices what is previewed: a product, as often as it is taken, its discount and a coupon. Nothing is put in a basket and nothing is paid. */
class ThePreviewPricesAProductTest extends TestCase
{
    use OpensThePaymentPagesOnTheEngine;

    private const PREVIEW = '/admin/payments/gateways/preview';

    private const PRODUCT = 501;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOnTheEngine(known: [new FakeConnector()]);
        $this->signInAsStaff(adminId: self::LAYLA);
        DB::table('products')->insert([
            'id' => self::PRODUCT, 'name' => 'Cream', 'code' => 'CR-1', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 60, 'discount' => 10, 'discount_type' => 'percent', 'status' => 1, 'request_status' => 1,
            'category_ids' => '[]', ...StorefrontCatalog::columnReady() ? [StorefrontCatalog::COLUMN => 'AE'] : [],
        ]);
    }

    public function test_a_product_is_priced_with_its_quantity_its_discount_and_a_coupon(): void
    {
        $this->assertSame(['108.00', null], [$this->basket(quantity: 2)->amount, $this->basket(quantity: 2)->couponSaid]);
        $this->assertSame('54.00', $this->basket(product: (string) self::PRODUCT)->amount, 'its number is as good as its code');
        $this->assertNull($this->basket(product: 'nothing-like-it'));

        $this->aCoupon(code: 'TEN', minimum: 108);
        $this->assertSame(['98.00', '10.00'], [$this->basket(quantity: 2, coupon: 'TEN')->amount, $this->basket(quantity: 2, coupon: 'TEN')->couponTakes]);
        $less = $this->basket(quantity: 1, coupon: 'TEN');
        $this->assertSame(['54.00', translate('minimum_purchase_amount_not_reached_for_this_coupon.')], [$less->amount, $less->couponSaid]);
        $this->assertSame(translate('invalid_coupon'), $this->basket(coupon: 'NONE')->couponSaid);
    }

    public function test_the_page_shows_what_the_basket_costs_and_who_collects_and_starts_nothing(): void
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $this->isOffered(market: 'AE');
        $this->anAssignment(account: $account, market: 'AE', company: $this->companyOf('AE'), currency: 'AED', instead: ['max_amount' => '100']);

        $fits = $this->get(self::PREVIEW . '?market=AE&product=CR-1')->assertOk()->getContent();
        $this->assertStringContainsString(translate('a_payment_could_be_started_like_this'), $fits);
        $this->assertStringContainsString(translate('who_collects'), $fits);

        $tooMuch = $this->get(self::PREVIEW . '?market=AE&product=CR-1&quantity=2')->assertOk()->getContent();
        $this->assertStringContainsString(translate('why_left_out_amount_above'), $tooMuch);
        $this->assertStringContainsString(translate('a_payment_could_not_be_started_like_this'), $tooMuch);

        $this->assertStringContainsString(translate('this_market_sells_no_product_with_this_number_or_code'), $this->get(self::PREVIEW . '?market=AE&product=nothing-like-it')->assertOk()->getContent());
        $this->assertSame(0, DB::table('payment_attempts')->count());
    }

    private function basket(int $quantity = 1, ?string $coupon = null, string $product = 'CR-1'): ?PreviewedBasket
    {
        return $this->app->make(BasketOfAPreview::class)->of(market: 'AE', currency: 'AED', product: $product, quantity: $quantity, coupon: $coupon);
    }

    private function aCoupon(string $code, float $minimum): void
    {
        DB::table('coupons')->insert([
            'code' => $code, 'title' => $code, 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'inhouse', 'seller_id' => null, 'customer_id' => 0, 'start_date' => now()->subDay()->toDateString(),
            'expire_date' => now()->addDay()->toDateString(), 'min_purchase' => $minimum, 'max_discount' => 0, 'discount' => 10, 'discount_type' => 'amount', 'limit' => 5, 'status' => 1,
        ]);
    }
}

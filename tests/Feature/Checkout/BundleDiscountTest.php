<?php

namespace Tests\Feature\Checkout;

use App\Models\Cart;
use App\Models\Order;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Models\User;
use App\Services\Checkout\BundleOffers;
use App\Services\Orders\BundleDiscountOfALine;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\ViewerContext;
use App\Utils\CartManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsCouponCheckoutWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\SellsASetOfProducts;

/**
 * A set of products on the website is charged at the price written on it: the discount reaches the basket, the coupon, the order and what a
 * refund gives back, and nothing a shopper sends decides it.
 *
 * The world sells two products of the shop's own at 100 and at 30, and one of a seller's at 60. Every group of a basket ships for 25.
 */
class BundleDiscountTest extends ApiAddressTestCase
{
    use BuildsCouponCheckoutWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsThemeWorld;
    use SellsASetOfProducts;

    private const THE_SET = [self::IN_HOUSE_PRODUCT, self::SMALL_IN_HOUSE_PRODUCT];

    private const MIGRATION = 'migrations/2027_03_24_100000_let_an_order_line_say_what_its_set_took_off.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCouponCheckoutWorld();
        $this->openAWebsiteTheme();
        DB::table('products')->where('id', self::SMALL_IN_HOUSE_PRODUCT)->update(['storefront_country' => 'SA']);
        StorefrontCatalog::flush();
        (require database_path(self::MIGRATION))->up();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    public function test_a_basket_with_the_whole_set_pays_the_price_written_on_it(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->assertSavings([self::IN_HOUSE_PRODUCT => 10.0, self::SMALL_IN_HOUSE_PRODUCT => 3.0], $customer);
        $this->assertEqualsWithDelta(117.0, $this->priceShownOnTheSet(), 0.000001);
        $this->assertEqualsWithDelta(117.0, $this->priceOfTheProductsInTheBasketOf($customer), 0.000001);
    }

    public function test_a_basket_without_one_product_of_the_set_pays_the_full_price(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT);

        $this->assertSavings([self::IN_HOUSE_PRODUCT => 0.0], $customer);
    }

    public function test_a_line_that_is_not_ticked_does_not_complete_a_set(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);
        DB::table('carts')->where('product_id', self::SMALL_IN_HOUSE_PRODUCT)->update(['is_checked' => 0]);

        $this->assertSavings([self::IN_HOUSE_PRODUCT => 0.0, self::SMALL_IN_HOUSE_PRODUCT => 0.0], $customer);
    }

    public function test_a_unit_more_than_the_set_holds_is_paid_in_full_and_two_sets_save_twice(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->setQuantity(self::IN_HOUSE_PRODUCT, 3);
        $this->assertSavings([self::IN_HOUSE_PRODUCT => 10.0, self::SMALL_IN_HOUSE_PRODUCT => 3.0], $customer);

        $this->setQuantity(self::SMALL_IN_HOUSE_PRODUCT, 2);
        $this->assertSavings([self::IN_HOUSE_PRODUCT => 20.0, self::SMALL_IN_HOUSE_PRODUCT => 6.0], $customer);
    }

    public function test_a_unit_belongs_to_one_set_only_and_the_larger_discount_is_counted_first(): void
    {
        DB::table('products')->insert(['id' => 20, 'name' => 'Third', 'slug' => 'third', 'unit_price' => 50] + (array) DB::table('products')->find(self::IN_HOUSE_PRODUCT));
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $this->sellASet(productIds: [self::IN_HOUSE_PRODUCT, 20], percent: 20);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT, self::SMALL_IN_HOUSE_PRODUCT, 20);

        $this->assertSavings([self::IN_HOUSE_PRODUCT => 20.0, self::SMALL_IN_HOUSE_PRODUCT => 0.0, 20 => 10.0], $customer);
    }

    public function test_a_set_holds_the_fewest_units_the_shop_sells_and_its_price_says_so(): void
    {
        DB::table('products')->where('id', self::SMALL_IN_HOUSE_PRODUCT)->update(['minimum_order_qty' => 2]);
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->cartRow(customerId: $customer->id, productId: self::IN_HOUSE_PRODUCT, price: self::IN_HOUSE_PRICE);
        $this->cartRow(customerId: $customer->id, productId: self::SMALL_IN_HOUSE_PRODUCT, price: self::SMALL_IN_HOUSE_PRICE);
        $this->assertSavings([self::IN_HOUSE_PRODUCT => 0.0, self::SMALL_IN_HOUSE_PRODUCT => 0.0], $customer);

        $this->setQuantity(self::SMALL_IN_HOUSE_PRODUCT, 2);
        $this->assertSavings([self::IN_HOUSE_PRODUCT => 10.0, self::SMALL_IN_HOUSE_PRODUCT => 6.0], $customer);
        $this->assertEqualsWithDelta(144.0, $this->priceShownOnTheSet(), 0.000001);
    }

    public function test_the_discount_of_a_product_is_taken_first_and_the_set_takes_its_share_of_the_rest(): void
    {
        DB::table('products')->where('id', self::IN_HOUSE_PRODUCT)->update(['discount' => 20, 'discount_type' => 'flat']);
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->assertSavings([self::IN_HOUSE_PRODUCT => 8.0, self::SMALL_IN_HOUSE_PRODUCT => 3.0], $customer);
        $this->assertEqualsWithDelta(99.0, $this->priceShownOnTheSet(), 0.000001);
        $this->assertEqualsWithDelta(99.0, $this->priceOfTheProductsInTheBasketOf($customer), 0.000001);
    }

    /** 33.333 % off 29.99 and a tenth off both leave parts of a coin on each line: the basket drops them line by line, and so does the price on the set. */
    public function test_the_price_on_the_set_is_the_price_charged_to_the_last_coin(): void
    {
        DB::table('products')->where('id', self::IN_HOUSE_PRODUCT)->update(['unit_price' => 29.99, 'discount' => 33.333, 'discount_type' => 'percent']);
        DB::table('products')->where('id', self::SMALL_IN_HOUSE_PRODUCT)->update(['unit_price' => 17.35, 'discount' => 33.333, 'discount_type' => 'percent']);
        $this->sellASet(productIds: self::THE_SET, percent: 15);
        $customer = $this->makeCustomer();
        $this->cartRow(customerId: $customer->id, productId: self::IN_HOUSE_PRODUCT, price: 29.99);
        $this->cartRow(customerId: $customer->id, productId: self::SMALL_IN_HOUSE_PRODUCT, price: 17.35);

        $this->assertEqualsWithDelta($this->priceOfTheProductsInTheBasketOf($customer), $this->priceShownOnTheSet(), 0.000001);
    }

    /** Nobody asked the seller to earn less, so a seller's product completes a set and keeps its own price -- and the set is shown at that price. */
    public function test_a_product_of_a_seller_completes_the_set_and_keeps_its_price(): void
    {
        $this->sellASet(productIds: [self::IN_HOUSE_PRODUCT, self::VENDOR_PRODUCT], percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT, self::VENDOR_PRODUCT);

        $this->assertSavings([self::IN_HOUSE_PRODUCT => 10.0, self::VENDOR_PRODUCT => 0.0], $customer);
        $this->assertEqualsWithDelta(150.0, $this->priceShownOnTheSet(), 0.000001);

        $this->placeTheOrder($customer)->assertOk();
        $this->assertSame([0.0, 10.0], collect($this->ordersOf($customer))
            ->map(fn (object $order): float => round((float) DB::table('order_details')->where('order_id', $order->id)->sum('discount'), 6))->sort()->values()->all());
    }

    public function test_only_what_the_website_shows_now_is_on_sale(): void
    {
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);
        $draft = ThemeVersion::query()->create(['theme_id' => $this->websiteVersion->theme_id, 'status' => ThemeVersion::STATUS_DRAFT]);

        $notOnSale = [
            'a draft' => ['theme_version_id' => $draft->id],
            'hidden' => ['is_visible' => false],
            'over' => ['ends_at' => now()->subHour()],
            'to come' => ['starts_at' => now()->addHour()],
            'for guests' => ['audience' => [ViewerContext::AUDIENCE_GUEST]],
            'for the app only' => ['platforms' => [ViewerContext::PLATFORM_APP], 'channels' => ['app']],
            'on a page nobody can open' => ['page' => 'no-such-page'],
        ];
        foreach ($notOnSale as $why => $attributes) {
            $set = $this->sellASet(productIds: self::THE_SET, percent: 10, attributes: $attributes);
            $this->assertSame(0.0, array_sum($this->savingsOf($customer)), $why);
            $set->delete();
        }

        foreach ([[], ['audience' => [ViewerContext::AUDIENCE_CUSTOMER]]] as $attributes) {
            $set = $this->sellASet(productIds: self::THE_SET, percent: 10, attributes: $attributes);
            $this->assertSame(13.0, array_sum($this->savingsOf($customer)));
            $set->delete();
        }
    }

    public function test_the_order_records_the_saving_on_its_lines_and_charges_what_the_basket_said(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->placeTheOrder($customer)->assertOk();

        [$order] = $this->ordersOf($customer);
        $this->assertEqualsWithDelta(117.0 + self::SHIPPING_COST, $order->order_amount, 0.000001);
        $this->assertEquals([1 => 10.0, 3 => 3.0], DB::table('order_details')->where('order_id', $order->id)->pluck('discount', 'product_id')->map(fn ($value): float => (float) $value)->all());
        $this->assertEquals([1 => 10.0, 3 => 3.0], DB::table('order_details')->where('order_id', $order->id)->pluck('bundle_discount', 'product_id')->map(fn ($value): float => (float) $value)->all());
    }

    public function test_a_percentage_coupon_is_taken_off_what_the_set_left(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $this->giveCoupon(code: 'TEN', country: null, attributes: ['discount_type' => 'percentage', 'discount' => 10, 'max_discount' => 1000]);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->assertCouponApplied(discount: 11.7, response: $this->applyTheCoupon($customer, code: 'TEN'));
        $this->placeTheOrder($customer, code: 'TEN')->assertOk();
        $this->assertEqualsWithDelta(117.0 - 11.7 + self::SHIPPING_COST, $this->ordersOf($customer)[0]->order_amount, 0.000001);
    }

    public function test_the_app_is_told_the_discount_it_takes_off_each_line(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $lines = $this->asCustomer($customer)->getJson('/api/v1/cart')->assertOk()->json();

        $this->assertEquals([1 => 10.0, 3 => 3.0], collect($lines)->pluck('discount', 'product_id')->all());
    }

    public function test_the_saving_is_worked_out_on_every_read_and_never_added_to_itself(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);
        $discounts = fn (): array => $this->basketOf($customer)->pluck('discount', 'product_id')->map(static fn (mixed $discount): float => (float) $discount)->all();

        $this->assertSame([1 => 10.0, 3 => 3.0], $discounts());
        $this->basketOf($customer)->each(static fn (Cart $line): bool => $line->save());
        $this->assertSame([1 => 10.0, 3 => 3.0], $discounts());

        ThemeSection::query()->where('type', 'bundle')->delete();
        $this->startANewRequest();
        $this->assertSame([1 => 0.0, 3 => 0.0], $discounts());
    }

    /** A payment is settled later than it was agreed: on the sets that were on sale when it started, whatever the website says by then. */
    public function test_a_payment_is_settled_on_the_sets_it_started_with(): void
    {
        $set = $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);
        $kept = json_decode(json_encode(app(BundleOffers::class)->onSaleTo(customerId: $customer->id)), true);
        $set->update(['settings' => ['product_ids' => '1,3', 'discount' => 50]]);
        $this->startANewRequest();

        $this->assertSame(65.0, array_sum($this->savingsOf($customer)));
        $this->assertSame(13.0, $this->settledWith(payer: $customer, offers: $kept, work: fn (): float => array_sum($this->savingsOf($customer))));
        $this->assertSame(0.0, $this->settledWith(payer: $customer, offers: [], work: fn (): float => array_sum($this->savingsOf($customer))), 'a payment that kept no set was agreed without one');
    }

    /** The same through the two real steps: the route that starts a payment, and the hook a gateway's answer is settled by. */
    public function test_a_payment_started_before_the_set_changed_builds_the_order_that_was_paid_for(): void
    {
        foreach (['currency_model' => 'single_currency', 'system_default_currency' => (string) DB::table('currencies')->where('code', 'SAR')->value('id'), 'company_name' => 'Lavkoo', 'company_web_logo' => '{"image_name":"logo.png","storage":"public"}'] as $type => $value) {
            $this->setSetting($type, $value);
        }
        $set = $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->asCustomer($customer)->postJson('/api/v1/digital-payment', [
            'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0,
        ])->assertOk();
        $payment = (array) DB::table('payment_requests')->first();
        $this->assertEqualsWithDelta(117.0 + self::SHIPPING_COST, $payment['payment_amount'], 0.000001);

        $set->update(['is_visible' => false]);
        $this->startANewRequest();
        digital_payment_success(['is_paid' => 1, 'transaction_id' => 'TXN-SET'] + $payment);

        $this->assertEqualsWithDelta(117.0 + self::SHIPPING_COST, $this->ordersOf($customer)[0]->order_amount, 0.000001);
    }

    public function test_an_edit_of_the_order_keeps_what_the_set_took_off_the_units_it_was_sold_with(): void
    {
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);
        $this->setQuantity(self::IN_HOUSE_PRODUCT, 2);
        $this->setQuantity(self::SMALL_IN_HOUSE_PRODUCT, 2);
        $this->placeTheOrder($customer)->assertOk();
        ThemeSection::query()->where('type', 'bundle')->delete();
        $order = Order::with('details')->findOrFail($this->ordersOf($customer)[0]->id);
        $line = ['product_id' => 1, 'variant' => $order->details->firstWhere('product_id', 1)->variant, 'price' => 100.0, 'discount' => 0.0, 'discounted_price' => 100.0];

        $asSold = BundleDiscountOfALine::keptThroughAnEdit(order: $order, editedLine: $line + ['qty' => 2]);
        $oneLess = BundleDiscountOfALine::keptThroughAnEdit(order: $order, editedLine: ['qty' => 1] + BundleDiscountOfALine::withoutIt(editedLine: $asSold));
        $twoMore = BundleDiscountOfALine::keptThroughAnEdit(order: $order, editedLine: ['qty' => 4] + BundleDiscountOfALine::withoutIt(editedLine: $oneLess));

        foreach ([[$asSold, 10.0, 90.0, 20.0], [$oneLess, 10.0, 90.0, 10.0], [$twoMore, 5.0, 95.0, 20.0]] as [$edited, $discount, $price, $kept]) {
            $this->assertEqualsWithDelta($discount, $edited['discount'], 0.000001);
            $this->assertEqualsWithDelta($price, $edited['discounted_price'], 0.000001);
            $this->assertEqualsWithDelta($kept, $edited['bundle_discount'], 0.000001);
        }
    }

    public function test_a_shop_that_has_not_run_the_migration_takes_the_order_at_the_same_price(): void
    {
        (require database_path(self::MIGRATION))->down();
        $this->sellASet(productIds: self::THE_SET, percent: 10);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, ...self::THE_SET);

        $this->placeTheOrder($customer)->assertOk();

        $this->assertEqualsWithDelta(117.0 + self::SHIPPING_COST, $this->ordersOf($customer)[0]->order_amount, 0.000001);
    }

    private function basketOf(User $customer): Collection
    {
        $this->app->instance('request', request()->duplicate());
        $request = request();
        $request->merge(['user' => $customer]);
        $request->setUserResolver(static fn (): User => $customer);

        return CartManager::getCartListQueryAPI(request: $request);
    }

    /** @return array<int, float> what the sets take off each line, by product */
    private function savingsOf(User $customer): array
    {
        return $this->basketOf($customer)->mapWithKeys(static function (Cart $line): array {
            return [(int) $line->product_id => round($line->bundleDiscount, 6)];
        })->sortKeys()->all();
    }

    /** @param array<int, float> $expected */
    private function assertSavings(array $expected, User $customer): void
    {
        $this->startANewRequest();
        $this->assertSame($expected, $this->savingsOf($customer));
    }

    private function priceShownOnTheSet(): float
    {
        return app(SectionDataResolver::class)->bundle(ThemeSection::query()->where('type', 'bundle')->firstOrFail()->settings)['discounted'];
    }

    private function priceOfTheProductsInTheBasketOf(User $customer): float
    {
        return (float) $this->basketOf($customer)->sum(static fn (Cart $line): float => ($line->price - $line->discount) * $line->quantity);
    }

    private function setQuantity(int $productId, int $quantity): void
    {
        DB::table('carts')->where('product_id', $productId)->update(['quantity' => $quantity]);
    }

    private function settledWith(User $payer, array $offers, callable $work): float
    {
        return (new PaymentSettlementScope(registeredPayer: $payer, guestId: null, addressId: null, billingAddressId: null, newCustomer: null, bundleOffers: $offers))
            ->run(static fn (): float => $work());
    }
}

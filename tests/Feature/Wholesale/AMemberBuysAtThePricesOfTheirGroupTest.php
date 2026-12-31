<?php

namespace Tests\Feature\Wholesale;

use App\Models\Cart;
use App\Models\Product;
use App\Models\WholesaleOrderLine;
use App\Models\WholesalePrice;
use App\Services\Storefront\ProductCountry;
use App\Services\Wholesale\PriceOfAGroup;
use App\Services\Wholesale\WholesaleBuyer;
use App\Services\Wholesale\WholesaleSettings;
use App\Utils\CartManager;
use Closure;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\Wholesale\SellsWholesale;
use Tests\TestCase;

/** What a member of a group is asked for, by hand: a product costs 100, everybody gets 2 off, and one rule of the group stands in the place of that. */
class AMemberBuysAtThePricesOfTheirGroupTest extends TestCase
{
    use SellsWholesale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopThatSellsWholesale();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function lineInTheApp(): array
    {
        $this->forgetWhoBuys();

        return $this->getJson('/api/v1/cart')->assertOk()->json('0');
    }

    private function order(array $with = []): int
    {
        $this->forgetWhoBuys();
        $answer = $this->getJson('/api/v1/customer/order/place?' . http_build_query(['address_id' => WholeShop::CUSTOMER_ID * 10, 'billing_address_id' => WholeShop::CUSTOMER_ID * 10] + $with));

        return (int) $answer->assertOk()->json('order_ids.0');
    }

    public function test_the_lowest_single_rule_gives_the_price_of_a_line(): void
    {
        $this->signInAsMember();
        $line = $this->putInTheBasket(quantity: 9);
        $this->assertEquals(2, $this->lineInTheApp()['discount'], 'no rule yet');

        $this->group->update(['percent' => 10]);
        $this->assertEquals(10, $this->lineInTheApp()['discount'], 'the percentage of the group');

        $this->price(price: 85);
        $this->price(price: 80, variant: 'Red-L');
        $this->price(price: 40, variant: 'Blue-L');
        $this->price(price: 70, from: 10);
        $this->assertEquals(20, $this->lineInTheApp()['discount'], 'the price of its kind, and no percentage on top of it');

        DB::table('carts')->where('id', $line)->update(['quantity' => 10]);
        $this->assertEquals(30, $this->lineInTheApp()['discount'], 'from ten pieces on');

        $this->group->update(['is_active' => false]);
        $this->assertEquals(2, $this->lineInTheApp()['discount'], 'a group that is off sells nothing');
    }

    public function test_a_discount_everybody_gets_stands_where_it_is_lower(): void
    {
        $this->signInAsMember();
        $this->price(price: 90);
        $this->putInTheBasket(quantity: 1);
        DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['discount' => 15]);
        $this->assertEquals(15, $this->lineInTheApp()['discount']);
        $this->order();
        $this->assertSame(0, WholesaleOrderLine::query()->count(), 'no rule of the group gave that price');
    }

    public function test_a_clearance_sale_and_the_price_of_the_group_do_not_add_up(): void
    {
        $this->signInAsMember();
        $this->putInTheBasket(quantity: 1);
        DB::table('stock_clearance_setups')->update(['is_active' => 1, 'offer_active_time' => 'always', 'duration_start_date' => now()->subDay(), 'duration_end_date' => now()->addDay(), 'offer_active_range_start' => null, 'offer_active_range_end' => null]);
        DB::table('stock_clearance_products')->insert(['added_by' => 'admin', 'user_id' => 1, 'shop_id' => 0, 'product_id' => WholeShop::IN_HOUSE_PRODUCT, 'setup_id' => DB::table('stock_clearance_setups')->where('setup_by', 'admin')->value('id'),
            'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 25]);
        $this->assertEquals(25, $this->lineInTheApp()['discount'], 'the sale alone');
        $this->price(price: 80);
        $this->assertEquals(25, $this->lineInTheApp()['discount'], 'the sale is lower');
        WholesalePrice::query()->update(['price' => 70]);
        $this->assertEquals(30, $this->lineInTheApp()['discount'], 'the group is lower');
    }

    public function test_an_order_keeps_the_price_and_the_rule_that_gave_it(): void
    {
        $this->signInAsMember();
        $rule = $this->price(price: 70, from: 10);
        $this->putInTheBasket(quantity: 10);
        $order = $this->order();

        $line = DB::table('order_details')->where('order_id', $order)->sole();
        $this->assertEquals([100, 300, 10], [$line->price, $line->discount, $line->qty]);
        $this->assertEquals(712, DB::table('orders')->where('id', $order)->value('order_amount'), 'ten at 70 and 12 for the road');
        $kept = WholesaleOrderLine::query()->sole();
        $this->assertSame([$line->id, $order, $this->group->id, 'Pharmacies', PriceOfAGroup::BY_QUANTITY, $rule->id, 10], [
            $kept->order_details_id, $kept->order_id, $kept->group_id, $kept->group_name, $kept->rule, $kept->price_id, $kept->from_quantity,
        ]);
        $this->assertEquals([100, 98, 70], [$kept->list_price, $kept->public_price, $kept->paid_price]);

        $rule->update(['price' => 95]);
        $this->group->update(['name' => 'Salons', 'is_active' => false]);
        WholesalePrice::query()->delete();
        $this->assertEquals(['Pharmacies', 70], [$kept->refresh()->group_name, $kept->paid_price]);
        $this->assertEquals(300, DB::table('order_details')->where('id', $line->id)->value('discount'));
    }

    public function test_nobody_else_is_told_that_such_prices_exist(): void
    {
        $this->price(price: 73.35);
        $this->price(price: 61.45, from: 5);
        $page = '/product/lamp-' . WholeShop::IN_HOUSE_PRODUCT;
        $details = '/api/v1/products/details/lamp-' . WholeShop::IN_HOUSE_PRODUCT . '?guest_id=' . WholeShop::GUEST_ID;

        $this->enter(customerId: WholeShop::STRANGER_ID);
        $this->assertAmountsOn(page: $page, seen: ['98.00'], notSeen: ['73.35', '61.45']);
        $this->assertArrayNotHasKey('wholesale', $this->getJson($details)->assertOk()->json());

        $this->signIn();
        $this->forgetWhoBuys();
        $this->assertAmountsOn(page: $page, seen: ['98.00'], notSeen: ['73.35', '61.45']);
        $this->assertArrayNotHasKey('wholesale', $this->getJson($details)->assertOk()->json());

        $this->signInAsMember();
        $this->forgetWhoBuys();
        $seen = $this->assertAmountsOn(page: $page, seen: ['73.35', '61.45'], notSeen: []);
        $this->assertStringNotContainsString('"price":"73.35"', $seen, 'a search engine is told the price of everybody');
        $this->forgetWhoBuys();
        $this->assertEquals([['variant' => '', 'from' => 1, 'price' => 73.35], ['variant' => '', 'from' => 5, 'price' => 61.45], ['variant' => 'Red-L', 'from' => 1, 'price' => 73.35], ['variant' => 'Red-L', 'from' => 5, 'price' => 61.45]],
            $this->getJson($details)->assertOk()->json('wholesale.prices'));
    }

    /** The page writes the fraction of an amount smaller, in a mark of its own. @param list<string> $seen @param list<string> $notSeen */
    private function assertAmountsOn(string $page, array $seen, array $notSeen): string
    {
        $written = str_replace(['<i>', '</i>'], '', (string) $this->get($page)->assertOk()->getContent());
        array_map(fn (string $amount) => $this->assertStringContainsString($amount, $written), $seen);
        array_map(fn (string $amount) => $this->assertStringNotContainsString($amount, $written), $notSeen);

        return $written;
    }

    public function test_a_coupon_passes_these_goods_by_until_the_shop_says_otherwise(): void
    {
        $this->signInAsMember();
        $this->price(price: 70);
        DB::table('coupons')->where('id', 1)->update(['code' => 'TEN', 'discount' => 10, 'discount_type' => 'amount', 'min_purchase' => 1, 'max_discount' => 10, 'status' => 1, 'limit' => 9,
            'start_date' => now()->subDay(), 'expire_date' => now()->addDay()]);
        $this->putInTheBasket(quantity: 2);
        $this->forgetWhoBuys();
        $this->getJson('/api/v1/coupon/apply?code=TEN')->assertStatus(202);

        $this->switch(settings: [WholesaleSettings::COUPONS => true]);
        $this->assertEquals(10, $this->getJson('/api/v1/coupon/apply?code=TEN')->assertOk()->json('coupon_discount'));
        $order = $this->order(with: ['coupon_code' => 'TEN']);
        $this->assertEquals(142, DB::table('orders')->where('id', $order)->value('order_amount'), 'two at 70, less 10, and 12 for the road');
        $this->assertTrue(WholesaleOrderLine::query()->sole()->takes_coupons);
    }

    public function test_the_smallest_order_of_a_group_is_asked_again_at_the_checkout(): void
    {
        $this->signInAsMember();
        $this->group->update(['minimum_order' => 200]);
        $line = $this->putInTheBasket(quantity: 2);
        $this->price(price: 70);
        $this->forgetWhoBuys();
        $this->getJson('/api/v1/customer/order/place?address_id=50&billing_address_id=50')->assertForbidden();

        DB::table('carts')->where('id', $line)->update(['quantity' => 3]);
        $this->assertEquals(222, DB::table('orders')->where('id', $this->order())->value('order_amount'));
    }

    public function test_the_goods_of_a_seller_have_no_price_of_the_platform_and_theirs_only_where_sellers_may(): void
    {
        $this->signInAsMember();
        $this->group->update(['percent' => 50]);
        $this->price(price: 60, productId: WholeShop::PRODUCT);
        $this->putInTheBasket(quantity: 1, productId: WholeShop::PRODUCT);
        $this->assertEquals(2, $this->lineInTheApp()['discount'], 'neither the percentage nor a price the platform set');

        WholesalePrice::query()->update(['seller_id' => WholeShop::SHOP_ID]);
        $this->assertEquals(2, $this->lineInTheApp()['discount'], 'sellers may not yet');
        $this->switch(settings: [WholesaleSettings::BY_SELLERS => true]);
        $this->assertEquals(40, $this->lineInTheApp()['discount']);
        WholesalePrice::query()->update(['seller_id' => WholeShop::OTHER_SHOP_ID]);
        $this->assertEquals(2, $this->lineInTheApp()['discount'], 'another seller has no say in it');
    }

    public function test_off_every_answer_is_what_it_was(): void
    {
        $this->signInAsMember();
        $this->putInTheBasket(quantity: 3);
        $asked = ['/api/v1/cart', '/api/v1/products/details/lamp-' . WholeShop::IN_HOUSE_PRODUCT, '/api/v1/products/latest?limit=5&offset=1', '/api/v1/config'];
        $answers = fn (): array => array_map(function (string $address): string {
            $this->forgetWhoBuys();

            return (string) preg_replace('/"(\w*(?:_at|time)|total_current)":[^,}]+/', '', $this->getJson($address)->assertOk()->getContent());
        }, $asked);
        $this->switch(settings: [WholesaleSettings::STATUS => false]);
        $before = $answers();

        $this->group->update(['percent' => 50]);
        $this->price(price: 10);
        $this->assertSame($before, $answers());
        $this->assertEquals(306, DB::table('orders')->where('id', $this->order())->value('order_amount'), 'three at 98 and 12 for the road');
        $this->assertSame(0, WholesaleOrderLine::query()->count());
    }

    public function test_a_group_buys_only_what_is_sold_in_its_country(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        $home = ProductCountry::defaultCountry();
        $this->group->update(['percent' => 50, 'storefront_country' => $home]);
        $this->enter();
        $priceIn = function (?string $country): float {
            $this->forgetWhoBuys();
            DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['storefront_country' => $country]);
            $product = Product::query()->withoutGlobalScopes()->findOrFail(WholeShop::IN_HOUSE_PRODUCT);

            return app(WholesaleBuyer::class)->inTheNameOf(customerId: WholeShop::CUSTOMER_ID, work: static fn (): float => getProductPriceByType(product: $product, type: 'discounted_unit_price'));
        };

        $this->assertSame([50.0, 50.0, 98.0], [$priceIn($home), $priceIn(null), $priceIn('XX')]);
    }

    public function test_a_set_takes_nothing_more_off_these_goods(): void
    {
        $this->signInAsMember();
        $this->price(price: 70);
        $lines = [$this->putInTheBasket(quantity: 1), $this->putInTheBasket(quantity: 1, productId: WholeShop::PRODUCT)];
        $sets = [['units' => [WholeShop::IN_HOUSE_PRODUCT => 1, WholeShop::PRODUCT => 1], 'percent' => 10]];
        request()->attributes->set('checkout.bundle_offers.' . WholeShop::CUSTOMER_ID, $sets);
        $line = Cart::query()->with('product')->find($lines[0]);
        $this->assertSame(30.0, $this->boughtBy(static fn (): float => CartManager::discountOfAUnit(line: $line)));
    }

    private function boughtBy(Closure $work): mixed
    {
        $this->forgetWhoBuys();

        return app(WholesaleBuyer::class)->inTheNameOf(customerId: WholeShop::CUSTOMER_ID, work: $work);
    }
}

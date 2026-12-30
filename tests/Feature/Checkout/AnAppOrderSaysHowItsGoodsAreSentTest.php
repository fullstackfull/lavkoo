<?php

namespace Tests\Feature\Checkout;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletCheckoutWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Goods that travel are not sold by the app's doors until somebody has chosen how they are sent.
 *
 * Every door of the website asks it, and so does the gateways' door for the app. The app's own three doors left it to the app's cart, and ask it with them now.
 */
class AnAppOrderSaysHowItsGoodsAreSentTest extends TestCase
{
    use BuildsWalletCheckoutWorld;
    use RestoresLanguageFiles;

    private const WALLET = 500;

    private const PRICE = 100;

    private const DELIVERY = 25;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildWalletCheckoutWorld();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> each door, where the platform sends everything and where each shop sends its own */
    public static function theDoorsOfTheApp(): iterable
    {
        foreach (['the platform sends' => 'inhouse_shipping', 'each shop sends' => 'sellerwise_shipping'] as $who => $setting) {
            yield 'cash on delivery, ' . $who => ['GET', '/api/v1/customer/order/place', $setting];
            yield 'a bank transfer, ' . $who => ['POST', '/api/v1/customer/order/place-by-offline-payment', $setting];
            yield 'the wallet, ' . $who => ['GET', '/api/v1/customer/order/place-by-wallet', $setting];
        }
    }

    #[DataProvider('theDoorsOfTheApp')]
    public function test_goods_that_travel_are_not_sold_before_a_way_of_sending_them_is_chosen(string $verb, string $door, string $setting): void
    {
        $this->theShopOffersAWayOfSending(setting: $setting);
        $customer = $this->aCustomerWithACart();

        $answer = $this->placeThrough(verb: $verb, door: $door, customer: $customer);

        $answer->assertForbidden();
        $this->assertSame(translate('select_shipping_method'), $answer->json('message'));
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(1, DB::table('carts')->where('customer_id', $customer->id)->count(), 'the basket is still there to be finished');
        $this->assertEquals(self::WALLET, DB::table('users')->where('id', $customer->id)->value('wallet_balance'));
    }

    #[DataProvider('theDoorsOfTheApp')]
    public function test_once_it_is_chosen_the_order_is_taken_with_its_price(string $verb, string $door, string $setting): void
    {
        $this->theShopOffersAWayOfSending(setting: $setting);
        $customer = $this->aCustomerWithACart();
        DB::table('cart_shippings')->insert([
            'cart_group_id' => DB::table('carts')->where('customer_id', $customer->id)->value('cart_group_id'), 'shipping_method_id' => 1, 'shipping_cost' => self::DELIVERY,
        ]);

        $this->placeThrough(verb: $verb, door: $door, customer: $customer)->assertOk();

        $order = DB::table('orders')->sole();
        $this->assertEquals(self::DELIVERY, $order->shipping_cost);
        $this->assertEquals(self::PRICE + self::DELIVERY, $order->order_amount);
    }

    /** @return iterable<string, array{0: list<string>}> the shops of a basket of two that have the way chosen for the basket */
    public static function shopsThatWereInTheBasketWhenTheWayWasChosen(): iterable
    {
        yield 'the first' => [['the-first-shop']];
        yield 'the second' => [['the-second-shop']];
        yield 'none' => [[]];
    }

    /** The platform sends for every shop, and each is charged for its own parcel. Only the first of them was looked at: the goods of a shop that came in after the choice travelled for nothing. */
    #[DataProvider('shopsThatWereInTheBasketWhenTheWayWasChosen')]
    public function test_a_shop_that_came_in_after_the_way_was_chosen_does_not_send_for_nothing(array $shopsWithAWay): void
    {
        $this->theShopOffersAWayOfSending();
        $customer = $this->aCustomerWithACart();
        DB::table('carts')->update(['cart_group_id' => 'the-first-shop']);
        DB::table('carts')->insert(['id' => 902, 'cart_group_id' => 'the-second-shop'] + (array) DB::table('carts')->first());
        $this->theWayIsChosenFor(shops: $shopsWithAWay);

        $answer = $this->placeThrough(verb: 'GET', door: '/api/v1/customer/order/place', customer: $customer);

        $answer->assertForbidden();
        $this->assertSame(translate('select_shipping_method'), $answer->json('message'));
        $this->assertSame(0, DB::table('orders')->count());

        DB::table('cart_shippings')->delete();
        $this->theWayIsChosenFor(shops: ['the-first-shop', 'the-second-shop']);
        $this->placeThrough(verb: 'GET', door: '/api/v1/customer/order/place', customer: $customer)->assertOk();
        $this->assertEquals([self::DELIVERY, self::DELIVERY], DB::table('orders')->pluck('shipping_cost')->all());
    }

    /** @param  list<string>  $shops */
    private function theWayIsChosenFor(array $shops): void
    {
        foreach ($shops as $shop) {
            DB::table('cart_shippings')->insert(['cart_group_id' => $shop, 'shipping_method_id' => 1, 'shipping_cost' => self::DELIVERY]);
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function basketsThatHaveNothingToChoose(): iterable
    {
        yield 'the shop charges for delivery by the product' => ['product_wise'];
        yield 'the goods are a file' => ['a file'];
        yield 'the shop offers no way of sending' => ['nothing offered'];
        yield 'the shop never said who sends' => ['nobody said'];
    }

    #[DataProvider('basketsThatHaveNothingToChoose')]
    public function test_a_basket_with_nothing_to_choose_is_sold_as_before(string $basket): void
    {
        if ($basket !== 'nothing offered') {
            $this->theShopOffersAWayOfSending();
        }
        $customer = $this->aCustomerWithACart();
        if ($basket === 'product_wise') {
            DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => $basket]);
        }
        if ($basket === 'a file') {
            DB::table('carts')->update(['product_type' => 'digital']);
        }
        if ($basket === 'nobody said') {
            DB::table('business_settings')->where('type', 'shipping_method')->delete();
            Cache::flush();
        }

        $this->placeThrough(verb: 'GET', door: '/api/v1/customer/order/place', customer: $customer)->assertOk();

        $this->assertSame(1, DB::table('orders')->count());
    }

    private function theShopOffersAWayOfSending(string $setting = 'inhouse_shipping'): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'shipping_method'], ['value' => $setting]);
        Cache::flush();
        $this->useTaxIncludedPrices();
        DB::table('shipping_methods')->insert(['id' => 1, 'creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Courier', 'cost' => self::DELIVERY, 'status' => 1]);
    }

    private function aCustomerWithACart(): User
    {
        $customer = $this->shopperWithCart(walletBalance: (string) self::WALLET, price: (string) self::PRICE);
        DB::table('carts')->update(['product_type' => 'physical']);

        return $customer;
    }

    private function placeThrough(string $verb, string $door, User $customer): TestResponse
    {
        $this->actingAs($customer, 'api');

        return $this->withHeader('Authorization', 'Bearer test-token')
            ->json($verb, $door, $verb === 'POST' ? ['payment_note' => 'transfer', 'method_informations' => []] : []);
    }
}

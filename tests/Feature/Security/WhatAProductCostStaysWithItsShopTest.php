<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Seller;
use App\Services\Privacy\ReaderOfTheAnswer;
use App\Utils\OrderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * What a shop paid for a product is read by that shop and by the staff, and by nobody else (F-047). What is asserted here is the real figure on each
 * side; that no other public answer says it is {@see NothingPrivateReachesAPublicAnswerTest}.
 */
class WhatAProductCostStaysWithItsShopTest extends TestCase
{
    use OpensTheWholeShop;

    private const COST = 61.25;

    private const VARIATION_COST = 62.5;

    private const COST_WHEN_ORDERED = 59.75;

    private const ROADS_OF_THE_SHOP = [
        'v3, one product' => ['/api/v3/seller/products/details/' . WholeShop::PRODUCT, 'purchase_price'],
        'v3, the form' => ['/api/v3/seller/products/edit/' . WholeShop::PRODUCT, 'purchase_price'],
        'v3, the list' => ['/api/v3/seller/products/list', '0.purchase_price'],
        'v2, the list' => ['/api/v2/seller/products/list', '0.purchase_price'],
        'v2, the form' => ['/api/v2/seller/products/edit/' . WholeShop::PRODUCT, 'purchase_price'],
    ];

    /** The address, the guard somebody is let in by, and what they read. */
    private const PANELS = [
        'the staff on their panel' => ['/admin/products/list/in-house', 'admin', 1, self::COST],
        'the shop on its panel' => ['/vendor/products/list/all', 'seller', WholeShop::SHOP_ID, self::COST],
        'the other shop on its panel' => ['/vendor/products/list/all', 'seller', WholeShop::OTHER_SHOP_ID, 0],
        'the staff while they look at the shop as anybody does' => ['/quick-view', 'admin', 1, 0],
        'the shop while it looks at the shop as anybody does' => ['/quick-view', 'seller', WholeShop::SHOP_ID, 0],
        'nobody on the address of the staff' => ['/admin/products/list/in-house', null, null, 0],
        'nobody on the address of a shop' => ['/vendor/products/list/all', null, null, 0],
        'the page where a new shop registers' => ['/vendor/auth/registration/index', 'seller', WholeShop::SHOP_ID, 0],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();

        DB::table('products')->where('id', WholeShop::PRODUCT)->update([
            'purchase_price' => self::COST,
            'denied_note' => 'the picture is not yours',
            'variation' => json_encode([['type' => 'Red-L', 'price' => 100, 'sku' => 'SKU-12', 'qty' => 50, 'purchase_price' => self::VARIATION_COST]]),
        ]);
        $copy = json_decode(DB::table('order_details')->where('order_id', WholeShop::CUSTOMERS_ORDER)->value('product_details'), true);
        DB::table('order_details')->where('order_id', WholeShop::CUSTOMERS_ORDER)->update(['product_details' => json_encode(['purchase_price' => self::COST_WHEN_ORDERED] + $copy)]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** The released customer app reads the key without asking whether it is there, and one of its models reads it into an `int`: 0 and not 0.0, null or nothing. */
    public function test_a_shopper_reads_a_whole_zero_under_the_key_the_released_apps_need(): void
    {
        $answer = $this->getJson('/api/v1/products/details/lamp-12?guest_id=' . WholeShop::GUEST_ID)->assertOk();

        $this->assertSame(WholeShop::PRODUCT, $answer->json('id'));
        $this->assertSame(0, $answer->json('purchase_price'));
        $this->assertStringContainsString('"purchase_price":0,', $answer->getContent());
    }

    public function test_the_quick_view_tells_neither_the_cost_of_the_product_nor_of_a_variation(): void
    {
        $product = $this->getJson('/quick-view?product_id=' . WholeShop::PRODUCT)->assertOk()->json('product');

        $this->assertSame(0, $product['purchase_price']);
        $this->assertSame(0, json_decode($product['variation'], true)[0]['purchase_price']);
        $this->assertSame('SKU-12', json_decode($product['variation'], true)[0]['sku'], 'the rest of the variation is as it was');
        $this->assertNull($product['denied_note']);
    }

    public function test_the_shop_reads_what_its_own_product_cost(): void
    {
        foreach (self::ROADS_OF_THE_SHOP as $road => [$address, $where]) {
            $this->assertSame(self::COST, $this->withToken(WholeShop::SHOP_TOKEN)->getJson($address)->assertOk()->json($where), $road);
        }
    }

    public function test_another_shop_never_reads_it(): void
    {
        foreach (self::ROADS_OF_THE_SHOP as $road => [$address]) {
            $answer = $this->withToken(WholeShop::OTHER_SHOP_TOKEN)->getJson($address);

            $this->assertStringNotContainsString((string) self::COST, $answer->getContent(), $road);
        }
    }

    public function test_the_order_line_keeps_the_cost_for_the_shop_that_sold_it_and_hides_it_from_its_buyer(): void
    {
        $shop = $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/orders/' . WholeShop::CUSTOMERS_ORDER)->assertOk();
        $this->assertSame(self::COST_WHEN_ORDERED, $shop->json('0.product_details.purchase_price'));

        $this->flushHeaders();
        $line = OrderDetail::where('order_id', WholeShop::CUSTOMERS_ORDER)->first();
        app()->instance('request', Request::create('/api/v1/customer/order/details'));

        $this->assertSame(0, json_decode($line->toArray()['product_details'], true)['purchase_price'], 'the buyer');
        $this->assertSame(self::COST_WHEN_ORDERED, $line->productSnapshot()['purchase_price'], 'the profit of the sale is worked out from the row, which is as it was');
    }

    public function test_a_panel_reads_the_cost_and_only_for_whom_it_is(): void
    {
        foreach (self::PANELS as $who => [$address, $guard, $id, $reads]) {
            app('auth')->forgetGuards();
            $guard && $this->actingAs(($guard === 'admin' ? new Admin() : new Seller())->forceFill(['id' => $id]), $guard);
            app()->instance('request', Request::create($address));

            $this->assertSame($reads, Product::find(WholeShop::PRODUCT)->toArray()['purchase_price'], $who);
        }
    }

    /** The in-house shop's products carry the id of a staff member, which is the id of a shop too. */
    public function test_a_shop_with_the_id_of_the_staff_member_does_not_read_the_cost_of_an_in_house_product(): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => 1]), 'seller');
        app()->instance('request', Request::create('/vendor/products/list/all'));

        $this->assertSame(1, Product::find(WholeShop::IN_HOUSE_PRODUCT)->user_id);
        $this->assertSame(0, Product::find(WholeShop::IN_HOUSE_PRODUCT)->toArray()['purchase_price']);
    }

    /** The line is written while the buyer pays, by a request of theirs, and every later reading of the profit takes the cost from it. */
    public function test_the_line_a_buyers_own_request_writes_keeps_the_whole_product(): void
    {
        app()->instance('request', Request::create('/api/v1/customer/order/place'));
        $basket = DB::table('carts')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0])->first();
        $orderOfThisBuyer = (array) DB::table('orders')->where('id', WholeShop::CUSTOMERS_ORDER)->first();
        DB::table('orders')->insert([...$orderOfThisBuyer, 'id' => 100900]);

        OrderManager::addOrderDetailsData(orderId: 100900, vendorCart: [
            'cart_list' => [['product_id' => WholeShop::PRODUCT, 'variant' => 'Red-L', 'variations' => '[]', 'quantity' => 1, 'price' => 100, 'discount' => 0, 'seller_id' => WholeShop::SHOP_ID, 'seller_is' => 'seller', 'id' => $basket->id, 'product_type' => 'physical']],
            'applied_tax_cart_list' => [],
            'coupon_code' => null,
            'coupon_discount' => 0,
        ]);

        $kept = json_decode(DB::table('order_details')->where('order_id', 100900)->value('product_details'), true);
        $this->assertSame(self::COST, $kept['purchase_price']);
        $this->assertSame(self::VARIATION_COST, json_decode($kept['variation'], true)[0]['purchase_price']);
        $this->assertSame(0, Product::find(WholeShop::PRODUCT)->toArray()['purchase_price'], 'what is read by the same request is not');
    }

    public function test_a_line_that_is_given_the_product_itself_keeps_it_whole(): void
    {
        $line = new OrderDetail(['product_details' => Product::find(WholeShop::PRODUCT)]);

        $this->assertSame(self::COST, json_decode($line->getAttributes()['product_details'], true)['purchase_price']);
    }

    /** A write that fails must not leave the door open for the rest of the process. */
    public function test_a_record_that_could_not_be_written_opens_nothing(): void
    {
        try {
            ReaderOfTheAnswer::writingARecord(write: fn () => throw new \RuntimeException('no'));
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Product::find(WholeShop::PRODUCT)->toArray()['purchase_price']);
    }
}

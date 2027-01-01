<?php

namespace Tests\Feature\Wholesale;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WholesaleOrderLine;
use App\Models\WholesalePrice;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Payments\PricesAPaymentStartedWith;
use App\Services\Wholesale\PriceOfAGroup;
use App\Services\Wholesale\WholesaleBuyer;
use App\Services\Wholesale\WholesaleOfAnOrder;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\Wholesale\SellsWholesale;
use Tests\TestCase;

/** An order that is paid for, edited or priced anew after the rule of a group changed. */
class AnOrderKeepsWhatItsRuleSaidTest extends TestCase
{
    use SellsWholesale;

    private const ADDRESS = WholeShop::CUSTOMER_ID * 10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopThatSellsWholesale();
        DB::table('business_settings')->where('type', 'minimum_order_amount_status')->update(['value' => '0']);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function order(): int
    {
        $this->forgetWhoBuys();

        return (int) $this->getJson('/api/v1/customer/order/place?address_id=' . self::ADDRESS . '&billing_address_id=' . self::ADDRESS)->assertOk()->json('order_ids.0');
    }

    private function edit(int $order, array $quantities): void
    {
        $this->forgetWhoBuys();
        $this->asAdmin();
        $lines = array_map(static fn (int $quantity): array => ['qty' => $quantity], $quantities);
        $this->postJson('/admin/orders/edit-order-product-list-update', ['order_id' => $order, 'products' => $lines])->assertOk()->assertJson(['status' => 'success']);
        $this->postJson('/admin/orders/edit-order-generate', ['order_id' => $order])->assertOk()->assertJson(['status' => 'success']);
    }

    public function test_an_edit_keeps_the_price_the_goods_were_sold_for(): void
    {
        $this->signInAsMember();
        $rule = $this->price(price: 70, from: 10);
        $this->putInTheBasket(quantity: 10);
        $order = $this->order();
        $rule->update(['price' => 50]);
        $this->group->update(['percent' => 60]);

        $this->edit(order: $order, quantities: [WholeShop::IN_HOUSE_PRODUCT . '-Red-L' => 12]);

        $line = DB::table('order_details')->where('order_id', $order)->sole();
        $this->assertEquals([12, 100, 360], [$line->qty, $line->price, $line->discount], 'the two that were added cost 70 as well');
        $this->assertEquals([70, 98], array_values(WholesaleOrderLine::query()->sole()->only(['paid_price', 'public_price'])));
        $this->assertEquals(852, DB::table('orders')->where('id', $order)->value('order_amount'));

        $this->switch(settings: ['wholesale_status' => false]);
        $this->edit(order: $order, quantities: [WholeShop::IN_HOUSE_PRODUCT . '-Red-L' => 5]);
        $this->assertEquals(150, DB::table('order_details')->where('order_id', $order)->value('discount'), 'and a shop that switched it off keeps its orders as they were sold');
    }

    public function test_an_order_sold_at_the_price_of_everybody_stays_so(): void
    {
        $this->signInAsMember();
        $this->putInTheBasket(quantity: 2);
        $order = $this->order();
        $this->price(price: 40);

        $this->edit(order: $order, quantities: [WholeShop::IN_HOUSE_PRODUCT . '-Red-L' => 3]);

        $this->assertEquals(6, DB::table('order_details')->where('order_id', $order)->value('discount'));
        $this->assertSame(0, WholesaleOrderLine::query()->count());
    }

    public function test_goods_that_are_new_to_the_order_are_sold_at_the_price_of_the_group_and_a_line_that_goes_takes_its_rule_along(): void
    {
        $this->signInAsMember();
        $this->price(price: 60, from: 4);
        $this->putInTheBasket(quantity: 1);
        $order = Order::query()->findOrFail($this->order());
        $edited = ['product_id' => WholeShop::OTHER_PRODUCT, 'variant' => 'Red-L', 'qty' => 4, 'price' => 100.0, 'discount' => 2.0, 'discounted_price' => 98.0, 'active_product' => Product::query()->findOrFail(WholeShop::IN_HOUSE_PRODUCT)];
        $kept = app(WholesaleOfAnOrder::class);

        $four = $kept->keptThroughAnEdit(order: $order, editedLine: $edited);
        $this->assertEquals([100, 40, 60], [$four['price'], $four['discount'], $four['discounted_price']]);
        $two = $kept->keptThroughAnEdit(order: $order, editedLine: ['qty' => 2] + WholesaleOfAnOrder::withoutIt(editedLine: $four));
        $this->assertEquals([2, 98], [$two['discount'], $two['discounted_price']]);
        $this->assertArrayNotHasKey(WholesaleOfAnOrder::RULE, $two);

        $kept->recordAnEdit(orderId: $order->id, orderDetailsId: 77, editedLine: $four);
        $this->assertSame(1, WholesaleOrderLine::query()->count());
        $kept->forgetTheLinesThatWent(orderId: $order->id, keptLines: [78]);
        $this->assertSame(0, WholesaleOrderLine::query()->count());
    }

    /** The money is taken when the payment starts, so the order that is written when the gateway answers has the price and the rule of that moment. */
    public function test_a_payment_that_comes_back_later_is_settled_at_the_price_it_started_with(): void
    {
        $this->signInAsMember();
        $this->price(price: 70, from: 3);
        $this->putInTheBasket(quantity: 3);
        $kept = app(WholesaleBuyer::class)->inTheNameOf(customerId: WholeShop::CUSTOMER_ID, work: static function (): array {
            $groups = OrderManager::processOrderGenerateData(data: ['coupon_code' => '', 'requestObj' => request()]);

            return json_decode((string) json_encode([
                'prices' => PricesAPaymentStartedWith::ofTheBasket(vendorWiseCartList: $groups),
                BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS => BasketAPaymentStartedWith::toKeep(groups: $groups, charged: 222, shippingAddressId: self::ADDRESS, billingAddressId: self::ADDRESS),
            ]), true);
        });
        WholesalePrice::query()->delete();
        $this->group->update(['is_active' => false]);
        $this->forgetWhoBuys();

        $settlement = new PaymentSettlementScope(
            registeredPayer: User::query()->findOrFail(WholeShop::CUSTOMER_ID), guestId: null, addressId: self::ADDRESS, billingAddressId: self::ADDRESS, newCustomer: null,
            prices: new PricesAPaymentStartedWith(lines: $kept['prices']), basket: BasketAPaymentStartedWith::ofThePayment(additionalData: $kept),
        );
        $orders = $settlement->run(static fn (): array => OrderManager::generateOrder(data: [
            'is_guest' => 0, 'guest_id' => null, 'customer_id' => WholeShop::CUSTOMER_ID, 'order_status' => 'confirmed', 'payment_method' => 'card', 'payment_status' => 'paid', 'transaction_ref' => 'paid-1',
            'address_id' => self::ADDRESS, 'billing_address_id' => self::ADDRESS, 'coupon_code' => null, 'newCustomerRegister' => null, 'requestObj' => request(), 'order_note' => '',
            'enforce_address_rules' => false, 'stock_policy' => 'allow_oversell',
        ]));

        $this->assertEquals(222, DB::table('orders')->where('id', $orders[0])->value('order_amount'), 'three at 70 and 12 for the road');
        $this->assertEquals([PriceOfAGroup::BY_QUANTITY, 70, 98], array_values(WholesaleOrderLine::query()->sole()->only(['rule', 'paid_price', 'public_price'])));
    }
}

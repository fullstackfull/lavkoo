<?php

namespace Tests\Feature\Money;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminPOSOrderController;
use App\Http\Controllers\RestAPI\v3\seller\OrderController as SellerApiOrderController;
use App\Http\Controllers\RestAPI\v3\seller\POSController as SellerApiPOSController;
use App\Http\Controllers\RestAPI\v3\seller\SellerController;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorPOSOrderController;
use App\Models\Admin;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsPosSaleWorld;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\KeepsTranslateOffLanguageFiles;

/**
 * A counter sale sold for delivery, followed from the till to the money the shop can take out of its wallet.
 *
 * {@see TheSettlementOfADeliveryTest} holds what each column moves, on orders written by hand. Here nothing is: the till writes the order,
 * the screen that delivers it settles it, and the shop asks for its money through the withdrawal its app makes. Measured at the base of
 * this change, on 100 of goods the platform shipped and collected for: with 20 taken off by the cashier the platform was handed 80 and the
 * shop could withdraw 100.
 */
class AShopWithdrawsWhatItsCounterSaleWasPaidTest extends ApiAddressTestCase
{
    use BuildsOrderMoneyRowCurrency;
    use BuildsPosSaleWorld;
    use BuildsSellerWithdrawSchema;
    use BuildsTheSettlementTables;
    use KeepsTranslateOffLanguageFiles;

    private const PAYOUT_METHOD = 1;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->buildPosSaleWorld(sellerId: self::TILL_SELLER);
        $this->createRefundWorld();
        $this->createTheSettlementTables();
        $this->createTheWithdrawalTables();
        $this->insertWithdrawalMethod(id: self::PAYOUT_METHOD, name: 'Bank');
        $this->nobodyHasEarnedAnythingYet();
        $this->whoeverShipsIs('inhouse_shipping');
        $this->keepTranslateOffLanguageFiles();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();

        parent::tearDown();
    }

    // ---- what the cashier took off ---------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: float, 2: string, 3: float}> the till, what was typed, as what, and what the buyer paid */
    public static function salesOfAShop(): array
    {
        return [
            'the vendor panel, nothing off' => ['soldAtTheVendorsTill', 0, 'amount', 100.0],
            'the vendor panel, 20 in money' => ['soldAtTheVendorsTill', 20, 'amount', 80.0],
            'the vendor panel, 15 per cent' => ['soldAtTheVendorsTill', 15, 'percent', 85.0],
            'the seller app, nothing off' => ['soldInTheSellersApp', 0, 'amount', 100.0],
            'the seller app, 20 in money' => ['soldInTheSellersApp', 20, 'amount', 80.0],
            'the seller app, 15 per cent' => ['soldInTheSellersApp', 15, 'percent', 85.0],
        ];
    }

    #[DataProvider('salesOfAShop')]
    public function test_the_shop_can_withdraw_what_the_buyer_paid_and_no_more(string $till, float $figure, string $kind, float $paid): void
    {
        $orderId = $this->{$till}($figure, $kind);
        $this->assertSame([$paid, 'pending'], $this->totalAndStatusOf($orderId), 'the till sold it for delivery at the reduced price');

        $this->thePlatformDelivers($orderId);

        $this->assertWhatTheShopCanWithdrawIs($paid);
    }

    public function test_the_platforms_own_counter_sale_earns_it_what_the_buyer_paid(): void
    {
        $orderId = $this->soldAtTheAdminsTill(20, 'amount');

        $this->thePlatformDelivers($orderId);

        $this->assertSame(80.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('inhouse_earning'));
    }

    // ---- the coupon a caller made up --------------------------------------------------------------------------------------------------

    /**
     * Such a sale, waiting for its delivery, and what the shop is owed for it: what the platform was handed, and nothing where the made-up
     * amount left the total below zero or where the sale was a card's, which the shop took itself. Before, in the same order: 100, 100, 5000
     * and 5000.
     *
     * @return array<string, array{0: float, 1: string, 2: string, 3: float}> the coupon, how it was paid, who ships, what the shop is owed
     */
    public static function couponsMadeUpInThePlatformsName(): array
    {
        return [
            '25, cash on delivery, the platform ships' => [25, 'cash', 'inhouse_shipping', 75.0],
            '5000, cash on delivery, the platform ships' => [5000, 'cash', 'inhouse_shipping', 0.0],
            '5000, cash on delivery, the shop ships' => [5000, 'cash', 'sellerwise_shipping', 0.0],
            '5000, a card' => [5000, 'card', 'inhouse_shipping', 0.0],
        ];
    }

    #[DataProvider('couponsMadeUpInThePlatformsName')]
    public function test_a_coupon_made_up_in_the_platforms_name_pays_the_shop_nothing(
        float $worth,
        string $paidBy,
        string $shippingModel,
        float $owed,
    ): void {
        $this->whoeverShipsIs($shippingModel);
        $orderId = $this->soldInTheSellersApp(0, 'amount', $paidBy);
        $this->writtenWithACouponInThePlatformsName($orderId, $worth);
        Log::spy();

        $this->theShopReportsItDelivered($orderId);

        $this->assertWhatTheShopCanWithdrawIs($owed);
        $expense = DB::table('transactions')->sole();
        $this->assertSame(['seller', $worth], [$expense->paid_by, (float) $expense->amount], 'and the coupon stands against the shop');
        $whatTheLogSays = 'settlement.a_counter_sale_named_the_platform_as_the_bearer_of_its_coupon';
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $message === $whatTheLogSays && $context['order_id'] === $orderId,
        );
    }

    // ---- the journey -----------------------------------------------------------------------------------------------------------------

    /** Two of the 30 and two of the 20: 100 of goods, with the tax in their price. */
    private function soldAtTheVendorsTill(float $figure, string $kind): int
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::TILL_SELLER, 'f_name' => 'Shop']), 'seller');

        return $this->soldAtAPanelsTill(VendorPOSOrderController::class, $figure, $kind);
    }

    private function soldAtTheAdminsTill(float $figure, string $kind): int
    {
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Admin']), 'admin');

        return $this->soldAtAPanelsTill(AdminPOSOrderController::class, $figure, $kind);
    }

    /** @param class-string $till */
    private function soldAtAPanelsTill(string $till, float $figure, string $kind): int
    {
        $this->theCountersGoodsBelongToTheShopOf($till);
        $cartId = 'saved-customer-' . $this->customer->id;
        $line = fn (int $productId, float $price): array => [
            'id' => $productId, 'customerId' => $this->customer->id, 'customerOnHold' => false, 'quantity' => 2, 'price' => $price,
            'name' => 'Product ' . $productId, 'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
        ];
        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => [$line(1, 30), $line(2, 20), 'ext_discount' => $figure, 'ext_discount_type' => $kind],
        ]);

        app($till)->placeOrder(Request::create('/pos/place-order', 'POST', [
            'amount' => 100, 'type' => 'cash', 'fulfillment' => 'delivery', 'paid_amount' => 100,
        ]));

        return $this->theOneOrder();
    }

    private function soldInTheSellersApp(float $figure, string $kind, string $paidBy = 'cash'): int
    {
        $this->theCountersGoodsBelongToTheShopOf(SellerApiPOSController::class);
        $line = fn (int $productId, float $price): array => [
            'id' => $productId, 'quantity' => 2, 'price' => $price, 'discounted_price' => $price, 'discount' => 0, 'applied_tax_amount' => 0,
            'variant' => null, 'variation' => [], 'coupon_discount' => 0, 'extra_discount' => 0,
        ];

        $this->bySeller('api/v3/seller/pos/place-order', [
            'customer_id' => $this->customer->id, 'cart' => [], 'modified_cart' => [$line(1, 30), $line(2, 20)], 'fulfillment' => 'delivery',
            'payment_method' => $paidBy, 'paid_amount' => 100, 'extra_discount' => $figure, 'extra_discount_type' => $kind,
        ], [SellerApiPOSController::class, 'place_order']);

        return $this->theOneOrder();
    }

    /**
     * What the seller app's till wrote when its caller sent it a coupon: the code, the bearer and the amount as they came, and a total they
     * had been taken off. It is written onto the row and not posted, because rows like it are waiting for their delivery whatever the till
     * takes today.
     */
    private function writtenWithACouponInThePlatformsName(int $orderId, float $worth): void
    {
        DB::table('orders')->where('id', $orderId)->update([
            'coupon_code' => 'MADE-UP', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => 'inhouse',
            'discount_amount' => $worth, 'order_amount' => 100 - $worth,
        ]);
    }

    private function thePlatformDelivers(int $orderId): void
    {
        $request = Request::create('/admin/orders/status', 'POST', ['id' => $orderId, 'order_status' => 'delivered']);

        $this->app->call([$this->app->make(AdminOrderController::class), 'updateStatus'], ['request' => $request]);

        $this->assertSame('delivered', $this->totalAndStatusOf($orderId)[1]);
    }

    private function theShopReportsItDelivered(int $orderId): void
    {
        $this->bySeller(
            'api/v3/seller/orders/order-detail-status/' . $orderId,
            ['id' => $orderId, 'order_status' => 'delivered'],
            [SellerApiOrderController::class, 'order_detail_status'],
        );

        $this->assertSame('delivered', $this->totalAndStatusOf($orderId)[1]);
    }

    /** The shop asks for one hundredth more than that and is refused, then for exactly that and is paid out: the wallet is empty afterwards. */
    private function assertWhatTheShopCanWithdrawIs(float $amount): void
    {
        $this->assertSame(403, $this->theShopAsksFor($amount + 0.01), 'the shop could withdraw more than ' . $amount);

        if ($amount > 0) {
            $this->assertSame(200, $this->theShopAsksFor($amount), 'the shop could not withdraw the ' . $amount . ' it is owed');
        }
        $this->assertSame(['total_earning' => 0.0, 'pending_withdraw' => $amount], $this->wallet(self::TILL_SELLER));
    }

    /** @return int the status the withdrawal of the seller's app was answered with */
    private function theShopAsksFor(float $amount): int
    {
        return $this->bySeller(
            'api/v3/seller/balance-withdraw',
            ['amount' => $amount, 'withdraw_method_id' => self::PAYOUT_METHOD],
            [SellerController::class, 'withdraw_request'],
        );
    }

    /**
     * One request of the seller's app. The token middleware puts the seller it resolves on the request; this puts the same one there.
     *
     * @param array<string, mixed> $body
     * @param array{0: class-string, 1: string} $action
     */
    private function bySeller(string $uri, array $body, array $action): int
    {
        $request = Request::create('/' . $uri, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($body));
        $request['seller'] = Seller::findOrFail(self::TILL_SELLER);

        return $this->app->call([$this->app->make($action[0]), $action[1]], ['request' => $request])->getStatusCode();
    }

    // ---- the world -------------------------------------------------------------------------------------------------------------------

    private function nobodyHasEarnedAnythingYet(): void
    {
        DB::table('seller_wallets')->update(['total_earning' => 0]);
        DB::table('admin_wallets')->update(['inhouse_earning' => 0]);
    }

    private function whoeverShipsIs(string $shippingModel): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'shipping_method'], ['value' => $shippingModel]);
        Cache::flush();
        $this->useTaxIncludedPrices();
    }

    private function theOneOrder(): int
    {
        return (int) DB::table('orders')->where('order_type', 'POS')->sole()->id;
    }

    /** @return array{0: float, 1: string} */
    private function totalAndStatusOf(int $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)->sole();

        return [(float) $order->order_amount, $order->order_status];
    }
}

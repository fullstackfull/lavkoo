<?php

namespace Tests\Feature\Money;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Services\Admin\Reports\TransactionReportService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\OrderPipelineTestCase;
use Tests\Support\BuildsTheSettlementTables;

/**
 * The transaction report says what an order left the shop and what it left the platform. Goods of 100 with 5 of tax and 15 of delivery are sold by a shop, the
 * commission is 10, and nothing is on record about who paid for a discount, as on every order from before that was kept. The
 * two figures have to be what the delivery put in the books, and between them all the customer paid.
 */
class TheNetIncomeOfTheReportIsWhatTheWalletsGotTest extends OrderPipelineTestCase
{
    use BuildsTheSettlementTables;

    private const SELLER_ID = 7;
    private const GOODS = 100;
    private const TAX = 5;
    private const DELIVERY = 15;
    private const COMMISSION = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createTheSettlementTables();
        $this->makeCustomer(['id' => 1]);

        DB::table('sellers')->updateOrInsert(['id' => self::SELLER_ID], ['f_name' => 'Shop', 'status' => 'approved']);
        DB::table('shops')->updateOrInsert(['id' => 2], ['seller_id' => self::SELLER_ID, 'name' => 'A shop', 'author_type' => 'vendor']);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: float, 4: float, 5?: string}> payment, who ships, order, shop, platform, type of its coupon */
    public static function whatADeliveryLeavesEach(): array
    {
        $coupon = fn (string $bearer, float $discount = 20): array => [
            'coupon_code' => 'WELCOME', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => $bearer, 'discount_amount' => $discount,
        ];
        $freeDelivery = fn (string $bearer): array => ['is_shipping_free' => true, 'free_delivery_bearer' => $bearer, 'extra_discount' => self::DELIVERY];
        $cases = [];
        foreach (['cash_on_delivery', 'ssl_commerz'] as $payment) {
            $cases += [
                "{$payment}, the platform ships" => [$payment, 'inhouse_shipping', [], 95.0, 25.0],
                "{$payment}, the shop ships" => [$payment, 'sellerwise_shipping', [], 110.0, 10.0],
                "{$payment}, the platform ships and pays the coupon" => [$payment, 'inhouse_shipping', $coupon('inhouse'), 95.0, 5.0],
                "{$payment}, the shop ships and the platform pays the coupon" => [$payment, 'sellerwise_shipping', $coupon('inhouse'), 110.0, -10.0],
                "{$payment}, the platform ships and the shop pays the coupon" => [$payment, 'inhouse_shipping', $coupon('seller'), 75.0, 25.0],
                "{$payment}, the platform ships and pays a coupon of the delivery" => [
                    $payment, 'inhouse_shipping', $coupon('inhouse', self::DELIVERY), 95.0, 10.0, 'free_delivery',
                ],
                "{$payment}, the platform ships and the shop pays a coupon of the delivery" => [
                    $payment, 'inhouse_shipping', $coupon('seller', self::DELIVERY), 80.0, 25.0, 'free_delivery',
                ],
                "{$payment}, the platform ships for nothing and pays for it" => [$payment, 'inhouse_shipping', $freeDelivery('admin'), 95.0, 10.0],
                "{$payment}, the platform ships for nothing and the shop pays for it" => [$payment, 'inhouse_shipping', $freeDelivery('seller'), 80.0, 25.0],
                "{$payment}, the shop ships for nothing and the platform pays for it" => [$payment, 'sellerwise_shipping', $freeDelivery('admin'), 110.0, -5.0],
                "{$payment}, the shop ships for nothing and pays for it" => [$payment, 'sellerwise_shipping', $freeDelivery('seller'), 95.0, 10.0],
                "{$payment}, the platform ships to a customer somebody referred" => [$payment, 'inhouse_shipping', ['refer_and_earn_discount' => 12], 95.0, 13.0],
            ];
        }

        return $cases + [
            'the shop ships to a customer somebody referred' => ['ssl_commerz', 'sellerwise_shipping', ['refer_and_earn_discount' => 12], 110.0, -2.0],
        ];
    }

    #[DataProvider('whatADeliveryLeavesEach')]
    public function test_the_report_says_what_the_books_say(
        string $payment,
        string $shippedBy,
        array $order,
        float $shop,
        float $platform,
        string $couponType = 'discount_on_purchase',
    ): void {
        $paid = $this->deliver(payment: $payment, shippedBy: $shippedBy, order: $order, couponType: $couponType);

        $this->assertSame([$shop, $platform], [$this->whatTheShopGot(), $this->whatThePlatformKept()], 'the books');
        $this->assertSame($paid, $shop + $platform, 'the two have between them what the customer paid');

        $this->assertTheReportSays(shop: $shop, platform: $platform);
    }

    /** The books credit a shop that holds the customer's money with no referral discount, though they name it as paid by the platform. */
    #[DataProvider('moneyAShopCollectsItself')]
    public function test_a_shop_that_collected_the_money_is_shown_what_it_holds(string $payment): void
    {
        $paid = $this->deliver(payment: $payment, shippedBy: 'sellerwise_shipping', order: ['refer_and_earn_discount' => 12], couponType: '');

        $this->assertSame([$paid - self::COMMISSION, -2.0], [$this->whatTheShopGot(), $this->whatThePlatformKept()], 'the books');
        $this->assertTheReportSays(shop: $paid - self::COMMISSION, platform: -2.0);
    }

    /** @return array<string, array{0: string}> */
    public static function moneyAShopCollectsItself(): array
    {
        return ['cash' => ['cash_on_delivery'], 'a payment outside the platform' => ['offline_payment']];
    }

    /** Whoever sent the rider, the delivery is paid for once. */
    private function assertTheReportSays(float $shop, float $platform): void
    {
        foreach (['nobody' => null, 'the platform' => 0, 'the shop' => self::SELLER_ID] as $sender => $senderId) {
            $transactions = OrderTransaction::with('order')->get();
            $rider = $senderId === null ? null : (new DeliveryMan())->forceFill(['seller_id' => $senderId]);
            $transactions->first()->order->setRelation('deliveryMan', $rider);
            [$row] = array_values(app(TransactionReportService::class)->getOrderTransactionListFormatedData($transactions));

            $this->assertSame(
                [$shop, $platform],
                [(float) $row['vendor_net_income'], (float) $row['admin_net_income']],
                "the report of an order whose rider was sent by {$sender}",
            );
        }
    }

    /** @return float what the customer paid */
    private function deliver(string $payment, string $shippedBy, array $order, string $couponType): float
    {
        $order += ['discount_amount' => 0, 'extra_discount' => 0, 'is_shipping_free' => false, 'refer_and_earn_discount' => 0];
        $paid = self::GOODS + self::TAX + self::DELIVERY - $order['discount_amount'] - $order['extra_discount'] - $order['refer_and_earn_discount'];
        $this->insertOrder(id: 1, overrides: $order + [
            'seller_id' => self::SELLER_ID, 'seller_is' => 'seller', 'order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => $payment,
            'shipping_responsibility' => $shippedBy, 'shipping_cost' => self::DELIVERY, 'order_amount' => $paid, 'admin_commission' => self::COMMISSION,
            'total_tax_amount' => self::TAX,
        ]);
        DB::table('order_details')->insert([
            'order_id' => 1, 'product_id' => 1, 'seller_id' => self::SELLER_ID, 'qty' => 1, 'price' => self::GOODS, 'discount' => 0, 'tax' => self::TAX,
        ]);
        if (isset($order['coupon_code'])) {
            DB::table('coupons')->insert(['code' => $order['coupon_code'], 'coupon_type' => $couponType]);
        }
        if ($payment === 'ssl_commerz') {
            DB::table('order_transactions')->insert([
                'transaction_id' => 'txn-1', 'order_id' => 1, 'customer_id' => 1, 'seller_id' => self::SELLER_ID, 'shop_id' => 2, 'seller_is' => 'seller',
                'order_amount' => $paid, 'seller_amount' => $paid - self::COMMISSION, 'admin_commission' => self::COMMISSION, 'status' => 'pending',
            ]);
        }
        app(OrderRepositoryInterface::class)->manageWalletOnOrderStatusChange(order: Order::findOrFail(1), receivedBy: 'admin');

        return (float) $paid;
    }

    /** A shop that collected the cash itself holds it and owes the commission; every other sale is paid out to it with the commission off. */
    private function whatTheShopGot(): float
    {
        $wallet = DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->sole();
        $cash = (float) $wallet->collected_cash;

        return $wallet->total_earning + ($cash > 0 ? $cash - $wallet->commission_given : 0);
    }

    /** What it took, less the discounts it paid for, which stand as expenses and are off no column of the wallet. */
    private function whatThePlatformKept(): float
    {
        $wallet = DB::table('admin_wallets')->where('admin_id', 1)->sole();
        $discounts = DB::table('transactions')->whereIn('payment_for', ['coupon_discount', 'referral_discount'])->where('paid_by', 'admin')->sum('amount');

        return $wallet->commission_earned + $wallet->delivery_charge_earned - $discounts;
    }
}

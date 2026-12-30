<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;

/**
 * A customer paid for one basket at two gateways, and both answer at the same instant, each in its own process: the basket is ordered once, and the payment
 * that came second is told why it has no order.
 *
 * Needs a real MySQL or MariaDB: the lines of the basket are what the two wait on, and SQLite holds no line.
 */
class TwoPaymentsForOneBasketConcurrencyTest extends ApiAddressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
    }

    public function test_two_gateways_that_answer_at_once_for_one_basket_make_one_order(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart(callerId: $customer->id, stock: 10);
        $addressId = $this->makeLegacyAddress(customerId: $customer->id)->id;
        request()->merge(['user' => $customer]);
        request()->setUserResolver(static fn () => $customer);
        $basket = BasketAPaymentStartedWith::toKeep(
            groups: OrderManager::processOrderGenerateData(data: ['requestObj' => request()]), charged: 100, shippingAddressId: $addressId, billingAddressId: $addressId,
        );
        $payments = array_map(static function (string $gateway) use ($customer, $addressId, $basket): array {
            DB::table('payment_requests')->insert([
                'id' => $id = (string) Str::uuid(), 'payment_method' => $gateway, 'transaction_id' => 'TXN-' . $gateway, 'payment_amount' => 100,
                'currency_code' => 'SAR', 'is_paid' => 1, 'created_at' => now(), 'updated_at' => now(),
                'additional_data' => json_encode([
                    'payment_mode' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0, 'is_guest_in_order' => 0, 'address_id' => $addressId,
                    'billing_address_id' => $addressId, 'order_note' => null, 'coupon_code' => null, BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS => $basket,
                ]),
            ]);

            return ['payment' => $id];
        }, ['paytabs', 'stripe']);

        $reports = ConcurrentRunner::run('paid_settlement.settle_a_kept_basket', $payments);

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the answers came at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "answer {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
        $this->assertSame(1, DB::table('orders')->count(), 'one basket, one order');
        $this->assertSame(9, (int) DB::table('products')->where('id', 1)->value('current_stock'));
        $this->assertEqualsCanonicalizing([null, PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY], array_column($reports, 'result'));
        $this->assertSame(0, DB::table('carts')->count());
    }
}

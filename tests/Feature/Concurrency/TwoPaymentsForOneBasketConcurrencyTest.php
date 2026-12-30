<?php

namespace Tests\Feature\Concurrency;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\PaymentFollowUp;
use App\Models\User;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;

/**
 * A customer paid for one basket at two gateways, and both answer at the same instant, each in its own process: the basket is ordered once, and the payment
 * that came second is told why it has no order. And one payment that the gateway took twice, both answers at the same instant.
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
        [$customer, $addressId, $basket] = $this->aBasket();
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

    public function test_two_transactions_of_one_payment_at_once_make_one_order_and_nobody_reads_that_it_failed(): void
    {
        Schema::dropIfExists('payment_follow_ups');
        Schema::dropIfExists('gateway_confirmations');
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        (require database_path('migrations/2026_11_23_100001_create_gateway_confirmations_table.php'))->up();
        [$customer, $addressId, $basket] = $this->aBasket();
        DB::table('payment_requests')->insert([
            'id' => $id = (string) Str::uuid(), 'payment_method' => 'paytabs', 'payment_amount' => 100, 'currency_code' => 'SAR', 'is_paid' => 0,
            'success_hook' => 'digital_payment_success', 'created_at' => now(), 'updated_at' => now(),
            'additional_data' => json_encode([
                'payment_mode' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0, 'is_guest_in_order' => 0, 'address_id' => $addressId,
                'billing_address_id' => $addressId, 'order_note' => null, 'coupon_code' => null, BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS => $basket,
            ]),
        ]);

        $reports = ConcurrentRunner::run('paid_settlement.conclude_a_return', [['payment' => $id, 'reference' => 'T-1'], ['payment' => $id, 'reference' => 'T-2']]);

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the returns came at the same time');
        $this->assertSame(['success', 'success'], array_column($reports, 'result'), json_encode($reports));
        $order = DB::table('orders')->sole();
        $case = PaymentFollowUp::query()->openCases()->sole();
        $this->assertSame([PaymentFollowUp::TWICE, $order->transaction_ref === 'T-1' ? 'T-2' : 'T-1', 100.0], [$case->state, $case->second_reference, $case->second_amount]);
        Schema::drop('payment_follow_ups');
        Schema::drop('gateway_confirmations');
    }

    /** @return array{User, int, array<string, mixed>} */
    private function aBasket(): array
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart(callerId: $customer->id, stock: 10);
        $addressId = $this->makeLegacyAddress(customerId: $customer->id)->id;
        request()->merge(['user' => $customer]);
        request()->setUserResolver(static fn () => $customer);

        return [$customer, $addressId, BasketAPaymentStartedWith::toKeep(
            groups: OrderManager::processOrderGenerateData(data: ['requestObj' => request()]), charged: 100, shippingAddressId: $addressId, billingAddressId: $addressId,
        )];
    }
}

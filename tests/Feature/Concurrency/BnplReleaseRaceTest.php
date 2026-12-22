<?php

namespace Tests\Feature\Concurrency;

use App\Models\BnplPaymentAttempt;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\DrivesABnplPayment;

/**
 * One authorised promise delivered by six processes at the same instant, over the real address and into the real order hook: one order,
 * and the stock taken once (D2-09, second criterion).
 *
 * Needs a real MySQL or MariaDB: the claim is a row lock and a conditional statement, and SQLite in memory is private to one process.
 */
class BnplReleaseRaceTest extends ApiAddressTestCase
{
    use DrivesABnplPayment;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->createOrderPipelineTables();
        $this->buildBnplSchema();
        $this->useTaxIncludedPrices();
    }

    public function test_six_simultaneous_deliveries_of_one_promise_build_one_order(): void
    {
        $attempt = $this->anAttemptAtABasket();

        $answers = $this->deliveredAtOnce($attempt, processes: 6);

        $this->assertSame(array_fill(0, 6, 200), array_column($answers, 'status'));
        $this->assertCount(1, array_filter($answers, static fn (array $answer): bool => $answer['body']['released'] === true), 'one of the six marked it paid');
        $this->assertOneOrderFor($attempt);
    }

    /**
     * The gap between the two marks, met by everybody at once: the payment is marked paid, the process that marked it is gone, and its hook
     * never began. Every delivery may pick it up, and one does.
     */
    public function test_a_release_that_stopped_before_its_order_is_picked_up_by_one_of_six(): void
    {
        $attempt = $this->anAttemptAtABasket();
        $attempt->update([
            'status' => 'authorised', 'released_at' => now(),
            'authorised_amount' => $attempt->requested_amount, 'authorised_currency' => $attempt->requested_currency,
        ]);
        DB::table('payment_requests')->where('id', $attempt->payment_request_id)->update(['is_paid' => 1, 'transaction_id' => $attempt->provider_reference]);

        $answers = $this->deliveredAtOnce($attempt, processes: 6);

        $this->assertSame([], array_filter($answers, static fn (array $answer): bool => $answer['body']['released'] === true), 'it had been claimed before');
        $this->assertOneOrderFor($attempt);
    }

    private function anAttemptAtABasket(): BnplPaymentAttempt
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart(callerId: $customer->id, stock: 10);
        $addressId = (int) $this->makeLegacyAddress(customerId: $customer->id)->id;

        return $this->anAttempt(overrides: [
            'storefront_country' => 'SA',
            'requested_amount' => '100.00',
            'requested_currency' => 'SAR',
            'payment_request_id' => $this->aPaymentRow([
                'payment_amount' => '100.00',
                'currency_code' => 'SAR',
                'success_hook' => 'digital_payment_success',
                'additional_data' => json_encode([
                    'payment_mode' => 'web', 'customer_id' => $customer->id, 'is_guest' => 0, 'is_guest_in_order' => 0,
                    'address_id' => $addressId, 'billing_address_id' => $addressId, 'order_note' => null, 'coupon_code' => null,
                ]),
            ]),
        ]);
    }

    /** @return list<array{status: int, body: array<string, mixed>}> */
    private function deliveredAtOnce(BnplPaymentAttempt $attempt, int $processes): array
    {
        $reports = ConcurrentRunner::run('bnpl.deliver', array_fill(0, $processes, ['attempt' => $attempt->id]));

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the deliveries ran at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "delivery {$index} let an exception escape: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        return array_column($reports, 'result');
    }

    private function assertOneOrderFor(BnplPaymentAttempt $attempt): void
    {
        $attempt->refresh();

        $this->assertNull($attempt->hook_error);
        $this->assertNotNull($attempt->hook_completed_at);
        $this->assertSame(1, $attempt->hook_attempts, 'one of them ran the hook and the others left it alone');

        $order = DB::table('orders')->get()->sole();
        $this->assertSame([$attempt->provider_reference, 'tabby', 'paid'], [$order->transaction_ref, $order->payment_method, $order->payment_status]);
        $this->assertSame(1, (int) DB::table('order_details')->sum('qty'));
        $this->assertSame(9, (int) DB::table('products')->where('id', 1)->value('current_stock'), 'and the stock was taken once');
    }
}

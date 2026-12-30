<?php

namespace Tests\Feature\Analytics;

use App\Models\PaymentRequest;
use App\Services\Analytics\Analytics;
use Mockery;
use Tests\TestCase;

/** Every payment a gateway refused was kept under the gateway `unknown`, for nothing and in no currency, because the row it is told of was cast to an array. */
class AFailedPaymentIsRecordedAgainstItsGatewayTest extends TestCase
{
    public function test_the_gateway_the_sum_and_the_order_are_the_payments_own(): void
    {
        $analytics = Mockery::mock(Analytics::class);
        $analytics->shouldReceive('paymentAttempted')->once()->with('paymera', 'failed', 25.0, 1007, 'declined', 'SYP');
        $analytics->shouldReceive('flush')->once();
        $this->app->instance(Analytics::class, $analytics);

        $payment = (new PaymentRequest())->forceFill([
            'payment_method' => 'paymera', 'payment_amount' => 25, 'currency_code' => 'SYP', 'additional_data' => json_encode(['order_id' => 1007]), 'failure_reason' => 'declined',
        ]);

        digital_payment_fail($payment);
    }

    public function test_an_array_is_read_as_it_always_was(): void
    {
        $analytics = Mockery::mock(Analytics::class);
        $analytics->shouldReceive('paymentAttempted')->once()->with('paymob', 'failed', 40.0, null, 'declined_or_abandoned', null);
        $analytics->shouldReceive('flush')->once();
        $this->app->instance(Analytics::class, $analytics);

        digital_payment_fail(['payment_method' => 'paymob', 'payment_amount' => 40]);
    }
}

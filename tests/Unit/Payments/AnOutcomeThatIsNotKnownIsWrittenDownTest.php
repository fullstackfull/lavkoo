<?php

namespace Tests\Unit\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\GatewayReturnLog;
use App\Services\Payments\GatewayTransactionState;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** An outcome nobody knows leaves the payment open, and what a person needs to look it up is written down once (D2-11). */
class AnOutcomeThatIsNotKnownIsWrittenDownTest extends TestCase
{
    private PaymentRequest $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payment = (new PaymentRequest())->forceFill(['id' => '7f0c9f3e-3c1b-4a55-9a53-0a8f4b3d2c11']);
        Log::spy();
    }

    public function test_an_unknown_outcome_is_written_down_with_the_payment_and_the_gateways_reference(): void
    {
        GatewayReturnLog::leftOpen(gateway: 'bkash', payment: $this->payment, state: GatewayTransactionState::unknown(), reference: 'TR0011', status: 'Initiated');

        Log::shouldHaveReceived('warning')->with('gateway.outcome_is_not_known', [
            'gateway' => 'bkash', 'payment' => $this->payment->id, 'reference' => 'TR0011', 'status' => 'Initiated',
        ])->once();
    }

    public function test_an_outcome_that_is_known_is_not(): void
    {
        $paid = GatewayTransactionState::paid(reference: 'TR0011', minorUnits: 10000, currency: 'BDT', merchantReference: $this->payment->id);
        $refused = GatewayTransactionState::refused(reference: 'TR0011', merchantReference: $this->payment->id);

        foreach ([$paid, $refused] as $state) {
            GatewayReturnLog::leftOpen(gateway: 'bkash', payment: $this->payment, state: $state, reference: 'TR0011', status: 'Completed');
        }

        Log::shouldNotHaveReceived('warning');
    }

    /** Part of it comes with a request, and a request can be as long as its sender likes. */
    public function test_no_more_is_written_down_than_a_reference_is_long(): void
    {
        $long = str_repeat('9', 5000);
        $kept = str_repeat('9', 100) . '...';

        GatewayReturnLog::leftOpen(gateway: 'bkash', payment: $this->payment, state: GatewayTransactionState::unknown(), reference: $long, status: $long);
        GatewayReturnLog::doesNotHold(gateway: 'paytm', payment: $this->payment, reference: $long);

        Log::shouldHaveReceived('warning')->with('gateway.outcome_is_not_known', [
            'gateway' => 'bkash', 'payment' => $this->payment->id, 'reference' => $kept, 'status' => $kept,
        ])->once();
        Log::shouldHaveReceived('warning')->with('paytm.return_does_not_hold', ['payment' => $this->payment->id, 'reference' => $kept])->once();
    }
}

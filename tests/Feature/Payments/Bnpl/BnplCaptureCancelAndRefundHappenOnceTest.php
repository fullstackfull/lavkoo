<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplSettlement;
use Tests\Support\BuildsBnplSchema;
use Tests\TestCase;

/**
 * Capture, cancel and partial refund of a buy-now-pay-later promise: recorded per attempt, and idempotent (D2-09, third criterion).
 *
 * The criterion's two words are "recorded" and "idempotent", and this file proves each of them against the real tables rather
 * than against a service's own bookkeeping:
 *
 *  - **recorded**: every operation leaves a row naming what it moved, in which currency, who asked and what the provider
 *    answered, and the attempt's running totals always equal the sum of those rows;
 *  - **idempotent**: the SAME operation asked twice moves money once, and the second call reports that it moved nothing --
 *    which a caller has to be able to tell apart from success, or it would tell a customer a refund had settled while the
 *    first request was still in flight.
 *
 * The idempotency is a unique key in the database, so the proof has to be that the PROVIDER was asked once -- not that a
 * service returned early. {@see ABnplProviderDouble::timesAsked()} is how that is read.
 *
 * The invariants, both directions: a capture may not exceed what was authorised, in parts or at once; a refund may not
 * exceed what was captured; a cancel is only possible before any capture, and only once.
 */
class BnplCaptureCancelAndRefundHappenOnceTest extends TestCase
{
    use BuildsBnplSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();

        // The path exists in this test. Shipped configuration is `off`, and BnplShipsClosedTest is what pins that.
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
    }

    /** An attempt the provider has already authorised, for 100.000 in a three-decimal currency. */
    private function anAuthorisedAttempt(string $amount = '100.000', string $currency = 'KWD'): BnplPaymentAttempt
    {
        return BnplPaymentAttempt::query()->create([
            'provider' => 'tabby',
            'payment_request_id' => (string) \Illuminate\Support\Str::uuid(),
            'external_identifier' => 'ext-' . bin2hex(random_bytes(6)),
            'provider_reference' => 'prov-' . bin2hex(random_bytes(6)),
            'storefront_country' => 'KW',
            'requested_amount' => $amount,
            'requested_currency' => $currency,
            'authorised_amount' => $amount,
            'authorised_currency' => $currency,
            'captured_amount' => '0',
            'refunded_amount' => '0',
            'status' => AttemptStatus::Authorised->value,
            'mode' => 'test',
            'authorised_at' => now(),
        ]);
    }

    private function settlement(): BnplSettlement
    {
        return app(BnplSettlement::class);
    }

    public function test_the_same_capture_asked_twice_takes_the_money_once(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Captured,
            providerReference: 'cap-1',
        ));

        $first = $this->settlement()->capture($attempt, $provider, '40.000', 'the-same-key');
        $second = $this->settlement()->capture($attempt->refresh(), $provider, '40.000', 'the-same-key');

        $this->assertTrue($first->moved, 'the first capture moves the money');
        $this->assertFalse($second->moved, 'the second does not');
        $this->assertTrue($second->wasAlreadyAsked, 'and it says why, so a caller does not read it as a settlement');

        $this->assertSame(1, $provider->timesAsked('capture'), 'THE PROVIDER WAS ASKED ONCE: the guarantee is the unique key, not an early return');
        $this->assertSame('40.000', $attempt->refresh()->captured_amount);
        $this->assertSame(1, BnplAttemptOperation::query()->where('operation', Operation::Capture->value)->count());
    }

    public function test_two_different_captures_are_two_operations_and_the_parts_add_up(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Captured,
            providerReference: 'cap-a',
        ));

        $this->settlement()->capture($attempt, $provider, '30.000', 'first-shipment');
        $this->assertSame(AttemptStatus::PartlyCaptured, $attempt->refresh()->statusEnum(), 'part of the promise is taken');

        $provider->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'cap-b'));
        $this->settlement()->capture($attempt->refresh(), $provider, '70.000', 'second-shipment');

        $attempt->refresh();
        $this->assertSame('100.000', $attempt->captured_amount);
        $this->assertSame(AttemptStatus::Captured, $attempt->statusEnum(), 'the whole promise is now taken');
        $this->assertSame('0.000', $attempt->capturableRemainder());
        $this->assertSame(2, $provider->timesAsked('capture'));

        // The totals and the rows have to agree, and one of them is the writer: this is where a drift would show.
        $this->assertSame(
            $attempt->captured_amount,
            $attempt->settledTotalOf(Operation::Capture),
            'the attempt total equals the sum of its own settled capture rows',
        );
    }

    public function test_a_capture_cannot_take_more_than_was_authorised_in_one_go_or_in_parts(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured));

        $atOnce = $this->settlement()->capture($attempt, $provider, '100.001', 'too-much-at-once');
        $this->assertFalse($atOnce->moved);
        $this->assertSame(BnplOperationResult::MORE_THAN_AUTHORISED, $atOnce->refusal);
        $this->assertSame(0, $provider->timesAsked('capture'), 'the provider is not even asked');

        $this->settlement()->capture($attempt->refresh(), $provider, '60.000', 'the-first-part');
        $inParts = $this->settlement()->capture($attempt->refresh(), $provider, '40.001', 'the-part-too-far');

        $this->assertFalse($inParts->moved);
        $this->assertSame(BnplOperationResult::MORE_THAN_AUTHORISED, $inParts->refusal);
        $this->assertSame('60.000', $attempt->refresh()->captured_amount, 'and nothing was taken by the refusal');
    }

    public function test_a_partial_refund_is_recorded_and_cannot_exceed_what_was_captured(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'cap-1'));
        $this->settlement()->capture($attempt, $provider, '50.000', 'shipped-half');

        $provider->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'ref-1'));
        $part = $this->settlement()->refund($attempt->refresh(), $provider, '20.000', 'returned-one-item', reason: 'one item came back');

        $this->assertTrue($part->moved);
        $this->assertSame('20.000', $attempt->refresh()->refunded_amount);
        $this->assertSame('30.000', $attempt->refundableRemainder());
        $this->assertSame('one item came back', $part->operation->reason, 'the reason an operator typed is recorded against the operation');

        $provider->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'ref-2'));
        $tooMuch = $this->settlement()->refund($attempt->refresh(), $provider, '30.001', 'more-than-arrived');

        $this->assertFalse($tooMuch->moved);
        $this->assertSame(BnplOperationResult::MORE_THAN_CAPTURED, $tooMuch->refusal, 'only money that actually arrived can be sent back');
        $this->assertSame('20.000', $attempt->refresh()->refunded_amount);
    }

    public function test_a_refund_leaves_the_attempt_captured_rather_than_undoing_the_capture(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'cap-1'));
        $this->settlement()->capture($attempt, $provider, '100.000', 'shipped-everything');

        $provider->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'ref-1'));
        $this->settlement()->refund($attempt->refresh(), $provider, '100.000', 'the-whole-lot-came-back');

        $attempt->refresh();
        $this->assertSame(AttemptStatus::Captured, $attempt->statusEnum(), 'a fully refunded capture is not a capture that never happened');
        $this->assertSame('100.000', $attempt->captured_amount);
        $this->assertSame('100.000', $attempt->refunded_amount);
    }

    public function test_nothing_can_be_refunded_before_anything_is_captured(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = new ABnplProviderDouble();

        $result = $this->settlement()->refund($attempt, $provider, '10.000', 'nothing-arrived-yet');

        $this->assertFalse($result->moved);
        $this->assertSame(BnplOperationResult::NOTHING_CAPTURED_TO_REFUND, $result->refusal);
        $this->assertSame(0, $provider->timesAsked('refund'));
    }

    public function test_a_cancel_gives_up_the_promise_once(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Cancelled, providerReference: 'can-1'));

        $first = $this->settlement()->cancel($attempt, $provider, 'customer-walked-away');
        $this->assertTrue($first->moved);
        $this->assertSame(AttemptStatus::Cancelled, $attempt->refresh()->statusEnum());

        $again = $this->settlement()->cancel($attempt->refresh(), $provider, 'a-second-try');
        $this->assertFalse($again->moved);
        $this->assertSame(BnplOperationResult::NOTHING_TO_GIVE_UP, $again->refusal, 'a cancelled promise cannot be cancelled again');
        $this->assertSame(1, $provider->timesAsked('cancel'));
    }

    public function test_after_a_partial_capture_a_cancel_gives_up_the_rest_and_the_money_that_was_taken_stays(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswerTo('capture', new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'cap-1'))
            ->willAnswerTo('cancel', new BnplProviderOutcome(status: AttemptStatus::Cancelled, providerReference: 'can-1'))
            ->willAnswerTo('refund', new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'ref-1'));
        $this->settlement()->capture($attempt, $provider, '30.000', 'part-shipped');

        $this->assertTrue($this->settlement()->cancel($attempt->refresh(), $provider, 'the-rest-is-not-shipped')->moved);

        $this->assertSame([AttemptStatus::PartlyCaptured, '30.000'], [$attempt->refresh()->statusEnum(), $attempt->captured_amount]);
        $this->assertSame(['0.000', '30.000'], [$attempt->capturableRemainder(), $attempt->refundableRemainder()]);
        $this->assertSame(BnplOperationResult::NOT_CAPTURABLE, $this->settlement()->capture($attempt, $provider, '1.000', 'one-more')->refusal);
        $this->assertSame(BnplOperationResult::NOTHING_TO_GIVE_UP, $this->settlement()->cancel($attempt, $provider, 'once-more')->refusal);
        $this->assertSame([1, 1], [$provider->timesAsked('capture'), $provider->timesAsked('cancel')]);
        $this->assertTrue($this->settlement()->refund($attempt, $provider, '30.000', 'sent-back')->moved, 'and what was taken can still go back');
        $this->assertSame([0, 0], [BnplPaymentAttempt::query()->capturable()->count(), BnplPaymentAttempt::query()->standing()->count()]);
    }

    public function test_a_promise_that_was_taken_in_full_cannot_be_cancelled_because_a_cancel_is_not_a_refund(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'cap-1'));
        $this->settlement()->capture($attempt, $provider, '100.000', 'all-shipped');

        $result = $this->settlement()->cancel($attempt->refresh(), $provider, 'try-to-cancel-after-taking-money');

        $this->assertFalse($result->moved);
        $this->assertSame(BnplOperationResult::NOTHING_TO_GIVE_UP, $result->refusal);
        $this->assertSame(0, $provider->timesAsked('cancel'), 'money that has arrived goes back as a refund, with its own record');
    }

    public function test_a_provider_refusal_is_recorded_against_the_operation_and_moves_no_total(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = (new ABnplProviderDouble())->willAnswer(
            BnplProviderOutcome::failed('provider_said_no', 'The authorisation has lapsed.'),
        );

        $result = $this->settlement()->capture($attempt, $provider, '10.000', 'a-capture-the-provider-refuses');

        $this->assertFalse($result->moved);
        $this->assertSame('provider_said_no', $result->refusal);
        $this->assertSame(BnplAttemptOperation::FAILED, $result->operation->state, 'a refusal is an answer, and it is recorded');
        $this->assertSame('The authorisation has lapsed.', $result->operation->last_error_message);
        $this->assertSame('0.000', $attempt->refresh()->captured_amount, 'and it moves no total');
    }

    public function test_an_operation_with_no_idempotency_key_is_refused_rather_than_made_unique_for_us(): void
    {
        $attempt = $this->anAuthorisedAttempt();
        $provider = new ABnplProviderDouble();

        $result = $this->settlement()->capture($attempt, $provider, '10.000', '  ');

        $this->assertFalse($result->moved);
        $this->assertSame(BnplOperationResult::NO_IDEMPOTENCY_KEY, $result->refusal);
        $this->assertSame(0, $provider->timesAsked('capture'));
    }
}

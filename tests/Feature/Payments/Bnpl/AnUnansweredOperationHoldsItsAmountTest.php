<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplSettlement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * An operation the provider was asked for and has not answered HOLDS its amount (D2-09, third criterion).
 *
 * The provider is asked outside every transaction, so between the question and the answer there is a window in which the attempt's
 * totals have not moved and the money may have. Everything here is about that window: what a second operation may ask for while it
 * is open, what a cancel may do while a capture is in it, and what closes it. The same two requests are raced from separate
 * processes on a real engine by `tests/Feature/Concurrency/BnplOperationsRaceTest`.
 */
class AnUnansweredOperationHoldsItsAmountTest extends TestCase
{
    use DrivesABnplPayment;

    private ABnplProviderDouble $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
        $this->buyNowPayLaterIsPrepared();
        $this->provider = $this->aProvider()->willAnswer($this->done());
    }

    private function settlement(): BnplSettlement
    {
        return app(BnplSettlement::class);
    }

    public function test_a_second_capture_is_measured_against_what_the_first_may_already_have_taken(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $second = null;
        $this->provider->whileTheNextIsHeld(function () use ($attempt, &$second): void {
            $second = $this->settlement()->capture($attempt->fresh(), $this->provider, '60.000', 'the-second-shipment');
        });

        $first = $this->settlement()->capture($attempt, $this->provider, '60.000', 'the-first-shipment');

        $this->assertTrue($first->moved);
        $this->assertSame(BnplOperationResult::MORE_THAN_AUTHORISED, $second->refusal, 'sixty of a hundred was already being asked for');
        $this->assertSame(1, $this->provider->timesAsked('capture'), 'and the provider was never asked for the second sixty');
        $this->assertSame('60.000', $attempt->refresh()->captured_amount);
        $this->assertSame('40.000', $attempt->capturableRemainder());
    }

    public function test_captures_that_fit_together_are_both_taken(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $second = null;
        $this->provider->whileTheNextIsHeld(function () use ($attempt, &$second): void {
            $second = $this->settlement()->capture($attempt->fresh(), $this->provider, '40.000', 'the-second-shipment');
        });

        $this->assertTrue($this->settlement()->capture($attempt, $this->provider, '60.000', 'the-first-shipment')->moved);
        $this->assertTrue($second->moved, 'a hold is on its own amount and on nothing else');
        $this->assertSame('100.000', $attempt->refresh()->captured_amount);
        $this->assertSame(AttemptStatus::Captured, $attempt->statusEnum());
    }

    public function test_a_second_refund_is_measured_against_what_the_first_may_already_have_sent(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->settlement()->capture($attempt, $this->provider, '50.000', 'shipped-half');
        $second = null;
        $this->provider->whileTheNextIsHeld(function () use ($attempt, &$second): void {
            $second = $this->settlement()->refund($attempt->fresh(), $this->provider, '30.000', 'the-second-return');
        });

        $first = $this->settlement()->refund($attempt, $this->provider, '30.000', 'the-first-return');

        $this->assertTrue($first->moved);
        $this->assertSame(BnplOperationResult::MORE_THAN_CAPTURED, $second->refusal);
        $this->assertSame(1, $this->provider->timesAsked('refund'));
        $this->assertSame('30.000', $attempt->refresh()->refunded_amount);
        $this->assertSame('20.000', $attempt->refundableRemainder());
    }

    public function test_a_lost_answer_is_neither_done_nor_refused_and_goes_on_holding(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willNotAnswer('capture');
        $log = Log::spy();

        $lost = $this->settlement()->capture($attempt, $this->provider, '70.000', 'the-lost-one', requestedBy: 4, requestedByType: 'admin');

        $this->assertTrue($lost->isUnanswered);
        $this->assertFalse($lost->moved);
        $this->assertNull($lost->refusal, 'nobody refused: a caller that read this as a no would ask for the money twice');
        $this->assertSame(BnplAttemptOperation::REQUESTED, $lost->operation->refresh()->state);
        $this->assertSame('0.000', $attempt->refresh()->captured_amount, 'nothing is counted as taken');
        $this->assertSame('70.000', $attempt->heldTotalOf(Operation::Capture));
        $this->assertSame('30.000', $attempt->capturableRemainder(), 'and nothing it may have taken is offered again');

        $log->shouldHaveReceived('error')->once()->withArgs(
            static fn (string $event, array $context): bool => $event === 'bnpl.an_operation_was_asked_and_not_answered'
                && !str_contains(json_encode($context), ABnplProviderDouble::A_PERSONS_DETAIL),
        );
    }

    public function test_an_answer_that_has_not_decided_holds_as_a_lost_one_does(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willAnswer(new BnplProviderOutcome(status: AttemptStatus::Pending, providerReference: 'cap-being-worked-on'));

        $result = $this->settlement()->capture($attempt, $this->provider, '70.000', 'the-slow-one');

        $this->assertTrue($result->isUnanswered, 'the provider has the request and has not finished with it');
        $this->assertSame(BnplAttemptOperation::REQUESTED, $result->operation->refresh()->state);
        $this->assertSame('cap-being-worked-on', $result->operation->provider_reference, 'what it did tell us is kept');
        $this->assertSame('30.000', $attempt->refresh()->capturableRemainder());
    }

    public function test_the_hold_ends_with_the_answer_whichever_answer_it_is(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willNotAnswer('capture');
        $refused = $this->settlement()->capture($attempt, $this->provider, '70.000', 'the-one-that-never-arrived')->operation;
        $done = $this->settlement()->capture($attempt, $this->provider, '30.000', 'the-one-that-did')->operation;
        $this->assertSame('0.000', $attempt->refresh()->capturableRemainder());

        $this->settlement()->recordAnswer($refused, BnplProviderOutcome::failed('no_such_capture', 'The provider has no record of it.'));
        $this->assertSame('70.000', $attempt->refresh()->capturableRemainder(), 'a no gives the amount back');

        $this->assertTrue($this->settlement()->recordAnswer($done, $this->done(reference: 'cap-found'))->moved);
        $attempt->refresh();
        $this->assertSame('30.000', $attempt->captured_amount, 'a yes moves it into the total');
        $this->assertSame('70.000', $attempt->capturableRemainder());
        $this->assertSame($attempt->captured_amount, $attempt->settledTotalOf(Operation::Capture));
    }

    public function test_an_operation_is_settled_once_however_many_bring_its_answer(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->whileTheNextIsHeld(function (): void {
            // The sweep asked meanwhile, and was told first.
            $this->settlement()->recordAnswer(BnplAttemptOperation::query()->sole(), $this->done(reference: 'cap-1'));
        });

        $late = $this->settlement()->capture($attempt, $this->provider, '40.000', 'answered-twice');

        $this->assertFalse($late->moved);
        $this->assertTrue($late->wasAlreadyAsked);
        $this->assertSame('40.000', $attempt->refresh()->captured_amount, 'forty was captured, not eighty');
    }

    public function test_a_replay_is_told_about_its_own_request_and_not_that_there_is_too_little_left(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willNotAnswer('capture');
        $first = $this->settlement()->capture($attempt, $this->provider, '70.000', 'pressed-twice');

        $again = $this->settlement()->capture($attempt, $this->provider, '70.000', 'pressed-twice');

        $this->assertTrue($again->wasAlreadyAsked);
        $this->assertNull($again->refusal);
        $this->assertTrue($again->operation->is($first->operation));
        $this->assertSame(1, $this->provider->timesAsked('capture'));
    }

    public function test_a_promise_is_not_given_up_while_a_capture_of_it_may_have_gone_through(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willNotAnswer('capture');
        $capture = $this->settlement()->capture($attempt, $this->provider, '10.000', 'the-lost-one')->operation;

        $cancel = $this->settlement()->cancel($attempt, $this->provider, 'the-customer-changed-their-mind');

        $this->assertSame(BnplOperationResult::CAPTURE_UNANSWERED, $cancel->refusal);
        $this->assertSame(0, $this->provider->timesAsked('cancel'));

        // Once the provider says the capture never happened, there is nothing in the way.
        $this->settlement()->recordAnswer($capture, BnplProviderOutcome::failed('no_such_capture', 'The provider has no record of it.'));
        $this->provider->willAnswer($this->done(AttemptStatus::Cancelled));
        $this->assertTrue($this->settlement()->cancel($attempt, $this->provider, 'the-customer-changed-their-mind')->moved);
        $this->assertSame(AttemptStatus::Cancelled, $attempt->refresh()->statusEnum());
    }

    public function test_nothing_is_captured_from_a_promise_that_may_already_have_been_given_up(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willNotAnswer('cancel');
        $this->assertTrue($this->settlement()->cancel($attempt, $this->provider, 'the-first-cancel')->isUnanswered);

        $this->assertSame(BnplOperationResult::CANCEL_UNANSWERED, $this->settlement()->capture($attempt, $this->provider, '10.000', 'ship-anyway')->refusal);
        $this->assertSame(BnplOperationResult::CANCEL_UNANSWERED, $this->settlement()->cancel($attempt, $this->provider, 'the-second-cancel')->refusal);
        $this->assertSame(['cancel'], array_column($this->provider->calls, 'operation'), 'the provider was asked one thing, once');
        $this->assertSame(AttemptStatus::Authorised, $attempt->refresh()->statusEnum(), 'the promise stands until the provider says otherwise');
    }

    /** A provider that says neither "done" nor "no" about THIS question has not answered it, whatever else it says. */
    #[DataProvider('answersToAnotherQuestion')]
    public function test_an_answer_to_another_question_settles_nothing(string $method, AttemptStatus $answer): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willAnswer($this->done($answer));

        $result = $method === 'cancel'
            ? $this->settlement()->cancel($attempt, $this->provider, 'a-key')
            : $this->settlement()->capture($attempt, $this->provider, '100.000', 'a-key');

        $this->assertTrue($result->isUnanswered);
        $this->assertSame(AttemptStatus::Authorised, $attempt->refresh()->statusEnum());
        $this->assertSame('0.000', $attempt->captured_amount);
    }

    /** @return array<string, array{0: string, 1: AttemptStatus}> */
    public static function answersToAnotherQuestion(): array
    {
        return [
            'a capture answered with "cancelled"' => ['capture', AttemptStatus::Cancelled],
            'a capture answered with "still authorised"' => ['capture', AttemptStatus::Authorised],
            'a capture answered with "lapsed"' => ['capture', AttemptStatus::Expired],
            'a cancel answered with "still authorised"' => ['cancel', AttemptStatus::Authorised],
            'a cancel answered with "captured"' => ['cancel', AttemptStatus::Captured],
        ];
    }

    #[DataProvider('amountsNoOperationCanMove')]
    public function test_an_amount_no_operation_can_move_is_refused_before_anything_is_written(string $amount, string $currency, string $refusal): void
    {
        $attempt = $this->anAuthorisedAttempt('100.00', $currency);

        $this->assertSame($refusal, $this->settlement()->capture($attempt, $this->provider, $amount, 'a-key')->refusal);
        $this->assertSame($refusal, $this->settlement()->refund($attempt, $this->provider, $amount, 'a-key')->refusal);
        $this->assertSame([], $this->provider->calls);
        $this->assertSame(0, BnplAttemptOperation::query()->count());
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function amountsNoOperationCanMove(): array
    {
        return [
            'nothing' => ['0.000', 'KWD', BnplOperationResult::NOTHING_TO_MOVE],
            'less than nothing' => ['-5', 'KWD', BnplOperationResult::NEGATIVE_AMOUNT],
            'a word' => ['ten', 'KWD', BnplOperationResult::UNREADABLE_AMOUNT],
            'an empty box' => ['', 'KWD', BnplOperationResult::UNREADABLE_AMOUNT],
            'a power of ten' => ['1e2', 'KWD', BnplOperationResult::UNREADABLE_AMOUNT],
            'a third decimal in a currency that has two' => ['10.005', 'SAR', BnplOperationResult::FINER_THAN_THE_CURRENCY],
            'a fourth decimal in a currency that has three' => ['10.0005', 'KWD', BnplOperationResult::FINER_THAN_THE_CURRENCY],
        ];
    }

    public function test_the_provider_is_asked_for_exactly_what_is_recorded(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        $operation = $this->settlement()->capture($attempt, $this->provider, '40', 'a-whole-figure')->operation;

        $this->assertSame('40.000', $this->provider->calls[0]['amount'], 'at the decimals its currency has');
        $this->assertSame($operation->amount, $this->provider->calls[0]['amount']);
    }

    public function test_a_provider_is_not_asked_inside_a_transaction_that_could_take_the_record_back(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        $result = DB::transaction(fn (): BnplOperationResult => $this->settlement()->capture($attempt, $this->provider, '40.000', 'a-key'));

        $this->assertSame(BnplOperationResult::INSIDE_A_TRANSACTION, $result->refusal);
        $this->assertSame([], $this->provider->calls);
    }

    public function test_a_key_the_record_would_cut_short_is_refused(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        $result = $this->settlement()->capture($attempt, $this->provider, '40.000', str_repeat('k', 65));

        $this->assertSame(BnplOperationResult::IDEMPOTENCY_KEY_TOO_LONG, $result->refusal, 'two keys cut to one would make two operations one');
        $this->assertSame([], $this->provider->calls);
    }

    public function test_a_movement_is_recorded_even_when_the_provider_repeats_a_reference_or_says_a_great_deal(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');
        $this->provider->willAnswer($this->done(reference: 'the-same-reference'));
        $this->settlement()->capture($attempt, $this->provider, '40.000', 'first');

        $second = $this->settlement()->capture($attempt, $this->provider, '30.000', 'second');
        $this->assertTrue($second->moved, 'the money moved, so it is recorded');
        $this->assertNull($second->operation->provider_reference, 'and one reference goes on finding one row');
        $this->assertSame('70.000', $attempt->refresh()->captured_amount);

        $this->provider->willAnswer(BnplProviderOutcome::failed(str_repeat('c', 200), str_repeat('m', 900)));
        $refused = $this->settlement()->capture($attempt, $this->provider, '30.000', 'third');
        $this->assertSame(BnplAttemptOperation::FAILED, $refused->operation->refresh()->state);
        $this->assertSame(96, strlen($refused->operation->last_error_code));
        $this->assertSame(255, strlen($refused->operation->last_error_message));
    }
}

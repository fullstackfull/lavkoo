<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use App\Services\Payments\Bnpl\BnplSettlement;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\DrivesABnplPayment;

/**
 * The totals of a promise are what the provider says it moved, also where that is not what it was asked for (D2-09, third criterion).
 *
 * The money is where the provider put it. A total that says what this platform wished for would let the difference be taken twice, or never be sent
 * back; so the provider's figure is recorded, the difference is named on the row and told to a person, and a figure nobody can count is no figure.
 */
class WhatTheProviderDidIsWhatIsRecordedTest extends ApiAddressTestCase
{
    use DrivesABnplPayment;

    /** @var list<string> */
    private array $alarms = [];

    private ABnplProviderDouble $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
        $this->buyNowPayLaterIsPrepared();
        $this->provider = $this->aProvider();
        Event::listen(function (MessageLogged $message): void {
            if ($message->level === 'critical') {
                $this->alarms[] = $message->message;
            }
        });
    }

    private function settlement(): BnplSettlement
    {
        return app(BnplSettlement::class);
    }

    private function answered(?string $amount, ?string $currency = 'KWD'): BnplProviderOutcome
    {
        return new BnplProviderOutcome(status: AttemptStatus::Captured, amount: $amount, currency: $currency);
    }

    private function aPromiseThatPaidItsOrder(): BnplPaymentAttempt
    {
        return $this->anAuthorisedAttempt(overrides: ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
    }

    /** @return list<string> */
    private function whoNeedsAPerson(): array
    {
        return BnplPaymentAttempt::query()->needsAPerson()->orderBy('id')->pluck('external_identifier')->all();
    }

    // ---------------------------------------------------------------- another figure than was asked

    public function test_a_provider_that_takes_less_than_it_was_asked_for_is_recorded_as_having_taken_less(): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willAnswerTo('capture', $this->answered('20.000'));

        $result = $this->settlement()->capture($promise, $this->provider, '100.000', 'cap-1');

        $this->assertSame(['20.000', '80.000', '20.000'], [$promise->captured_amount, $promise->capturableRemainder(), $promise->refundableRemainder()]);
        $this->assertSame(AttemptStatus::PartlyCaptured, $promise->statusEnum());
        $row = $promise->operations()->sole();
        $this->assertSame(
            ['20.000', BnplSettlement::MOVED_ANOTHER_AMOUNT, 'Asked for 100.000 KWD. The provider moved 20.000.'],
            [$row->amount, $row->last_error_code, $row->last_error_message],
        );
        $this->assertSame([true, false], [$result->moved, $result->isDone()], 'something moved, and what was asked for did not happen');
        $this->assertStringContainsString('another amount', $result->inWords());
        $this->assertSame(['bnpl.a_provider_moved_another_amount_than_was_asked'], $this->alarms);

        $again = $this->settlement()->capture($promise, $this->provider, '100.000', 'cap-1');
        $this->assertSame([true, false], [$again->wasAlreadyAsked, $again->isDone()], 'and asked again it is the same answer');
        $this->assertSame(1, $this->provider->timesAsked('capture'));
    }

    public function test_a_provider_that_sends_less_back_is_recorded_as_having_sent_less_and_the_refund_is_not_done(): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willAnswerTo('capture', $this->answered(null))->willAnswerTo('refund', $this->answered('12.5'));
        $this->settlement()->capture($promise, $this->provider, '100.000', 'cap-1');

        $result = $this->settlement()->refund($promise, $this->provider, '40.000', 'ref-1');

        $this->assertFalse($result->isDone());
        $this->assertSame(['100.000', '12.500', '87.500'], [$promise->captured_amount, $promise->refunded_amount, $promise->refundableRemainder()]);
    }

    /** @return array<string, array{?string, ?string}> */
    public static function waysToSayThatExactlyThatWasMoved(): array
    {
        return ['no figure' => [null, null], 'the figure' => ['60.000', 'KWD'], 'written shorter' => ['60', 'kwd'], 'without its currency' => ['60.000', null]];
    }

    #[DataProvider('waysToSayThatExactlyThatWasMoved')]
    public function test_a_provider_that_did_what_it_was_asked_is_believed_and_nobody_is_told(?string $amount, ?string $currency): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willAnswerTo('capture', $this->answered($amount, $currency));

        $result = $this->settlement()->capture($promise, $this->provider, '60.000', 'cap-1');

        $this->assertTrue($result->isDone());
        $this->assertSame(['60.000', null], [$promise->captured_amount, $promise->operations()->sole()->last_error_code]);
        $this->assertSame([], $this->alarms);
    }

    // ---------------------------------------------------------------- a figure nobody can count

    /** @return array<string, array{string, ?string}> */
    public static function answersThatCannotBeCounted(): array
    {
        return [
            'another currency' => ['60.000', 'SAR'], 'no number' => ['sixty', 'KWD'], 'nothing' => ['0', 'KWD'], 'less than nothing' => ['-60.000', 'KWD'],
            'finer than the money is' => ['60.0001', 'KWD'],
        ];
    }

    #[DataProvider('answersThatCannotBeCounted')]
    public function test_what_was_moved_and_cannot_be_counted_is_held_and_is_a_persons(string $amount, ?string $currency): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willAnswerTo('capture', $this->answered($amount, $currency))->willAnswerTo('readOperation', $this->answered($amount, $currency));

        $result = $this->settlement()->capture($promise, $this->provider, '60.000', 'cap-1');

        $this->assertTrue($result->isUnanswered);
        $this->assertSame(['0.000', '40.000'], [$promise->captured_amount, $promise->capturableRemainder()], 'not counted, and not free to be taken again');
        $row = $promise->operations()->sole();
        $this->assertSame([BnplAttemptOperation::REQUESTED, BnplSettlement::ANSWERED_IN_NO_READABLE_MONEY], [$row->state, $row->last_error_code]);
        $this->assertSame([$promise->external_identifier], $this->whoNeedsAPerson());

        $this->travel(20)->minutes();
        $this->assertSame(1, app(BnplReconciliation::class)->sweep()['waiting_for_a_person']);
        $this->assertCount(
            1,
            array_keys($this->alarms, 'bnpl.a_provider_moved_money_that_cannot_be_counted'),
            'and said once, however often the provider repeats it',
        );

        $this->provider->willAnswerTo('readOperation', $this->answered('60.000'));
        $this->travel(20)->minutes();
        app(BnplReconciliation::class)->sweep();
        $this->assertSame(['60.000', []], [$promise->refresh()->captured_amount, $this->whoNeedsAPerson()]);
    }

    // ---------------------------------------------------------------- totals this platform would never have asked for

    public function test_a_capture_the_provider_reports_after_it_was_taken_for_refused_is_counted_and_is_a_persons(): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willNotAnswer('capture');
        $this->settlement()->capture($promise, $this->provider, '60.000', 'cap-1');
        $lost = $promise->operations()->sole();
        $this->settlement()->recordAnswer($lost, BnplProviderOutcome::failed('not_found', 'No.'));
        $this->provider->willAnswerTo('capture', $this->answered(null));
        $this->settlement()->capture($promise->refresh(), $this->provider, '100.000', 'cap-2');
        $this->alarms = [];

        $this->settlement()->recordAnswer($lost->refresh(), $this->answered(null));

        $promise->refresh();
        $this->assertSame(['160.000', BnplSettlement::MORE_WAS_TAKEN], [$promise->captured_amount, $promise->last_error_code]);
        $this->assertSame([['bnpl.the_money_of_a_promise_needs_a_person'], [$promise->external_identifier]], [$this->alarms, $this->whoNeedsAPerson()]);

        $this->provider->willAnswerTo('refund', $this->answered(null));
        $this->settlement()->refund($promise, $this->provider, '59.999', 'ref-1');
        $this->assertCount(1, $this->whoNeedsAPerson(), 'a fils too much is still too much');
        $this->settlement()->refund($promise, $this->provider, '0.001', 'ref-2');
        $this->assertSame([], $this->whoNeedsAPerson(), 'and put right, it is nobody\'s work any more');
    }

    public function test_money_taken_after_the_promise_was_given_up_is_counted_and_is_a_persons(): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willNotAnswer('capture')->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        $this->settlement()->capture($promise, $this->provider, '60.000', 'cap-1');
        $lost = $promise->operations()->sole();
        $this->settlement()->recordAnswer($lost, BnplProviderOutcome::failed('not_found', 'No.'));
        $this->assertTrue($this->settlement()->cancel($promise->refresh(), $this->provider, 'given-up')->isDone());

        $this->settlement()->recordAnswer($lost->refresh(), $this->answered(null));

        $promise->refresh();
        $this->assertSame(
            ['partly_captured', '60.000', BnplSettlement::TAKEN_AFTER_IT_WAS_GIVEN_UP, '60.000'],
            [$promise->status, $promise->captured_amount, $promise->last_error_code, $promise->refundableRemainder()],
        );
        $this->assertSame([$promise->external_identifier], $this->whoNeedsAPerson());

        $this->provider->willAnswerTo('refund', $this->answered(null));
        $this->assertTrue($this->settlement()->refund($promise, $this->provider, '60.000', 'ref-1')->isDone());
        $this->assertSame([], $this->whoNeedsAPerson());
    }

    public function test_a_provider_that_sends_more_back_than_was_taken_is_counted_and_is_a_persons(): void
    {
        $promise = $this->aPromiseThatPaidItsOrder();
        $this->provider->willAnswerTo('capture', $this->answered(null))->willAnswerTo('refund', $this->answered('70.000'));
        $this->settlement()->capture($promise, $this->provider, '50.000', 'cap-1');

        $this->settlement()->refund($promise, $this->provider, '50.000', 'ref-1');

        $this->assertSame(['50.000', '70.000', BnplSettlement::MORE_WAS_SENT_BACK], [
            $promise->captured_amount, $promise->refunded_amount, $promise->last_error_code,
        ]);
        $this->assertSame([$promise->external_identifier], $this->whoNeedsAPerson());
        $this->assertSame(BnplOperationResult::MORE_THAN_CAPTURED, $this->settlement()->refund($promise, $this->provider, '1.000', 'ref-2')->refusal);
    }
}

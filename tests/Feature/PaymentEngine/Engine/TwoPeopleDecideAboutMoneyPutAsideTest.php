<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptDecision;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Attempts\DecidesMoneyPutAside;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;

/** Money that did not fit its payment is settled once by the word of two people, or leaves the order free. Nothing is sent back by it. */
final class TwoPeopleDecideAboutMoneyPutAsideTest extends PaymentEngineTestCase
{
    private const WRITER = 11;

    private const SECOND = 12;

    public function test_money_of_this_payment_settles_it_once_however_often_it_is_agreed_or_told_again(): void
    {
        $attempt = $this->putAside();
        $decision = $this->confirm($attempt);
        self::assertSame(PaymentState::IN_REVIEW, $this->row($attempt)->state, 'One person alone settles nothing.');

        $this->decides()->agree(decisionId: $decision->id, by: self::SECOND);

        $this->assertPaidOnce($attempt);
        self::assertSame(PaymentFollowUp::CLOSED, PaymentFollowUp::query()->sole()->state);
        $this->refuses('this_was_decided_already', fn () => $this->decides()->agree(decisionId: $decision->id, by: self::SECOND));
        $this->saysMoneyWithoutACurrency($attempt);
        $this->assertPaidOnce($attempt);
        self::assertNull($this->row($attempt)->raised);
        self::assertSame(1, $this->row($attempt)->events()->where('kind', 'confirmed_by_people')->count());
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function whatDoesNotFit(): array
    {
        return [
            'less money' => [['amount' => '99.99'], 'the_amount_is_not_the_one_of_the_order'],
            'more money' => [['amount' => '100.01'], 'the_amount_is_not_the_one_of_the_order'],
            'no number at all' => [['amount' => 'hundred'], 'the_amount_is_not_the_one_of_the_order'],
            'another currency' => [['currency' => 'USD'], 'the_currency_is_not_the_one_of_the_order'],
            'another number' => [['reference' => 'SOMETHING-ELSE'], 'the_gateway_gave_this_payment_another_number'],
            'no number' => [['reference' => ' '], 'write_the_number_of_the_payment_at_the_gateway'],
            'no evidence' => [['evidence' => ' '], 'write_what_you_saw_at_the_gateway'],
        ];
    }

    /** @param array<string, string> $instead */
    #[DataProvider('whatDoesNotFit')]
    public function test_it_is_refused_where_it_is_not_what_was_ordered(array $instead, string $why): void
    {
        $attempt = $this->putAside();

        $this->refuses($why, fn () => $this->confirm($attempt, $instead));

        self::assertSame(0, PaymentAttemptDecision::query()->count());
        self::assertSame(PaymentState::IN_REVIEW, $this->row($attempt)->state);
    }

    public function test_money_that_is_not_of_this_order_leaves_it_free_and_what_comes_later_changes_nothing_and_is_listed(): void
    {
        $order = $this->anOrderOf('AE', null);
        $attempt = $this->putAside(order: $order);
        $decision = $this->decides()->thatItIsNot(attemptId: $attempt->id, because: 'The panel shows another customer', by: self::WRITER);
        $this->decides()->agree(decisionId: $decision->id, by: self::SECOND);
        $row = $this->row($attempt);
        self::assertSame([PaymentState::CANCELLED, null, self::SECOND], [$row->state, $row->raised, (int) $row->ended_by]);
        self::assertSame(PaymentFollowUp::CLOSED, PaymentFollowUp::query()->sole()->state);

        $again = $this->started(order: $order);
        $this->fake->provider->collect($again->id);
        app(AsksTheProvider::class)->read(attemptId: $again->id);
        $this->assertPaidOnce($again);

        app(AttemptRegister::class)->hear($attempt, new ProviderAnswer(
            state: PaymentState::COLLECTED, reference: $attempt->providerReference, units: 10000, currency: 'AED',
        ));
        self::assertSame([PaymentState::CANCELLED, AttemptRaised::AFTER_A_PERSON_ENDED_IT], [$this->row($attempt)->state, $this->row($attempt)->raised]);
        self::assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        self::assertSame(PaymentFollowUp::UNBUILT, PaymentFollowUp::query()->where('payment_id', $attempt->paymentRequestId)->sole()->state);
        $this->assertPaidOnce($again);
    }

    public function test_money_that_came_after_the_end_can_still_be_recorded_and_makes_no_second_order(): void
    {
        $attempt = $this->putAside(order: $this->anOrderOf('AE', null));
        $this->decides()->agree(decisionId: $this->decides()->thatItIsNot(attemptId: $attempt->id, because: 'Not ours', by: self::WRITER)->id, by: self::SECOND);
        $this->saysMoneyWithoutACurrency($attempt);

        $this->decides()->agree(decisionId: $this->confirm($attempt)->id, by: self::SECOND);

        self::assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_A_PERSON_ENDED_IT], [$this->row($attempt)->state, $this->row($attempt)->raised]);
        self::assertSame([], CountsWhatWasPaidFor::$times);
        self::assertSame(PaymentFollowUp::UNBUILT, PaymentFollowUp::query()->sole()->state);
    }

    public function test_what_was_written_falls_when_the_gateway_says_something_else_before_it_is_agreed(): void
    {
        $attempt = $this->putAside();
        $decision = $this->confirm($attempt);
        app(AttemptRegister::class)->hear($attempt, new ProviderAnswer(state: PaymentState::COLLECTED, reference: $attempt->providerReference, units: 9000, currency: 'AED'));

        $this->refuses('the_gateway_said_more_since_so_look_at_it_again', fn () => $this->decides()->agree(decisionId: $decision->id, by: self::SECOND));

        self::assertSame([PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_AMOUNT], [$this->row($attempt)->state, $this->row($attempt)->raised]);
        self::assertNull($decision->refresh()->decided_at);
    }

    public function test_an_order_paid_in_the_meantime_is_not_paid_twice_and_both_are_shown(): void
    {
        $order = $this->anOrderOf('AE', null);
        $attempt = $this->putAside(order: $order);
        $decision = $this->confirm($attempt);
        $this->saysFailedInTheBooks($attempt);
        $other = $this->started(order: $order);
        $this->fake->provider->collect($other->id);
        app(AsksTheProvider::class)->read(attemptId: $other->id);
        PaymentAttempt::query()->whereKey($attempt->id)->update(['state' => PaymentState::IN_REVIEW]);

        $this->decides()->agree(decisionId: $decision->id, by: self::SECOND);

        self::assertSame([$other->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
        self::assertSame([AttemptRaised::COLLECTED_TWICE, AttemptRaised::COLLECTED_TWICE], [$this->row($attempt)->raised, $this->row($other)->raised]);
    }

    public function test_money_confirmed_after_the_goods_were_let_go_is_listed_and_a_person_can_still_make_its_order(): void
    {
        $attempt = $this->putAside();
        PaymentAttempt::query()->whereKey($attempt->id)->update(['held_until' => now()->subMinute()]);

        $this->decides()->agree(decisionId: $this->confirm($attempt)->id, by: self::SECOND);

        self::assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_THE_HOLD_ENDED], [$this->row($attempt)->state, $this->row($attempt)->raised]);
        self::assertSame([], CountsWhatWasPaidFor::$times, 'The goods may be gone.');
        self::assertSame(PaymentFollowUp::UNBUILT, PaymentFollowUp::query()->sole()->state);
    }

    public function test_money_of_a_trial_cannot_be_confirmed_and_only_one_word_waits_at_a_time(): void
    {
        $attempt = $this->putAside();
        $decision = $this->confirm($attempt);
        $this->refuses('somebody_wrote_about_this_payment_already_and_it_waits', fn () => $this->confirm($attempt));
        $this->decides()->drop(decisionId: $decision->id, by: self::WRITER);
        $this->confirm($attempt);

        PaymentAttempt::query()->whereKey($attempt->id)->update(['raised' => AttemptRaised::ANOTHER_ENVIRONMENT]);
        $this->refuses('money_of_a_trial_pays_for_no_order', fn () => $this->confirm($attempt));
    }

    private function putAside(?int $order = null): Attempt
    {
        $this->aShopThatCollects();
        $attempt = $this->started(order: $order);
        $this->saysMoneyWithoutACurrency($attempt);
        self::assertSame([PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD], [$this->row($attempt)->state, $this->row($attempt)->raised]);

        return $attempt;
    }

    private function started(?int $order = null): Attempt
    {
        return app(AsksTheProvider::class)->start(attemptId: $this->anAttempt(order: $order)->id, returnTo: 'https://shop.example.invalid', notifyAt: '');
    }

    private function saysMoneyWithoutACurrency(Attempt $attempt): void
    {
        app(AttemptRegister::class)->hear($attempt, new ProviderAnswer(state: PaymentState::COLLECTED, reference: $attempt->providerReference, units: 10000));
    }

    /** Another payment of the same order can begin only while this one holds nothing back, as when an older version let it. */
    private function saysFailedInTheBooks(Attempt $attempt): void
    {
        PaymentAttempt::query()->whereKey($attempt->id)->update(['state' => PaymentState::FAILED]);
    }

    /** @param array<string, string> $instead */
    private function confirm(Attempt $attempt, array $instead = []): PaymentAttemptDecision
    {
        return $this->decides()->thatItIsItsMoney(...[
            'attemptId' => $attempt->id, 'reference' => (string) $attempt->providerReference, 'amount' => '100.00', 'currency' => 'aed', 'evidence' => 'Statement of 3 August, line 4', 'by' => self::WRITER, ...$instead,
        ]);
    }

    private function decides(): DecidesMoneyPutAside
    {
        return app(DecidesMoneyPutAside::class);
    }

    private function row(Attempt $attempt): PaymentAttempt
    {
        return PaymentAttempt::query()->findOrFail($attempt->id);
    }

    private function assertPaidOnce(Attempt $attempt): void
    {
        self::assertSame(PaymentState::COLLECTED, $this->row($attempt)->state);
        self::assertTrue((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        self::assertSame([$attempt->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
    }

    /** @param callable(): mixed $do */
    private function refuses(string $why, callable $do): void
    {
        try {
            $do();
        } catch (DomainException $refusal) {
            self::assertSame($why, $refusal->getMessage());

            return;
        }
        self::fail('It was done.');
    }
}

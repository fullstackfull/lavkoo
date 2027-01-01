<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentFollowUp;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\PaymentFollowUps;
use DomainException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;

/** An answer that fits nothing is shown with its reason, and an attempt nobody answered for does not hold a basket back for good. */
final class APersonReadsWhatNobodyAnsweredTest extends PaymentEngineTestCase
{
    public function test_an_answer_in_review_is_listed_once_with_its_reason_and_read_again_until_it_is_clear(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();

        $this->says($attempt, PaymentState::IN_REVIEW, said: 'page_is_not_theirs');
        $this->says($attempt, PaymentState::IN_REVIEW, said: 'page_is_not_theirs');

        self::assertSame([PaymentState::IN_REVIEW, AttemptRaised::IN_REVIEW_AT_THE_GATEWAY], $this->standing($attempt));
        $case = PaymentFollowUp::query()->sole();
        self::assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::ANSWER_TO_BE_READ, 1], [$case->state, $case->reason, (int) $case->build_attempts]);
        self::assertStringContainsString('page is not theirs', $case->reasonInWords());

        $this->fake->provider->become($attempt->id, PaymentState::FAILED);
        $this->travel(1)->hours();
        app(FollowsAttempts::class)->follow();
        self::assertSame([PaymentState::FAILED, null], $this->standing($attempt));
        self::assertSame(PaymentFollowUp::CLOSED, $case->refresh()->state);
    }

    public function test_money_that_is_clear_after_the_review_is_carried_out(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();
        $this->says($attempt, PaymentState::IN_REVIEW);
        $this->fake->provider->collect($attempt->id);

        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([PaymentState::COLLECTED, null], $this->standing($attempt));
        self::assertSame([$attempt->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
    }

    public function test_a_case_that_was_closed_before_the_money_is_opened_again_by_money_that_does_not_fit(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();
        $this->says($attempt, PaymentState::IN_REVIEW);
        $case = PaymentFollowUp::query()->sole();
        app(PaymentFollowUps::class)->close(case: $case, by: 4, note: 'Nothing was taken');

        $this->fake->provider->collect($attempt->id, ['units' => 1]);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED], [$case->refresh()->state, $case->reason]);
    }

    public function test_a_doubt_about_an_attempt_that_had_ended_is_shown_and_does_not_open_it(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();
        $this->says($attempt, PaymentState::CANCELLED);

        $this->says($attempt, PaymentState::IN_REVIEW);

        self::assertSame([PaymentState::CANCELLED, AttemptRaised::IN_REVIEW_AT_THE_GATEWAY], $this->standing($attempt));
        self::assertSame(1, PaymentFollowUp::query()->where('reason', PaymentFollowUps::ANSWER_TO_BE_READ)->count());
    }

    public function test_a_person_ends_an_attempt_nobody_answered_and_the_basket_can_be_paid_again(): void
    {
        $this->aGatewayThatCannotBeSearched();
        $attempt = $this->unanswered();
        $this->refuses('wait_half_an_hour_before_you_end_this_payment_the_customer_may_be_paying', $attempt);
        $this->travel(31)->minutes();
        $this->refuses('write_what_you_saw_at_the_gateway', $attempt, because: ' ');
        try {
            $this->anAttempt(lines: [5]);
            self::fail('The basket was paid again while the first payment was not known.');
        } catch (PaymentIsStillDecidedException $refusal) {
            self::assertSame($attempt->id, $refusal->attemptId);
        }

        $ended = app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'Not on the list of the gateway', by: 12);

        self::assertSame(PaymentState::CANCELLED, $ended->state);
        $row = PaymentAttempt::query()->findOrFail($attempt->id);
        self::assertSame([12, 'Not on the list of the gateway', true], [$row->ended_by, $row->ended_because, $row->ended_at !== null]);
        self::assertSame(1, $row->events()->where('kind', 'ended_by_a_person')->count());
        self::assertNotSame($attempt->id, $this->anAttempt(lines: [5])->id);
        $this->refuses('only_a_payment_the_gateway_gave_no_clear_answer_to_is_ended_by_hand', $attempt);
    }

    public function test_money_for_an_attempt_a_person_ended_is_recorded_listed_and_writes_no_order(): void
    {
        $account = $this->aGatewayThatCannotBeSearched();
        $attempt = $this->unanswered();
        $this->travel(31)->minutes();
        app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'Not on the list of the gateway', by: 12);
        $this->fake->provider->collect($attempt->id);

        app(AsksTheProvider::class)->hearANotice(account: $account, notice: new Notice(
            event: 'payment',
            eventId: null,
            providerReference: (string) array_key_first($this->fake->provider->payments),
            ourReference: $attempt->id,
        ));

        self::assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_A_PERSON_ENDED_IT], $this->standing($attempt));
        self::assertSame([], CountsWhatWasPaidFor::$times);
        self::assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->value('is_paid'));
        self::assertSame(
            [PaymentFollowUp::UNBUILT, PaymentFollowUps::ENDED_BY_A_PERSON],
            [PaymentFollowUp::query()->sole()->state, PaymentFollowUp::query()->sole()->reason],
        );
    }

    public function test_money_for_a_doubted_attempt_a_person_ended_is_listed_although_its_case_was_closed(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();
        $this->says($attempt, PaymentState::IN_REVIEW);
        $this->fake->provider->isDown = true;
        $this->travel(31)->minutes();
        app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'The gateway says nothing was paid', by: 12);
        self::assertSame(PaymentFollowUp::CLOSED, PaymentFollowUp::query()->sole()->state);

        $this->fake->provider->isDown = false;
        $this->fake->provider->collect($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([], CountsWhatWasPaidFor::$times);
        self::assertSame(
            [PaymentFollowUp::UNBUILT, PaymentFollowUps::ENDED_BY_A_PERSON],
            [PaymentFollowUp::query()->sole()->state, PaymentFollowUp::query()->sole()->reason],
        );
    }

    public function test_a_gateway_that_can_be_asked_is_asked_first_and_its_money_is_not_ended(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->unanswered();
        $this->fake->provider->collect($attempt->id);
        $this->travel(31)->minutes();

        $this->refuses('only_a_payment_the_gateway_gave_no_clear_answer_to_is_ended_by_hand', $attempt);

        self::assertSame([PaymentState::COLLECTED, null], $this->standing($attempt));
        self::assertSame([$attempt->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
    }

    private function aGatewayThatCannotBeSearched(): PaymentGatewayAccount
    {
        $this->fake = new FakeConnector(described: [
            'capabilities' => array_values(array_filter(PaymentCapability::cases(), static fn (PaymentCapability $one): bool => $one !== PaymentCapability::FIND_BY_OUR_REFERENCE)),
        ]);
        $this->connectors($this->fake);

        return $this->aShopThatCollects();
    }

    private function unanswered(): Attempt
    {
        $this->fake->provider->losesTheNextAnswer = true;
        $attempt = $this->started(lines: [5]);
        self::assertSame(PaymentState::UNKNOWN, $attempt->state);

        return $attempt;
    }

    /** @param list<int> $lines */
    private function started(array $lines = []): Attempt
    {
        return app(AsksTheProvider::class)->start(attemptId: $this->anAttempt(lines: $lines)->id, returnTo: 'https://shop.example.invalid', notifyAt: '');
    }

    private function says(Attempt $attempt, PaymentState $state, ?string $said = null): void
    {
        app(AttemptRegister::class)->hear($attempt, new ProviderAnswer(state: $state, reference: $attempt->providerReference, said: $said));
    }

    /** @return array{PaymentState, ?AttemptRaised} */
    private function standing(Attempt $attempt): array
    {
        $row = PaymentAttempt::query()->findOrFail($attempt->id);

        return [$row->state, $row->raised];
    }

    private function refuses(string $why, Attempt $attempt, string $because = 'I looked'): void
    {
        try {
            app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: $because, by: 12);
            self::fail('It was ended.');
        } catch (DomainException $refusal) {
            self::assertSame($why, $refusal->getMessage());
        }
    }
}

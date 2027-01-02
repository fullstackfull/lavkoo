<?php

namespace Tests\Feature\PaymentEngine\Iraq\QiCard;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\SimulatedQiCard;

/** From the page of Qi Card to the money, through the engine. Against a simulator alone. */
final class APaymentThroughQiCardTest extends QiCardTestCase
{
    public function test_twenty_five_thousand_dinars_are_asked_for_as_25000_and_settled_once(): void
    {
        $attempt = $this->opened();
        $page = $this->opensThePage($attempt);
        $asked = $this->qi->asked[0];

        $this->assertSame(['POST', SimulatedQiCard::TEST_HOST, '/api/v1/payment', 'T-1'], [$asked['method'], $asked['host'], $asked['path'], $asked['terminal']]);
        $this->assertSame([$attempt->id, 25000, 'IQD'], [$asked['body']['requestId'], $asked['body']['amount'], $asked['body']['currency']]);
        $this->assertSame(['requestId', 'amount', 'currency', 'locale', 'finishPaymentUrl', 'notificationUrl'], array_keys($asked['body']));
        $page->assertRedirect('https://' . SimulatedQiCard::TEST_HOST . '/api/v1/payment/' . $this->qi->numberOf($attempt->id));

        $this->opensThePage($attempt);
        $this->assertSame(1, count(array_keys($this->qi->calls(), 'create')));

        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->isTold($this->qi->notification($number))->assertOk();
        $this->comesBack($attempt)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_coming_back_and_saying_success_is_no_proof(): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'AUTHENTICATION_REQUIRED');
        $this->comesBack($attempt, saying: ['requestId' => $attempt->id, 'paymentId' => $number, 'status' => 'SUCCESS']);

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    #[DataProvider('endings')]
    public function test_what_was_not_paid_is_not_paid(string $status, PaymentState $state): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, $status);
        $this->isTold($this->qi->notification($number))->assertOk();

        $this->assertStands($state, $attempt);
    }

    public static function endings(): array
    {
        return [
            'the card was declined' => ['FAILED', PaymentState::FAILED],
            'the bank did not know the customer' => ['AUTHENTICATION_FAILED', PaymentState::FAILED],
            'an error' => ['ERROR', PaymentState::FAILED],
            'the page ended' => ['EXPIRED', PaymentState::EXPIRED],
            'a word nobody documented' => ['SOMETHING_NEW', PaymentState::WAITING],
        ];
    }

    public function test_a_customer_who_never_comes_back_has_paid_all_the_same(): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->travel(5)->minutes();
        $this->artisan('payments:follow-up');

        $this->assertSettledOnce($attempt, $number);
    }

    public function test_a_start_whose_answer_was_lost_is_looked_for_and_no_other_gateway_opens_meanwhile(): void
    {
        $this->anotherGatewayBesideIt();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $this->qi->isSilent = true;
        $attempt = $this->started(order: $order);
        $this->assertStands(PaymentState::UNKNOWN, $attempt);
        $this->assertNothingElseOpensFor($order);
        $this->assertSame(1, count(array_keys($this->qi->calls(), 'create')));

        $this->qi->isSilent = false;
        // Its page has an address that reached nobody, so nobody can pay on it.
        $this->assertSame(PaymentState::FAILED, $this->asksAgain($attempt));
        $second = $this->started(order: $order);
        $number = $this->qi->becomes($second->id, 'SUCCESS');
        $this->comesBack($second);
        $this->assertSettledOnce($second, $number);
    }

    public function test_a_lost_start_that_qi_card_never_had_has_failed_and_one_it_cannot_speak_of_stays_open(): void
    {
        $this->qi->loseTheAnswerTo('create');
        $attempt = $this->started();
        $this->qi->loseTheAnswerTo('find');
        $this->assertSame(PaymentState::UNKNOWN, $this->asksAgain($attempt));

        $this->qi->payments = [];
        $this->assertSame(PaymentState::FAILED, $this->asksAgain($attempt));
        $this->assertSame('it_was_never_made', $this->saidLast($attempt));
    }

    #[DataProvider('refusals')]
    public function test_only_a_clear_refusal_ends_a_payment(int $code, PaymentState $state): void
    {
        $this->qi->refusesWith = $code;

        $this->assertStands($state, $this->started());
    }

    public static function refusals(): array
    {
        return [
            'a field it does not take' => [21, PaymentState::FAILED],
            'over a limit' => [28, PaymentState::FAILED],
            'it cannot process it' => [5, PaymentState::UNKNOWN],
            'it has one already' => [10, PaymentState::UNKNOWN],
            'an error of its own' => [23, PaymentState::UNKNOWN],
            'an error of its bank' => [24, PaymentState::UNKNOWN],
        ];
    }

    /** @param array<string, mixed> $as */
    #[DataProvider('whatDoesNotAgree')]
    public function test_money_that_does_not_agree_settles_nothing_and_is_shown_to_a_person(array $as, AttemptRaised $raised): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS', $as);
        $this->isTold($this->qi->notification($number));

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
        $this->assertSame($raised, $this->rowOf($attempt)->raised);
    }

    public static function whatDoesNotAgree(): array
    {
        return [
            'a thousandth of it' => [['amount' => 25, 'confirmedAmount' => 25], AttemptRaised::ANOTHER_AMOUNT],
            'a hundred times it' => [['confirmedAmount' => 2500000], AttemptRaised::ANOTHER_AMOUNT],
            'a part of it' => [['confirmedAmount' => 24999], AttemptRaised::ANOTHER_AMOUNT],
            'another currency' => [['currency' => 'USD'], AttemptRaised::ANOTHER_CURRENCY],
            'another request of ours' => [['requestId' => '11111111-1111-4111-8111-111111111111'], AttemptRaised::ANOTHER_REFERENCE],
            'a sum with a fraction' => [['confirmedAmount' => 25000.5], AttemptRaised::IN_REVIEW_AT_THE_GATEWAY],
            'no word of what was confirmed' => [['confirmedAmount' => null], AttemptRaised::IN_REVIEW_AT_THE_GATEWAY],
            'paid and cancelled' => [['canceled' => true], AttemptRaised::IN_REVIEW_AT_THE_GATEWAY],
        ];
    }

    #[DataProvider('spellings')]
    public function test_the_same_sum_is_the_same_sum_however_it_is_written(mixed $written): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS', ['confirmedAmount' => $written]);
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, $number);
    }

    public static function spellings(): array
    {
        return [[25000], [25000.0], ['25000'], ['25000.00'], ['25000.000']];
    }

    public function test_a_payment_that_waits_for_its_confirmation_is_a_promise_and_not_money(): void
    {
        $attempt = $this->started();
        $this->qi->becomes($attempt->id, 'SUCCESS', ['confirmedAmount' => 0]);
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::AUTHORISED, $attempt);

        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_a_page_that_is_not_qi_cards_is_shown_to_nobody(): void
    {
        $this->qi->page = 'https://qi.iq.example.test/pay';
        $attempt = $this->opened();
        $this->assertStringNotContainsString('example.test', (string) $this->opensThePage($attempt)->headers->get('Location'));

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
    }

    public function test_going_over_to_another_way_ends_what_nobody_began(): void
    {
        $attempt = $this->started();
        $this->assertSame(PaymentState::CANCELLED, app(AsksTheProvider::class)->end(attemptId: $attempt->id)->state);
        $this->assertNotContains('refund', $this->qi->calls());
    }

    public function test_what_was_begun_is_not_ended_and_what_was_paid_meanwhile_is_paid(): void
    {
        $begun = $this->started();
        $this->qi->becomes($begun->id, 'AUTHENTICATION_STARTED');
        $this->assertSame(PaymentState::WAITING, app(AsksTheProvider::class)->end(attemptId: $begun->id)->state);
        $this->assertNotContains('cancel', $this->qi->calls());

        $paid = $this->started();
        $number = '';
        $this->qi->meanwhile['status'] = function () use ($paid, &$number): void {
            $number = $this->qi->becomes($paid->id, 'SUCCESS');
        };
        $this->assertSame(PaymentState::COLLECTED, app(AsksTheProvider::class)->end(attemptId: $paid->id)->state);
        $this->assertSettledOnce($paid, $number);
    }

    public function test_an_end_without_an_answer_is_not_an_end(): void
    {
        $attempt = $this->started();
        $this->qi->loseTheAnswerTo('status');

        $this->assertTrue(app(AsksTheProvider::class)->end(attemptId: $attempt->id)->state->isUndecided());
        $this->assertNotContains('cancel', $this->qi->calls());
    }

    public function test_a_page_opened_again_while_the_first_request_is_on_its_way_makes_one_payment(): void
    {
        $attempt = $this->opened();
        $this->qi->meanwhile['create'] = fn () => $this->opensThePage($attempt);
        $this->opensThePage($attempt);

        $this->assertCount(1, $this->qi->payments);
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_news_that_arrives_while_the_customer_comes_back_is_carried_out_once(): void
    {
        $attempt = $this->started();
        $number = $this->qi->becomes($attempt->id, 'SUCCESS');
        $this->qi->meanwhile['status'] = fn () => $this->isTold($this->qi->notification($number));
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, $number);
        $this->assertSame(1, array_sum(CountsWhatWasPaidFor::$times));
        $this->assertSame(1, PaymentAttempt::query()->count());
    }
}

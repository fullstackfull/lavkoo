<?php

namespace Tests\Feature\PaymentEngine\Iraq\ZainCash;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\SimulatedZainCash;

/** From the page of ZainCash to the money, through the engine. Against a simulator alone. */
final class APaymentThroughZainCashTest extends ZainCashTestCase
{
    public function test_twenty_five_thousand_dinars_are_asked_for_as_25000_and_settled_once(): void
    {
        $attempt = $this->opened();
        $page = $this->opensThePage($attempt);
        [$token, $init] = $this->zain->asked;

        $this->assertSame(['token', SimulatedZainCash::TEST_HOST, 'payment:write'], [$token['call'], $token['host'], $token['body']['scope']]);
        $this->assertSame(['init', SimulatedZainCash::TEST_HOST, 'payment:write'], [$init['call'], $init['host'], $init['right']]);
        $this->assertSame([$attempt->id, ['value' => '25000', 'currency' => 'IQD']], [$init['body']['externalReferenceId'], $init['body']['amount']]);
        $this->assertSame(['language', 'externalReferenceId', 'orderId', 'serviceType', 'amount', 'redirectUrls'], array_keys($init['body']));
        $number = $this->zain->numberOf($attempt->id);
        $page->assertRedirect('https://' . SimulatedZainCash::TEST_HOST . '/pay?id=' . $number);

        $this->opensThePage($attempt);
        $this->assertSame(1, count(array_keys($this->zain->calls(), 'init')));

        $this->zain->becomes($attempt->id, 'SUCCESS');
        $this->comesBack($attempt)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_coming_back_with_a_signed_word_is_no_proof(): void
    {
        $attempt = $this->started();
        $word = SimulatedZainCash::signed(claims: ['data' => ['transactionId' => $attempt->providerReference, 'currentStatus' => 'SUCCESS']], key: 'made-up-key-of-C-1');
        $this->comesBack($attempt, saying: ['token' => $word]);

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    #[DataProvider('endings')]
    public function test_what_was_not_paid_is_not_paid(string $status, PaymentState $state): void
    {
        $attempt = $this->started();
        $this->zain->becomes($attempt->id, $status);
        $this->comesBack($attempt);

        $this->assertStands($state, $attempt);
    }

    public static function endings(): array
    {
        return [
            'the customer writes a code' => ['OTP_SENT', PaymentState::WAITING],
            'the customer is asked who they are' => ['CUSTOMER_AUTHENTICATION_REQUIRED', PaymentState::WAITING],
            'refused' => ['FAILED', PaymentState::FAILED],
            'the page ended' => ['EXPIRED', PaymentState::EXPIRED],
            'given back before the shop heard of it' => ['REFUNDED', PaymentState::IN_REVIEW],
            'a word nobody documented' => ['SOMETHING_NEW', PaymentState::WAITING],
        ];
    }

    public function test_a_customer_who_never_comes_back_has_paid_all_the_same(): void
    {
        $attempt = $this->started();
        $number = $this->zain->becomes($attempt->id, 'COMPLETED');
        $this->travel(5)->minutes();
        $this->artisan('payments:follow-up');

        $this->assertSettledOnce($attempt, $number);
    }

    public function test_a_start_whose_answer_was_lost_stays_unknown_and_nothing_else_opens_until_a_person_ends_it(): void
    {
        $this->anotherGatewayBesideIt();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $this->zain->loseTheAnswerTo('init');
        $attempt = $this->started(order: $order);
        $this->assertStands(PaymentState::UNKNOWN, $attempt);
        $this->assertNothingElseOpensFor($order);
        $this->assertSame(PaymentState::UNKNOWN, $this->asksAgain($attempt));
        $this->assertSame(['init'], $this->zain->calls());

        $this->travel(31)->minutes();
        app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'Not in the cabinet of ZainCash', by: 1);
        $second = $this->started(order: $order);
        $number = $this->zain->becomes($second->id, 'SUCCESS');
        $this->comesBack($second);
        $this->assertSettledOnce($second, $number);
    }

    public function test_a_notification_finds_a_payment_whose_start_was_lost(): void
    {
        $this->zain->loseTheAnswerTo('init');
        $attempt = $this->started();
        $number = $this->zain->becomes($attempt->id, 'SUCCESS');
        $this->isTold($this->zain->notification($number))->assertOk();

        $this->assertSettledOnce($attempt, $number);
    }

    public function test_without_a_token_nothing_was_asked_so_nothing_was_made(): void
    {
        $this->zain->loseTheAnswerTo('token');
        $attempt = $this->started();

        $this->assertStands(PaymentState::FAILED, $attempt);
        $this->assertSame(['not_sent_without_a_token', []], [$this->saidLast($attempt), $this->zain->calls()]);
    }

    #[DataProvider('refusals')]
    public function test_only_a_clear_refusal_ends_a_payment(int $status, PaymentState $state): void
    {
        $this->zain->refusesWith = $status;

        $this->assertStands($state, $this->started());
    }

    public static function refusals(): array
    {
        return [
            'a field it does not take' => [400, PaymentState::FAILED],
            'a right that is missing' => [401, PaymentState::FAILED],
            'it has one already' => [409, PaymentState::UNKNOWN],
            'too much at once' => [429, PaymentState::UNKNOWN],
            'an error of its own' => [500, PaymentState::UNKNOWN],
        ];
    }

    /** @param array<string, mixed> $as */
    #[DataProvider('whatDoesNotAgree')]
    public function test_money_that_does_not_agree_settles_nothing_and_is_shown_to_a_person(array $as, AttemptRaised $raised): void
    {
        $attempt = $this->started();
        $this->zain->becomes($attempt->id, 'SUCCESS', $as);
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
        $this->assertSame($raised, $this->rowOf($attempt)->raised);
    }

    public static function whatDoesNotAgree(): array
    {
        return [
            'a thousandth of it' => [['value' => 25], AttemptRaised::ANOTHER_AMOUNT],
            'a thousand times it' => [['value' => 25000000], AttemptRaised::ANOTHER_AMOUNT],
            'another currency' => [['currency' => 'USD'], AttemptRaised::ANOTHER_CURRENCY],
            'another attempt of ours' => [['externalReferenceId' => '11111111-1111-4111-8111-111111111111'], AttemptRaised::ANOTHER_REFERENCE],
            'a sum with a fraction' => [['value' => 25000.5], AttemptRaised::IN_REVIEW_AT_THE_GATEWAY],
            'no sum' => [['value' => null], AttemptRaised::AMOUNT_NOT_TOLD],
            'no currency' => [['currency' => null], AttemptRaised::AMOUNT_NOT_TOLD],
        ];
    }

    #[DataProvider('spellings')]
    public function test_the_same_sum_is_the_same_sum_however_it_is_written(mixed $written): void
    {
        $attempt = $this->started();
        $number = $this->zain->becomes($attempt->id, 'SUCCESS', ['value' => $written]);
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, $number);
    }

    public static function spellings(): array
    {
        return [[25000], [25000.0], ['25000'], ['25000.000']];
    }

    public function test_a_page_that_is_not_zaincashs_is_shown_to_nobody(): void
    {
        $this->zain->page = 'https://zaincash.iq.example.test/pay';
        $attempt = $this->opened();
        $this->assertStringNotContainsString('example.test', (string) $this->opensThePage($attempt)->headers->get('Location'));

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
    }

    public function test_an_open_page_is_not_ended_from_here_because_no_way_is_documented(): void
    {
        $attempt = $this->started();
        $calls = $this->zain->calls();

        $this->assertSame(PaymentState::WAITING, app(AsksTheProvider::class)->end(attemptId: $attempt->id)->state);
        $this->assertSame($calls, $this->zain->calls());
    }

    public function test_a_page_opened_again_while_the_first_request_is_on_its_way_makes_one_payment(): void
    {
        $attempt = $this->opened();
        $this->zain->meanwhile['init'] = fn () => $this->opensThePage($attempt);
        $this->opensThePage($attempt);

        $this->assertCount(1, $this->zain->transactions);
        $number = $this->zain->becomes($attempt->id, 'SUCCESS');
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_news_that_arrives_while_the_customer_comes_back_is_carried_out_once(): void
    {
        $attempt = $this->started();
        $number = $this->zain->becomes($attempt->id, 'SUCCESS');
        $this->zain->meanwhile['inquiry'] = fn () => $this->isTold($this->zain->notification($number));
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, $number);
        $this->assertSame([1, 1], [array_sum(CountsWhatWasPaidFor::$times), PaymentAttempt::query()->count()]);
    }
}

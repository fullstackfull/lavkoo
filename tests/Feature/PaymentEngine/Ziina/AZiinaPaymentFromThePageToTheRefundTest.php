<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentNotice;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\Ziina\ZiinaConnector;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\PaysWithZiinaThroughTheEngine;
use Tests\Support\Payments\SimulatedZiina;
use Tests\TestCase;

/** One payment through the shop's own pages, the engine's accounts and attempts, and back to the customer's card. Ziina itself is simulated. */
final class AZiinaPaymentFromThePageToTheRefundTest extends TestCase
{
    use PaysWithZiinaThroughTheEngine;

    /** @return array<string, array{string, string, PaymentState, string|null}> */
    public static function howItEnds(): array
    {
        return [
            'paid' => ['completed', 'success_url', PaymentState::COLLECTED, 'payment-success'],
            'the bank is not done' => ['pending', 'success_url', PaymentState::WAITING, null],
            'declined' => ['failed', 'failure_url', PaymentState::FAILED, 'payment-fail'],
            'called off' => ['canceled', 'cancel_url', PaymentState::CANCELLED, 'payment-fail'],
        ];
    }

    #[DataProvider('howItEnds')]
    public function test_the_customer_is_told_what_ziina_says_and_only_what_was_paid_is_given_back(string $status, string $by, PaymentState $state, ?string $page): void
    {
        $this->aShopWithZiina();
        $attempt = $this->onZiinasPage(amount: 99.95);
        self::assertSame([9995, 'AED', true, false], [$this->sentFor($attempt)['amount'], $this->sentFor($attempt)['currency_code'], $this->sentFor($attempt)['test'], $this->sentFor($attempt)['allow_tips']]);

        $this->comesBack(attempt: $attempt)->assertOk();
        $this->assertNotPaid($attempt);

        $this->ziina->becomes($attempt->providerReference, $status);
        $answer = $this->comesBack(attempt: $attempt, by: $by);
        $page === null ? $answer->assertOk() : $answer->assertRedirectContains($page);
        self::assertSame($state, $this->rowOf($attempt)->state);

        if ($state === PaymentState::COLLECTED) {
            $refund = $this->givesBack(attempt: $attempt, amount: '99.95', askedAs: 'all');
            $this->assertPaidOnce($attempt);
            self::assertSame([RefundState::WAITING, 9995, 'AED'], [$refund->state, $refund->units, $refund->currency]);
        } else {
            $this->assertNotPaid($attempt);
            $this->assertNotGivenBack('only_money_that_was_collected_is_given_back', $attempt, '99.95');
            self::assertSame([], $this->ziina->refunds());
        }
    }

    public function test_an_app_is_sent_back_to_an_address_of_the_shop_that_it_knows(): void
    {
        $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->update(['payment_platform' => 'app']);
        $this->ziina->becomes($attempt->providerReference, 'completed');

        $address = parse_url((string) $this->comesBack(attempt: $attempt)->headers->get('Location'));

        self::assertSame([parse_url(url('/'), PHP_URL_HOST), 'payment-success'], [$address['host'], basename($address['path'])]);
    }

    public function test_one_payment_of_ziina_never_pays_for_two_orders(): void
    {
        $ours = $this->aShopWithZiina();
        $company = $this->aCompanyIn('KW');
        $theirs = $this->aZiinaAccount(company: $company, token: 'token-of-another', secret: 'secret-of-another');
        $this->ziinaTakes(account: $theirs, market: 'KW', company: $company, currency: 'KWD');
        $first = $this->onZiinasPage(order: $this->anOrderOf(market: 'AE', company: (int) $ours->legal_entity_id));
        $second = $this->onZiinasPage(market: 'KW', currency: 'KWD', order: $this->anOrderOf(market: 'KW', company: $company));
        $this->ziina->becomes($first->providerReference, 'completed');

        $this->isNotified(account: $theirs, delivery: $this->ziina->notification($first->providerReference, 'secret-of-another'))->assertOk();
        self::assertSame('no_attempt_yet', PaymentNotice::query()->sole()->waits_for, 'It is no payment of this account.');
        app(AsksTheProvider::class)->read(attemptId: $second->id);
        $this->assertNotPaid($first);
        $this->assertNotPaid($second);

        $this->isNotified(account: $ours, delivery: $this->ziina->notification($first->providerReference, 'made-up-secret'));
        $this->assertPaidOnce($first);

        $this->ziina->becomes($second->providerReference, 'completed', ['id' => $first->providerReference]);
        app(AsksTheProvider::class)->read(attemptId: $second->id);
        $this->assertNotPaid($second);
        self::assertSame([AttemptRaised::ANOTHER_REFERENCE, 1], [$this->rowOf($second)->raised, $this->timesShownToAPerson($second)]);
    }

    public function test_ten_notifications_new_keys_a_late_return_and_two_refunds_move_the_money_once(): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        $accounts = app(MerchantAccounts::class);
        $accounts->switch(account: $account, on: false);
        $this->ziina->becomes($attempt->providerReference, 'completed');

        for ($time = 1; $time <= 10; $time++) {
            $this->isNotified(account: $account, delivery: $this->ziina->notification($attempt->providerReference, 'made-up-secret'));
        }
        $this->travel(20)->days();
        $this->comesBack(attempt: $attempt)->assertRedirectContains('payment-success');
        $this->assertPaidOnce($attempt);
        self::assertSame(1, DB::table(GatewayConfirmations::TABLE)->count());

        for ($time = 1; $time <= 10; $time++) {
            self::assertSame(3000, $this->givesBack(attempt: $attempt, amount: '30.00', askedAs: 'first')->units);
        }
        $this->assertNotGivenBack('this_is_more_than_what_is_left_to_give_back', $attempt, '70.01');
        $rest = $this->givesBack(attempt: $attempt, amount: '70.00', askedAs: 'second');
        self::assertSame(RefundState::WAITING, $rest->state, 'Asked for and not yet given back.');
        self::assertSame([3000, 7000], array_column($this->ziina->refunds(), 'amount'));

        $told = fn () => $this->isNotified(account: $account, delivery: $this->ziina->notification($rest->provider_reference, 'made-up-secret'))->assertOk();
        $told();
        self::assertSame(RefundState::WAITING, $rest->refresh()->state);
        $this->ziina->refundBecomes($rest->provider_reference, 'completed');
        $told();
        $told();
        self::assertSame(RefundState::GIVEN_BACK, $rest->refresh()->state);
        self::assertSame([3, PaymentNotice::HEARD], PaymentNotice::query()->where('refund_reference', $rest->provider_reference)->get()->map(static fn (PaymentNotice $one): array => [$one->deliveries, $one->state])->sole());
        self::assertSame('0', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($attempt)));
    }

    public function test_a_refund_ziina_refused_is_free_to_be_given_again_and_one_whose_answer_was_lost_is_read_and_not_sent_again(): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $this->comesBack(attempt: $attempt);

        $refused = $this->givesBack(attempt: $attempt, amount: '100.00', askedAs: 'first');
        $this->ziina->refundBecomes($refused->provider_reference, 'failed');
        $this->isNotified(account: $account, delivery: $this->ziina->notification($refused->provider_reference, 'made-up-secret'))->assertOk();
        self::assertSame([RefundState::REFUSED, '100'], [$refused->refresh()->state, app(GivesMoneyBack::class)->left(attempt: $this->rowOf($attempt))]);

        $this->ziina->losesTheNextAnswer();
        $lost = $this->givesBack(attempt: $attempt, amount: '60.00', askedAs: 'second');
        self::assertSame([RefundState::UNKNOWN, '40'], [$lost->state, app(GivesMoneyBack::class)->left(attempt: $this->rowOf($attempt))], 'It may have arrived, so it is not free.');
        $this->givesBack(attempt: $attempt, amount: '60.00', askedAs: 'second');
        self::assertCount(2, $this->ziina->askedTo('POST', '/refund'));

        $this->ziina->refundBecomes($lost->provider_reference, 'completed');
        $this->isNotified(account: $account, delivery: $this->ziina->notification($lost->provider_reference, 'made-up-secret'))->assertOk();
        self::assertSame(RefundState::GIVEN_BACK, $lost->refresh()->state);
        $this->assertPaidOnce($attempt);
    }

    public function test_the_tables_made_again_double_nothing_and_what_was_begun_ends_after_ziina_was_closed(): void
    {
        $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        $count = fn (): array => array_map(static fn (string $table): int => DB::table($table)->count(), ['payment_attempts', 'payment_account_assignments', 'payment_gateway_offers', 'payment_gateway_accounts', 'payment_requests']);
        $before = $count();

        $this->installTheTablesOfTheEngine();
        self::assertSame($before, $count());

        PaymentGatewayOffer::query()->update(['is_on' => false]);
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $this->travel(10)->minutes();
        self::assertSame(1, app(FollowsAttempts::class)->follow()['asked'], 'The clock asks where neither the customer nor a notification came.');
        $this->assertPaidOnce($attempt);
        self::assertSame(RefundState::WAITING, $this->givesBack(attempt: $attempt, amount: '100.00', askedAs: 'all')->state);
    }

    public function test_a_notification_that_is_forged_or_of_another_account_changes_nothing_and_no_address_is_registered(): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $asked = count($this->ziina->asked);

        foreach ([
            $this->ziina->notification($attempt->providerReference, 'not the secret'),
            $this->ziina->notification($attempt->providerReference, 'made-up-secret', from: '198.51.100.7'),
            SimulatedZiina::delivery(body: '{"event":"payment_intent.status.updated"}', secret: null),
        ] as $forged) {
            $this->isNotified(account: $account, delivery: $forged)->assertUnauthorized();
        }
        self::assertCount($asked, $this->ziina->asked);
        self::assertSame(0, PaymentNotice::query()->count());
        $this->assertNotPaid($attempt);

        $this->comesBack(attempt: $attempt);
        $this->givesBack(attempt: $attempt, amount: '10.00', askedAs: 'one');
        app(MerchantAccounts::class)->check(account: $account);
        self::assertSame([], $this->ziina->askedTo('POST', '/webhook'));
        self::assertSame('https://another-program.example.invalid/made-up-token', $this->ziina->webhookOf('made-up-token'), 'The address of the other program stands.');
    }

    /** @return array<string, array{array<string, mixed>, AttemptRaised}> */
    public static function moneyThatIsNotAsItWasAskedFor(): array
    {
        return [
            'less money' => [['amount' => 9999], AttemptRaised::ANOTHER_AMOUNT],
            'a tip on top' => [['tip_amount' => 500], AttemptRaised::ANOTHER_AMOUNT],
            'less money and a tip that makes it up' => [['amount' => 9500, 'tip_amount' => 500], AttemptRaised::ANOTHER_AMOUNT],
            'a figure that is not whole' => [['amount' => 9999.5], AttemptRaised::AMOUNT_NOT_TOLD],
            'another currency' => [['currency_code' => 'SAR'], AttemptRaised::ANOTHER_CURRENCY],
            'another account' => [['account_id' => 'another'], AttemptRaised::ANOTHER_MERCHANT],
            'the page of another attempt' => [['success_url' => 'https://shop.example.invalid/?payment_attempt=another'], AttemptRaised::ANOTHER_REFERENCE],
        ];
    }

    /** @param array<string, mixed> $instead */
    #[DataProvider('moneyThatIsNotAsItWasAskedFor')]
    public function test_money_that_disagrees_pays_for_nothing_and_is_put_before_a_person(array $instead, AttemptRaised $why): void
    {
        $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        $this->ziina->becomes($attempt->providerReference, 'completed', $instead);

        $this->comesBack(attempt: $attempt)->assertOk();

        $this->assertNotPaid($attempt);
        self::assertSame([PaymentState::IN_REVIEW, $why], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        self::assertSame(1, $this->timesShownToAPerson($attempt));
    }

    public function test_the_notification_may_come_before_the_customer_and_the_page_may_be_closed_and_opened_again(): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->onZiinasPage(lines: [5]);
        $page = 'https://pay.ziina.com/payment_intent/' . $attempt->providerReference;

        $this->opensThePage(attempt: $attempt)->assertRedirect($page);
        $this->get(route('ziina.pay', ['payment_id' => $attempt->paymentRequestId]))->assertRedirect($page);
        self::assertCount(1, $this->ziina->askedTo('POST', '/payment_intent'));

        app(MerchantAccounts::class)->renewKeys(account: $account, secrets: [ZiinaConnector::WEBHOOK_SECRET => 'a-new-secret']);
        $this->ziina->isDown();
        $this->comesBack(attempt: $attempt)->assertOk();
        self::assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
        $this->ziina->isDown(false);

        $this->ziina->becomes($attempt->providerReference, 'completed');
        $this->isNotified(account: $account->refresh(), delivery: $this->ziina->notification($attempt->providerReference, 'a-new-secret'));
        $this->assertPaidOnce($attempt);
        $this->comesBack(attempt: $attempt)->assertRedirectContains('payment-success');
        $this->isNotified(account: $account, delivery: $this->ziina->notification($attempt->providerReference, 'a-new-secret'));
        $this->assertPaidOnce($attempt);
    }

    public function test_a_card_that_works_after_one_that_was_declined_still_pays(): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->onZiinasPage();
        $this->ziina->becomes($attempt->providerReference, 'failed');
        $this->comesBack(attempt: $attempt, by: 'failure_url')->assertRedirectContains('payment-fail');

        $this->ziina->becomes($attempt->providerReference, 'completed');
        $this->isNotified(account: $account, delivery: $this->ziina->notification($attempt->providerReference, 'made-up-secret'));

        $this->assertPaidOnce($attempt);
    }

    public function test_a_start_whose_answer_was_lost_is_never_sent_again_and_is_found_by_a_notification_that_names_it(): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->aZiinaPayment(lines: [5]);
        $this->ziina->losesTheNextAnswer();
        $this->opensThePage(attempt: $attempt)->assertOk();
        $this->opensThePage(attempt: $attempt)->assertOk();
        $this->travel(10)->minutes();
        app(FollowsAttempts::class)->follow();
        self::assertSame(PaymentState::UNKNOWN, $this->rowOf($attempt)->state);
        self::assertCount(1, $this->ziina->askedTo('POST', '/payment_intent'));

        try {
            $this->aZiinaPayment(lines: [5]);
            self::fail('The same basket was sent to be paid a second time.');
        } catch (PaymentIsStillDecidedException $refusal) {
            self::assertFalse($refusal->isTaken);
        }

        $id = $this->ziina->intentIds()[0];
        $this->ziina->becomes($id, 'completed');
        $this->isNotified(account: $account, delivery: $this->ziina->notification($id, 'made-up-secret'))->assertOk();
        self::assertSame('no_attempt_yet', PaymentNotice::query()->sole()->waits_for, 'One that does not name our attempt finds nothing.');
        $this->isNotified(account: $account, delivery: $this->namesOurAttempt(intent: $id));
        $this->assertPaidOnce($attempt);
        self::assertSame(1, PaymentAttempt::query()->count());

        $this->travel(16)->minutes();
        $this->artisan('payments:follow-up')->assertSuccessful();
        self::assertSame([PaymentNotice::HEARD], PaymentNotice::query()->distinct()->pluck('state')->all(), 'The one that came too early is heard again once the payment is known.');
        $this->assertPaidOnce($attempt);
    }

    /** @return array<string, array{bool, AttemptRaised}> */
    public static function afterAPersonEndedIt(): array
    {
        return ['nobody paid again' => [false, AttemptRaised::AFTER_A_PERSON_ENDED_IT], 'the basket was paid again' => [true, AttemptRaised::COLLECTED_TWICE]];
    }

    #[DataProvider('afterAPersonEndedIt')]
    public function test_a_person_ends_a_payment_ziina_never_answered_and_money_that_comes_after_all_writes_no_order(bool $isPaidAgain, AttemptRaised $raised): void
    {
        $account = $this->aShopWithZiina();
        $attempt = $this->aZiinaPayment(lines: [5]);
        $this->ziina->losesTheNextAnswer();
        $this->opensThePage(attempt: $attempt)->assertOk();
        $ends = fn () => app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'Not in the app of Ziina', by: 12);

        try {
            $ends();
            self::fail('It was ended while the customer may still be paying.');
        } catch (DomainException $refusal) {
            self::assertSame('wait_half_an_hour_before_you_end_this_payment_the_customer_may_be_paying', $refusal->getMessage());
        }
        $this->travel(31)->minutes();
        self::assertSame(PaymentState::CANCELLED, $ends()->state);

        $orders = [];
        if ($isPaidAgain) {
            $again = $this->onZiinasPage(lines: [5]);
            $this->ziina->becomes($again->providerReference, 'completed');
            $this->comesBack(attempt: $again)->assertRedirectContains('payment-success');
            $this->assertPaidOnce($again);
            $orders = [$again->paymentRequestId => 1];
        }

        $late = $this->ziina->intentIds()[0];
        $this->ziina->becomes($late, 'completed');
        for ($time = 1; $time <= 3; $time++) {
            $this->isNotified(account: $account, delivery: $this->namesOurAttempt(intent: $late))->assertOk();
        }
        $row = $this->rowOf($attempt);
        self::assertSame([PaymentState::COLLECTED, $raised, $late, 1], [$row->state, $row->raised, $row->provider_reference, $this->timesShownToAPerson($attempt)]);
        self::assertSame($orders, CountsWhatWasPaidFor::$times, 'The late money writes no order.');

        $this->givesBack(attempt: $attempt, amount: '100.00', askedAs: 'came too late');
        self::assertSame([$late], array_column($this->ziina->refunds(), 'payment_intent_id'), 'What came too late goes back to the payment it came from.');
    }

    public function test_an_answer_only_a_person_can_judge_is_on_their_list(): void
    {
        $account = $this->aShopWithZiina();
        PaymentGatewayAccount::query()->update(['external_merchant' => null]);
        $attempt = $this->onZiinasPage();
        $this->ziina->becomes($attempt->providerReference, 'completed', ['account_id' => 'another']);

        $this->isNotified(account: $account->refresh(), delivery: $this->ziina->notification($attempt->providerReference, 'made-up-secret'))->assertOk();

        $this->assertNotPaid($attempt);
        self::assertSame([PaymentState::IN_REVIEW, AttemptRaised::IN_REVIEW_AT_THE_GATEWAY, 1], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised, $this->timesShownToAPerson($attempt)]);
    }

    public function test_the_figures_of_the_order_the_payment_the_settlement_and_the_refund_are_kept_apart_and_agree(): void
    {
        $company = $this->aCompanyIn('SA');
        $account = $this->aZiinaAccount(company: $company);
        $this->ziinaTakes(account: $account, market: 'SA', company: $company, currency: 'SAR');
        $order = $this->anOrderOf(market: 'SA', company: $company, amount: 100);
        $attempt = $this->onZiinasPage(market: 'SA', currency: 'SAR', order: $order);
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $this->comesBack(attempt: $attempt);

        $row = $this->rowOf($attempt);
        self::assertSame([$order, '100', 'SAR', 10000], [(int) $row->order_id, $row->amount, $row->currency, $row->units]);
        self::assertSame([9700, 'AED', 300], [$row->kept['settled_units'], $row->kept['settled_currency'], $row->kept['fee_units']], 'In dirhams, as Ziina says it and not as we would count it.');
        self::assertSame([(int) $company->id, $account->id, null], [$row->company_id, $row->account_id, $row->settlement_profile_id], 'Nobody wrote yet where it is booked.');
        self::assertStringNotContainsString(SimulatedZiina::LAST_FOUR, (string) json_encode([$row->getAttributes(), DB::table('payment_attempt_events')->get()]));

        $refund = $this->givesBack(attempt: $attempt, amount: '25.50', askedAs: 'one');
        self::assertSame([2550, 'SAR'], [$refund->units, $refund->currency]);
        $this->assertPaidOnce($attempt);
        self::assertSame([$attempt->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
    }

    /** With the address of ours the documentation says an answer carries, and so perhaps a notification ("With a key", 8). */
    private function namesOurAttempt(string $intent): Request
    {
        return SimulatedZiina::delivery(body: (string) json_encode(['event' => 'payment_intent.status.updated', 'data' => $this->ziina->intent($intent)]), secret: 'made-up-secret');
    }

    private function assertNotGivenBack(string $because, Attempt $attempt, string $amount): void
    {
        try {
            $this->givesBack(attempt: $attempt, amount: $amount, askedAs: 'refused');
            self::fail('It was given back.');
        } catch (DomainException $refusal) {
            self::assertSame($because, $refusal->getMessage());
        }
    }
}

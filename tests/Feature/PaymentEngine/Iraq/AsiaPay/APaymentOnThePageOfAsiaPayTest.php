<?php

namespace Tests\Feature\PaymentEngine\Iraq\AsiaPay;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayAccount;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayConnector;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;

/** Against a simulator alone. */
final class APaymentOnThePageOfAsiaPayTest extends AsiaPayTestCase
{
    public function test_twenty_five_thousand_dinars_are_asked_for_as_they_are_and_settle_by_the_answer_of_asiapay(): void
    {
        Carbon::setTestNow('2027-01-01T10:00:00Z');
        $attempt = $this->aPayment();
        $page = $this->opensThePage($attempt)->assertRedirect()->headers->get('Location');
        $asked = $this->provider->bodiesOf('preOrder')[0]['biz_content'];

        $this->assertStringStartsWith('https://apitest.asiapay.iq:5443/payment/web/paygate?', $page);
        $this->assertSame(
            ['BuyGoods', 'MC-1', 'app-MC-1', $this->numberOf($attempt), '25000.00', 'IQD', 'Checkout', '30m'],
            array_map(static fn (string $name): string => $asked[$name], ['business_type', 'merch_code', 'appid', 'merch_order_id', 'total_amount', 'trans_currency', 'trade_type', 'timeout_express']),
        );
        $this->assertStringContainsString($attempt->id, $asked['redirect_url']);
        $this->assertStringContainsString($this->account->webhook_path_token, $asked['notify_url']);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $reference = $this->provider->pay($this->numberOf($attempt));
        $this->assertSame('25000.00', $this->provider->orders[$this->numberOf($attempt)]['amount']);
        $this->comesBack($attempt)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_coming_back_is_not_paying_and_who_never_comes_back_is_settled_by_the_notification(): void
    {
        $attempt = $this->started($this->aPayment());
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $reference = $this->provider->pay($this->numberOf($attempt));
        $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();
        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_the_same_notification_ten_times_and_a_late_one_settle_once(): void
    {
        $attempt = $this->started($this->aPayment());
        $reference = $this->provider->pay($this->numberOf($attempt));
        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();
        }
        Carbon::setTestNow(now()->addDays(2));
        $this->isTold($this->provider->notification($this->numberOf($attempt), as: ['notify_time' => '1767434400000']))->assertOk();

        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_a_notification_alone_is_not_money(): void
    {
        $attempt = $this->started($this->aPayment());
        $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    #[DataProvider('forgeries')]
    public function test_a_forged_notification_is_refused_and_nothing_is_asked(string $how): void
    {
        $attempt = $this->started($this->aPayment());
        $number = $this->numberOf($attempt);
        $this->provider->pay($number);
        $true = json_decode($this->provider->notification($number), true);
        $asked = count($this->provider->asked);
        $unsigned = static fn (string $head): string => rtrim(strtr(base64_encode($head), '+/', '-_'), '=') . '.' . explode('.', $true['sign'])[1] . '.';

        $this->isTold(match ($how) {
            'another key' => $this->provider->notification($number, signedWith: 'a-guess'),
            'no signature' => json_encode(array_diff_key($true, ['sign' => 1])),
            'changed after it was signed' => json_encode([...$true, 'total_amount' => '1.000']),
            'no algorithm' => json_encode([...$true, 'sign' => $unsigned('{"alg":"none"}')]),
            // A true JWT of this key, about something else: an answer of AsiaPay for example.
            'signed for another order' => json_encode([...$true, 'sign' => $this->provider->signed(content: ['msg' => 'success', 'merch_order_id' => 'another'], key: 'signs-MC-1')]),
            'signed without an order' => json_encode([...$true, 'sign' => $this->provider->signed(content: ['msg' => 'success'], key: 'signs-MC-1')]),
            'another application' => $this->provider->notification($number, as: ['appid' => 'app-of-nobody']),
            'not JSON' => 'PAY_SUCCESS',
        })->assertUnauthorized();

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertCount($asked, $this->provider->asked);
    }

    public static function forgeries(): array
    {
        $ways = ['another key', 'no signature', 'changed after it was signed', 'no algorithm', 'signed for another order', 'signed without an order', 'another application', 'not JSON'];

        return array_combine($ways, array_map(static fn (string $way): array => [$way], $ways));
    }

    public function test_a_notification_of_another_account_changes_nothing_at_this_one(): void
    {
        $there = $this->aShopOnAPage(gateway: AsiaPayConnector::KEY, merchant: 'MC-2', secrets: $this->keysOf(merchant: 'MC-2'), market: 'KW');
        $here = $this->started($this->aPayment());
        $other = $this->started($this->aPayment(market: 'KW'));
        $reference = $this->provider->pay($this->numberOf($other));
        $notification = $this->provider->notification($this->numberOf($other));

        $this->isTold($notification)->assertUnauthorized();
        $this->isTold($this->provider->notification($this->numberOf($here)), at: $there)->assertUnauthorized();
        $this->assertStands(PaymentState::WAITING, $here);
        $this->isTold($notification, at: $there)->assertOk();
        $this->assertSettledOnce($other, $reference);
    }

    /** @param array<string, string> $as */
    #[DataProvider('whatIsNotWhatWasAskedFor')]
    public function test_another_amount_or_currency_waits_for_a_person(array $as, AttemptRaised $raised): void
    {
        $attempt = $this->started($this->aPayment());
        $this->provider->pay($this->numberOf($attempt), as: $as);
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
        $this->assertSame($raised, $this->rowOf($attempt)->raised);
    }

    public static function whatIsNotWhatWasAskedFor(): array
    {
        return [
            'less' => [['amount' => '24999.99'], AttemptRaised::ANOTHER_AMOUNT],
            'a thousand times less' => [['amount' => '25.00'], AttemptRaised::ANOTHER_AMOUNT],
            'dollars' => [['currency' => 'USD'], AttemptRaised::ANOTHER_CURRENCY],
        ];
    }

    public function test_an_answer_about_another_order_settles_nothing(): void
    {
        $attempt = $this->started($this->aPayment());
        $this->provider->pay($this->numberOf($attempt), as: ['tells' => str_repeat('a', 32)]);
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertSame('answer_about_another_payment', $this->saidLast($attempt));
    }

    public function test_a_word_nobody_documented_is_neither_paid_nor_refused(): void
    {
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $attempt = $this->started($this->aPayment(order: $order));
        $this->provider->orders[$this->numberOf($attempt)]['status'] = 'PAY_FAILED_MAYBE';
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertNothingOpensFor($order, FakeConnector::KEY, 25000);
    }

    public function test_while_its_page_can_be_paid_no_other_gateway_opens_and_the_same_page_is_shown_again(): void
    {
        Carbon::setTestNow('2027-01-01T10:00:00Z');
        $this->alsoOffersAnother();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $attempt = $this->started($this->aPayment(order: $order));
        $this->assertSame([ShownToPay::LINK, '2027-01-01T10:30:00Z'], [$attempt->shown->as, $attempt->shown->endsAt]);

        $this->assertNothingOpensFor($order, FakeConnector::KEY, 25000);
        $this->opensThePage($attempt)->assertRedirect($attempt->shown->text);
        $this->assertSame(1, $this->provider->timesAsked('preOrder'));

        Carbon::setTestNow('2027-01-01T10:31:00Z');
        $other = $this->anAttempt(market: 'IQ', currency: 'IQD', amount: 25000, order: $order);
        $this->assertSame(FakeConnector::KEY, $other->route->gateway);
    }

    public function test_an_order_whose_answer_was_lost_is_undecided_and_no_other_gateway_opens(): void
    {
        $this->alsoOffersAnother();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $this->provider->loseTheAnswerTo('preOrder');
        $attempt = $this->started($this->aPayment(order: $order));

        $this->assertStands(PaymentState::UNKNOWN, $attempt);
        $this->assertNothingOpensFor($order, FakeConnector::KEY, 25000);

        $reference = $this->provider->pay($this->numberOf($attempt));
        $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();
        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_what_asiapay_declines_or_never_heard_of_failed_and_may_be_tried_again(): void
    {
        $this->provider->loseTheAnswerTo('token');
        $unheard = $this->started($this->aPayment());
        $this->assertStands(PaymentState::FAILED, $unheard);
        $this->assertSame('not_sent_no_token', $this->saidLast($unheard));
        $this->assertSame(0, $this->provider->timesAsked('preOrder'));

        $declined = $this->aPayment();
        $this->provider->orders[$this->numberOf($declined)] = ['merchant' => 'MC-1', 'status' => 'WAIT_PAY'];
        $this->assertStands(PaymentState::FAILED, $this->started($declined));
        $this->assertSame('preorder_http_200_60200001', $this->saidLast($declined));
    }

    public function test_a_page_that_is_not_of_asiapay_is_not_opened(): void
    {
        foreach (['https://asiapay.iq.example.test/p', 'http://apitest.asiapay.iq:5443/p', 'https://pay.asiapay.iq/p', 'https://apitest.asiapay.iq:5443@example.test/p', 'https://www.asiapay.com/p'] as $page) {
            $this->provider->pageAt = $page;
            $attempt = $this->aPayment();
            $this->assertNull($this->opensThePage($attempt)->headers->get('Location'), $page);
            $this->assertStands(PaymentState::UNKNOWN, $attempt);
        }
    }

    public function test_an_amount_finer_than_asiapay_takes_is_refused_before_a_call_and_is_not_rounded(): void
    {
        $this->started($this->aPayment(amount: 25000.5));
        $this->assertSame('25000.50', $this->provider->bodiesOf('preOrder')[0]['biz_content']['total_amount']);

        $asked = count($this->provider->asked);
        try {
            $this->aPayment(amount: 25000.125);
            $this->fail('An amount was taken that AsiaPay cannot be told.');
        } catch (PaymentWayNotOfferedException $refused) {
            $this->assertSame(ExclusionReason::AMOUNT_NOT_EXACT, $refused->reason);
        }
        $this->assertCount($asked, $this->provider->asked);
    }

    public function test_opened_twice_at_once_makes_one_order(): void
    {
        $attempt = $this->aPayment();
        $this->provider->meanwhile = fn () => $this->opensThePage($attempt);
        $this->opensThePage($attempt);
        $this->opensThePage($attempt);

        $this->assertSame(1, $this->provider->timesAsked('preOrder'));
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    #[DataProvider('addresses')]
    public function test_a_real_account_is_called_at_the_address_of_its_contract_and_a_test_one_never_is(string $environment, string $written, ?string $called): void
    {
        $account = new AccountInUse(id: 1, gateway: 'asiapay', environment: $environment, region: null, externalMerchant: null, credentials: ['base_url' => $written]);

        $this->assertSame($called, AsiaPayAccount::addressOf(account: $account));
    }

    public static function addresses(): array
    {
        return [
            'a test account' => ['test', '', 'https://apitest.asiapay.iq:5443/apiaccess'],
            'a test account with a real address' => ['test', 'https://api.asiapay.iq/apiaccess', 'https://apitest.asiapay.iq:5443/apiaccess'],
            'a real one' => ['live', 'https://api.asiapay.iq/apiaccess/', 'https://api.asiapay.iq/apiaccess'],
            'a real one without an address' => ['live', '', null],
            'a real one with the test address' => ['live', 'https://APITEST.asiapay.iq/apiaccess', null],
            'a real one elsewhere' => ['live', 'https://asiapay.iq.example.test', null],
            'a real one without encryption' => ['live', 'http://api.asiapay.iq', null],
        ];
    }

    public function test_the_check_asks_for_a_token_and_makes_nothing(): void
    {
        $check = fn (array $instead) => app(AsiaPayConnector::class)->check(account: new AccountInUse(
            id: 1, gateway: 'asiapay', environment: 'test', region: null, externalMerchant: 'MC-1', credentials: [...$this->keysOf('MC-1'), ...$instead],
        ));

        $this->assertSame([true, true], [$check([])->asked, $check([])->passed]);
        $this->assertSame([true, false, 'asiapay_check_keys_refused'], array_values(array_slice((array) $check(['app_secret' => 'wrong']), 0, 3)));
        $this->assertSame([false, false, 'asiapay_check_keys_missing'], array_values(array_slice((array) $check(['private_key' => '']), 0, 3)));
        $this->assertSame([false, false, 'asiapay_check_another_merchant'], array_values(array_slice((array) $check(['merchant_code' => 'MC-9']), 0, 3)));
        $this->assertSame([], $this->provider->orders);
    }

    private function alsoOffersAnother(): void
    {
        $company = $this->account->legal_entity_id;
        $this->anAssignment(account: $this->aMerchant(company: $company, country: 'IQ'), market: 'IQ', company: $company, currency: 'IQD');
        $this->isOffered(market: 'IQ');
    }
}

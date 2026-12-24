<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\BnplPaymentStart;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\GatewayAccountRegistry;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;

/**
 * The address a customer who pays later is sent to starts one attempt at one stored payment, and reads nothing else (D2-09).
 *
 * The payment itself was written by the app's own payment start, over the real route and a real basket, so the row, its market and the account it is
 * stamped with are production's. What is asked here is everything between that row and the provider's page: which figure is asked for, who is asked
 * and through whose account, what is written down before the call, and what a customer gets who opens the same address again.
 */
class APayLaterPaymentIsStartedFromItsStoredRowTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;

    /** @var list<string> why each refused payment was not started, as the log has it */
    private array $refusals = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();

        Event::listen(MessageLogged::class, function (MessageLogged $message): void {
            if ($message->message === 'bnpl.a_payment_was_not_started') {
                $this->refusals[] = $message->context['reason'];
            }
        });
    }

    private function assertToldThatItDidNotGoThrough(TestResponse $answer): void
    {
        $this->assertStringContainsString('/payment-fail?', (string) $answer->assertRedirect()->headers->get('location'));
    }

    /** @return list<array{int, string, ?string}> number, status and the provider's name of every attempt, in order */
    private function attempts(): array
    {
        return BnplPaymentAttempt::query()->orderBy('id')->get()
            ->map(static fn (BnplPaymentAttempt $attempt): array => [$attempt->attempt_number, $attempt->status, $attempt->provider_reference])->all();
    }

    // ---------------------------------------------------------------- what is asked for

    public function test_the_provider_is_asked_for_what_the_stored_payment_says_whatever_the_address_says(): void
    {
        $account = $this->anAccountIn('KW');
        $payment = $this->aStartedPayment();

        $this->get('/payment/bnpl/pay?payment_id=' . $payment->id . '&payment_amount=0.001&amount=0.001&currency_code=SAR&payment_method=tamara&storefront=SA')
            ->assertRedirect(self::THE_PROVIDERS_PAGE);

        $attempt = $this->theLastAttempt();
        $asked = $this->provider->intent;
        $this->assertSame([$payment->id, 'KW', '30.000', 'KWD'], [$asked->paymentRequestId, $asked->storefrontCountry, $asked->amount, $asked->currency]);
        $this->assertSame([['operation' => 'start', 'amount' => '30.000', 'key' => $attempt->external_identifier]], $this->provider->calls);
        $this->assertSame(route('bnpl.return', ['reference' => $attempt->external_identifier]), $asked->returnUrl);
        $this->assertSame($account, $this->provider->account->id, 'asked through the account of the storefront the basket belongs to');

        $this->assertSame(
            ['tabby', $payment->id, 1, 'prov-1', 'KW', '30.000', 'KWD', 'redirected', 'test', 'app'],
            array_values($attempt->only([
                'provider', 'payment_request_id', 'attempt_number', 'provider_reference', 'storefront_country', 'requested_amount', 'requested_currency',
                'status', 'mode', 'platform',
            ])),
        );
        $this->assertSame(0, (int) $payment->refresh()->is_paid);
        $this->assertSame(0, $this->ordersPlaced(), 'nothing is sold until the provider says so');
    }

    private function anAccountIn(string $country): int
    {
        return (int) DB::table('payment_gateway_accounts')->where('storefront_country', $country)->value('id');
    }

    public function test_the_attempt_and_its_name_are_written_down_before_the_provider_is_asked(): void
    {
        $payment = $this->aStartedPayment();
        $written = null;
        $openTransactions = null;
        $before = DB::transactionLevel();
        $this->provider->whileTheNextIsHeld(function () use (&$written, &$openTransactions): void {
            $written = $this->theLastAttempt()->only(['external_identifier', 'status', 'provider_reference', 'requested_amount', 'requested_currency']);
            $openTransactions = DB::transactionLevel();
        });

        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame([
            'external_identifier' => $this->provider->calls[0]['key'],
            'status' => 'created',
            'provider_reference' => null,
            'requested_amount' => '30.000',
            'requested_currency' => 'KWD',
        ], $written);
        $this->assertSame($before, $openTransactions, 'and it is committed by then, or a lost connection would take it away again');
    }

    // ---------------------------------------------------------------- asked again at this moment

    /** @return array<string, array{string, string}> */
    public static function whatMayHaveChangedSinceTheCheckout(): array
    {
        return [
            'the company has no active account any more' => ['account', BnplEligibility::NO_ACCOUNT],
            'the shop went live and this payment is stamped with the test account' => ['environment', BnplEligibility::NO_ACCOUNT],
            'the provider no longer takes so little' => ['range', 'the_order_is_below_this_gateways_minimum'],
            'the provider withdrew the market' => ['market', 'no_market_confirmation'],
            'there is no adapter any more' => ['adapter', BnplEligibility::NO_ADAPTER],
        ];
    }

    #[DataProvider('whatMayHaveChangedSinceTheCheckout')]
    public function test_whether_the_method_may_be_used_is_asked_again_when_the_payment_starts(string $changed, string $refusal): void
    {
        $payment = $this->aStartedPayment();
        match ($changed) {
            'account' => $this->theAccountIsSwitchedOff(),
            'environment' => $this->theShopGoesLive(),
            'range' => config(['gcc.payments.bnpl.amount_ranges.tabby.KW.KWD.minimum' => '30.001']),
            'market' => config(['gcc.payments.capabilities.gateways.tabby.KW.confirmed' => false]),
            'adapter' => app()->forgetInstance('bnpl.provider.tabby'),
        };

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertCount(1, $this->refusals);
        $this->assertSame($this->theRefusalOf($refusal), $this->refusals[0]);
        $this->assertSame([], $this->attempts(), 'an attempt is a thing that was asked for, and nothing was');
        $this->assertSame([], $this->provider->calls);
    }

    private function theAccountIsSwitchedOff(): void
    {
        DB::table('payment_gateway_accounts')->update(['status' => 0]);
        app(GatewayAccountRegistry::class)->flush();
    }

    private function theShopGoesLive(): void
    {
        $this->anAccountWithTheProvider('KW', environment: 'live');
        config(['gcc.payments.bnpl.environment' => 'live']);
    }

    // The register and the range word their own refusals; what matters here is that it is THEIR refusal that is answered.
    private function theRefusalOf(string $refusal): string
    {
        return match ($refusal) {
            BnplEligibility::NO_ACCOUNT, BnplEligibility::NO_ADAPTER => $refusal,
            default => (string) app(BnplEligibility::class)->refusalFor('tabby', 'KW', 'KWD', '30.000'),
        };
    }

    public function test_a_payment_that_is_paid_already_is_asked_for_nowhere_and_is_not_called_a_failure(): void
    {
        $payment = $this->aStartedPayment();
        DB::table('payment_requests')->where('id', $payment->id)
            ->update(['is_paid' => 1, 'transaction_id' => 'paid-with-something-else', 'payment_method' => 'tabby']);

        $this->assertStringContainsString('/payment-success?', (string) $this->openThePayPageOf($payment)->headers->get('location'));

        $this->assertSame([BnplPaymentStart::NO_LONGER_THE_SAME], $this->refusals);
        $this->assertSame([], $this->attempts());
        $this->assertSame([], $this->provider->calls);
    }

    public function test_a_figure_that_changes_while_the_payment_is_being_started_is_not_asked_for(): void
    {
        $payment = $this->aStartedPayment();
        $changed = false;
        DB::listen(function ($query) use ($payment, &$changed): void {
            if (!$changed && str_contains($query->sql, 'carts')) {
                $changed = true;
                DB::table('payment_requests')->where('id', $payment->id)->update(['payment_amount' => 31]);
            }
        });

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertTrue($changed, 'the basket was read');
        $this->assertSame([BnplPaymentStart::NO_LONGER_THE_SAME], $this->refusals);
        $this->assertSame([], $this->provider->calls);
    }

    public function test_only_an_order_is_paid_later(): void
    {
        $topUp = $this->aStartedPayment();
        $topUp->update(['attribute' => 'add_funds_to_wallet', 'success_hook' => 'add_fund_to_wallet_success']);

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($topUp));

        $this->assertSame([BnplPaymentStart::NOT_TO_BE_PAID_THIS_WAY], $this->refusals);
        $this->assertSame([], $this->provider->calls);
    }

    public function test_an_address_that_names_no_payment_to_be_paid_later_is_no_page(): void
    {
        $cardPayment = $this->aPaymentRow(['payment_method' => 'paymob_accept']);

        foreach (['', '?payment_id=', '?payment_id=1', '?payment_id[]=1', '?payment_id=' . Str::uuid(), '?payment_id=' . $cardPayment] as $query) {
            $this->get('/payment/bnpl/pay' . $query)->assertNotFound();
        }

        $this->assertSame([], $this->attempts());
        $this->assertSame([], $this->provider->calls);
    }

    // ---------------------------------------------------------------- what the provider answers

    public function test_a_start_whose_answer_was_lost_stays_on_record_and_the_customer_may_try_again_at_once(): void
    {
        $payment = $this->aStartedPayment();
        $this->provider->willNotAnswer('start');

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertSame([BnplPaymentStart::NOT_ANSWERED], $this->refusals);
        $this->assertSame([[1, 'created', null]], $this->attempts());
        $lost = $this->theLastAttempt();
        $this->assertSame($lost->external_identifier, $this->provider->calls[0]['key'], 'the provider has the name to ask about it by');

        $this->provider->willAnswerTo('start', $this->thePageOfTheProvider('prov-2'));
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame([[1, 'created', null], [2, 'redirected', 'prov-2']], $this->attempts());
        $this->assertNotSame($lost->external_identifier, $this->theLastAttempt()->external_identifier);
        $this->assertNull($this->theLastAttempt()->last_error_code);
    }

    public function test_a_refusal_of_the_provider_is_kept_in_its_own_words_and_the_customer_may_choose_again(): void
    {
        $payment = $this->aStartedPayment();
        $this->provider->willAnswerTo('start', BnplProviderOutcome::failed(code: 'not_eligible', message: 'The buyer is not eligible.'));

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertSame(['not_eligible'], $this->refusals);
        $this->assertSame(
            ['failed', 'not_eligible', 'The buyer is not eligible.'],
            array_values($this->theLastAttempt()->only(['status', 'last_error_code', 'last_error_message'])),
        );
    }

    /** @return array<string, array{?string}> */
    public static function addressesNobodyIsSentTo(): array
    {
        return [
            'none' => [null],
            'one that is not encrypted' => ['http://checkout.provider.example/session/1'],
            'a script' => ['javascript:alert(1)'],
            'one that begins at no host' => ['//checkout.provider.example/session/1'],
        ];
    }

    #[DataProvider('addressesNobodyIsSentTo')]
    public function test_an_accepted_payment_without_a_secure_page_is_closed_because_nobody_could_finish_it(?string $page): void
    {
        $payment = $this->aStartedPayment();
        $this->provider->willAnswerTo('start', new BnplProviderOutcome(status: AttemptStatus::Created, providerReference: 'prov-1', redirectUrl: $page));

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertSame([BnplPaymentStart::NO_ADDRESS], $this->refusals);
        $this->assertSame([[1, 'failed', 'prov-1']], $this->attempts());
    }

    public function test_an_answer_that_names_another_attempts_promise_starts_nothing(): void
    {
        $this->anAttempt(AttemptStatus::Redirected, ['provider_reference' => 'prov-1']);
        $payment = $this->aStartedPayment();

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertSame(['the_answer_is_about_another_promise'], $this->refusals);
        $this->assertSame(['failed', null], [$this->theLastAttempt()->status, $this->theLastAttempt()->provider_reference]);
    }

    public function test_a_promise_made_on_the_spot_is_concluded_like_any_other(): void
    {
        $payment = $this->aStartedPayment();
        $authorised = new BnplProviderOutcome(status: AttemptStatus::Authorised, providerReference: 'prov-1', amount: '30.000', currency: 'KWD');
        $this->provider->willAnswerTo('start', $authorised)->willAnswerTo('read', $authorised);

        $answer = $this->openThePayPageOf($payment);

        $answer->assertRedirect(route('bnpl.return', ['reference' => $this->theLastAttempt()->external_identifier]));
        $this->assertSame(0, $this->ordersPlaced(), 'the page of the start concludes nothing itself');
        $this->assertStringContainsString('/payment-success?', (string) $this->comeBackFrom($this->theLastAttempt())->headers->get('location'));
        $this->assertSame(1, $this->ordersPlaced());
    }

    // ---------------------------------------------------------------- the same address, opened again

    public function test_a_customer_who_comes_back_and_opens_it_again_gets_the_page_they_were_on(): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        $this->provider->willAnswerTo('read', $this->thePageOfTheProvider(page: 'https://checkout.provider.example/session/1/continue'));

        $this->openThePayPageOf($payment)->assertRedirect('https://checkout.provider.example/session/1/continue');

        $this->assertSame(1, $this->provider->timesAsked('start'), 'one open promise is not asked for twice');
        $this->assertCount(1, $this->attempts());
    }

    /** A payment that is open at the provider and has no page to finish it on. */
    private function aPaymentWhosePageIsGone(): PaymentRequest
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        $this->provider->willAnswerTo('read', new BnplProviderOutcome(status: AttemptStatus::Redirected, providerReference: 'prov-1'))
            ->willAnswerTo('start', $this->thePageOfTheProvider('prov-2'));

        return $payment;
    }

    /** A customer never holds two: one of them would be owed for nothing. */
    public function test_a_page_the_provider_no_longer_has_is_given_up_there_before_another_attempt_is_started(): void
    {
        $payment = $this->aPaymentWhosePageIsGone();
        $this->provider->willAnswerTo('cancel', new BnplProviderOutcome(status: AttemptStatus::Cancelled));

        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame([[1, 'cancelled', 'prov-1'], [2, 'redirected', 'prov-2']], $this->attempts());
        $this->assertSame(['start', 'read', 'cancel', 'start'], array_column($this->provider->calls, 'operation'));
        $this->assertSame(
            ['cancel', 'opened-again', 'system', 'succeeded'],
            array_values(BnplAttemptOperation::query()->sole()->only(['operation', 'idempotency_key', 'requested_by_type', 'state'])),
        );
    }

    /** @return array<string, array{?BnplProviderOutcome}> */
    public static function answersThatDoNotEndAPayment(): array
    {
        return ['no answer' => [null], 'a refusal' => [BnplProviderOutcome::failed('not_possible', 'It is too late for that.')]];
    }

    #[DataProvider('answersThatDoNotEndAPayment')]
    public function test_while_the_first_may_still_be_agreed_to_no_second_one_is_started(?BnplProviderOutcome $answer): void
    {
        $payment = $this->aPaymentWhosePageIsGone();
        $answer === null ? $this->provider->willNotAnswer('cancel') : $this->provider->willAnswerTo('cancel', $answer);
        $itsReturnPage = route('bnpl.return', ['reference' => $this->theLastAttempt()->external_identifier]);

        $this->openThePayPageOf($payment)->assertRedirect($itsReturnPage);
        $this->openThePayPageOf($payment)->assertRedirect($itsReturnPage);

        $this->assertSame([[1, 'redirected', 'prov-1']], $this->attempts());
        $this->assertSame([1, 1], [$this->provider->timesAsked('start'), $this->provider->timesAsked('cancel')]);
    }

    public function test_no_order_is_built_on_an_attempt_that_is_being_given_up(): void
    {
        $payment = $this->aPaymentWhosePageIsGone();
        $this->provider->willNotAnswer('cancel');
        $this->openThePayPageOf($payment);

        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($this->theLastAttempt()));
        $this->comeBackFrom($this->theLastAttempt());

        $this->assertSame([0, 'authorised'], [$this->ordersPlaced(), $this->theLastAttempt()->status]);
        $this->assertSame('the_promise_is_over_or_is_being_given_up', app(BnplAuthorisation::class)->claimRelease($this->theLastAttempt())['reason']);
    }

    /** The answer the cancel had is about a payment nobody had agreed to, and a moment ago somebody did. */
    public function test_a_promise_that_was_made_meanwhile_is_not_taken_away_by_opening_a_page(): void
    {
        $payment = $this->aPaymentWhosePageIsGone();
        $first = $this->theLastAttempt();
        $this->provider->whileTheNextIsHeld(function () use ($first): void {
            $this->provider->willAnswerTo('read', $this->theProviderAuthorised($first));
            $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $first->external_identifier])->assertOk();
            $this->provider->willAnswerTo('read', new BnplProviderOutcome(status: AttemptStatus::Redirected, providerReference: 'prov-1'));
        });

        $this->openThePayPageOf($payment)->assertRedirect(route('bnpl.return', ['reference' => $first->external_identifier]));

        $this->assertSame([[1, 'authorised', 'prov-1']], $this->attempts());
        $this->assertSame([1, 0], [$this->ordersPlaced(), $this->provider->timesAsked('cancel')]);
    }

    public function test_a_payment_whose_account_cannot_be_used_leaves_no_attempt_behind(): void
    {
        $payment = $this->aStartedPayment();
        $this->provider->cannotSpeakThrough = ['KW'];

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertSame([BnplEligibility::NO_ADAPTER], $this->refusals);
        $this->assertSame([[], []], [$this->attempts(), $this->provider->calls]);
    }

    public function test_what_the_provider_decided_meanwhile_is_shown_and_not_asked_for_again(): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        $this->theProviderSays(AttemptStatus::Authorised);
        $itsReturnPage = route('bnpl.return', ['reference' => $this->theLastAttempt()->external_identifier]);

        $this->openThePayPageOf($payment)->assertRedirect($itsReturnPage);
        $this->openThePayPageOf($payment)->assertRedirect($itsReturnPage);

        $this->assertSame(1, $this->provider->timesAsked('start'));
        $this->assertSame([[1, 'authorised', 'prov-1']], $this->attempts());
    }

    public function test_while_nobody_can_say_what_became_of_the_first_no_second_promise_is_asked_for(): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        $this->provider->willNotAnswer('read');

        $this->openThePayPageOf($payment)->assertRedirect(route('bnpl.return', ['reference' => $this->theLastAttempt()->external_identifier]));

        $this->assertSame(1, $this->provider->timesAsked('start'));
        $this->assertCount(1, $this->attempts());
    }

    public function test_a_promise_for_another_figure_is_left_for_a_person_and_no_second_one_is_asked_for(): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        $this->theProviderSays(AttemptStatus::Authorised, amount: '29.999');

        $this->openThePayPageOf($payment)->assertRedirect(route('bnpl.return', ['reference' => $this->theLastAttempt()->external_identifier]));

        $this->assertSame([[1, 'mismatch', 'prov-1']], $this->attempts());
        $this->assertSame(1, $this->provider->timesAsked('start'));
    }

    /** @return array<string, array{AttemptStatus}> */
    public static function waysAnAttemptIsOver(): array
    {
        return ['refused' => [AttemptStatus::Failed], 'lapsed' => [AttemptStatus::Expired], 'given up by the customer' => [AttemptStatus::Cancelled]];
    }

    #[DataProvider('waysAnAttemptIsOver')]
    public function test_after_an_attempt_that_is_over_there_is_a_next_one_under_a_name_of_its_own(AttemptStatus $over): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        foreach ([2, 3] as $next) {
            $this->theProviderSays($over);
            $this->provider->willAnswerTo('start', $this->thePageOfTheProvider("prov-{$next}"));
            $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);
        }

        $this->assertSame([[1, $over->value, 'prov-1'], [2, $over->value, 'prov-2'], [3, 'redirected', 'prov-3']], $this->attempts());
        $names = BnplPaymentAttempt::query()->orderBy('attempt_number')->pluck('external_identifier')->all();
        $this->assertCount(3, array_unique($names));
        $this->assertSame($names, array_column(
            array_filter($this->provider->calls, static fn (array $call): bool => $call['operation'] === 'start'),
            'key',
        ), 'and it is the name the provider was asked under');
    }

    public function test_a_payment_is_tried_a_number_of_times_and_then_the_customer_goes_back_to_the_checkout(): void
    {
        $payment = $this->aStartedPayment();
        foreach (range(1, BnplPaymentStart::MOST_ATTEMPTS) as $number) {
            $this->anAttempt(AttemptStatus::Failed, ['payment_request_id' => $payment->id, 'attempt_number' => $number]);
        }

        $this->assertToldThatItDidNotGoThrough($this->openThePayPageOf($payment));

        $this->assertSame([BnplPaymentStart::TOO_MANY], $this->refusals);
        $this->assertSame([], $this->provider->calls);
        $this->assertCount(BnplPaymentStart::MOST_ATTEMPTS, $this->attempts());
    }

    public function test_two_promises_for_one_payment_pay_for_one_order_and_the_second_is_a_persons(): void
    {
        $payment = $this->aStartedPayment();
        $this->openThePayPageOf($payment);
        $first = $this->theLastAttempt();
        // Only one is open at a time as far as this shop can see. What it cannot see is a start the provider had received when it denied it.
        $second = $this->anAttempt(AttemptStatus::Redirected, [
            'payment_request_id' => $payment->id, 'attempt_number' => 2, 'provider_reference' => 'prov-2',
            'requested_amount' => $first->requested_amount, 'requested_currency' => $first->requested_currency,
            'storefront_country' => $first->storefront_country,
        ]);

        foreach ([$second, $first] as $agreed) {
            $this->provider->willAnswerTo('read', $this->theProviderAuthorised($agreed));
            $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $agreed->external_identifier])->assertOk();
        }

        $this->assertSame(1, $this->ordersPlaced());
        $this->assertSame('prov-2', $payment->refresh()->transaction_id);
        $this->assertSame(['mismatch', 'already_paid_elsewhere'], array_values($first->refresh()->only(['status', 'last_error_code'])));
        $this->assertSame('authorised', $second->refresh()->status);
        $this->assertSame(
            'this_order_has_already_been_created',
            app(BnplAuthorisation::class)->claimRelease($second)['reason'],
        );
    }
}

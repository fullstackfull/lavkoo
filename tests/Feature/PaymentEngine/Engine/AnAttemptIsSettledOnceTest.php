<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptEvent;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\NumberOfASettledPayment;
use App\Services\Payments\PaymentSettlementScope;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakeProvider;

/** docs/payments/PROGRAM.md, rules 5 to 8: stored before it is sent, settled by proof and once, and everything else shown to a person. */
final class AnAttemptIsSettledOnceTest extends PaymentEngineTestCase
{
    public function test_the_route_is_stored_before_the_provider_is_called_and_never_changes(): void
    {
        $account = $this->aShopThatCollects(merchant: 'M-1');
        $attempt = $this->anAttempt(amount: 12.5);

        self::assertSame([], $this->fake->provider->calls, 'Nothing was sent yet.');
        self::assertSame(PaymentState::CREATED, $attempt->state);
        self::assertSame(
            ['AE', (int) $account->legal_entity_id, FakeConnector::KEY, $account->id, 'M-1', 'test', 1, '12.5', 'AED', 1250, 'web'],
            [$attempt->route->market, $attempt->route->company, $attempt->route->gateway, $attempt->route->accountId, $attempt->route->externalMerchant,
                $attempt->route->environment, $attempt->route->credentialsVersion, $attempt->route->amount, $attempt->route->currency, $attempt->route->units, $attempt->route->channel],
        );
        $this->expectException(LogicException::class);
        $this->rowOf($attempt)->forceFill(['account_id' => 99])->save();
    }

    public function test_the_page_sends_the_customer_on_once_and_the_way_back_proves_nothing(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->anAttempt();
        $page = 'https://pay.example.invalid/' . $attempt->id;

        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertRedirect($page);
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertRedirect($page);
        self::assertSame(1, $this->fake->provider->timesCalled('start'));

        $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id, 'status' => 'success', 'paid' => 1]))->assertOk();
        self::assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
        $this->assertNothingWasSettled($attempt);

        $this->fake->provider->become($attempt->id, PaymentState::AUTHORISED);
        $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]))->assertOk();
        $this->assertNothingWasSettled($attempt);

        $this->fake->provider->collect($attempt->id);
        $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]))->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt);
    }

    public function test_a_notification_that_comes_ten_times_settles_and_is_written_down_once(): void
    {
        $account = $this->aShopThatCollects();
        $attempt = $this->started();
        $this->fake->provider->collect($attempt->id);
        $notice = new Notice(event: 'payment', eventId: null, providerReference: $attempt->providerReference);

        for ($time = 1; $time <= 10; $time++) {
            app(AsksTheProvider::class)->hearANotice(account: $account, notice: $notice);
        }

        $this->assertSettledOnce($attempt);
        self::assertSame(1, PaymentAttemptEvent::query()->where(['attempt_id' => $attempt->id, 'state' => 'collected'])->count());
        self::assertSame(1, DB::table(GatewayConfirmations::TABLE)->count());
    }

    public function test_an_account_that_was_stopped_and_given_new_keys_still_settles_what_it_began(): void
    {
        $account = $this->aShopThatCollects();
        $attempt = $this->started();
        app(MerchantAccounts::class)->renewKeys(account: $account, secrets: [FakeConnector::SECRET => 'new-made-up-key']);
        app(MerchantAccounts::class)->switch(account: $account->refresh(), on: false);
        DB::table('payment_account_assignments')->update(['is_on' => false]);
        $this->fake->provider->collect($attempt->id);

        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        $this->assertSettledOnce($attempt);
        self::assertSame(1, $this->rowOf($attempt)->credentials_version);
    }

    public function test_an_order_let_go_of_on_a_promise_is_shown_as_paid_and_holds_nothing_back(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();
        $register = app(AttemptRegister::class);
        $this->fake->provider->become($attempt->id, PaymentState::AUTHORISED);
        $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]))->assertOk();
        self::assertFalse($register->carriedOutOnAPromise(attemptId: $attempt->id), 'Nobody settled the payment yet.');

        PaymentRequest::query()->whereKey($attempt->paymentRequestId)->update(['is_paid' => 1, 'transaction_id' => $attempt->providerReference]);
        self::assertTrue($register->carriedOutOnAPromise(attemptId: $attempt->id, orderGroupId: 'group-1'));
        self::assertTrue($register->carriedOutOnAPromise(attemptId: $attempt->id, orderGroupId: 'group-2'));

        self::assertSame([PaymentState::AUTHORISED, 'group-1'], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->order_group_id]);
        $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]))->assertRedirectContains('payment-success');
        $this->fake->provider->collect($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);
        self::assertSame(PaymentState::COLLECTED, $this->rowOf($attempt)->state);
    }

    /** @return array<string, array{array<string, mixed>, AttemptRaised}> */
    public static function whatDoesNotAgree(): array
    {
        return [
            'less money' => [['units' => 9999], AttemptRaised::ANOTHER_AMOUNT],
            'no amount' => [['units' => null], AttemptRaised::AMOUNT_NOT_TOLD],
            'another currency' => [['currency' => 'SAR'], AttemptRaised::ANOTHER_CURRENCY],
            'another merchant' => [['merchant' => 'M-OTHER'], AttemptRaised::ANOTHER_MERCHANT],
            'live and not test' => [['environment' => 'live'], AttemptRaised::ANOTHER_ENVIRONMENT],
            'the payment of another order' => [['our_reference' => 'another'], AttemptRaised::ANOTHER_REFERENCE],
            'another payment of the provider' => [['number' => '1'], AttemptRaised::ANOTHER_REFERENCE],
        ];
    }

    /** @param array<string, mixed> $instead */
    #[DataProvider('whatDoesNotAgree')]
    public function test_money_that_does_not_agree_settles_nothing_and_waits_for_a_person(array $instead, AttemptRaised $why): void
    {
        $this->aShopThatCollects(merchant: 'M-1');
        $attempt = $this->started();
        $this->fake->provider->collect($attempt->id, $instead);

        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        $this->assertNothingWasSettled($attempt);
        self::assertSame([PaymentState::IN_REVIEW, $why], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        self::assertSame(1, PaymentFollowUp::query()->where('payment_id', $attempt->paymentRequestId)->count());
    }

    public function test_a_start_whose_answer_was_lost_is_looked_for_and_never_sent_again(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->anAttempt(lines: [5]);
        $this->fake->provider->losesTheNextAnswer = true;

        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertOk();
        self::assertSame(PaymentState::UNKNOWN, $this->rowOf($attempt)->state);
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertOk();
        self::assertSame(1, $this->fake->provider->timesCalled('start'));

        $this->fake->provider->isDown = true;
        $second = rescue(fn () => $this->anAttempt(lines: [5]), fn (\Throwable $refusal) => $refusal, false);
        self::assertInstanceOf(PaymentIsStillDecidedException::class, $second);

        $this->fake->provider->isDown = false;
        $this->fake->provider->collect($attempt->id);
        $this->travel(10)->minutes();
        self::assertSame(1, app(FollowsAttempts::class)->follow()['asked']);
        $this->assertSettledOnce($attempt);
        self::assertSame(1, $this->fake->provider->timesCalled('start'));
    }

    public function test_a_customer_who_paid_is_found_out_before_a_second_payment_begins(): void
    {
        $this->aShopThatCollects();
        $first = $this->started(lines: [7, 8]);
        $this->fake->provider->collect($first->id);
        CountsWhatWasPaidFor::$breaks = true;

        $this->expectExceptionObject(new PaymentIsStillDecidedException(attemptId: $first->id, isTaken: true));
        $this->anAttempt(lines: [8, 7]);
    }

    public function test_two_attempts_that_both_took_money_are_carried_out_once_and_raised_as_collected_twice(): void
    {
        $account = $this->aShopThatCollects();
        $order = $this->anOrderOf(market: 'AE', company: (int) $account->legal_entity_id);
        $first = $this->started(order: $order);
        $second = $this->started(order: $order);
        $this->fake->provider->collect($first->id);
        $this->fake->provider->collect($second->id);

        app(AsksTheProvider::class)->read(attemptId: $first->id);
        app(AsksTheProvider::class)->read(attemptId: $second->id);

        self::assertSame([$first->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
        foreach ([$first, $second] as $attempt) {
            self::assertSame([PaymentState::COLLECTED, AttemptRaised::COLLECTED_TWICE], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
            self::assertTrue((bool) DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->value('is_paid'));
        }
        self::assertSame([$first->id, $second->id], array_column(app(PaymentAttempts::class)->ofOrder($order), 'id'));
        self::assertSame('the_same_thing_had_already_been_paid_for', PaymentFollowUp::query()->where('payment_id', $second->paymentRequestId)->value('reason'));
    }

    public function test_a_second_due_of_an_order_is_a_payment_of_its_own(): void
    {
        $account = $this->aShopThatCollects();
        $order = $this->anOrderOf(market: 'AE', company: (int) $account->legal_entity_id);
        $first = $this->started(order: $order);
        $this->fake->provider->collect($first->id);
        app(AsksTheProvider::class)->read(attemptId: $first->id);

        $this->travel(1)->minutes();
        $second = $this->started(order: $order);
        $this->fake->provider->collect($second->id);
        app(AsksTheProvider::class)->read(attemptId: $second->id);

        self::assertCount(2, CountsWhatWasPaidFor::$times);
        self::assertNull($this->rowOf($second)->raised);
    }

    public function test_money_after_the_order_was_cancelled_is_kept_shown_and_sends_nothing(): void
    {
        $account = $this->aShopThatCollects();
        $order = $this->anOrderOf(market: 'AE', company: (int) $account->legal_entity_id);
        $attempt = $this->started(order: $order);
        DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);
        $this->fake->provider->collect($attempt->id);

        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([], CountsWhatWasPaidFor::$times);
        self::assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        self::assertSame(1, PaymentFollowUp::query()->where('reason', 'the_order_had_been_cancelled_before_the_money_came')->count());
    }

    public function test_money_after_the_goods_were_let_go_of_is_kept_shown_and_writes_no_order(): void
    {
        $this->aShopThatCollects();
        DB::table('checkout_holds')->insert($this->aHoldFor(minutes: 15));
        $attempt = $this->started(lines: [3]);
        $this->fake->provider->collect($attempt->id);
        $this->travel(16)->minutes();

        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([], CountsWhatWasPaidFor::$times);
        self::assertSame(AttemptRaised::AFTER_THE_HOLD_ENDED, $this->rowOf($attempt)->raised);
    }

    public function test_late_news_never_makes_known_money_unknown_and_money_moves_an_attempt_that_had_ended(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started();
        $hear = fn (PaymentState $state, ?int $units = null, ?string $currency = null): Attempt => app(PaymentAttempts::class)
            ->hear($attempt, new ProviderAnswer(state: $state, reference: $attempt->providerReference, units: $units, currency: $currency));

        self::assertSame(PaymentState::WAITING, $hear(PaymentState::UNKNOWN)->state);
        self::assertSame(PaymentState::FAILED, $hear(PaymentState::FAILED)->state);
        self::assertSame(PaymentState::FAILED, $hear(PaymentState::WAITING)->state);
        self::assertSame(PaymentState::COLLECTED, $hear(PaymentState::COLLECTED, 10000, 'AED')->state);
        self::assertSame(PaymentState::COLLECTED, $hear(PaymentState::FAILED)->state);
        $this->assertSettledOnce($attempt);
    }

    public function test_news_about_a_payment_of_another_shop_on_a_shared_account_changes_nothing_here(): void
    {
        $account = $this->aShopThatCollects();
        $ours = $this->started();

        foreach ([['PAID-THERE', null], [null, '11111111-2222-4333-8444-555555555555'], ['PAID-THERE', '11111111-2222-4333-8444-555555555555']] as [$number, $order]) {
            self::assertNull(app(AsksTheProvider::class)->hearANotice(account: $account, notice: new Notice(event: 'payment', eventId: null, providerReference: $number, ourReference: $order)));
        }

        self::assertSame(PaymentState::WAITING, $this->rowOf($ours)->state);
        self::assertSame([], CountsWhatWasPaidFor::$times);
        self::assertSame(1, PaymentRequest::query()->count());
    }

    public function test_one_number_given_in_a_trial_and_for_real_money_pays_for_each_its_own(): void
    {
        $this->aShopThatCollects();
        $trial = $this->started();
        $this->fake->provider->collect($trial->id);
        app(AsksTheProvider::class)->read(attemptId: $trial->id);
        $real = $this->started();
        PaymentAttempt::query()->whereKey($real->id)->update(['environment' => 'live', 'provider_reference' => $trial->providerReference]);

        app(AttemptRegister::class)->hear(app(AttemptRegister::class)->ofId($real->id), new ProviderAnswer(
            state: PaymentState::COLLECTED, reference: $trial->providerReference, units: 10000, currency: 'AED', environment: 'live',
        ));

        self::assertSame([PaymentState::COLLECTED, PaymentState::COLLECTED], [$this->rowOf($trial)->state, $this->rowOf($real)->state]);
        self::assertSame([$trial->paymentRequestId => 1, $real->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
    }

    public function test_one_number_of_two_merchants_settles_two_payments_and_of_one_gateway_only_one(): void
    {
        $provider = new FakeProvider();
        $provider->numbersPerMerchant = true;
        $this->connectors($this->fake = new FakeConnector(provider: $provider));
        $this->aShopThatCollects('AE', 'AED', 'M-1');
        $this->aShopThatCollects('KW', 'KWD', 'M-2');
        $ours = $this->started('AE', 'AED');
        $theirs = $this->started('KW', 'KWD');
        self::assertSame(['1', '1'], [$ours->providerReference, $theirs->providerReference]);
        $provider->collect($ours->id);
        $provider->collect($theirs->id);

        app(AsksTheProvider::class)->read(attemptId: $ours->id);
        app(AsksTheProvider::class)->read(attemptId: $theirs->id);

        $this->assertSettledOnce($ours);
        $this->assertSettledOnce($theirs);
        self::assertSame('1', $this->numberKeptWith($ours));
        self::assertNotSame('1', $this->numberKeptWith($theirs), 'An order is found by this number, so two payments never share it.');
        self::assertFalse(
            app(GatewayConfirmations::class)->hold(gateway: FakeConnector::KEY, reference: '1', paymentId: 'another'),
            'A confirmation that names no merchant is not let past the ones that do.',
        );
        self::assertTrue(app(GatewayConfirmations::class)->hold(gateway: FakeConnector::KEY, reference: '2', paymentId: 'held-before'));
        self::assertFalse(app(GatewayConfirmations::class)->hold(gateway: FakeConnector::KEY, reference: '2', paymentId: 'new', environment: 'test', merchant: 'M-1'));
    }

    /** An order is found by the number of its payment. The order of one merchant's customer must never be taken for that of another's. */
    public function test_a_payment_whose_number_another_merchant_gave_before_is_not_taken_for_the_one_that_has_its_order(): void
    {
        $provider = new FakeProvider();
        $provider->numbersPerMerchant = true;
        $this->connectors($this->fake = new FakeConnector(provider: $provider));
        $this->aShopThatCollects('AE', 'AED', 'M-1');
        $this->aShopThatCollects('KW', 'KWD', 'M-2');
        $ours = $this->started('AE', 'AED');
        $theirs = $this->started('KW', 'KWD', lines: [7]);
        $provider->collect($ours->id);
        app(AsksTheProvider::class)->read(attemptId: $ours->id);
        $order = $this->anOrderOf('AE', null);
        DB::table('orders')->where('id', $order)->update(['transaction_ref' => $this->numberKeptWith($ours)]);
        DB::table('payment_requests')->where('id', $theirs->paymentRequestId)->update(['success_hook' => HookOfASettledPayment::WRITES_THE_ORDERS]);

        $provider->collect($theirs->id);
        app(AsksTheProvider::class)->read(attemptId: $theirs->id);

        $row = $this->rowOf($theirs);
        self::assertSame(['1', PaymentState::COLLECTED], [$row->provider_reference, $row->state]);
        self::assertNull($row->order_group_id, 'The order of the other customer was taken for theirs.');
        self::assertSame(AttemptRaised::NOT_CARRIED_OUT, $row->raised, 'No order could be written here, so a person has to see it.');
        self::assertFalse(PaymentSettlementScope::hasOrderFor(transactionId: $this->numberKeptWith($theirs)));
        self::assertSame('1', $this->numberKeptWith($ours), 'A number nobody gave before stays as the provider gave it.');

        app(AsksTheProvider::class)->read(attemptId: $theirs->id);
        self::assertNotSame(AttemptRaised::COLLECTED_TWICE, $this->rowOf($theirs)->raised, 'The same number heard again is the same money.');
    }

    private function numberKeptWith(Attempt $attempt): string
    {
        return (string) DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->value('transaction_id');
    }

    public function test_what_broke_off_is_listed_and_a_way_that_is_not_offered_is_refused_at_the_start(): void
    {
        $this->aShopThatCollects();
        $attempt = $this->started(lines: [1]);
        $this->fake->provider->collect($attempt->id);
        CountsWhatWasPaidFor::$breaks = true;
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);
        self::assertSame(AttemptRaised::NOT_CARRIED_OUT, $this->rowOf($attempt)->raised);
        self::assertNull($this->rowOf($attempt)->carried_out_at);

        DB::table('payment_account_assignments')->update(['channels' => json_encode(['ios'])]);
        $count = PaymentAttempt::query()->count();
        try {
            $this->anAttempt(lines: [2]);
            self::fail('A way that is not offered was started.');
        } catch (PaymentWayNotOfferedException $refusal) {
            self::assertSame('channel', $refusal->reason->value);
        }
        self::assertSame($count, PaymentAttempt::query()->count());
        self::assertSame($count, DB::table('payment_requests')->count(), 'The payment goes with the attempt that was refused.');
    }

    /** @param list<int> $lines */
    private function started(string $market = 'AE', string $currency = 'AED', ?int $order = null, array $lines = []): Attempt
    {
        $attempt = $this->anAttempt(market: $market, currency: $currency, order: $order, lines: $lines);

        return app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.example.invalid', notifyAt: '');
    }

    private function assertSettledOnce(Attempt $attempt): void
    {
        $row = $this->rowOf($attempt);
        self::assertSame([PaymentState::COLLECTED, null], [$row->state, $row->raised]);
        self::assertSame(1, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);
        $payment = DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->first();
        self::assertSame(1, (int) $payment->is_paid);
        self::assertTrue(NumberOfASettledPayment::isOf(payment: PaymentRequest::query()->findOrFail($payment->id), reference: $row->provider_reference));
    }

    private function assertNothingWasSettled(Attempt $attempt): void
    {
        self::assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->paymentRequestId)->value('is_paid'));
        self::assertArrayNotHasKey($attempt->paymentRequestId, CountsWhatWasPaidFor::$times);
    }

    /** @return array<string, mixed> */
    private function aHoldFor(int $minutes): array
    {
        return ['product_id' => 1, 'quantity' => 1, 'customer_id' => 1, 'is_guest' => 0, 'expires_at' => now()->addMinutes($minutes), 'created_at' => now(), 'updated_at' => now()];
    }
}

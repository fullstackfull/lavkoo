<?php

namespace Tests\Feature\PaymentEngine\Iraq\Fib;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Fawry\KnowsTheHold;
use App\Services\Payments\Iraq\Fib\FibConnector;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\SimulatedFib;
use Throwable;

/** A payment in the app of FIB by the real engine: made, shown again, paid, heard of and settled. Against a simulator alone. */
final class FromTheCodeOfFibToTheMoneyTest extends FibTestCase
{
    public function test_it_is_made_in_dinars_and_shown_with_its_code_and_its_apps(): void
    {
        $attempt = $this->shown();
        $asked = $this->provider->asked[0];

        $this->assertSame(['fib.stage.fib.iq', 'create', 'shop-1'], [$asked['host'], $asked['what'], $asked['client']]);
        $this->assertSame(['amount' => '25000.00', 'currency' => 'IQD'], $asked['body']['monetaryValue']);
        $this->assertSame([$attempt->id, 'P7D'], [$asked['body']['description'], $asked['body']['refundableFor']]);
        $this->assertStringContainsString($this->account->webhook_path_token, $asked['body']['statusCallbackUrl']);
        $this->assertArrayNotHasKey('expiresIn', $asked['body']);

        $paymentId = array_key_first($this->provider->payments);
        $this->assertSame($paymentId, $attempt->providerReference);
        $this->assertEquals(new ShownToPay(
            as: ShownToPay::QR,
            text: SimulatedFib::QR,
            endsAt: $this->provider->payments[$paymentId]['validUntil'],
            programme: 'fib',
            code: 'S3LE-NZ2S-ZNGF',
            links: [
                ['to' => 'fib_personal', 'url' => 'https://personal.stage.first-iraqi-bank.co/?link=' . $paymentId],
                ['to' => 'fib_business', 'url' => 'https://business.stage.first-iraqi-bank.co/?link=' . $paymentId],
                ['to' => 'fib_corporate', 'url' => 'https://corporate.stage.first-iraqi-bank.co/?link=' . $paymentId],
            ],
        ), $attempt->shown);
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_the_page_of_a_payment_outside_the_shop_draws_it_without_a_page_of_its_own(): void
    {
        $attempt = $this->shown();

        $this->comesBack($attempt)->assertOk()
            ->assertSee(SimulatedFib::QR, escape: false)
            ->assertSee('S3LE-NZ2S-ZNGF')
            ->assertSee('https://personal.stage.first-iraqi-bank.co/?link=' . $attempt->providerReference, escape: false);
    }

    public function test_opened_ten_times_it_is_the_same_code_and_no_other_is_made(): void
    {
        $attempt = $this->shown();
        $this->provider->answersWith = ['readableCode' => 'ANOT-HERC-ODE1'];
        for ($time = 1; $time <= 10; $time++) {
            $this->opensThePage($attempt);
            $this->comesBack($attempt);
        }

        $this->assertEquals($attempt->shown, $this->rowOf($attempt)->toAttempt()->shown);
        $this->assertCount(1, array_keys($this->provider->operations(), 'create'));
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_it_ends_when_the_hold_of_the_goods_does_and_is_not_made_after_it(): void
    {
        $this->freezeTime();
        $this->mock(KnowsTheHold::class)->shouldReceive('until')->andReturn(CarbonImmutable::now()->addMinutes(20), CarbonImmutable::now()->subSecond());
        $this->connectors(app(FibConnector::class));
        $this->shown();
        $this->assertSame('PT1200S', $this->provider->asked[0]['body']['expiresIn']);

        $late = $this->shown();
        $this->assertStands(PaymentState::FAILED, $late);
        $this->assertSame('not_sent_goods_are_no_longer_held', $this->saidLast($late));
        $this->assertCount(1, $this->provider->payments);
    }

    /** @param array<string, mixed> $answer */
    #[DataProvider('whatMayBeMissing')]
    public function test_what_the_bank_leaves_out_or_names_wrongly_is_not_shown(array $answer, ?string $as, int $apps): void
    {
        $this->provider->answersWith = $answer;
        $attempt = $this->shown();

        $this->assertSame([$as, $apps], [$attempt->shown?->as, count($attempt->shown?->links ?? [])]);
        $this->assertStringNotContainsString('example.test', (string) $attempt->shown?->text);
    }

    public static function whatMayBeMissing(): array
    {
        $noApps = ['personalAppLink' => null, 'businessAppLink' => null, 'corporateAppLink' => null];

        return [
            'no QR' => [['qrCode' => null], ShownToPay::CODE, 3],
            'a QR that is an address' => [['qrCode' => 'https://example.test/qr.png'], ShownToPay::CODE, 3],
            'one app' => [['businessAppLink' => null, 'corporateAppLink' => null], ShownToPay::QR, 1],
            'a link elsewhere' => [['personalAppLink' => 'https://first-iraqi-bank.co.example.test/'], ShownToPay::QR, 2],
            'a link that is no address' => [['personalAppLink' => 'javascript:alert(1)'], ShownToPay::QR, 2],
            'apps alone' => [['qrCode' => null, 'readableCode' => null], ShownToPay::LINK, 3],
            'nothing' => [['qrCode' => null, 'readableCode' => null, ...$noApps], null, 0],
        ];
    }

    public function test_one_nobody_could_pay_is_cancelled_at_once(): void
    {
        $this->provider->answersWith = ['qrCode' => null, 'readableCode' => null, 'personalAppLink' => null, 'businessAppLink' => null, 'corporateAppLink' => null];

        $this->assertStands(PaymentState::CANCELLED, $this->shown());
        $this->assertSame(['create', 'status', 'cancel', 'status'], $this->provider->operations());
    }

    public function test_it_settles_once_though_it_is_told_ten_times_and_late_and_keeps_nobodys_name(): void
    {
        $attempt = $this->shown();
        $this->travel(5)->hours();
        $this->provider->pay($attempt->providerReference);
        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($this->provider->notification($attempt->providerReference))->assertOk();
        }
        $this->comesBack($attempt)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($attempt, $attempt->providerReference);
        $this->assertNothingPrivateWasKept('Mona', 'IQ98NBIQ', 'secret-of-', 'made-up-token');
    }

    public function test_a_notification_is_a_hint_and_the_bank_is_asked(): void
    {
        $attempt = $this->shown();
        $this->isTold($this->provider->notification($attempt->providerReference, status: 'PAID'))->assertOk();
        $this->isTold($this->provider->notification($attempt->providerReference, status: 'DECLINED'))->assertOk();
        $this->assertStands(PaymentState::WAITING, $attempt);

        $this->isTold(['id' => 'a-payment-nobody-has', 'status' => 'PAID'])->assertOk();
        $this->isTold(['status' => 'PAID'])->assertUnauthorized();
        $this->isTold(['id' => ['x'], 'status' => 'PAID'])->assertUnauthorized();
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_a_notification_at_the_address_of_another_account_moves_nothing(): void
    {
        $another = $this->aShopWithFib(client: 'shop-2', market: 'KW');
        $attempt = $this->shown();
        $this->provider->pay($attempt->providerReference);
        $asked = count($this->provider->asked);
        $this->isTold($this->provider->notification($attempt->providerReference), at: $another)->assertOk();

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertCount($asked, $this->provider->asked);
    }

    public function test_a_late_word_does_not_unlearn_the_money(): void
    {
        $paid = $this->paid();
        foreach (['UNPAID', 'DECLINED', 'REFUND_REQUESTED', 'REFUNDED'] as $status) {
            $this->provider->change($paid->providerReference, ['status' => $status]);
            $this->isTold($this->provider->notification($paid->providerReference))->assertOk();
        }

        $this->assertSettledOnce($paid, $paid->providerReference);
    }

    /** @param array<string, mixed> $as */
    #[DataProvider('howItMayStand')]
    public function test_each_word_of_the_bank_is_read_as_what_it_says(array $as, PaymentState $state, ?AttemptRaised $raised = null): void
    {
        $attempt = $this->shown();
        $this->provider->change($attempt->providerReference, $as);
        $this->comesBack($attempt);

        $this->assertStands($state, $attempt, $raised);
    }

    public static function howItMayStand(): array
    {
        $paid = static fn (mixed $amount, ?string $currency = 'IQD'): array => ['status' => 'PAID', 'amount' => ['amount' => $amount, 'currency' => $currency]];

        return [
            'ended by the clock' => [['status' => 'DECLINED', 'decliningReason' => 'PAYMENT_EXPIRATION'], PaymentState::EXPIRED],
            'cancelled' => [['status' => 'DECLINED', 'decliningReason' => 'PAYMENT_CANCELLATION'], PaymentState::CANCELLED],
            'refused' => [['status' => 'DECLINED', 'decliningReason' => 'SERVER_FAILURE'], PaymentState::FAILED],
            'a word nobody published' => [['status' => 'SOMETHING'], PaymentState::WAITING],
            'about another payment' => [['status' => 'PAID', 'paymentId' => 'another'], PaymentState::WAITING],
            'given back before we heard' => [['status' => 'REFUNDED'], PaymentState::IN_REVIEW, AttemptRaised::IN_REVIEW_AT_THE_GATEWAY],
            'less' => [$paid(250), PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_AMOUNT],
            'a fraction more' => [$paid(25000.5), PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD],
            'another currency' => [$paid(25000, 'USD'), PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_CURRENCY],
            'no amount' => [$paid(null, null), PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD],
        ];
    }

    public function test_the_same_amount_written_another_way_is_the_same_amount(): void
    {
        foreach ([25000, '25000', '25000.00', 25000.0] as $written) {
            $attempt = $this->shown();
            $this->provider->pay($attempt->providerReference, ['amount' => ['amount' => $written, 'currency' => 'IQD']]);
            $this->comesBack($attempt);
            $this->assertSettledOnce($attempt, $attempt->providerReference);
        }
    }

    public function test_a_fraction_of_a_dinar_is_refused_before_anything_is_asked_and_never_rounded(): void
    {
        try {
            $this->shown(amount: 25000.5);
            $this->fail('A payment was made of an amount that was not agreed on.');
        } catch (Throwable $refused) {
            $this->assertNotSame('', $refused->getMessage());
        }
        $this->assertSame([[], 0], [$this->provider->asked, PaymentAttempt::query()->count()]);

        $this->expectException(AmountNotExact::class);
        app(FibConnector::class)->amount(amount: '25000', currency: 'USD');
    }

    public function test_money_after_the_bank_had_ended_it_is_settled_all_the_same(): void
    {
        $attempt = $this->shown();
        $this->provider->change($attempt->providerReference, ['status' => 'DECLINED', 'decliningReason' => 'PAYMENT_EXPIRATION']);
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::EXPIRED, $attempt);

        $this->provider->pay($attempt->providerReference);
        $this->isTold($this->provider->notification($attempt->providerReference))->assertOk();
        $this->assertSettledOnce($attempt, $attempt->providerReference);
    }

    public function test_one_whose_number_was_lost_stays_unknown_and_opens_no_other(): void
    {
        $this->andAnotherGateway();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $this->provider->loseTheAnswerTo('create');
        $lost = $this->shown(order: $order);
        $this->comesBack($lost);
        $this->assertStands(PaymentState::UNKNOWN, $lost);

        $this->assertIsStillDecided($this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order));
        $this->assertIsStillDecided($this->aPayment(order: $order));
        $this->assertCount(1, $this->provider->payments);
    }

    public function test_without_a_token_nothing_was_sent_so_it_has_failed_and_may_be_tried_again(): void
    {
        $this->provider->breakAt('token');
        $failed = $this->shown();
        $this->assertStands(PaymentState::FAILED, $failed);
        $this->assertSame('not_sent_token_not_given', $this->saidLast($failed));
        $this->assertSame([], $this->provider->asked);

        $this->assertStands(PaymentState::WAITING, $this->shown());
    }

    public function test_a_broken_server_says_nothing_of_the_money(): void
    {
        $attempt = $this->shown();
        foreach (['status', 'token'] as $what) {
            $this->provider->breakAt($what);
            $this->comesBack($attempt);
            $this->assertStands(PaymentState::WAITING, $attempt);
        }
    }

    public function test_another_way_opens_after_this_one_was_cancelled(): void
    {
        $this->andAnotherGateway();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $first = $this->shown(order: $order);
        $this->begins($this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order));

        $this->assertStands(PaymentState::CANCELLED, $first);
        $this->assertContains('cancel', $this->provider->operations());
    }

    public function test_what_cannot_be_cancelled_or_was_paid_in_that_moment_stays_the_only_one(): void
    {
        $this->andAnotherGateway();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $first = $this->shown(order: $order);
        $this->provider->cancels = false;
        $this->assertIsStillDecided($this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order));
        $this->assertStands(PaymentState::WAITING, $first);

        $this->provider->pay($first->providerReference);
        $this->assertIsStillDecided($this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order));
        $this->assertSettledOnce($first, $first->providerReference);
    }

    public function test_asked_for_again_it_is_the_code_that_stands(): void
    {
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $first = $this->shown(order: $order);
        $this->inStorefront('IQ', fn (): string => app(StartsAPayment::class)->begin(payment: $this->aPayment(order: $order)));

        $this->assertSame(1, PaymentAttempt::query()->count());
        $this->assertStands(PaymentState::WAITING, $first);
        $this->assertNotContains('cancel', $this->provider->operations());
    }

    public function test_two_presses_at_once_make_one(): void
    {
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        [$first, $second] = [$this->begins($this->aPayment(order: $order)), $this->begins($this->aPayment(order: $order))];
        $this->provider->meanwhile = function () use ($first, $second): void {
            $this->opensThePage($second);
            $this->opensThePage($first);
        };
        $this->opensThePage($first);

        $this->assertCount(1, $this->provider->payments);
    }

    /** @param array<string, string> $instead */
    #[DataProvider('accountsThatCannotBeAsked')]
    public function test_nothing_is_sent_with_an_account_that_contradicts_itself(array $instead, string $why): void
    {
        $this->aShopWithFib(instead: $instead, client: 'shop-2', market: 'KW');
        $attempt = $this->shown(market: 'KW');
        $this->assertStands(PaymentState::FAILED, $attempt);
        $this->assertSame('not_sent_' . $why, $this->saidLast($attempt));

        $check = app(FibConnector::class)->check(account: app(OpensAccounts::class)->ofAttempt(attempt: $attempt));
        $this->assertSame([false, false, 'fib_check_' . $why], [$check->asked, $check->passed, $check->words]);
        $this->assertSame([], $this->provider->asked);
    }

    public static function accountsThatCannotBeAsked(): array
    {
        return [
            'another shop' => [['client_id' => 'shop-9'], 'another_merchant'],
            'a look-alike address' => [['api_url' => 'https://fib.stage.fib.iq.example.test'], 'address_is_not_theirs'],
            'plain http' => [['api_url' => 'http://fib.stage.fib.iq'], 'address_is_not_theirs'],
            'a live address for trying' => [['api_url' => 'https://api.fibpayment.com'], 'address_of_another_environment'],
            'days that are none' => [['refundable_for' => 'seven days'], 'refundable_for_is_no_length_of_time'],
        ];
    }

    public function test_the_check_makes_nothing_and_says_what_it_proved(): void
    {
        $account = app(OpensAccounts::class)->ofAttempt(attempt: $this->begins($this->aPayment()));
        $check = app(FibConnector::class)->check(account: $account);
        $this->assertSame([true, true, 'shop-1'], [$check->asked, $check->passed, $check->externalMerchant]);
        $this->assertSame([], $this->provider->asked);

        $this->provider->breakAt('token');
        $this->assertSame('fib_check_no_answer', app(FibConnector::class)->check(account: $account)->words);
        $this->provider->client(id: 'shop-1', secret: 'changed');
        $this->assertSame('fib_check_keys_refused', app(FibConnector::class)->check(account: $account)->words);
    }

    public function test_off_it_is_offered_to_nobody_and_nothing_is_asked(): void
    {
        $here = $this->aContext('IQ', (int) $this->account->legal_entity_id, 'IQD', amount: '25000', gateway: 'fib');
        $this->assertSame(['fib'], $this->offered($this->decide($here)));

        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $this->assertSame([], $this->offered($this->decide($here)));
        $this->assertSame([], $this->offered($this->decide($this->aContext('AE', $this->aCompanyIn('AE'), 'AED', gateway: 'fib'))));
        $this->assertSame([], $this->provider->asked);
    }

    private function andAnotherGateway(): void
    {
        $this->connectors(app(FibConnector::class), new FakeConnector());
        $company = (int) $this->account->legal_entity_id;
        $this->anAssignment(account: $this->aMerchant(company: $company, country: 'IQ'), market: 'IQ', company: $company, currency: 'IQD');
        $this->isOffered(market: 'IQ');
    }
}

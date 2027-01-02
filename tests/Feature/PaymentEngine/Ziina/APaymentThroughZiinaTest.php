<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Ziina\ZiinaAddresses;
use App\Services\Payments\Ziina\ZiinaConnector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\PaysWithZiina;
use Tests\Support\Payments\SimulatedZiina;
use Tests\TestCase;

/** On a simulator of the documentation. Nothing here was verified with Ziina. */
class APaymentThroughZiinaTest extends TestCase
{
    use PaysWithZiina;

    private const BACK = 'https://shop.example/payment/returned?payment=9';

    private SimulatedZiina $ziina;

    private ZiinaConnector $connector;

    private string $merchant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ziina = SimulatedZiina::open();
        $this->merchant = $this->ziina->account(token: 'made-up-token', webhookUrl: 'https://another-integration.example/hook');
        $this->connector = app(ZiinaConnector::class);
    }

    public function test_it_is_one_connector_of_the_engine_and_says_what_it_cannot_do(): void
    {
        $tagged = array_filter(iterator_to_array(app()->tagged('payments.connectors')), static fn (object $one): bool => $one instanceof ZiinaConnector);
        $this->assertCount(1, $tagged);

        $described = $this->connector->describe();
        $this->assertSame('ziina', $described->key);
        $this->assertSame(['places' => 3, 'step' => 10], $described->currencies['KWD']);
        $this->assertSame(['places' => 2, 'step' => 1, 'least' => '2.00'], $described->currencies['AED']);
        $this->assertSame(['AED'], array_keys(array_column(array_map(static fn (string $code): array => ['code' => $code, ...$described->currencies[$code]], array_keys($described->currencies)), 'least', 'code')), 'Ziina states a least for no other currency.');
        $this->assertSame([], array_intersect(['EGP', 'SYP', 'IQD'], array_keys($described->currencies)));

        foreach ([PaymentCapability::FIND_BY_OUR_REFERENCE, PaymentCapability::CAPTURE, PaymentCapability::CANCEL, PaymentCapability::DISPUTE, PaymentCapability::STATEMENT] as $undocumented) {
            $this->assertFalse($described->can($undocumented), $undocumented->value);
        }
    }

    public function test_a_payment_is_asked_for_exactly_and_the_customer_is_sent_to_ziinas_page(): void
    {
        $attempt = $this->attemptOf(amount: '99.95', currency: 'AED');
        $answer = $this->start($attempt);

        $this->assertSame(PaymentState::WAITING, $answer->state);
        $this->assertSame('https://pay.ziina.com/payment_intent/' . $answer->reference, $answer->redirectTo);
        $this->assertSame($attempt->id, $answer->ourReference);

        $sent = $this->ziina->askedTo('POST', '/payment_intent')[0]['body'];
        $this->assertSame(9995, $sent['amount']);
        $this->assertSame('AED', $sent['currency_code']);
        $this->assertTrue($sent['test']);
        $this->assertFalse($sent['allow_tips']);
        $this->assertSame($attempt->id, $sent['message']);

        foreach (['success', 'cancel', 'failure'] as $outcome) {
            $this->assertSame(self::BACK . '&payment_attempt=' . $attempt->id . '&ziina=' . $outcome, $sent[$outcome . '_url']);
        }
    }

    public function test_only_a_live_account_asks_for_real_money(): void
    {
        foreach (['live' => false, 'test' => true, 'sandbox' => true, '' => true] as $environment => $isTest) {
            $this->connector->start(
                account: $this->ziinaAccount(environment: $environment),
                attempt: $this->attemptOf(amount: '20', currency: 'AED', environment: $environment),
                returnTo: self::BACK,
                notifyAt: '',
            );
            $sent = $this->ziina->askedTo('POST', '/payment_intent');
            $this->assertSame($isTest, end($sent)['body']['test'], 'environment ' . $environment);
        }
    }

    public function test_dinars_are_taken_in_whole_tens_and_nothing_is_rounded(): void
    {
        $this->start($this->attemptOf(amount: '1.230', currency: 'KWD', market: 'KW'));
        $this->assertSame(1230, $this->ziina->askedTo('POST', '/payment_intent')[0]['body']['amount']);

        try {
            $this->start($this->attemptOf(amount: '1.234', currency: 'KWD', market: 'KW'));
            $this->fail('1.234 KWD was asked for.');
        } catch (AmountNotExact $refused) {
            $this->assertSame('1.234', $refused->amount);
        }

        $this->assertCount(1, $this->ziina->asked);
    }

    public function test_a_currency_it_does_not_take_is_refused_and_not_converted(): void
    {
        foreach (['EGP', 'SYP', 'IQD'] as $currency) {
            try {
                $this->connector->amount(amount: '100', currency: $currency);
                $this->fail($currency . ' was taken.');
            } catch (AmountNotExact $refused) {
                $this->assertSame($currency, $refused->currency);
            }
        }
    }

    public function test_below_the_least_ziina_takes_nothing_is_sent(): void
    {
        $this->assertSame(PaymentState::FAILED, $this->start($this->attemptOf(amount: '1.99', currency: 'AED'))->state);
        $this->assertSame([], $this->ziina->asked);
        $this->assertSame(PaymentState::WAITING, $this->start($this->attemptOf(amount: '2.00', currency: 'AED'))->state);
    }

    /** @return array<string, array{string, PaymentState}> */
    public static function states(): array
    {
        return [
            'nothing chosen yet' => ['requires_payment_instrument', PaymentState::WAITING],
            'the bank asks the customer' => ['requires_user_action', PaymentState::WAITING],
            'on its way' => ['pending', PaymentState::WAITING],
            'paid' => ['completed', PaymentState::COLLECTED],
            'failed' => ['failed', PaymentState::FAILED],
            'given up' => ['canceled', PaymentState::CANCELLED],
            'a word nobody documented' => ['reversed', PaymentState::UNKNOWN],
        ];
    }

    #[DataProvider('states')]
    public function test_the_state_is_read_from_the_server_and_only_completed_is_money(string $status, PaymentState $state): void
    {
        $attempt = $this->started('50.00', 'AED');
        $this->ziina->becomes($attempt->providerReference, $status);

        $answer = $this->read($attempt);

        $this->assertSame($state, $answer->state);
        $this->assertSame($status, $answer->said);
        $this->assertSame($status === 'completed', $answer->state->isMoneyTaken());
        $this->assertSame(in_array($status, ['requires_payment_instrument', 'requires_user_action'], true), $answer->redirectTo !== null);
    }

    /** @return array<string, array{array<string, mixed>, string, PaymentState, int|null}> */
    public static function whatDisagrees(): array
    {
        return [
            'another payment' => [['id' => 'another'], 'another_payment', PaymentState::COLLECTED, 5000],
            'no number at all' => [['id' => null], 'http_200', PaymentState::UNKNOWN, null],
            'another account than it was started under' => [['account_id' => 'another'], 'another_account', PaymentState::IN_REVIEW, 5000],
            'less money' => [['amount' => 4999], 'another_amount', PaymentState::COLLECTED, 4999],
            'a figure that is not whole' => [['amount' => 5000.5], 'another_amount', PaymentState::COLLECTED, null],
            'another currency' => [['currency_code' => 'SAR'], 'another_currency', PaymentState::COLLECTED, 5000],
            'the page of another attempt' => [['success_url' => 'https://shop.example/?payment_attempt=another'], 'another_attempt', PaymentState::COLLECTED, 5000],
            'a tip on top' => [['tip_amount' => 100], 'more_was_taken', PaymentState::COLLECTED, 5100],
            'a tip that is no number' => [['tip_amount' => 'some'], 'more_was_taken', PaymentState::COLLECTED, null],
        ];
    }

    /**
     * What the engine can see for itself is handed to it as money with Ziina's own figures, and it settles nothing with them and shows them to a person
     * (AZiinaPaymentFromThePageToTheRefundTest). What only the connector knows is never called money.
     */
    #[DataProvider('whatDisagrees')]
    public function test_completed_that_disagrees_says_so_in_ziinas_own_figures(array $changed, string $because, PaymentState $state, ?int $units): void
    {
        $attempt = $this->started('50.00', 'AED');
        $this->ziina->becomes($attempt->providerReference, 'completed', $changed);

        $answer = $this->read($attempt);

        $this->assertSame([$state, $because, $units], [$answer->state, $answer->said, $answer->units]);
    }

    public function test_a_payment_that_disagrees_before_it_is_paid_takes_nobody_to_its_page(): void
    {
        $attempt = $this->started('50.00', 'AED');
        $this->ziina->becomes($attempt->providerReference, 'requires_payment_instrument', ['amount' => 6000]);

        $answer = $this->read($attempt);

        $this->assertSame([PaymentState::IN_REVIEW, null], [$answer->state, $answer->redirectTo]);
    }

    public function test_an_answer_that_was_cut_off_is_unknown_and_nothing_is_sent_again(): void
    {
        $attempt = $this->attemptOf(amount: '50.00', currency: 'AED');
        $this->ziina->losesTheNextAnswer();

        $lost = $this->start($attempt);
        $this->assertSame(PaymentState::UNKNOWN, $lost->state);
        $this->assertCount(1, $this->ziina->intentIds(), 'Ziina made it and the shop was not told');

        $looked = $this->connector->find(account: $this->ziinaAccount(), attempt: $this->after($attempt, $lost));
        $this->assertSame(PaymentState::UNKNOWN, $looked->state);
        $this->assertCount(1, $this->ziina->asked, 'there is nothing to ask without the id, and nothing is started again');

        // A notification names it, and only the attempt it was made for recognises it.
        $id = $this->ziina->intentIds()[0];
        $this->ziina->becomes($id, 'completed');
        $notice = $this->connector->noticeOf($this->ziina->notification($id, 'made-up-secret'));
        $this->assertNull($notice->ourReference);
        $this->assertSame(PaymentState::COLLECTED, $this->read($this->named($attempt, $notice->providerReference))->state);
        $this->assertSame('another_attempt', $this->read($this->named($this->attemptOf('50.00', 'AED'), $notice->providerReference))->said);
        $this->assertCount(1, $this->ziina->askedTo('POST', '/payment_intent'));
    }

    public function test_an_attempt_that_has_its_payment_is_read_and_not_started_again(): void
    {
        $attempt = $this->started('50.00', 'AED');
        $again = $this->start($attempt);

        $this->assertSame($attempt->providerReference, $again->reference);
        $this->assertNotNull($again->redirectTo);
        $this->assertCount(1, $this->ziina->askedTo('POST', '/payment_intent'));
    }

    public function test_what_was_turned_down_failed_and_what_nobody_can_tell_is_unknown(): void
    {
        foreach ([400 => PaymentState::FAILED, 401 => PaymentState::FAILED, 422 => PaymentState::FAILED, 409 => PaymentState::UNKNOWN, 429 => PaymentState::UNKNOWN, 500 => PaymentState::UNKNOWN, 502 => PaymentState::UNKNOWN] as $status => $state) {
            $this->ziina->answersTheNextWith($status);
            $this->assertSame($state, $this->start($this->attemptOf('50.00', 'AED'))->state, (string) $status);
        }
    }

    public function test_a_provider_that_does_not_answer_leaves_a_payment_as_it_was_known(): void
    {
        $attempt = $this->started('50.00', 'AED');
        $this->ziina->isDown();

        $answer = $this->read($attempt);

        $this->assertSame(PaymentState::UNKNOWN, $answer->state);
        $this->assertSame($attempt->providerReference, $answer->reference);
    }

    public function test_the_customer_is_not_sent_to_a_page_that_is_not_ziinas(): void
    {
        $this->ziina->pageHost = 'pay.ziina.com.example.org';
        $answer = $this->start($this->attemptOf('50.00', 'AED'));

        $this->assertSame(PaymentState::IN_REVIEW, $answer->state);
        $this->assertNull($answer->redirectTo);

        $this->assertTrue(ZiinaAddresses::isTheirs('https://pay.ziina.com/payment_intent/1'));
        foreach (['http://pay.ziina.com/x', 'https://notziina.com/x', 'https://ziina.com.evil.example/x', 'https://ziina.com@evil.example/x', 'https://a@pay.ziina.com/x', 'https://pay.ziina.com:8443/x', 'javascript:alert(1)', '//pay.ziina.com/x', "https://pay.ziina.com\\@evil.example/x", ''] as $address) {
            $this->assertFalse(ZiinaAddresses::isTheirs($address), $address);
        }
    }

    public function test_one_account_serves_three_markets_in_three_currencies(): void
    {
        $account = $this->ziinaAccount(merchant: $this->merchant);
        $asked = ['AE' => ['99.95', 'AED', 9995], 'SA' => ['100.00', 'SAR', 10000], 'KW' => ['10.000', 'KWD', 10000]];

        foreach ($asked as $market => [$amount, $currency, $units]) {
            $attempt = $this->attemptOf(amount: $amount, currency: $currency, market: $market, merchant: $this->merchant);
            $attempt = $this->after($attempt, $this->connector->start($account, $attempt, self::BACK, ''));
            $this->ziina->becomes($attempt->providerReference, 'completed');
            $answer = $this->connector->read($account, $attempt);

            $this->assertSame(PaymentState::COLLECTED, $answer->state, $market);
            $this->assertSame([$units, $currency, $this->merchant], [$answer->units, $answer->currency, $answer->externalMerchant]);
            $this->assertSame('AED', $answer->keep['settled_currency']);
        }
    }

    public function test_the_settlement_and_the_fee_are_kept_apart_and_no_card_is(): void
    {
        $attempt = $this->started('100.00', 'SAR');
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $answer = $this->read($attempt);

        $this->assertSame([10000, 'SAR'], [$answer->units, $answer->currency]);
        $this->assertSame([9700, 'AED', 300], [$answer->keep['settled_units'], $answer->keep['settled_currency'], $answer->keep['fee_units']]);
        $this->assertArrayNotHasKey('fee_currency', $answer->keep);
        $this->assertStringNotContainsString(SimulatedZiina::LAST_FOUR, (string) json_encode($answer));
    }

    public function test_another_account_is_never_asked_about_an_attempt(): void
    {
        $this->ziina->account(token: 'token-of-another');
        $attempt = $this->started('50.00', 'AED');
        $asked = count($this->ziina->asked);

        foreach ([$this->ziinaAccount(token: 'token-of-another', id: 8), $this->ziinaAccount(environment: 'live')] as $another) {
            $this->assertSame(PaymentState::UNKNOWN, $this->connector->read($another, $attempt)->state);
            $this->assertSame(PaymentState::FAILED, $this->connector->start($another, $this->attemptOf('50.00', 'AED'), self::BACK, '')->state);
        }

        $this->assertCount($asked, $this->ziina->asked);

        // The number of the account here is the same and its token was changed for the one of another merchant.
        $this->assertSame(PaymentState::UNKNOWN, $this->connector->read($this->ziinaAccount(token: 'token-of-another'), $attempt)->state);
    }

    public function test_a_token_of_another_merchant_than_the_one_written_down_takes_nobody_to_its_page(): void
    {
        $answer = $this->connector->start($this->ziinaAccount(merchant: 'the-merchant-we-meant'), $this->attemptOf('50.00', 'AED'), self::BACK, '');

        $this->assertSame(PaymentState::IN_REVIEW, $answer->state);
        $this->assertSame('another_account', $answer->said);
        $this->assertNull($answer->redirectTo);
    }

    public function test_looking_at_an_account_writes_nothing_and_says_what_it_could_not_learn(): void
    {
        $shapeOnly = $this->connector->check($this->ziinaAccount());
        $this->assertSame([false, true], [$shapeOnly->asked, $shapeOnly->passed]);

        $merchant = $this->ziina->account(token: 'a-token-that-names-itself', namesItself: true);
        $named = $this->connector->check($this->ziinaAccount(token: 'a-token-that-names-itself'));
        $this->assertSame([true, true, $merchant], [$named->asked, $named->passed, $named->externalMerchant]);

        $this->assertFalse($this->connector->check($this->ziinaAccount(token: 'a-token-that-names-itself', merchant: 'another'))->passed);
        $this->assertFalse($this->connector->check($this->ziinaAccount(token: ''))->passed);
        $this->ziina->isDown();
        $this->assertFalse($this->connector->check($this->ziinaAccount())->passed);

        $this->assertSame(['GET'], array_values(array_unique(array_column($this->ziina->asked, 'method'))));
    }

    /** Ziina keeps one address for an account and a new one replaces it. */
    public function test_nothing_the_connector_does_touches_the_address_the_account_already_has(): void
    {
        $attempt = $this->started('50.00', 'AED');
        $this->ziina->becomes($attempt->providerReference, 'completed');
        $this->read($attempt);
        $this->connector->check($this->ziinaAccount());
        $this->connector->refund($this->ziinaAccount(), $attempt, $this->connector->amount('10', 'AED'), 'refund-1');

        $this->assertSame([], array_filter($this->ziina->asked, static fn (array $one): bool => str_contains($one['path'], 'webhook')));
        $this->assertSame('https://another-integration.example/hook', $this->ziina->webhookOf('made-up-token'));

        foreach (glob(app_path('Services/Payments/Ziina/*.php')) as $file) {
            $this->assertStringNotContainsString("'/webhook", (string) file_get_contents($file), $file);
        }
    }

    private function start(Attempt $attempt): ProviderAnswer
    {
        return $this->connector->start(account: $this->ziinaAccount(), attempt: $attempt, returnTo: self::BACK, notifyAt: 'https://shop.example/notified');
    }

    private function read(Attempt $attempt): ProviderAnswer
    {
        return $this->connector->read(account: $this->ziinaAccount(), attempt: $attempt);
    }

    private function started(string $amount, string $currency): Attempt
    {
        $attempt = $this->attemptOf(amount: $amount, currency: $currency);

        return $this->after($attempt, $this->start($attempt));
    }

    private function named(Attempt $attempt, string $reference): Attempt
    {
        return new Attempt(id: $attempt->id, paymentRequestId: $attempt->paymentRequestId, orderGroupId: null, route: $attempt->route, state: PaymentState::UNKNOWN, providerReference: $reference);
    }
}

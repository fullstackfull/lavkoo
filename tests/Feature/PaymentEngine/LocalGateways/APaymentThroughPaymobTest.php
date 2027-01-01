<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\Paymob\PaymobClient;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PaymobLines;
use App\Services\Payments\Local\Paymob\PaymobPurchase;
use App\Services\Payments\Local\Paymob\TellsWhatIsPaidFor;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedPaymob;
use Tests\TestCase;

class APaymentThroughPaymobTest extends TestCase
{
    use PaysLocally;

    private SimulatedPaymob $paymob;

    private PaymobPurchase|string|null $purchase = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->paymob = SimulatedPaymob::open();
        $this->paymob->merchant('501', 'https://accept.paymob.com', 'egy_sk_test_1', 'api-eg', 'hmac-eg', [
            11 => ['currency' => 'EGP', 'live' => false],
            12 => ['currency' => 'EGP', 'live' => false],
            13 => ['currency' => 'USD', 'live' => false],
            14 => ['currency' => 'EGP', 'live' => true],
        ]);
        $this->paymob->merchant('502', 'https://accept.paymob.com', 'egy_sk_test_2', 'api-two', 'hmac-two', [21 => ['currency' => 'EGP', 'live' => false]]);
    }

    public function test_the_amount_is_told_to_the_piastre_with_lines_that_add_up_and_the_customers_own_fields(): void
    {
        $this->purchase = new PaymobPurchase(
            lines: PaymobLines::ofABasket([
                new BnplPurchaseLine(name: 'Sun cream', quantity: 2, unitAmount: '40.00', taxAmount: '11.20', taxIsIncluded: false, reference: 'SKU-1'),
                new BnplPurchaseLine(name: 'Vitamin C', quantity: 1, unitAmount: '20.00', taxAmount: '2.80', taxIsIncluded: false, reference: 'SKU-2'),
            ], ExactAmount::of('125.50', 'EGP', 2), 'Tax', 'Delivery'),
            firstName: 'Mona', lastName: 'Said', email: 'mona@example.test', phone: '+201001234567',
        );

        $this->start($this->account(), $attempt = $this->attempt());

        $sent = $this->paymob->asked[0]['body'];
        $this->assertSame(12550, $sent['amount']);
        $this->assertSame([['Sun cream × 2', 8000], ['Vitamin C', 2000]], array_map(static fn (array $line): array => [$line['name'], $line['amount']], array_slice($sent['items'], 0, 2)));
        $this->assertSame([1400, 1150], array_column(array_slice($sent['items'], 2), 'amount'), 'the tax, then what is left for delivery');
        $this->assertSame(['first_name' => 'Mona', 'last_name' => 'Said', 'email' => 'mona@example.test', 'phone_number' => '+201001234567'], $sent['billing_data']);
        $this->assertSame([$attempt->id, 'https://shop.example/told', 'https://shop.example/back'], [$sent['special_reference'], $sent['notification_url'], $sent['redirection_url']]);
        $this->assertSame('Token egy_sk_test_1', $this->paymob->asked[0]['authorization']);
    }

    public function test_what_a_coupon_took_off_is_taken_off_the_goods_to_the_last_piastre(): void
    {
        $lines = PaymobLines::ofABasket([
            new BnplPurchaseLine(name: 'A', quantity: 1, unitAmount: '10.00', taxAmount: '0', taxIsIncluded: true),
            new BnplPurchaseLine(name: 'B', quantity: 1, unitAmount: '10.00', taxAmount: '0', taxIsIncluded: true),
            new BnplPurchaseLine(name: 'C', quantity: 1, unitAmount: '10.00', taxAmount: '0', taxIsIncluded: true),
        ], ExactAmount::of('20.00', 'EGP', 2), 'Tax', 'Delivery');

        $this->assertSame([666, 667, 667], array_column($lines, 'amount'));
    }

    public function test_an_amount_with_no_piastre_for_it_is_refused(): void
    {
        $answer = $this->start($this->account(), $this->attemptThrough($this->account(), '125.505', 'EGP', 'EG'));

        $this->assertSame([PaymentState::FAILED, 'not_sent_amount_not_exact'], [$answer->state, $answer->said]);
        $this->assertSame([], $this->paymob->asked);
        $this->expectException(AmountNotExact::class);
        $this->connector()->amount('1.000', 'KWD');
    }

    public function test_nobody_is_sent_to_paymob_where_the_customer_left_something_out(): void
    {
        $this->purchase = 'customer_email_missing';

        $answer = $this->start($this->account(), $this->attempt());

        $this->assertSame([PaymentState::FAILED, 'not_sent_customer_email_missing'], [$answer->state, $answer->said]);
        $this->assertSame([], $this->paymob->asked);
    }

    public function test_a_way_written_in_two_fields_is_shown_once(): void
    {
        $this->start($this->account(['integration_id_wallet' => '12', 'integration_id_apple_pay' => '11']), $this->attempt());

        $this->assertSame([11, 12], $this->paymob->asked[0]['body']['payment_methods']);
    }

    /** @return array<string, array{string, string}> */
    public static function numbersThatDoNotFit(): array
    {
        return [
            'of another currency' => ['13', 'integration_of_another_currency'],
            'of the other environment' => ['14', 'integration_of_another_environment'],
            'of another merchant' => ['21', 'intention_http_404'],
        ];
    }

    #[DataProvider('numbersThatDoNotFit')]
    public function test_a_number_that_does_not_fit_sends_nobody_to_pay(string $number, string $reason): void
    {
        $answer = $this->start($this->account(['integration_id' => $number]), $this->attempt());

        $this->assertSame([PaymentState::FAILED, $reason, null], [$answer->state, $answer->said, $answer->redirectTo]);
    }

    public function test_a_lost_answer_is_looked_for_and_nothing_is_made_a_second_time(): void
    {
        $attempt = $this->attempt();
        $this->paymob->loseTheNextAnswer();

        $lost = $this->start($this->account(), $attempt);
        $this->assertSame(PaymentState::UNKNOWN, $lost->state);

        $again = $this->start($this->account(), $this->after($attempt, $lost));
        $this->assertSame(PaymentState::UNKNOWN, $again->state);
        $this->assertCount(1, $this->paymob->intentions);

        // Two presses at once: the second is told that Paymob holds the reference, which is no failure of the first.
        $this->assertSame([PaymentState::UNKNOWN, 'reference_held_already'], [$this->start($this->account(), $attempt)->state, $this->start($this->account(), $attempt)->said]);
    }

    /** @return array<string, array{array<string, mixed>, PaymentState, ?string}> */
    public static function whatPaymobMaySay(): array
    {
        return [
            'paid' => [[], PaymentState::COLLECTED, null],
            'not done yet' => [['pending' => true, 'success' => false], PaymentState::WAITING, null],
            'declined' => [['success' => false], PaymentState::FAILED, null],
            'only authorised' => [['is_auth' => true], PaymentState::AUTHORISED, null],
            'authorised and captured since' => [['is_auth' => true, 'captured_amount' => 12550], PaymentState::COLLECTED, null],
            'voided' => [['is_voided' => true], PaymentState::CANCELLED, null],
            'given back before it was counted' => [['is_refunded' => true], PaymentState::IN_REVIEW, 'given_back_before_it_was_counted'],
            'taken live in a test account' => [['is_live' => true], PaymentState::IN_REVIEW, 'taken_in_another_environment'],
            'through a number nobody wrote down' => [['integration_id' => 77], PaymentState::IN_REVIEW, 'taken_through_a_number_not_on_the_account'],
            'paid, and no amount said' => [['amount_cents' => null], PaymentState::IN_REVIEW, 'amount_not_stated'],
            'about another payment' => [['order' => ['id' => 1, 'merchant_order_id' => 'another']], PaymentState::UNKNOWN, 'answer_about_another_payment'],
        ];
    }

    /** @param array<string, mixed> $as */
    #[DataProvider('whatPaymobMaySay')]
    public function test_what_paymob_says_is_read_for_what_it_is(array $as, PaymentState $state, ?string $said): void
    {
        $attempt = $this->started();
        $transaction = $this->paymob->pay($attempt->id, $as);

        $answer = $this->connector()->read($this->account(), $this->knowing($attempt, $transaction));

        $this->assertSame([$state, $said], [$answer->state, $answer->said]);
    }

    public function test_another_figure_is_handed_on_as_paymob_said_it(): void
    {
        $attempt = $this->started();
        $this->paymob->pay($attempt->id, ['amount_cents' => 100]);

        $this->assertSame(100, $this->connector()->read($this->account(), $attempt)->units, 'the engine compares, and has to see the figure that was taken');
    }

    public function test_a_payment_given_back_later_is_still_the_payment(): void
    {
        $attempt = $this->started();
        $this->paymob->pay($attempt->id);
        $paid = $this->after($attempt, $this->connector()->read($this->account(), $attempt));
        $this->connector()->refund($this->account(), $paid, ExactAmount::of('25.50', 'EGP', 2), 'k');

        // By our reference Paymob now answers with the last transaction, which is the money given back.
        $read = $this->connector()->find($this->account(), new Attempt($paid->id, $paid->paymentRequestId, 1, $paid->route, $paid->state));

        $this->assertSame([PaymentState::COLLECTED, 12550, '2550'], [$read->state, $read->units, $read->keep['paymob_given_back']]);
    }

    public function test_a_refund_is_told_by_what_became_of_it(): void
    {
        $attempt = $this->started();
        $paid = $this->knowing($attempt, $this->paymob->pay($attempt->id));
        $amount = ExactAmount::of('100.00', 'EGP', 2);

        $this->assertSame(RefundState::GIVEN_BACK, $this->connector()->refund($this->account(), $paid, $amount, 'k1')->state);
        $this->assertSame(RefundState::REFUSED, $this->connector()->refund($this->account(), $paid, $amount, 'k2')->state, 'more than is left');
        $this->assertSame(RefundState::REFUSED, $this->connector()->refund($this->account(), $paid, ExactAmount::of('1', 'SAR', 2), 'k3')->state);

        $this->paymob->loseTheNextAnswer();
        $this->assertSame(RefundState::UNKNOWN, $this->connector()->refund($this->account(), $paid, ExactAmount::of('5', 'EGP', 2), 'k4')->state);
    }

    public function test_a_refund_of_another_payment_is_not_taken_for_this_one(): void
    {
        $one = $this->started();
        $one = $this->knowing($one, $this->paymob->pay($one->id));
        $two = $this->started();
        $two = $this->knowing($two, $this->paymob->pay($two->id));
        $refund = $this->connector()->refund($this->account(), $two, ExactAmount::of('5', 'EGP', 2), 'k');

        $this->assertSame(RefundState::UNKNOWN, $this->connector()->readRefund($this->account(), $one, $refund->reference)->state);
    }

    // ---------------------------------------------------------------- notifications

    public function test_a_notification_works_when_the_customer_never_came_back(): void
    {
        $attempt = $this->started();
        $transaction = $this->paymob->pay($attempt->id);
        $told = $this->paymob->notification($transaction);

        $this->assertTrue($this->connector()->vouchesFor($this->account(), $told));
        $notice = $this->connector()->noticeOf($told);
        $this->assertSame([null, $attempt->id, null], [$notice->providerReference, $notice->ourReference, $notice->says]);
        $this->assertSame(PaymentState::COLLECTED, $this->connector()->read($this->account(), $attempt)->state);

        $this->assertSame($notice->eventId, $this->connector()->noticeOf($this->paymob->notification($transaction))->eventId, 'the same told twice is one event');
        $this->paymob->change($transaction, ['is_refunded' => true]);
        $later = $this->connector()->noticeOf($this->paymob->notification($transaction));
        $this->assertSame('refund', $later->event);
        $this->assertNotSame($notice->eventId, $later->eventId);
    }

    public function test_a_notification_is_believed_only_with_the_signature_of_this_account_over_what_it_says(): void
    {
        $attempt = $this->started();
        $transaction = $this->paymob->pay($attempt->id);
        $account = $this->account();

        $this->assertFalse($this->connector()->vouchesFor($account, $this->paymob->notification($transaction, as: ['amount_cents' => 1])), 'changed on the way');
        $this->assertFalse($this->connector()->vouchesFor($account, $this->paymob->notification($transaction, signedWith: 'hmac-two')), 'signed for another merchant');
        $this->assertFalse($this->connector()->vouchesFor($this->account(['hmac' => '']), $this->paymob->notification($transaction, signedWith: '')), 'no secret believes nothing');
    }

    /** Paymob does not sign our reference, so somebody may put another one beside a true signature. Paymob is asked, and names the payment itself. */
    public function test_a_true_signature_with_another_reference_pays_nothing_else(): void
    {
        $paid = $this->started();
        $transaction = $this->paymob->pay($paid->id);
        $unpaid = $this->started();

        $told = $this->paymob->notification($transaction, as: ['order' => ['id' => $this->paymob->intentions[$paid->id]['order'], 'merchant_order_id' => $unpaid->id]]);
        $notice = $this->connector()->noticeOf($told);

        $this->assertTrue($this->connector()->vouchesFor($this->account(), $told));
        $this->assertSame([$unpaid->id, null], [$notice->ourReference, $notice->providerReference], 'the number of the other payment is not written beside this one');
        $this->assertSame(PaymentState::UNKNOWN, $this->connector()->read($this->account(), $unpaid)->state);
        $this->assertSame('answer_about_another_payment', $this->connector()->read($this->account(), $this->knowing($unpaid, $transaction))->said);
    }

    public function test_the_address_a_browser_comes_back_on_and_a_saved_card_have_signatures_of_their_own(): void
    {
        $attempt = $this->started();
        $back = $this->paymob->wayBack($this->paymob->pay($attempt->id));
        $card = $this->paymob->savedCard('501');

        $this->assertTrue($this->connector()->vouchesFor($this->account(), $back));
        $this->assertNull($this->connector()->noticeOf($back), 'a browser that came back tells nothing');
        $this->assertTrue($this->connector()->vouchesFor($this->account(), $card));
        $this->assertNull($this->connector()->noticeOf($card), 'a card is about no payment');
    }

    private function started(): Attempt
    {
        $attempt = $this->attempt();

        return $this->after($attempt, $this->start($this->account(), $attempt));
    }

    private function knowing(Attempt $attempt, int $transaction): Attempt
    {
        return $this->after($attempt, new ProviderAnswer(state: $attempt->state, reference: (string) $transaction));
    }

    private function attempt(): Attempt
    {
        return $this->attemptThrough($this->account(), '125.50', 'EGP', 'EG');
    }

    /** @param array<string, string> $with */
    private function account(array $with = []): AccountInUse
    {
        return $this->accountOf(PaymobConnector::KEY, $with + ['public_key' => 'egy_pk_test_1', 'secret_key' => 'egy_sk_test_1', 'api_key' => 'api-eg', 'hmac' => 'hmac-eg', 'integration_id' => '11'], region: 'egypt', merchant: '501');
    }

    private function start(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->connector()->start($account, $attempt, 'https://shop.example/back', 'https://shop.example/told');
    }

    private function connector(): PaymobConnector
    {
        return new PaymobConnector(new PaymobClient(), new class($this->purchase) implements TellsWhatIsPaidFor {
            public function __construct(private readonly PaymobPurchase|string|null $purchase)
            {
            }

            public function of(Attempt $attempt, ExactAmount $amount): PaymobPurchase|string
            {
                return $this->purchase ?? new PaymobPurchase(lines: PaymobLines::ofOnePayment('Payment', $amount), firstName: 'Mona', lastName: 'Said', email: 'mona@example.test', phone: '+201001234567');
            }
        });
    }
}

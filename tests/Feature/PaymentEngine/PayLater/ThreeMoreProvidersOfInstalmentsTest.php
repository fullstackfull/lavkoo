<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\RefundAnswer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\Payments\BuildsAPayLaterShop;
use Tests\Support\Payments\SimulatedInstalments;

/** deema and Taly of Kuwait and Madfu of Saudi Arabia on their simulators: what their documents say is done, and where a document is missing nothing is guessed. */
class ThreeMoreProvidersOfInstalmentsTest extends ApiAddressTestCase
{
    use BuildsAPayLaterShop;
    use BuildsAuditLogTable;
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;

    private const KEYS = ['deema' => SimulatedInstalments::DEEMA, 'madfu' => SimulatedInstalments::MADFU, 'taly' => SimulatedInstalments::TALY];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePayLaterShop();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }

    private function aShopWith(string $gateway, string $environment = 'test', array $keys = []): PaymentGatewayAccount
    {
        [$market, $currency] = $gateway === 'madfu' ? ['SA', 'SAR'] : ['KW', 'KWD'];
        $company = $this->aCompanyIn($market);
        $account = $this->aMerchant(company: $company, country: $market, gateway: $gateway, environment: $environment, secrets: [...self::KEYS[$gateway], ...$keys], facts: ['merchant_country' => $market]);
        $this->takes($account, $market, $company, $currency);
        if ($gateway === 'madfu') {
            $this->isProvedInThePanel('madfu', 'SA', 'SAR', protocol: 'checkout');
        }

        return $account;
    }

    private function hears(PaymentGatewayAccount $account, string $content, array $headers): ?Attempt
    {
        $delivery = Request::create('https://shop.example/notified', 'POST', content: $content);
        $delivery->headers->add(['Content-Type' => 'application/json', ...$headers]);
        $connector = app(PaymentConnectors::class)->connector($account->gateway);

        return $connector->vouchesFor(account: app(MerchantAccounts::class)->open(account: $account), notification: $delivery)
            ? app(AsksTheProvider::class)->hearANotice(account: $account, notice: $connector->noticeOf(notification: $delivery))
            : null;
    }

    private function givesSomeBack(PaymentGatewayAccount $account, Attempt $attempt, string $amount): RefundAnswer
    {
        $connector = app(PaymentConnectors::class)->connector($account->gateway);

        return $connector->refund(
            account: app(MerchantAccounts::class)->open(account: $account),
            attempt: PaymentAttempt::query()->findOrFail($attempt->id)->toAttempt(),
            amount: $connector->amount($amount, $attempt->route->currency),
            idempotencyKey: 'refund-' . $amount,
        );
    }

    private function isToldByDeema(PaymentGatewayAccount $account, Attempt $attempt, string $status, string $key = SimulatedInstalments::DEEMA['api_key'], string $header = 'x-shop-signature'): ?Attempt
    {
        $reference = $this->instalments->orders[$attempt->id]['reference'];

        return $this->hears($account, json_encode(['merchant_order_ref' => $attempt->id, 'order_ref' => $reference, 'status' => $status, 'purchase_id' => 7]), [
            $header => hash_hmac('sha256', "purchase_id7purchase_status{$status}order_reference{$reference}", $key),
        ]);
    }

    public function test_deema_pays_an_order_when_it_captured_and_not_when_it_approved(): void
    {
        $account = $this->aShopWith('deema');
        $attempt = $this->goesToTheProvider('deema', 'KW');
        $this->assertSame(['amount' => 55.0, 'currency_code' => 'KWD', 'merchant_order_id' => $attempt->id], array_diff_key($this->instalments->asked[0]['body'], ['merchant_urls' => 1]));

        $this->instalments->becomes($attempt->id, 'authorized');
        $this->isToldByDeema($account, $attempt, 'authorized');
        $this->assertSame(['authorised', 0], [$this->rowOf($attempt)->state->value, $this->ordersPlaced()], 'funds that are kept are not money');

        $this->instalments->becomes($attempt->id, 'captured');
        $this->assertNull($this->isToldByDeema($account, $attempt, 'captured', key: 'of-somebody-else'));
        $this->assertNull($this->isToldByDeema($account, $attempt, 'captured', header: 'x-deema-signature'), 'the header is the one the merchant named');
        $this->assertSame(0, $this->ordersPlaced());

        $this->isToldByDeema($account, $attempt, 'captured');
        $this->isToldByDeema($account, $attempt, 'captured');
        $this->assertSame(['collected', 1], [$this->rowOf($attempt)->state->value, $this->ordersPlaced()]);
        $this->assertSame('paid', DB::table('orders')->sole()->payment_status);

        $this->assertSame(RefundState::GIVEN_BACK, $this->givesSomeBack($account, $attempt, '12.345')->state);
        $this->assertSame(RefundState::REFUSED, $this->givesSomeBack($account, $attempt, '50.000')->state, 'more than is left');
        $this->instalments->losesTheNextAnswer = true;
        $this->assertSame(RefundState::UNKNOWN, $this->givesSomeBack($account, $attempt, '1.000')->state, 'nobody knows, so nobody says it was not done');
    }

    public function test_a_notification_of_deema_is_not_believed_about_the_money(): void
    {
        $account = $this->aShopWith('deema');
        $attempt = $this->goesToTheProvider('deema', 'KW');

        $this->isToldByDeema($account, $attempt, 'captured');

        $this->assertSame(['waiting', 0], [$this->rowOf($attempt)->state->value, $this->ordersPlaced()], 'deema itself still says pending');
    }

    public function test_another_amount_than_the_one_asked_for_places_no_order(): void
    {
        $account = $this->aShopWith('deema');
        $attempt = $this->goesToTheProvider('deema', 'KW');
        $this->instalments->orders[$attempt->id]['amount'] = 5.5;
        $this->instalments->becomes($attempt->id, 'captured');

        $this->isToldByDeema($account, $attempt, 'captured');

        $this->assertSame(['in_review', 'another_amount', 0], [$this->rowOf($attempt)->state->value, $this->rowOf($attempt)->raised->value, $this->ordersPlaced()]);
    }

    public function test_taly_pays_an_order_by_its_signed_notification_with_the_amount_as_it_was_written(): void
    {
        $account = $this->aShopWith('taly');
        $attempt = $this->goesToTheProvider('taly', 'KW');
        $token = $this->instalments->orders[$attempt->id]['reference'];
        $told = static fn (string $amount): string => '{"amount":' . $amount . ',"orderToken":"' . $token . '","currency":"KWD","orderStatus":"CONFIRMED","merchantOrderId":"' . $attempt->id . '","orderDate":"2027-01-01T15:50:10.926457"}';
        $signed = static fn (string $amount): array => ['Taly-Signature' => hash_hmac('sha256', "{$amount}&KWD&{$attempt->id}&2027-01-01T15:50:10.926457&CONFIRMED&{$token}", SimulatedInstalments::TALY['webhook_secret'])];

        $this->assertNull($this->hears($account, $told('55.000'), $signed('5.000')));
        app(AsksTheProvider::class)->read($attempt->id);
        $this->assertSame(['waiting', 0], [$this->rowOf($attempt)->state->value, $this->ordersPlaced()], 'an answer nobody documented changes nothing');

        $this->hears($account, $told('55.000'), $signed('55.000'));
        $this->assertSame(['collected', 1], [$this->rowOf($attempt)->state->value, $this->ordersPlaced()]);

        $this->assertSame(RefundState::GIVEN_BACK, $this->givesSomeBack($account, $attempt, '10.500')->state);
        $this->assertSame(['orderId' => '7913', 'refundAmount' => 10.5, 'currency' => 'KWD', 'merchantRefundId' => 'refund-10.500'], array_diff_key($this->instalments->askedFor('/refund')[0]['body'], ['returnReason' => 1]));
    }

    public function test_the_vector_in_the_documents_of_taly_is_read_as_they_write_it(): void
    {
        $account = $this->aShopWith('taly');
        $connector = app(PaymentConnectors::class)->connector('taly');
        $delivery = Request::create('https://shop.example/notified', 'POST', content: '{"amount": 2.000, "orderToken": "34b97f38-4bd6-4880-9f0d-cf1edf0d86a4", "currency": "KWD", "orderStatus": "CONFIRMED", "merchantOrderId": "5827585", "orderDate": "2023-08-11T15:50:10.926457"}');
        $delivery->headers->set('Taly-Signature', hash_hmac('sha256', '2.000&KWD&5827585&2023-08-11T15:50:10.926457&CONFIRMED&34b97f38-4bd6-4880-9f0d-cf1edf0d86a4', SimulatedInstalments::TALY['webhook_secret']));

        $this->assertTrue($connector->vouchesFor(account: app(MerchantAccounts::class)->open(account: $account), notification: $delivery));
        $this->assertSame([2000, 'KWD', '5827585'], [$connector->noticeOf($delivery)->says->units, $connector->noticeOf($delivery)->says->currency, $connector->noticeOf($delivery)->ourReference]);
    }

    public function test_a_live_account_of_taly_is_refused_before_anything_is_sent(): void
    {
        $account = $this->aShopWith('taly', environment: 'live');
        $check = app(PaymentConnectors::class)->connector('taly')->check(app(MerchantAccounts::class)->open(account: $account));

        $this->assertSame([false, false, 'paying_later_check_live_server_is_in_no_document'], [$check->asked, $check->passed, $check->words]);
        $this->asksToPayLater(gateway: 'taly', market: 'KW')->assertOk();
        $attempt = PaymentAttempt::query()->sole();
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));
        $this->assertSame(['failed', []], [$attempt->refresh()->state->value, $this->instalments->asked]);
    }

    public function test_madfu_is_only_announced_until_somebody_proves_its_money(): void
    {
        $company = $this->aCompanyIn('SA');
        $account = $this->aMerchant(company: $company, country: 'SA', gateway: 'madfu', secrets: SimulatedInstalments::MADFU, facts: ['merchant_country' => 'SA']);
        $this->takes($account, 'SA', $company, 'SAR');

        $this->assertSame([$account->id => 'not_proved'], $this->reasons($this->decide($this->aContext('SA', $company, 'SAR', gateway: 'madfu'))));
        $this->isProvedInThePanel('madfu', 'SA', 'SAR', protocol: 'checkout');
        $this->assertSame(['madfu'], $this->offered($this->decide($this->aContext('SA', $company, 'SAR', gateway: 'madfu'))));
    }

    public function test_madfu_that_says_paid_and_names_no_amount_is_shown_to_a_person(): void
    {
        $this->aShopWith('madfu');
        $attempt = $this->goesToTheProvider('madfu', 'SA');
        $this->assertSame(125, (int) $this->instalments->orders[$attempt->id]['body']['Order']['Amount']);
        $this->assertSame('551234567', $this->instalments->orders[$attempt->id]['body']['GuestOrderData']['CustomerMobile']);

        $this->instalments->becomes($attempt->id, '125');
        app(AsksTheProvider::class)->read($attempt->id);

        $this->assertSame(['in_review', 'amount_not_told', 0], [$this->rowOf($attempt)->state->value, $this->rowOf($attempt)->raised->value, $this->ordersPlaced()]);
        $this->assertSame(1, $this->timesOnTheListOfAPerson($attempt));
    }

    /** @return array<string, array{string, string}> */
    public static function gateways(): array
    {
        return ['deema' => ['deema', 'api_key'], 'Madfu' => ['madfu', 'api_password'], 'Taly' => ['taly', 'api_password']];
    }

    #[DataProvider('gateways')]
    public function test_keys_are_tried_without_a_payment(string $gateway, string $key): void
    {
        $connector = app(PaymentConnectors::class)->connector($gateway);
        $right = $connector->check(app(MerchantAccounts::class)->open(account: $this->aShopWith($gateway)));
        $market = $gateway === 'madfu' ? 'SA' : 'KW';
        $wrong = $connector->check(app(MerchantAccounts::class)->open(account: $this->aMerchant(company: $this->aCompanyIn($market === 'SA' ? 'KW' : 'SA'), country: $market, gateway: $gateway, secrets: [...self::KEYS[$gateway], $key => 'another'], facts: ['merchant_country' => $market])));

        $this->assertSame([[true, true], [true, false, 'paying_later_check_keys_refused']], [[$right->asked, $right->passed], [$wrong->asked, $wrong->passed, $wrong->words]]);
        $this->assertSame([], $this->instalments->orders);
    }

    #[DataProvider('gateways')]
    public function test_a_start_whose_answer_was_lost_is_not_sent_again(string $gateway): void
    {
        $this->aShopWith($gateway);
        $this->asksToPayLater(gateway: $gateway, market: $gateway === 'madfu' ? 'SA' : 'KW')->assertOk();
        $attempt = PaymentAttempt::query()->sole();
        $this->instalments->losesTheNextAnswer = true;
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));

        $starts = array_filter($this->instalments->asked, static fn (array $one): bool => $one['method'] === 'POST' && preg_match('~/(purchase|CreateOrder|initiate)$~', $one['url']) === 1);
        $this->assertCount(1, $starts);
        $this->assertContains($attempt->refresh()->state->value, ['unknown', 'waiting']);
    }

    #[DataProvider('gateways')]
    public function test_a_purchase_nobody_made_is_ended_at_the_provider(string $gateway): void
    {
        $this->aShopWith($gateway);
        $attempt = $this->goesToTheProvider($gateway, $gateway === 'madfu' ? 'SA' : 'KW');

        $this->assertSame('cancelled', app(AsksTheProvider::class)->end($attempt->id)->state->value);
        $this->assertNotContains($this->instalments->orders[$attempt->id]['state'], ['pending', '124', 'INITIATED']);
        $this->assertSame(0, $this->ordersPlaced());
    }

    /** Madfu has no number of its own for an order that was cancelled, and Taly confirms it once and is not asked how it stands. */
    #[DataProvider('gateways')]
    public function test_it_may_be_ended_twice_and_the_second_time_changes_nothing(string $gateway): void
    {
        $account = app(MerchantAccounts::class)->open(account: $this->aShopWith($gateway));
        $attempt = $this->rowOf($this->goesToTheProvider($gateway, $gateway === 'madfu' ? 'SA' : 'KW'))->toAttempt();
        $connector = app(PaymentConnectors::class)->connector($gateway);
        $first = $connector->end(account: $account, attempt: $attempt)->state->value;
        $ended = $this->instalments->orders;

        $second = $connector->end(account: $account, attempt: $attempt)->state->value;

        $this->assertSame(['cancelled', ['deema' => 'cancelled', 'madfu' => 'expired', 'taly' => 'unknown'][$gateway]], [$first, $second]);
        $this->assertSame($ended, $this->instalments->orders);

        app(AsksTheProvider::class)->end($attempt->id);
        app(AsksTheProvider::class)->end($attempt->id);
        $this->assertNotContains($this->rowOf($attempt)->state->value, ['collected', 'authorised']);
        $this->assertSame(0, $this->ordersPlaced());
    }

    /** @return array<string, array{string, string, string}> */
    public static function paidWhileItWasEnded(): array
    {
        return ['deema' => ['deema', 'captured', 'collected'], 'Madfu' => ['madfu', '125', 'in_review'], 'Taly' => ['taly', 'CONFIRMED', 'waiting']];
    }

    /** Taly says in no document how an order stands, so it goes on waiting for its signed notification. */
    #[DataProvider('paidWhileItWasEnded')]
    public function test_what_was_paid_in_the_meantime_is_never_called_ended(string $gateway, string $paid, string $state): void
    {
        $this->aShopWith($gateway);
        $attempt = $this->goesToTheProvider($gateway, $gateway === 'madfu' ? 'SA' : 'KW');
        $this->instalments->becomes($attempt->id, $paid);

        app(AsksTheProvider::class)->end($attempt->id);

        $this->assertSame([$state, $paid], [$this->rowOf($attempt)->state->value, $this->instalments->orders[$attempt->id]['state']]);
        $this->assertSame($gateway === 'deema' ? 1 : 0, $this->ordersPlaced());
    }

    #[DataProvider('gateways')]
    public function test_an_end_whose_answer_was_lost_is_not_called_an_end_without_asking(string $gateway): void
    {
        $this->aShopWith($gateway);
        $attempt = $this->goesToTheProvider($gateway, $gateway === 'madfu' ? 'SA' : 'KW');
        $this->instalments->losesTheNextAnswer = true;

        app(AsksTheProvider::class)->end($attempt->id);

        $this->assertSame(['deema' => 'cancelled', 'madfu' => 'expired', 'taly' => 'waiting'][$gateway], $this->rowOf($attempt)->state->value);
        $this->assertSame(0, $this->ordersPlaced());
    }

    #[DataProvider('gateways')]
    public function test_it_is_offered_nowhere_until_a_person_turns_it_on(string $gateway): void
    {
        $this->asksToPayLater(gateway: $gateway, market: $gateway === 'madfu' ? 'SA' : 'KW')->assertUnprocessable();

        $this->assertSame([0, []], [PaymentAttempt::query()->count(), $this->instalments->asked]);
        $this->assertTrue(app(PaymentConnectors::class)->describe($gateway)->can(PaymentCapability::START));
    }

    private function timesOnTheListOfAPerson(Attempt $attempt): int
    {
        return DB::table('payment_follow_ups')->where('payment_id', $attempt->paymentRequestId)->count();
    }
}

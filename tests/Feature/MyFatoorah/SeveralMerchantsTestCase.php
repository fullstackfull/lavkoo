<?php

namespace Tests\Feature\MyFatoorah;

use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Storefront\StorefrontResolver;
use App\Traits\Payment;
use Illuminate\Testing\TestResponse;
use Tests\Support\MyFatoorahMerchants;

/**
 * Base for the tests of several merchants at once: whose account a call is made as, on which host, in whose currency, and what is known about whom.
 *
 * Three merchants on MyFatoorah, each with a key, a signing secret and a book of its own (Tests\Support\MyFatoorahMerchants):
 *
 *   THE PLATFORM'S  the one settings row every payment of today goes through, and here the Saudi payments that name no account;
 *   THE SAUDI       the gateway account of the Saudi company: the same host as the platform's, and another key;
 *   THE KUWAITI     the gateway account of the Kuwaiti company: the host of its own country, and dinars of three decimals.
 *
 * All three are served by ONE application in one process, which is what a worker is, so a connection remembered from one payment and used for the next
 * would show. A merchant asked about another's payment answers that it does not know it, so nothing here passes by asking the wrong one.
 *
 * Production mode, because the sandbox is one host for every country and would hide which one was called. Kuwait's own host is not on the list the
 * repository ships, so it is listed here the way an operator lists it.
 */
abstract class SeveralMerchantsTestCase extends CompanyAccountsTestCase
{
    protected const PLATFORM = 'platform';

    protected const SAUDI = 'SA';

    protected const KUWAITI = 'KW';

    /** Where each merchant is called, what it is called with, what it signs with and the address it is told to notify. */
    protected const MERCHANTS = [
        self::PLATFORM => [
            'host' => MyFatoorahMerchants::SAUDI_ARABIA,
            'key' => 'platform-live-key',
            'secret' => 'platform-live-secret',
            'notify' => '/api/myfatoorah/webhook',
        ],
        self::SAUDI => [
            'host' => MyFatoorahMerchants::SAUDI_ARABIA,
            'key' => 'sa-merchant-key',
            'secret' => 'saudi-secret',
            'notify' => '/api/payments/account/saudi-token/webhook',
        ],
        self::KUWAITI => [
            'host' => MyFatoorahMerchants::KUWAIT,
            'key' => 'kw-merchant-key',
            'secret' => 'kuwaiti-secret',
            'notify' => '/api/payments/account/kuwaiti-token/webhook',
        ],
    ];

    protected MyFatoorahMerchants $myFatoorah;

    /** @var array<string, string> by payment, the link its customer is sent to */
    private array $links = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->installTheCompanyAndAccountTables();
        $this->anAdministratorIsSignedIn();
        $this->configureGateway(mode: 'live', apiKey: self::MERCHANTS[self::PLATFORM]['key'], webhookSecret: self::MERCHANTS[self::PLATFORM]['secret']);
        config(['myfatoorah.account_hosts.KW.live' => 'https://' . self::MERCHANTS[self::KUWAITI]['host']]);

        $this->myFatoorah = (new MyFatoorahMerchants())->answer();
        foreach (self::MERCHANTS as $merchant) {
            $this->myFatoorah->open(host: $merchant['host'], key: $merchant['key']);
        }
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /** @return array<string, PaymentGatewayAccount> the two companies' accounts, opened and switched on */
    protected function openTheCompanysAccounts(string $environment = 'live'): array
    {
        $this->turnCompanyAccountsOn();
        $open = fn (string $country, string $token): PaymentGatewayAccount => $this->anAccountFor(
            country: $country,
            webhookSecret: self::MERCHANTS[$country]['secret'],
            token: $token,
            environment: $environment,
        );

        return [self::SAUDI => $open(self::SAUDI, 'saudi-token'), self::KUWAITI => $open(self::KUWAITI, 'kuwaiti-token')];
    }

    /**
     * Payments placed the way the checkout places them, inside the storefront of their market, in its currency, by the writer that records whose
     * account takes each. The link it answers is the one the customer is sent to.
     *
     * @param array<string, float|int> $amounts
     * @param string                   $phone   as the customer typed it
     * @param string                   $gateway the spelling of this gateway's key the checkout was handed
     *
     * @return array<string, string> the id of each payment, under the name its amount was given
     */
    protected function placedIn(string $country, array $amounts, string $phone = '', string $gateway = GatewayConfigRepository::KEY): array
    {
        return array_map(function (float|int $amount) use ($country, $phone, $gateway): string {
            $link = StorefrontResolver::fromConfig()->context(explicitChoice: $country)->serve(static fn (): string => (string) Payment::generate_link(
                new Payer('A Customer', 'customer@example.test', $phone, ''),
                new PaymentInfo(
                    success_hook: 'myfatoorah_test_success_hook',
                    failure_hook: 'myfatoorah_test_failure_hook',
                    currency_code: StorefrontResolver::fromConfig()->currencyOf($country),
                    payment_method: $gateway,
                    payment_platform: 'web',
                    payer_id: '7',
                    receiver_id: '100',
                    additional_data: ['customer_id' => 7],
                    payment_amount: $amount,
                    attribute: 'order',
                    attribute_id: '12345',
                ),
                new Receiver('receiver_name', 'example.png'),
            ));
            parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
            $this->links[$query['payment_id']] = $link;

            return $query['payment_id'];
        }, $amounts);
    }

    protected function start(string $payment): TestResponse
    {
        return $this->get($this->links[$payment] ?? '/payment/myfatoorah/pay?payment_id=' . $payment);
    }

    /** @param string|null $amount what they paid, when it is not what they were asked for */
    protected function theCustomerPays(string $payment, ?string $amount = null): string
    {
        return $this->myFatoorah->customerPays($this->referenceOf($payment), $amount);
    }

    protected function theCustomerReturns(string $payment, string $paid): TestResponse
    {
        return $this->get(route('myfatoorah.callback', ['reference' => $this->referenceOf($payment), 'paymentId' => $paid]));
    }

    /** The operator refunds this much of a payment. Answers what the operator is told. */
    protected function refund(string $payment, string $amount, string $comment = ''): string
    {
        $this->post(
            route('admin.third-party.payment-method.myfatoorah.attempts.refund', ['attempt' => $this->attemptOf($payment)->id]),
            ['amount' => $amount, 'comment' => $comment],
        )->assertRedirect();

        return (string) (collect(session('laravel-toaster-magic::messages'))->last()['message'] ?? '');
    }

    protected function attemptOf(string $payment): MyFatoorahPaymentAttempt
    {
        return MyFatoorahPaymentAttempt::query()->where('payment_request_id', $payment)->firstOrFail();
    }

    protected function referenceOf(string $payment): string
    {
        return (string) $this->attemptOf($payment)->external_identifier;
    }

    /** @param list<string> $calls every call that left since the last time this was asked, in the order they left */
    protected function assertSent(array $calls, string $message = ''): void
    {
        $this->assertSame($calls, array_map($this->inWords(...), $this->myFatoorah->calls()), $message);
    }

    /** @param list<string> $calls */
    protected function assertSentInAnyOrder(array $calls, string $message = ''): void
    {
        $sent = array_map($this->inWords(...), $this->myFatoorah->calls());
        sort($calls);
        sort($sent);

        $this->assertSame($calls, $sent, $message);
    }

    protected function aStart(string $merchant, string $money): string
    {
        ['host' => $host, 'key' => $key, 'notify' => $address] = self::MERCHANTS[$merchant];

        return "POST https://{$host}/v3/payments as {$key}: {$money}, notify http://localhost{$address}";
    }

    protected function aRead(string $merchant, string $path, ?string $key = null): string
    {
        return 'GET https://' . self::MERCHANTS[$merchant]['host'] . $path . ' as ' . ($key ?? self::MERCHANTS[$merchant]['key']);
    }

    protected function aRefund(string $merchant, string $paid, string $amount, ?string $key = null): string
    {
        $key ??= self::MERCHANTS[$merchant]['key'];

        return 'POST https://' . self::MERCHANTS[$merchant]['host'] . "/v3/refunds as {$key}: {$amount} of {$paid}";
    }

    /** One call as it was on the wire, in the words of the three above. An amount is quoted from the body as it was written, not read as a number. */
    private function inWords(array $call): string
    {
        $words = "{$call['method']} {$call['url']} as {$call['key']}";
        $body = (array) json_decode($call['body'], true);

        if ($body === [] || preg_match('/"Amount":([^,}]+)/', $call['body'], $amount) !== 1) {
            return $words;
        }

        return $words . ': ' . $amount[1] . (isset($body['Order'])
            ? " {$body['Order']['Currency']}, notify {$body['IntegrationUrls']['Webhook']}"
            : " of {$body['PaymentId']}");
    }
}

<?php

namespace Tests\Feature\MyFatoorah;

use App\Services\MyFatoorah\ConnectionTester;
use App\Services\MyFatoorah\GatewayConfig;
use App\Services\MyFatoorah\MyFatoorahClient;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MyFatoorahMerchants;

/**
 * D2-07: WHICH HOST A COMPANY'S KEY IS SENT TO is read from `config/myfatoorah.php` and from nowhere else.
 *
 * The provider serves each country from a host of its own, and a key belongs to one of them. The list is a security gate: it says where a merchant's
 * key may go, so it lives in the configuration file, an account names only its country and its environment, and a country the list does not answer for
 * is refused with a reason. It is never answered with the host of another.
 *
 * Asked with `myfatoorah:test-account`, the one call there is that needs no payment.
 */
class ACompanysKeyGoesOnlyToTheHostListedForItsCountryTest extends SeveralMerchantsTestCase
{
    private const SANDBOX = 'https://' . MyFatoorahMerchants::SANDBOX;

    /**
     * What the repository ships: the two hosts it knew, one sandbox for every country and production for Saudi Arabia alone.
     *
     * Every other country has its place in the list and no production host in it, so an account of one is refused until an operator lists its host.
     */
    private const SHIPPED = [
        'SA' => ['test' => self::SANDBOX, 'live' => 'https://' . MyFatoorahMerchants::SAUDI_ARABIA],
        'AE' => ['test' => self::SANDBOX, 'live' => null],
        'KW' => ['test' => self::SANDBOX, 'live' => null],
        'QA' => ['test' => self::SANDBOX, 'live' => null],
        'BH' => ['test' => self::SANDBOX, 'live' => null],
        'OM' => ['test' => self::SANDBOX, 'live' => null],
    ];

    public function test_the_shipped_list_answers_for_the_sandbox_of_six_countries_and_the_production_of_one(): void
    {
        $this->theListIsAsShipped();
        $this->turnCompanyAccountsOn();

        foreach (self::SHIPPED as $country => $hosts) {
            foreach ($hosts as $environment => $host) {
                $account = $this->anAccountFor(country: $country, webhookSecret: null, token: "{$country}-{$environment}", environment: $environment);
                $this->myFatoorah->open(host: MyFatoorahMerchants::SANDBOX, key: $this->theKeyOf($country));
                $answer = app(ConnectionTester::class)->testAccount(account: $account);

                $this->assertSame($host !== null, $answer['ok'], "{$country} {$environment}");
                $this->assertSame(
                    $host === null ? [] : [$host . '/v3/payment-methods'],
                    array_column($this->myFatoorah->calls(), 'url'),
                    "{$country} {$environment}",
                );

                if ($host === null) {
                    $this->assertSame(
                        "Gateway account {$account->id} has no host listed for its country and environment (myfatoorah.account_hosts).",
                        $answer['message'],
                    );
                }
            }
        }
    }

    /** Nothing an account's row holds names a host, and neither does the platform's own host, which an environment variable may move. */
    public function test_nothing_stored_and_nothing_of_the_platforms_names_a_host(): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        $credentials = json_decode((string) DB::table('payment_gateway_accounts')->where('id', $kuwaiti->id)->value('credentials'), true);
        DB::table('payment_gateway_accounts')->where('id', $kuwaiti->id)->update([
            'label' => 'https://label.example',
            'credentials' => json_encode($credentials + ['base_url' => 'https://base-url.example', 'host' => 'host.example', 'mode' => 'test']),
        ]);
        config(['myfatoorah.hosts.live' => 'https://platform.example', 'myfatoorah.allowed_hosts' => ['platform.example', 'base-url.example']]);

        $this->artisan('myfatoorah:test-account', ['country' => 'KW', 'environment' => 'live'])->assertSuccessful();

        $this->assertSent([$this->aRead(self::KUWAITI, '/v3/payment-methods')]);
    }

    /** @return array<string, array{mixed}> */
    public static function whatIsNotAHost(): array
    {
        return [
            'an address without encryption' => ['http://api.myfatoorah.com'],
            'a name without a scheme' => ['api.myfatoorah.com'],
            'a scheme without a name' => ['https://'],
            'an empty line' => [''],
            'a list of two' => [['https://api.myfatoorah.com', 'https://api-ae.myfatoorah.com']],
            'a switch' => [true],
        ];
    }

    #[DataProvider('whatIsNotAHost')]
    public function test_a_line_of_the_list_that_is_not_one_https_address_lists_nothing(mixed $line): void
    {
        $this->openTheCompanysAccounts();
        config(['myfatoorah.account_hosts.KW.live' => $line]);

        $this->artisan('myfatoorah:test-account', ['country' => 'KW', 'environment' => 'live'])
            ->expectsOutputToContain('has no host listed for its country and environment')
            ->assertFailed();

        $this->assertSent([]);
    }

    /** @return array<string, array{string}> */
    public static function whereACompanysKeyMustNotGo(): array
    {
        return [
            'the host of another country, which the platform may call' => ['https://' . MyFatoorahMerchants::SAUDI_ARABIA],
            'the sandbox, for a production account' => [self::SANDBOX],
            'a host that begins like the listed one' => ['https://api.myfatoorah.com.elsewhere.example'],
            'the listed host without encryption' => ['http://api.myfatoorah.com'],
        ];
    }

    /** The client looks at the address once more before the key leaves the server, so a connection put together with any other host is not called. */
    #[DataProvider('whereACompanysKeyMustNotGo')]
    public function test_the_client_calls_a_company_account_on_no_other_host(string $elsewhere): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        $answer = app(MyFatoorahClient::class)->get(new GatewayConfig(
            activeInAdmin: true,
            mode: 'live',
            apiKey: $this->theKeyOf('KW'),
            webhookSecret: null,
            baseUrl: $elsewhere,
            currency: 'KWD',
            title: '',
            enabledMethods: [],
            accountMethods: [],
            lastTestAt: null,
            lastTestResult: null,
            lastTestMessage: null,
            accountStatus: null,
            invoiceLookupProof: [],
            accountId: (int) $kuwaiti->id,
            country: 'KW',
        ), 'payment_methods');

        $this->assertSame('blocked_host', $answer->errorCode);
        $this->assertSent([]);
    }

    private function theListIsAsShipped(): void
    {
        config(['myfatoorah.account_hosts' => (require config_path('myfatoorah.php'))['account_hosts']]);
    }
}

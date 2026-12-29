<?php

namespace Tests\Feature\MyFatoorah;

use App\Enums\MyFatoorah\GatewayStatus;
use App\Services\MyFatoorah\GatewayAvailability;
use App\Services\MyFatoorah\MyFatoorahClient;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;

/**
 * The provider serves each country from a host of its own. A shop of another country than Saudi Arabia sent its live key to the Saudi host, because that was the
 * one host this platform knew; it goes to the host listed for the country of the shop now, and nowhere where none is listed.
 */
class TheShopsOwnKeyGoesOnlyToTheHostOfItsCountryTest extends MyFatoorahTestCase
{
    use BecomesAShopOfAnotherCountry;

    /** @return array<string, array{string}> */
    public static function shops(): array
    {
        return ['of Saudi Arabia' => ['SA'], 'of Kuwait' => ['KW'], 'of Iraq' => ['IQ']];
    }

    #[DataProvider('shops')]
    public function test_the_hosts_of_the_shop_are_the_rehearsals_and_the_one_listed_for_its_country(string $country): void
    {
        $this->becomeAShopOf(country: $country);
        $listed = config("myfatoorah.account_hosts.$country.live");

        $this->assertSame($country === 'SA', $listed !== null, 'A host was entered or taken out: this test names the countries that have one.');
        $this->assertSame($listed, config('myfatoorah.hosts.live'));
        $this->assertSame(array_values(array_filter(['apitest.myfatoorah.com', parse_url((string) $listed, PHP_URL_HOST)])), config('myfatoorah.allowed_hosts'));
    }

    public function test_real_payments_wait_where_the_host_of_the_country_is_not_entered(): void
    {
        $this->becomeAShopOf(country: 'KW');
        config(['myfatoorah.enabled' => true]);
        $this->configureGateway(mode: 'live');
        Http::fake();

        $connection = $this->configRepo()->get();

        $this->assertSame(GatewayStatus::NoHostForThisCountry, app(GatewayAvailability::class)->check()['status']);
        $this->assertFalse(app(MyFatoorahClient::class)->get($connection, 'payment_methods')->succeeded);
        Http::assertNothingSent();
        $this->assertSame('https://apitest.myfatoorah.com', $this->configRepo()->forMode('test')->baseUrl);
    }

    public function test_a_host_named_beside_the_list_is_not_asked(): void
    {
        $this->becomeAShopOf(country: 'KW');
        config(['myfatoorah.hosts.live' => 'https://api-sa.myfatoorah.com']);

        $this->assertSame('', $this->configRepo()->forMode('live')->baseUrl);
    }

    public function test_the_line_that_opens_the_country_opens_it_for_the_shop(): void
    {
        $this->becomeAShopOf(country: 'KW');
        config(['myfatoorah.account_hosts.KW.live' => 'https://kuwait.myfatoorah.example']);

        $this->assertSame('https://kuwait.myfatoorah.example', $this->configRepo()->forMode('live')->baseUrl);
    }

    public function test_the_page_of_the_keys_says_that_the_host_is_missing_and_tries_nothing(): void
    {
        $keys = fn (string $host): string => view('admin-views.third-party.payment-method.partials._account-keys', [
            'mode' => 'live', 'name' => 'live', 'host' => $host, 'environmentEnabled' => true, 'config' => ['mode' => 'live'],
            'file' => ['has_api_key' => true, 'has_webhook_secret' => true, 'last_test_at' => null],
        ])->render();
        $isMissing = translate('myfatoorah_address_for_real_payments_in_this_country_is_not_entered_yet');

        $this->assertStringContainsString($isMissing, $keys(''));
        $this->assertStringContainsString('disabled', $keys(''));
        $this->assertStringNotContainsString($isMissing, $keys('https://api-sa.myfatoorah.com'));
        $this->assertStringNotContainsString('disabled', $keys('https://api-sa.myfatoorah.com'));
    }
}

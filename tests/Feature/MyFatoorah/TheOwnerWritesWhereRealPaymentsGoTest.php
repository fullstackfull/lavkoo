<?php

namespace Tests\Feature\MyFatoorah;

use App\Enums\MyFatoorah\GatewayStatus;
use App\Http\Controllers\Admin\MyFatoorah\SettingsController;
use App\Services\MyFatoorah\AddressesWrittenInThePanel;
use App\Services\MyFatoorah\GatewayAvailability;
use App\Services\MyFatoorah\MyFatoorahClient;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;

/**
 * MyFatoorah names the address of a country in the merchant's agreement, and only the server's configuration could hold it. The owner of the shop writes it on the
 * page of the gateway now; a key still goes to a host of MyFatoorah itself or nowhere.
 */
class TheOwnerWritesWhereRealPaymentsGoTest extends MyFatoorahTestCase
{
    use BecomesAShopOfAnotherCountry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->becomeAShopOf(country: 'KW');
        config(['myfatoorah.enabled' => true]);
        $this->configureGateway(mode: 'live');
    }

    public function test_the_shop_takes_real_payments_at_the_address_its_owner_wrote(): void
    {
        $this->assertSame(['KW' => ''], app(AddressesWrittenInThePanel::class)->asked());

        $this->write(addresses: ['KW' => ' https://API.myfatoorah.com/ ']);

        $connection = $this->configRepo()->get();
        $this->assertSame('https://api.myfatoorah.com', $connection->baseUrl);
        $this->assertSame(['KW' => 'https://api.myfatoorah.com'], app(AddressesWrittenInThePanel::class)->asked());
        $this->assertNotSame(GatewayStatus::NoHostForThisCountry, app(GatewayAvailability::class)->check()['status']);

        Http::fake(['https://api.myfatoorah.com/*' => Http::response(['IsSuccess' => true, 'Data' => []])]);
        app(MyFatoorahClient::class)->get($connection, 'payment_methods');
        Http::assertSent(static fn (OutgoingRequest $request): bool => str_starts_with($request->url(), 'https://api.myfatoorah.com/'));
    }

    public function test_an_emptied_field_takes_the_address_away_and_the_title_stays(): void
    {
        $this->write(addresses: ['KW' => 'api.myfatoorah.com']);
        $this->write(addresses: ['KW' => null]);

        $this->assertSame('', $this->configRepo()->forMode('live')->baseUrl);
        $this->assertSame('A title', json_decode((string) DB::table('addon_settings')->value('additional_data'), true)['gateway_title']);
    }

    /** @return array<string, array{string}> */
    public static function addressesOfSomebodyElse(): array
    {
        return [
            'another host' => ['https://evil.example.com'], 'a host that only ends alike' => ['https://notmyfatoorah.com'], 'the name in front' => ['https://myfatoorah.com.evil.example'],
            'no encryption' => ['http://api.myfatoorah.com'], 'a user before the host' => ['https://api.myfatoorah.com@evil.example'], 'a port' => ['https://api.myfatoorah.com:8443'],
            'a path' => ['https://api.myfatoorah.com/v2'], 'the rehearsal' => ['https://apitest.myfatoorah.com'],
        ];
    }

    #[DataProvider('addressesOfSomebodyElse')]
    public function test_an_address_that_is_not_one_of_the_provider_is_refused_and_never_read(string $address): void
    {
        $answer = $this->write(addresses: ['KW' => $address]);
        $this->assertTrue($answer->getSession()->get('errors')->has('live_hosts.KW'));

        // And where a hand put it into the row, it is as if nothing stood there.
        DB::table('addon_settings')->update(['additional_data' => json_encode(['live_hosts' => ['KW' => $address]])]);
        $this->assertSame('', $this->configRepo()->forMode('live')->baseUrl);
    }

    public function test_a_country_listed_in_the_configuration_is_not_asked_for_and_not_changed(): void
    {
        config(['myfatoorah.account_hosts.KW.live' => 'https://api-kw.myfatoorah.com']);

        $this->assertSame([], app(AddressesWrittenInThePanel::class)->asked());
        $this->write(addresses: ['KW' => 'https://api.myfatoorah.com', 'SA' => 'https://api.myfatoorah.com']);
        $this->assertSame('https://api-kw.myfatoorah.com', $this->configRepo()->forMode('live')->baseUrl);
        $this->assertStringNotContainsString('live_hosts', (string) DB::table('addon_settings')->value('additional_data'));
    }

    private function write(array $addresses): RedirectResponse
    {
        $request = Request::create('/admin/third-party/payment-method/myfatoorah', 'POST', ['mode' => 'live', 'gateway_title' => 'A title', 'live_hosts' => $addresses]);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);
        $this->configRepo()->forget();

        return tap(app(SettingsController::class)->update($request), fn () => $this->configRepo()->forget());
    }
}

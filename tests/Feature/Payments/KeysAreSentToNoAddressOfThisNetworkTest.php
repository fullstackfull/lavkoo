<?php

namespace Tests\Feature\Payments;

use App\Http\Controllers\Payment_Methods\MtnCashPaymentController;
use App\Http\Controllers\Payment_Methods\PaytabsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsATerminalOfMtn;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\Support\NamesOfProvidersAreMadeUp;
use Tests\TestCase;

/** PayTabs and MTN Cash are asked at an address that a person types. The keys of the shop go to a name on the open net over https, and to nothing else. */
class KeysAreSentToNoAddressOfThisNetworkTest extends TestCase
{
    use BuildsATerminalOfMtn;
    use BuildsWalletTopUpWorld;

    private const A_PROVIDER = 'https://secure.provider.example';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->buildATerminalOfMtn();
        NamesOfProvidersAreMadeUp::inThisApplication(but: [
            'inside.provider.example' => ['10.0.0.7'],
            'this-server.provider.example' => ['203.0.113.10', '127.0.0.1'],
            'sixth.provider.example' => ['fd00::7'],
            'nobody.provider.example' => [],
        ]);
        Http::preventStrayRequests();
        Http::fake(static fn () => Http::response(['Errno' => 0, 'Receipt' => ['Status' => 1]]));
    }

    /** @return array<string, array{string}> */
    public static function addressesOfNoProvider(): array
    {
        return array_map(static fn (string $address): array => [$address], [
            'plain http' => 'http://secure.provider.example',
            'figures' => 'https://203.0.113.10',
            'this server in figures' => 'https://127.0.0.1',
            'one figure' => 'https://2130706433',
            'a figure of sixteen' => 'https://0x7f.1',
            'the sixth protocol' => 'https://[::1]',
            'a name without a place' => 'https://localhost',
            'a name that leads into the network' => 'https://inside.provider.example',
            'a name that leads to this server as well' => 'https://this-server.provider.example',
            'a name that leads into the network by the sixth protocol' => 'https://sixth.provider.example',
            'a name that leads nowhere' => 'https://nobody.provider.example',
            'another name before the sign' => 'https://secure.provider.example@inside.provider.example',
        ]);
    }

    #[DataProvider('addressesOfNoProvider')]
    public function test_paytabs_is_not_asked_there(string $address): void
    {
        $this->askPaytabsAt($address);

        Http::assertNothingSent();
    }

    #[DataProvider('addressesOfNoProvider')]
    public function test_mtn_cash_is_not_asked_there_by_any_of_its_doors(string $address): void
    {
        $this->settingsOf(gateway: 'mtn_cash', values: ['terminal_id' => 'TERM-1', 'serial' => 'S-1', 'activation_code' => 'A1B2C3D4', 'api_url' => $address]);
        $this->assertSame(422, $this->mtn()->authTest()->getStatusCode());
        $this->mtn()->initiate(Request::create('/', 'POST', ['payment_id' => $this->aPaymentOf('mtn_cash'), 'phone' => '0944123456']));
        DB::table('mtn_cash_terminals')->update(['is_activated' => 0, 'public_key' => Crypt::encryptString('made-up-public-key')]);
        $this->assertSame(422, $this->mtn()->activate()->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_a_provider_is_asked_as_it_was_and_no_answer_leads_the_keys_on(): void
    {
        $this->askPaytabsAt(self::A_PROVIDER);
        $this->settingsOf(gateway: 'mtn_cash', values: ['terminal_id' => 'TERM-1', 'serial' => 'S-1', 'activation_code' => 'A1B2C3D4', 'api_url' => self::A_PROVIDER . '/pos']);
        $this->mtn()->authTest();
        DB::table('mtn_cash_terminals')->update(['is_activated' => 0, 'public_key' => Crypt::encryptString('made-up-public-key')]);
        $this->mtn()->activate();

        $this->assertSame(
            [self::A_PROVIDER . '/payment/request', self::A_PROVIDER . '/pos', self::A_PROVIDER . '/pos'],
            Http::recorded()->map(static fn (array $call): string => $call[0]->url())->all(),
        );
    }

    private function askPaytabsAt(string $address): void
    {
        $this->settingsOf(gateway: 'paytabs', values: ['profile_id' => '70518', 'server_key' => 'made-up-key', 'base_url' => $address]);
        $this->app->forgetInstance(PaytabsController::class);
        app()->call([app(PaytabsController::class), 'payment'], ['request' => Request::create('/', 'GET', ['payment_id' => $this->aPaymentOf('paytabs')])]);
    }

    private function mtn(): MtnCashPaymentController
    {
        return app(MtnCashPaymentController::class);
    }

    /** @param array<string, string> $values */
    private function settingsOf(string $gateway, array $values): void
    {
        $values = json_encode($values);
        DB::table('addon_settings')->where('key_name', $gateway)->delete();
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => $gateway, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1, 'live_values' => $values, 'test_values' => $values,
        ]);
    }

    private function aPaymentOf(string $gateway): string
    {
        $payment = (string) Str::uuid();
        DB::table('payment_requests')->insert([
            'id' => $payment, 'payment_amount' => 1500, 'currency_code' => $gateway === 'paytabs' ? 'SAR' : 'SYP', 'payment_method' => $gateway, 'is_paid' => 0, 'attribute_id' => '1',
            'payer_information' => json_encode(['name' => 'Made up', 'email' => 'made-up@example.test', 'phone' => '0500000000', 'address' => 'x']), 'additional_data' => '{}',
        ]);

        return $payment;
    }
}

<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Services\Payments\GatewayCurrencySupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMyFatoorahSchema;

/**
 * The currency a payment by Paymera is stored in is one its terminal takes (axis-d:811).
 *
 * The terminal of the shop takes one currency, and the operator records which. What is recorded is asked where the currency of a payment is chosen and where
 * a payment is refused before it is made, and not only where Paymera is about to be asked: a payment stored in the other currency could never be paid.
 */
class TheCheckoutChoosesTheCurrencyThePaymeraTerminalTakesTest extends PaymentCurrencyTestCase
{
    use BuildsMyFatoorahSchema;

    private const PAGE = 'https://pay.example.test/session';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderEditTables();
        $this->createAddonSettingsTable();
        config(['services.paymera.secret_key' => 'the-secret-of-this-test']);
        Http::fake(['*/api/create-payment' => Http::response(['ErrorCode' => 0, 'Data' => ['url' => self::PAGE, 'paymentId' => 'PM-1']])]);
    }

    /** @return array<string, array{?string, string, string, string}> what is recorded, the shopper's currency, the store's own, and the payment's */
    public static function terminals(): array
    {
        return [
            'a pound terminal, a riyal shopper in a store of pounds' => ['SYP', 'SAR', 'SYP', 'SYP'],
            'a pound terminal, a dollar shopper in a store of pounds' => ['SYP', 'USD', 'SYP', 'SYP'],
            'a pound terminal, a pound shopper in a store of riyals' => ['SYP', 'SYP', 'SAR', 'SYP'],
            'a dollar terminal, a riyal shopper in a store of dollars' => ['USD', 'SAR', 'USD', 'USD'],
            'a dollar terminal, a dollar shopper in a store of riyals' => ['USD', 'USD', 'SAR', 'USD'],
            'a record written in small letters' => [' syp ', 'SAR', 'SYP', 'SYP'],
            'nothing recorded, a pound shopper' => [null, 'SYP', 'SAR', 'SYP'],
            'nothing recorded, a dollar shopper' => [null, 'USD', 'SAR', 'USD'],
            'an empty record, a riyal shopper in a store of dollars' => ['', 'SAR', 'USD', 'USD'],
        ];
    }

    #[DataProvider('terminals')]
    public function test_a_checkout_is_stored_in_a_currency_the_terminal_takes_and_goes_on_to_paymera(
        ?string $recorded,
        string $browsing,
        string $ofTheStore,
        string $stored,
    ): void {
        $this->aStoreThatPricesInPoundsToo(ofItsOwn: $ofTheStore);
        $this->theTerminalTakes($recorded);

        $this->startsAPayment('checkout', $browsing);

        $this->assertSame(['currency' => $stored, 'amount' => ['USD' => 100.0, 'SYP' => 1300000.0][$stored]], $this->theCharge());
        $this->get('/payment/paymera/pay?payment_id=' . DB::table('payment_requests')->value('id'))->assertRedirect(self::PAGE);
        Http::assertSentCount(1);
    }

    /** A terminal that takes neither the shopper's currency nor the store's own takes no payment, and Paymera is not asked for one. */
    public function test_a_terminal_that_takes_neither_currency_takes_no_payment(): void
    {
        $this->aStoreThatPricesInPoundsToo();

        foreach (['SYP', 'USD', null] as $recorded) {
            $this->theTerminalTakes($recorded);
            $this->startsAPayment('checkout', 'SAR')->assertStatus(403);
        }

        $this->assertSame(0, $this->paymentRequests());
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function theOtherStarts(): array
    {
        return ['money into the wallet' => ['wallet top-up'], 'what an edited order still owes' => ['due payment']];
    }

    #[DataProvider('theOtherStarts')]
    public function test_the_other_payments_are_stored_in_the_currency_of_the_terminal_too(string $start): void
    {
        $this->aStoreThatPricesInPoundsToo(ofItsOwn: 'SYP');
        $this->walletTopUpIsOpen();
        $this->theTerminalTakes('SYP');

        $this->startsAPayment($start, 'SAR');

        $this->assertSame('SYP', $this->theCharge()['currency']);
    }

    /** With the refusal on, a payment in the other currency is refused before it is made, as for any gateway that does not take a currency. */
    public function test_the_refusal_before_a_payment_judges_by_the_terminal(): void
    {
        $this->aStoreThatPricesInPoundsToo();
        $this->switchTheRefusalOn();
        $refused = static fn (string $currency): bool => app(GatewayCurrencySupport::class)->decide(gateway: 'paymera', currencyCode: $currency)->refused();

        $this->assertSame([false, false, true], array_map($refused, ['SYP', 'USD', 'SAR']), 'nothing is recorded, so both are taken');

        $this->theTerminalTakes('SYP');
        $this->assertSame([false, true, true], array_map($refused, ['SYP', 'USD', 'SAR']));

        $this->theTerminalTakes('SAR');
        $this->assertSame([true, true, true], array_map($refused, ['SYP', 'USD', 'SAR']), 'a terminal no payment can use is not a gateway that makes no claim');
    }

    /** @return array<string, array{?string, string, int}> what is recorded, what is typed over it, and whether the gateway is left on */
    public static function whatIsSaved(): array
    {
        return [
            'the currency the store prices in, over the one it does not' => ['SYP', 'USD', 1],
            'the one it does not price in, over the one it does' => ['USD', 'SYP', 0],
            'the record taken away' => ['SYP', '', 1],
        ];
    }

    /** The screen leaves a gateway on only where the store prices in a currency it takes, judged by what is being saved and not by what it replaces. */
    #[DataProvider('whatIsSaved')]
    public function test_saving_the_terminal_judges_the_currency_being_saved(string $recorded, string $typed, int $isOn): void
    {
        $this->aStoreThatPricesInPoundsToo(isActive: false);
        $this->theTerminalTakes($recorded);

        $this->withoutMiddleware()->put('/admin/third-party/payment-method/addon-payment-set', [
            'gateway' => 'paymera', 'mode' => 'test', 'status' => 1, 'gateway_title' => 'Paymera',
            'terminal_id' => 'TERM-1', 'username' => 'u', 'token' => 't', 'terminal_currency' => $typed,
        ])->assertRedirect();

        $row = DB::table('addon_settings')->where('key_name', 'paymera')->first();
        $this->assertSame([$typed, $isOn], [json_decode($row->test_values, true)['terminal_currency'] ?? '', (int) $row->is_active]);
    }

    private function aStoreThatPricesInPoundsToo(bool $isActive = true, string $ofItsOwn = 'SAR'): void
    {
        $this->aMultiCurrencyStore();
        DB::table('currencies')->insert([
            'id' => 5, 'name' => 'Syrian Pound', 'code' => 'SYP', 'symbol' => 'SYP', 'exchange_rate' => 13000, 'status' => $isActive ? 1 : 0,
        ]);
        $this->setSetting('system_default_currency', DB::table('currencies')->where('code', $ofItsOwn)->value('id'));
    }

    private function theTerminalTakes(?string $currency): void
    {
        $values = ['terminal_id' => 'TERM-1', 'username' => 'u', 'token' => 't'] + ($currency === null ? [] : ['terminal_currency' => $currency]);
        DB::table('addon_settings')->where('key_name', 'paymera')->delete();
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => 'paymera', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'live_values' => json_encode(['terminal_currency' => 'EUR'] + $values), 'test_values' => json_encode($values),
            'additional_data' => json_encode(['gateway_title' => 'Paymera', 'gateway_image' => '']), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function startsAPayment(string $start, string $browsing): TestResponse
    {
        $customer = $this->makeCustomer();
        $asked = ['payment_method' => 'paymera', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'current_currency_code' => $browsing];

        return match ($start) {
            'checkout' => $this->startsACheckout($customer, $asked),
            'wallet top-up' => $this->asCustomer($customer)->postJson('/customer/customer-add-fund-request', $asked + ['amount' => 50]),
            'due payment' => $this->asCustomer($customer)->postJson('/api/v1/edit-order/due-payment-by-digital-payment', $asked + [
                'order_id' => $this->anOrderWithADueAmount($customer->id)->id,
            ]),
        };
    }

    /** @param array<string, string> $asked */
    private function startsACheckout(User $customer, array $asked): TestResponse
    {
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->asCustomer($customer)->postJson('/api/v1/digital-payment', $asked + [
            'address_id' => $address->id, 'customer_id' => $customer->id, 'is_guest' => 0,
        ]);
    }
}

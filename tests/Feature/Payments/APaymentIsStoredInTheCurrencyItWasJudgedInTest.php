<?php

namespace Tests\Feature\Payments;

use App\Exceptions\PaymentNamesNoCurrencyException;
use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Models\User;
use App\Services\Storefront\GatewayCurrencyPolicy;
use App\Traits\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A payment is stored in a currency, written one way, and what is stored is what was judged and what the gateway is told (axis-d:811).
 *
 * The three ways a customer starts a payment (a checkout, money into the wallet, what an edited order still owes) are driven over their own addresses, as
 * the website and as the app. A store that cannot say which currency it charges in starts none of them, writes nothing, and says so in words.
 */
class APaymentIsStoredInTheCurrencyItWasJudgedInTest extends PaymentCurrencyTestCase
{
    private const GATEWAY = 'fatoorah';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderEditTables();
        $this->aSingleCurrencyStore();
        $this->walletTopUpIsOpen();
    }

    /** @return array<string, array{string, string}> the way a payment is started, and who starts it */
    public static function starts(): array
    {
        $starts = [];
        foreach (['checkout', 'wallet top-up', 'due payment'] as $start) {
            $starts["$start, website"] = [$start, 'web'];
            $starts["$start, app"] = [$start, 'app'];
        }

        return $starts;
    }

    #[DataProvider('starts')]
    public function test_a_store_whose_currency_has_no_code_starts_no_payment_and_says_so(string $start, string $from): void
    {
        foreach (['', '   '] as $code) {
            $this->theStorePricesIn($code);

            $this->assertToldInWords($this->startsAPayment($start, $from), $from);
        }
        $this->assertSame(0, $this->paymentRequests(), 'a payment was written that names no currency');
        $this->assertSame(0, DB::table('order_details')->count(), 'and an order line with it');
    }

    #[DataProvider('starts')]
    public function test_a_code_typed_with_spaces_or_in_small_letters_is_stored_the_one_way(string $start, string $from): void
    {
        $this->theStorePricesIn(' sar ');

        $this->startsAPayment($start, $from);

        $this->assertSame('SAR', $this->theCharge()['currency']);
    }

    /** What every market of this platform does today, through each of its doors: the same gateway, the same figure, in riyals. */
    #[DataProvider('starts')]
    public function test_a_store_of_one_currency_charges_the_figure_it_showed_in_that_currency(string $start, string $from): void
    {
        $this->startsAPayment($start, $from);

        $this->assertSame('SAR', $this->theCharge()['currency']);
        $this->assertSame(['checkout' => 100.0, 'wallet top-up' => 50.0, 'due payment' => 40.0][$start], $this->theCharge()['amount']);
        $this->assertSame(self::GATEWAY, DB::table('payment_requests')->value('payment_method'));
    }

    public function test_what_is_judged_is_what_is_stored(): void
    {
        $judge = new class {
            public array $judged = [];

            public function assertAcceptable(string $gateway, string $currencyCode): void
            {
                $this->judged[] = [$gateway, $currencyCode];
            }
        };
        $this->app->instance(GatewayCurrencyPolicy::class, $judge);

        $this->startsWithTheCode(" sar\n");

        $this->assertSame([[self::GATEWAY, 'SAR']], $judge->judged);
        $this->assertSame('SAR', $this->theCharge()['currency']);
    }

    /** @return array<string, array{?string}> */
    public static function noCode(): array
    {
        return ['null' => [null], 'empty' => [''], 'spaces' => ["  \t"]];
    }

    /** Before anything else is asked about it: no gateway and no switch has an opinion on an amount of nothing in particular. */
    #[DataProvider('noCode')]
    public function test_no_payment_is_written_without_a_currency(?string $code): void
    {
        try {
            $this->startsWithTheCode($code);
            $this->fail('a payment was started that names no currency');
        } catch (PaymentNamesNoCurrencyException $refusal) {
            $this->assertSame(translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in'), $refusal->getMessage());
        }

        $this->assertSame(0, $this->paymentRequests());
    }

    private function startsWithTheCode(?string $code): void
    {
        $start = new class {
            use Payment;
        };
        $start::generate_link(
            new Payer('Noura', 'noura@example.test', '0500000000', ''),
            new PaymentInfo(
                success_hook: 'add_fund_to_wallet_success', failure_hook: 'add_fund_to_wallet_fail', currency_code: $code, payment_method: self::GATEWAY,
                payment_platform: 'web', payer_id: 1, receiver_id: '100', additional_data: [], payment_amount: 50, attribute: 'add_funds_to_wallet', attribute_id: 1,
            ),
            new Receiver('receiver_name', 'example.png'),
        );
    }

    private function theStorePricesIn(string $code): void
    {
        DB::table('currencies')->where('code', 'SAR')->orWhereRaw("trim(code) = ''")->update(['code' => $code]);
        $this->setSetting('currency_model', 'single_currency');
    }

    private function startsAPayment(string $start, string $from): TestResponse
    {
        $customer = $this->makeCustomer();
        $asked = ['payment_method' => self::GATEWAY, 'payment_platform' => $from, 'current_currency_code' => 'SAR'] + ($from === 'app' ? ['payment_request_from' => 'app'] : []);

        return match ($start) {
            'checkout' => $this->startsACheckout($customer, $from, $asked),
            'wallet top-up' => $this->posts('/customer/customer-add-fund-request', $customer, $from, $asked + ['amount' => 50]),
            'due payment' => $this->posts(
                $from === 'app' ? '/api/v1/edit-order/due-payment-by-digital-payment' : '/customer/customer-order-edit-pay-amount',
                $customer,
                $from,
                $asked + ['order_id' => $this->theOrderThatOwes($customer)],
            ),
        };
    }

    /** @param array<string, string> $asked */
    private function startsACheckout(User $customer, string $from, array $asked): TestResponse
    {
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->posts($from === 'app' ? '/api/v1/digital-payment' : '/customer/web-payment-request', $customer, $from, $asked + [
            'address_id' => $address->id, 'customer_id' => $customer->id, 'is_guest' => 0,
        ]);
    }

    /** One order serves both rounds of a test, because the ids of this schema's orders are not handed out by the database. */
    private function theOrderThatOwes(User $customer): int
    {
        $order = DB::table('orders')->first();
        if ($order === null) {
            return $this->anOrderWithADueAmount($customer->id)->id;
        }
        DB::table('orders')->update(['customer_id' => $customer->id]);

        return $order->id;
    }

    /** @param array<string, mixed> $asked */
    private function posts(string $address, User $customer, string $from, array $asked): TestResponse
    {
        return $from === 'app'
            ? $this->asCustomer($customer)->postJson($address, $asked)
            : $this->actingAs($customer, 'customer')->from('/checkout-payment')->post($address, $asked);
    }

    private function assertToldInWords(TestResponse $response, string $from): void
    {
        if ($from === 'app') {
            $response->assertStatus(403)->assertJsonPath('message', translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in'));

            return;
        }
        $response->assertRedirect('/checkout-payment');
        $this->assertContains(translate('this_store_cannot_tell_which_currency_to_charge_this_payment_in'), array_column(session('toastr::messages') ?? [], 'message'), 'the customer was sent back without being told why');
    }
}

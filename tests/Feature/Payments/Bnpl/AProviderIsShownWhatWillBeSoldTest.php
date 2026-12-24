<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\PaymentRequest;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Payments\Bnpl\BnplPurchaseLine;
use App\Services\Payments\Bnpl\BnplPurchaseReader;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;
use Tests\Support\BuildsTaxModuleWorld;

/**
 * What a provider that lends the money is told about the purchase: the lines, the person and the address of the order that will be built, read from
 * the platform's own records when the payment starts (D2-09).
 *
 * Two halves. What it is told has to be true, so every figure is compared with the order the same payment builds afterwards. And it has to go
 * nowhere else: a name, a telephone number, an e-mail and a street are handed to the adapter and are in no log line and in no row of the attempt.
 */
class AProviderIsShownWhatWillBeSoldTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;
    use BuildsTaxModuleWorld;

    private const A_GUEST = 7001;

    /** @var list<string> every line logged in a test, with everything it carried */
    private array $logged = [];

    /** @var list<string> */
    private array $refusals = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
        // Delivery is charged once per order, so a basket costs more than its lines.
        $this->setSetting('shipping_method', 'inhouse_shipping');

        Event::listen(MessageLogged::class, function (MessageLogged $message): void {
            $this->logged[] = $message->message . ' ' . json_encode($message->context, JSON_UNESCAPED_UNICODE);
            if ($message->message === 'bnpl.a_payment_was_not_started') {
                $this->refusals[] = $message->context['reason'];
            }
        });
    }

    private function anAddressInKuwait(int $customerId, bool $isGuest = false, array $overrides = []): ShippingAddress
    {
        return $this->makeLegacyAddress($customerId, isGuest: $isGuest, overrides: $overrides + [
            'contact_person_name' => 'Noura Alsabah', 'phone' => '+96555501234', 'email' => 'noura@example.test', 'address' => 'Block 4, Street 12',
            'city' => 'Hawalli', 'state' => 'Hawalli Governorate', 'zip' => '32001', 'country' => 'Kuwait',
        ]);
    }

    /** Another Kuwaiti product at 4.250, sold at a discount of 0.425 a piece. */
    private function putTwoThermometersInTheBasketOf(User $customer): void
    {
        DB::table('products')->insert(
            ['id' => 7, 'discount' => 0.425, 'name' => 'Thermometer KW', 'slug' => 'thermometer-kw', 'unit_price' => 4.25, 'code' => 'SKU-7']
                + (array) DB::table('products')->where('id', self::THE_KUWAITI_PRODUCT)->first(),
        );

        $this->asTheApp(customer: $customer, country: 'KW')->postJson('/api/v1/cart/add', ['id' => 7, 'quantity' => 2])
            ->assertOk()->assertJsonPath('status', 1);
    }

    private function aGuestsBasket(): void
    {
        DB::table('carts')->insert([
            'customer_id' => self::A_GUEST, 'is_guest' => true, 'cart_group_id' => 'guest-basket', 'product_id' => self::THE_KUWAITI_PRODUCT, 'quantity' => 1,
            'price' => 30, 'name' => 'Paracetamol KW', 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'product_type' => 'physical',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'guest-basket', 'shipping_method_id' => 1, 'shipping_cost' => 25]);
    }

    /** @return list<array{string, int, string, string, bool}> */
    private function theLinesShown(): array
    {
        return array_map(
            static fn (BnplPurchaseLine $line): array => [$line->name, $line->quantity, $line->unitAmount, $line->taxAmount, $line->taxIsIncluded],
            $this->provider->intent->purchase->lines,
        );
    }

    /** @return array{string, string, ?string} */
    private function thePersonShown(): array
    {
        $customer = $this->provider->intent->purchase->customer;

        return [$customer->name, $customer->phone, $customer->email];
    }

    // ---------------------------------------------------------------- what it is told

    public function test_it_is_shown_every_line_the_person_and_the_address(): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $this->putTwoThermometersInTheBasketOf($customer);
        $address = $this->anAddressInKuwait($customer->id);

        $payment = $this->thePaymentOf($this->startInTheApp($customer, overrides: ['address_id' => $address->id])->assertOk());
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame([
            ['Paracetamol KW', 1, '30.000', '0.000', true],
            ['Thermometer KW', 2, '3.825', '0.000', true],
        ], $this->theLinesShown());
        $this->assertSame('62.650', $this->provider->intent->amount, 'the lines and 25.000 for delivery');
        $this->assertSame(['Sara Alharbi', '0551234567', $customer->email], $this->thePersonShown(), 'the account, and not the person at the door');
        $this->assertSame(
            ['line' => 'Block 4, Street 12', 'city' => 'Hawalli', 'region' => 'Hawalli Governorate', 'postalCode' => '32001', 'country' => 'KW'],
            get_object_vars($this->provider->intent->purchase->deliveryAddress),
        );
    }

    /** The address is opened by whoever has it, with anything written after it. What it is for stands on the payment. */
    public function test_it_is_shown_the_payers_purchase_whoever_the_address_names(): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $payment = $this->aStartedPayment($customer);
        $somebodyElse = $this->makeCustomer(['f_name' => 'Huda', 'l_name' => 'Alanezi', 'phone' => '0550000000', 'email' => 'huda@example.test']);
        $this->fillTheCartFrom(customer: $somebodyElse, country: 'KW', productId: self::THE_KUWAITI_PRODUCT);

        $this->actingAs($somebodyElse, 'customer')->get('/payment/bnpl/pay?' . http_build_query([
            'payment_id' => $payment->id, 'customer_id' => $somebodyElse->id, 'is_guest' => 1, 'guest_id' => self::A_GUEST, 'address_id' => 1,
        ]))->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame(['Sara Alharbi', '0551234567', $customer->email], $this->thePersonShown());
        $this->assertSame([['Paracetamol KW', 1, '30.000', '0.000', true]], $this->theLinesShown());
    }

    /** @return array<string, array{bool, string, string, string}> tax inside the price or on top of it, what is asked for, and the tax of the line */
    public static function taxesOfAMarket(): array
    {
        return ['on top of the price' => [false, '59.500', '30.000', '4.500'], 'inside the price' => [true, '55.000', '30.000', '3.913']];
    }

    #[DataProvider('taxesOfAMarket')]
    public function test_a_line_carries_the_tax_of_its_market_and_says_whether_the_price_holds_it(
        bool $isIncluded,
        string $asked,
        string $unit,
        string $tax,
    ): void {
        $this->createTaxModuleTables();
        $this->seedTheTaxRates();
        $this->openTheTaxSetup(taxIds: [self::VAT], included: $isIncluded, country: 'KW');
        $this->approveTheTaxSetupOf('KW');
        config(['gcc.tax.shipping' => false]);
        $payment = $this->aStartedPayment();

        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame([['Paracetamol KW', 1, $unit, $tax, $isIncluded]], $this->theLinesShown());
        $this->assertSame($asked, $this->provider->intent->amount);
    }

    public function test_the_order_the_payment_builds_is_the_purchase_the_provider_agreed_to(): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $this->putTwoThermometersInTheBasketOf($customer);
        $address = $this->anAddressInKuwait($customer->id);
        $payment = $this->thePaymentOf($this->startInTheApp($customer, overrides: ['address_id' => $address->id])->assertOk());
        $this->openThePayPageOf($payment);
        $this->theProviderSays(AttemptStatus::Authorised);

        $this->comeBackFrom($this->theLastAttempt());

        $order = DB::table('orders')->sole();
        $sold = DB::table('order_details')->where('order_id', $order->id)->orderBy('product_id')->get()
            ->map(static fn (object $line): array => [
                json_decode($line->product_details)->name,
                (int) $line->qty,
                round($line->price - $line->discount / $line->qty, 3),
                round($line->tax, 3),
            ])->all();
        $this->assertSame($sold, array_map(static fn (array $line): array => [$line[0], $line[1], (float) $line[2], (float) $line[3]], $this->theLinesShown()));
        $this->assertSame((float) $this->provider->intent->amount, round($order->order_amount, 3));
        $this->assertSame('KWD', $order->currency_code);
        $this->assertSame($this->provider->intent->purchase->deliveryAddress->line, json_decode($order->shipping_address_data)->address);
    }

    public function test_a_guest_of_the_app_is_the_person_on_their_address(): void
    {
        $this->aGuestsBasket();
        $address = $this->anAddressInKuwait(self::A_GUEST, isGuest: true);
        $started = $this->withHeader('X-Storefront', 'KW')->postJson('/api/v1/digital-payment', [
            'payment_method' => 'tabby', 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'guest_id' => self::A_GUEST, 'customer_id' => self::A_GUEST, 'is_guest' => 1, 'address_id' => $address->id,
        ])->assertOk();

        $this->openThePayPageOf($this->thePaymentOf($started))->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame(['Noura Alsabah', '+96555501234', 'noura@example.test'], $this->thePersonShown());
        $this->assertSame([['Paracetamol KW', 1, '30.000', '0.000', true]], $this->theLinesShown());
        $this->assertSame('55.000', $this->provider->intent->amount);
    }

    /** The website writes no guest id on a payment, and the address of the order is what remembers whose basket it was. */
    public function test_a_guest_of_the_website_is_found_again_by_their_address(): void
    {
        $payment = $this->aWebsiteGuestsPayment();
        $this->assertNull(json_decode($payment->additional_data, true)['customer_id'], 'the payment does not say which guest it is');

        $this->flushSession();
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame(['Noura Alsabah', '+96555501234', 'noura@example.test'], $this->thePersonShown());
        $this->assertSame('55.000', $this->provider->intent->amount);
    }

    private function aWebsiteGuestsPayment(): PaymentRequest
    {
        $this->setSetting('guest_checkout', '1');
        $this->aGuestsBasket();
        $address = $this->anAddressInKuwait(self::A_GUEST, isGuest: true);
        $this->withoutTheMiddlewareThatReadsTheRestOfTheShop();

        return $this->thePaymentOf($this->withHeader('X-Storefront', 'KW')
            ->withSession(['guest_id' => self::A_GUEST, 'address_id' => $address->id, 'billing_address_id' => $address->id])
            ->from('/checkout-payment')
            ->post('/customer/web-payment-request', ['payment_method' => 'tabby', 'payment_platform' => 'web']));
    }

    public function test_where_nothing_is_delivered_no_address_is_told(): void
    {
        $this->setSetting('digital_product', '1');
        $customer = $this->aCustomerWithAKuwaitiBasket();
        DB::table('products')->where('id', self::THE_KUWAITI_PRODUCT)->update(['product_type' => 'digital']);
        DB::table('carts')->update(['product_type' => 'digital']);
        $address = $this->anAddressInKuwait($customer->id);
        $payment = $this->thePaymentOf($this->startInTheApp($customer, overrides: ['address_id' => $address->id])->assertOk());

        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertNull($this->provider->intent->purchase->deliveryAddress, 'a street nobody needs is a street nobody is given');
        $this->assertSame('30.000', $this->provider->intent->amount);
    }

    // ---------------------------------------------------------------- what may not be shown

    /** @return array<string, array{string}> */
    public static function waysABasketChanges(): array
    {
        return ['another quantity' => ['quantity'], 'emptied' => ['emptied']];
    }

    #[DataProvider('waysABasketChanges')]
    public function test_goods_that_do_not_cost_what_is_asked_for_are_shown_to_nobody(string $change): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $payment = $this->aStartedPayment($customer);
        $change === 'quantity' ? DB::table('carts')->update(['quantity' => 2]) : DB::table('carts')->delete();

        $this->assertStringContainsString('/payment-fail?', (string) $this->openThePayPageOf($payment)->headers->get('location'));

        $this->assertSame([BnplPurchaseReader::BASKET_CHANGED], $this->refusals);
        $this->assertNull($this->provider->intent);
    }

    public function test_a_basket_that_changed_back_at_the_checkout_is_a_payment_of_its_own(): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $this->aStartedPayment($customer);
        DB::table('carts')->update(['quantity' => 2]);

        $this->openThePayPageOf($this->aStartedPayment($customer))->assertRedirect(self::THE_PROVIDERS_PAGE);

        $this->assertSame('85.000', $this->provider->intent->amount);
        $this->assertSame([['Paracetamol KW', 2, '30.000', '0.000', true]], $this->theLinesShown());
    }

    /** @return array<string, array{array<string, string>}> */
    public static function peopleNobodyCouldDecideAbout(): array
    {
        return ['no name' => [['contact_person_name' => ' ']], 'no telephone' => [['phone' => '']]];
    }

    #[DataProvider('peopleNobodyCouldDecideAbout')]
    public function test_a_purchase_by_nobody_is_not_shown(array $address): void
    {
        $payment = $this->aWebsiteGuestsPayment();
        DB::table('shipping_addresses')->update($address);

        $this->assertStringContainsString('/payment-fail?', (string) $this->openThePayPageOf($payment)->headers->get('location'));

        $this->assertSame([BnplPurchaseReader::NOBODY_NAMED], $this->refusals);
        $this->assertNull($this->provider->intent);
    }

    // ---------------------------------------------------------------- and it goes nowhere else

    public function test_nothing_of_the_person_is_logged_or_kept_on_the_attempt_whether_the_provider_answers_or_not(): void
    {
        $payment = $this->aWebsiteGuestsPayment();
        $this->provider->willNotAnswer('start');
        $this->openThePayPageOf($payment);
        $this->provider->willAnswerTo('start', $this->thePageOfTheProvider());
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);
        $this->theProviderSays(AttemptStatus::Pending);
        $this->comeBackFrom($this->theLastAttempt());

        $kept = json_encode(
            [DB::table('bnpl_payment_attempts')->get(), DB::table('bnpl_attempt_operations')->get()],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        $said = implode("\n", $this->logged);
        $this->assertStringContainsString('bnpl.a_start_was_not_answered', $said, 'the silence is logged, or this would prove nothing');
        $this->assertStringContainsString((string) $this->theLastAttempt()->external_identifier, $kept);
        foreach (['Noura', 'Alsabah', '96555501234', 'noura@example.test', 'Block 4', 'Hawalli', '32001', ABnplProviderDouble::A_PERSONS_DETAIL] as $detail) {
            $this->assertStringNotContainsString($detail, $kept);
            $this->assertStringNotContainsString($detail, $said);
        }
    }

    /** Reading the basket borrows the scope an order is built in, and that scope uses a coupon up. */
    public function test_a_shopper_who_comes_back_unpaid_still_has_their_coupon_and_their_address(): void
    {
        $payment = $this->aWebsiteGuestsPayment();
        $before = [
            'guest_id' => self::A_GUEST, 'coupon_code' => 'EID10', 'coupon_discount' => 0,
            'address_id' => 1, 'billing_address_id' => 1, 'currency_code' => 'KWD',
        ];

        $this->withSession($before)->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);

        foreach ($before as $key => $value) {
            $this->assertSame($value, session($key), $key);
        }
        $this->assertSame(['payment_id' => $payment->id], request()->all(), 'and the request says what it said');
    }
}

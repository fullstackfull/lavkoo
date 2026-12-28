<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Models\PaymentRoutingRule;
use App\Models\User;
use App\Services\Payments\Bnpl\BnplOffer;
use App\Services\Payments\ThreeDecimalGateways;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\DrivesThePayLaterPaymentPage;

/**
 * A pay-later method is on the payment page of an order it may be used for, and is refused at the start of every other one (D2-09, first criterion).
 *
 * {@see TheMethodIsOfferedOnlyThroughTheStorefrontsOwnAccountTest} and {@see ARecordedAmountRangeDecidesWhatIsOfferedTest} hold the rule. This
 * holds that the rule is what the customer meets, on both ways in: the website lists the methods and then starts one, and the app starts one without
 * having asked about this order, so each case asks the page and both starts. A refused start writes no payment, which is what makes it safe to refuse.
 */
class AnOrderIsOfferedPayLaterOnlyWhereItCanBePaidLaterTest extends ApiAddressTestCase
{
    use DrivesThePayLaterPaymentPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterPaymentPage();
    }

    /** @param list<string> $expected the methods of the page; `tabby` in it means that both starts take it, and its absence that both refuse */
    private function assertOffered(array $expected, User $customer, string $country = 'KW'): void
    {
        $this->assertSame($expected, array_column($this->theMethodsOnThePageOf($customer, $country), 'key_name'));

        $onTheWebsite = $this->startOnTheWebsite($customer, $country);
        $inTheApp = $this->startInTheApp($customer, $country);

        if (in_array('tabby', $expected, true)) {
            $this->assertStringContainsString('/payment/bnpl/pay?payment_id=', (string) $onTheWebsite->headers->get('location'));
            $this->assertStringContainsString('/payment/bnpl/pay?payment_id=', (string) $inTheApp->assertOk()->json('redirect_link'));

            return;
        }

        $sentTo = (string) $onTheWebsite->assertRedirect()->headers->get('location');
        $this->assertStringEndsWith('/checkout-payment', $sentTo, 'back to where another way is chosen');
        $inTheApp->assertStatus(403)->assertJsonPath('errors.0.code', 'payment-method');
        $this->assertSame(0, DB::table('payment_requests')->count(), 'a refused start leaves no payment behind');
        $this->assertSame([], $this->provider->calls);
    }

    // ---------------------------------------------------------------- what is offered

    public function test_an_order_that_may_be_paid_later_is_offered_it_beside_the_shops_own_gateways(): void
    {
        $this->assertOffered([self::GATEWAY, 'tabby'], $this->aCustomerWithAKuwaitiBasket());

        $this->assertSame([], $this->provider->calls, 'offering it and pressing it ask the provider nothing: that is what the payment\'s own address does');
    }

    /** @return array<string, array{string}> */
    public static function whatMayBeMissing(): array
    {
        return array_map(static fn (string $piece): array => [$piece], [
            'the provider confirmed nothing for this market' => 'market',
            'it confirmed the market for another way of paying' => 'method',
            'it confirmed the market in another currency' => 'currency',
            'nobody recorded what it lends' => 'range',
            'the order is under the smallest it lends' => 'minimum',
            'the order is over the largest it lends' => 'maximum',
            'the storefront has no account of its own' => 'account',
            'nothing speaks to the provider' => 'adapter',
            'nobody verified what speaks to it for a third decimal' => 'decimals',
            'a routing rule takes it off this order' => 'rule',
        ]);
    }

    private function takeAway(string $piece): void
    {
        $cell = 'gcc.payments.capabilities.gateways.tabby.KW';
        $range = 'gcc.payments.bnpl.amount_ranges.tabby.KW.KWD';
        match ($piece) {
            'market' => config([$cell => ['confirmed' => false] + config($cell)]),
            'method' => config([$cell => ['methods' => ['card']] + config($cell)]),
            'currency' => config([$cell => ['currencies' => ['SAR']] + config($cell)]),
            'range' => config([$range => null]),
            // One thousandth of a dinar outside each limit.
            'minimum' => $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '55.001', maximum: '500.000'),
            'maximum' => $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '10.000', maximum: '54.999'),
            'account' => $this->dropTheAccountsWithTheProvider(),
            'adapter' => $this->nothingSpeaksToTheProvider(),
            'decimals' => config([ThreeDecimalGateways::SETTING => [self::GATEWAY]]),
            'rule' => PaymentRoutingRule::create([
                'name' => 'not for small orders', 'gateway_code' => 'tabby', 'action' => PaymentRoutingRule::ACTION_HIDE, 'max_amount' => 60, 'currency_code' => 'KWD',
                'status' => PaymentRoutingRule::STATUS_ACTIVE, 'priority' => 10,
            ]),
        };
    }

    #[DataProvider('whatMayBeMissing')]
    public function test_an_order_with_one_piece_missing_is_neither_offered_it_nor_started_with_it(string $piece): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $this->takeAway($piece);

        $this->assertOffered([self::GATEWAY], $customer);
    }

    public function test_the_neighbouring_market_is_not_offered_what_this_one_has(): void
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);

        $this->assertOffered([self::GATEWAY], $customer, 'SA');
    }

    /** The limits hold to the last thousandth of the currency, on the page and at the start alike. */
    public function test_an_order_of_exactly_the_limit_is_offered_it(): void
    {
        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '55.000', maximum: '55.000');

        $this->assertOffered([self::GATEWAY, 'tabby'], $this->aCustomerWithAKuwaitiBasket());
    }

    // ---------------------------------------------------------------- in the order's own currency

    /** The platform's own market, priced in dollars and shown in the money the shopper chose; the provider confirmed riyals between 400 and 500. */
    private function aSaudiShopThatConvertsItsPrices(): User
    {
        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => 3.75]);
        DB::table('currencies')->updateOrInsert(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1]);
        cache()->forget('active_currency_list');
        $this->setSetting('currency_model', '"multi_currency"');
        $this->theProviderConfirmed(country: 'SA', currency: 'SAR', minimum: '400', maximum: '500');
        $this->anAccountWithTheProvider('SA');
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);

        return $customer;
    }

    public function test_the_amount_is_judged_in_the_currency_the_order_is_charged_in(): void
    {
        $customer = $this->aSaudiShopThatConvertsItsPrices();

        $page = $this->theMethodsOnThePageOf($customer, 'SA', ['currency_code' => 'SAR']);
        $started = $this->startInTheApp($customer, 'SA', ['current_currency_code' => 'SAR'])->assertOk();

        $this->assertContains('tabby', array_column($page, 'key_name'));
        $payment = $this->thePaymentOf($started);
        $this->assertSame(['SAR', 468.75], [$payment->currency_code, (float) $payment->payment_amount], 'a basket of 125 dollars');
    }

    /**
     * A gateway that does not take a shopper's currency charges them in one it does take, and for a card that is a conversion. Here it would be a
     * promise of one currency for an order written in another, so the order is not offered it.
     */
    public function test_an_order_in_a_currency_the_provider_did_not_confirm_is_not_paid_later_in_another(): void
    {
        $customer = $this->aSaudiShopThatConvertsItsPrices();

        $page = $this->theMethodsOnThePageOf($customer, 'SA', ['currency_code' => 'USD']);
        $started = $this->startInTheApp($customer, 'SA', ['current_currency_code' => 'USD']);

        $this->assertNotContains('tabby', array_column($page, 'key_name'));
        $started->assertStatus(403)->assertJsonPath('errors.0.code', 'payment-method');
        $this->assertSame(0, DB::table('payment_requests')->count());
    }

    // ---------------------------------------------------------------- how it is drawn

    /**
     * The page draws rows of the platform's gateway settings, and this method has none: the row it is handed says its name and carries nothing else.
     * The theme's own loop draws it, cut out of its page because the rest of that page needs the rest of the shop.
     */
    public function test_the_page_can_draw_a_method_that_has_no_settings_row(): void
    {
        $this->serveAsHttpRequest(self::PAYMENT_PAGE, ['X-Storefront' => 'KW']);
        $rows = app(BnplOffer::class)->rowsFor(amount: 30.0);
        $this->assertSame([['key_name' => 'tabby', 'mode' => 'test', 'is_active' => 1]], $rows->map->only(['key_name', 'mode', 'is_active'])->all());
        $this->assertFalse($rows->first()->exists, 'and nobody saved it');

        $loop = '@foreach ($payment_gateways_list as $payment_gateway)';
        $page = (string) file_get_contents(base_path('resources/themes/default/web-views/checkout/payment.blade.php'));
        $drawn = Blade::render($loop . Str::betweenFirst($page, $loop, '@endforeach') . '@endforeach', ['payment_gateways_list' => $rows, 'pays' => 'Pay', 'comesBack' => 'You come back here']);

        $this->assertStringContainsString('<input type="hidden" name="payment_method"', $drawn);
        $this->assertMatchesRegularExpression('/type="radio" id="tabby"/', $drawn);
        $this->assertMatchesRegularExpression('/<b>Tabby<\/b>/', $drawn);
    }
}

<?php

namespace Tests\Feature\Payments;

use App\Contracts\Repositories\CustomerMarketWalletAccountRepositoryInterface;
use App\Models\Admin;
use App\Models\User;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\MyFatoorah\Money;
use App\Services\MyFatoorah\RefundMoney;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsStorefrontRefundWorld;
use Tests\Support\DrivesTheAdminRefund;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;
use Tests\Support\Wallet\ProvesMarketAccounts;

/**
 * d:812, "Amounts and fixed decimals follow the storefront's currency through the whole payment", measured as the one sentence it is.
 *
 * ONE AMOUNT IS TYPED, AS THE PRICE OF A PRODUCT, AND FOLLOWED: the line the customer's app reads, the total the website prints, the payment as it starts, the
 * figure on the wire to the gateway, the payment once the gateway's return is believed, the order, its line, the refund the customer asks for, and the money
 * given back -- into the customer's wallet, and in Kuwait through the gateway that took it. Every figure but the price is the platform's own, read where the
 * platform put it, and at every one of those places it has to be that amount, to its last digit, in the currency of that storefront.
 *
 * 100.25 for the riyals and the dirham, which count in hundredths; 10.234 for the two dinars and the Omani rial, which count in thousandths, and which no
 * currency of two decimals can hold. Every currency has its real rate to the dollar here, so a place that converted would say another number.
 *
 * WHAT IS REAL: the routes of the app, the pages and the return addresses of the gateways, the settlement and the order it writes, the refund request, the
 * administrator's refund desk, and MyFatoorah's refund screen with the box an operator sends. What is faked is the gateway's HTTP, by
 * {@see PaysAtAnHonestGateway}: it takes what the request on the wire names and says that back.
 *
 * THE SWITCHES that carry the third decimal, all of which ship off: `gcc.storefronts.enabled`, `gcc.storefronts.currency.enabled` and the market's own
 * `active`; `gcc.storefronts.currency.verified_three_decimal_gateways` with `gcc.payments.amount_in_the_currencys_minor_unit` (PayTabs, Paymob) or
 * `gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit`; `gcc.wallet.how_a_stored_figure_reaches_the_wallet`;
 * `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit`; and, for the refund to reach the wallet of its own market,
 * `gcc.storefronts.market_accounts.*`. `gcc.storefronts.currency.how_many_decimals_a_conversion_keeps` is left as it ships: no figure here is converted.
 * With all of them as shipped Saudi Arabia is followed once more, and its figures are the ones it had.
 *
 * NOT HERE, by the record in docs/gcc/DECISIONS.md: a Saudi Arabia whose platform keeps its amounts in dollars and converts them to be shown. What such a
 * platform stores is its base currency; the riyal is followed here on the platform whose own money it is.
 */
class OneAmountFollowsItsCurrencyThroughTheWholePaymentTest extends ApiAddressTestCase
{
    use BuildsMarketAccountSchema;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontMoneyWorld;
    use BuildsStorefrontRefundWorld;
    use DrivesTheAdminRefund;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;
    use ProvesMarketAccounts;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    /** Of each market: its currency, its product, the amount followed, the gateway it is paid through, and the figure that gateway has to be asked for. */
    private const MARKETS = [
        'SA' => ['currency' => 'SAR', 'product' => 1, 'amount' => 100.25, 'gateway' => self::PAYMOB, 'wire' => '10025'],
        'AE' => ['currency' => 'AED', 'product' => 2, 'amount' => 100.25, 'gateway' => self::PAYMOB, 'wire' => '10025'],
        'KW' => ['currency' => 'KWD', 'product' => 3, 'amount' => 10.234, 'gateway' => self::MYFATOORAH, 'wire' => '10.234'],
        'QA' => ['currency' => 'QAR', 'product' => 4, 'amount' => 100.25, 'gateway' => self::PAYTABS, 'wire' => '100.25'],
        'BH' => ['currency' => 'BHD', 'product' => 5, 'amount' => 10.234, 'gateway' => self::PAYTABS, 'wire' => '10.234'],
        'OM' => ['currency' => 'OMR', 'product' => 6, 'amount' => 10.234, 'gateway' => self::PAYTABS, 'wire' => '10.234'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->buildTheRefundTables();
        $this->buildTheAdminRefundDesk();
        $this->runMarketAccountMigration();
        $this->installTheConfirmationRegister();
        (require database_path('migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php'))->up();
        (require database_path('migrations/2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers.php'))->up();

        // What an installed shop has: riyals shown with their halalas, one shipping type for what the shop sells itself, and a wallet that takes refunds.
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->theWalletTakesRefunds();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> the riyal of the platform itself, and the five storefronts of their own money on a platform of either model */
    public static function everyMarket(): array
    {
        $markets = ['Saudi Arabia' => ['SA', 'single_currency']];

        foreach (self::storefrontsWithTheirOwnCurrency() as $name => [$country]) {
            $markets[$name . ', on a platform of one currency'] = [$country, 'single_currency'];
            $markets[$name . ', on a platform that converts'] = [$country, 'multi_currency'];
        }

        return $markets;
    }

    #[DataProvider('everyMarket')]
    public function test_one_amount_stays_itself_from_the_price_of_a_product_to_the_refund(string $country, string $model): void
    {
        $this->countEveryCoin();
        $this->openTheGateways(currencyOfMyFatoorah: self::MARKETS[$country]['currency']);
        $this->thePlatformRunsOn($model);

        $this->assertSame($this->theOneFigureEverywhere($country), $this->whatEachPlaceSays($country));
    }

    /** Nothing this class turns on is on, and nothing of the storefronts is either: a Saudi sale of the platform as it ships. */
    public function test_with_every_switch_as_shipped_a_saudi_payment_carries_the_figures_it_always_had(): void
    {
        $this->thePlatformRunsOn('single_currency');
        $this->everySwitchIsAsItShips();
        $this->openTheGateways();

        $this->assertSame($this->theOneFigureEverywhere('SA'), $this->whatEachPlaceSays('SA'));
    }

    /** @return array<string, array{string}> */
    public static function theMarketsOfThreeDecimals(): array
    {
        return ['Kuwait' => ['KW'], 'Bahrain' => ['BH'], 'Oman' => ['OM']];
    }

    /**
     * `verified_three_decimal_gateways` ships empty and is filled by an operator once the provider has confirmed in writing that it takes the currency in its
     * own smallest coin (OWNER_DECISION_REGISTER.md item 19). Until then, and for as long as our own arithmetic would count that gateway's money in
     * hundredths, the payment is refused where it starts: no gateway is asked, no payment is kept, and the customer still has their cart.
     */
    #[DataProvider('theMarketsOfThreeDecimals')]
    public function test_a_market_of_three_decimals_is_refused_before_anything_is_charged_until_its_gateway_is_verified(string $country): void
    {
        ['currency' => $currency, 'gateway' => $gateway, 'wire' => $wire] = self::MARKETS[$country];
        $this->openTheGateways(currencyOfMyFatoorah: $currency);
        $customer = $this->aCustomerWithTheProductInTheCart($country);

        $this->assertSame([], config(ThreeDecimalGateways::SETTING), 'no gateway is named as it ships');
        $this->assertThePaymentIsRefused($customer, $country, $gateway, 'as it ships');

        config([ThreeDecimalGateways::SETTING => [$gateway]]);
        $this->assertThePaymentIsRefused($customer, $country, $gateway, 'named, while its amounts are still counted in hundredths');

        config([($gateway === self::MYFATOORAH ? Money::SWITCH : CurrencyMinorUnit::SWITCH) => true]);
        $this->theCustomerPaysAt($gateway, $this->theAppStartsAPayment($customer, $country, $gateway));

        $asked = $this->whatTheGatewayWasAskedToTake($gateway);
        $this->assertSame("{$wire} {$currency}", json_encode($asked['amount']) . ' ' . $asked['currency']);
        $this->assertSame("{$wire} {$currency}", $this->thePayment(paid: true));
    }

    /**
     * Stripe's own code still counts every currency in hundredths, so a dinar handed to it would be charged at a tenth. It is refused with every other gateway
     * verified and the coins counted exactly; what keeps its name out of the list of the verified is
     * {@see \Tests\Unit\Architecture\NoVerifiedThreeDecimalGatewayStillCountsInHundredthsTest}.
     */
    public function test_stripe_is_refused_every_currency_of_three_decimals(): void
    {
        $this->countEveryCoin();
        $rule = app(ThreeDecimalGateways::class);

        $this->assertSame(
            ['SAR' => true, 'KWD' => false, 'BHD' => false, 'OMR' => false],
            collect(['SAR', 'KWD', 'BHD', 'OMR'])->mapWithKeys(fn (string $code): array => [$code => $rule->mayBeHandedAnAmountIn('stripe', $code)])->all(),
        );
    }

    /** @return array<string, array{string}> a market of each of the three gateways */
    public static function aMarketOfEachGateway(): array
    {
        return ['Paymob, in halalas' => ['SA'], 'MyFatoorah, in fils' => ['KW'], 'PayTabs, in fils' => ['BH']];
    }

    /** The return is read to the last coin too: a gateway that took one coin less than the price has not taken the price, and nothing is sold for it. */
    #[DataProvider('aMarketOfEachGateway')]
    public function test_a_return_that_is_one_coin_short_pays_for_nothing(string $country): void
    {
        ['currency' => $currency, 'gateway' => $gateway] = self::MARKETS[$country];
        $this->countEveryCoin();
        $this->openTheGateways(currencyOfMyFatoorah: $currency);
        $customer = $this->aCustomerWithTheProductInTheCart($country);

        $this->theGatewayTakesLessBy($gateway === self::PAYMOB ? '1' : '0.001');
        $this->theBrowserGoesToTheGatewayAndBack($gateway, $this->theAppStartsAPayment($customer, $country, $gateway));

        $this->assertSame(self::MARKETS[$country]['amount'] . ' ' . $currency, $this->thePayment(paid: false));
        $this->assertSame(0, DB::table('orders')->count(), 'nothing is sold for it');
    }

    /** Refunds of one payment that differ by one fils are different refunds, and together they may give back every fils that was paid and not one more. */
    public function test_a_dinar_payment_is_given_back_from_the_refund_screen_to_its_last_fils(): void
    {
        $this->countEveryCoin();
        $this->openTheGateways(currencyOfMyFatoorah: 'KWD');
        $this->aCustomerPays('KW');

        $this->assertSame(['10.234', '0.001', '0.001'], $this->whatTheRefundBoxTakes(), 'a browser sends every fils from it');

        foreach (['5.001', '5.002', '0.23', '0.001', '0.002'] as $amount) {
            $this->sendARefundOf($amount);
        }

        $this->assertSame([5.001, 5.002, 0.23, 0.001], $this->everyAmountTheGatewayWasAskedToGiveBack(), 'for the fifth there is nothing left');
        $this->assertSame('10.234 KWD', $this->amount(DB::table('myfatoorah_refunds')->sum('amount'), 'KWD'));
    }

    /** What a Saudi shop sees of the same screen and what leaves it, as it ships: a box that steps by a halala from a halala, and the refund it always sent. */
    public function test_with_every_switch_as_shipped_a_riyal_is_given_back_from_the_refund_screen_as_it_always_was(): void
    {
        $this->everySwitchIsAsItShips();
        $this->openTheGateways();
        $this->aCustomerPays('SA', through: self::MYFATOORAH);

        $this->assertSame(['100.25', '0.01', '0.01'], $this->whatTheRefundBoxTakes());

        foreach (['100.234', '100.23', '0.001', '0.02'] as $amount) {
            $this->sendARefundOf($amount);
        }

        $this->assertSame([100.23, 0.02], $this->everyAmountTheGatewayWasAskedToGiveBack(), 'two amounts of one halala are one refund, and less than a halala is none');

        $attempt = DB::table('myfatoorah_payment_attempts')->sole();
        $this->assertSame(
            'rf-' . substr(hash('sha256', "{$attempt->external_identifier}|admin:{$attempt->id}:100.23:" . md5('')), 0, 40),
            DB::table('myfatoorah_refunds')->orderBy('id')->value('external_identifier'),
            'and a refund is known by the key it was always known by, so one pressed again after an update is still the same refund',
        );
    }

    /** The decimals of a printed amount are its currency's, whether they are zeros or not: ten and a half dinars are 10.500 and never 10.5 or 10.50. */
    public function test_the_total_is_printed_with_the_decimals_of_its_currency(): void
    {
        $this->thePlatformRunsOn('single_currency');

        $printed = array_map(
            fn (string $country): string => $this->theTotalTheWebsitePrints($this->aCustomerWithTheProductInTheCart($country, price: 10.5), $country),
            array_combine(array_keys(self::MARKETS), array_keys(self::MARKETS)),
        );

        $this->assertSame(
            ['SA' => '10.50 SAR', 'AE' => '10.50 AED', 'KW' => '10.500 KWD', 'QA' => '10.50 QAR', 'BH' => '10.500 BHD', 'OM' => '10.500 OMR'],
            $printed,
        );
    }

    // ---- the amount, where each place says it ------------------------------------------------------------------------------------------

    /** @return array<string, string> the places in the order the money reaches them, and what every one of them has to say */
    private function theOneFigureEverywhere(string $country): array
    {
        ['currency' => $currency, 'amount' => $amount, 'wire' => $wire] = self::MARKETS[$country];

        $places = [
            'the price of the product', 'the line in the app', 'the total the website prints', 'the payment as it starts', 'the wire',
            'the payment once it is paid', 'the order', 'its line', 'its transaction', 'the refund asked for', 'the refund paid',
            ...($country === 'KW'
                ? ['the box of the refund screen', 'the wire of the refund', 'the refund kept beside the payment']
                : ['the credit in the wallet', 'the wallet it leaves']),
        ];

        return array_replace(array_fill_keys($places, "{$amount} {$currency}"), ['the wire' => "{$wire} {$currency}"]);
    }

    /** @return array<string, string> */
    private function whatEachPlaceSays(string $country): array
    {
        $gateway = self::MARKETS[$country]['gateway'];
        $customer = $this->aCustomerWithTheProductInTheCart($country);
        $soldIn = $this->currencySoldInBy($country);

        $line = $this->asTheApp($customer, $country)->getJson('/api/v1/cart')->assertOk()->json('0');
        $said = [
            'the price of the product' => $this->amount($line['product']['unit_price'], $soldIn),
            'the line in the app' => $this->amount($line['price'], $soldIn),
            'the total the website prints' => $this->theTotalTheWebsitePrints($customer, $country),
        ];

        $start = $this->theAppStartsAPayment($customer, $country, $gateway);
        $said['the payment as it starts'] = $this->thePayment(paid: false);

        $this->theCustomerPaysAt($gateway, $start);
        $asked = $this->whatTheGatewayWasAskedToTake($gateway);
        $said['the wire'] = json_encode($asked['amount']) . ' ' . $asked['currency'];
        $said['the payment once it is paid'] = $this->thePayment(paid: true);

        $order = DB::table('orders')->sole();
        $orderLine = DB::table('order_details')->sole();
        $said['the order'] = $this->amount($order->order_amount, $order->currency_code);
        $said['its line'] = $this->amount($orderLine->price, $orderLine->currency_code);
        $transaction = DB::table('order_transactions')->sole();
        $said['its transaction'] = $this->amount($transaction->order_amount, $transaction->currency_code);

        $this->askForRefund($customer, $country, (int) $orderLine->id);
        $refund = DB::table('refund_requests')->sole();
        $said['the refund asked for'] = $this->amount($refund->amount, $refund->currency_code);

        return $said + ($country === 'KW'
            ? $this->theGatewayGivesItBack((int) $refund->id)
            : $this->theWalletGivesItBack($customer, $country, (int) $refund->id));
    }

    /**
     * The refund desk pays the refund into the customer's wallet: the Saudi one, or the market's own account, which is opened before the market is written to.
     *
     * @return array<string, string>
     */
    private function theWalletGivesItBack(User $customer, string $country, int $refundId): array
    {
        if ($country !== 'SA') {
            app(CustomerMarketWalletAccountRepositoryInterface::class)->open($customer->id, $country, self::MARKETS[$country]['currency'], null);
            config([
                'gcc.storefronts.market_accounts.enabled' => true,
                'gcc.storefronts.market_accounts.answers_for' => [$country],
                'gcc.storefronts.market_accounts.writes_for' => [$country],
            ]);
            $this->theAccountsAreProvenFor($country);
        }

        $this->refundItThroughTheAdminScreen($refundId)->assertOk();

        $paid = DB::table('refund_transactions')->sole();
        $movement = DB::table('wallet_transactions')->sole();
        $account = DB::table('customer_market_wallet_accounts')->first();

        return [
            'the refund paid' => $this->amount($paid->amount, $paid->currency_code),
            'the credit in the wallet' => $this->amount($movement->credit, $movement->currency_code),
            'the wallet it leaves' => $country === 'SA'
                ? $this->amount($customer->refresh()->wallet_balance, null)
                : $this->amount($account->balance, $account->currency_code),
        ];
    }

    private function currencySoldInBy(?string $country): ?string
    {
        return $country === null ? null : app(StorefrontCurrency::class)->currencyOfSales($country)?->code;
    }

    /**
     * The refund desk decides the refund, and the money goes back the way it came: from the screen of the gateway, with the figure its box is filled with.
     *
     * @return array<string, string>
     */
    private function theGatewayGivesItBack(int $refundId): array
    {
        $this->refundItThroughTheAdminScreen($refundId, paymentMethod: 'digitally_paid')->assertOk();
        $paid = DB::table('refund_transactions')->sole();

        [$inTheBox] = $this->whatTheRefundBoxTakes();
        $this->sendARefundOf($inTheBox);
        $kept = DB::table('myfatoorah_refunds')->sole();
        $this->assertSame($refundId, (int) $kept->refund_request_id, 'the money that left is filed under the refund it is for');

        return [
            'the refund paid' => $this->amount($paid->amount, $paid->currency_code),
            'the box of the refund screen' => $this->amount($inTheBox, $kept->currency),
            'the wire of the refund' => json_encode($this->everyAmountTheGatewayWasAskedToGiveBack()[0]) . ' ' . $kept->currency,
            'the refund kept beside the payment' => $this->amount($kept->amount, $kept->currency),
        ];
    }

    /** Every digit an amount has and none it has not, with the currency its row names; a row that names none is in the platform's own money. */
    private function amount(float|int|string $amount, ?string $currencyCode): string
    {
        return rtrim(rtrim(number_format((float) $amount, 10, '.', ''), '0'), '.') . ' ' . ($currencyCode ?? $this->currencyOfThePlatform());
    }

    /** Read off the settings and not asked of the helper of the shop, which answers for the storefront a request has just been served in. */
    private function currencyOfThePlatform(): string
    {
        return (string) DB::table('currencies')->where('id', getWebConfig(name: 'system_default_currency'))->value('code');
    }

    private function thePayment(bool $paid): string
    {
        $payment = DB::table('payment_requests')->sole();
        $this->assertSame($paid, (bool) $payment->is_paid);

        return $this->amount($payment->payment_amount, $payment->currency_code);
    }

    /** The last figure of the website's order summary, as it is printed: its decimals are the ones the page writes, whether they are zeros or not. */
    private function theTotalTheWebsitePrints(User $customer, string $country): string
    {
        $this->theInstalledTheme();
        auth('customer')->login($customer);
        $summary = $this->inStorefront($country, static fn (): string => view('web-views.partials._order-summary')->render());
        auth('customer')->logout();

        $figures = $this->find('//*[@class="cart_value"]', in: $summary);
        $this->assertSame(1, preg_match('/^([\d.,]+)\s*(\D+)$/u', trim(end($figures)->textContent), $printed), 'the summary ends in an amount');

        return $printed[1] . ' ' . DB::table('currencies')->where('symbol', $printed[2])->value('code');
    }

    // ---- the refund screen of the gateway ---------------------------------------------------------------------------------------------

    /** @return array{string, string, string} what the number box of the one payment there is opens with, the least it takes, and the step it counts in */
    private function whatTheRefundBoxTakes(): array
    {
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $screen = $this->actingAs(Admin::findOrFail(1), 'admin')->get(route('admin.third-party.payment-method.myfatoorah.index'))->assertOk()->getContent();
        [$box] = $this->find('//form[contains(@action, "/refund")]//input[@name="amount"]', in: $screen);

        return [$box->getAttribute('value'), $box->getAttribute('min'), $box->getAttribute('step')];
    }

    private function sendARefundOf(string $amount): void
    {
        $attempt = DB::table('myfatoorah_payment_attempts')->sole();

        $this->actingAs(Admin::findOrFail(1), 'admin')
            ->post(route('admin.third-party.payment-method.myfatoorah.attempts.refund', $attempt->id), ['amount' => $amount])
            ->assertRedirect();
    }

    /** @return list<DOMElement> */
    private function find(string $path, string $in): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . $in, LIBXML_NOERROR);

        return iterator_to_array((new DOMXPath($document))->query($path), preserve_keys: false);
    }

    // ---- the shop, its customer and its switches ---------------------------------------------------------------------------------------

    private function aCustomerWithTheProductInTheCart(string $country, ?float $price = null): User
    {
        ['product' => $product, 'amount' => $amount] = self::MARKETS[$country];
        DB::table('products')->where('id', $product)->update(['unit_price' => $price ?? $amount]);

        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $country, productId: $product, shippingCost: 0);

        return $customer;
    }

    private function aCustomerPays(string $country, ?string $through = null): void
    {
        $gateway = $through ?? self::MARKETS[$country]['gateway'];
        $customer = $this->aCustomerWithTheProductInTheCart($country);

        $this->theCustomerPaysAt($gateway, $this->theAppStartsAPayment($customer, $country, $gateway));
    }

    private function assertThePaymentIsRefused(User $customer, string $country, string $gateway, string $when): void
    {
        $this->theAppStartsAPayment($customer, $country, $gateway)->assertStatus(422)->assertJsonPath('code', 'storefront_payment_not_supported');

        $this->assertNoGatewayWasAsked($when);
        $this->assertSame([0, 0, 1], [DB::table('payment_requests')->count(), DB::table('orders')->count(), DB::table('carts')->count()], $when);
    }

    /** The switches of the docblock that carry a third decimal, beside the storefronts and their currency, which the checkout world has on. */
    private function countEveryCoin(): void
    {
        config([
            ThreeDecimalGateways::SETTING => [self::PAYTABS, self::MYFATOORAH],
            CurrencyMinorUnit::SWITCH => true,
            Money::SWITCH => true,
            HowAStoredFigureReachesTheWallet::SETTING => HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED,
            RefundMoney::EXACT_MINOR_UNIT_SWITCH => true,
        ]);
    }

    private function everySwitchIsAsItShips(): void
    {
        config(['gcc' => require config_path('gcc.php'), 'myfatoorah' => require config_path('myfatoorah.php')]);
        StorefrontCatalog::flush();
    }

    /** The real rates are there under both models, so that a place that converted where it should not would say another number under either. */
    private function thePlatformRunsOn(string $model): void
    {
        $this->runThePlatformAs('multi_currency');
        $this->runThePlatformAs($model);
    }
}

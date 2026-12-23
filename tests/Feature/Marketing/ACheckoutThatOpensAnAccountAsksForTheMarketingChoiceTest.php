<?php

namespace Tests\Feature\Marketing;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\CustomerMarketingConsent;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsMarketingConsentSchema;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\ReadsTheMarketingBoxes;
use Tests\Support\WritesTemporaryFiles;

/**
 * "Create an account with the above info" at a checkout is a registration, so it asks what every other one asks and keeps the answer (A2-13).
 *
 * The question is answered at the address step and the account is opened later: with the order when the guest pays on delivery or offline, and
 * by the settlement when they pay through a gateway, where nobody is at a form and no visitor's language is in force. So what is filed is the
 * answer, and the words it was given to, as they stood when the box was in front of the guest. An order without an account asks nothing, and an
 * account that was there before the payment is given no answer its holder did not give.
 */
final class ACheckoutThatOpensAnAccountAsksForTheMarketingChoiceTest extends ApiAddressTestCase
{
    use AddsTheCustomerColumns;
    use BuildsMarketingConsentSchema;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use KeepsOrderDebugLogClean;
    use ReadsTheMarketingBoxes;
    use WritesTemporaryFiles;

    private const GUEST = 4100;

    private const OFFLINE_METHOD = 1;

    private const PHONE = '+966559876543';

    private const EMAIL = 'huda@example.test';

    private const WHERE_THE_BOXES_STAND = '//div[contains(@class, "is_check_create_account_password_group")]';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class,
            RecordAnalytics::class,
        ]);
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['guest_checkout_status' => 1]);

        $this->buildSixStorefrontCheckoutWorld();
        $this->rememberOrderDebugLog();
        $this->addTheCustomerColumns();
        $this->runConsentMigration();
        $theShop = [
            'currency_model' => 'single_currency', 'system_default_currency' => (string) DB::table('currencies')->where('code', 'SAR')->value('id'),
            'company_name' => 'Lavkoo', 'company_web_logo' => '{"image_name":"logo.png","storage":"public"}', 'billing_input_by_customer' => '1',
            'guest_checkout' => '1',
        ];
        foreach ($theShop as $type => $value) {
            $this->setSetting($type, $value);
        }
        DB::table('offline_payment_methods')->insert([
            'id' => self::OFFLINE_METHOD, 'method_name' => 'Bank transfer', 'status' => 1,
            'method_informations' => json_encode([['customer_input' => 'transaction_number', 'customer_placeholder' => 'Number', 'is_required' => 1]]),
        ]);
        config(['gcc.storefronts.enabled' => false]);
        StorefrontCatalog::flush();
        $this->theShopAsksAboutItsChannels();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    /** @return array<string, array{string}> how the guest of the website pays, once the address step is behind them */
    public static function paymentsOfTheWebsite(): array
    {
        return [
            'on delivery' => ['payOnDeliveryOnTheWebsite'],
            'offline' => ['payOfflineOnTheWebsite'],
            'through a gateway' => ['payThroughAGatewayOnTheWebsite'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function paymentsOfTheApp(): array
    {
        return ['on delivery' => ['payOnDeliveryInTheApp'], 'offline' => ['payOfflineInTheApp'], 'through a gateway' => ['payThroughAGatewayInTheApp']];
    }

    #[DataProvider('paymentsOfTheWebsite')]
    public function test_the_checkout_of_the_website_draws_one_empty_box_per_channel_and_the_account_it_opens_keeps_the_answers(string $pay): void
    {
        $boxes = $this->boxesOn($this->theCheckoutPage(), within: self::WHERE_THE_BOXES_STAND);
        $this->assertSame(array_fill_keys(self::CHANNELS, false), array_map(static fn (array $box): bool => $box['ticked'], $boxes));

        $this->takeTheAddressStep($this->answersOf($boxes, ticked: self::TICKED));
        $this->{$pay}();

        $this->assertAnswersAreStored(
            customer: User::query()->sole(),
            source: MarketingConsent::SOURCE_REGISTRATION,
            sentences: array_map(static fn (array $box): string => $box['sentence'], $boxes),
        );
    }

    #[DataProvider('paymentsOfTheApp')]
    public function test_the_account_a_checkout_of_the_app_opens_keeps_the_answers_it_carries(string $pay): void
    {
        $this->{$pay}($this->theGuestOfTheApp() + $this->answersOfTheApp(ticked: self::TICKED));

        $this->assertAnswersAreStored(customer: User::query()->sole(), source: MarketingConsent::SOURCE_REGISTRATION, sentences: null);
    }

    #[DataProvider('paymentsOfTheApp')]
    public function test_a_checkout_of_a_build_that_shows_no_box_files_no_answer(string $pay): void
    {
        $this->{$pay}($this->theGuestOfTheApp());

        User::query()->sole();
        $this->assertSame(0, CustomerMarketingConsent::query()->count(), 'a question nobody was asked was filed as an answer');
    }

    #[DataProvider('paymentsOfTheWebsite')]
    public function test_the_checkout_of_the_website_draws_no_box_and_files_nothing_while_the_shop_does_not_ask(string $pay): void
    {
        config(['marketing.consent.ask_on_the_forms' => false]);

        $this->assertSame([], $this->boxesOn($this->theCheckoutPage(), within: '/'));

        $this->takeTheAddressStep([]);
        $this->{$pay}();

        User::query()->sole();
        $this->assertSame(0, CustomerMarketingConsent::query()->count());
    }

    /** In a market where silence is a yes, the box that was left empty is what keeps the customer from being written to. */
    public function test_a_box_left_empty_at_the_checkout_is_a_no_in_a_market_where_silence_is_a_yes(): void
    {
        config(['marketing.consent.policies.' . self::MARKET => MarketingConsent::POLICY_OPT_OUT]);
        $boxes = $this->boxesOn($this->theCheckoutPage(), within: self::WHERE_THE_BOXES_STAND);

        $this->takeTheAddressStep($this->answersOf($boxes, ticked: []));
        $this->payOnDeliveryOnTheWebsite();

        $this->assertFalse(app(MarketingConsentGate::class)->allowsCustomer(
            customerId: (int) User::query()->sole()->id,
            market: self::MARKET,
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        ));
    }

    /** The settlement speaks no visitor's language, so the words are kept from the page the guest read them on. */
    public function test_the_answer_is_filed_with_the_words_of_the_language_the_checkout_was_read_in(): void
    {
        $inArabic = [];
        session(['local' => 'sa']);
        foreach (self::TICKED as $channel) {
            $inArabic[$channel] = app(MarketingConsentChoice::class)->sentenceFor(channel: $channel);
        }
        $this->flushSession();
        $this->assertStringContainsString('أرسلوا', $inArabic[MarketingConsent::CHANNEL_EMAIL]);

        $this->withSession(['local' => 'sa', 'direction' => 'rtl']);
        $this->takeTheAddressStep($this->answersOfTheApp(ticked: self::TICKED));
        $this->startAPaymentOnTheWebsite();
        $this->withSession(['local' => 'en', 'direction' => 'ltr']);
        app()->setLocale('en');
        $this->theMoneyArrives();

        $yes = CustomerMarketingConsent::query()->where('decision', self::GRANTED)->get()->unique('channel');
        $this->assertSame(
            array_map(static fn (string $sentence): string => hash('sha256', $sentence), $inArabic),
            $yes->pluck('text_hash', 'channel')->sortKeys()->all(),
        );
        $languages = $yes->pluck('text_version')->map(static fn (string $version): string => explode(':', $version)[1]);
        $this->assertSame(['sa'], $languages->unique()->all());
    }

    /** Typing a number at a checkout does not prove whose it is, so the answer beside it is not the holder's. */
    public function test_an_account_that_was_there_before_the_payment_is_given_no_answer(): void
    {
        $this->payThroughAGatewayInTheApp($this->theGuestOfTheApp() + $this->answersOfTheApp(ticked: self::TICKED), beforeTheMoneyArrives: static function (): void {
            User::query()->forceCreate([
                'f_name' => 'Dana', 'l_name' => 'Khalil', 'name' => 'Dana Khalil', 'email' => 'dana@example.test', 'phone' => self::PHONE,
                'password' => bcrypt('irrelevant'), 'is_active' => 1,
            ]);
        });

        $this->assertSame('Dana', User::query()->sole()->f_name);
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(0, CustomerMarketingConsent::query()->count());
    }

    public function test_a_payment_that_is_reported_twice_files_the_answer_once(): void
    {
        $this->payThroughAGatewayInTheApp($this->theGuestOfTheApp() + $this->answersOfTheApp(ticked: self::TICKED));
        $this->theMoneyArrives();

        $this->assertAnswersAreStored(customer: User::query()->sole(), source: MarketingConsent::SOURCE_REGISTRATION, sentences: null);
    }

    /** The answer was given to the shop the guest was ordering from, and a settlement is delivered to an address of no shop. */
    public function test_an_answer_that_waited_for_the_money_belongs_to_the_shop_the_payment_was_started_in(): void
    {
        // The shop's own currency is off: which gateway may take three decimals is not what is asked here.
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => false, 'marketing.consent.home_market' => 'SA']);
        StorefrontCatalog::flush();
        $this->withHeader('X-Storefront', self::MARKET);

        $this->payThroughAGatewayInTheApp($this->theGuestOfTheApp(product: 3, price: 30) + $this->answersOfTheApp(ticked: self::TICKED));

        $this->assertAnswersAreStored(customer: User::query()->sole(), source: MarketingConsent::SOURCE_REGISTRATION, sentences: null);
    }

    /** @return array<string, array{bool, array<string, string>}> */
    public static function theBoxThatOpensAnAccount(): array
    {
        return [
            'ticked' => [true, ['marketing_consent_email' => '1', 'marketing_consent_push' => '0']],
            'left empty' => [false, []],
        ];
    }

    /**
     * The card of the account stands outside both address forms, so the script of the page is what gathers its fields.
     *
     * @param array<string, string> $expected
     */
    #[DataProvider('theBoxThatOpensAnAccount')]
    public function test_the_script_of_the_checkout_posts_the_boxes_of_an_account_that_is_asked_for(bool $ticked, array $expected): void
    {
        $posted = $this->whatTheScriptPosts(createsAnAccount: $ticked);

        $this->assertSame((int) $ticked, $posted['is_check_create_account']);
        $this->assertSame(
            $expected,
            array_filter($posted, static fn (string $field): bool => str_starts_with($field, MarketingConsentChoice::FIELD_PREFIX), ARRAY_FILTER_USE_KEY),
        );
    }

    /** @return array<string, mixed> the fields shipping.js hands to the address step, with jQuery answered by the few calls the function makes */
    private function whatTheScriptPosts(bool $createsAnAccount): array
    {
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node is not installed, so the script cannot be run.');
        }

        $harness = $this->temporaryFile(extension: 'js', contents: <<<'JS'
            const vm = require('vm'), fs = require('fs');
            const [script, ticked] = [process.argv[2], process.argv[3] === '1'];
            const boxes = [['email', '0'], ['email', '1'], ['push', '0']].map(([channel, value]) => ({ name: 'marketing_consent_' + channel, value }));
            const answers = {
                '#is_check_create_account': { prop: () => ticked },
                '#physical_product': { val: () => 'no' },
                '#customer_password': { val: () => 'a-long-enough-password' },
                '#customer_confirm_password': { val: () => 'a-long-enough-password' },
            };
            const anything = new Proxy(function () {}, {
                get: (target, key) => (key === Symbol.toPrimitive ? () => '' : anything),
                apply: () => anything,
            });
            const $ = (selector) => {
                if (typeof selector === 'string' && selector.includes('marketing_consent_')) return { serializeArray: () => boxes };
                return answers[selector] ?? anything;
            };
            const sent = (request) => console.log(JSON.stringify(request.data, (key, value) => (typeof value === 'function' ? undefined : value)));
            Object.assign($, { ajaxSetup: () => {}, post: sent });
            const page = { $, jQuery: $, console, location: {} };
            ['document', 'window', 'navigator', 'google', 'toastr'].forEach((name) => { page[name] = anything; });
            vm.runInNewContext(fs.readFileSync(script, 'utf8') + ';checkoutFromShipping();', page);
            JS);
        $command = [$node, $harness, public_path('assets/front-end/js/shipping.js'), $createsAnAccount ? '1' : '0'];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));

        return json_decode((string) end($output), true, flags: JSON_THROW_ON_ERROR);
    }

    // ---- what a guest of the website does ----

    private function theCheckoutPage(): TestResponse
    {
        $this->putOneProductOfTheGuestInTheCart();

        return $this->withSession(['guest_id' => self::GUEST])->get(route('checkout-details'))->assertOk();
    }

    /** @param array<string, string> $answers */
    private function takeTheAddressStep(array $answers): void
    {
        $this->putOneProductOfTheGuestInTheCart();
        $this->withSession(['guest_id' => self::GUEST])->postJson(route('customer.choose-shipping-address-other'), $answers + [
            'physical_product' => 'yes',
            'shipping' => http_build_query([
                'contact_person_name' => 'Huda Alqahtani', 'phone' => self::PHONE, 'email' => self::EMAIL, 'address_type' => 'home',
                'country' => 'Saudi Arabia', 'city' => 'الرياض', 'zip' => '12211', 'address' => 'King Fahd Rd 12', 'latitude' => '24.7',
                'longitude' => '46.6', 'shipping_method_id' => 0,
            ]),
            'billing' => '',
            'billing_addresss_same_shipping' => 'true',
            'is_check_create_account' => 1,
            'customer_password' => 'a-long-enough-password',
            'customer_confirm_password' => 'a-long-enough-password',
        ])->assertOk();
        $this->assertSame(0, DB::table('users')->count(), 'the account is opened with the order, not before it');
    }

    private function payOnDeliveryOnTheWebsite(): void
    {
        $this->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])->assertRedirect();
    }

    private function payOfflineOnTheWebsite(): void
    {
        $this->post(route('offline-payment-checkout-complete'), [
            'payment_method' => 'offline_payment', 'method_id' => self::OFFLINE_METHOD,
        ])->assertRedirect();
    }

    private function payThroughAGatewayOnTheWebsite(): void
    {
        $this->startAPaymentOnTheWebsite();
        $this->theMoneyArrives();
    }

    private function startAPaymentOnTheWebsite(): void
    {
        $this->post(route('customer.web-payment-request'), [
            'payment_method' => 'hyper_pay', 'payment_platform' => 'web', 'user_id' => self::GUEST, 'external_redirect_link' => null,
        ])->assertRedirect();
        $this->assertSame(1, DB::table('payment_requests')->count(), 'the payment was not started');
        $this->flushSession();
    }

    // ---- what the app sends for one ----

    /** @return array<string, int|string> a guest with one product in the cart and an address of their own, who asks for an account while ordering */
    private function theGuestOfTheApp(int $product = 1, int $price = 100): array
    {
        $this->putOneProductOfTheGuestInTheCart(product: $product, price: $price);
        $address = $this->makeLegacyAddress(self::GUEST, isGuest: true, overrides: ['email' => self::EMAIL, 'phone' => self::PHONE]);

        return ['guest_id' => self::GUEST, 'is_check_create_account' => 1, 'password' => 'a-long-enough-password', 'address_id' => (int) $address->id];
    }

    /** @param array<string, int|string> $order */
    private function payOnDeliveryInTheApp(array $order): void
    {
        $this->getJson('/api/v1/customer/order/place?' . http_build_query($order))->assertOk();
    }

    /** @param array<string, int|string> $order */
    private function payOfflineInTheApp(array $order): void
    {
        $this->postJson('/api/v1/customer/order/place-by-offline-payment', $order + [
            'method_id' => self::OFFLINE_METHOD, 'method_informations' => base64_encode('{}'),
        ])->assertOk();
    }

    /** @param array<string, int|string> $order */
    private function payThroughAGatewayInTheApp(array $order, ?callable $beforeTheMoneyArrives = null): void
    {
        $this->postJson('/api/v1/digital-payment', $order + [
            'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => self::GUEST, 'is_guest' => 1,
        ])->assertOk();
        $this->flushHeaders();
        if ($beforeTheMoneyArrives !== null) {
            $beforeTheMoneyArrives();
        }

        $this->theMoneyArrives();
    }

    // ---- what both have in common ----

    private function putOneProductOfTheGuestInTheCart(int $product = 1, int $price = 100): void
    {
        DB::table('carts')->delete();
        DB::table('cart_shippings')->delete();
        DB::table('carts')->insert([
            'customer_id' => self::GUEST, 'is_guest' => true, 'cart_group_id' => 'guest-' . self::GUEST, 'product_id' => $product, 'quantity' => 1,
            'price' => $price, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'product_type' => 'physical',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'guest-' . self::GUEST, 'shipping_method_id' => 1, 'shipping_cost' => 25]);
    }

    private function theMoneyArrives(): void
    {
        DB::table('payment_requests')->update(['is_paid' => 1, 'transaction_id' => 'TXN-1']);

        digital_payment_success((array) DB::table('payment_requests')->sole());
    }
}

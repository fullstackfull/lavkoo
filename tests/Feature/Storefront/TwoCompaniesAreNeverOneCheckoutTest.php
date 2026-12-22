<?php

namespace Tests\Feature\Storefront;

use App\Exceptions\OrderMixesSellingCompaniesException;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\ResolveStorefront;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductService;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Utils\OrderManager;
use Brian2694\Toastr\Facades\Toastr;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\Wallet\WalletTables;

/**
 * d:55, whole: "Checked rows spanning two countries or companies are refused at order time, with the switch off or an unbound request".
 *
 * Nothing of the rule's own ground is imitated here. The registry of companies and the company column of a product come from the two
 * migrations that ship, the companies are registered with the command an operator registers one with, and the products are the ones
 * ProductService prepares for saving, which is where a product is given its country and its company. Then one customer takes one cart
 * through every door an order is made through: the website's three, the website's script, the app's three, the two that start a payment at
 * a gateway, and the order writer itself, called with no request behind it as the hook of a paid payment calls it.
 *
 * "The switch off" is the storefront switch, turned off again after the products were saved. "Unbound" is the switch on and nothing that
 * says which storefront the request belongs to: the website binds none, and the middleware that binds the app's is taken away. A bound
 * request never brings two countries to the rule, because the cart keeps them apart (StorefrontCheckoutSingleCompanyTest).
 *
 * The registry holds one company for each country, so two registered companies are always two countries as well, and a cart of them would be
 * refused if the rule read the country alone. The third cart below is therefore given one country in the database: the company is the only
 * thing its rows disagree on.
 */
class TwoCompaniesAreNeverOneCheckoutTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    private const SHIPPED_MIGRATIONS = ['2026_11_27_100000_create_legal_entities_table', '2026_11_27_100200_add_legal_entity_to_products_table'];

    private const COMPANIES = ['SA' => 'The Saudi trading company', 'AE' => 'The Emirati trading company'];

    /** The store's two languages, its Arabic filed under the code this store gives it. */
    private const LANGUAGES = [
        ['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
        ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
    ];

    private const OFFLINE_METHOD = 1;

    private const WALLET_BALANCE = 5000;

    /** What each door answers a cart of two with: the status, the page a browser is sent to, and the words the customer reads. */
    private const REFUSALS = [
        'the website, cash on delivery' => '302 /shop-cart: Product is unavailable',
        'the website\'s script, cash on delivery' => '200: Product is unavailable',
        'the website, offline payment' => '302 /shop-cart: Product is unavailable',
        'the website, wallet' => '302 /shop-cart: Product is unavailable',
        'the website, starting a payment at a gateway' => '302 /shop-cart: Product is unavailable',
        'the app, cash on delivery' => '422: Product is unavailable',
        'the app, offline payment' => '422: Product is unavailable',
        'the app, wallet' => '422: Product is unavailable',
        'the app, starting a payment at a gateway' => '403: Product is unavailable',
        'the order writer, with no request behind it' => 'refused: Product is unavailable',
    ];

    /** What the same doors leave behind for a cart of one company: the order, how it is paid, or the payment that will place it. */
    private const SALES = [
        'the website, cash on delivery' => 'an order, cash_on_delivery, unpaid',
        'the website\'s script, cash on delivery' => 'an order, cash_on_delivery, unpaid',
        'the website, offline payment' => 'an order, offline_payment, unpaid',
        'the website, wallet' => 'an order, pay_by_wallet, paid',
        'the website, starting a payment at a gateway' => 'a payment started',
        'the app, cash on delivery' => 'an order, cash_on_delivery, unpaid',
        'the app, offline payment' => 'an order, offline_payment, unpaid',
        'the app, wallet' => 'an order, pay_by_wallet, paid',
        'the app, starting a payment at a gateway' => 'a payment started',
        'the order writer, with no request behind it' => 'an order, digital_payment, paid',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        WalletTables::createLedger();
        foreach (self::SHIPPED_MIGRATIONS as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('offline_payment_methods')->insert(['id' => self::OFFLINE_METHOD, 'method_name' => 'Bank transfer', 'status' => 1, 'method_informations' => '[]']);
        DB::table('business_settings')->insert([
            ['type' => 'wallet_status', 'value' => '1'],
            ['type' => 'company_name', 'value' => 'Lavkoo'],
            ['type' => 'company_web_logo', 'value' => '{"image_name":"logo.png","storage":"public"}'],
            ['type' => 'language', 'value' => json_encode(self::LANGUAGES)],
        ]);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->turnTheSwitchOnForTheCatalogue();
    }

    /** A product is given its country, and with it its company, only while both switches are on. */
    private function turnTheSwitchOnForTheCatalogue(): void
    {
        $this->switchStorefrontsOn();
        config(['gcc.storefronts.legal_entities.enabled' => true]);
        app(LegalEntityRegistry::class)->flush();
    }

    // ---- the two states of the switch ---------------------------------------------------------------------------------------------

    private function theSwitchIsOff(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        StorefrontCatalog::flush();
    }

    private function theSwitchIsOnAndNothingBindsARequest(): void
    {
        $this->withoutMiddleware(ResolveStorefront::class);
        $this->assertTrue((bool) config('gcc.storefronts.enabled'));
    }

    // ---- the catalogue, through the application's own writers ---------------------------------------------------------------------

    private function registerTheCompanies(): void
    {
        foreach (self::COMPANIES as $country => $legalName) {
            $this->artisan('gcc:legal-entity:upsert', ['country' => $country, '--legal-name' => $legalName])->assertSuccessful();
        }
    }

    private function companyOf(string $country): int
    {
        return (int) LegalEntity::query()->where('country', $country)->valueOrFail('id');
    }

    /** A product as the admin's add form saves it, with the columns this world's table has. */
    private function anAddedProduct(string $country, string $name, float $price): Product
    {
        $data = app(ProductService::class)->getAddProductData(request: Request::create('/admin/products/add', 'POST', [
            'name' => [$name], 'lang' => ['en'], 'description' => [$name], 'code' => 'SKU-' . $name, 'category_id' => 1, 'product_type' => 'physical',
            'unit' => 'pc', 'unit_price' => $price, 'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'discount' => 0,
            'discount_type' => 'flat', 'current_stock' => 50, 'minimum_order_qty' => 1, 'shipping_cost' => 0, 'existing_thumbnail' => 'x.png',
            'storefront_country' => $country,
        ]), addedBy: 'admin', shopId: 1);

        return Product::create(Arr::only($data, Schema::getColumnListing('products')))->fresh();
    }

    /** @return list<Product> */
    private function twoCountries(): array
    {
        $products = [$this->anAddedProduct('SA', 'Serum', 100), $this->anAddedProduct('AE', 'Cream', 250)];

        $this->assertSame([['SA', null], ['AE', null]], $this->scopesOf($products), 'nobody has registered a company yet');

        return $products;
    }

    /** @return list<Product> */
    private function twoCompanies(): array
    {
        $this->registerTheCompanies();
        $products = [$this->anAddedProduct('SA', 'Serum', 100), $this->anAddedProduct('AE', 'Cream', 250)];

        $this->assertSame([['SA', $this->companyOf('SA')], ['AE', $this->companyOf('AE')]], $this->scopesOf($products), 'each is stamped with its country\'s company');

        return $products;
    }

    /** @return list<Product> */
    private function twoCompaniesOfOneCountry(): array
    {
        $products = $this->twoCompanies();
        DB::table('products')->update([StorefrontCatalog::COLUMN => 'SA']);
        $products = [$products[0]->fresh(), $products[1]->fresh()];

        $this->assertSame([['SA', $this->companyOf('SA')], ['SA', $this->companyOf('AE')]], $this->scopesOf($products));

        return $products;
    }

    /**
     * @param list<Product> $products
     * @return list<array{string, ?int}> the country and the company of each
     */
    private function scopesOf(array $products): array
    {
        return array_map(
            static fn (Product $product) => [$product->storefront_country, $product->legal_entity_id === null ? null : (int) $product->legal_entity_id],
            $products,
        );
    }

    // ---- the cart -----------------------------------------------------------------------------------------------------------------

    /** @param list<Product> $ticked */
    private function aCustomerWithInTheCart(array $ticked, ?Product $notTicked = null): User
    {
        $customer = $this->makeCustomer(['wallet_balance' => self::WALLET_BALANCE]);
        foreach ($ticked as $product) {
            $this->cartRow($customer->id, $product->id, (float) $product->unit_price);
        }
        if ($notTicked !== null) {
            $this->cartRow($customer->id, $notTicked->id, (float) $notTicked->unit_price, checked: 0);
        }
        DB::table('cart_shippings')->insert(['cart_group_id' => "group-{$customer->id}c", 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        return $customer;
    }

    // ---- the doors ----------------------------------------------------------------------------------------------------------------

    /** @return array<string, Closure(User): string> what is asked at each door, answering what the customer was told */
    private function doors(): array
    {
        $cash = ['payment_method' => 'cash_on_delivery'];
        $offline = ['payment_method' => 'offline_payment', 'method_id' => self::OFFLINE_METHOD];
        $gateway = ['payment_method' => 'ssl_commerz', 'payment_platform' => 'web'];

        return [
            'the website, cash on delivery' => fn (User $customer) => $this->onTheWebsite($customer, route('checkout-complete'), $cash),
            'the website\'s script, cash on delivery' => fn (User $customer) => $this->onTheWebsite(
                $customer,
                route('checkout-complete'),
                $cash,
                headers: ['X-Requested-With' => 'XMLHttpRequest'],
            ),
            'the website, offline payment' => fn (User $customer) => $this->onTheWebsite($customer, route('offline-payment-checkout-complete'), $offline),
            'the website, wallet' => fn (User $customer) => $this->onTheWebsite($customer, route('checkout-complete-wallet'), []),
            'the website, starting a payment at a gateway' => fn (User $customer) => $this->onTheWebsite($customer, route('customer.web-payment-request'), $gateway),
            'the app, cash on delivery' => fn (User $customer) => $this->inTheApp($customer, 'GET', '/api/v1/customer/order/place'),
            'the app, offline payment' => fn (User $customer) => $this->inTheApp(
                $customer,
                'POST',
                '/api/v1/customer/order/place-by-offline-payment',
                ['method_id' => self::OFFLINE_METHOD, 'method_informations' => base64_encode('{}')],
            ),
            'the app, wallet' => fn (User $customer) => $this->inTheApp($customer, 'GET', '/api/v1/customer/order/place-by-wallet'),
            'the app, starting a payment at a gateway' => fn (User $customer) => $this->inTheApp(
                $customer,
                'POST',
                '/api/v1/digital-payment',
                ['payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0] + $gateway,
            ),
            'the order writer, with no request behind it' => fn (User $customer) => $this->withNoRequestBehindIt($customer),
        ];
    }

    private function onTheWebsite(User $customer, string $address, array $input, array $headers = []): string
    {
        $this->leaveTheLastDoorBehind();
        $home = $this->makeLegacyAddress(customerId: $customer->id);

        return $this->told($this->actingAs($customer, 'customer')
            ->withSession(['address_id' => $home->id, 'billing_address_id' => $home->id])
            ->from(route('checkout-payment'))
            ->post($address, $input, $headers));
    }

    private function inTheApp(User $customer, string $method, string $address, array $input = []): string
    {
        $this->leaveTheLastDoorBehind();

        return $this->told($this->asCustomer($customer)->json($method, $address, $input));
    }

    /** As the hook of a paid payment calls it: the customer comes with the payment, and nothing says which storefront it was started in. */
    private function withNoRequestBehindIt(User $customer): string
    {
        $this->leaveTheLastDoorBehind();
        $this->app->instance('request', Request::create('/'));
        auth('customer')->setUser($customer);

        try {
            OrderManager::generateOrder(data: [
                'is_guest' => 0, 'customer_id' => $customer->id, 'order_status' => 'confirmed', 'payment_method' => 'digital_payment', 'payment_status' => 'paid',
            ]);
        } catch (OrderMixesSellingCompaniesException $refusal) {
            $refusal->render(request: request());

            return 'refused: ' . session('error');
        }

        return 'placed';
    }

    /** Each door is opened by a person who has just arrived: the sign-in, the session and the messages of the door before are gone. */
    private function leaveTheLastDoorBehind(): void
    {
        Auth::forgetGuards();
        $this->flushSession();
        Toastr::clear();
    }

    /** The answer in one line: the status, the page a browser is sent to, and the words. */
    private function told(TestResponse $response): string
    {
        $isJson = str_contains((string) $response->headers->get('content-type'), 'json');
        $words = match (true) {
            !$isJson => array_column(session('toastr::messages') ?? [], 'message'),
            $response->json('message') !== null => [$response->json('message')],
            default => array_column(array_filter((array) $response->json('errors'), 'is_array'), 'message'),
        };
        $page = $response->isRedirect() ? ' ' . parse_url((string) $response->headers->get('location'), PHP_URL_PATH) : '';

        return $response->getStatusCode() . $page . ': ' . implode(' + ', $words);
    }

    // ---- what a door leaves behind ------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> everything an order or a payment would have changed */
    private function whatIsOnRecord(User $customer): array
    {
        return [
            'orders' => DB::table('orders')->count(),
            'order lines' => DB::table('order_details')->count(),
            'payments' => DB::table('payment_requests')->count(),
            'offline payment records' => DB::table('offline_payments')->count(),
            'wallet movements' => DB::table('wallet_transactions')->count(),
            'wallet balance' => (float) DB::table('users')->where('id', $customer->id)->value('wallet_balance'),
            'stock' => DB::table('products')->orderBy('id')->pluck('current_stock')->map(static fn ($stock) => (int) $stock)->all(),
            'cart' => $this->productsInTheCart(),
        ];
    }

    private function whatWasSoldTo(User $customer): string
    {
        $order = DB::table('orders')->where('customer_id', $customer->id)->get();
        $payments = DB::table('payment_requests')->where('payer_id', $customer->id)->count();

        return match (true) {
            $order->count() === 1 && $payments === 0 => "an order, {$order[0]->payment_method}, {$order[0]->payment_status}",
            $order->isEmpty() && $payments === 1 => 'a payment started',
            default => "{$order->count()} orders and {$payments} payments",
        };
    }

    // ---- the criterion ------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string, string}> */
    public static function everyCartOfTwoInEachStateOfTheSwitch(): array
    {
        $cases = [];
        foreach (self::statesOfTheSwitch() as $state => [$switch]) {
            foreach (['two countries' => 'twoCountries', 'two companies' => 'twoCompanies', 'two companies of one country' => 'twoCompaniesOfOneCountry'] as $what => $cart) {
                $cases["{$what}, {$state}"] = [$switch, $cart];
            }
        }

        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function statesOfTheSwitch(): array
    {
        return ['the switch off' => ['theSwitchIsOff'], 'the switch on and nothing bound' => ['theSwitchIsOnAndNothingBindsARequest']];
    }

    #[DataProvider('everyCartOfTwoInEachStateOfTheSwitch')]
    public function test_every_door_refuses_a_cart_of_two_says_why_and_takes_nothing(string $switch, string $cart): void
    {
        $customer = $this->aCustomerWithInTheCart(ticked: $this->{$cart}());
        $this->{$switch}();
        $before = $this->whatIsOnRecord($customer);

        $told = $left = $bound = [];
        foreach ($this->doors() as $door => $open) {
            $told[$door] = $open($customer);
            $left[$door] = $this->whatIsOnRecord($customer);
            $bound[$door] = config('gcc.storefronts.enabled') && app()->bound(StorefrontContext::class);
        }

        $this->assertSame(self::REFUSALS, $told);
        $this->assertSame(array_fill_keys(array_keys(self::REFUSALS), $before), $left, 'no order, no payment, no money, no stock, and the cart is as it was');
        $this->assertSame([0, 0, 2], [$before['orders'], $before['payments'], count($before['cart'])]);
        $this->assertNotContains(true, $bound, 'and no request was narrowed to one storefront on its way, which would have proved nothing');
    }

    /** Two products of one company, and the other company's product beside them, not ticked: only what is about to be ordered is judged. */
    #[DataProvider('statesOfTheSwitch')]
    public function test_a_cart_of_one_company_passes_every_one_of_the_same_doors(string $switch): void
    {
        [$serum, $cream] = $this->twoCompanies();
        $soap = $this->anAddedProduct('SA', 'Soap', 60);
        $this->{$switch}();

        $sold = $lines = $leftInTheCart = [];
        foreach ($this->doors() as $door => $open) {
            $customer = $this->aCustomerWithInTheCart(ticked: [$serum, $soap], notTicked: $cream);
            $open($customer);
            $sold[$door] = $this->whatWasSoldTo($customer);
            $orders = DB::table('orders')->where('customer_id', $customer->id)->pluck('id');
            $lines[] = DB::table('order_details')->whereIn('order_id', $orders)->orderBy('product_id')->pluck('product_id')->map(static fn ($id) => (int) $id)->all();
            $leftInTheCart[] = DB::table('carts')->where(['customer_id' => $customer->id, 'is_checked' => 0])->pluck('product_id')->map(static fn ($id) => (int) $id)->all();
        }

        $this->assertSame(self::SALES, $sold);
        $this->assertSame([[$serum->id, $soap->id]], array_values(array_unique(array_filter($lines), SORT_REGULAR)), 'every order holds the two ticked rows');
        $this->assertSame([[$cream->id]], array_values(array_unique($leftInTheCart, SORT_REGULAR)), 'and the row that was not ticked waits in the cart');
    }

    /** The live storefront is Saudi Arabia, so the reason is told in Arabic to a customer who reads Arabic, on the website and in the app. */
    public function test_the_reason_is_told_in_the_customers_own_language(): void
    {
        $customer = $this->aCustomerWithInTheCart(ticked: $this->twoCompanies());
        $this->theSwitchIsOff();

        $this->leaveTheLastDoorBehind();
        $home = $this->makeLegacyAddress(customerId: $customer->id);
        $onTheWebsite = $this->actingAs($customer, 'customer')
            ->withSession(['local' => 'sa', 'address_id' => $home->id, 'billing_address_id' => $home->id])
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery']);
        $this->assertSame('302 /shop-cart: المنتج غير متوفر', $this->told($onTheWebsite));

        $this->leaveTheLastDoorBehind();
        $inTheApp = $this->asCustomer($customer)->withHeader('lang', 'ar')->getJson('/api/v1/customer/order/place');
        $this->assertSame('422: المنتج غير متوفر', $this->told($inTheApp));
        $this->assertSame('order_mixes_selling_companies', $inTheApp->json('code'), 'and an app that keeps its own words has a code to know it by');
    }
}

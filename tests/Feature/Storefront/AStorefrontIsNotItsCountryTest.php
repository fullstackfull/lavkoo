<?php

namespace Tests\Feature\Storefront;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\Admin;
use App\Models\PaymentGatewayAccount;
use App\Models\Product;
use App\Models\User;
use App\Services\Address\AddressSchema;
use App\Services\Fulfillment\Support\DestinationCountry;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\Identity\CustomerPhone;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentTransactionRecord;
use App\Services\Shipping\OrderShippingDecision;
use App\Services\Shipping\ProductDestinationPermission;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\OrderMarketReading;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontUrl;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\BuildsWhatOrderAnswersRead;
use Tests\Support\Wallet\ProvesMarketAccounts;

/**
 * "A Storefront has an identity distinct from its Country": a second shop is opened in Saudi Arabia, beside the Saudi one, and is sold from through the real
 * checkout.
 *
 * The SHOP is a shop: its catalogue, its prices, its stock, its theme, its carts, its cache, its path and its orders are its own, and nothing of the Saudi shop's is
 * read or taken. The COUNTRY is one country: the outlet is Saudi for every rule that Saudi Arabia decides -- the regions and cities of an address, the border, the
 * company that sells, the tax, the gateway account, how a phone number and a postal code are written, who may work on its orders, and the one wallet and the one count
 * of points a customer has there.
 *
 * Every half has a control beside it, because each could pass for the wrong reason: a Kuwaiti storefront is asked the same question and gives another country's answer.
 *
 * The last part is the platform as it ships, with no entry naming a country. Its figures were read off the commit this change was made on, and that test asks only what
 * that commit can answer, so it can be run there as well.
 */
class AStorefrontIsNotItsCountryTest extends ApiAddressTestCase
{
    use BuildsLedgerTables;
    use BuildsLegalEntityWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTaxModuleWorld;
    use BuildsThemeWorld;
    use BuildsWhatOrderAnswersRead;
    use ProvesMarketAccounts;

    private const PLACE_ORDER = '/api/v1/customer/order/place';

    private const PLACE_ORDER_BY_WALLET = '/api/v1/customer/order/place-by-wallet';

    private const ORDER_HISTORY = '/api/v1/customer/order/list?limit=10&offset=1';

    /** The second shop in Saudi Arabia: a code ISO 3166-1 leaves to its users, which is no country. */
    private const OUTLET = 'XA';

    /** The product each storefront sells in this world. The outlet's is the same medicine as the Saudi shop's, at a price of its own. */
    private const PRODUCT_OF = ['SA' => 1, 'AE' => 2, 'KW' => 3, 'QA' => 4, 'BH' => 5, 'OM' => 6, self::OUTLET => 7];

    private const GATEWAY = 'hyper_pay';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
    }

    // ---- the world ------------------------------------------------------------------------------------------------------------------------

    /** What an operator writes to open the shop: an entry that names the country it stands in, a product of its own, and leave to sell. */
    private function openAnOutletInSaudiArabia(): void
    {
        config(['gcc.storefronts.countries.' . self::OUTLET => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA']]);
        config(['gcc.storefronts.legal.grandfathered' => ['SA', 'AE', 'KW', 'QA', 'BH', 'OM', self::OUTLET]]);
        DB::table('products')->insert(self::IN_HOUSE_PRODUCT_COLUMNS + [
            'id' => self::PRODUCT_OF[self::OUTLET], 'name' => 'Paracetamol outlet', 'slug' => 'paracetamol-outlet', 'unit_price' => 60, 'current_stock' => 5,
            'storefront_country' => self::OUTLET,
        ]);
        $this->activateStorefrontFor(self::OUTLET);
        StorefrontCatalog::flush();
    }

    private function placeAnOrderIn(string $storefront, User $customer, ?int $addressId = null): int
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::PRODUCT_OF[$storefront]);

        return (int) $this->checkOutIn($storefront, $customer, $addressId)->assertOk()->json('order_ids.0');
    }

    private function checkOutIn(string $storefront, User $customer, ?int $addressId = null): TestResponse
    {
        return $this->asTheApp(customer: $customer, country: $storefront)
            ->getJson(self::PLACE_ORDER . ($addressId === null ? '' : '?address_id=' . $addressId));
    }

    private function orderRow(int $orderId): object
    {
        return DB::table('orders')->where('id', $orderId)->firstOrFail();
    }

    private function servedFrom(string $storefront, callable $callback): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $storefront)->serve($callback);
    }

    // ---- the shop: what the outlet does not share ---------------------------------------------------------------------------------------------

    public function test_the_outlet_sells_its_own_catalogue_at_its_own_prices(): void
    {
        $this->openAnOutletInSaudiArabia();
        $customer = $this->makeCustomer();

        $this->assertSame(['paracetamol-outlet' => 60.0], $this->catalogueOf(self::OUTLET));
        $this->assertSame(['paracetamol-sa' => 100.0], $this->catalogueOf('SA'), 'and the Saudi shop sells what it sold before the outlet opened');

        $this->addToTheCart(customer: $customer, storefront: self::OUTLET, productId: self::PRODUCT_OF[self::OUTLET])->assertOk()->assertJsonPath('status', 1);
        $this->addToTheCart(customer: $customer, storefront: self::OUTLET, productId: self::PRODUCT_OF['SA']);
        $this->addToTheCart(customer: $customer, storefront: 'SA', productId: self::PRODUCT_OF[self::OUTLET]);

        $this->assertSame([self::PRODUCT_OF[self::OUTLET]], $this->productsInTheCart(), 'neither shop puts the other one\'s product in a cart');
        $this->assertSame(60.0, (float) DB::table('carts')->value('price'));
    }

    public function test_an_order_of_the_outlet_is_the_outlets_own_and_takes_nothing_of_the_saudi_shops(): void
    {
        $this->openAnOutletInSaudiArabia();
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: self::PRODUCT_OF['SA']);

        $orderId = $this->placeAnOrderIn(self::OUTLET, $customer);

        $order = $this->orderRow($orderId);
        $this->assertSame([self::OUTLET, 'SAR', 60.0], [$order->storefront_country, $order->currency_code, round((float) $order->order_amount, 2)]);
        $this->assertSame([4, 10], [$this->stockOf(self::OUTLET), $this->stockOf('SA')], 'the outlet sold from its own shelf');
        $this->assertSame([self::PRODUCT_OF['SA']], $this->productsInTheCart(), 'and the cart the customer has in the Saudi shop is still there');
    }

    public function test_the_customers_history_tells_the_outlets_orders_from_the_saudi_shops(): void
    {
        $this->openAnOutletInSaudiArabia();
        [$saudiCompany] = $this->registerTheTwoCompanies();
        $this->addWhatTheOrderAnswersRead();
        $customer = $this->makeCustomer();
        $saudi = $this->placeAnOrderIn('SA', $customer);
        $outlet = $this->placeAnOrderIn(self::OUTLET, $customer);

        $this->assertSame([$outlet => self::OUTLET, $saudi => 'SA'], $this->historyOf($customer), 'one customer, one history, and each order names the shop it was placed in');
        $this->assertSame([$outlet => self::OUTLET], $this->historyOf($customer, picked: self::OUTLET));
        $this->assertSame([$saudi => 'SA'], $this->historyOf($customer, picked: 'SA'));
        $this->assertSame([$saudiCompany], DB::table('orders')->distinct()->pluck('legal_entity_id')->map(static fn (mixed $id): int => (int) $id)->all());
    }

    public function test_the_outlet_shows_its_own_theme(): void
    {
        $this->openAnOutletInSaudiArabia();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->giveStorefrontTheme(name: 'Saudi', country: null, revision: 3, spacerHeight: 41, page: 'saudi-page', active: true);
        $this->giveStorefrontTheme(name: 'Outlet', country: self::OUTLET, revision: 5, spacerHeight: 47, page: 'outlet-page', active: true);

        $this->assertSame([self::OUTLET => 47, 'SA' => 41, 'KW' => 41], array_combine(
            [self::OUTLET, 'SA', 'KW'],
            array_map(fn (string $storefront): int => $this->heightOnTheHomePageOf($storefront), [self::OUTLET, 'SA', 'KW']),
        ), 'a shop with a theme of its own shows it, and one without shows the platform\'s');
    }

    public function test_the_outlet_caches_under_a_key_of_its_own_and_a_publish_reaches_it(): void
    {
        $this->openAnOutletInSaudiArabia();
        DB::table('products')->where('id', self::PRODUCT_OF[self::OUTLET])->update(['unit_price' => 7200]);

        $this->assertSame([8000, 500], [$this->servedFrom(self::OUTLET, fn () => getProductMaxUnitPriceRange()), $this->servedFrom('SA', fn () => getProductMaxUnitPriceRange())]);
        $this->assertSame(
            [7200.0, 100.0],
            [(float) Cache::get('storefront:' . self::OUTLET . ':' . CACHE_FOR_PRODUCTS_MAX_UNIT_PRICE), (float) Cache::get(CACHE_FOR_PRODUCTS_MAX_UNIT_PRICE)],
            'the Saudi shop keeps the key it always had, and the outlet writes beside it',
        );

        cacheForgetInEveryStorefront(key: CACHE_FOR_PRODUCTS_MAX_UNIT_PRICE);

        $this->assertFalse(Cache::has('storefront:' . self::OUTLET . ':' . CACHE_FOR_PRODUCTS_MAX_UNIT_PRICE), 'what a change forgets, it forgets in the outlet too');
    }

    public function test_the_outlet_is_reached_under_a_path_of_its_own(): void
    {
        $this->openAnOutletInSaudiArabia();
        config(['gcc.storefronts.paths.enabled' => true]);
        Route::middleware('storefront')->get('/where-am-i', static fn () => response()->json([
            'shop' => StorefrontContext::current()->storefront,
            'country' => StorefrontContext::current()->country,
            'link' => url('/where-am-i', secure: false),
            'in_the_saudi_shop' => app(StorefrontUrl::class)->of(url: url('/where-am-i'), country: 'SA'),
        ]));

        $this->get('/sa-outlet/where-am-i')->assertOk()->assertExactJson([
            'shop' => self::OUTLET, 'country' => 'SA', 'link' => 'http://localhost/sa-outlet/where-am-i', 'in_the_saudi_shop' => 'http://localhost/where-am-i',
        ]);
        $this->get('/where-am-i')->assertOk()->assertJson(['shop' => 'SA', 'country' => 'SA', 'link' => 'http://localhost/where-am-i']);
    }

    // ---- the country: what the outlet is asked as Saudi Arabia ---------------------------------------------------------------------------------

    public function test_the_outlet_is_offered_the_saudi_regions_and_cities_and_no_other_shop_is(): void
    {
        $this->openAnOutletInSaudiArabia();
        $this->answerAsAWebServerDoes();

        $saudi = ['regions' => $this->placesOffered('SA', 'regions'), 'cities' => $this->placesOffered('SA', 'cities')];

        $this->assertCount(3, $saudi['regions']);
        $this->assertCount(11, $saudi['cities']);
        $this->assertSame($saudi, ['regions' => $this->placesOffered(self::OUTLET, 'regions'), 'cities' => $this->placesOffered(self::OUTLET, 'cities')]);
        $this->assertSame(['regions' => [], 'cities' => []], ['regions' => $this->placesOffered('KW', 'regions'), 'cities' => $this->placesOffered('KW', 'cities')]);
    }

    public function test_an_address_given_in_the_outlet_is_held_to_the_saudi_rules_and_delivers_its_order(): void
    {
        $this->openAnOutletInSaudiArabia();
        $this->setAddressMode(AddressSchema::MODE_STRICT);
        $customer = $this->makeCustomer();

        $this->saveAnAddress(customer: $customer, storefront: self::OUTLET, phone: '51234567')->assertStatus(403)->assertJsonPath('errors.0.code', 'phone');
        $this->saveAnAddress(customer: $customer, storefront: self::OUTLET, phone: '0551234567')->assertOk();

        $address = DB::table('shipping_addresses')->first();
        $this->assertSame([$this->ids['region_RUH'], $this->ids['riyadh']], [(int) $address->region_id, (int) $address->city_id]);

        $orderId = $this->placeAnOrderIn(self::OUTLET, $customer, addressId: (int) $address->id);

        $this->assertSame('Saudi Arabia', json_decode((string) $this->orderRow($orderId)->shipping_address_data, true)['country']);
    }

    public function test_a_parcel_from_the_outlet_to_a_saudi_address_crosses_no_border(): void
    {
        $this->openAnOutletInSaudiArabia();
        $this->judgeEveryBorderWithNoneOpen();
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);

        $this->fillTheCartFrom(customer: $customer, country: 'AE', productId: self::PRODUCT_OF['AE']);
        $this->checkOutIn('AE', $customer, $address->id)->assertStatus(403);
        $this->assertSame(0, DB::table('orders')->count(), 'the same address is across a border for an Emirati shop, and no border is open');

        $fromTheOutlet = $this->placeAnOrderIn(self::OUTLET, $customer, addressId: $address->id);
        $fromTheSaudiShop = $this->placeAnOrderIn('SA', $customer, addressId: $address->id);

        $this->assertSame(['kind' => 'local', 'allowed' => true, 'reasons' => []], OrderShippingDecision::of($fromTheOutlet));
        $this->assertSame(OrderShippingDecision::of($fromTheSaudiShop), OrderShippingDecision::of($fromTheOutlet));
    }

    public function test_the_saudi_company_sells_in_the_outlet_and_its_tax_setup_is_charged_there(): void
    {
        $this->openAnOutletInSaudiArabia();
        [$saudiCompany, $kuwaitiCompany] = $this->registerTheTwoCompanies();
        $this->createTaxModuleTables();
        $this->seedTheTaxRates();
        $platformSetup = $this->openTheTaxSetup();
        $customer = $this->makeCustomer();

        $outlet = $this->placeAnOrderIn(self::OUTLET, $customer);
        $saudi = $this->placeAnOrderIn('SA', $customer);
        $kuwaiti = $this->placeAnOrderIn('KW', $customer);

        $this->assertSame([$saudiCompany, $saudiCompany, $kuwaitiCompany], array_map(fn (int $order): int => (int) $this->orderRow($order)->legal_entity_id, [$outlet, $saudi, $kuwaiti]));
        $this->assertSame([72.0, 120.0, 30.0], array_map(fn (int $order): float => round((float) $this->orderRow($order)->order_amount, 2), [$outlet, $saudi, $kuwaiti]));
        $this->assertSame([[$platformSetup->id, 9.0], [$platformSetup->id, 3.0]], $this->taxRowsOf($outlet), 'the outlet is charged by the setup of its country, on its own price');
        $this->assertSame([], $this->taxRowsOf($kuwaiti), 'which taxes nothing in Kuwait');
    }

    public function test_a_payment_in_the_outlet_is_taken_through_the_gateway_account_of_the_saudi_company(): void
    {
        $this->openAnOutletInSaudiArabia();
        [$saudiCompany, $kuwaitiCompany] = $this->registerTheTwoCompanies();
        $saudiAccount = $this->openAGatewayAccountIn('SA', $saudiCompany);
        $this->openAGatewayAccountIn('KW', $kuwaitiCompany);
        $this->confirmTheGatewayOnlyIn('SA', 'SAR');

        $payment = $this->startAPaymentIn(self::OUTLET);

        $this->assertNotNull($payment, 'the provider confirmed Saudi Arabia, and the outlet is there');
        $this->assertSame(
            [self::OUTLET, $saudiCompany, $saudiAccount, 'SAR'],
            [$payment->market, $payment->companyId, $payment->accountId, DB::table('payment_requests')->value('currency_code')],
            'the shop keeps its own name on the payment, and the account and the company are the country\'s',
        );
        $this->assertNull($this->startAPaymentIn('KW'), 'and the provider confirmed nothing in Kuwait');
    }

    public function test_a_shipment_from_the_outlet_is_told_a_saudi_number_and_judged_by_the_saudi_postal_plan(): void
    {
        $this->openAnOutletInSaudiArabia();
        config(['gcc.storefronts.postal_code.enforced' => true]);
        $order = $this->placeAnOrderIn(self::OUTLET, $this->makeCustomer());

        $soldIn = DestinationCountry::ofOrder($order);

        $this->assertSame('SA', $soldIn, 'a carrier is told a country, and the order records a shop');
        foreach (['SA', self::OUTLET, $soldIn] as $code) {
            $this->assertSame(['0551234567', '966'], [MarketPhone::nationalNumberFor($code, '551234567'), MarketPhone::diallingCodeOf($code)], $code);
            $this->assertSame([true, false], [MarketPostalCode::answersItsMarket($code, '12211'), MarketPostalCode::answersItsMarket($code, '122')], $code);
        }
        $this->assertSame('+966551234567', $this->servedFrom(self::OUTLET, fn (): ?string => CustomerPhone::canonical('551234567')), 'a number that names no country is read in the outlet as it is in the Saudi shop');
        config(['gcc.storefronts.countries.XB' => ['path' => 'kw-outlet', 'currency' => 'KWD', 'active' => true, 'country' => 'KW']]);
        foreach (['KW', 'XB'] as $kuwaiti) {
            $read = $this->servedFrom($kuwaiti, fn (): array => [CustomerPhone::marketOf('51234567'), CustomerPhone::canonical('51234567')]);
            $this->assertSame(['KW', '+96551234567'], $read, 'and a second shop in Kuwait reads one as Kuwait does');
        }
    }

    public function test_a_customer_has_one_saudi_wallet_and_one_count_of_points_in_both_shops(): void
    {
        $this->openAnOutletInSaudiArabia();
        $this->keepTheBalancesPerMarket();
        [$saudiCompany] = $this->registerTheTwoCompanies();
        $customer = $this->makeCustomer(['wallet_balance' => 500]);
        $balances = app(CustomerMarketBalances::class);
        $balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: 'SA', amount: 500);
        $balances->credit(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: self::OUTLET, amount: 40);

        $this->assertSame([500.0, 0], $this->walletShownIn(self::OUTLET, $customer));
        $this->assertSame([500.0, 0], $this->walletShownIn('SA', $customer));

        $this->fillTheCartFrom(customer: $customer, country: self::OUTLET, productId: self::PRODUCT_OF[self::OUTLET]);
        $this->asTheApp(customer: $customer, country: self::OUTLET)->getJson(self::PLACE_ORDER_BY_WALLET)->assertOk();

        $this->assertSame([440.0, 1], $this->walletShownIn('SA', $customer), 'the Saudi shop shows what the outlet took, and the movement that took it');
        $this->assertSame([440.0, 1], $this->walletShownIn(self::OUTLET, $customer));
        $this->assertSame([self::OUTLET, $saudiCompany], [DB::table('wallet_transactions')->value('storefront_country'), (int) DB::table('wallet_transactions')->value('legal_entity_id')]);
        $this->assertSame(['SA'], DB::table('customer_market_wallet_accounts')->pluck('market')->all(), 'one country is one wallet');
        $this->assertSame(['SA'], DB::table('customer_market_loyalty_accounts')->pluck('market')->all(), 'and one count of points');
        $this->assertSame(0.0, $balances->amount(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: 'KW'));
    }

    public function test_an_employee_of_saudi_arabia_works_on_the_orders_of_both_shops(): void
    {
        $this->openAnOutletInSaudiArabia();
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 2, countries: ['SA']);
        $this->giveCountries(adminId: 3, countries: ['KW']);

        $this->assertSame(['SA', self::OUTLET], $this->shopsOfTheEmployee(2));
        $this->assertSame(['KW'], $this->shopsOfTheEmployee(3));
        $this->assertNotContains(self::OUTLET, app(StaffCountryScope::class)->configuredCountries(), 'an employee is given a country, and the outlet is not one');
    }

    // ---- the platform as it ships: no entry names a country --------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: array<string, mixed>}> what each storefront answered on the commit this change was made on, read off it by this same test */
    public static function theSixAsTheyAnswered(): array
    {
        $acrossTheBorder = ['taxes' => [], 'left on the shelf' => 9, 'to a Saudi address' => 403, 'regions and cities' => [0, 0]];
        $answers = [
            'SA' => ['order' => ['SA', 'SAR', 120.0], 'sold by' => 'SA', 'taxes' => [15.0, 5.0], 'left on the shelf' => 8, 'to a Saudi address' => 200, 'regions and cities' => [3, 11],
                'cache key' => 'a_key', 'address' => 'http://localhost/products', 'numbers' => ['+966551234567', null], 'postal codes' => [true, false]],
            'AE' => ['order' => ['AE', 'AED', 250.0], 'sold by' => null, 'left on the shelf' => 3, 'numbers' => ['+971551234567', null], 'postal codes' => [true, true]],
            'KW' => ['order' => ['KW', 'KWD', 30.0], 'sold by' => 'KW', 'numbers' => [null, '+96555123456'], 'postal codes' => [true, false]],
            'QA' => ['order' => ['QA', 'QAR', 45.0], 'sold by' => null, 'numbers' => [null, '+97455123456'], 'postal codes' => [true, true]],
            'BH' => ['order' => ['BH', 'BHD', 12.5], 'sold by' => null, 'numbers' => [null, '+97355123456'], 'postal codes' => [false, true]],
            'OM' => ['order' => ['OM', 'OMR', 14.0], 'sold by' => null, 'numbers' => [null, '+96855123456'], 'postal codes' => [false, true]],
        ];

        return array_combine(array_keys($answers), array_map(
            static fn (string $storefront, array $own): array => [
                $storefront,
                $own + $acrossTheBorder + ['cache key' => "storefront:{$storefront}:a_key", 'address' => 'http://localhost/' . strtolower($storefront) . '/products', 'sold in' => $storefront],
            ],
            array_keys($answers),
            $answers,
        ));
    }

    /** @param array<string, mixed> $answered */
    #[DataProvider('theSixAsTheyAnswered')]
    public function test_with_no_entry_naming_a_country_each_of_the_six_answers_what_it_answered_before(string $storefront, array $answered): void
    {
        ksort($answered);
        $this->registerTheTwoCompanies();
        $this->createTaxModuleTables();
        $this->seedTheTaxRates();
        $this->openTheTaxSetup();
        $this->judgeEveryBorderWithNoneOpen();
        config(['gcc.storefronts.paths.enabled' => true, 'gcc.storefronts.postal_code.enforced' => true]);
        $customer = $this->makeCustomer();
        $atHome = $this->makeLegacyAddress($customer->id, overrides: ['country' => DestinationCountry::nameOf($storefront)]);
        $inSaudiArabia = $this->makeLegacyAddress($customer->id);

        $order = $this->orderRow($this->placeAnOrderIn($storefront, $customer, addressId: $atHome->id));
        $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::PRODUCT_OF[$storefront]);
        $toASaudiAddress = $this->checkOutIn($storefront, $customer, $inSaudiArabia->id)->status();
        $this->answerAsAWebServerDoes();

        $answers = [
            'order' => [$order->storefront_country, $order->currency_code, round((float) $order->order_amount, 3)],
            'sold by' => DB::table('legal_entities')->where('id', $order->legal_entity_id)->value('country'),
            'taxes' => array_column($this->taxRowsOf((int) $order->id), 1),
            'left on the shelf' => $this->stockOf($storefront),
            'to a Saudi address' => $toASaudiAddress,
            'regions and cities' => [count($this->placesOffered($storefront, 'regions')), count($this->placesOffered($storefront, 'cities'))],
            'cache key' => $this->servedFrom($storefront, static fn (): string => storefrontCacheKey(key: 'a_key')),
            'address' => app(StorefrontUrl::class)->of(url: 'http://localhost/products', country: $storefront),
            'sold in' => DestinationCountry::ofOrder($order->id),
            'numbers' => $this->servedFrom($storefront, static fn (): array => [CustomerPhone::canonical('551234567'), CustomerPhone::canonical('55123456')]),
            'postal codes' => [MarketPostalCode::answersItsMarket($storefront, '12211'), MarketPostalCode::answersItsMarket($storefront, '122')],
        ];
        ksort($answers);

        $this->assertSame($answered, $answers);
    }

    // ---- how the tests ask --------------------------------------------------------------------------------------------------------------------------

    /** @return array<string, float> the price of each product the shop's customers see, by its slug */
    private function catalogueOf(string $storefront): array
    {
        return $this->servedFrom($storefront, static fn (): array => Product::active()->pluck('unit_price', 'slug')->map(static fn (mixed $price): float => (float) $price)->all());
    }

    private function addToTheCart(User $customer, string $storefront, int $productId): TestResponse
    {
        return $this->asTheApp(customer: $customer, country: $storefront)->postJson('/api/v1/cart/add', ['id' => $productId, 'quantity' => 1]);
    }

    /** @return array<int, string> the shop each order of the customer's history says it was sold in, newest first, by the id of the order */
    private function historyOf(User $customer, ?string $picked = null): array
    {
        $orders = $this->asTheApp(customer: $customer, country: 'SA')->getJson(self::ORDER_HISTORY . ($picked === null ? '' : '&storefront=' . $picked))->assertOk()->json('orders');

        return array_column($orders, OrderMarketReading::MARKET, 'id');
    }

    private function heightOnTheHomePageOf(string $storefront): int
    {
        return (int) $this->getJson('/api/v1/theme/home', ['X-Storefront' => $storefront, 'X-UI-Components' => 'spacer', 'X-UI-Engine' => '1', 'X-UI-Schema' => '1', 'lang' => 'en'])
            ->assertOk()->json('sections.0.settings.height');
    }

    /** The lists of places are asked for by a request no middleware binds to a storefront, and that is read from the request only where the process is not a console. */
    private function answerAsAWebServerDoes(): void
    {
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    /** @return list<int> the ids of the regions or the cities the app is offered in the storefront */
    private function placesOffered(string $storefront, string $places): array
    {
        return array_column($this->getJson("/api/v1/address/{$places}?limit=100", ['X-Storefront' => $storefront])->assertOk()->json($places), 'id');
    }

    private function saveAnAddress(User $customer, string $storefront, string $phone): TestResponse
    {
        return $this->asTheApp(customer: $customer, country: $storefront)->postJson('/api/v1/customer/address/add', [
            'contact_person_name' => 'Sara Alharbi', 'address_type' => 'home', 'address' => 'King Fahd Rd 12', 'country' => 'Saudi Arabia', 'phone' => $phone,
            'region_id' => $this->ids['region_RUH'], 'city_id' => $this->ids['riyadh'], 'district' => 'Al Olaya', 'national_address' => 'RAGI2929',
        ]);
    }

    /** The engine asks about every parcel, and the owner's list of open borders is empty: whatever crosses one is refused. */
    private function judgeEveryBorderWithNoneOpen(): void
    {
        config(['gcc.shipping.cross_border.enabled' => true, 'gcc.shipping.cross_border.pairs' => []]);
        (require database_path('migrations/2026_12_20_100000_create_product_destination_permissions_table.php'))->up();
        (require database_path('migrations/2026_12_20_100200_add_shipping_decision_to_orders_table.php'))->up();
        ProductDestinationPermission::forget();
        OrderShippingDecision::forget();
    }

    /** @return array{0: int, 1: int} the ids of the Saudi and the Kuwaiti company */
    private function registerTheTwoCompanies(): array
    {
        $this->runLegalEntityMigrations();
        $this->turnLegalEntitiesOn();

        return [(int) $this->registerEntity('SA')->id, (int) $this->registerEntity('KW')->id];
    }

    /** @return list<array{0: int, 1: float}> the setup and the amount of each tax the order was charged */
    private function taxRowsOf(int $orderId): array
    {
        return DB::table('order_taxes')->where('order_id', $orderId)->orderBy('id')->get()
            ->map(static fn (object $row): array => [(int) $row->system_tax_setup_id, round((float) $row->tax_amount, 2)])->all();
    }

    private function openAGatewayAccountIn(string $country, int $companyId): int
    {
        if (!Schema::hasTable('payment_gateway_accounts')) {
            (require database_path('migrations/2026_11_28_100000_create_payment_gateway_accounts_table.php'))->up();
        }

        config(['gcc.storefronts.payment_accounts.enabled' => true, 'gcc.storefronts.payment_accounts.gateways' => [self::GATEWAY]]);
        $account = PaymentGatewayAccount::create([
            'storefront_country' => $country, 'gateway' => self::GATEWAY, 'environment' => 'test', 'legal_entity_id' => $companyId,
            'label' => "{$country} account", 'webhook_path_token' => Str::random(48), 'status' => true,
        ]);
        app(GatewayAccountSecrets::class)->put(account: $account, secrets: ['secret_key' => "secret-of-{$country}"]);
        app(GatewayAccountRegistry::class)->flush();

        return (int) $account->id;
    }

    /** The provider's written confirmation, for one country and its currency. */
    private function confirmTheGatewayOnlyIn(string $country, string $currency): void
    {
        config([
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE,
            'gcc.payments.capabilities.gateways' => [self::GATEWAY => [$country => ['confirmed' => true, 'provider' => 'The provider of the test', 'confirmed_on' => '2026-01-01', 'currencies' => [$currency]]]],
        ]);
    }

    /** What the payment a customer started in the shop was stamped with, or null when the start was refused and nothing was written. */
    private function startAPaymentIn(string $storefront): ?PaymentTransactionRecord
    {
        DB::table('payment_requests')->delete();
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::PRODUCT_OF[$storefront]);
        $this->asTheApp(customer: $customer, country: $storefront)->postJson('/api/v1/digital-payment', [
            'payment_method' => self::GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0,
        ]);
        $payment = DB::table('payment_requests')->first();

        return $payment === null ? null : app(PaymentAccountBinding::class)->of(payment: (array) $payment);
    }

    /** Every market answers from an account of its own, as a platform that has switched them over does. */
    private function keepTheBalancesPerMarket(): void
    {
        if (!Schema::hasColumn('users', 'loyalty_point')) {
            Schema::table('users', fn (Blueprint $table) => $table->decimal('loyalty_point', 40, 20)->nullable()->default(0));
        }

        $this->createWalletAndLoyaltyLedgers();
        $this->ledgerMigration()->up();
        app(LedgerAttribution::class)->flush();
        (require database_path('migrations/2026_12_05_120000_create_customer_market_balance_accounts.php'))->up();
        (require database_path('migrations/2026_12_05_140000_add_sharing_key_to_market_balance_accounts.php'))->up();
        config([
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['SA', 'KW'],
            'gcc.storefronts.market_accounts.writes_for' => ['SA', 'KW'],
        ]);
        $this->theAccountsAreProvenFor('SA', 'KW');
        $this->setSetting('wallet_status', '1');
    }

    /** @return array{0: float, 1: int} the balance the wallet page of the app shows in the shop, and how many movements it lists */
    private function walletShownIn(string $storefront, User $customer): array
    {
        $wallet = $this->asTheApp(customer: $customer, country: $storefront)->getJson('/api/v1/customer/wallet/list?limit=10&offset=1')->assertOk();

        return [(float) $wallet->json('total_wallet_balance'), count($wallet->json('wallet_transaction_list'))];
    }

    /** @return list<string>|null the storefronts whose rows the employee is shown */
    private function shopsOfTheEmployee(int $adminId): ?array
    {
        $request = Request::create('/admin/orders/list/all');
        $this->app->instance('request', $request);

        return app(StaffCountryScope::class)->bind(request: $request, admin: Admin::query()->findOrFail($adminId));
    }
}

<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\AddressCity;
use App\Models\Market;
use App\Models\Product;
use App\Models\User;
use App\Services\Address\AddressSchema;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\NewMarketBalances;
use App\Services\Seo\StorefrontSitemap;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AddsWhatAnEarlierOrderIsServedFrom;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsWhatANewMarketNeeds;
use Tests\Support\LaysMarketDrafts;
use Tests\Support\Wallet\ProvesMarketAccounts;

/**
 * The draft of Iraq that this shop really holds, from the day it is laid to the day it is stopped, by the services the panel calls: what it needs is given one
 * at a time and made up, it is approved and opened by a person, sold from to Baghdad and to Erbil in dinars, and stopped with its orders still served.
 */
class TheJourneyOfIraqTest extends ApiAddressTestCase
{
    use AddsWhatAnEarlierOrderIsServedFrom;
    use BuildsLedgerTables;
    use BuildsLegalEntityWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;
    use BuildsWhatANewMarketNeeds;
    use LaysMarketDrafts;
    use ProvesMarketAccounts;

    private const IRAQ = 'IQ';

    private const SAUDI_PRODUCT = 1;

    private const IRAQI_PRODUCT = 21;

    private const PRICE = 25000;

    private const PLACE_ORDER = '/api/v1/customer/order/place';

    protected function setUp(): void
    {
        parent::setUp();
        if (!is_file(base_path(MarketDraftFile::FOLDER . '/markets.json'))) {
            $this->markTestSkipped('This shop prepares no market.');
        }
        $this->buildSixStorefrontCheckoutWorld();
        $this->buildTheRegisterOfMarkets();
        $this->buildThemeWorld();
        $this->buildStorefrontLegalDocumentsTable();
        $this->createTaxModuleTables();
        $this->runLegalEntityMigrations();
        $this->turnLegalEntitiesOn();
        $this->buildTheShelvesTheMethodsAndTheProducts();
        (require database_path('migrations/2026_11_28_100000_create_payment_gateway_accounts_table.php'))->up();
        (require database_path('migrations/2026_12_22_100000_add_storefront_country_to_shipping_methods.php'))->up();
        config([
            'gcc.storefronts.themes.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true, 'gcc.storefronts.lifecycle.enforced' => true,
            'gcc.storefronts.postal_code.enforced' => true,
        ]);
        $this->registerEntity('SA');
        $this->registerEntity('KW');
        $this->giveThePlatformATheme();
        foreach (['cash_on_delivery' => '{"status":"1"}', 'digital_payment' => '{"status":"0"}', 'decimal_point_settings' => '3', 'minimum_order_amount_status' => '0'] as $type => $value) {
            $this->setSetting($type, $value);
        }
        $this->drafts()->lay(by: self::PERSON);
        AddressSchema::setMode(AddressSchema::MODE_STRICT);
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();
        CouponCountry::flush();

        parent::tearDown();
    }

    // ---- from a draft to an open market -------------------------------------------------------------------------------------------------------------

    public function test_a_draft_says_what_it_lacks_and_is_neither_ready_nor_opened_while_anything_is_missing(): void
    {
        $missing = $this->whatIsMissingIn(self::IRAQ);
        $this->assertSame([], array_diff([
            StorefrontPreflight::CURRENCY, StorefrontPreflight::LEGAL_ENTITY, StorefrontPreflight::TAX, StorefrontPreflight::LEGAL_TEXTS, StorefrontPreflight::LEGAL_REVIEW,
            StorefrontPreflight::WAREHOUSE, StorefrontPreflight::SHIPPING, StorefrontPreflight::CATALOGUE,
        ], $missing));
        $this->assertSame([0, 0, 0], [
            DB::table('products')->where('storefront_country', self::IRAQ)->count(), DB::table('shipping_methods')->where('storefront_country', self::IRAQ)->count(),
            DB::table('legal_entities')->where('country', self::IRAQ)->count(),
        ], 'laying the draft made up nothing');

        $this->refuses(fn () => $this->lifecycle()->markReady(country: self::IRAQ, by: self::PERSON, reason: 'Hurry'));
        $this->refuses(fn () => $this->lifecycle()->activate(country: self::IRAQ, by: self::PERSON, reference: 'None', reason: 'Hurry'));
        $this->assertSame(StorefrontLifecycle::DRAFT, $this->state());

        $this->prepare();

        $this->assertSame([], $this->whatIsMissingIn(self::IRAQ));
        $this->assertSame(StorefrontLifecycle::DRAFT, $this->state(), 'what is complete does not open itself');
        $this->refuses(fn () => $this->lifecycle()->activate(country: self::IRAQ, by: self::PERSON, reference: 'Minutes 1', reason: 'Nobody called it ready'));
    }

    public function test_it_is_seen_by_nobody_outside_the_panel_until_it_is_opened(): void
    {
        $this->prepare();
        $customer = $this->makeCustomer();
        $isNowhere = function (): void {
            $this->assertNotContains(self::IRAQ, $this->marketsTheAppsAreTold());
            $this->assertNotContains(self::IRAQ, app(StorefrontSitemap::class)->countries());
        };

        $isNowhere();
        $this->lifecycle()->markReady(country: self::IRAQ, by: self::PERSON, reason: 'Everything is there');
        $this->forgetWhatThePlatformRemembers();
        $isNowhere();
        $this->asTheApp(customer: $customer, country: self::IRAQ)->postJson('/api/v1/cart/add', ['id' => self::IRAQI_PRODUCT, 'quantity' => 1]);
        $this->assertSame([], $this->productsInTheCart());

        $this->lifecycle()->activate(country: self::IRAQ, by: self::PERSON, reference: 'Minutes 9', reason: 'The launch');
        $this->forgetWhatThePlatformRemembers();

        $this->assertContains(self::IRAQ, $this->marketsTheAppsAreTold());
        $this->assertContains(self::IRAQ, app(StorefrontSitemap::class)->countries());
    }

    // ---- what it sells ------------------------------------------------------------------------------------------------------------------------------

    public function test_twenty_five_thousand_dinars_are_ordered_to_baghdad_and_to_erbil(): void
    {
        $this->prepareAndOpen();
        $customer = $this->makeCustomer();

        foreach (['المنصور' => '10001', 'أربيل' => ''] as $name => $zip) {
            $order = $this->orderRow($this->placeAnOrderTo($name, $customer, zip: $zip));
            $sentTo = json_decode((string) $order->shipping_address_data, true);

            $this->assertSame([self::IRAQ, 'IQD', $name], [$order->storefront_country, $order->currency_code, $sentTo['city']]);
            $this->assertEquals(self::PRICE, $order->order_amount, 'no rate, no rounding and no tax nobody decided');
            $this->assertEquals(self::PRICE, DB::table('order_details')->where('order_id', $order->id)->value('price'));
            $this->assertSame('IQ', DB::table('legal_entities')->where('id', $order->legal_entity_id)->value('country'));
        }

        $this->assertSame(8, $this->stockOf(self::IRAQ));
        $this->assertSame(10, $this->stockOf('SA'));
    }

    public function test_a_product_and_a_price_of_another_market_are_never_shown_here_as_dinars(): void
    {
        $this->prepareAndOpen();

        $this->assertSame(['medicine-of-iraq'], $this->servedFrom(self::IRAQ, static fn (): array => Product::active()->pluck('slug')->all()));
        $this->assertSame(['paracetamol-sa'], $this->servedFrom('SA', static fn (): array => Product::active()->pluck('slug')->all()));
        $customer = $this->makeCustomer();
        $this->asTheApp(customer: $customer, country: self::IRAQ)->postJson('/api/v1/cart/add', ['id' => self::SAUDI_PRODUCT, 'quantity' => 1]);
        $this->assertSame([], $this->productsInTheCart());
        $this->asTheApp(customer: $customer, country: self::IRAQ)->getJson('/api/v1/products/details/paracetamol-sa')->assertDontSee('IQD');
    }

    public function test_changing_the_country_looks_at_the_basket_the_address_and_the_coupon_again(): void
    {
        $this->buildTheCouponsOfTheCheckout();
        $this->prepareAndOpen();
        $this->giveCoupon(code: 'RIYAL', country: 'SA', attributes: ['discount' => 10, 'min_purchase' => 20]);
        $this->giveCoupon(code: 'DINAR', country: self::IRAQ, attributes: ['discount' => 1500, 'min_purchase' => 25000]);
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: self::SAUDI_PRODUCT);

        $this->asTheApp(customer: $customer, country: self::IRAQ)->getJson(self::PLACE_ORDER)->assertClientError();
        $this->assertSame(0, DB::table('orders')->count(), 'what was put in the basket in Saudi Arabia is not sold in dinars');

        $this->fillTheCartFrom(customer: $customer, country: self::IRAQ, productId: self::IRAQI_PRODUCT);
        $this->assertSame([self::IRAQI_PRODUCT], $this->basketShownIn(self::IRAQ, $customer));
        $this->assertSame([self::SAUDI_PRODUCT], $this->basketShownIn('SA', $customer));
        $this->couponIn(self::IRAQ, 'RIYAL', $customer)->assertStatus(202);
        $this->assertEquals(1500, $this->couponIn(self::IRAQ, 'DINAR', $customer)->assertOk()->json('coupon_discount'));

        DB::table('products')->where('id', self::IRAQI_PRODUCT)->update(['current_stock' => 0]);
        $this->asTheApp(customer: $customer, country: self::IRAQ)->getJson(self::PLACE_ORDER)->assertClientError();
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_an_address_of_another_country_is_not_one_to_deliver_to_here(): void
    {
        config(['gcc.shipping.cross_border.enabled' => true]);
        $this->prepareAndOpen();
        $customer = $this->makeCustomer();
        $kuwait = DB::table('shipping_addresses')->insertGetId([
            'customer_id' => $customer->id, 'is_guest' => 0, 'contact_person_name' => 'Mona', 'address_type' => 'home', 'address' => 'Street 1', 'city' => 'Kuwait City',
            'country' => 'Kuwait', 'phone' => '+96550000000', 'zip' => '12345', 'is_billing' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->fillTheCartFrom(customer: $customer, country: self::IRAQ, productId: self::IRAQI_PRODUCT);

        $this->asTheApp(customer: $customer, country: self::IRAQ)->postJson(self::PLACE_ORDER, ['address_id' => $kuwait, 'billing_address_id' => $kuwait])->assertClientError();
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_the_wallet_of_iraq_is_opened_by_a_person_and_holds_nothing_of_another_market(): void
    {
        $this->keepTheBalancesPerMarket();
        $this->prepareAndOpen();
        $customer = $this->makeCustomer(['wallet_balance' => 500]);
        $balances = app(CustomerMarketBalances::class);
        $balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: 'SA', amount: 500);
        $this->assertFalse(app(NewMarketBalances::class)->areOpen(self::IRAQ));

        app(NewMarketBalances::class)->open(storefront: self::IRAQ, by: self::PERSON);
        $this->assertSame([0.0, 500.0], [$this->walletShownIn(self::IRAQ, $customer), $this->walletShownIn('SA', $customer)]);
        $balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: self::IRAQ, amount: 30000);
        $this->fillTheCartFrom(customer: $customer, country: self::IRAQ, productId: self::IRAQI_PRODUCT);
        $this->asTheApp(customer: $customer, country: self::IRAQ)->getJson('/api/v1/customer/order/place-by-wallet')->assertOk();

        $this->assertSame([5000.0, 500.0], [$this->walletShownIn(self::IRAQ, $customer), $this->walletShownIn('SA', $customer)]);
    }

    // ---- when it stops ------------------------------------------------------------------------------------------------------------------------------

    public function test_a_stop_ends_the_selling_alone_and_an_order_is_followed_and_sent_back_as_an_order_of_iraq(): void
    {
        $this->addWhatAnEarlierOrderIsServedFrom();
        $this->prepareAndOpen();
        $customer = $this->makeCustomer();
        $order = $this->placeAnOrderTo('أربيل', $customer);
        $kept = (array) $this->orderRow($order);

        $this->lifecycle()->pause(country: self::IRAQ, mode: StorefrontLifecycle::BROWSE_ONLY, by: self::PERSON, reason: 'The warehouse moves', message: 'Back soon');
        $this->forgetWhatThePlatformRemembers();

        $this->assertSame([StorefrontLifecycle::PAUSED, false, true], [$this->state(), $this->lifecycle()->isOpenForSale(self::IRAQ), $this->lifecycle()->isOpenForSale('SA')]);
        $this->fillTheCartFrom(customer: $customer, country: self::IRAQ, productId: self::IRAQI_PRODUCT);
        $asked = fn (): static => $this->asTheApp(customer: $customer, country: self::IRAQ);
        $asked()->getJson(self::PLACE_ORDER)->assertUnprocessable()->assertJsonPath('code', 'storefront_not_sellable');
        $this->assertSame([$kept], array_map(static fn (object $row): array => (array) $row, DB::table('orders')->get()->all()));

        $asked()->getJson("/api/v1/order/track?order_id={$order}")->assertOk()->assertJsonPath('id', $order);
        $asked()->getJson("/api/v1/customer/order/details?order_id={$order}")->assertOk();
        DB::table('orders')->where('id', $order)->update(['order_status' => 'delivered']);
        DB::table('order_details')->where('order_id', $order)->update(['delivery_status' => 'delivered']);
        $line = (int) DB::table('order_details')->where('order_id', $order)->value('id');
        $asked()->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $line, 'amount' => self::PRICE, 'refund_reason' => 'The box arrived damaged'])->assertOk();
        $this->assertEquals(self::PRICE, DB::table('refund_requests')->where('order_id', $order)->value('amount'));
        $this->assertSame([self::IRAQ, 'IQD'], [$this->orderRow($order)->storefront_country, $this->orderRow($order)->currency_code]);

        $this->drafts()->lay(by: self::PERSON);
        $this->assertSame([StorefrontLifecycle::PAUSED, 1], [$this->state(), Market::query()->where('code', self::IRAQ)->count()], 'laying the drafts again opens nothing');

        $this->lifecycle()->resume(country: self::IRAQ, by: self::PERSON, reason: 'It moved');
        $this->forgetWhatThePlatformRemembers();
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->state());
    }

    // ---- how the tests ask --------------------------------------------------------------------------------------------------------------------------

    private function lifecycle(): StorefrontLifecycle
    {
        return app(StorefrontLifecycle::class);
    }

    private function state(): string
    {
        return $this->lifecycle()->statusOf(self::IRAQ)['state'];
    }

    private function refuses(callable $act): void
    {
        try {
            $act();
            $this->fail('It was let through.');
        } catch (InvalidArgumentException $refused) {
            $this->assertNotSame('', $refused->getMessage());
        }
    }

    /** Everything but the decision to open. None of it is of a real company, courier or price. */
    private function prepare(): void
    {
        $this->giveItsCurrency('IQD');
        $this->giveItsCompany(self::IRAQ);
        $this->approveNoTaxFor(self::IRAQ);
        $this->giveItsLegalTexts(self::IRAQ);
        $this->giveItsLegalReview(self::IRAQ);
        $this->giveItsCashOnDelivery(self::IRAQ);
        $this->giveItsShipping(self::IRAQ);
        $this->giveItsShelf(self::IRAQ);
        DB::table('products')->insert(self::IN_HOUSE_PRODUCT_COLUMNS + [
            'id' => self::IRAQI_PRODUCT, 'name' => 'Medicine of Iraq', 'slug' => 'medicine-of-iraq', 'product_type' => 'physical', 'status' => 1, 'request_status' => 1,
            'unit_price' => self::PRICE, 'current_stock' => 10, 'storefront_country' => self::IRAQ,
        ]);
        $this->forgetWhatThePlatformRemembers();
    }

    private function prepareAndOpen(): void
    {
        $this->prepare();
        $this->lifecycle()->markReady(country: self::IRAQ, by: self::PERSON, reason: 'Everything is there');
        $this->lifecycle()->activate(country: self::IRAQ, by: self::PERSON, reference: 'Minutes 9', reason: 'The launch');
        $this->forgetWhatThePlatformRemembers();
    }

    private function placeAnOrderTo(string $cityInArabic, User $customer, string $zip = ''): int
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        $city = AddressCity::query()->where('name_ar', $cityInArabic)->whereRelation('region', 'country_code', self::IRAQ)->orderByDesc('sort_order')->firstOrFail();
        $this->asTheApp(customer: $customer, country: self::IRAQ)->postJson('/api/v1/customer/address/add', [
            'contact_person_name' => 'Mona', 'address_type' => 'home', 'address' => 'Street 12, house 7', 'city' => $city->name_ar, 'region_id' => $city->region_id, 'city_id' => $city->id,
            'zip' => $zip, 'country' => 'Iraq', 'phone' => '07701234567', 'latitude' => '0', 'longitude' => '0', 'is_billing' => 0,
        ])->assertOk();
        $address = DB::table('shipping_addresses')->latest('id')->firstOrFail();
        $this->assertSame([$city->id, $city->region_id], [(int) $address->city_id, (int) $address->region_id]);
        $this->fillTheCartFrom(customer: $customer, country: self::IRAQ, productId: self::IRAQI_PRODUCT);

        return (int) $this->asTheApp(customer: $customer, country: self::IRAQ)
            ->postJson(self::PLACE_ORDER, ['address_id' => $address->id, 'billing_address_id' => $address->id])->assertOk()->json('order_ids.0');
    }

    private function orderRow(int $orderId): object
    {
        return DB::table('orders')->where('id', $orderId)->firstOrFail();
    }

    /** @return list<string> */
    private function marketsTheAppsAreTold(): array
    {
        return array_column($this->getJson('/api/v1/storefronts')->assertOk()->json('storefronts'), 'country');
    }

    /** @return list<int> */
    private function basketShownIn(string $storefront, User $customer): array
    {
        return array_column($this->asTheApp(customer: $customer, country: $storefront)->getJson('/api/v1/cart')->assertOk()->json(), 'product_id');
    }

    private function couponIn(string $storefront, string $code, User $customer): TestResponse
    {
        session()->flush();
        app()->forgetInstance(StorefrontContext::class);
        $this->serveAsHttpRequest(uri: '/api/v1/coupon/apply');

        return $this->asTheApp(customer: $customer, country: $storefront)->getJson("/api/v1/coupon/apply?code={$code}");
    }

    private function walletShownIn(string $storefront, User $customer): float
    {
        return (float) $this->asTheApp(customer: $customer, country: $storefront)->getJson('/api/v1/customer/wallet/list?limit=10&offset=1')->assertOk()->json('total_wallet_balance');
    }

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
        config(['gcc.storefronts.market_accounts.enabled' => true]);
        foreach (['answers_for', 'writes_for'] as $list) {
            config(["gcc.storefronts.market_accounts.{$list}" => ['SA', 'KW', ...config("gcc.storefronts.market_accounts.{$list}")]]);
        }
        $this->theAccountsAreProvenFor('SA', 'KW');
        $this->setSetting('wallet_status', '1');
    }
}

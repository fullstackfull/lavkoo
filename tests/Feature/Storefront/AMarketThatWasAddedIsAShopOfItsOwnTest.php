<?php

namespace Tests\Feature\Storefront;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\Product;
use App\Models\Theme;
use App\Models\User;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\Identity\CustomerPhone;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Markets\NewMarketBalances;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontDefault;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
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
use Tests\Support\BuildsWhatANewMarketNeeds;
use Tests\Support\Wallet\ProvesMarketAccounts;

/**
 * Egypt, then Jordan, then a second shop inside Egypt are added to a platform that sells in its six markets already, given what each needs, opened by the
 * lifecycle, and sold from through the real checkout. Each is a shop of its own -- its products, its prices in its own money, its stock, its theme, its wallet
 * and its points -- and nothing that was sold, held or recorded in the six moves when it comes, when the first market shown changes, and when it is retired.
 */
class AMarketThatWasAddedIsAShopOfItsOwnTest extends ApiAddressTestCase
{
    use AddsWhatAnEarlierOrderIsServedFrom;
    use BuildsLedgerTables;
    use BuildsLegalEntityWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsWhatANewMarketNeeds;
    use ProvesMarketAccounts;

    /** The product each market sells in this world, and what it costs there. */
    private const PRODUCT_OF = ['SA' => 1, 'KW' => 3, 'EG' => 11, 'JO' => 12, 'XE' => 13];

    private const PRICE_OF = ['EG' => 200, 'JO' => 12.345, 'XE' => 150];

    private const PLACE_ORDER = '/api/v1/customer/order/place';

    private const PLACE_ORDER_BY_WALLET = '/api/v1/customer/order/place-by-wallet';

    protected function setUp(): void
    {
        parent::setUp();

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
        config(['gcc.storefronts.themes.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true]);
        $this->registerEntity('SA');
        $this->registerEntity('KW');
        $this->giveThePlatformATheme();
        $this->setSetting('cash_on_delivery', '{"status":"1"}');
        $this->setSetting('decimal_point_settings', '3');
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    // ---- the shop -----------------------------------------------------------------------------------------------------------------------------

    public function test_nothing_is_sold_in_a_market_that_was_added_until_it_is_opened(): void
    {
        $customer = $this->makeCustomer();
        $this->addAndPrepare($this->egypt());

        $this->assertNotContains('EG', $this->marketsTheAppsAreTold());
        $this->asTheApp(customer: $customer, country: 'EG')->postJson('/api/v1/cart/add', ['id' => self::PRODUCT_OF['EG'], 'quantity' => 1]);
        $this->assertSame([], $this->productsInTheCart(), 'a request that names a closed market is served by another, which does not sell the product');

        $this->open('EG');

        $this->assertContains('EG', $this->marketsTheAppsAreTold());
        $this->assertSame(['EG', 'EGP'], [$this->orderRow($this->placeAnOrderIn('EG', $customer))->storefront_country, $this->orderRow($this->placeAnOrderIn('EG', $customer))->currency_code]);
    }

    public function test_each_of_the_three_sells_its_own_product_at_its_own_price_from_its_own_shelf_with_the_tax_of_its_country(): void
    {
        $this->openTheThree();
        $customer = $this->makeCustomer();

        $orders = array_map(fn (string $market): object => $this->orderRow($this->placeAnOrderIn($market, $customer)), ['EG' => 'EG', 'JO' => 'JO', 'XE' => 'XE']);

        $this->assertSame(['EG' => ['EG', 'EGP', 228.0], 'JO' => ['JO', 'JOD', 14.073], 'XE' => ['XE', 'EGP', 171.0]], array_map(
            static fn (object $order): array => [$order->storefront_country, $order->currency_code, round((float) $order->order_amount, 3)],
            $orders,
        ), 'fourteen percent on each price, and three decimals where the money has three');
        $this->assertSame(['EG', 'JO', 'EG'], array_values(array_map(static fn (object $order): string => DB::table('legal_entities')->where('id', $order->legal_entity_id)->value('country'), $orders)), 'the company of the country sells in both of its shops');
        $this->assertSame(['EG' => 9, 'JO' => 9, 'XE' => 9, 'SA' => 10, 'KW' => 10], array_map($this->stockOf(...), ['EG' => 'EG', 'JO' => 'JO', 'XE' => 'XE', 'SA' => 'SA', 'KW' => 'KW']));
        $this->assertSame(['EG' => ['product-of-eg'], 'XE' => ['product-of-xe'], 'SA' => ['paracetamol-sa']], array_map($this->catalogueOf(...), ['EG' => 'EG', 'XE' => 'XE', 'SA' => 'SA']));
    }

    public function test_a_number_and_a_postal_code_are_read_by_the_rules_of_the_country(): void
    {
        $this->openTheThree();
        config(['gcc.storefronts.postal_code.enforced' => true]);

        foreach (['EG', 'XE'] as $shop) {
            $this->assertSame('+201012345678', $this->servedFrom($shop, static fn (): ?string => CustomerPhone::canonical('1012345678')), $shop);
        }
        $this->assertSame('+962791234567', $this->servedFrom('JO', static fn (): ?string => CustomerPhone::canonical('791234567')));
        $this->assertSame(['20', '962', '966'], array_map(MarketPhone::diallingCodeOf(...), ['EG', 'JO', 'SA']));
        $this->assertSame([true, false, true], [MarketPostalCode::answersItsMarket('EG', '11511'), MarketPostalCode::answersItsMarket('EG', '115'), MarketPostalCode::answersItsMarket('JO', '115')]);
    }

    public function test_a_shop_shows_the_theme_of_the_platform_until_it_has_one_of_its_own(): void
    {
        $this->openTheThree();
        $this->assertSame(['EG' => 10, 'JO' => 10, 'XE' => 10, 'SA' => 10], $this->heights());

        $this->giveStorefrontTheme(name: 'Egypt', country: 'EG', revision: 2, spacerHeight: 33, page: 'egypt', active: true);
        $this->forgetWhatTheThemeResolverLearnt();
        $this->forgetWhatThePlatformRemembers();

        $this->assertSame(['EG' => 33, 'JO' => 10, 'XE' => 10, 'SA' => 10], $this->heights(), 'a theme is of one shop, and the second shop in the country has not got it');
        $this->assertSame(2, Theme::query()->count());
    }

    public function test_one_market_is_stopped_and_opened_again_alone_and_what_was_sold_in_it_is_still_followed(): void
    {
        config(['gcc.storefronts.lifecycle.enforced' => true]);
        $this->addWhatAnEarlierOrderIsServedFrom();
        $this->openTheThree();
        $customer = $this->makeCustomer();
        $order = $this->placeAnOrderIn('EG', $customer);
        $lifecycle = app(StorefrontLifecycle::class);

        $lifecycle->pause(country: 'EG', mode: StorefrontLifecycle::BROWSE_ONLY, by: self::REGISTRAR, reason: 'The courier is on strike', message: 'Back soon');
        $this->forgetWhatThePlatformRemembers();

        $this->assertSame([false, true, true], array_map($lifecycle->isOpenForSale(...), ['EG', 'JO', 'SA']));
        $this->fillTheCartFrom(customer: $customer, country: 'EG', productId: self::PRODUCT_OF['EG']);
        $this->asTheApp(customer: $customer, country: 'EG')->getJson(self::PLACE_ORDER)->assertUnprocessable()->assertJsonPath('code', 'storefront_not_sellable');
        $this->assertSame(1, DB::table('orders')->where('storefront_country', 'EG')->count());
        $this->asTheApp(customer: $customer, country: 'EG')->getJson("/api/v1/order/track?order_id={$order}")->assertOk()->assertJsonPath('id', $order);
        $this->asTheApp(customer: $customer, country: 'EG')->getJson("/api/v1/customer/order/details?order_id={$order}")->assertOk();
        DB::table('orders')->where('id', $order)->update(['order_status' => 'delivered']);
        DB::table('order_details')->where('order_id', $order)->update(['delivery_status' => 'delivered']);
        $line = (int) DB::table('order_details')->where('order_id', $order)->value('id');
        $this->asTheApp(customer: $customer, country: 'EG')->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $line, 'amount' => self::PRICE_OF['EG'], 'refund_reason' => 'The box arrived damaged'])->assertOk();
        $this->assertSame(1, DB::table('refund_requests')->where('order_id', $order)->count(), 'a return is asked for while the market is stopped');
        $this->assertSame('JO', $this->orderRow($this->placeAnOrderIn('JO', $customer))->storefront_country, 'the market beside it goes on selling');

        $lifecycle->resume(country: 'EG', by: self::REGISTRAR, reason: 'The strike is over');
        $this->forgetWhatThePlatformRemembers();
        $this->assertSame('EG', $this->orderRow($this->placeAnOrderIn('EG', $customer))->storefront_country);
    }

    // ---- the wallet and the points -------------------------------------------------------------------------------------------------------------------

    public function test_the_wallet_and_the_points_of_a_new_market_are_opened_once_and_are_its_own(): void
    {
        $this->keepTheBalancesPerMarket();
        $this->openTheThree();
        $customer = $this->makeCustomer(['wallet_balance' => 500, 'loyalty_point' => 60]);
        $balances = app(CustomerMarketBalances::class);
        $balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: 'SA', amount: 500);
        $newMarket = app(NewMarketBalances::class);
        $this->assertSame([false, false], [$newMarket->areOpen('EG'), $newMarket->areOpen('JO')]);

        $newMarket->open(storefront: 'EG', by: self::REGISTRAR);

        $this->assertSame([true, true, false], array_map($newMarket->areOpen(...), ['EG', 'XE', 'JO']), 'the wallet of a country is open in every shop of it, and in no other country');
        $balances->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: 'EG', amount: 1000);
        $balances->credit(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: 'EG', amount: 7);

        foreach (['EG' => 228.0, 'XE' => 171.0] as $shop => $paid) {
            $this->fillTheCartFrom(customer: $customer, country: $shop, productId: self::PRODUCT_OF[$shop]);
            $this->asTheApp(customer: $customer, country: $shop)->getJson(self::PLACE_ORDER_BY_WALLET)->assertOk();
            $held = ($held ?? 1000.0) - $paid;
            $this->assertSame($held, $this->walletShownIn('EG', $customer));
            $this->assertSame($held, $this->walletShownIn('XE', $customer), 'one country is one wallet');
        }

        $this->assertSame(500.0, $this->walletShownIn('SA', $customer), 'what the customer holds in Saudi Arabia was not touched');
        $this->assertSame([7.0, 0.0], [$balances->amount(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: 'EG'), $balances->amount(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: 'SA')]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'storefront.balances.opened')->count());
    }

    public function test_the_balances_are_not_opened_by_a_word_where_money_has_moved_nor_for_a_market_of_the_configuration(): void
    {
        $this->keepTheBalancesPerMarket();
        $this->openTheThree();
        $customer = $this->makeCustomer(['wallet_balance' => 0]);
        DB::table('wallet_transactions')->insert(['user_id' => $customer->id, 'transaction_id' => 'a-movement', 'credit' => 5, 'transaction_type' => 'add_fund', 'storefront_country' => 'XE', 'created_at' => now(), 'updated_at' => now()]);

        foreach (['EG' => 'have moved in EG', 'XE' => 'have moved in EG', 'QA' => 'was not added from the panel'] as $market => $reason) {
            try {
                app(NewMarketBalances::class)->open(storefront: $market, by: self::REGISTRAR);
                $this->fail("the balances of {$market} were opened");
            } catch (InvalidArgumentException $refused) {
                $this->assertStringContainsString($reason, $refused->getMessage());
            }
        }

        $this->assertFalse(app(NewMarketBalances::class)->areOpen('EG'));
    }

    // ---- what happened before stays what it was --------------------------------------------------------------------------------------------------------

    public function test_no_order_and_no_movement_changes_its_market_when_one_is_added_when_the_first_market_shown_moves_and_when_one_is_retired(): void
    {
        $this->keepTheBalancesPerMarket();
        $customer = $this->makeCustomer(['wallet_balance' => 500]);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: 'SA', amount: 500);
        $this->placeAnOrderIn('SA', $customer);
        $this->placeAnOrderIn('KW', $customer);
        $before = $this->everythingThatHappened();

        $this->openTheThree();
        $this->assertSame($before, $this->everythingThatHappened(), 'three markets were added and opened');

        $ofEgypt = $this->placeAnOrderIn('EG', $customer);
        $withEgypt = $this->everythingThatHappened();
        app(StorefrontDefault::class)->change(country: 'EG', by: self::REGISTRAR, reason: 'Egypt is shown first');
        app(StorefrontDefault::class)->applyToConfig();

        $this->assertSame('EG', StorefrontResolver::fromConfig()->landingStorefront());
        $this->assertSame($withEgypt, $this->everythingThatHappened(), 'the first market shown moved');
        $this->assertSame(['EG', 'EGP'], [$this->orderRow($ofEgypt)->storefront_country, $this->orderRow($ofEgypt)->currency_code]);

        app(StorefrontDefault::class)->withdraw(by: self::REGISTRAR, reason: 'Back to the first');
        app(StorefrontDefault::class)->applyToConfig();
        app(StorefrontLifecycle::class)->pause(country: 'JO', mode: StorefrontLifecycle::BROWSE_ONLY, by: self::REGISTRAR, reason: 'It closes');
        app(MarketRegisterWriter::class)->retire(code: 'JO', by: self::REGISTRAR, reason: 'It closes');

        $this->assertNotContains('JO', $this->marketsTheAppsAreTold());
        $this->assertSame($withEgypt, $this->everythingThatHappened(), 'a market was retired');
    }

    // ---- how the tests ask ---------------------------------------------------------------------------------------------------------------------------------

    private function openTheThree(): void
    {
        foreach ([$this->egypt(), $this->jordan(), $this->wholesaleShopInEgypt()] as $market) {
            $this->addAndPrepare($market);
            $this->open($market['code']);
        }
    }

    /** @param array<string, mixed> $market */
    private function addAndPrepare(array $market): void
    {
        $code = $this->addMarket($market)->code;

        if ($market['country'] === $code) {
            $this->giveItsCurrency($market['currency']);
            $this->giveItsCompany($code);
            $this->giveItsTax($code);
        }

        $this->giveItsLegalTexts($code);
        $this->giveItsLegalReview($code);
        $this->giveItsCashOnDelivery($code);
        $this->giveItsShipping($code);
        $this->giveItsShelf($code);
        DB::table('products')->insert(self::IN_HOUSE_PRODUCT_COLUMNS + [
            'id' => self::PRODUCT_OF[$code], 'name' => "Product of {$code}", 'slug' => 'product-of-' . strtolower($code), 'product_type' => 'physical', 'status' => 1, 'request_status' => 1,
            'unit_price' => self::PRICE_OF[$code], 'current_stock' => 10, 'storefront_country' => $code,
        ]);
        $this->forgetWhatThePlatformRemembers();
        $this->assertSame([], $this->whatIsMissingIn($code));
    }

    private function open(string $code): void
    {
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: $code, by: self::REGISTRAR, reason: 'Everything is there');
        $lifecycle->activate(country: $code, by: self::REGISTRAR, reference: 'Minutes 9', reason: 'The launch');
        $this->forgetWhatThePlatformRemembers();
    }

    /** @return list<string> */
    private function marketsTheAppsAreTold(): array
    {
        return array_column($this->getJson('/api/v1/storefronts')->assertOk()->json('storefronts'), 'country');
    }

    private function placeAnOrderIn(string $storefront, User $customer): int
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        $this->fillTheCartFrom(customer: $customer, country: $storefront, productId: self::PRODUCT_OF[$storefront]);

        return (int) $this->asTheApp(customer: $customer, country: $storefront)->getJson(self::PLACE_ORDER)->assertOk()->json('order_ids.0');
    }

    private function orderRow(int $orderId): object
    {
        return DB::table('orders')->where('id', $orderId)->firstOrFail();
    }

    /** @return list<string> */
    private function catalogueOf(string $storefront): array
    {
        return $this->servedFrom($storefront, static fn (): array => Product::active()->pluck('slug')->all());
    }

    /** @return array<string, int> the height of the one spacer on the home page of each shop */
    private function heights(): array
    {
        return array_map(
            fn (string $storefront): int => (int) $this->getJson('/api/v1/theme/home', ['X-Storefront' => $storefront, 'X-UI-Components' => 'spacer', 'X-UI-Engine' => '1', 'X-UI-Schema' => '1', 'lang' => 'en'])
                ->assertOk()->json('sections.0.settings.height'),
            ['EG' => 'EG', 'JO' => 'JO', 'XE' => 'XE', 'SA' => 'SA'],
        );
    }

    private function walletShownIn(string $storefront, User $customer): float
    {
        return (float) $this->asTheApp(customer: $customer, country: $storefront)->getJson('/api/v1/customer/wallet/list?limit=10&offset=1')->assertOk()->json('total_wallet_balance');
    }

    /** @return array<string, string> every row that says who sold what to whom, in which market, and what a customer holds there */
    private function everythingThatHappened(): array
    {
        $tables = ['orders', 'order_details', 'order_taxes', 'wallet_transactions', 'loyalty_point_transactions', 'customer_market_wallet_accounts', 'customer_market_loyalty_accounts'];

        return array_map(
            static fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(),
            array_combine($tables, $tables),
        );
    }

    /** Every market answers from an account of its own, as a platform that has switched the six over does. */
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
}

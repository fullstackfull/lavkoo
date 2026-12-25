<?php

namespace Tests\Feature\Storefront;

use App\Models\Admin;
use App\Models\AdminWallet;
use App\Models\Banner;
use App\Models\Coupon;
use App\Models\FlashDeal;
use App\Models\LoyaltyPointTransaction;
use App\Models\ShippingMethod;
use App\Models\ThemeVersion;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Marketplace\VendorLedger;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeStorefrontSelection;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontVisibilityWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\OrderDueTables;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * a:234, whole: "Ledgers, coupons, banners, shipping methods, flash deals and theme versions carry an owner scope."
 *
 * `docs/gcc/table-ownership.json` records, for each of the six, the code that enforces its owner on a read, audience by audience, and
 * `TableOwnershipTest` holds that record against the source. This class holds it against what a reader is ANSWERED. Each table is given a
 * Saudi row and a Kuwaiti one, and every audience the register names reads it in both markets the way that audience really does: a customer
 * through the app's own address with the market in its header, or through the resolver the web renderer asks; an employee through the panel's
 * models, once the request is bound to the countries they hold; a seller through the balance of one selling company's money; the platform
 * through the wallet of the company and the currency an order was sold in.
 *
 * The pairs are read FROM the register, so a table recorded there and not driven here fails by its own name.
 *
 * What a row that names no market means is not one rule for the six, so it has a test of its own: a coupon, a shipping method and a theme
 * belong to the default market alone, a banner and a flash deal run in every one. The customer's own statement of a ledger row that names no
 * market is `MarketAnswersFromItsAccountTest`'s.
 */
class EveryPromotionLedgerAndThemeIsReadInItsOwnMarketTest extends TestCase
{
    use BuildsLedgerTables;
    use BuildsMarketAccountSchema;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontVisibilityWorld;
    use BuildsThemeWorld;
    use BuildsWalletAndVendorLedgerSchema;
    use RestoresLanguageFiles;
    use WritesSellerLedger;

    private const SAUDI = 'Saudi';

    private const KUWAITI = 'Kuwaiti';

    private const NAMES_NO_MARKET = 'Names no market';

    private const EACH_ITS_OWN = ['SA' => [self::SAUDI], 'KW' => [self::KUWAITI]];

    /** Two employees of the panel, each holding one country. */
    private const EMPLOYEE_OF = ['SA' => 2, 'KW' => 3];

    /** The company that sells in each market. The platform's wallet and a seller's ledger are owned by the company, not by the country. */
    private const COMPANY_OF = ['SA' => null, 'KW' => 12];

    private const MONEY_OF = ['SA' => 'SAR', 'KW' => 'KWD'];

    private const FIGURE_OF = [self::SAUDI => 100.0, self::KUWAITI => 40.0];

    private const CUSTOMER = 5;

    /** @var array{private: string, public: string}|null */
    private static ?array $passportKeys = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->dropEveryTableOfTheTestDatabase();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string}> every table of the register's `enforced_on_a_read`, with each audience that reads it */
    public static function everyReadTheRegisterNames(): array
    {
        $register = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/table-ownership.json'), true);
        $reads = [];

        foreach ($register['enforced_on_a_read'] as $kind => $tables) {
            foreach ($tables as $table => $enforcedBy) {
                foreach (array_keys(array_diff_key($enforcedBy, ['derived_through' => true])) as $audience) {
                    $reads["{$kind}: {$table}, read by the {$audience}"] = [$table, $audience];
                }
            }
        }

        return $reads;
    }

    #[DataProvider('everyReadTheRegisterNames')]
    public function test_every_audience_reads_the_rows_of_its_own_market_and_of_no_other(string $table, string $audience): void
    {
        $read = $this->readerOf(table: $table, audience: $audience);

        $this->assertSame(self::EACH_ITS_OWN, ['SA' => $read('SA'), 'KW' => $read('KW')], "{$table}, read by the {$audience}");
        $this->assertSame([self::SAUDI], $read('SA'), 'and the market that asks after another one is not served its answer');
    }

    /** The same reads and no more: a pair driven here that the register has dropped would prove an ownership nobody claims any longer. */
    public function test_the_reads_driven_here_are_the_reads_the_register_names(): void
    {
        $driven = [];
        foreach ($this->readers() as $table => $audiences) {
            foreach (array_keys($audiences) as $audience) {
                $driven[] = [$table, $audience];
            }
        }

        $this->assertEqualsCanonicalizing(array_values(self::everyReadTheRegisterNames()), $driven);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, list<string>>}> */
    public static function everyTableWhoseRowMayNameNoMarket(): array
    {
        $theDefaultMarkets = ['SA' => [self::SAUDI, self::NAMES_NO_MARKET], 'KW' => [self::KUWAITI]];
        $everywhere = ['SA' => [self::SAUDI, self::NAMES_NO_MARKET], 'KW' => [self::KUWAITI, self::NAMES_NO_MARKET]];

        return [
            'a coupon, for a customer' => ['coupons', 'customers', $theDefaultMarkets],
            'a coupon, for an employee' => ['coupons', 'staff', $theDefaultMarkets],
            'a shipping method, for a customer' => ['shipping_methods', 'customers', $theDefaultMarkets],
            'a shipping method, for an employee' => ['shipping_methods', 'staff', $theDefaultMarkets],
            'a theme version, for an employee' => ['theme_versions', 'staff', $theDefaultMarkets],
            'a wallet movement, for an employee' => ['wallet_transactions', 'staff', $theDefaultMarkets],
            'a points movement, for an employee' => ['loyalty_point_transactions', 'staff', $theDefaultMarkets],
            'a banner, for a customer' => ['banners', 'customers', $everywhere],
            'a banner, for an employee' => ['banners', 'staff', $everywhere],
            'a flash deal, for an employee' => ['flash_deals', 'staff', $everywhere],
        ];
    }

    /** @param array<string, list<string>> $answered */
    #[DataProvider('everyTableWhoseRowMayNameNoMarket')]
    public function test_a_row_that_names_no_market_is_the_default_markets_and_a_promotion_that_names_none_runs_everywhere(
        string $table,
        string $audience,
        array $answered,
    ): void {
        $read = $this->readerOf(table: $table, audience: $audience, withARowThatNamesNoMarket: true);

        $this->assertSame($answered, ['SA' => $read('SA'), 'KW' => $read('KW')], "{$table}, read by the {$audience}");
    }

    // ---- who reads what, and through which code --------------------------------------------------------------------------------------------

    /** @return Closure(string): list<string> the labels of the rows an audience is answered in a market, once the tables it reads are in place */
    private function readerOf(string $table, string $audience, bool $withARowThatNamesNoMarket = false): Closure
    {
        $read = $this->readers()[$table][$audience] ?? null;
        $this->assertNotNull($read, "docs/gcc/table-ownership.json names a read of {$table} by the {$audience} that this class does not drive");

        $rows = [self::SAUDI => 'SA', self::KUWAITI => 'KW'] + ($withARowThatNamesNoMarket ? [self::NAMES_NO_MARKET => null] : []);

        match ($table) {
            'wallet_transactions', 'loyalty_point_transactions' => $this->aCustomersMovements(ledger: $table, rows: $rows),
            'vendor_ledger_entries' => $this->aSellersEarnings(),
            'admin_wallets' => $this->thePlatformsOwnWallet(),
            'theme_versions' => $this->aThemeForEachMarket(rows: $rows),
            default => $this->aPromotionForEachMarket(table: $table, rows: $rows),
        };

        if ($audience === 'staff') {
            $this->twoEmployeesEachHoldingOneCountry();
        }
        // The app's addresses that bind no market themselves ask first whether this is a request at all, and a test process is a console.
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);

        return $read;
    }

    /** @return array<string, array<string, Closure(string): list<string>>> */
    private function readers(): array
    {
        return [
            'wallet_transactions' => [
                'customers' => fn (string $market): array => $this->listedInTheApp('customer/wallet/list?limit=10&offset=1', $market, 'reference', 'wallet_transaction_list'),
                'staff' => fn (string $market): array => $this->listedInThePanel(WalletTransaction::class, $market, 'reference', StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS),
            ],
            'loyalty_point_transactions' => [
                'customers' => fn (string $market): array => $this->listedInTheApp('customer/loyalty/list?limit=10&offset=1', $market, 'reference', 'loyalty_point_list'),
                'staff' => fn (string $market): array => $this->listedInThePanel(LoyaltyPointTransaction::class, $market, 'reference', StaffCountryScope::SUBJECT_LOYALTY_TRANSACTIONS),
            ],
            'vendor_ledger_entries' => ['sellers' => fn (string $market): array => $this->theSellersBalanceIn($market)],
            'admin_wallets' => ['platform' => fn (string $market): array => $this->thePlatformsWalletOfAnOrderSoldIn($market)],
            'coupons' => [
                'customers' => fn (string $market): array => $this->listedInTheApp('coupon/list?limit=10&offset=1', $market, 'code', 'coupons'),
                'staff' => fn (string $market): array => $this->listedInThePanel(Coupon::class, $market, 'code'),
            ],
            'banners' => [
                'customers' => fn (string $market): array => $this->listedInTheApp('banners', $market, 'title'),
                'staff' => fn (string $market): array => $this->listedInThePanel(Banner::class, $market, 'title', StaffCountryScope::SUBJECT_PROMOTIONS),
            ],
            'shipping_methods' => [
                'customers' => fn (string $market): array => $this->listedInTheApp('shipping-method/by-seller/1/admin', $market, 'title'),
                'staff' => fn (string $market): array => $this->listedInThePanel(ShippingMethod::class, $market, 'title'),
            ],
            'flash_deals' => [
                'customers' => fn (string $market): array => [(string) $this->askedByTheApp('flash-deals', $market)['title']],
                'staff' => fn (string $market): array => $this->listedInThePanel(FlashDeal::class, $market, 'title', StaffCountryScope::SUBJECT_PROMOTIONS),
            ],
            'theme_versions' => [
                'customers' => fn (string $market): array => $this->theVersionTheWebDrawsIn($market),
                'staff' => fn (string $market): array => $this->theVersionsThePanelListsFor($market),
            ],
        ];
    }

    /** What the customer app is answered by the address it calls, signed in, with the market it names in its own header. */
    private function askedByTheApp(string $address, string $market): array
    {
        $customer = new User();
        $customer->id = self::CUSTOMER;

        return $this->actingAs($customer, 'api')
            ->getJson("/api/v1/{$address}", [StorefrontResolver::HEADER => $market, 'Authorization' => 'Bearer the-app-of-the-customer'])
            ->assertOk()
            ->json();
    }

    /** @return list<string> */
    private function listedInTheApp(string $address, string $market, string $label, ?string $list = null): array
    {
        $answer = $this->askedByTheApp(address: $address, market: $market);
        $labels = array_column($list === null ? $answer : $answer[$list], $label);

        return $this->inTheOrderTheyWereWritten($labels);
    }

    /**
     * What a list of the panel reads for the employee of one country: the request is bound and narrowed by the calls the middlewares of the
     * panel make, and the rows come through the model, as every screen reads them.
     *
     * @param class-string<\Illuminate\Database\Eloquent\Model> $model
     * @return list<string>
     */
    private function listedInThePanel(string $model, string $market, string $label, ?string $subject = null): array
    {
        $this->openThePanelAsAnEmployeeOf(market: $market, subject: $subject);

        return $this->inTheOrderTheyWereWritten($model::query()->pluck($label)->all());
    }

    private function openThePanelAsAnEmployeeOf(string $market, ?string $subject = null): void
    {
        $request = Request::create('/admin/dashboard');
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);
        $this->signInAsStaff(self::EMPLOYEE_OF[$market]);

        $staff = app(StaffCountryScope::class);
        $staff->bind(request: $request, admin: Admin::query()->find(self::EMPLOYEE_OF[$market]));
        $staff->narrowTo(request: $request, subjects: array_filter([$subject]));
    }

    /** @return list<string> */
    private function theSellersBalanceIn(string $market): array
    {
        $ledger = app(VendorLedger::class);
        $chain = $ledger->chain(sellerId: self::SELLER, legalEntityId: self::COMPANY_OF[$market], currency: self::MONEY_OF[$market]);

        return $this->whoseFigureIs($ledger->balances(sellerId: self::SELLER, chain: $chain)['balance']);
    }

    /** @return list<string> */
    private function thePlatformsWalletOfAnOrderSoldIn(string $market): array
    {
        $order = ['legal_entity_id' => self::COMPANY_OF[$market], 'currency_code' => self::MONEY_OF[$market]];
        $wallet = PlatformWalletChain::ofTheOrder(order: $order)->rowOf(AdminWallet::query()->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID));

        return $this->whoseFigureIs((float) $wallet?->pending_amount);
    }

    /** @return list<string> the market a figure belongs to, or the figure itself when it is neither's: two markets added together, or nothing */
    private function whoseFigureIs(float $figure): array
    {
        return [array_search($figure, self::FIGURE_OF, true) ?: (string) $figure];
    }

    /** @return list<string> */
    private function theVersionTheWebDrawsIn(string $market): array
    {
        $this->serveRequestFromStorefront($market);

        return [(string) app(StorefrontThemeResolver::class)->versionServedToTheWeb()?->label];
    }

    /** @return list<string> */
    private function theVersionsThePanelListsFor(string $market): array
    {
        $this->openThePanelAsAnEmployeeOf(market: $market);
        $selection = app(ThemeStorefrontSelection::class);
        $listed = app(StorefrontThemeResolver::class)->otherThemesIn(storefront: $selection->current(request: request()))->push($selection->theme(request: request()));

        return $this->inTheOrderTheyWereWritten(ThemeVersion::query()->whereIn('theme_id', $listed->pluck('id'))->pluck('label')->all());
    }

    /**
     * @param array<int, string> $labels
     * @return list<string>
     */
    private function inTheOrderTheyWereWritten(array $labels): array
    {
        return array_values(array_intersect([self::SAUDI, self::KUWAITI, self::NAMES_NO_MARKET], $labels));
    }

    // ---- a Saudi row and a Kuwaiti one, in each table ---------------------------------------------------------------------------------------

    /** Both markets open, each selling in its own money, with a panel whose employees are bound to countries. */
    private function openSaudiArabiaAndKuwait(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.currency.enabled' => true,
        ]);
        Cache::flush();
    }

    /** The country scopes are in force only where the products record their country, so a world without a catalogue is given one. */
    private function twoEmployeesEachHoldingOneCountry(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            $this->buildStaffProductTables();
        }

        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();

        foreach (self::EMPLOYEE_OF as $country => $employee) {
            $this->giveCountries(adminId: $employee, countries: [$country]);
        }
    }

    /** @param array<string, string|null> $rows the market of each row, by its label */
    private function aCustomersMovements(string $ledger, array $rows): void
    {
        $this->buildCustomerLedgerTables();
        $this->ledgerMigration()->up();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->useThrowawayPassportKeys();
        config(['gcc.storefronts.market_accounts.answers_for' => ['SA', 'KW']]);
        DB::table('business_settings')->insert([['type' => 'wallet_status', 'value' => '1'], ['type' => 'loyalty_point_status', 'value' => '1']]);
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        DB::table('users')->insert(['id' => self::CUSTOMER, 'name' => 'Sara', 'wallet_balance' => 0, 'loyalty_point' => 0]);

        foreach ($rows as $label => $market) {
            DB::table($ledger)->insert([
                'user_id' => self::CUSTOMER, 'transaction_id' => (string) Str::uuid(), 'credit' => 10, 'transaction_type' => 'add_fund_by_admin',
                'reference' => $label, 'storefront_country' => $market, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::flush();
    }

    private function aSellersEarnings(): void
    {
        $this->buildVendorLedgerTables();
        $this->useDefaultCurrency('SAR');
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);

        foreach (['SA' => self::SAUDI, 'KW' => self::KUWAITI] as $market => $label) {
            $this->earning(amount: self::FIGURE_OF[$label], currency: self::MONEY_OF[$market], changes: ['legalEntityId' => self::COMPANY_OF[$market]]);
        }
    }

    /** The one row every installation has holds Saudi money and names no company; the Kuwaiti company's row stands beside it. */
    private function thePlatformsOwnWallet(): void
    {
        OrderDueTables::create();
        (require database_path('migrations/2027_01_24_100001_add_company_and_currency_to_admin_wallets_table.php'))->up();
        $this->useDefaultCurrency('SAR');
        config(['gcc.ledgers.platform_wallet_keyed_by_entity_and_currency' => true]);

        DB::table('admin_wallets')->where('admin_id', PlatformWalletChain::PLATFORM_ADMIN_ID)->update(['pending_amount' => self::FIGURE_OF[self::SAUDI]]);
        DB::table('admin_wallets')->insert([
            'admin_id' => PlatformWalletChain::PLATFORM_ADMIN_ID, 'pending_amount' => self::FIGURE_OF[self::KUWAITI],
            'legal_entity_id' => self::COMPANY_OF['KW'], 'currency_code' => self::MONEY_OF['KW'],
        ]);
    }

    /** @param array<string, string|null> $rows */
    private function aThemeForEachMarket(array $rows): void
    {
        $this->buildThemeWorld();
        $this->openEveryStorefront();
        $this->switchStorefrontThemesOn();

        foreach ($rows as $label => $market) {
            $theme = $this->giveTheme(name: "{$label} theme", country: $market, active: $market !== null);
            $this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 10)->update(['label' => $label]);
        }
    }

    /** @param array<string, string|null> $rows */
    private function aPromotionForEachMarket(string $table, array $rows): void
    {
        $this->buildStorefrontVisibilityWorld();
        $this->useThrowawayPassportKeys();
        $this->openSaudiArabiaAndKuwait();
        (require database_path('migrations/2026_12_22_100000_add_storefront_country_to_shipping_methods.php'))->up();
        app(StorefrontShippingMethods::class)->forget();

        $row = 0;
        foreach ($rows as $label => $market) {
            match ($table) {
                'coupons' => $this->giveCoupon(code: $label, country: $market),
                'shipping_methods' => DB::table($table)->insert(['title' => $label, 'storefront_country' => $market, 'creator_id' => 1, 'creator_type' => 'admin', 'cost' => 5, 'status' => 1]),
                'banners' => $this->assignedTo(StorefrontVisibility::BANNER, $market, fn (int $id) => $this->insertBanner(id: $id, title: $label, type: 'Main Banner'), ++$row),
                'flash_deals' => $this->assignedTo(StorefrontVisibility::FLASH_DEAL, $market, fn (int $id) => $this->aLiveDeal(id: $id, title: $label), ++$row),
            };
        }
        Cache::flush();
    }

    /** @param Closure(int): mixed $insert */
    private function assignedTo(string $entityType, ?string $market, Closure $insert, int $id): void
    {
        $insert($id);
        StorefrontVisibility::set(entityType: $entityType, entityId: $id, countries: array_filter([$market]));
    }

    private function aLiveDeal(int $id, string $title): void
    {
        DB::table('flash_deals')->insert([
            'id' => $id, 'title' => $title, 'deal_type' => 'flash_deal', 'status' => 1, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
    }
}

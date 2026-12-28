<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\AddFundBonusCategories;
use App\Models\AnalyticScript;
use App\Models\DeliveryCountryCode;
use App\Models\DeliveryZipCode;
use App\Models\OfflinePaymentMethod;
use App\Models\WithdrawalMethod;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Traits\CacheManagerTrait;
use App\Utils\Helpers;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The settings rows of a shop belong to ONE market, and are read, written and changed as that market's (a:230, A1-10).
 *
 * Six tables of the first platform hold them: the ways to pay outside a gateway, the ways a shop is paid out, the top-up bonuses, the countries and the
 * post codes a storefront delivers to, and the measuring scripts of its pages. One row set served everybody, so a shopper of Kuwait was shown the Saudi
 * company's bank account the day an operator typed one.
 *
 * Every case sets a Saudi row that names no market, as each always was, beside a Kuwaiti one. A row that names none is the DEFAULT storefront's.
 */
class ASettingsRowOfAShopStaysInItsMarketTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use CacheManagerTrait;
    use RestoresLanguageFiles;

    private const OF_KUWAIT = 170;

    private const OF_TWO_MARKETS = 171;

    private const MASTER = 1;

    private const MIGRATION = '2027_03_20_100000_let_the_settings_rows_of_a_shop_name_their_market.php';

    /** What a row of each table needs besides its market. */
    private const ROWS = [
        OfflinePaymentMethod::class => ['method_name' => 'Bank', 'method_fields' => '[]', 'method_informations' => '[]', 'status' => 1],
        WithdrawalMethod::class => ['method_name' => 'Bank', 'method_fields' => '[]', 'is_active' => 1, 'is_default' => 1, 'vendor_status' => 1],
        AddFundBonusCategories::class => [
            'title' => 'Eid', 'bonus_type' => 'fixed', 'bonus_amount' => 5, 'min_add_money_amount' => 1, 'is_active' => 1,
            'start_date_time' => '2020-01-01 00:00:00', 'end_date_time' => '2036-01-01 00:00:00',
        ],
        DeliveryCountryCode::class => ['country_code' => 'BH'],
        DeliveryZipCode::class => ['zipcode' => '12345'],
        AnalyticScript::class => ['name' => 'Google', 'type' => 'google_analytics', 'script_id' => 'G-1', 'is_active' => 1],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildTheSettingsTables();
        $this->settingsMigration()->up();
        $this->runStaffScopeMigration();
        $this->insertStaffEmployee(self::OF_KUWAIT, ['business_settings', '3rd_party_setup', 'people']);
        $this->insertStaffEmployee(self::OF_TWO_MARKETS, ['business_settings', '3rd_party_setup', 'people']);
        $this->giveCountries(self::OF_KUWAIT, ['KW']);
        $this->giveCountries(self::OF_TWO_MARKETS, ['KW', 'AE']);
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::ROWS) as $model) {
            Schema::dropIfExists((new $model())->getTable());
        }
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{class-string}> */
    public static function settings(): array
    {
        $cases = [];
        foreach (array_keys(self::ROWS) as $model) {
            $cases[class_basename($model)] = [$model];
        }

        return $cases;
    }

    #[DataProvider('settings')]
    public function test_a_shopper_is_answered_the_rows_of_the_storefront_they_are_in(string $model): void
    {
        [$saudi, $kuwaiti] = $this->aRowOfEachMarket($model);

        $this->assertSame([$kuwaiti], $this->readIn($model, 'KW'));
        $this->assertSame([$saudi], $this->readIn($model, 'SA'), 'a row that names no market is the default storefront\'s');
        $this->assertSame([], $this->readIn($model, 'AE'), 'and is nobody else\'s: a market without a row has none');
    }

    #[DataProvider('settings')]
    public function test_with_one_shop_every_row_is_read_as_it_always_was(string $model): void
    {
        $rows = $this->aRowOfEachMarket($model);
        config(['gcc.storefronts.enabled' => false]);

        $this->assertSame($rows, $model::query()->orderBy('id')->pluck('id')->all());
        $this->assertArrayNotHasKey('storefront_country', $model::query()->first()->toArray(), 'an app is not answered a field it never was');
    }

    /** Between the new code and its migration no row can name a market: they are all the default storefront's, and no other is shown one. */
    #[DataProvider('settings')]
    public function test_before_the_migration_the_rows_are_the_default_storefronts(string $model): void
    {
        $this->settingsMigration()->down();
        $id = DB::table((new $model())->getTable())->insertGetId(self::ROWS[$model]);

        $this->assertSame([$id], $this->readIn($model, 'SA'));
        $this->assertSame([], $this->readIn($model, 'KW'));
    }

    #[DataProvider('settings')]
    public function test_an_employee_of_one_market_neither_sees_nor_changes_anothers_row(string $model): void
    {
        [$saudi, $kuwaiti] = $this->aRowOfEachMarket($model);
        $before = DB::table((new $model())->getTable())->where('id', $saudi)->first();

        $this->signInAsStaff(self::OF_KUWAIT);

        $this->assertSame([$kuwaiti], $model::query()->pluck('id')->all());
        $this->assertNull($model::query()->find($saudi));
        $this->assertSame(0, $model::query()->where('id', $saudi)->update(['updated_at' => now()]));
        $this->assertSame(0, $model::query()->where('id', $saudi)->delete());
        $this->assertEquals($before, DB::table((new $model())->getTable())->where('id', $saudi)->first());

        $this->signInAsStaff(self::MASTER);
        $this->assertSame([$saudi, $kuwaiti], $model::query()->orderBy('id')->pluck('id')->all(), 'somebody kept to no market sees them all');
    }

    /** @return array<string, array{class-string, string, array<string, mixed>}> the model, the address of its form and what the form sends */
    public static function forms(): array
    {
        $fields = ['field_type' => ['string'], 'field_name' => ['iban'], 'placeholder_text' => ['IBAN'], 'vendor_status' => 1];

        return [
            'a withdrawal method' => [WithdrawalMethod::class, '/admin/third-party/withdraw-method/add', ['method_name' => 'Kuwaiti bank'] + $fields],
            'a top-up bonus' => [AddFundBonusCategories::class, '/admin/customer/wallet/bonus-setup', [
                'title' => 'Eid', 'bonus_type' => 'fixed', 'bonus_amount' => 2, 'min_add_money_amount' => 10, 'max_bonus_amount' => 0,
                'start_date_time' => '2026-01-01', 'end_date_time' => '2036-01-01',
            ]],
            'a delivery country' => [DeliveryCountryCode::class, '/admin/business-settings/delivery-zone/add-delivery-country', ['country_code' => ['QA']]],
            'a delivery post code' => [DeliveryZipCode::class, '/admin/business-settings/delivery-zone/add-zip-code', ['zipcode' => '70000']],
            'a measuring script' => [AnalyticScript::class, '/admin/third-party/analytics-update', ['type' => 'meta_pixel', 'script_id' => '99', 'status' => 1]],
        ];
    }

    public function test_a_way_of_withdrawing_is_given_another_name_and_never_the_name_of_a_second_one(): void
    {
        $this->signInAsStaff(self::MASTER);
        $row = ['is_default' => 0, 'storefront_country' => 'KW'] + self::ROWS[WithdrawalMethod::class];
        $bank = DB::table('withdrawal_methods')->insertGetId(['method_name' => 'Bank'] + $row);
        $wallet = DB::table('withdrawal_methods')->insertGetId(['method_name' => 'Wallet'] + $row);
        $fields = ['field_type' => ['string'], 'field_name' => ['iban'], 'placeholder_text' => ['IBAN'], 'vendor_status' => 1];
        $names = fn (): array => DB::table('withdrawal_methods')->whereIn('id', [$bank, $wallet])->orderBy('id')->pluck('method_name')->all();

        $this->post('/admin/third-party/withdraw-method/update', ['id' => $bank, 'method_name' => 'Kuwaiti bank'] + $fields);
        $this->assertSame(['Kuwaiti bank', 'Wallet'], $names());

        $this->post('/admin/third-party/withdraw-method/update', ['id' => $bank, 'method_name' => 'Wallet'] + $fields);
        $this->assertSame(['Kuwaiti bank', 'Wallet'], $names());
    }

    #[DataProvider('forms')]
    public function test_an_employee_of_one_market_writes_for_it_without_being_asked(string $model, string $address, array $form): void
    {
        $this->signInAsStaff(self::OF_KUWAIT);
        $this->post($address, $form);

        $this->assertSame(['KW'], $this->marketsWritten($model));
    }

    #[DataProvider('forms')]
    public function test_nobody_writes_for_a_market_they_do_not_work_with(string $model, string $address, array $form): void
    {
        $this->signInAsStaff(self::OF_KUWAIT);
        $this->assertRefused($this->postJson($address, $form + ['storefront_country' => 'SA']));

        $this->signInAsStaff(self::OF_TWO_MARKETS);
        $this->assertRefused($this->postJson($address, $form));
        $this->assertSame([], $this->marketsWritten($model), 'a row that names no market would be Saudi Arabia\'s, which is not theirs');

        $this->postJson($address, $form + ['storefront_country' => 'AE']);
        $this->assertSame(['AE'], $this->marketsWritten($model));
    }

    #[DataProvider('forms')]
    public function test_somebody_who_works_with_every_market_names_one_or_writes_the_default_storefronts(string $model, string $address, array $form): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->post($address, $form);
        $this->post($address, $form + ['storefront_country' => 'KW']);

        $this->assertSame([null, 'KW'], $this->marketsWritten($model), 'the same row may be there once for each market');
    }

    #[DataProvider('forms')]
    public function test_with_one_shop_a_form_writes_what_it_always_wrote(string $model, string $address, array $form): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $this->signInAsStaff(self::MASTER);
        $this->post($address, $form);
        $this->assertSame([null], $this->marketsWritten($model));

        $this->assertRefused($this->postJson($address, $form + ['storefront_country' => 'KW']));
        $this->assertSame([null], $this->marketsWritten($model), 'a market is not written for a shop that has one');
    }

    /** Offline methods say which account money is sent to. A restricted employee is kept off their screens altogether, so the operator names the market. */
    public function test_an_offline_method_is_written_for_the_market_it_names_and_offered_there_alone(): void
    {
        $this->signInAsStaff(self::MASTER);
        $this->post('/admin/third-party/offline-payment-method/add', [
            'method_name' => 'Kuwaiti bank', 'input_name' => ['iban'], 'input_data' => ['KW00'],
            'customer_input' => ['reference'], 'customer_placeholder' => ['reference'], 'storefront_country' => 'KW',
        ]);
        $this->assertSame(['KW'], $this->marketsWritten(OfflinePaymentMethod::class));
        DB::table('offline_payment_methods')->update(['status' => 1]);
        $id = DB::table('offline_payment_methods')->value('id');
        auth('admin')->logout();

        $this->enter('KW');
        $this->assertNotNull(app(OfferedOfflinePaymentMethod::class)->offered($id));
        $this->enter('SA');
        $this->assertNull(app(OfferedOfflinePaymentMethod::class)->offered($id), 'a shopper of Saudi Arabia cannot name the account of the Kuwaiti company');
    }

    /** One method is offered first in each market: making it so takes the mark from the others of that market and from no other. */
    public function test_the_first_method_of_one_market_leaves_the_first_of_another(): void
    {
        [$saudi, $kuwaiti] = $this->aRowOfEachMarket(WithdrawalMethod::class);
        $second = DB::table('withdrawal_methods')->insertGetId(['method_name' => 'Wallet', 'is_default' => 0, 'storefront_country' => 'KW'] + self::ROWS[WithdrawalMethod::class]);

        $this->signInAsStaff(self::MASTER);
        $this->post('/admin/third-party/withdraw-method/default-status-update', ['id' => $second]);

        $this->assertSame([$saudi => 1, $kuwaiti => 0, $second => 1], DB::table('withdrawal_methods')->orderBy('id')->pluck('is_default', 'id')->all());
    }

    /** A bonus is typed, kept and given in the money of its own market. */
    public function test_a_bonus_is_in_the_money_of_its_market(): void
    {
        $this->sellInOwnMoney();
        $this->signInAsStaff(self::MASTER);
        $form = ['title' => 'Eid', 'bonus_type' => 'fixed', 'max_bonus_amount' => 0, 'start_date_time' => '2020-01-01', 'end_date_time' => '2036-01-01'];
        $this->post('/admin/customer/wallet/bonus-setup', $form + ['bonus_amount' => 37.5, 'min_add_money_amount' => 375]);
        $this->post('/admin/customer/wallet/bonus-setup', $form + ['bonus_amount' => 2, 'min_add_money_amount' => 10, 'storefront_country' => 'KW']);
        DB::table('add_fund_bonus_categories')->update(['is_active' => 1]);
        auth('admin')->logout();

        $this->assertEquals([10, 2], DB::table('add_fund_bonus_categories')->orderBy('id')->pluck('bonus_amount')->all(), 'riyals are kept in the platform\'s unit, dinars as they were typed');
        $given = static fn (string $market, float $amount): float => withinTheMarketOf(market: $market, callback: static fn (): float => (float) Helpers::add_fund_to_wallet_bonus($amount));
        $this->assertSame(2.0, $given('KW', 10.0));
        $this->assertSame(0.0, $given('KW', 9.0));
        $this->assertSame(0.0, $given('AE', 5000.0), 'a market that has no bonus of its own gives none');
        $this->assertSame(10.0, (float) Helpers::add_fund_to_wallet_bonus(100), 'and the default storefront gives its own alone');
    }

    /** The scripts of a page are kept in the cache of the storefront they are of. */
    public function test_a_page_carries_the_scripts_of_its_own_storefront(): void
    {
        DB::table('analytic_scripts')->insert([['script_id' => 'G-SA', 'storefront_country' => null] + self::ROWS[AnalyticScript::class], ['script_id' => 'G-KW', 'storefront_country' => 'KW'] + self::ROWS[AnalyticScript::class]]);

        foreach (['SA' => 'G-SA', 'KW' => 'G-KW', 'AE' => null] as $market => $script) {
            $this->enter($market);
            $this->assertSame($script, $this->cacheActiveAnalyticScript()->first()?->script_id, $market);
        }

        DB::table('analytic_scripts')->update(['script_id' => 'G-NEW']);
        cacheRemoveByType(type: 'analytic_script');
        $this->enter('KW');
        $this->assertSame('G-NEW', $this->cacheActiveAnalyticScript()->first()?->script_id, 'a change is seen in every storefront');
    }

    /** @return array<string, array{0: class-string, 1: string, 2?: string}> */
    public static function pages(): array
    {
        return [
<<<<<<< HEAD
            'withdrawal methods' => [WithdrawalMethod::class, '/admin/third-party/withdraw-method/list', 'class="k-market-mark"'],
            'top-up bonuses' => [AddFundBonusCategories::class, '/admin/customer/wallet/bonus-setup'],
            'delivery restriction' => [DeliveryCountryCode::class, '/admin/business-settings/delivery-zone'],
            'measuring scripts' => [AnalyticScript::class, '/admin/third-party/analytics-index'],
            'offline methods' => [OfflinePaymentMethod::class, '/admin/third-party/offline-payment-method/index', 'class="k-market-mark"'],
=======
            'withdrawal methods' => [WithdrawalMethod::class, '/admin/third-party/withdraw-method/list', 'Kuwait (KWD)'],
            'top-up bonuses' => [AddFundBonusCategories::class, '/admin/customer/wallet/bonus-setup'],
            'delivery restriction' => [DeliveryCountryCode::class, '/admin/business-settings/delivery-zone'],
            'measuring scripts' => [AnalyticScript::class, '/admin/third-party/analytics-index'],
            'offline methods' => [OfflinePaymentMethod::class, '/admin/third-party/offline-payment-method/index', 'Kuwait (KWD)'],
>>>>>>> claude/premium-ui
            'a new offline method' => [OfflinePaymentMethod::class, '/admin/third-party/offline-payment-method/add'],
            'a new withdrawal method' => [WithdrawalMethod::class, '/admin/third-party/withdraw-method/add'],
        ];
    }

    /** The real pages are drawn: a market is named on them while there is more than one shop, and nothing is said of one while there is one. */
    #[DataProvider('pages')]
    public function test_a_page_says_whose_its_rows_are_only_where_there_is_more_than_one_shop(string $model, string $address, string $says = 'name="storefront_country"'): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->sellInOwnMoney();
        $this->aRowOfEachMarket($model);
        $this->signInAsStaff(self::MASTER);

        $this->get($address)->assertOk()->assertSee($says, false);

        config(['gcc.storefronts.enabled' => false]);
        $this->get($address)->assertOk()->assertDontSee($says, false);
    }

    public function test_the_migration_keeps_every_row_and_will_not_be_undone_over_a_market(): void
    {
        [$saudi, $kuwaiti] = $this->aRowOfEachMarket(WithdrawalMethod::class);
        $this->settingsMigration()->up();
        $this->assertSame([$saudi, $kuwaiti], DB::table('withdrawal_methods')->orderBy('id')->pluck('id')->all());

        try {
            $this->settingsMigration()->down();
            $this->fail('the Kuwaiti company\'s bank would have become everybody\'s');
        } catch (RuntimeException) {
            $this->assertTrue(Schema::hasColumn('withdrawal_methods', 'storefront_country'));
        }

        DB::table('withdrawal_methods')->where('id', $kuwaiti)->delete();
        $this->settingsMigration()->down();
        $this->assertFalse(Schema::hasColumn('withdrawal_methods', 'storefront_country'));
        $this->assertSame([$saudi], DB::table('withdrawal_methods')->pluck('id')->all());
    }

    /** @return array{0: int, 1: int} the Saudi row, which names no market, and the Kuwaiti */
    private function aRowOfEachMarket(string $model): array
    {
        $table = (new $model())->getTable();

        return [
            DB::table($table)->insertGetId(self::ROWS[$model] + ['storefront_country' => null]),
            DB::table($table)->insertGetId(self::ROWS[$model] + ['storefront_country' => 'KW']),
        ];
    }

    /** @return list<int> */
    private function readIn(string $model, string $market): array
    {
        $this->enter($market);

        return $model::query()->orderBy('id')->pluck('id')->all();
    }

    private function enter(string $market): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $market));
    }

    /** @return list<string|null> */
    private function marketsWritten(string $model): array
    {
        return DB::table((new $model())->getTable())->orderBy('id')->pluck('storefront_country')->all();
    }

    private function assertRefused(TestResponse $response): void
    {
        $this->assertContains($response->status(), [403, 422], (string) $response->getContent());
        $this->assertStringContainsString(translate('choose_one_of_the_markets_you_work_with'), json_encode($response->json(), JSON_UNESCAPED_UNICODE));
    }

    /** The platform keeps dollars and shows riyals at 3.75; Kuwait and the Emirates sell in their own money. */
    private function sellInOwnMoney(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('symbol');
            $table->string('code');
            $table->string('exchange_rate');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        foreach (['SAR' => '3.75', 'USD' => '1', 'KWD' => '0.31', 'AED' => '3.67'] as $code => $rate) {
            DB::table('currencies')->insert(['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => $rate]);
        }
        DB::table('business_settings')->whereIn('type', ['currency_model', 'system_default_currency', 'decimal_point_settings'])->delete();
        DB::table('business_settings')->insert([
            ['type' => 'currency_model', 'value' => MULTI_CURRENCY], ['type' => 'system_default_currency', 'value' => '1'], ['type' => 'decimal_point_settings', 'value' => '2'],
        ]);
        Cache::flush();
        clearWebConfigCacheKeys();
        config(['gcc.storefronts.currency.enabled' => true]);
    }

    private function buildTheSettingsTables(): void
    {
        foreach (array_keys(self::ROWS) as $model) {
            Schema::dropIfExists((new $model())->getTable());
        }
        Schema::create('offline_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('method_name');
            $table->text('method_fields');
            $table->text('method_informations');
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
        });
        Schema::create('withdrawal_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('method_name');
            $table->text('method_fields');
            $table->tinyInteger('is_default')->default(0);
            $table->tinyInteger('is_active')->default(1);
            $table->tinyInteger('vendor_status')->default(1);
            $table->tinyInteger('customer_status')->default(0);
            $table->timestamps();
        });
        Schema::create('add_fund_bonus_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('bonus_type', 50);
            $table->decimal('bonus_amount', 40, 20)->default(0);
            $table->decimal('min_add_money_amount', 40, 20)->default(0);
            $table->decimal('max_bonus_amount', 40, 20)->nullable()->default(0);
            $table->dateTime('start_date_time')->nullable();
            $table->dateTime('end_date_time')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });
        Schema::create('delivery_country_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('country_code');
            $table->timestamps();
        });
        Schema::create('delivery_zip_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('zipcode');
            $table->timestamps();
        });
        Schema::create('analytic_scripts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('type')->nullable();
            $table->text('script_id')->nullable();
            $table->longText('script')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });
    }

    private function settingsMigration(): object
    {
        return require database_path('migrations/' . self::MIGRATION);
    }
}

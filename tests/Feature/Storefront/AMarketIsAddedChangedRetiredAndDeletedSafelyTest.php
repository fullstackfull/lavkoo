<?php

namespace Tests\Feature\Storefront;

use App\Models\Market;
use App\Services\Markets\MarketHistory;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\TestCase;

/** What the writer of the register does and what it refuses, each act with its audit line. */
class AMarketIsAddedChangedRetiredAndDeletedSafelyTest extends TestCase
{
    use ActivatesStorefront;
    use BuildsTheRegisterOfMarkets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true]);
    }

    public function test_adding_a_market_writes_its_row_and_its_line_and_opens_nothing(): void
    {
        $this->addMarket($this->egypt());

        $this->assertSame(StorefrontLifecycle::DRAFT, app(StorefrontLifecycle::class)->statusOf('EG')['state']);
        $this->assertFalse(StorefrontResolver::fromConfig()->servesStorefront('EG'));
        $line = DB::table('audit_logs')->where('action', 'storefront.market.added')->sole();
        $this->assertSame('EGP', json_decode(json: $line->after, associative: true)['currency']);
        $this->assertStringContainsString(self::REGISTRAR, $line->context);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function whatIsRefused(): array
    {
        return [
            'a market of the configuration' => [['code' => 'KW', 'country' => 'KW'], 'a market the configuration describes'],
            'a code no country has' => [['code' => 'ZZ', 'country' => 'ZZ'], 'not the ISO 3166-1 code of a country'],
            'a small code' => [['code' => 'eg'], 'two capital letters'],
            'the shop of one country under the code of another' => [['code' => 'MA'], 'has the code of its country'],
            'a path that is taken' => [['path' => 'kw'], 'the path of KW'],
            'a path the platform uses' => [['path' => 'eg-Admin'], 'two small letters'],
            'a currency with other decimals' => [['currency' => 'KWD'], 'one currency has one count'],
            'four decimals' => [['decimals' => 4], 'two or of three decimals'],
            'an offset for a time zone' => [['timezone' => '+02:00'], 'IANA'],
            'a clock that never moves' => [['timezone' => 'UTC'], 'IANA'],
            'a language that is not installed' => [['languages' => ['sa', 'fr']], 'no language fr'],
            'a first language it does not present' => [['default_language' => 'en', 'languages' => ['sa']], 'one of the languages it presents'],
            'the dialling code of another market' => [['phone' => ['country_code' => '965', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null]], 'the code of KW'],
            'a pattern that is none' => [['postal_code_pattern' => '\d{5}'], 'postal code pattern'],
            'a pattern that does not compile' => [['postal_code_pattern' => '/^(\d{5}$/'], 'postal code pattern'],
            'no name' => [['name' => ' '], 'has a name'],
        ];
    }

    /** @param array<string, mixed> $typed */
    #[DataProvider('whatIsRefused')]
    public function test_a_market_that_could_not_be_told_apart_or_kept_is_refused(array $typed, string $because): void
    {
        $this->assertRefused($because, fn () => $this->addMarket([...$this->egypt(), ...$typed]));

        $this->assertSame(0, Market::query()->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_nothing_is_written_while_the_register_is_off_or_by_a_tool(): void
    {
        $this->assertRefused('not by a tool', fn () => app(MarketRegisterWriter::class)->add(attributes: $this->egypt(), by: 'deploy bot'));

        config([MarketRegister::SWITCH => false]);
        $this->assertRefused('GCC_DYNAMIC_MARKETS', fn () => $this->addMarket($this->egypt()));
    }

    public function test_a_second_shop_needs_the_shop_of_its_country_and_its_currency(): void
    {
        $this->assertRefused('no storefront of its own', fn () => $this->addMarket($this->wholesaleShopInEgypt()));

        $this->addMarket($this->egypt());
        $this->assertRefused('trades in the currency of EG', fn () => $this->addMarket([...$this->wholesaleShopInEgypt(), 'currency' => 'SAR']));
        $this->addMarket($this->wholesaleShopInEgypt());

        $this->assertSame('EG', StorefrontResolver::fromConfig()->countryOf('XE'));
    }

    public function test_the_currency_can_be_put_right_until_something_names_the_market_and_not_after(): void
    {
        $this->addMarket([...$this->egypt(), 'currency' => 'EGX']);
        $this->writer()->change(code: 'EG', changes: ['currency' => 'EGP'], by: self::REGISTRAR);
        $this->assertSame('EGP', StorefrontResolver::fromConfig()->currencyOf('EG'));

        $this->somethingNames('EG');

        foreach ([['currency' => 'USD'], ['path' => 'eg-new'], ['decimals' => 3], ['phone' => [...$this->egypt()['phone'], 'country_code' => '21']]] as $changes) {
            $this->assertRefused('named by records already', fn () => $this->writer()->change(code: 'EG', changes: $changes, by: self::REGISTRAR));
        }
        $this->writer()->change(code: 'EG', changes: ['timezone' => 'Asia/Amman', 'phone' => [...$this->egypt()['phone'], 'pattern' => '/^1\d{9}$/']], by: self::REGISTRAR);
        $this->assertSame('Asia/Amman', config('gcc.storefronts.countries.EG.timezone'));
        $this->assertSame('EGP', StorefrontResolver::fromConfig()->currencyOf('EG'));
    }

    public function test_the_code_is_never_changed(): void
    {
        $this->addMarket($this->egypt());

        $this->assertRefused('never changed', fn () => $this->writer()->change(code: 'EG', changes: ['code' => 'JO', 'country' => 'JO'], by: self::REGISTRAR));
    }

    public function test_a_market_of_the_configuration_gets_its_row_with_its_first_change_and_keeps_its_identity(): void
    {
        $this->writer()->change(code: 'KW', changes: ['name' => 'State of Kuwait'], by: self::REGISTRAR);

        $this->assertSame('State of Kuwait', config('gcc.storefronts.countries.KW.name'));
        foreach ([['currency' => 'USD', 'decimals' => 2], ['path' => 'kuwait'], ['phone' => ['country_code' => '1', 'national_length' => 8, 'trunk_zero' => false, 'pattern' => null]]] as $changes) {
            $this->assertRefused('described by the configuration', fn () => $this->writer()->change(code: 'KW', changes: $changes, by: self::REGISTRAR));
        }
        $this->artisan('gcc:markets:compare')->assertSuccessful();
    }

    public function test_a_retired_market_keeps_its_currency_and_its_record_and_nobody_reaches_or_opens_it(): void
    {
        $this->addMarket($this->egypt());
        $this->activateStorefrontFor('EG');
        $this->assertTrue(StorefrontResolver::fromConfig()->servesStorefront('EG'));
        $this->assertRefused('pause it before', fn () => $this->retire('EG'));

        app(StorefrontLifecycle::class)->pause(country: 'EG', mode: StorefrontLifecycle::BROWSE_ONLY, by: self::REGISTRAR, reason: 'Leaving the country');
        $this->assertTrue(StorefrontResolver::fromConfig()->servesStorefront('EG'), 'a paused market is shown');
        $this->retire('EG');

        $resolver = StorefrontResolver::fromConfig();
        $this->assertFalse($resolver->servesStorefront('EG'));
        $this->assertSame('EGP', $resolver->contextOfRecordedCountry('EG')->currency, 'an order of the market is still read in its own money');
        $this->assertSame([], app(StorefrontLifecycle::class)->apiPause());
        $this->assertRefused('retired market', fn () => app(StorefrontLifecycle::class)->resume(country: 'EG', by: self::REGISTRAR, reason: 'Again'));
        $this->assertRefused('is retired', fn () => $this->writer()->change(code: 'EG', changes: ['name' => 'Egypt again'], by: self::REGISTRAR));
        $this->assertRefused('is retired', fn () => $this->addMarket($this->wholesaleShopInEgypt()));

        $this->writer()->restore(code: 'EG', by: self::REGISTRAR, reason: 'Coming back');
        $this->assertSame(StorefrontLifecycle::PAUSED, app(StorefrontLifecycle::class)->statusOf('EG')['state'], 'taking it back opens nothing');
        $this->assertSame(['added', 'retired', 'restored'], DB::table('audit_logs')->where('action', 'like', 'storefront.market.%')->orderBy('id')->pluck('action')->map(static fn (string $action): string => substr($action, 18))->all());
    }

    public function test_the_markets_everything_falls_back_to_are_not_retired(): void
    {
        $this->assertRefused('the market the platform started in', fn () => $this->retire('SA'));

        config(['gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.landing_country' => 'KW']);
        $this->assertRefused('served first', fn () => $this->retire('KW'));

        config(['gcc.storefronts.landing_country' => null]);
        $this->assertRefused('opened by the configuration', fn () => $this->retire('KW'));

        $this->addMarket($this->egypt());
        $this->addMarket($this->wholesaleShopInEgypt());
        $this->assertRefused('XE stands in EG', fn () => $this->retire('EG'));
    }

    public function test_a_market_nothing_ever_named_is_deleted_and_its_trail_stays(): void
    {
        $this->addMarket($this->egypt());
        $this->writer()->change(code: 'EG', changes: ['name' => 'Egypt by mistake'], by: self::REGISTRAR);

        $this->writer()->delete(code: 'EG', by: self::REGISTRAR, reason: 'Added by mistake');

        $this->assertSame(0, Market::query()->count());
        $this->assertNotContains('EG', StorefrontResolver::fromConfig()->configuredCountries());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'storefront.market.deleted')->count());
    }

    /** @return array<string, array{callable(): mixed, string}> */
    public static function whatNamesAMarket(): array
    {
        return [
            'an order' => [static fn () => self::rowOf('orders', static fn (Blueprint $table) => $table->string('storefront_country')->nullable(), ['storefront_country' => 'EG']), 'orders.storefront_country'],
            'a balance' => [static fn () => self::rowOf('customer_market_wallet_accounts', static fn (Blueprint $table) => $table->string('market'), ['market' => 'EG']), 'customer_market_wallet_accounts.market'],
            'a company' => [static fn () => self::rowOf('legal_entities', static fn (Blueprint $table) => $table->string('country'), ['country' => 'EG']), 'legal_entities.country'],
            'a list of markets' => [static fn () => self::rowOf('campaigns_of_a_table_nobody_knows', static fn (Blueprint $table) => $table->text('shown_in_countries'), ['shown_in_countries' => '["SA","EG"]']), 'campaigns_of_a_table_nobody_knows.shown_in_countries'],
            'a decision about it' => [static fn () => DB::table('business_settings')->insert(['type' => 'storefront_lifecycle_eg', 'value' => '{"state":"ready"}']), 'business_settings'],
            'a setting that names it' => [static fn () => DB::table('business_settings')->insert(['type' => 'storefront_of_the_day', 'value' => '{"country":"EG"}']), 'business_settings'],
            'a line of the trail about anything else' => [static fn () => DB::table('audit_logs')->insert(['action' => 'storefront.lifecycle.ready', 'subject_type' => 'storefront', 'subject_id' => 'EG', 'created_at' => now()]), 'audit_logs.subject_id'],
        ];
    }

    #[DataProvider('whatNamesAMarket')]
    public function test_a_market_that_any_table_names_is_not_deleted_and_the_table_is_named(callable $name, string $where): void
    {
        $this->addMarket($this->egypt());
        $name();

        $this->assertRefused($where, fn () => $this->writer()->delete(code: 'EG', by: self::REGISTRAR, reason: 'Added by mistake'));
        $this->assertSame(1, Market::query()->count());
    }

    public function test_the_history_of_a_market_is_its_own(): void
    {
        $this->addMarket($this->egypt());
        self::rowOf('orders', static fn (Blueprint $table) => $table->string('storefront_country')->nullable(), ['storefront_country' => 'KW']);
        DB::table('business_settings')->insert([['type' => 'storefront_lifecycle_kw', 'value' => '{}'], ['type' => 'the_vat_of_an_egg', 'value' => '{"a":"EGP"}'], ['type' => 'something_veg', 'value' => '1']]);

        $this->assertSame([], app(MarketHistory::class)->of('EG'));

        $this->addMarket($this->wholesaleShopInEgypt());
        $this->assertSame(['markets.country' => 1], app(MarketHistory::class)->of('EG'));
        $this->assertRefused('markets.country', fn () => $this->writer()->delete(code: 'EG', by: self::REGISTRAR, reason: 'Added by mistake'));
    }

    public function test_a_market_of_the_configuration_is_never_deleted(): void
    {
        $this->artisan('gcc:markets:import', ['--apply' => true, '--by' => self::REGISTRAR])->assertSuccessful();

        $this->assertRefused('never deleted', fn () => $this->writer()->delete(code: 'OM', by: self::REGISTRAR, reason: 'Not needed'));
    }

    public function test_the_import_is_dry_unless_it_is_applied_and_once_is_enough(): void
    {
        $this->artisan('gcc:markets:import')->expectsOutputToContain('Dry run')->assertSuccessful();
        $this->assertSame(0, Market::query()->count());
        $this->artisan('gcc:markets:import', ['--apply' => true])->expectsOutputToContain('Say who')->assertFailed();

        $this->artisan('gcc:markets:import', ['--apply' => true, '--by' => self::REGISTRAR])->assertSuccessful();
        $rows = Market::query()->get()->toArray();
        $this->artisan('gcc:markets:import', ['--apply' => true, '--by' => 'Somebody else'])->assertSuccessful();
        $this->assertSame($rows, Market::query()->get()->toArray());
    }

    private function writer(): MarketRegisterWriter
    {
        return app(MarketRegisterWriter::class);
    }

    private function retire(string $code): Market
    {
        return $this->writer()->retire(code: $code, by: self::REGISTRAR, reason: 'Leaving the country');
    }

    private function somethingNames(string $code): void
    {
        self::rowOf('orders', static fn (Blueprint $table) => $table->string('storefront_country')->nullable(), ['storefront_country' => $code]);
    }

    /** @param array<string, string> $row */
    private static function rowOf(string $table, Closure $columns, array $row): void
    {
        if (!Schema::hasTable($table)) {
            Schema::create($table, static function (Blueprint $blueprint) use ($columns): void {
                $blueprint->id();
                $columns($blueprint);
            });
            app()->terminating(static fn () => Schema::dropIfExists($table));
        }

        DB::table($table)->insert($row);
    }

    private function assertRefused(string $because, callable $act): void
    {
        try {
            $act();
        } catch (InvalidArgumentException $refusal) {
            $this->assertStringContainsString($because, $refusal->getMessage());

            return;
        }

        $this->fail("nothing refused it, and it should have been refused because: {$because}");
    }
}

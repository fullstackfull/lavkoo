<?php

namespace Tests\Feature\Storefront;

use App\Models\Market;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\Markets\MarketRegister;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Storefront\MarketLanguage;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\TestCase;

/**
 * There is one source of markets. The register is laid into the configuration keys every reader already reads, so a market that was added is answered by the
 * same readers as the six, and with the switch off, or before the migration, the configuration is the file's and nothing was asked of the database.
 */
class TheRegisterOfMarketsIsLaidIntoTheConfigurationTest extends TestCase
{
    use BuildsTheRegisterOfMarkets;

    private const READ_BY_EVERYBODY = [
        'gcc.storefronts.countries', 'gcc.storefronts.currency', 'gcc.storefronts.phone', 'gcc.storefronts.postal_code', 'gcc.storefronts.language',
        'gcc.storefronts.market_accounts', 'gcc.payments', 'address',
    ];

    /** @var array<string, mixed> */
    private array $asTheFileHasIt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->asTheFileHasIt = $this->configuration();
        $this->buildTheRegisterOfMarkets();
    }

    public function test_the_switch_ships_off(): void
    {
        $this->assertFalse((require config_path('gcc.php'))['storefronts']['register']['enabled']);
    }

    public function test_with_the_switch_off_nothing_is_read_and_the_configuration_is_the_files(): void
    {
        $this->addMarket($this->egypt());
        config([MarketRegister::SWITCH => false]);

        DB::enableQueryLog();
        app(MarketRegister::class)->applyToConfig();
        app(MarketRegister::class)->applyToConfig();

        // The first of the two takes out what the test itself laid; neither asks the database.
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($this->asTheFileHasIt, $this->configuration());
        $this->assertNotContains('EG', StorefrontResolver::fromConfig()->configuredCountries());
    }

    public function test_before_its_migration_the_register_is_empty_and_nothing_fails(): void
    {
        Schema::drop('markets');

        app(MarketRegister::class)->applyToConfig();

        $this->assertSame($this->asTheFileHasIt, $this->configuration());
    }

    public function test_the_migration_is_repeatable_seeds_nothing_and_never_drops_a_market(): void
    {
        $migration = require base_path('database/migrations/2027_03_23_100000_create_markets_table.php');
        $migration->up();
        $this->assertSame(0, Market::query()->count());

        $this->addMarket($this->egypt());
        try {
            $migration->down();
            $this->fail('the table was dropped with a market in it');
        } catch (RuntimeException) {
            $this->assertSame(1, Market::query()->count());
        }

        DB::table('markets')->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('markets'));
        $migration->down();
    }

    public function test_an_empty_register_and_one_that_holds_the_shipped_markets_change_nothing(): void
    {
        app(MarketRegister::class)->applyToConfig();
        $this->assertSame($this->asTheFileHasIt, $this->configuration());

        $this->artisan('gcc:markets:import', ['--apply' => true, '--by' => self::REGISTRAR])->assertSuccessful();

        $this->assertSame(count($this->asTheFileHasIt['gcc.storefronts.countries']), Market::query()->count());
        app(MarketRegister::class)->applyToConfig();
        $this->assertSame($this->asTheFileHasIt, $this->configuration());
    }

    public function test_a_market_that_is_added_is_answered_by_the_readers_of_the_six_and_starts_closed(): void
    {
        $this->addMarket($this->egypt());
        $this->addMarket($this->jordan());
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true]);
        $resolver = StorefrontResolver::fromConfig();
        $money = app(StorefrontCurrency::class);

        $this->assertSame(['EGP', 'JOD'], [$resolver->currencyOf('EG'), $resolver->currencyOf('JO')]);
        $this->assertSame([2, 3], [$money->decimalsOf('EGP'), $money->decimalsOf('JOD')]);
        $this->assertSame(['20', '962'], [MarketPhone::diallingCodeOf('EG'), MarketPhone::diallingCodeOf('JO')]);
        $this->assertSame('01012345678', MarketPhone::nationalNumberFor('EG', '+20 101 234 5678'));
        $this->assertNull(MarketPhone::nationalNumberFor('JO', '+962 6 1234 5678'), 'a number that is no mobile number of Jordan');
        $this->assertSame('/^\d{5}$/', MarketPostalCode::patternOf('EG'));
        $this->assertSame(['sa', ['sa', 'en']], [MarketLanguage::of('EG'), MarketLanguage::listOf('EG')]);
        $this->assertSame([false, false], [$resolver->servesStorefront('EG'), $resolver->servesStorefront('JO')]);
        $this->assertSame($this->asTheFileHasIt['gcc.storefronts.countries'], array_diff_key(config('gcc.storefronts.countries'), ['EG' => 1, 'JO' => 1]));
    }

    public function test_the_time_of_a_market_moves_with_its_clock_and_not_by_a_fixed_offset(): void
    {
        $this->addMarket($this->egypt());
        $zone = config('gcc.storefronts.countries.EG.timezone');

        $this->assertSame('08:00', Carbon::parse('2027-01-15 10:00', $zone)->utc()->format('H:i'));
        $this->assertSame('07:00', Carbon::parse('2027-07-15 10:00', $zone)->utc()->format('H:i'), 'in summer Cairo is three hours ahead');
        $this->assertSame('07:00', Carbon::parse('2027-07-15 10:00', config('gcc.storefronts.countries.SA.timezone'))->utc()->format('H:i'));
        $this->assertSame('07:00', Carbon::parse('2027-01-15 10:00', config('gcc.storefronts.countries.SA.timezone'))->utc()->format('H:i'));
    }

    public function test_a_second_shop_stands_in_the_country_it_names_and_shares_what_belongs_to_the_country(): void
    {
        $this->addMarket($this->egypt());
        $this->addMarket($this->wholesaleShopInEgypt());

        $this->assertSame('EG', StorefrontCountry::of('XE'));
        $this->assertSame(['EG', 'XE'], StorefrontCountry::storefrontsIn('EG'));
        $this->assertSame('20', MarketPhone::diallingCodeOf('XE'));
        $this->assertArrayNotHasKey('XE', config('gcc.storefronts.phone'));
    }

    public function test_no_gateway_is_taken_to_serve_a_new_country_because_it_serves_another(): void
    {
        $this->addMarket($this->egypt());
        $registry = app(GatewayCapabilityRegistry::class);

        foreach (array_keys(config('gcc.payments.capabilities.gateways')) as $gateway) {
            $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $registry->refusalFor(gateway: $gateway, country: 'EG', currency: 'EGP'), $gateway);
        }
        $this->assertSame(GatewayCapabilityRegistry::NOT_LISTED, $registry->refusalFor(gateway: 'a_gateway_nobody_listed', country: 'EG'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function whatARowMayNotMoveOnAShippedMarket(): array
    {
        return [
            'its currency' => [['currency' => 'USD', 'decimals' => 2]],
            'its path' => [['path' => 'kuwait']],
            'its country' => [['country' => 'SA']],
            'its dialling code' => [['phone' => '{"country_code":"1","national_length":8,"trunk_zero":false,"pattern":null}']],
            'its decimals' => [['decimals' => 2]],
        ];
    }

    /** @param array<string, mixed> $typed */
    #[DataProvider('whatARowMayNotMoveOnAShippedMarket')]
    public function test_a_row_that_contradicts_the_configuration_is_not_what_is_read_and_is_said(array $typed): void
    {
        $this->artisan('gcc:markets:import', ['--apply' => true, '--by' => self::REGISTRAR])->assertSuccessful();
        $this->artisan('gcc:markets:compare')->assertSuccessful();

        DB::table('markets')->where('code', 'KW')->update($typed);
        app(MarketRegister::class)->applyToConfig();

        $this->assertSame($this->asTheFileHasIt, $this->configuration());
        $this->artisan('gcc:markets:compare')->expectsOutputToContain('CONTRADICTION')->assertFailed();
    }

    public function test_a_row_changes_the_name_the_clock_the_languages_and_the_patterns_of_a_shipped_market_and_the_switch_takes_them_back(): void
    {
        $this->artisan('gcc:markets:import', ['--apply' => true, '--by' => self::REGISTRAR])->assertSuccessful();
        DB::table('markets')->where('code', 'KW')->update(['name' => 'State of Kuwait', 'timezone' => 'Asia/Riyadh', 'default_language' => 'en', 'postal_code_pattern' => '/^\d{4}$/']);
        app(MarketRegister::class)->applyToConfig();

        $this->assertSame(
            ['path' => 'kw', 'currency' => 'KWD', 'active' => false, 'name' => 'State of Kuwait', 'timezone' => 'Asia/Riyadh'],
            config('gcc.storefronts.countries.KW'),
        );
        $this->assertSame('/^\d{4}$/', MarketPostalCode::patternOf('KW'));
        $this->artisan('gcc:markets:compare')->expectsOutputToContain('the register is in force')->assertSuccessful();

        config([MarketRegister::SWITCH => false]);
        app(MarketRegister::class)->applyToConfig();
        $this->assertSame($this->asTheFileHasIt, $this->configuration());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function rowsThatContradictAnother(): array
    {
        return [
            'a path that is taken' => [['path' => 'kw']],
            'dinars of two decimals' => [['currency' => 'KWD', 'decimals' => 2]],
            'riyals of three decimals' => [['currency' => 'SAR', 'decimals' => 3]],
            'an offset for a time zone' => [['timezone' => '+02:00']],
            'a code no country has' => [['code' => 'ZZ', 'country' => 'ZZ']],
            'a second shop in a country without one' => [['code' => 'XB', 'country' => 'MA']],
            'a pattern that is none' => [['postal_code_pattern' => '/^(\d{5}$/']],
        ];
    }

    /** @param array<string, mixed> $typed */
    #[DataProvider('rowsThatContradictAnother')]
    public function test_a_row_somebody_typed_into_the_database_is_left_out_when_it_contradicts_what_is_in_force(array $typed): void
    {
        $this->addMarket($this->egypt());
        DB::table('markets')->where('code', 'EG')->update($typed);

        app(MarketRegister::class)->applyToConfig();

        $this->assertSame($this->asTheFileHasIt, $this->configuration());
    }

    /** `config:cache` writes down what a booted application holds, the laid markets with it. */
    public function test_a_configuration_that_was_cached_with_the_register_in_it_still_follows_the_register(): void
    {
        $this->addMarket($this->egypt());
        $cached = config()->all();
        $this->refreshTheConfigurationWith($cached);

        DB::table('markets')->delete();
        app(MarketRegister::class)->applyToConfig();

        $this->assertSame($this->asTheFileHasIt, $this->configuration());
    }

    public function test_a_worker_reads_the_register_again_before_each_job(): void
    {
        $this->addMarket($this->egypt());
        DB::table('markets')->where('code', 'EG')->update(['name' => 'Arab Republic of Egypt']);

        Event::dispatch(new JobProcessing('sync', Mockery::mock(Job::class)->shouldIgnoreMissing()));

        $this->assertSame('Arab Republic of Egypt', config('gcc.storefronts.countries.EG.name'));
    }

    /** @param array<string, mixed> $values */
    private function refreshTheConfigurationWith(array $values): void
    {
        foreach ($values as $key => $value) {
            config([$key => unserialize(serialize($value))]);
        }
    }

    /** @return array<string, mixed> */
    private function configuration(): array
    {
        return array_combine(self::READ_BY_EVERYBODY, array_map(config(...), self::READ_BY_EVERYBODY));
    }
}

<?php

namespace Tests\Feature\Address;

use App\Enums\Fulfillment\MappingStatus;
use App\Models\AddressCity;
use App\Models\Admin;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ProviderCitySyncRun;
use App\Services\Address\AddressImporter;
use App\Services\Fulfillment\ProviderCityCountry;
use App\Services\Fulfillment\ProviderCityMappingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\Fulfillment\FakeGulfAdapter;

/**
 * A courier of any of the six countries hands over its list of cities as a file; it is loaded for that country alone, a person approves each match, and
 * nothing of another country moves (m:686). The couriers and the lists here are invented: the real ones come from the couriers the company signs.
 */
class ACouriersCityListIsLoadedForOneCountryTest extends TorodAddressTestCase
{
    use BuildsAuditLogTable;

    private const COURIER = 'fake_gulf';

    private const ADMIN = 7;

    private const HEADING = "code,name_ar,name_en,region_code,region_en\n";

    /** The numbers are the ones another courier uses in Saudi Arabia, because couriers number their cities from the same beginning. */
    private const KUWAITS = self::HEADING . "36189,السالمية,Salmiya,H,Hawalli\n50001,,Al Jahra,J,Jahra\nKW-9,,A Town Nobody Knows,J,Jahra\n";

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildAuditLogTable();
        config(['fulfillment.providers.' . self::COURIER => ['label' => 'Fake Gulf Express', 'reference_code' => 'FG', 'adapter' => FakeGulfAdapter::class, 'routes' => ['KW:KW'], 'secret_keys' => ['api_key']]]);
        foreach (['2026_12_23_100000_add_country_to_provider_credentials_and_cities', '2027_02_22_100100_keep_each_accounts_lists_apart'] as $migration) {
            (require database_path('migrations/' . $migration . '.php'))->up();
        }
        app(ProviderCityCountry::class)->forget();
        app(AddressImporter::class)->import(database_path('data/address/gcc/kw-regions.json'), database_path('data/address/gcc/kw-cities.json'), apply: true);
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', static function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->timestamps();
            });
        }
        DB::table('admins')->insert(['id' => self::ADMIN, 'name' => 'The Person Who Decides']);
        $this->file = (string) tempnam(sys_get_temp_dir(), 'cities');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    /** @param array<string, mixed> $options */
    private function load(string $contents, array $options = [], string $provider = self::COURIER, string $country = 'KW'): int
    {
        file_put_contents($this->file, $contents);

        return Artisan::call('address:load-provider-cities', ['provider' => $provider, 'country' => $country, 'file' => $this->file] + $options);
    }

    private function cityNamed(string $name): AddressCity
    {
        return AddressCity::query()->whereHas('region', static fn ($region) => $region->where('country_code', 'KW'))->where('name_en', $name)->firstOrFail();
    }

    private function approved(string $provider, AddressCity $city): ?string
    {
        return app(ProviderCityMappingService::class)->approvedFor($provider, (int) $city->id)?->external_city_id;
    }

    public function test_the_list_is_kept_for_its_country_and_a_match_counts_only_when_a_named_person_approves_it(): void
    {
        $this->assertSame(0, $this->load(self::KUWAITS));
        $this->assertStringContainsString('Dry run: nothing was written', Artisan::output());
        $this->assertSame(0, ProviderCity::query()->where('provider', self::COURIER)->count());

        $this->assertSame(0, $this->load(self::KUWAITS, ['--apply' => true, '--whole' => true]));
        $this->assertSame(['36189', '50001', 'KW-9'], ProviderCity::query()->where('provider', self::COURIER)->where(ProviderCityCountry::COLUMN, 'KW')->orderBy('external_id')->pluck('external_id')->all());
        $salmiya = $this->cityNamed('Salmiya');
        $this->assertSame(['36189'], ProviderCityMapping::query()->where('address_city_id', $salmiya->id)->where('status', MappingStatus::Pending->value)->pluck('external_city_id')->all());
        $this->assertNull($this->approved(self::COURIER, $salmiya), 'a file approved a match by itself');

        $decision = ['provider' => self::COURIER, 'country' => 'KW', '--approve' => [$salmiya->id . '=36189']];
        $this->artisan('address:provider-city-matches', $decision)->expectsOutputToContain('Say which administrator decides')->assertFailed();
        $this->artisan('address:provider-city-matches', $decision + ['--admin' => self::ADMIN])->assertSuccessful();

        $this->assertSame('36189', $this->approved(self::COURIER, $salmiya));
        $this->assertSame(self::ADMIN, (int) ProviderCityMapping::query()->where('address_city_id', $salmiya->id)->value('approved_by'));
        $this->assertSame(['provider_city_list.loaded_from_file', 'provider_city_mapping.approved'], DB::table('audit_logs')->where('action', 'like', 'provider_city%')->orderBy('id')->pluck('action')->all());
    }

    public function test_saudi_arabias_list_and_matches_are_what_they_were(): void
    {
        $riyadh = $this->ids['riyadh'];
        app(ProviderCityMappingService::class)->approve(provider: 'torod_point', cityId: $riyadh, externalCityId: '36189', adminId: self::ADMIN);
        $saudi = fn (): array => [
            ProviderCity::query()->where(ProviderCityCountry::COLUMN, '')->orderBy('id')->get()->toArray(),
            ProviderCityMapping::query()->whereHas('city.region', static fn ($region) => $region->where('country_code', 'SA'))->orderBy('id')->get()->toArray(),
        ];
        $before = $saudi();

        $this->assertSame(0, $this->load(self::KUWAITS, ['--apply' => true, '--whole' => true], provider: 'torod_point'));

        $this->assertEquals($before, $saudi(), 'a Kuwaiti list changed what Saudi Arabia reads');
        $this->assertSame([], ProviderCityMapping::query()->where('status', MappingStatus::Pending->value)->pluck('country_code')->reject(static fn (?string $country): bool => $country === 'KW')->all());
        $this->artisan('address:provider-city-matches', ['provider' => 'torod_point', 'country' => 'KW', '--approve' => [$riyadh . '=230194'], '--admin' => self::ADMIN])
            ->expectsOutputToContain('that is not a city of this country')->assertFailed();
        $this->assertSame('36189', app(ProviderCityMappingService::class)->approvedFor('torod_point', $riyadh)?->external_city_id);
    }

    public function test_only_a_file_said_to_be_the_whole_list_marks_a_city_as_missing(): void
    {
        $this->load(self::KUWAITS, ['--apply' => true, '--whole' => true]);
        $shorter = self::HEADING . "36189,السالمية,Salmiya,H,Hawalli\n";
        $missing = static fn (): array => ProviderCity::query()->where('provider', self::COURIER)->whereNotNull('missing_since')->orderBy('external_id')->pluck('external_id')->all();

        $this->load($shorter, ['--apply' => true]);
        $this->assertSame([], $missing());
        $this->load($shorter, ['--apply' => true, '--whole' => true]);
        $this->assertSame(['50001', 'KW-9'], $missing());
        $this->assertSame(['full', 'partial', 'full'], ProviderCitySyncRun::query()->where('provider', self::COURIER)->where('country', 'KW')->orderBy('id')->pluck('verdict')->all());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function wrongFiles(): array
    {
        return [
            'a repeated code' => [self::HEADING . "1,,Salmiya,,\n1,,Jahra,,\n", 'Line 3 repeats the code 1'],
            'a city with no name' => [self::HEADING . "1,,Salmiya,,\n2,,,,\n", 'Line 3 has no name'],
            'a city with no code' => [self::HEADING . ",,Salmiya,,\n", 'Line 2 has no code'],
            'a city of another country' => ["code,name_en,country\n1,Salmiya,KW\n2,Doha,QA\n", 'Line 3 is a city of QA'],
            'no heading' => ["1,,Salmiya,,\n", 'The first line must name the columns'],
            'a line cut short' => [self::HEADING . "1,Salmiya\n", 'Line 2 has 2 cells'],
            'nothing in it' => [self::HEADING, 'The file holds no city'],
        ];
    }

    #[DataProvider('wrongFiles')]
    public function test_a_file_with_one_wrong_line_is_refused_whole(string $contents, string $said): void
    {
        $this->assertSame(1, $this->load($contents, ['--apply' => true]));
        $this->assertStringContainsString($said, Artisan::output());
        $this->assertSame(0, ProviderCity::query()->where('provider', self::COURIER)->count());
    }

    public function test_an_unknown_courier_and_a_country_without_cities_are_refused(): void
    {
        $this->assertSame(1, $this->load(self::KUWAITS, ['--apply' => true], provider: 'nobody'));
        $this->assertStringContainsString('nobody is not a courier of this platform', Artisan::output());
        $this->assertSame(1, $this->load(self::KUWAITS, ['--apply' => true], country: 'QA'));
        $this->assertStringContainsString('The store has no city of QA', Artisan::output());
    }
}

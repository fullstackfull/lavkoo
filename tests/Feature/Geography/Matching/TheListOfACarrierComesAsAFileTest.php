<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Geography\ListReading;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Jobs\ReadThePlacesOfACarrier;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCitySyncRun;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\AutomaticLinks;
use App\Services\Geography\Matching\CarrierScopes;
use App\Services\Geography\Matching\CarrierPlacesSwitch;
use App\Services\Geography\Matching\CarrierPlacesWork;
use App\Services\Geography\Matching\FilesOfCarriers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;

/** A carrier without a list to call: its official file goes through the same honest reading and the same certain linking as every other list. */
class TheListOfACarrierComesAsAFileTest extends CarrierPlacesTestCase
{
    private const HEADS = 'City Code,اسم المدينة,City,Region,Country';

    private const CITIES = ['RUH,الرياض,Riyadh,منطقة الرياض,SA', 'JED,جدة,Jeddah,منطقة مكة المكرمة,SA', 'DXB,دبي,Dubai,دبي,AE'];

    private const MAP = ['number' => 'City Code', 'name_ar' => 'اسم المدينة', 'name_en' => 'City', 'region' => 'Region', 'country' => 'Country'];

    private CarrierPlaceScope $scope;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir() . '/places-' . bin2hex(random_bytes(6));
        config(['geography.directory' => $this->folder, 'fulfillment.providers.paper' => ['label' => 'Paper Couriers']]);
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class,
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs(Admin::findOrFail(1), 'admin');
        Queue::fake();
        Http::preventStrayRequests();

        $this->anAddressIn('riyadh');
        $this->scope = $this->scope(carrier: 'paper');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_a_connected_carrier_without_a_list_is_offered_and_one_that_takes_names_is_not(): void
    {
        $this->account('m5azn');
        $this->account('paper', 'AE');

        $offered = app(CarrierScopes::class)->offered()->pluck('carrier')->unique();

        $this->assertContains('paper', $offered);
        $this->assertNotContains('m5azn', $offered);
    }

    public function test_from_the_upload_to_the_number_a_parcel_is_sent(): void
    {
        $this->get($this->carriersPage())->assertOk()->assertSee(translate('places_its_list_comes_as_a_file'))->assertSee('name="file"', false);

        $columns = $this->upload(self::CITIES);
        $this->get($columns)->assertOk()->assertSee('الرياض');
        $this->assertEquals(self::MAP, app(FilesOfCarriers::class)->look(basename($columns))['guess'], 'The form begins with what the heads say.');
        $this->post($columns, ['map' => self::MAP, 'level' => 'city', 'is_whole' => '1'])->assertRedirect();
        Queue::assertPushed(ReadThePlacesOfACarrier::class);

        $run = $this->read($this->scope);

        $this->assertSame([ListReading::Whole->value, 2], [$run->verdict, (int) $run->distinct_ids], 'The place of another country is none of this scope.');
        $link = $this->linkOf($this->scope, 'riyadh');
        $this->assertSame([AutomaticLinks::METHOD, AutomaticLinks::BY_NAME], [$link->method, $link->rule_name]);
        $answer = app(ResolvesPlacesForCarriers::class)->resolve($this->scope->asked(), $this->ids['riyadh']);
        $this->assertSame('RUH', $answer->fields['City Code']);
        $this->assertSame(1, AuditLog::query()->where('action', 'carrier_place_scope.file_given')->count());
        $this->get($this->carriersPage())->assertOk()->assertSee('list.csv');
    }

    /** @return array<string, array{0: list<string>, 1: array<string, mixed>, 2: string, 3: string}> */
    public static function doubtfulFiles(): array
    {
        return [
            'nobody says it is whole' => [self::CITIES, [], 'partial', 'list_end_not_confirmed'],
            'fewer than the company states' => [self::CITIES, ['is_whole' => '1', 'cities' => 3], 'partial', 'list_total_not_reached'],
            'cut in the middle of a line' => [[...self::CITIES, 'DMM'], ['is_whole' => '1'], 'partial', 'list_rows_without_a_name'],
            'one number on two cities' => [[...self::CITIES, 'RUH,الدرعية,Diriyah,منطقة الرياض,SA'], ['is_whole' => '1'], 'partial', 'list_one_number_on_two_places'],
            'a row without a name' => [[...self::CITIES, 'DMM,,,المنطقة الشرقية,SA'], ['is_whole' => '1'], 'partial', 'list_rows_without_a_name'],
            'a country by its name' => [['RUH,الرياض,Riyadh,منطقة الرياض,Saudi Arabia'], ['is_whole' => '1'], 'failed', 'list_file_names_a_country_by_no_code'],
            'only another country' => [[self::CITIES[2]], ['is_whole' => '1'], 'failed', 'list_file_has_no_place_of_this_country'],
        ];
    }

    #[DataProvider('doubtfulFiles')]
    public function test_a_file_in_doubt_links_nothing_and_says_why(array $lines, array $said, string $verdict, string $reason): void
    {
        $run = $this->given($lines, $said);

        $this->assertSame($verdict, $run->verdict, (string) $run->reason);
        $this->assertStringStartsWith($reason, (string) $run->reason);
        $this->assertNull($this->linkOf($this->scope, 'riyadh'));
        $this->assertNotSame($reason, translate($reason));
        $this->get($this->carriersPage())->assertOk()->assertSee(translate($reason));
    }

    public function test_the_number_of_cities_the_company_states_proves_the_list(): void
    {
        $this->assertSame(ListReading::Whole->value, $this->given(self::CITIES, ['cities' => 2])->verdict);
    }

    public function test_a_rival_on_a_later_page_is_found_and_every_row_is_read_once(): void
    {
        $many = array_map(static fn (int $number): string => "N{$number},بلدة {$number},Town {$number},منطقة الرياض,SA", range(1, 2100));
        $run = $this->given([self::CITIES[0], ...$many, 'RUH2,الرياض,Riyadh,منطقة الرياض,SA'], ['is_whole' => '1']);

        $this->assertSame([ListReading::Whole->value, 2102, 3, 0], [$run->verdict, (int) $run->distinct_ids, (int) $run->pages, (int) $run->repeated]);
        $this->assertNull($this->linkOf($this->scope, 'riyadh'));
        $this->assertSame('ambiguous', CarrierPlaceQuestion::query()->open()->where('place_id', $this->ids['riyadh'])->value('reason'));
    }

    public function test_a_file_is_read_once_and_a_newer_one_takes_its_place(): void
    {
        $this->given(self::CITIES, ['is_whole' => '1']);
        $work = app(CarrierPlacesWork::class);
        $this->assertFalse($work->due()->contains('id', $this->scope->id));

        $this->travel(40)->days();
        $this->assertFalse($work->due()->contains('id', $this->scope->id), 'The shelf has put the file away by now, and nothing has to be read again.');

        $this->given(['RUH-9,الرياض,Riyadh,منطقة الرياض,SA', self::CITIES[1]], ['is_whole' => '1']);
        $this->assertNotNull($this->row($this->scope, 'RUH-9'));
        $this->assertNotNull($this->row($this->scope, 'RUH')->missing_since);
        $this->assertNull($this->linkOf($this->scope, 'riyadh'), 'What the link pointed at is gone, so it is held and a person is asked.');
    }

    public function test_a_reading_that_was_not_finished_does_not_go_on_with_the_new_file(): void
    {
        $open = ProviderCitySyncRun::create(['provider' => $this->scope->listKey(), 'scope_id' => $this->scope->id, 'country' => 'SA', 'verdict' => ListReading::Reading->value, 'pages' => 1, 'fetched' => 5, 'repeated' => 0, 'progress' => ['levels' => ['city' => ['next' => '99999']]], 'started_at' => now()]);

        $this->assertSame(ListReading::Whole->value, $this->given(self::CITIES, ['is_whole' => '1'])->verdict);
        $this->assertSame(ListReading::Stopped->value, $open->refresh()->verdict);
    }

    public function test_a_place_that_is_needed_later_is_asked_about_without_a_new_reading(): void
    {
        $this->given([self::CITIES[0]], ['is_whole' => '1']);
        $this->assertSame(0, CarrierPlaceQuestion::query()->open()->count());
        $this->anAddressIn('jeddah');

        $this->artisan('geography:carrier-places')->assertSuccessful();
        $this->assertSame(0, CarrierPlaceQuestion::query()->open()->count(), 'It was looked at a moment ago.');

        $this->travel(61)->minutes();
        $this->artisan('geography:carrier-places')->assertSuccessful();
        $this->assertSame([$this->ids['jeddah']], CarrierPlaceQuestion::query()->open()->pluck('place_id')->all());
        $this->assertSame(1, ProviderCitySyncRun::query()->where('provider', $this->scope->listKey())->count());
    }

    public function test_its_migration_goes_down_and_up_again_and_the_places_are_shut_while_it_is_not_there(): void
    {
        $migration = require database_path('migrations/2027_09_02_100100_take_a_carriers_list_from_a_file.php');

        $migration->down();
        app()->forgetInstance(CarrierPlacesSwitch::class);
        $this->assertFalse(app(CarrierPlacesSwitch::class)->isOn());

        $migration->up();
        $migration->up();
        app()->forgetInstance(CarrierPlacesSwitch::class);
        $this->assertTrue(app(CarrierPlacesSwitch::class)->isOn());
        $this->assertTrue($this->scope->refresh()->is_on);
    }

    public function test_it_is_there_only_for_a_carrier_that_gives_no_list_and_while_the_switch_is_on(): void
    {
        $asked = $this->scope();
        $this->post(route('admin.fulfillment-providers.places.file.upload', $asked->id), ['file' => $this->file(self::CITIES)])->assertNotFound();

        $this->post(route('admin.fulfillment-providers.places.file.upload', $this->scope->id), ['file' => UploadedFile::fake()->createWithContent('list.php', '<?php')])->assertRedirect();
        $this->assertDirectoryDoesNotExist($this->folder . '/uploads/x');
        $this->assertSame([], glob($this->folder . '/uploads/*/table.*') ?: []);

        $this->switchThePlaces(on: false);
        $this->post(route('admin.fulfillment-providers.places.file.upload', $this->scope->id), ['file' => $this->file(self::CITIES)])->assertNotFound();
    }

    /** @param list<string> $lines @param array<string, mixed> $said */
    private function given(array $lines, array $said): ProviderCitySyncRun
    {
        $this->post($this->upload($lines), ['map' => self::MAP, 'level' => 'city'] + $said)->assertSessionHasNoErrors()->assertRedirect();

        return $this->read($this->scope);
    }

    /** @param list<string> $lines */
    private function upload(array $lines): string
    {
        $answer = $this->post(route('admin.fulfillment-providers.places.file.upload', $this->scope->id), ['file' => $this->file($lines)])->assertRedirect();
        $this->assertStringContainsString('/file/', (string) $answer->headers->get('Location'));

        return (string) $answer->headers->get('Location');
    }

    /** @param list<string> $lines */
    private function file(array $lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('list.csv', implode("\n", [self::HEADS, ...$lines]));
    }

    private function carriersPage(): string
    {
        return route('admin.fulfillment-providers.places.index', ['tab' => 'carriers', 'scope' => $this->scope->id]);
    }
}

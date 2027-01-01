<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesFileController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\CarrierPlaceScope;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Geography\Matching\PlaceDecisions;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStaffScopeWorld;

/**
 * One account of a carrier delivers to Saudi Arabia and to Kuwait, and a second carrier sends its list for each as a file. An employee of one of the
 * countries reaches that country's pages and no other's, with the sign-in, the permission and the country scope left standing.
 */
class AnEmployeeOfSomeCountriesSeesAndDecidesForThoseTest extends CarrierPlacesTestCase
{
    use BuildsStaffScopeWorld;

    private const OF_KUWAIT = 41;

    private const OF_ALL = 42;

    private const OF_SAUDI_ARABIA = 43;

    /** Their only country has run out, so none is left. */
    private const OF_NONE = 44;

    private const MARK = 'abcdefghijklmnopqrstuvwxyz012345';

    /** @var array<string, CarrierPlaceScope> */
    private array $called = [];

    /** @var array<string, CarrierPlaceScope> */
    private array $sent = [];

    /** @var array<string, int> */
    private array $cities = [];

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        $this->folder = sys_get_temp_dir() . '/places-' . bin2hex(random_bytes(6));
        config(['geography.directory' => $this->folder, 'fulfillment.providers.paper' => ['label' => 'Paper Couriers']]);
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ThrottleRequests::class,
        ]);
        Queue::fake();
        Http::fake();

        foreach ([self::OF_KUWAIT, self::OF_ALL, self::OF_SAUDI_ARABIA, self::OF_NONE] as $id) {
            $this->insertStaffEmployee(id: $id, modules: ['3rd_party_setup']);
        }
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::OF_KUWAIT, countries: ['KW']);
        $this->giveCountries(adminId: self::OF_SAUDI_ARABIA, countries: ['SA']);
        $this->giveCountryWithRole(adminId: self::OF_NONE, country: 'SA', roleId: null, expiresAt: now()->subDay());

        $this->cities = ['SA' => $this->ids['jeddah'], 'KW' => (int) $this->aKuwaitiCityNamed('حولي', 'Hawalli')->id];
        $this->carrier->places = ['region' => [], 'city' => [ScriptedCarrier::city('5', 'جدة', 'Jeddah', '2'), ScriptedCarrier::city('9', 'حولي', 'Hawalli', '7')]];
        foreach (['SA', 'KW'] as $country) {
            $this->called[$country] = $this->scope(country: $country);
            $this->sent[$country] = $this->scope(carrier: 'paper', country: $country);
            $this->read($this->called[$country]);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_every_action_is_asked_here(): void
    {
        $ruled = [];
        foreach ([CarrierPlacesController::class, CarrierPlacesFileController::class] as $controller) {
            $ruled = [...$ruled, ...array_keys(StaffIntegrationRoutes::rulesOf($controller))];
        }

        $this->assertEqualsCanonicalizing($ruled, array_keys($this->everyActionOn('SA')));
    }

    public function test_every_action_on_another_country_is_answered_as_if_it_were_not_there_and_changes_nothing(): void
    {
        $before = $this->everythingKept();
        foreach ([[self::OF_KUWAIT, 'SA'], [self::OF_SAUDI_ARABIA, 'KW'], [self::OF_NONE, 'SA']] as [$employee, $country]) {
            foreach ($this->everyActionOn($country) as $action => $request) {
                $this->assertSame(404, $this->ask($employee, $request)->getStatusCode(), "{$action} for {$country} as {$employee}");
            }
        }

        $this->assertSame($before, $this->everythingKept());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_every_action_on_their_own_country_is_served_and_so_is_everything_to_one_nobody_restricts(): void
    {
        foreach ([[self::OF_KUWAIT, 'KW'], [self::OF_SAUDI_ARABIA, 'SA'], [self::OF_ALL, 'SA'], [self::OF_ALL, 'KW']] as [$employee, $country]) {
            foreach (array_diff_key($this->everyActionOn($country), ['columns' => true, 'take' => true, 'open' => true]) as $action => $request) {
                $this->assertContains($this->ask($employee, $request)->getStatusCode(), [200, 302], "{$action} for {$country} as {$employee}");
            }
            CarrierPlaceScope::query()->whereKey($this->called[$country]->id)->update(['is_on' => true]);
        }
    }

    public function test_a_file_goes_all_the_way_and_what_is_offered_for_their_country_is_opened(): void
    {
        $scope = $this->sent['KW'];
        $columns = $this->ask(self::OF_KUWAIT, $this->everyActionOn('KW')['upload'])->headers->get('Location');
        $this->assertStringContainsString("/places/scopes/{$scope->id}/file/", $columns);
        $this->ask(self::OF_KUWAIT, ['GET', $columns, []])->assertOk();
        $this->ask(self::OF_SAUDI_ARABIA, ['GET', $columns, []])->assertNotFound();
        $this->ask(self::OF_KUWAIT, ['POST', $columns, ['map' => ['number' => 'City Code', 'name_en' => 'City'], 'level' => 'city', 'is_whole' => '1']])->assertRedirect();
        $this->assertNotNull($scope->refresh()->list_file);

        $account = $this->account('paper', 'KW');
        $this->ask(self::OF_KUWAIT, ['POST', route('admin.fulfillment-providers.places.open'), ['carrier' => 'paper', 'account_id' => $account, 'environment' => 'live', 'country' => 'kw']])->assertRedirect();
        $this->assertTrue(CarrierPlaceScope::query()->where(['account_id' => $account, 'country' => 'KW'])->sole()->is_on);
    }

    public function test_a_decision_in_their_scope_cannot_name_a_place_of_another_country(): void
    {
        $before = $this->everythingKept();
        $this->ask(self::OF_KUWAIT, ['POST', route('admin.fulfillment-providers.places.decide', [$this->called['KW']->id]), [
            'decision' => 'not_served', 'place_id' => $this->cities['SA'], 'mark' => app(PlaceDecisions::class)->mark($this->called['KW'], $this->cities['SA']), 'replaces' => 1,
        ]])->assertRedirect();

        $this->assertSame($before, $this->everythingKept());
    }

    public function test_the_pages_show_what_is_of_their_countries(): void
    {
        $page = fn (int $employee, string $tab, array $more = []): TestResponse => $this->ask($employee, ['GET', route('admin.fulfillment-providers.places.index', ['tab' => $tab] + $more), []])->assertOk();

        foreach (CarrierPlacesController::TABS as $tab) {
            $this->assertSame([$this->called['KW']->id, $this->sent['KW']->id], $page(self::OF_KUWAIT, $tab)->viewData('scopes')->pluck('id')->sort()->values()->all(), $tab);
            $this->assertTrue($page(self::OF_NONE, $tab)->viewData('scopes')->isEmpty(), $tab);
            $this->assertCount(4, $page(self::OF_ALL, $tab)->viewData('scopes'), $tab);
        }

        AuditLog::query()->create(['action' => 'provider_city_mapping.approved', 'actor_type' => 'system']);
        $countries = static fn (TestResponse $log): array => collect($log->viewData('lines')->items())->pluck('storefront_country')->unique()->sort()->values()->all();
        $this->assertSame(['KW'], $countries($page(self::OF_KUWAIT, 'log')));
        $this->assertSame([], $countries($page(self::OF_NONE, 'log')));
        $this->assertSame([null, 'KW', 'SA'], $countries($page(self::OF_ALL, 'log')));

        $this->assertNotContains('SA', $page(self::OF_KUWAIT, 'simulation', ['country' => 'SA', 'place' => $this->cities['SA']])->viewData('countries'));
        $this->assertNull($page(self::OF_KUWAIT, 'simulation', ['country' => 'SA', 'place' => $this->cities['SA']])->viewData('place'));
        $this->assertNotNull($page(self::OF_SAUDI_ARABIA, 'simulation', ['country' => 'SA', 'place' => $this->cities['SA']])->viewData('place'));

        $this->account('paper', 'KW');
        $this->assertSame(['KW'], $page(self::OF_KUWAIT, 'carriers')->viewData('offered')->pluck('country')->unique()->values()->all());
        $this->assertContains('SA', $page(self::OF_ALL, 'carriers')->viewData('offered')->pluck('country'));
    }

    public function test_a_waiting_order_is_shown_to_those_who_work_with_its_shop(): void
    {
        $this->anAddressIn('jeddah');
        foreach ([100 => 'SA', 101 => 'KW'] as $orderId => $shop) {
            $shipment = $this->torodFulfillment(['shipping_address_data' => $this->snapshotJson('jeddah')], $orderId);
            $shipment->forceFill(['provider' => 'example', ShipmentAccounts::COLUMN => $this->called['SA']->account_id, 'status' => 'held', 'hold_reason' => 'hold_city_unmapped'])->save();
            $this->makeProduct($orderId, ProviderCode::TorodPoint);
            DB::table('products')->where('id', $orderId)->update(['storefront_country' => $shop]);
            DB::table('order_details')->where('order_id', $orderId)->update(['product_id' => $orderId]);
        }
        $ordersSeenBy = fn (int $employee): array => $this->ask($employee, ['GET', route('admin.fulfillment-providers.places.index', ['tab' => 'orders', 'scope' => $this->called['SA']->id]), []])
            ->assertOk()->viewData('byPlace')->flatten(1)->pluck('order_id')->sort()->values()->all();

        $this->assertSame([100], $ordersSeenBy(self::OF_SAUDI_ARABIA));
        $this->assertSame([100, 101], $ordersSeenBy(self::OF_ALL));
    }

    public function test_while_the_countries_of_employees_are_switched_off_everybody_sees_everything_as_before(): void
    {
        config(['gcc.staff.country_scopes' => false, 'gcc.staff.off_is_one_market' => false]);

        $this->ask(self::OF_KUWAIT, $this->everyActionOn('SA')['index'])->assertOk()->assertViewHas('scopes', static fn ($scopes): bool => $scopes->count() === 4);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>}> */
    private function everyActionOn(string $country): array
    {
        $called = $this->called[$country];
        $sent = $this->sent[$country];
        $to = static fn (string $name, array $with = []): string => route("admin.fulfillment-providers.places.{$name}", $with);

        return [
            'index' => ['GET', $to('index', ['scope' => $called->id]), []],
            'search' => ['GET', $to('search', ['country' => $country, 'q' => 'a']), []],
            'open' => ['POST', $to('open'), ['carrier' => 'example', 'account_id' => $called->account_id, 'environment' => 'live', 'country' => $country]],
            'read' => ['POST', $to('read', [$called->id]), []],
            'decide' => ['POST', $to('decide', [$called->id]), ['decision' => 'name', 'place_id' => $this->cities[$country], 'name' => 'Another name']],
            'upload' => ['POST', $to('file.upload', [$sent->id]), ['file' => UploadedFile::fake()->createWithContent('list.csv', "City Code,City\nHAW,Hawalli\n")]],
            'columns' => ['GET', $to('file.columns', [$sent->id, self::MARK]), []],
            'take' => ['POST', $to('file.take', [$sent->id, self::MARK]), ['map' => ['number' => 'City Code', 'name_en' => 'City'], 'level' => 'city']],
            'close' => ['POST', $to('close', [$called->id]), []],
        ];
    }

    /** @param array{0: string, 1: string, 2: array<string, mixed>} $request */
    private function ask(int $employee, array $request): TestResponse
    {
        [$method, $address, $with] = $request;
        $this->actingAs(Admin::query()->findOrFail($employee), 'admin');

        return $method === 'GET' ? $this->get($address) : $this->post($address, $with);
    }

    /** @return array<string, string> */
    private function everythingKept(): array
    {
        $tables = ['carrier_place_scopes', 'carrier_place_questions', 'carrier_place_names', 'provider_cities', 'provider_city_mappings', 'provider_city_sync_runs', 'audit_logs'];

        return array_combine($tables, array_map(static fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), $tables));
    }
}

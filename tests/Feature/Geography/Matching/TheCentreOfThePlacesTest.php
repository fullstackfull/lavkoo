<?php

namespace Tests\Feature\Geography\Matching;

use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController;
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
use App\Models\CarrierPlaceQuestion;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCityMapping;
use App\Services\Geography\Matching\PlaceDecisions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;

/** The pages of the centre, as an employee opens them. */
class TheCentreOfThePlacesTest extends CarrierPlacesTestCase
{
    private CarrierPlaceScope $scope;

    protected function setUp(): void
    {
        parent::setUp();

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class,
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs(Admin::findOrFail(1), 'admin');

        $this->aListWithRegions([ScriptedCarrier::city('36189', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('230194', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('5', 'جدة', 'Jeddah', '2')]);
        $this->anAddressIn('riyadh');
        $this->anAddressIn('jeddah');
        $this->scope = $this->scope();
        $this->read($this->scope);
    }

    public function test_it_opens_on_what_needs_a_decision(): void
    {
        $this->get($this->page())->assertOk()
            ->assertSee(translate('place_question_ambiguous'))->assertSee('36189')->assertSee('230194')
            ->assertDontSee('k-trees__trouble', false);
    }

    /** @return array<string, array{0: string}> */
    public static function tabs(): array
    {
        return array_combine(CarrierPlacesController::TABS, array_map(static fn (string $tab): array => [$tab], CarrierPlacesController::TABS));
    }

    #[DataProvider('tabs')]
    public function test_every_page_opens_with_a_list_and_without_any(string $tab): void
    {
        $this->get($this->page($tab))->assertOk();
        $this->scope->forceFill(['is_on' => false])->save();
        $this->get(route('admin.fulfillment-providers.places.index', ['tab' => $tab]))->assertOk();
    }

    public function test_a_reading_that_failed_is_one_notice_and_no_row_for_each_place(): void
    {
        $this->carrier->breaksOnPage = 1;
        $this->read($this->scope);

        $page = $this->get($this->page())->assertOk()->assertSee(translate('places_the_list_could_not_be_used'));
        $this->assertSame(1, substr_count($page->getContent(), 'class="k-trees__trouble"'));
        $this->assertSame(1, CarrierPlaceQuestion::query()->open()->count(), 'what was asked before, and nothing new');
    }

    public function test_both_sides_are_looked_through_and_the_scope_is_said_before_the_decision(): void
    {
        $this->get($this->page('matching', ['place' => $this->ids['riyadh'], 'theirs' => '230194']))->assertOk()
            ->assertSee(translate('places_for_every_order_there'))->assertSee('230194')->assertSee('name="mark"', false);
        $this->get($this->page('matching', ['ours' => 'جدة']))->assertOk()->assertSee('Jeddah')->assertDontSee('Dammam');
        $this->get($this->page('matching', ['their_under' => '2']))->assertOk()->assertSee('Jeddah');
    }

    public function test_a_decision_is_kept_and_an_old_page_is_refused(): void
    {
        Http::fake();
        $seen = app(PlaceDecisions::class)->mark($this->scope, $this->ids['riyadh']);
        $first = (string) $this->row($this->scope, '36189')->external_id;
        $second = (string) $this->row($this->scope, '230194')->external_id;

        $this->decide(['decision' => 'approve', 'external_id' => $first, 'mark' => $seen])->assertRedirect();
        $this->assertSame($first, $this->linkOf($this->scope, 'riyadh')->external_city_id);

        $this->decide(['decision' => 'approve', 'external_id' => $second, 'mark' => $seen, 'replaces' => 1])->assertRedirect();
        $this->assertSame($first, $this->linkOf($this->scope, 'riyadh')->external_city_id, 'the page was behind');

        $this->decide(['decision' => 'undo', 'mark' => app(PlaceDecisions::class)->mark($this->scope, $this->ids['riyadh'])])->assertRedirect();
        $this->assertNull($this->linkOf($this->scope, 'riyadh'));
        $this->decide(['decision' => 'everything', 'mark' => $seen])->assertSessionHasErrors('decision');
        Http::assertNothingSent();
    }

    public function test_the_simulation_says_what_is_sent_and_sends_nothing(): void
    {
        Http::fake();
        $asked = $this->carrier->asked;
        $this->get(route('admin.fulfillment-providers.places.index', ['tab' => 'simulation', 'country' => 'SA', 'city' => 'جدة', 'state' => 'منطقة مكة المكرمة']))->assertOk()
            ->assertSee('city_code')->assertSee(translate('place_answer_served'))->assertSee(translate('place_rule_one_exact_name'));
        $this->assertSame($asked, $this->carrier->asked);
        Http::assertNothingSent();
    }

    public function test_the_log_says_why_a_link_is_held_and_which_rule_made_one(): void
    {
        $this->carrier->places['city'] = [ScriptedCarrier::city('36189', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('230194', 'الرياض', 'Riyadh', '1'), ScriptedCarrier::city('77', 'جدة', 'Jeddah', '2')];
        $this->read($this->scope);

        $this->get($this->page('log'))->assertOk()->assertSee(translate('place_held_number_changed'))->assertSee(translate('place_rule_one_exact_name'))->assertSee(translate('places_by_itself'));
    }

    public function test_only_what_is_offered_is_opened_and_a_reading_goes_to_the_background(): void
    {
        $this->post(route('admin.fulfillment-providers.places.open'), ['carrier' => 'example', 'account_id' => 999, 'environment' => 'live', 'country' => 'SA'])->assertNotFound();
        $this->post(route('admin.fulfillment-providers.places.open'), ['carrier' => 'nobody', 'account_id' => $this->scope->account_id, 'environment' => 'live', 'country' => 'SA'])->assertNotFound();

        Queue::fake();
        config(['queue.default' => 'database']);
        $this->post(route('admin.fulfillment-providers.places.read', [$this->scope->id]))->assertRedirect();
        Queue::assertPushed(ReadThePlacesOfACarrier::class, 1);

        $this->post(route('admin.fulfillment-providers.places.close', [$this->scope->id]))->assertRedirect();
        $this->assertFalse($this->scope->refresh()->is_on);
        $this->assertGreaterThan(0, ProviderCityMapping::query()->where('provider', $this->scope->listKey())->count());
    }

    public function test_switched_off_none_of_it_is_there_and_the_old_address_still_is(): void
    {
        $this->switchThePlaces(on: false);

        $this->get($this->page())->assertNotFound();
        $this->decide(['decision' => 'undo', 'mark' => str_repeat('a', 64)])->assertNotFound();
        $this->get(route('admin.fulfillment-providers.torod.matching'))->assertOk();
    }

    public function test_it_is_behind_the_permission_of_the_connections(): void
    {
        foreach (['index', 'search', 'open', 'close', 'read', 'decide'] as $name) {
            $this->assertContains('module:3rd_party_setup', Route::getRoutes()->getByName("admin.fulfillment-providers.places.{$name}")->gatherMiddleware(), $name);
        }
    }

    private function page(string $tab = 'questions', array $with = []): string
    {
        return route('admin.fulfillment-providers.places.index', ['tab' => $tab, 'scope' => $this->scope->id] + $with);
    }

    private function decide(array $with): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.fulfillment-providers.places.decide', [$this->scope->id]), ['place_id' => $this->ids['riyadh']] + $with);
    }
}

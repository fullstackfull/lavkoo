<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Http\Controllers\Admin\Fulfillment\OtoAccountController;
use App\Http\Controllers\Admin\Fulfillment\OtoParcelController;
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
use App\Models\Admin;
use App\Models\OtoAccount;
use App\Models\OtoChoiceRule;
use App\Models\OtoNotification;
use App\Models\OtoParcel;
use App\Models\OtoPickupPlace;
use App\Models\OtoReturn;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoNotifications;
use App\Services\Fulfillment\Providers\Oto\OtoPanel;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\View;
use Tests\Support\Fulfillment\OpensCarrierAccounts;

/** The pages of OTO in the centre of carriers: what they show, what they never show, and what leaves the shop from them. */
class ThePagesOfOtoTest extends OtoTestCase
{
    use OpensCarrierAccounts;

    private string $words;

    protected function setUp(): void
    {
        parent::setUp();

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs(Admin::findOrFail(1), 'admin');
        $this->words = (string) md5_file(base_path('resources/lang/en/new-messages.php'));
    }

    protected function tearDown(): void
    {
        $this->assertSame($this->words, md5_file(base_path('resources/lang/en/new-messages.php')), 'a page showed a word that is not in the language file');

        parent::tearDown();
    }

    public function test_every_route_of_oto_is_behind_the_guard_of_the_carriers_and_has_a_rule_for_staff_of_some_countries(): void
    {
        $routes = collect(Routes::getRoutes()->getRoutes())->filter(static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'admin.fulfillment-providers.oto.'));

        $this->assertGreaterThanOrEqual(20, $routes->count());
        foreach ($routes as $route) {
            $this->assertContains('admin', $route->gatherMiddleware(), $route->getName());
            $this->assertContains('module:3rd_party_setup', $route->gatherMiddleware(), $route->getName());
            $this->assertNotNull(StaffIntegrationRoutes::ruleOf($route->getControllerClass(), $route->getActionMethod()), $route->getName());
        }
        $this->assertEqualsCanonicalizing([OtoAccountController::class, OtoParcelController::class], $routes->map(static fn (Route $route): string => $route->getControllerClass())->unique()->values()->all());
    }

    public function test_a_shop_without_an_account_is_shown_no_way_to_a_parcel_and_opening_the_pages_asks_oto_nothing(): void
    {
        $order = $this->orderOf([1 => [1, 40.0]]);

        $this->get(route('admin.fulfillment-providers.oto.index'))->assertOk()->assertSee(translate('oto_no_account_yet'));
        $this->get($this->to('prepare', $order->id))->assertNotFound();
        $this->post($this->to('make', $order->id))->assertNotFound();
        $this->assertFalse(OtoPanel::offersToSend($order->id));
        $this->assertSame(0, ProviderFulfillment::count());
    }

    public function test_every_tab_opens_without_a_call_and_without_a_secret(): void
    {
        $account = $this->accountThatSends('sim-refresh-SECRET');
        $this->accounts()->save(id: $account->id, secrets: [OtoAccounts::WEBHOOK_SECRET => 'hook-SECRET']);
        $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $account));
        $before = count($this->oto->calls);
        foreach ([database_path('migrations/2026_11_07_100200_create_inventory_and_routing_tables.php'), ...glob(database_path('migrations/2027_09_05_*.php'))] as $file) {
            (require $file)->up();
        }

        foreach (OtoPanel::TABS as $tab) {
            $desk = OtoPanel::deskOf($account->id, $tab);
            $desk === null || $this->get(route('admin.fulfillment-providers.oto.show', [$account->id, $tab]))->assertRedirect($desk);
            $this->get($desk ?? route('admin.fulfillment-providers.oto.show', [$account->id, $tab]))->assertOk()
                ->assertDontSee('SECRET')->assertDontSee('sim-access')->assertDontSee('0551234567')->assertDontSee('Sara Alharbi');
        }
        $this->get(route('admin.fulfillment-providers.oto.index'))->assertOk()->assertDontSee('SECRET');
        $this->assertCount($before, $this->oto->calls);
    }

    public function test_whether_it_pays_out_its_cash_is_read_from_the_proof_and_not_ticked(): void
    {
        $account = $this->accountThatSends();
        $this->carrierAccountTables();
        $work = route('admin.fulfillment-providers.who-ships.work', ['oto', $account->id]);

        $this->get(route('admin.fulfillment-providers.oto.show', $account->id))->assertOk()->assertDontSee('name="cod_verified"', false)->assertSee(translate('the_proof_of_cash_at_the_door_answers_this'))->assertSee($work, false);
        $this->get($work)->assertOk();
    }

    public function test_an_account_is_opened_shut_and_its_keys_are_kept_when_their_boxes_are_empty(): void
    {
        $this->post(route('admin.fulfillment-providers.oto.store'), ['name' => 'First', 'environment' => 'test', 'country' => 'sa'])->assertRedirect();
        $account = OtoAccount::firstOrFail();
        $this->assertSame([false, 'SA'], [(bool) $account->enabled, $account->country]);

        $form = ['name' => 'First', 'enabled' => '1', 'booking_way' => OtoParcel::TWO_STEPS, 'price_minutes' => 20, 'volume_divisor' => 5000, 'contracts' => ['oto'], 'bindings' => ['market' => 'SA, AE']];
        $this->post($this->account($account, 'update'), $form + ['secrets' => ['refresh_token' => 'typed-SECRET'], 'switches' => [OtoSwitch::Reading->value => '1']])->assertSessionHasNoErrors();
        $this->post($this->account($account, 'update'), $form + ['secrets' => ['refresh_token' => ''], 'switches' => [OtoSwitch::Reading->value => '0']])->assertSessionHasNoErrors();

        $config = $this->accounts()->configOf($account->refresh());
        $this->assertSame('typed-SECRET', $config->secret(OtoAccounts::REFRESH_TOKEN));
        $this->assertStringNotContainsString('typed-SECRET', json_encode($account->getAttributes()));
        $this->assertSame([], array_filter($config->get('switches')), 'what was not ticked is off');
        $this->assertSame(['SA', 'AE'], $account->bindings()->where('kind', 'market')->orderByDesc('value')->pluck('value')->all());

        $this->post($this->account($account, 'update'), $form + ['forget' => [OtoAccounts::REFRESH_TOKEN]]);
        $this->assertFalse($this->accounts()->configOf($account->refresh())->hasSecret(OtoAccounts::REFRESH_TOKEN));
    }

    public function test_a_refused_form_does_not_put_a_key_in_the_session(): void
    {
        $account = $this->otoAccount();
        $this->post($this->account($account, 'update'), ['name' => '', 'secrets' => ['refresh_token' => 'typed-SECRET', 'webhook_secret' => 'typed-SECRET', 'webhook_authorization' => 'typed-SECRET']])->assertSessionHasErrors('name');

        $this->assertStringNotContainsString('typed-SECRET', json_encode(session()->all()));
    }

    public function test_a_parcel_is_seen_before_it_is_made_and_leaves_only_when_released(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [2, 80.0]]);
        $ask = ['from' => "{$account->id}:RUH-1", 'units' => []];

        $page = $this->post($this->to('preview', $order->id), $ask)->assertOk()->assertSee(translate('oto_this_will_be_sent'));
        $this->assertSame(0, ProviderFulfillment::count(), 'looking makes nothing');
        $offer = $page->viewData('plan')['allowed'][0];

        $this->post($this->to('make', $order->id), $ask + ['option_id' => $offer->optionId, 'seen' => [$offer->optionId => $offer->costs(0.0)]]);
        $shipment = ProviderFulfillment::sole();
        $this->assertSame(0, $this->oto->callsTo('createOrder'));
        $this->assertSame($offer->optionId, (int) $this->factsOf($shipment)->delivery_option_id);

        $this->post($this->to('make', $order->id), $ask);
        $this->assertSame(1, ProviderFulfillment::count(), 'a second press finds nothing left to send');
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $shipment->id))->assertOk()->assertSee(translate('oto_through_oto'));
    }

    public function test_a_price_that_rose_while_it_was_looked_at_is_shown_again(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 40.0]]);
        $offer = $this->post($this->to('preview', $order->id), ['from' => "{$account->id}:RUH-1"])->viewData('plan')['allowed'][0];

        $this->post($this->to('make', $order->id), ['from' => "{$account->id}:RUH-1", 'option_id' => $offer->optionId, 'seen' => [$offer->optionId => $offer->costs(0.0) - 1]]);

        $this->assertSame(0, ProviderFulfillment::count());
    }

    public function test_labels_of_several_parcels_are_given_and_another_accounts_parcel_is_not(): void
    {
        $mine = $this->accountThatSends();
        $other = $this->accountThatSends('sim-refresh-two');
        $ids = [];
        foreach ([[$mine, 'sim-refresh-one', 100], [$other, 'sim-refresh-two', 101]] as [$account, $token, $orderId]) {
            $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]], $orderId), $account));
            $this->oto->settle($token, $shipment->reference);
            $ids[] = $shipment->id;
        }
        $this->poll();
        $made = $this->oto->callsTo('createShipment');

        $labels = $this->post($this->account($mine, 'labels'), ['parcels' => $ids])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->viewData('labels');

        $this->assertSame([$ids[0]], $labels->pluck('shipment.id')->all());
        $this->assertNotNull($labels[0]['href']);
        $this->assertSame($made, $this->oto->callsTo('createShipment'), 'printing makes no parcel');
        $this->post($this->account($mine, 'labels'), ['parcels' => range(1, 26)])->assertSessionHasErrors('parcels');
    }

    public function test_rules_and_warehouses_of_another_account_cannot_be_changed_through_this_one(): void
    {
        $mine = $this->accountThatSends();
        $other = $this->accountThatSends('sim-refresh-two');
        $rule = OtoChoiceRule::where('oto_account_id', $other->id)->sole();
        $place = OtoPickupPlace::where('oto_account_id', $other->id)->sole();

        $this->post(route('admin.fulfillment-providers.oto.rules.remove', [$mine->id, $rule->id]));
        $this->post($this->account($mine, 'places.save'), ['places' => [$place->id => ['source_mode' => 'branch_sends']]]);

        $this->assertModelExists($rule);
        $this->assertTrue((bool) $place->refresh()->is_used);

        $this->post($this->account($mine, 'rules.add'), ['title' => 'Gulf', 'rank_by' => 'own_order', 'carriers' => 'SMSA, Aramex, smsa', 'destination_country' => 'ae'])->assertSessionHasNoErrors();
        $added = OtoChoiceRule::where('title', 'Gulf')->sole();
        $this->assertSame([['smsa', 'aramex'], 'AE', $mine->id], [$added->carriers, $added->destination_country, (int) $added->oto_account_id]);
    }

    public function test_a_parcel_its_carrier_refused_is_booked_again_with_another_offer(): void
    {
        $account = $this->accountThatSends();
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $account));
        $this->oto->carrierRefuses('sim-refresh-one', $shipment->reference);
        $this->accounts()->save(id: $account->id, secrets: [OtoAccounts::WEBHOOK_AUTHORIZATION => 'agreed-word']);
        $this->postJson(route('fulfillment.webhooks.oto', [$account->public_key, 'shipmentError']), ['orderId' => $shipment->reference, 'errorMessage' => 'refused', 'timestamp' => (string) now()->getTimestampMs(), 'signature' => 'x'], ['Authorization' => 'agreed-word'])->assertOk();
        app(OtoNotifications::class)->work(OtoNotification::sole()->id);
        $this->assertSame(OtoParcel::REFUSED, $this->factsOf($shipment)->shipment_state);

        $this->post($this->to('offers', $shipment->id))->assertSessionHas('oto_offers');
        $offers = session('oto_offers');
        $this->get(route('admin.fulfillment-providers.fulfillments.show', $shipment->id))->assertOk()->assertSee(translate('oto_book_again'));
        $this->post($this->to('book-again', $shipment->id), ['option_id' => $offers[1]['optionId']]);

        $this->assertSame(1, $this->oto->callsTo('createOrder'), 'the order at OTO stays the one it was');
        $this->assertSame(2, $this->oto->callsTo('createShipment'));
        $this->assertSame($offers[1]['optionId'], $this->oto->lastTo('createShipment')['deliveryOptionId']);
    }

    public function test_a_shipment_nobody_confirmed_for_hours_waits_for_a_person(): void
    {
        $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends()));
        $waiting = fn (): int => collect(app(OtoPanel::class)->attention())->firstWhere('text', translate('oto_waits_shipment_not_made'))['count'];

        $this->assertSame(0, $waiting());
        $this->travel(4)->hours();
        $this->assertSame(1, $waiting());
    }

    public function test_goods_are_asked_back_from_the_page_of_a_delivered_parcel(): void
    {
        $account = $this->accountThatSends();
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [2, 80.0]]), $account));
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->oto->move('sim-refresh-one', $shipment->reference, 'delivered');
        $this->poll();
        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);
        $line = $this->factsOf($shipment)->units->sole()->order_detail_id;

        $this->get(route('admin.fulfillment-providers.fulfillments.show', $shipment->id))->assertOk()->assertSee(translate('oto_bring_back'));
        $this->post($this->to('returns', $shipment->id), ['pickup_code' => 'RUH-1', 'units' => [$line => 1]])->assertSessionHasNoErrors();

        $this->assertSame([OtoReturn::MADE, 1], [OtoReturn::sole()->state, (int) OtoReturn::sole()->units->sum('quantity')]);
        $this->get(route('admin.fulfillment-providers.oto.show', [$account->id, 'labels']))->assertOk()->assertSee(OtoReturn::sole()->return_reference);
    }

    private function to(string $name, int $id): string
    {
        return route('admin.fulfillment-providers.oto.parcels.' . $name, $id);
    }

    private function account(OtoAccount $account, string $name): string
    {
        return route('admin.fulfillment-providers.oto.' . $name, $account->id);
    }
}

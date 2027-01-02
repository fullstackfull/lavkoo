<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\OtoAccount;
use App\Models\OtoCheckoutChoice;
use App\Models\OtoChoiceRule;
use App\Models\OtoPickupPlace;
use App\Models\ShippingAddress;
use App\Models\User as Customer;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoCheckout;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoPickupPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Fulfillment\OtoSimulator;
use Tests\Support\SellsWithLegalTextsAtTheCheckout;

/** The customer's own choice of delivery, from the payment page and the app to the order. OTO is played by the simulator. */
class ACustomerChoosesHowTheBasketIsBroughtTest extends ApiAddressTestCase
{
    use SellsWithLegalTextsAtTheCheckout;

    private OtoSimulator $oto;

    private Customer $customer;

    private ShippingAddress $address;

    private string $basket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['guest_checkout_status' => 1, 'business_pages' => collect()]);
        $this->buildACheckoutWithLegalTexts();
        $this->offerOneGateway();
        $this->setSetting('company_web_logo', '{"image_name":"logo.png","storage":"public"}');
        foreach (['2026_11_05_10*', '2027_02_22_100000_*', '2027_09_04_*'] as $name) {
            foreach (glob(database_path("migrations/{$name}.php")) as $file) {
                (require $file)->up();
            }
        }
        OtoSchema::flush();
        config(['fulfillment.enabled' => true, 'fulfillment.external_writes_enabled' => false]);
        $this->oto = OtoSimulator::start();
        Schema::hasColumn('products', 'weight_grams') || Schema::table('products', static fn ($table) => $table->unsignedInteger('weight_grams')->nullable());
        DB::table('products')->update(['weight_grams' => 500]);

        $this->customer = $this->aCustomerWithABasketOf('SA');
        $this->address = $this->makeLegacyAddress($this->customer->id);
        ShippingAddress::query()->update(['city' => 'Riyadh', 'country' => 'SA']);
        $this->address->refresh();
        $this->basket = DB::table('carts')->value('cart_group_id');
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_a_shop_without_an_account_is_as_it_was_and_asks_its_database_nothing(): void
    {
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            str_contains($query->sql, 'oto_') && $asked[] = $query->sql;
        });
        $this->assertStringNotContainsString('lk-brought', $this->paymentPage());
        $this->assertSame('', $this->onTheWebsite()->post(route('customer.way-of-delivery.index'))->assertOk()->getContent());
        $this->inTheApp()->postJson("/api/v1/shipping-method/ways-of-delivery?address_id={$this->address->id}")->assertOk()->assertExactJson(['parts' => []]);
        $this->placeTheOrder();

        $this->assertSame([], $asked);
        $this->assertSame([], $this->oto->calls);
    }

    /** @return array<string, array{callable(self): void}> one thing that is missing */
    public static function whatIsMissing(): array
    {
        $switchOff = static fn (string $name): callable => static fn (self $test): mixed => app(OtoAccounts::class)->save(id: 1, settings: ['switches' => [$name => false] + array_fill_keys(OtoSwitch::values(), true)]);

        return [
            'the switch' => [$switchOff(OtoSwitch::CustomersChoice->value)],
            'the account' => [static fn (): mixed => app(OtoAccounts::class)->save(id: 1, enabled: false)],
            'a live account' => [static fn (): mixed => OtoAccount::query()->update(['environment' => 'test'])],
            'an account that sends' => [static fn (): mixed => app(OtoAccounts::class)->save(id: 1, settings: ['dry_run' => true])],
            'a rule that leaves it to the customer' => [static fn (): mixed => OtoChoiceRule::query()->update(['rank_by' => OtoChoiceRule::CHEAPEST])],
            'the one warehouse' => [static fn (): mixed => OtoPickupPlace::query()->update(['is_used' => false])],
            'a weight' => [static fn (): mixed => DB::table('products')->update(['weight_grams' => null])],
            'a city OTO knows' => [static fn (): mixed => ShippingAddress::query()->update(['city' => 'Nowhere'])],
            'OTO itself' => [static fn (self $test): mixed => $test->otoIsDown()],
        ];
    }

    #[DataProvider('whatIsMissing')]
    public function test_where_one_thing_is_missing_nothing_is_offered_and_the_order_is_placed(callable $takeAway): void
    {
        $this->openTheChoice();
        $takeAway($this);

        $this->assertSame('', $this->onTheWebsite()->post(route('customer.way-of-delivery.index'))->assertOk()->getContent());
        $this->onTheWebsite()->post(route('customer.way-of-delivery.choose'), ['part' => $this->basket, 'way' => 2828])->assertStatus(409);
        $this->placeTheOrder();
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertDatabaseCount('oto_checkout_choices', 0);
    }

    public function test_the_page_shows_the_ways_without_what_they_cost_the_shop_and_the_choice_goes_with_the_order(): void
    {
        $this->openTheChoice();
        $calls = count($this->oto->calls);
        $this->assertStringContainsString('data-lk-brought', $this->paymentPage());
        $this->assertCount($calls, $this->oto->calls, 'the page itself waits for no carrier');

        $page = $this->onTheWebsite()->post(route('customer.way-of-delivery.index'))->assertOk()->assertSee('SMSA Express')->assertSee('Deliver Now')->assertDontSee('Aramex PUDO')->getContent();
        $this->assertDoesNotMatchRegularExpression('/SAR|\b21\b|\b16\b/', strip_tags($page), 'what the carrier asks of the shop stays with the shop');

        $time = now()->addDay()->format('Y-m-d') . ' 5:30pm-7:30pm';
        foreach (range(1, 10) as $ignored) {
            $this->onTheWebsite()->post(route('customer.way-of-delivery.choose'), ['part' => $this->basket, 'way' => 2828, 'time' => $time])->assertOk();
        }
        $this->assertSame(1, OtoCheckoutChoice::count());
        $before = $this->whatDeliveryCosts();
        $this->placeTheOrder();

        $choice = OtoCheckoutChoice::sole();
        $this->assertSame([DB::table('orders')->value('id'), null, 'smsa', $time], [$choice->order_id, $choice->cart_group_id, $choice->carrier_code, $choice->slot()]);
        $this->assertSame($before, (float) DB::table('orders')->value('shipping_cost'), 'the choice moves no money');
        $this->assertSame([], array_intersect(array_column($this->oto->calls, 'operation'), ['createOrder', 'createShipment']));
    }

    public function test_the_app_is_answered_the_same_and_may_take_it_back(): void
    {
        $this->openTheChoice();
        $address = "/api/v1/shipping-method/ways-of-delivery?address_id={$this->address->id}";
        $part = $this->inTheApp()->postJson($address)->assertOk()->json('parts.0');
        $this->assertSame([$this->basket, [7109, 2828]], [$part['cart_group_id'], array_column($part['ways'], 'id')]);
        $this->assertSame(['id', 'name', 'time', 'promised_on', 'order_before', 'customer_collects', 'takes_cash', 'points', 'is_chosen'], array_keys($part['ways'][0]));

        $choose = fn (int $way, ?string $time = null) => $this->inTheApp()->postJson('/api/v1/shipping-method/choose-way-of-delivery', ['cart_group_id' => $this->basket, 'address_id' => $this->address->id, 'way_id' => $way, 'time' => $time]);
        $choose(2828)->assertOk();
        $this->assertSame([false, true], array_column($this->inTheApp()->postJson($address)->json('parts.0.ways'), 'is_chosen'));
        $choose(7231)->assertStatus(409);
        $choose(2828, '2020-01-01 9:30am-11:30am')->assertStatus(409);
        $choose(0)->assertOk();
        $this->assertSame(0, OtoCheckoutChoice::count());
    }

    public function test_a_stranger_reads_and_changes_nothing(): void
    {
        $this->openTheChoice();
        $stranger = $this->makeCustomer(['phone' => '+966500000077', 'email' => 'stranger@example.test']);
        $this->asCustomer($stranger)->withHeader('X-Storefront', 'SA')->postJson("/api/v1/shipping-method/ways-of-delivery?address_id={$this->address->id}")->assertOk()->assertExactJson(['parts' => []]);
        $this->asCustomer($stranger)->postJson('/api/v1/shipping-method/choose-way-of-delivery', ['cart_group_id' => $this->basket, 'address_id' => $this->address->id, 'way_id' => 2828])->assertStatus(403);
        $own = $this->makeLegacyAddress($stranger->id);
        $this->asCustomer($stranger)->postJson('/api/v1/shipping-method/choose-way-of-delivery', ['cart_group_id' => $this->basket, 'address_id' => $own->id, 'way_id' => 2828])->assertStatus(403);
        $this->assertSame(0, OtoCheckoutChoice::count());
    }

    public function test_places_of_the_carrier_are_shown_and_never_said_to_be_chosen(): void
    {
        $this->openTheChoice(carriers: ['aramex'], facts: ['branches' => [
            ['country' => 'SA', 'city' => 'Riyadh', 'dcBranchName' => 'Example branch', 'address' => 'Example Road 5', 'workingHours' => '9-21', 'branchCode' => 'B1', 'codSupported' => false],
            ['country' => 'SA', 'city' => 'Jeddah', 'dcBranchName' => 'Far branch', 'address' => 'x', 'workingHours' => '', 'branchCode' => 'B2', 'codSupported' => false],
        ]]);

        $this->onTheWebsite()->post(route('customer.way-of-delivery.index'))->assertSee('Aramex PUDO')->assertSee('Example branch')->assertSee('The carrier tells you which place')->assertSee('Only when you pay now')->assertDontSee('Far branch');
        $this->onTheWebsite()->post(route('customer.way-of-delivery.index'));
        $this->assertSame(1, $this->oto->callsTo('checkDCBranchList', OtoSimulator::LIVE));

        app(OtoAccounts::class)->save(id: 1, settings: ['switches' => [OtoSwitch::CustomersPickup->value => false] + array_fill_keys(OtoSwitch::values(), true)]);
        $this->assertSame('', $this->onTheWebsite()->post(route('customer.way-of-delivery.index'))->getContent());
    }

    public function test_a_basket_nobody_ordered_is_forgotten_and_an_order_is_not(): void
    {
        $this->openTheChoice();
        $this->onTheWebsite()->post(route('customer.way-of-delivery.choose'), ['part' => $this->basket, 'way' => 2828])->assertOk();
        OtoCheckoutChoice::sole()->replicate()->fill(['cart_group_id' => null, 'order_id' => 900])->save();
        $this->travel(31)->days();
        app(OtoCheckout::class)->forgetOld();

        $this->assertSame([900], OtoCheckoutChoice::pluck('order_id')->all());
    }

    private function otoIsDown(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->oto->dropBefore('checkOTODeliveryFee');
        }
    }

    /** @param list<string> $carriers @param array<string, mixed> $facts */
    private function openTheChoice(array $carriers = ['smsa', 'delivernow'], array $facts = []): void
    {
        $this->oto->account(refreshToken: 'sim-live', base: OtoSimulator::LIVE, facts: $facts + ['pickup_locations' => [['code' => 'RUH-1', 'name' => 'Main warehouse', 'city' => 'Riyadh', 'country' => 'SA', 'type' => 'warehouse']]]);
        $accounts = app(OtoAccounts::class);
        $account = $accounts->save(
            id: $accounts->open(name: 'Simulated account', environment: OtoEnvironment::Live, country: 'SA')->id,
            enabled: true,
            settings: ['switches' => array_fill_keys(OtoSwitch::values(), true), 'dry_run' => false],
            secrets: [OtoAccounts::REFRESH_TOKEN => 'sim-live'],
        );
        app(OtoPlaces::class)->read($accounts->configOf($account), 'SA');
        app(OtoPickupPlaces::class)->read($accounts->configOf($account));
        $this->assertDatabaseHas('oto_pickup_places', ['oto_account_id' => $account->id, 'is_used' => false]);
        OtoPickupPlace::query()->update(['is_used' => true]);
        OtoChoiceRule::create(['oto_account_id' => $account->id, 'title' => 'Everywhere', 'rank_by' => OtoChoiceRule::CUSTOMER, 'carriers' => $carriers]);
    }

    private function onTheWebsite(): static
    {
        $this->flushHeaders();

        return $this->actingAs(User::query()->findOrFail($this->customer->id), 'customer')->withHeader('X-Storefront', 'SA')
            ->withSession(['address_id' => $this->address->id, 'billing_address_id' => $this->address->id]);
    }

    private function inTheApp(): static
    {
        return $this->asTheApp(customer: $this->customer, country: 'SA');
    }

    private function paymentPage(): string
    {
        return (string) $this->onTheWebsite()->get(route('checkout-payment'))->assertOk()->getContent();
    }

    private function placeTheOrder(): void
    {
        $this->onTheWebsite()->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])->assertRedirect();
        $this->assertSame(1, DB::table('orders')->count());
    }

    private function whatDeliveryCosts(): float
    {
        return (float) DB::table('cart_shippings')->value('shipping_cost');
    }
}

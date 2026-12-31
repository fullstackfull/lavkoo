<?php

namespace Tests\Feature\Analytics;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Advertising\AdEvents;
use App\Services\Advertising\AdvertisedGoods;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\VisitOfAPayment;
use App\Services\Telemetry\TelemetryRecorder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;
use Tests\Support\SetsAnOperatingRule;

/**
 * MKT-08: an order a gateway pays for is written in a request of the gateway's own server, or by the scheduled command, and is still counted once, as the sale
 * of the visitor who bought and of what brought them to the shop.
 */
class AnOrderIsCountedUnderTheVisitThatPaidForItTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use KeepsOrderDebugLogClean;
    use SetsAnOperatingRule;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    private const VISITOR = 'the-visitor-who-buys';

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->openTheGateways();
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        foreach (glob(database_path('installation-tables/*analytics*.php')) as $migration) {
            (require $migration)->up();
        }

        $this->customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
        DB::table('analytics_events')->delete();
        DB::table('analytics_sessions')->delete();
        DB::table('analytics_visitors')->delete();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    /** @return array<string, array{bool}> */
    public static function whoeverReportsThePayment(): array
    {
        return ['the server of the gateway' => [true], 'nobody, and the scheduled command asks' => [false]];
    }

    #[DataProvider('whoeverReportsThePayment')]
    public function test_the_order_is_a_sale_of_the_visitor_who_paid_and_of_what_brought_them(bool $isReported): void
    {
        $this->theVisitorPaysOnTheWebsite();

        $isReported ? $this->theServerOfTheGatewayReports() : $this->theScheduledCommandAsks();
        $this->theServerOfTheGatewayReports();

        $order = DB::table('orders')->sole();
        $sale = DB::table('analytics_events')->where('name', 'order_placed')->sole();
        $visit = DB::table('analytics_sessions')->where('id', $sale->session_id)->sole();
        $this->assertEquals([(string) $order->id, self::VISITOR, 'web', 'customer', $this->customer->id, 0], [
            $sale->entity_id, $sale->visitor_id, $sale->channel, $sale->user_type, $sale->user_id, $sale->is_bot,
        ]);
        $this->assertEquals([self::VISITOR, 'newsletter', 'email', 1, 125.0], [$visit->visitor_id, $visit->source, $visit->medium, $visit->orders, (float) $visit->revenue]);
        $this->assertEquals(125.0, (float) DB::table('analytics_visitors')->where('visitor_id', self::VISITOR)->value('revenue'));
    }

    #[DataProvider('whoeverReportsThePayment')]
    public function test_the_sale_of_a_visitor_who_is_not_measured_is_counted_without_saying_whose(bool $isReported): void
    {
        config(['analytics.privacy.respect_do_not_track' => true]);
        $this->theVisitorPaysOnTheWebsite(headers: ['DNT' => '1']);

        $isReported ? $this->theServerOfTheGatewayReports() : $this->theScheduledCommandAsks();

        $order = DB::table('orders')->sole();
        $this->assertSame([(string) $order->id], DB::table('analytics_events')->where('name', 'order_placed')->pluck('entity_id')->all());
        $this->assertSame([], DB::table('analytics_events')->get()->filter(static fn (object $event): bool => $event->visitor_id !== '' || $event->user_type !== null || $event->user_id !== null || $event->session_id !== null)->all());
        $this->assertSame(0, DB::table('analytics_visitors')->count());
        $this->assertSame(0, DB::table('analytics_sessions')->count());
    }

    /** A payment that was started before the visit was kept with it is counted as it was, and a command writes it down. */
    public function test_a_payment_that_kept_no_visit_is_counted_all_the_same(): void
    {
        $this->theVisitorPaysOnTheWebsite();
        $payment = PaymentRequest::query()->sole();
        $payment->update(['additional_data' => json_encode(array_diff_key(json_decode($payment->additional_data, true), [VisitOfAPayment::KEPT_WITH_A_PAYMENT_AS => 1]))]);

        $this->theScheduledCommandAsks();

        $this->assertSame((string) DB::table('orders')->sole()->id, DB::table('analytics_events')->where('name', 'order_placed')->sole()->entity_id);
    }

    public function test_what_the_request_itself_records_stays_under_its_own_visit(): void
    {
        $this->newRequest();
        $request = Request::create('/product/1', cookies: [TelemetryRecorder::VISITOR_COOKIE => 'somebody-else'], server: ['HTTP_USER_AGENT' => self::BROWSER]);
        $recorder = app(EventRecorder::class);
        app(VisitorContext::class)->resolve($request);
        $kept = ['visitor' => self::VISITOR, 'session' => 77, 'user_type' => 'guest', 'user_id' => null, 'is_bot' => false, 'is_internal' => false, 'channel' => 'app'];

        app(Analytics::class)->orderPlaced(orderId: 1, amount: 10);
        $recorder->duringTheVisit(kept: $kept, callback: static fn () => app(Analytics::class)->orderPlaced(orderId: 2, amount: 20));
        app(Analytics::class)->orderPlaced(orderId: 3, amount: 30);
        $recorder->flush($request);

        $this->assertSame(['1' => 'somebody-else', '2' => self::VISITOR, '3' => 'somebody-else'], DB::table('analytics_events')->orderBy('entity_id')->pluck('visitor_id', 'entity_id')->all());
    }

    /** MKT-15: the house the shop advertises with hears of it once from the server too, of the buyer and not of the bank, with what the order came to. */
    #[DataProvider('whoeverReportsThePayment')]
    public function test_the_server_tells_an_advertiser_of_the_sale_under_the_event_the_browser_tells(bool $isReported): void
    {
        $this->advertisesWithMeta();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
        $this->withUnencryptedCookie('_fbp', 'fb.1.1.77');
        $this->theVisitorPaysOnTheWebsite();

        $isReported ? $this->theServerOfTheGatewayReports() : $this->theScheduledCommandAsks();
        $this->artisan('ads:tell-sales')->assertSuccessful();
        $this->artisan('ads:tell-sales')->assertSuccessful();

        $order = DB::table('orders')->sole();
        $told = Http::recorded(static fn ($request): bool => str_contains($request->url(), 'graph.facebook.com'));
        $this->assertCount(1, $told);
        $event = $told->first()[0]->data()['data'][0];
        $this->assertSame(["order-{$order->id}", self::BROWSER, 'fb.1.1.77'], [$event['event_id'], $event['user_data']['client_user_agent'], $event['user_data']['fbp']]);
        $this->assertEquals([125.0, 'SAR', (string) $order->id, [['id' => '1', 'quantity' => 1]]], [
            $event['custom_data']['value'], $event['custom_data']['currency'], $event['custom_data']['order_id'], $event['custom_data']['contents'],
        ]);
        $this->assertSame(['told', null], [DB::table('ad_sales')->sole()->status, DB::table('ad_sales')->sole()->marks]);
    }

    public function test_no_advertiser_is_told_of_the_sale_of_a_visitor_who_is_not_measured(): void
    {
        config(['analytics.privacy.respect_do_not_track' => true]);
        $this->advertisesWithMeta();
        $this->theVisitorPaysOnTheWebsite(headers: ['DNT' => '1']);

        $this->theServerOfTheGatewayReports();

        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(0, DB::table('ad_sales')->count());
    }

    private function advertisesWithMeta(): void
    {
        if (!Schema::hasTable('analytic_scripts')) {
            $this->plainTable(name: 'analytic_scripts', columns: 'id name type script_id script is_active created_at updated_at storefront_country');
        }
        (require database_path('migrations/2027_06_01_100400_create_the_sales_told_to_the_advertisers.php'))->up();
        DB::table('analytic_scripts')->insert(['type' => 'meta_pixel', 'script_id' => 1234567, 'is_active' => 1, 'server_key' => Crypt::encryptString('the-key')]);
        $this->setSetting(AdEvents::SWITCH, '1');
        $this->setSetting(AdvertisedGoods::SETTING, json_encode(['categories' => [999], 'products' => []]));
        foreach (array_diff(['category_id', 'sub_category_id', 'sub_sub_category_id', 'category_ids'], Schema::getColumnListing('products')) as $column) {
            Schema::table('products', static fn (Blueprint $table) => $table->string($column)->nullable());
        }
        if (!Schema::hasTable('categories')) {
            $this->plainTable(name: 'categories', columns: 'id name slug parent_id position priority home_status');
        }
        DB::table('products')->update(['category_id' => 1]);
        Cache::flush();
    }

    /** They came by a letter of the shop, and pay from the website's payment page. */
    private function theVisitorPaysOnTheWebsite(array $headers = []): void
    {
        $this->newRequest();
        if ($headers === []) {
            $arrival = Request::create('/?utm_source=newsletter&utm_medium=email', cookies: [TelemetryRecorder::VISITOR_COOKIE => self::VISITOR], server: ['HTTP_USER_AGENT' => self::BROWSER]);
            app(VisitorContext::class)->sessionId($arrival);
            $this->newRequest();
        }

        $address = $this->makeLegacyAddress($this->customer->id);
        $this->flushHeaders();
        $page = $this->actingAs(User::query()->findOrFail($this->customer->id), 'customer')
            ->withCookie(TelemetryRecorder::VISITOR_COOKIE, self::VISITOR)
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->withHeaders(['X-Storefront' => 'SA', 'User-Agent' => self::BROWSER] + $headers)
            ->post(route('customer.web-payment-request'), [
                'payment_method' => self::PAYTABS, 'payment_platform' => 'web', 'customer_id' => $this->customer->id, 'user_id' => $this->customer->id,
                'external_redirect_link' => route('web-payment-success'),
            ])->assertRedirect()->headers->get('Location');
        $this->get($page)->assertRedirect();
        $this->assertSame(0, DB::table('orders')->count());
        $this->newRequest();
    }

    /** No cookie of the visitor, and a client that is no browser. */
    private function theServerOfTheGatewayReports(): void
    {
        $this->defaultCookies = [];
        $this->flushHeaders();
        $this->flushSession();
        auth()->forgetGuards();
        $this->withHeader('User-Agent', 'Java/17.0');
        $this->theBrowserComesBackFrom(self::PAYTABS);
        $this->newRequest();
    }

    private function theScheduledCommandAsks(): void
    {
        $this->defaultCookies = [];
        $this->flushHeaders();
        auth()->forgetGuards();
        $this->app->instance('request', Request::create('/'));
        $this->travel(16)->minutes();
        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();
        $this->newRequest();
    }

    /** What lives as long as one request does. */
    private function newRequest(): void
    {
        foreach ([VisitorContext::class, EventRecorder::class, Analytics::class, PrivacyGate::class, VisitOfAPayment::class, AdEvents::class, AdvertisedGoods::class] as $ofOneRequest) {
            $this->app->forgetInstance($ofOneRequest);
        }
    }
}

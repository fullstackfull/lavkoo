<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\RestAPI\v2\delivery_man\DeliveryManController;
use App\Models\BusinessSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\FakesThePushService;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * Every road of the riders' app that names an order reaches the orders assigned to the rider who asks, and no others. Anything else is one answer,
 * the order was not found, and leaves every row and the customer's telephone as they were.
 */
class ARiderReachesOnlyTheOrdersAssignedToThemTest extends TestCase
{
    use FakesThePushService;
    use OpensTheWholeShop;

    private const PREFIX = 'api/v2/delivery-man/';

    /** @var array<string, array{string, string, array<string, string>}> the road => its verb, what names the order, and what else it asks */
    private const ROADS = [
        'record-location-data' => ['POST', 'order_id', ['longitude' => '46.6', 'latitude' => '24.7', 'location' => 'Riyadh']],
        'order-delivery-history' => ['GET', 'order_id', []],
        'update-order-status' => ['PUT', 'order_id', ['status' => 'delivered']],
        'update-expected-delivery' => ['PUT', 'order_id', ['expected_delivery_date' => '2030-01-01']],
        'update-payment-status' => ['PUT', 'order_id', ['payment_status' => 'paid']],
        'order-update-is-pause' => ['PUT', 'order_id', ['is_pause' => '1', 'cause' => 'nobody is home']],
        'order-item' => ['GET', 'id', []],
        'order-details' => ['GET', 'order_id', []],
        'last-location' => ['GET', 'order_id', []],
        'verify-order-delivery-otp' => ['POST', 'order_id', ['verification_code' => self::CODE]],
        'resend-verification-code' => ['POST', 'order_id', []],
        'order-delivery-verification' => ['POST', 'order_id', []],
    ];

    private const CODE = '482913';

    /** Tables a road could write to: the order, its lines and its trail, whoever is paid by it, and what the customer is told. */
    private const WATCHED = ['orders', 'order_details', 'order_status_histories', 'order_expected_delivery_histories', 'order_edit_histories', 'order_delivery_verifications', 'delivery_histories', 'deliveryman_wallets', 'seller_wallets', 'admin_wallets', 'wallet_transactions', 'users'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class]);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
        Storage::fake('public');
        $this->configureThePushService(privateKey: $this->theThrowawayPrivateKey());

        DB::table('orders')->update(['order_status' => 'out_for_delivery', 'payment_status' => 'unpaid', 'verification_status' => 0, 'verification_code' => self::CODE]);
        DB::table('users')->update(['cm_firebase_token' => 'the-telephone-of-a-customer']);
        BusinessSetting::query()->updateOrCreate(['type' => 'order_verification'], ['value' => 0]);
        Cache::flush();
        $this->withToken(WholeShop::RIDER_TOKEN);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, mixed}> */
    public static function roadsToAnOrderThatIsNotTheirs(): array
    {
        $asked = [];
        foreach (array_keys(self::ROADS) as $road) {
            $asked["$road: the order of another rider"] = [$road, WholeShop::STRANGERS_ORDER];
            $asked["$road: a number that is no order"] = [$road, 987654321];
            $asked["$road: no number"] = [$road, 'an-order'];
        }

        return $asked;
    }

    #[DataProvider('roadsToAnOrderThatIsNotTheirs')]
    public function test_an_order_that_is_not_theirs_is_not_found_and_nothing_moves(string $road, mixed $order): void
    {
        $this->assertNotSame(WholeShop::RIDER_ID, (int) DB::table('orders')->where('id', WholeShop::STRANGERS_ORDER)->value('delivery_man_id'));
        $before = $this->whatIsWritten();

        $answer = $this->ask(road: $road, order: $order);

        $this->assertSame(404, $answer->status(), $answer->getContent());
        $this->assertSame(['errors' => [['code' => 'order', 'message' => translate('order_not_found')]]], $answer->json());
        $this->assertSame($before, $this->whatIsWritten());
        $this->assertSame([], Storage::disk('public')->allFiles());
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function roads(): array
    {
        return array_map(static fn (string $road): array => [$road], array_combine(array_keys(self::ROADS), array_keys(self::ROADS)));
    }

    /** The control: the same question about the rider's own order is answered. */
    #[DataProvider('roads')]
    public function test_the_same_road_answers_for_an_order_that_is_theirs(string $road): void
    {
        $this->assertSame(200, $this->ask(road: $road, order: WholeShop::CUSTOMERS_ORDER)->status());
    }

    /** A road added to the riders' app that names an order belongs in the list above. */
    public function test_every_road_that_names_an_order_is_walked(): void
    {
        $ofTheRiders = collect(Routes::getRoutes()->getRoutes())->filter(static fn (Route $route): bool => str_starts_with($route->uri(), self::PREFIX) && in_array('delivery_man_auth', $route->gatherMiddleware(), true));
        $this->assertGreaterThan(30, $ofTheRiders->count());

        $namingAnOrder = $ofTheRiders
            ->filter(fn (Route $route): bool => preg_match('/order_id\'?\]|->order_id\b|input\(\'order_id|orderAssignedTo/', $this->bodyOf($route)) === 1)
            ->map(static fn (Route $route): string => substr($route->uri(), strlen(self::PREFIX)))->sort()->values()->all();

        $walked = array_keys(self::ROADS);
        sort($walked);
        $this->assertSame($walked, $namingAnOrder);
    }

    private function bodyOf(Route $route): string
    {
        $method = new ReflectionMethod($route->getControllerClass() ?? DeliveryManController::class, $route->getActionMethod());

        return implode('', array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }

    private function ask(string $road, mixed $order): TestResponse
    {
        [$verb, $namedIn, $asks] = self::ROADS[$road];
        $question = [$namedIn => $order, ...$asks];

        return match (true) {
            $verb === 'GET' => $this->getJson('/' . self::PREFIX . "$road?" . http_build_query($question)),
            $road === 'order-delivery-verification' => $this->post('/' . self::PREFIX . $road, [...$question, 'image' => [UploadedFile::fake()->image('door.jpg')]], ['Accept' => 'application/json']),
            default => $this->json($verb, '/' . self::PREFIX . $road, $question),
        };
    }

    /** @return array<string, string> */
    private function whatIsWritten(): array
    {
        $rows = [];
        foreach (self::WATCHED as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        return $rows;
    }
}

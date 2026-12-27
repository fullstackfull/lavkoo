<?php

namespace Tests\Feature\Settings;

use App\Http\Controllers\Admin\Telemetry\DeveloperPortalController;
use App\Models\Admin;
use App\Models\SellerWebhookDelivery;
use App\Services\DeveloperPortal\ApiConsole;
use App\Services\DeveloperPortal\ApiManifest;
use App\Services\DeveloperPortal\ConsoleGuard;
use App\Services\DeveloperPortal\ResponseShapeRecorder;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\SellerWebhookDispatcher;
use App\Services\Platform\PasswordPolicy;
use App\Services\RecaptchaService;
use App\Services\Retention\HistoricalRecords;
use App\Services\Security\OutboundUrlGuard;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Validator;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The doors and the deliveries of the platform, each asked twice: once under one figure of the operator and once under another. */
class WhoGetsInAndWhatIsSentFollowsTheOperatorTest extends TestCase
{
    use SetsAnOperatingRule;

    private const SELLER = 5;

    public function test_a_password_is_as_long_as_the_operator_asks(): void
    {
        foreach ([[8, true], [12, false]] as [$letters, $taken]) {
            $this->operatingRule(key: 'password_minimum_length', value: $letters);
            $this->assertSame($taken, Validator::make(['password' => 'ten-letter'], ['password' => app(PasswordPolicy::class)->rules()])->passes(), "{$letters} letters");
        }
    }

    public function test_a_visitor_scored_below_the_operators_line_does_not_pass(): void
    {
        $this->operatingRule(key: 'language', value: []);
        Http::fake(['www.google.com/recaptcha/*' => Http::response(['success' => true, 'score' => 0.6])]);

        foreach ([['0.5', true], ['0.7', false]] as [$line, $passes]) {
            $this->operatingRule(key: 'recaptcha_minimum_score', value: $line);
            $this->assertSame($passes, RecaptchaService::verify(token: 'a-token'), $line);
        }
    }

    public function test_the_api_answers_as_many_requests_a_minute_as_the_operator_allows(): void
    {
        Routes::middleware('throttle:api-requests')->get('_tests/how-often', static fn (): string => 'here');

        foreach ([60, 90] as $figure) {
            $this->operatingRule(key: 'api_requests_per_minute', value: $figure);
            $this->assertSame((string) $figure, $this->get('_tests/how-often')->assertOk()->headers->get('X-RateLimit-Limit'));
        }
    }

    public function test_a_shop_that_changed_its_bank_waits_as_long_as_the_operator_says(): void
    {
        $this->plainTable(name: 'vendor_bank_change_logs', columns: 'id seller_id previous current cooling_until changed_by changed_by_type ip_address created_at updated_at');
        $this->plainTable(name: 'audit_logs', columns: 'id actor_type actor_id actor_name action subject_type subject_id before after context ip_address user_agent created_at updated_at');

        foreach ([[0, false], [48, true]] as [$hours, $stillWaits]) {
            DB::table('vendor_bank_change_logs')->delete();
            $this->operatingRule(key: 'payout_bank_change_freeze_hours', value: $hours);
            app(PayoutService::class)->recordBankChange(sellerId: self::SELLER, previous: ['account_no' => '1'], current: ['account_no' => '2']);
            $this->travel(1)->days();
            $this->assertSame($stillWaits, app(PayoutService::class)->isInCoolingPeriod(sellerId: self::SELLER), "{$hours} hours");
        }
    }

    public function test_the_days_of_the_stock_movements_are_the_longest_a_country_was_given(): void
    {
        $countries = StorefrontCountry::served();
        $this->operatingRule(key: 'records_kept_days_stock_movements', value: ['SA' => 400]);
        $this->assertSame(array_values(array_diff($countries, ['SA'])), app(HistoricalRecords::class)->countriesThatKeepWithoutEnd(HistoricalRecords::STOCK_MOVEMENTS));

        $this->operatingRule(key: 'records_kept_days_stock_movements', value: ['SA' => 900] + array_fill_keys($countries, 400));
        $this->assertSame(900, app(HistoricalRecords::class)->daysEveryCountryKeeps(HistoricalRecords::STOCK_MOVEMENTS));
    }

    public function test_the_console_is_there_and_writes_only_while_the_operator_lets_it(): void
    {
        $read = ['path' => '/api/v1/config', 'methods' => ['GET'], 'destructive' => false];
        $write = ['path' => '/api/v1/contact', 'methods' => ['POST'], 'destructive' => true];
        $may = static fn (array $endpoint): bool => app(ConsoleGuard::class)->verdict($endpoint, $endpoint['methods'][0])['allowed'];

        $this->operatingRule(key: 'developer_console_enabled', value: false);
        $this->assertFalse($may($read));
        $this->operatingRule(key: 'developer_console_enabled', value: true);
        $this->assertTrue($may($read));

        $this->operatingRule(key: 'developer_console_allow_writes', value: false);
        $this->assertFalse($may($write));
        $this->operatingRule(key: 'developer_console_allow_writes', value: true);
        $this->assertTrue($may($write));
    }

    public function test_an_administrator_sends_as_many_console_requests_a_minute_as_the_operator_allows(): void
    {
        $this->operatingRule(key: 'language', value: []);
        $this->mock(ApiManifest::class)->shouldReceive('endpoint')->andReturn(['id' => 'x', 'path' => '/api/v1/config', 'methods' => ['GET'], 'destructive' => false]);
        $this->mock(ApiConsole::class)->shouldReceive('send')->andReturn(['ok' => true]);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1]), 'admin');
        $send = fn (): JsonResponse => app()->call([app(DeveloperPortalController::class), 'try'], ['request' => Request::create('/', 'POST'), 'id' => 'x']);

        foreach ([[1, [200, 429, 429]], [2, [200, 200, 429]]] as [$figure, $answers]) {
            $this->operatingRule(key: 'developer_console_rate_limit', value: $figure);
            $this->travel(2)->minutes();
            $this->assertSame($answers, [$send()->status(), $send()->status(), $send()->status()], "{$figure} a minute");
        }
    }

    public function test_the_shape_of_an_answer_is_learnt_only_while_the_operator_lets_it(): void
    {
        $this->plainTable(name: 'api_response_shapes', columns: 'id route method status shape samples first_seen_at last_seen_at');
        $request = Request::create('/api/v1/probe');
        $request->setRouteResolver(static fn (): Route => new Route('GET', 'api/v1/probe', []));

        foreach ([[false, 0], [true, 1]] as [$learns, $rows]) {
            $this->operatingRule(key: 'developer_record_response_shapes', value: $learns);
            $this->app->forgetInstance(ResponseShapeRecorder::class);
            app(ResponseShapeRecorder::class)->record($request, new JsonResponse(['name' => 'x']));
            $this->assertSame($rows, DB::table('api_response_shapes')->count());
        }
    }

    public function test_a_failed_webhook_is_tried_again_after_the_operators_minutes_and_given_up_after_the_operators_attempts(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->theShopHasAWebhook();

        foreach ([[2, 10], [2, 30]] as [$attempts, $minutes]) {
            $this->operatingRule(key: 'webhook_max_attempts', value: $attempts);
            $this->operatingRule(key: 'webhook_backoff_minutes', value: $minutes);
            $delivery = $this->aDelivery();

            app(SellerWebhookDispatcher::class)->attempt($delivery);
            $this->assertSame([SellerWebhookDelivery::STATUS_PENDING, $minutes], [$delivery->status, (int) round(now()->diffInMinutes($delivery->next_attempt_at))]);
            app(SellerWebhookDispatcher::class)->attempt($delivery);
            $this->assertSame([SellerWebhookDelivery::STATUS_FAILED, null], [$delivery->status, $delivery->next_attempt_at]);
        }

        $this->operatingRule(key: 'webhook_max_attempts', value: 3);
        $delivery = $this->aDelivery();
        app(SellerWebhookDispatcher::class)->attempt($delivery);
        app(SellerWebhookDispatcher::class)->attempt($delivery);
        $this->assertSame(SellerWebhookDelivery::STATUS_PENDING, $delivery->status);
    }

    public function test_the_server_of_a_shop_is_waited_for_as_many_seconds_as_the_operator_says(): void
    {
        $waited = [];
        Http::fake(static function (mixed $request, array $options) use (&$waited): mixed {
            $waited[] = $options['timeout'];

            return Http::response('', 200);
        });
        $this->theShopHasAWebhook();

        foreach ([4, 25] as $seconds) {
            $this->operatingRule(key: 'webhook_timeout_seconds', value: $seconds);
            app(SellerWebhookDispatcher::class)->attempt($this->aDelivery());
        }

        $this->assertSame([4, 25], $waited);
    }

    private function theShopHasAWebhook(): void
    {
        $this->freezeTime();
        $this->mock(OutboundUrlGuard::class)->shouldReceive('check')->andReturn(['allowed' => true]);
        $this->plainTable(name: 'seller_webhooks', columns: 'id seller_id name url events secret status consecutive_failures last_success_at last_failure_at disabled_at disabled_reason created_at updated_at');
        $this->plainTable(name: 'seller_webhook_deliveries', columns: 'id webhook_id seller_id event payload status attempts response_body error next_attempt_at delivered_at response_code created_at updated_at');
        DB::table('seller_webhooks')->insert(['id' => 1, 'seller_id' => self::SELLER, 'url' => 'https://shop.example/hook', 'secret' => 'x', 'status' => 'active', 'consecutive_failures' => 0]);
    }

    private function aDelivery(): SellerWebhookDelivery
    {
        return SellerWebhookDelivery::create(['webhook_id' => 1, 'seller_id' => self::SELLER, 'event' => 'order.placed', 'payload' => ['id' => 1], 'status' => SellerWebhookDelivery::STATUS_PENDING, 'attempts' => 0]);
    }
}

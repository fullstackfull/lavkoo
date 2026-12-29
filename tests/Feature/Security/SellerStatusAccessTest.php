<?php

namespace Tests\Feature\Security;

use App\Events\VendorRegistrationEvent;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Seller;
use App\Services\VendorService;
use App\Utils\Helpers;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A seller's status decides whether anything they hold still works, and a change of status ends what they were holding.
 *
 * The v2 seller API looked a seller up by the token alone, so a seller who was rejected or set back to pending after signing in kept full
 * access (balance-withdraw included) until someone happened to press suspend, the one transition that used to rotate the token. The web
 * sign-in gate looked up (email OR phone) but authenticated by email, so another seller's phone that spelled a pending seller's e-mail
 * address made the gate read the wrong row.
 *
 * The app's own sign-in named the state before it asked for the password: the `pending` branch of RestAPI/v3/seller/auth/LoginController
 * stood in front of `attempt()`, so the review sentence and `loginStatus: pending` came back for any password, and the setup guide was
 * written for any address that matched a seller row. The two sibling logins were read and make no such answer: the delivery man's
 * (RestAPI/v2/delivery_man/auth/LoginController::login) folds "not active" and "wrong password" into one sentence, and the customer's
 * (RestAPI/v1/auth/PassportAuthController::login) checks the credential first and names nothing but the throttle before it.
 */
class SellerStatusAccessTest extends TestCase
{
    use BuildsSellerSchema;
    use RestoresLanguageFiles;

    private const PASSWORD = 'Aa1!aaaaaa';

    private const EMAIL = 'owner@example.test';

    private const TOKEN = 'a-seller-session-token-longer-than-thirty-characters';

    private const NOT_APPROVED = ['rejected', 'pending', 'suspended'];

    private int $sellerCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildSellerSchema();
        $this->withoutMiddleware([
            ThrottleRequests::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
        Event::fake([VendorRegistrationEvent::class]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function statusesThatAreNotApproved(): array
    {
        return array_combine(self::NOT_APPROVED, array_map(static fn (string $status): array => [$status], self::NOT_APPROVED));
    }

    private function seller(array $attributes = []): int
    {
        $this->sellerCount++;

        return DB::table('sellers')->insertGetId(array_merge([
            'f_name' => 'Seller',
            'l_name' => (string) $this->sellerCount,
            'phone' => '05000000' . str_pad((string) $this->sellerCount, 2, '0', STR_PAD_LEFT),
            'email' => "seller{$this->sellerCount}@example.test",
            'password' => bcrypt(self::PASSWORD),
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function column(int $sellerId, string $column): mixed
    {
        return DB::table('sellers')->where('id', $sellerId)->value($column);
    }

    private function v2Login(): string
    {
        return $this->postJson('/api/v2/seller/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertOk()->json('token');
    }

    private function useTokenOnV2(string $token): int
    {
        return $this->putJson('/api/v2/seller/cm-firebase-token', ['cm_firebase_token' => 'a-device'], ['Authorization' => 'Bearer ' . $token])->getStatusCode();
    }

    private function requestWithdrawalOnV2(string $token): int
    {
        return $this->postJson('/api/v2/seller/balance-withdraw', ['amount' => 10], ['Authorization' => 'Bearer ' . $token])->getStatusCode();
    }

    private function adminSetsStatus(int $sellerId, string $status): void
    {
        app(VendorController::class)->updateStatus(new Request(['id' => $sellerId, 'status' => $status]));
    }

    private function signInOnTheWeb(string $email, string $password = self::PASSWORD): TestResponse
    {
        return $this->post('/vendor/auth/login', ['email' => $email, 'password' => $password]);
    }

    private function signInOnTheApp(string $email = self::EMAIL, string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v3/seller/auth/login', ['email' => $email, 'password' => $password]);
    }

    private function shopFor(int $sellerId): void
    {
        DB::table('shops')->insert([
            'seller_id' => $sellerId,
            'author_type' => 'seller',
            'name' => 'Shop ' . $sellerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function setupGuideOf(int $sellerId): mixed
    {
        return DB::table('shops')->where('seller_id', $sellerId)->value('setup_guide_app');
    }

    private function assertToastedError(TestResponse $response, string $message): void
    {
        $response->assertSessionHas('laravel-toaster-magic::messages', static fn (array $messages): bool => $messages[0]['type'] === 'error' && $messages[0]['message'] === $message);
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_a_v2_token_is_refused_once_the_seller_is_not_approved(string $status): void
    {
        $sellerId = $this->seller(['status' => $status, 'auth_token' => self::TOKEN]);

        $this->assertSame(401, $this->useTokenOnV2(self::TOKEN));

        $this->assertNull($this->column($sellerId, 'cm_firebase_token'));
    }

    public function test_a_v2_token_works_for_an_approved_seller(): void
    {
        $sellerId = $this->seller(['auth_token' => self::TOKEN]);

        $this->assertSame(200, $this->useTokenOnV2(self::TOKEN));

        $this->assertSame('a-device', $this->column($sellerId, 'cm_firebase_token'));
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_a_v2_withdrawal_request_is_refused_once_the_seller_is_not_approved(string $status): void
    {
        $this->seller(['status' => $status, 'auth_token' => self::TOKEN]);

        $this->assertSame(401, $this->requestWithdrawalOnV2(self::TOKEN));
    }

    public function test_an_approved_seller_gets_past_the_v2_withdrawal_authentication(): void
    {
        $this->seller(['auth_token' => self::TOKEN]);

        $this->assertSame(202, $this->requestWithdrawalOnV2(self::TOKEN), 'with no bank details the route answers 202, which is only reached after the token was accepted');
    }

    public function test_the_token_helpers_resolve_an_approved_seller_and_nobody_else(): void
    {
        $approved = $this->seller(['auth_token' => self::TOKEN . '-approved']);
        foreach (self::NOT_APPROVED as $status) {
            $this->seller(['status' => $status, 'auth_token' => self::TOKEN . '-' . $status]);
        }
        $requestFor = static fn (string $suffix): Request => Request::create('/', 'GET', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN . '-' . $suffix]);

        $this->assertSame($approved, Helpers::getSellerByToken($requestFor('approved'))?->id);
        $this->assertSame(1, Helpers::get_seller_by_token($requestFor('approved'))['success']);
        foreach (self::NOT_APPROVED as $status) {
            $this->assertNull(Helpers::getSellerByToken($requestFor($status)), "a {$status} seller must not resolve from their token");
            $this->assertSame(0, Helpers::get_seller_by_token($requestFor($status))['success'], "a {$status} seller must not resolve from their token");
        }
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_a_seller_who_leaves_approved_gets_a_new_token(string $status): void
    {
        $sellerId = $this->seller(['auth_token' => self::TOKEN]);

        Seller::query()->findOrFail($sellerId)->update(['status' => $status]);

        $this->assertSame($status, $this->column($sellerId, 'status'));
        $this->assertNotSame(self::TOKEN, $this->column($sellerId, 'auth_token'));
        $this->assertNotEmpty($this->column($sellerId, 'auth_token'));
    }

    public function test_a_seller_keeps_the_token_when_the_status_does_not_change(): void
    {
        $sellerId = $this->seller(['auth_token' => self::TOKEN]);

        Seller::query()->findOrFail($sellerId)->update(['f_name' => 'Renamed', 'status' => 'approved']);

        $this->assertSame('Renamed', $this->column($sellerId, 'f_name'));
        $this->assertSame(self::TOKEN, $this->column($sellerId, 'auth_token'));
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_an_admin_changing_the_status_ends_the_seller_session(string $status): void
    {
        $sellerId = $this->seller(['auth_token' => self::TOKEN]);

        $this->adminSetsStatus($sellerId, $status);

        $this->assertSame($status, $this->column($sellerId, 'status'));
        $this->assertNotSame(self::TOKEN, $this->column($sellerId, 'auth_token'));
        $this->assertSame(401, $this->useTokenOnV2(self::TOKEN));
    }

    public function test_the_bulk_status_change_ends_the_seller_sessions_too(): void
    {
        $sellerId = $this->seller(['auth_token' => self::TOKEN]);

        app(VendorController::class)->bulkUpdateStatus(new Request(['ids' => [$sellerId], 'status' => 'rejected']));

        $this->assertSame('rejected', $this->column($sellerId, 'status'));
        $this->assertNotSame(self::TOKEN, $this->column($sellerId, 'auth_token'));
    }

    public function test_deleting_an_approved_seller_suspends_them_and_ends_their_session(): void
    {
        $sellerId = $this->seller(['auth_token' => self::TOKEN]);

        app(VendorController::class)->destroy($sellerId);

        $deleted = Seller::withTrashed()->findOrFail($sellerId);
        $this->assertSame('suspended', $deleted->status);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertNotSame(self::TOKEN, DB::table('sellers')->where('id', $sellerId)->value('auth_token'));
    }

    public function test_a_seller_who_was_rejected_and_approved_again_signs_in_again_and_works(): void
    {
        $sellerId = $this->seller(['email' => self::EMAIL]);
        $firstToken = $this->v2Login();
        $this->assertSame(200, $this->useTokenOnV2($firstToken));

        $this->adminSetsStatus($sellerId, 'rejected');
        $this->assertSame(401, $this->useTokenOnV2($firstToken), 'a rejected seller keeps nothing of the session');

        $this->adminSetsStatus($sellerId, 'approved');
        $this->assertSame(401, $this->useTokenOnV2($firstToken), 'approving again does not bring the old session back');
        $secondToken = $this->v2Login();
        $this->assertNotSame($firstToken, $secondToken);
        $this->assertSame(200, $this->useTokenOnV2($secondToken));
    }

    public function test_a_pending_seller_cannot_sign_in_on_the_web_through_another_sellers_phone(): void
    {
        $this->seller(['status' => 'pending', 'phone' => self::EMAIL, 'password' => bcrypt('Another1!password')]);
        $this->seller(['status' => 'pending', 'email' => self::EMAIL]);

        $response = $this->signInOnTheWeb(self::EMAIL);

        $this->assertGuest('seller');
        $this->assertToastedError($response, translate('Not_approve_yet') . '!');
    }

    public function test_an_approved_seller_signs_in_on_the_web_even_when_another_sellers_phone_looks_like_their_email(): void
    {
        $this->seller(['status' => 'pending', 'phone' => self::EMAIL, 'password' => bcrypt('Another1!password')]);
        $approvedId = $this->seller(['email' => self::EMAIL]);

        $this->signInOnTheWeb(self::EMAIL)->assertRedirect(route('vendor.dashboard.index'));

        $this->assertAuthenticatedAs(Seller::query()->findOrFail($approvedId), 'seller');
    }

    public function test_an_approved_seller_signs_in_on_the_web(): void
    {
        $sellerId = $this->seller(['email' => self::EMAIL]);

        $this->signInOnTheWeb(self::EMAIL)->assertRedirect(route('vendor.dashboard.index'));

        $this->assertAuthenticatedAs(Seller::query()->findOrFail($sellerId), 'seller');
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_a_seller_who_is_not_approved_does_not_sign_in_on_the_web_with_the_right_password(string $status): void
    {
        $this->seller(['status' => $status, 'email' => self::EMAIL]);

        $response = $this->signInOnTheWeb(self::EMAIL)->assertRedirect();

        $this->assertGuest('seller');
        $this->assertToastedError($response, translate('Not_approve_yet') . '!');
    }

    public function test_an_approved_seller_with_the_wrong_password_does_not_sign_in_on_the_web(): void
    {
        $this->seller(['email' => self::EMAIL]);

        $response = $this->signInOnTheWeb(self::EMAIL, 'Wrong1!password')->assertRedirect();

        $this->assertGuest('seller');
        $this->assertToastedError($response, translate('credentials_doesnt_match'));
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_the_vendor_login_service_authenticates_only_an_approved_seller(string $status): void
    {
        $this->seller(['status' => $status, 'email' => self::EMAIL]);

        $signedIn = app(VendorService::class)->isLoginSuccessful(email: self::EMAIL, password: self::PASSWORD, rememberToken: false);

        $this->assertFalse($signedIn);
        $this->assertGuest('seller');
    }

    public function test_the_vendor_login_service_authenticates_an_approved_seller(): void
    {
        $sellerId = $this->seller(['email' => self::EMAIL]);

        $signedIn = app(VendorService::class)->isLoginSuccessful(email: self::EMAIL, password: self::PASSWORD, rememberToken: false);

        $this->assertTrue($signedIn);
        $this->assertAuthenticatedAs(Seller::query()->findOrFail($sellerId), 'seller');
    }

    public function test_a_pending_seller_is_not_named_to_a_caller_who_does_not_know_the_password(): void
    {
        $this->seller(['status' => 'pending', 'email' => self::EMAIL]);

        $response = $this->signInOnTheApp(password: 'Wrong1!password')->assertUnauthorized();

        $this->assertSame('unauthorized', $response->json('loginStatus'));
        $this->assertSame(translate('invalid_credential'), $response->json('errors.0.message'));
    }

    public function test_a_pending_address_and_an_address_nobody_holds_answer_the_same_without_the_password(): void
    {
        $this->seller(['status' => 'pending', 'email' => self::EMAIL]);

        $pending = $this->signInOnTheApp(password: 'Wrong1!password');
        $nobody = $this->signInOnTheApp(email: 'nobody@example.test', password: 'Wrong1!password');

        $this->assertSame(401, $pending->getStatusCode());
        $this->assertSame($nobody->getStatusCode(), $pending->getStatusCode());
        $this->assertSame($nobody->json(), $pending->json(), 'the answer must not say which addresses belong to a seller');
    }

    public function test_a_pending_seller_who_proves_who_they_are_still_gets_the_review_sentence(): void
    {
        $this->seller(['status' => 'pending', 'email' => self::EMAIL]);

        $response = $this->signInOnTheApp()->assertUnauthorized();

        $this->assertSame('pending', $response->json('loginStatus'), 'the app reads this to route to its waiting screen');
        $this->assertStringContainsString(translate('your_account_is_in_review_process'), (string) $response->json('errors.0.message'));
        $this->assertGuest('seller');
    }

    #[DataProvider('statusesThatAreNotApproved')]
    public function test_no_status_but_approved_is_handed_a_token_on_the_app(string $status): void
    {
        $this->seller(['status' => $status, 'email' => self::EMAIL]);

        $response = $this->signInOnTheApp()->assertUnauthorized();

        $this->assertNull($response->json('token'));
        $this->assertGuest('seller');
    }

    /**
     * The five steps and their values. The ORDER they are stored in is the engine's, not this code's, so it is not asserted.
     *
     * `shops.setup_guide_app` is a native `json` column (`2025_05_19_125200`), and MySQL's JSON type normalises an object's keys
     * rather than keeping the bytes it was handed: it sorts them by length, then by value. So the writer's literal order --
     * `shop_setup, add_new_product, order_setup, withdraw_setup, payment_information` -- comes back as
     * `shop_setup, order_setup, withdraw_setup, add_new_product, payment_information` on MySQL 8, which is that rule exactly
     * (10, 11, 14, 15, 19 characters). On SQLite a `json` column is TEXT and the bytes survive, so an order-sensitive assertion
     * passes there and fails on the engine production runs. Measured: job 151756523708 of run 49318815231, the one failure in
     * 8,116 tests.
     *
     * Nothing reads these keys in order. `RestAPI\v3\seller\SellerController::updateSetupGuideApp()` decodes the object, sets one
     * key BY NAME and writes it back, and the app reads each step by name; the panel's own guide is built in code by
     * `app/Utils/panel-helpers.php`, not from this column. So `ksort` here drops a property the storage owns while keeping both the
     * key set and the types, which is what the test is for.
     */
    public function test_an_approved_seller_signing_in_on_the_app_is_given_the_setup_guide(): void
    {
        $sellerId = $this->seller(['email' => self::EMAIL]);
        $this->shopFor($sellerId);

        $this->signInOnTheApp()->assertOk()->assertJsonStructure(['token']);

        $guide = json_decode((string) $this->setupGuideOf($sellerId), true);
        $this->assertIsArray($guide, 'the column holds no JSON object at all');
        ksort($guide);

        $this->assertSame(
            ['add_new_product' => 0, 'order_setup' => 0, 'payment_information' => 0, 'shop_setup' => 0, 'withdraw_setup' => 0],
            $guide,
            'the five steps, each not yet done; the order they are stored in is the engine\'s',
        );
    }

    public function test_a_sign_in_that_fails_writes_no_setup_guide(): void
    {
        $sellerId = $this->seller(['status' => 'pending', 'email' => self::EMAIL]);
        $this->shopFor($sellerId);

        $this->signInOnTheApp(password: 'Wrong1!password')->assertUnauthorized();

        $this->assertNull($this->setupGuideOf($sellerId), 'a caller who has proved nothing writes nothing');
    }

    public function test_a_seller_who_is_still_in_review_is_given_no_setup_guide(): void
    {
        $sellerId = $this->seller(['status' => 'pending', 'email' => self::EMAIL]);
        $this->shopFor($sellerId);

        $this->signInOnTheApp()->assertUnauthorized();

        $this->assertNull($this->setupGuideOf($sellerId), 'the guide belongs to the sign-in that hands out a token');
    }
}

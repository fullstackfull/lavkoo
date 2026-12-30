<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\RestAPI\v1\auth\ForgotPasswordController;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\ZenderSetting;
use App\Services\ZenderOtpService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CapturesLogRecords;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\UsesAnApplicationKeyOfItsOwn;
use Tests\TestCase;

/** The page of Zender says "it is asked first and the provider answers when it fails". That holds for every code, and for a secret that the shop can no longer open. */
class TheOtherSmsSenderIsAskedWhenZenderFailsTest extends TestCase
{
    use CapturesLogRecords;
    use OpensTheWholeShop;
    use UsesAnApplicationKeyOfItsOwn;

    private const ZENDER = 'https://zender.test/api/send/sms';

    private const OTHER = 'https://api.releans.com/v2/message';

    private const SECRET = 'example-gateway-secret';

    private const CUSTOMER = '+966500000005';

    private const SELLER = '+966511111121';

    /** What each of the two answers; a closure reads it, because of several fakes the first one wins. */
    private int $zenderAnswers = 500;

    private int $otherAnswers = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        $this->useAnApplicationKeyOfItsOwn();
        config(['app.mode' => 'live']);

        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['phone' => self::CUSTOMER]);
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['phone' => self::SELLER]);
        DB::table('password_resets')->delete();
        DB::table('phone_or_email_verifications')->delete();
        foreach (['firebase_otp_verification' => json_encode(['status' => 0]), 'vendor_forgot_password_method' => 'phone', 'forgot_password_verification' => 'phone', 'otp_resend_time' => '0'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        DB::table('addon_settings')->where('settings_type', 'sms_config')->delete();
        DB::table('zender_settings')->delete();
        ZenderSetting::create([
            'enabled' => true, 'base_url' => 'https://zender.test', 'secret' => self::SECRET, 'type' => 'sms', 'message' => 'Your code is {{otp}}', 'expire' => 300, 'mode' => 'credits', 'gateway' => '1',
        ]);
        Cache::flush();

        Http::fake(fn (HttpRequest $asked) => match ($asked->url()) {
            self::ZENDER => Http::response(['status' => $this->zenderAnswers], $this->zenderAnswers),
            self::OTHER => Http::response([], $this->otherAnswers),
        });
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string}> who asks for a code and the telephone it goes to */
    public static function codes(): array
    {
        return [
            'a customer in the app' => ['aCustomerInTheApp', self::CUSTOMER],
            'a customer in the app, by the older action' => ['aCustomerInTheAppByTheOlderAction', self::CUSTOMER],
            'a customer who signs in with a code' => ['aCustomerWhoSignsInWithACode', self::CUSTOMER],
            'a customer on the website' => ['aCustomerOnTheWebsite', self::CUSTOMER],
            'a customer on the website, once more' => ['aCustomerOnTheWebsiteOnceMore', self::CUSTOMER],
            'a seller in the app' => ['aSellerInTheApp', self::SELLER],
            'a seller in the panel' => ['aSellerInThePanel', self::SELLER],
        ];
    }

    private function aCustomerInTheApp(): bool
    {
        return $this->postJson('/api/v1/auth/forgot-password', ['email_or_phone' => self::CUSTOMER, 'type' => 'phone'])->isOk();
    }

    /** No route reaches it today. */
    private function aCustomerInTheAppByTheOlderAction(): bool
    {
        $answer = app(ForgotPasswordController::class)->reset_password_request(new Request(['identity' => self::CUSTOMER]));

        return $answer->getData(true)['message'] === translate('OTP_sent_successfully');
    }

    private function aCustomerWhoSignsInWithACode(): bool
    {
        return $this->postJson('/api/v1/auth/check-phone', ['phone' => self::CUSTOMER])->isOk();
    }

    private function aCustomerOnTheWebsite(): bool
    {
        $this->from('/customer/auth/recover-password')->post('/customer/auth/forgot-password', ['identity' => self::CUSTOMER])->assertRedirect();

        return DB::table('password_resets')->where('identity', self::CUSTOMER)->exists();
    }

    private function aCustomerOnTheWebsiteOnceMore(): bool
    {
        $this->from('/customer/auth/recover-password')->post('/customer/auth/resend-otp-reset-password', ['identity' => base64_encode(self::CUSTOMER)])->assertRedirect();

        return collect(session('toastr::messages'))->pluck('type')->all() === ['success'];
    }

    private function aSellerInTheApp(): bool
    {
        return $this->postJson('/api/v3/seller/auth/forgot-password', ['identity' => self::SELLER])->assertOk()->json('message') === 'otp sent successfully.';
    }

    private function aSellerInThePanel(): bool
    {
        return $this->postJson('/vendor/auth/forgot-password/index', ['identity' => self::SELLER], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('success') !== null;
    }

    /** @return list<string> the telephones the other sender was asked to write to */
    private function theOtherWroteTo(): array
    {
        return Http::recorded(static fn (HttpRequest $asked): bool => $asked->url() === self::OTHER)->map(static fn (array $exchange): string => $exchange[0]['mobile'])->values()->all();
    }

    private function thereIsAnotherSender(): void
    {
        DB::table('addon_settings')->insert([
            'id' => 'the-other-sender', 'key_name' => 'releans', 'settings_type' => 'sms_config', 'mode' => 'live', 'is_active' => 1,
            'live_values' => json_encode(['status' => 1, 'api_key' => 'example-key', 'from' => 'Shop', 'otp_template' => 'Your code is #OTP#']),
        ]);
    }

    private function theSecretNoLongerOpens(): void
    {
        $this->useAnApplicationKeyOfItsOwn();
    }

    #[DataProvider('codes')]
    public function test_the_other_sender_carries_the_code_when_zender_refuses(string $who, string $telephone): void
    {
        $this->thereIsAnotherSender();

        $this->assertTrue($this->$who());

        $this->assertSame([$telephone], $this->theOtherWroteTo());
    }

    #[DataProvider('codes')]
    public function test_the_other_sender_carries_the_code_when_the_secret_does_not_open(string $who, string $telephone): void
    {
        $this->thereIsAnotherSender();
        $this->theSecretNoLongerOpens();

        $this->assertTrue($this->$who());

        $this->assertSame([$telephone], $this->theOtherWroteTo());
    }

    /** Whoever waits for a code that never left is told so. */
    #[DataProvider('codes')]
    public function test_a_code_that_neither_of_them_took_is_not_said_to_be_on_its_way(string $who): void
    {
        $this->thereIsAnotherSender();
        $this->otherAnswers = 500;

        $this->assertFalse($this->$who());
    }

    #[DataProvider('codes')]
    public function test_the_other_sender_is_not_asked_when_zender_took_the_code(string $who): void
    {
        $this->thereIsAnotherSender();
        $this->zenderAnswers = 200;

        $this->assertTrue($this->$who());

        $this->assertSame([], $this->theOtherWroteTo());
    }

    public function test_a_secret_that_does_not_open_sends_nothing_and_is_told_in_the_log_without_its_value(): void
    {
        $this->theSecretNoLongerOpens();
        $records = $this->captureLog();

        $this->assertFalse(app(ZenderOtpService::class)->send(self::CUSTOMER, '482913'));

        Http::assertNothingSent();
        $written = json_encode($records->getRecords());
        $this->assertStringContainsString('zender.secret_does_not_open', $written);
        $this->assertStringNotContainsString((string) $this->stored(), $written);
    }

    private function stored(): ?string
    {
        return DB::table('zender_settings')->value('secret');
    }

    private function asTheOwner(): static
    {
        return $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin')->withoutMiddleware();
    }

    private function save(?string $secret): TestResponse
    {
        return $this->asTheOwner()->put('/admin/zender/settings', [
            'enabled' => '1', 'base_url' => 'https://zender.test', 'secret' => $secret, 'type' => 'sms', 'message' => 'The code is {{otp}}', 'expire' => 300, 'mode' => 'credits', 'gateway' => '1',
        ])->assertRedirect(route('admin.zender.settings'));
    }

    public function test_the_page_opens_and_says_that_the_stored_secret_does_not_open(): void
    {
        view()->share('errors', new ViewErrorBag());
        $said = translate('the_stored_zender_secret_does_not_open_with_the_app_key_of_this_shop_enter_it_once_more');
        $this->asTheOwner()->get('/admin/otp/settings')->assertOk()->assertDontSee($said);

        $this->theSecretNoLongerOpens();

        $this->asTheOwner()->get('/admin/otp/settings')->assertOk()->assertSee($said);
        $this->asTheOwner()->postJson('/admin/zender/test', ['phone' => self::CUSTOMER])->assertStatus(422)->assertJsonPath('message', $said);
        Http::assertNothingSent();
    }

    /** The key may come back, so what was sealed with it is not touched by saving something else. */
    public function test_saving_without_a_secret_keeps_the_stored_one_as_it_is(): void
    {
        $before = $this->stored();

        $this->save(secret: null);
        $this->assertSame($before, $this->stored());
        $this->save(secret: self::SECRET);
        $this->assertSame($before, $this->stored(), 'the same secret is not written anew');

        $this->theSecretNoLongerOpens();
        $this->save(secret: null);
        $this->assertSame($before, $this->stored());
        $this->assertSame('The code is {{otp}}', DB::table('zender_settings')->value('message'));
    }

    public function test_a_new_secret_takes_the_place_of_one_that_does_not_open(): void
    {
        $this->theSecretNoLongerOpens();
        $this->zenderAnswers = 200;

        $this->save(secret: 'the-new-secret');

        $this->assertStringNotContainsString('the-new-secret', $this->stored());
        $this->assertTrue(app(ZenderOtpService::class)->send(self::CUSTOMER, '482913'));
        Http::assertSent(static fn (HttpRequest $asked): bool => $asked['secret'] === 'the-new-secret');
    }
}

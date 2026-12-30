<?php

namespace Tests\Feature\Security;

use App\Events\EmailVerificationEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** The codes a customer types into the app after registering have the six digits its field has places for (SEC-18). */
final class ACodeOfTheAppHasSixDigitsTest extends CustomerAuthTestCase
{
    private const TEMPORARY_TOKEN = 'temporary-token-of-the-customer';

    private const EMAIL = 'layla.victim@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.mode' => 'live']);
        $this->makeCustomer(['temporary_token' => self::TEMPORARY_TOKEN]);
        DB::table('business_settings')->insert([['type' => 'otp_resend_time', 'value' => '0'], ['type' => 'mail_config', 'value' => json_encode(['status' => 1])]]);
        Cache::flush();
        clearWebConfigCacheKeys();
        Event::fake([EmailVerificationEvent::class]);
    }

    public function test_a_code_for_the_telephone_has_six_digits(): void
    {
        $this->postJson('/api/v1/auth/resend-otp-check-phone', ['temporary_token' => self::TEMPORARY_TOKEN, 'phone' => '0500000005'])->assertOk();

        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', (string) DB::table('phone_or_email_verifications')->latest('id')->value('token'));
    }

    public function test_a_code_for_the_address_has_six_digits_and_the_letter_holds_the_code_and_nothing_else(): void
    {
        DB::table('phone_or_email_verifications')->insert(['phone_or_email' => self::EMAIL, 'token' => '1111', 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $this->postJson('/api/v1/auth/resend-otp-check-email', ['temporary_token' => self::TEMPORARY_TOKEN, 'email' => self::EMAIL])->assertOk();

        $code = (string) DB::table('phone_or_email_verifications')->where('phone_or_email', self::EMAIL)->value('token');
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $code);
        Event::assertDispatched(EmailVerificationEvent::class, static fn (EmailVerificationEvent $event): bool => (string) $event->data['verificationCode'] === $code);
    }
}

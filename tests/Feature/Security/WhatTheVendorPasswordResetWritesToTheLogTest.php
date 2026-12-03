<?php

namespace Tests\Feature\Security;

use App\Models\ZenderSetting;
use App\Services\ZenderOtpService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * What the vendor password reset actually writes to the application log when it sends a one-time code (A2-05).
 *
 * **The scan that stood for this was about a file with no log calls.** {@see OtpLoggingTest::test_the_vendor_password_reset_logs_no_code}
 * reads `Vendor\Auth\ForgotPasswordController` and asserts that none of its `Log::` calls records a code -- and that controller makes
 * ZERO `Log::` calls, so the loop ran over nothing and the case passed on an empty set. It could never have failed, and it says nothing
 * about the reset, because the reset does not log: it hands the seller's phone and the code to `ZenderOtpService::send()`, and THAT is
 * where the eleven log calls are.
 *
 * So this class drives the sender, with the HTTP layer faked so nothing reaches a gateway, and reads the log the way an operator would:
 * every `MessageLogged` event of the send, message and context flattened to text, searched for the code and for the phone. The criterion
 * names both nouns, and only one of them is clean.
 *
 * The composition is pinned separately, by reading the controller, because driving the whole web reset would need the
 * `zender_settings` table, the recaptcha and firebase settings and a seller session before it reached the one line that matters.
 */
class WhatTheVendorPasswordResetWritesToTheLogTest extends TestCase
{
    private const RESET = 'app/Http/Controllers/Vendor/Auth/ForgotPasswordController.php';

    /** A number and a code that cannot be confused with anything else in a log line. */
    private const PHONE = '+966512340987';

    private const CODE = '481593';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('zender_settings');
        Schema::create('zender_settings', static function ($table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('base_url')->nullable();
            $table->text('secret')->nullable();
            $table->string('type')->nullable();
            $table->text('message')->nullable();
            $table->integer('expire')->nullable();
            $table->integer('priority')->nullable();
            $table->string('account')->nullable();
            $table->string('mode')->nullable();
            $table->string('device')->nullable();
            $table->string('gateway')->nullable();
            $table->integer('sim')->nullable();
            $table->timestamps();
        });

        Http::fake(['*' => Http::response(['status' => 200], 200)]);
    }

    private function gatewayOfType(string $type): void
    {
        ZenderSetting::create([
            'enabled' => true,
            'base_url' => 'https://gateway.example.invalid',
            'secret' => 'a-secret',
            'type' => $type,
            'message' => 'Your code is {{otp}}',
            'priority' => 2,
            'account' => 'an-account',
            'mode' => 'credits',
            'gateway' => 'a-gateway',
        ]);
    }

    /** Everything the send wrote to the log, message and context together, as one searchable string. */
    private function theLogOfSendingTheCode(): string
    {
        $written = [];
        Event::listen(static function (MessageLogged $logged) use (&$written): void {
            $written[] = $logged->message . ' ' . json_encode($logged->context);
        });

        app(ZenderOtpService::class)->send(self::PHONE, self::CODE);

        $this->assertNotSame([], $written, 'the send wrote nothing to the log at all, so this class is now reading an empty page');

        return implode("\n", $written);
    }

    public function test_the_sms_send_writes_no_one_time_code_to_the_log(): void
    {
        $this->gatewayOfType('sms');

        $this->assertStringNotContainsString(
            self::CODE,
            $this->theLogOfSendingTheCode(),
            'the one-time code of a seller password reset is in the application log, so whoever can read the log can take the account',
        );
    }

    public function test_the_whatsapp_send_writes_no_one_time_code_to_the_log(): void
    {
        $this->gatewayOfType('whatsapp');

        $this->assertStringNotContainsString(
            self::CODE,
            $this->theLogOfSendingTheCode(),
            'the one-time code of a seller password reset is in the application log, so whoever can read the log can take the account',
        );
    }

    /**
     * TODAY'S BEHAVIOUR, NOT A DECISION, and the half of the criterion that is false.
     *
     * The SMS sender logs `'phone' => $phone` outright and the WhatsApp sender logs a payload whose `secret` and `message` are hidden
     * and whose `recipient` is not. So the destination of every seller password reset is written to the log in clear, which is the
     * telephone number of a seller of this platform next to the fact that their password was being reset.
     *
     * It is pinned rather than redacted because redacting it is a change to production code on a security path, which this branch may
     * not make without the owner. Whoever does it comes here and turns these two cases into the ban the two above already are:
     * `docs/gcc/tracker/owner-decisions.md`.
     */
    public function test_current_behaviour_both_senders_write_the_sellers_phone_number_to_the_log(): void
    {
        $this->gatewayOfType('sms');
        $this->assertStringContainsString(
            self::PHONE,
            $this->theLogOfSendingTheCode(),
            'the SMS sender no longer writes the phone: make this case the ban it should be',
        );

        ZenderSetting::query()->delete();
        $this->gatewayOfType('whatsapp');
        $this->assertStringContainsString(
            self::PHONE,
            $this->theLogOfSendingTheCode(),
            'the WhatsApp sender no longer writes the recipient: make this case the ban it should be',
        );
    }

    public function test_the_reset_hands_this_sender_the_sellers_phone_and_the_code(): void
    {
        $reset = (string) file_get_contents(base_path(self::RESET));

        $this->assertMatchesRegularExpression(
            '/app\(ZenderOtpService::class\)->send\(\s*\$request\[\x27identity\x27\],\s*\$token\s*\)/',
            $reset,
            'the vendor password reset no longer hands the identity and the token to this sender, so what this class measures is no longer what the reset does',
        );
        $this->assertMatchesRegularExpression(
            '/\$token = \(config\(\x27app.mode\x27\) == \x27live\x27\) \? random_int\(/',
            $reset,
            'the token the reset sends is no longer the one-time code this class stands in for',
        );
    }
}

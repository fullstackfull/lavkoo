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

    /**
     * What the faked gateway answers. A property read by one closure stub rather than a `Http::fake()` per case: `fake()` APPENDS
     * stubs and the FIRST match wins, so a catch-all registered in setUp silently shadows anything a case registers later -- which
     * is how the echo case below first passed its own fake and read the setUp answer.
     */
    private array $gatewayAnswer = ['status' => 200];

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

        Http::fake(fn () => Http::response($this->gatewayAnswer, 200));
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
     * **This was the half of the criterion that was false, and it is a ban now.** The SMS sender logged `'phone' => $phone` outright
     * and the WhatsApp sender logged a payload whose `secret` and `message` were hidden and whose `recipient` was not -- so the
     * destination of every seller password reset was in the log in clear, the telephone number of a seller of this platform next to
     * the fact that their password was being reset. Both now pass the payload through
     * {@see \App\Services\Security\LoggableMessagingPayload}, which is the owner's recommended option 1 of
     * `docs/gcc/tracker/owner-decisions.md` item 20: mask, do not drop.
     *
     * The second assertion of each pair is why masking rather than dropping was chosen, and it is the one that would catch somebody
     * taking option 2 by accident: the log must still show that a send was attempted, and to which number it went as far as the last
     * three digits, because that is the only record there is of the attempt.
     */
    public function test_neither_sender_writes_the_sellers_phone_number_to_the_log(): void
    {
        foreach (['sms', 'whatsapp'] as $type) {
            ZenderSetting::query()->delete();
            $this->gatewayOfType($type);

            $log = $this->theLogOfSendingTheCode();

            $this->assertStringNotContainsString(
                self::PHONE,
                $log,
                "the {$type} sender writes the seller's telephone number to the log beside the fact that their password was being reset",
            );
            $this->assertStringNotContainsString(
                '51234',
                $log,
                "enough of the seller's number survives in the {$type} log to dial it",
            );
            $this->assertStringContainsString(
                '987',
                $log,
                "the {$type} send is no longer recorded at all: the masked destination is the only record that it was attempted",
            );
        }
    }

    /**
     * **The far side of the round trip, which redacting the request alone does not cover.** Both senders write the gateway's answer to
     * the log verbatim, and a gateway is free to echo back what it was handed -- Zender's send endpoints return the queued message. So
     * the answer is faked here the way a gateway that echoes would really answer, and the log is read for the same two nouns. Without
     * {@see \App\Services\Security\LoggableMessagingPayload::ofResponse} these cases hold the code in full.
     */
    public function test_neither_sender_writes_a_code_the_gateway_echoed_back(): void
    {
        foreach (['sms', 'whatsapp'] as $type) {
            $this->gatewayAnswer = [
                'status' => 200,
                'message' => 'API call success',
                'data' => [
                    'id' => 9182,
                    'message' => 'Your code is ' . self::CODE,
                    'recipient' => self::PHONE,
                    'status' => 'queued',
                ],
            ];

            ZenderSetting::query()->delete();
            $this->gatewayOfType($type);

            $log = $this->theLogOfSendingTheCode();

            $this->assertStringNotContainsString(
                self::CODE,
                $log,
                "the {$type} gateway echoed the code back and it was written to the log, so the round trip leaks what the request no longer does",
            );
            $this->assertStringNotContainsString(
                self::PHONE,
                $log,
                "the {$type} gateway echoed the destination back and it was written to the log in clear",
            );
            $this->assertStringContainsString(
                'API call success',
                $log,
                "the {$type} answer is no longer readable in the log at all, which is what the response log call exists for",
            );
            $this->assertStringContainsString(
                '9182',
                $log,
                "the gateway's own identifier for the {$type} send was removed too: only what we sent it should be",
            );
        }
    }

    public function test_the_reset_hands_this_sender_the_sellers_phone_and_the_code(): void
    {
        $reset = (string) file_get_contents(base_path(self::RESET));

        $this->assertMatchesRegularExpression(
            '/app\(ZenderOtpService::class\)->send\(\s*\$vendor\[\x27phone\x27\],\s*\$token\s*\)/',
            $reset,
            'the vendor password reset no longer hands the phone of the shop and the token to this sender, so what this class measures is no longer what the reset does',
        );
        $this->assertMatchesRegularExpression(
            '/\$token = \(config\(\x27app.mode\x27\) == \x27live\x27\) \? random_int\(/',
            $reset,
            'the token the reset sends is no longer the one-time code this class stands in for',
        );
    }
}

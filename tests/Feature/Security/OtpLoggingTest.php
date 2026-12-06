<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/**
 * A one-time code, and the text of the message that carries it, must never reach the application log: whoever can read the log could
 * then reset the password of the account. This pins the two places that used to write them (the vendor password reset and the SMS and
 * WhatsApp gateway service) so that a log call cannot start to record a code again.
 */
class OtpLoggingTest extends TestCase
{
    private const VENDOR_RESET = 'app/Http/Controllers/Vendor/Auth/ForgotPasswordController.php';

    private const GATEWAY = 'app/Services/ZenderOtpService.php';

    /** The admin screen that sends through the same gateway, and which no test pinned until round 9. */
    private const ADMIN_SCREEN = 'app/Http/Controllers/Admin/ZenderSettingController.php';

    /**
     * **This scan is over an EMPTY SET, and saying so is the point.** The vendor reset makes no `Log::` call at all, so the loop below
     * runs zero times and could not fail; the count is asserted so that the day somebody adds a log call there, this case stops being
     * vacuous and starts being a ban. What the reset actually puts in the log is measured by driving its sender:
     * {@see WhatTheVendorPasswordResetWritesToTheLogTest}.
     */
    public function test_the_vendor_password_reset_makes_no_log_call_at_all(): void
    {
        $this->assertCount(
            0,
            $this->logCalls(self::VENDOR_RESET),
            'the vendor password reset now logs something: read it, and if it may stay, make the case below the ban it is written as',
        );
    }

    public function test_the_vendor_password_reset_logs_no_code(): void
    {
        foreach ($this->logCalls(self::VENDOR_RESET) as $call) {
            $this->assertDoesNotMatchRegularExpression(
                '/[\'"][a-z_]*(?:token|otp|code)[a-z_]*[\'"]\s*=>/i',
                $call,
                'a log call in the vendor password reset records a code or token',
            );
        }
    }

    public function test_the_gateway_logs_neither_the_message_nor_a_code(): void
    {
        foreach ($this->logCalls(self::GATEWAY) as $call) {
            $this->assertDoesNotMatchRegularExpression(
                '/[\'"](?:message|token|otp|code)[\'"]\s*=>\s*\$(?:message|token|otp|code)\b/i',
                $call,
                'a log call in the gateway service records the message that carries the code',
            );
        }
    }

    /**
     * The three replacements the gateway used to write out by hand (`secret`, `message`, and nothing for the destination) are now one
     * call, so that the admin screen below could be held to the same rule rather than to a copy of it. What the call DOES is read in
     * {@see \Tests\Unit\Security\LoggableMessagingPayloadTest}; what is read here is that the sender still uses it.
     */
    public function test_the_gateway_builds_its_whatsapp_log_payload_with_the_shared_redaction(): void
    {
        $source = (string) file_get_contents(base_path(self::GATEWAY));

        $this->assertStringContainsString('$debugPayload = LoggableMessagingPayload::of(payload: $payload);', $source);
        $this->assertStringContainsString('use App\Services\Security\LoggableMessagingPayload;', $source);
    }

    /**
     * **The general ban, and the one that catches a log call nobody thought about.** Neither the sender nor the admin screen may hand
     * a `Log::` call the payload that goes to the gateway: that array holds the credential, the message that carries the code and the
     * destination number. A new log site has to build its loggable copy first, whatever it calls it.
     */
    public function test_no_log_call_in_either_file_is_handed_the_payload_that_goes_to_the_gateway(): void
    {
        foreach ([self::GATEWAY, self::ADMIN_SCREEN] as $file) {
            foreach ($this->logCalls($file) as $call) {
                $this->assertDoesNotMatchRegularExpression(
                    '/=>\s*\$payload\b/',
                    $call,
                    "a log call in {$file} writes the payload that is sent to the gateway, which holds the credential, the message and the number",
                );
            }
        }
    }

    /**
     * **This was false and is a ban now.** `ZenderSettingController` is the screen an operator uses to check the SAME gateway, and it
     * built a real six-digit code, substituted it into the configured template and logged the whole payload with only `secret`
     * hidden -- so `Zender WhatsApp Request` held the CODE and the RECIPIENT's number, in a file no test pinned until round 9. Both
     * of its log sites now build their payload with the shared redaction, which is option (a) of
     * `docs/gcc/tracker/owner-decisions.md` round 9 item 1, the half of that item that changes no outbound message.
     */
    public function test_the_admin_test_sends_write_neither_the_one_time_code_nor_the_recipient_to_the_log(): void
    {
        $source = (string) file_get_contents(base_path(self::ADMIN_SCREEN));

        $this->assertSame(
            2,
            substr_count($source, '$debugPayload = LoggableMessagingPayload::of(payload: $payload);'),
            'one of the two admin test sends no longer redacts its log payload, or a third has appeared without doing so',
        );
        $this->assertStringNotContainsString(
            '$debugPayload[\'secret\'] = \'***HIDDEN***\';',
            $source,
            'the admin screen is hiding fields by hand again, which is how the message and the recipient were missed the first time',
        );

        $logged = 0;

        foreach ($this->logCalls(self::ADMIN_SCREEN) as $call) {
            if (str_contains($call, 'Request')) {
                $this->assertStringContainsString("'payload' => \$debugPayload,", $call, 'a request log call writes something other than the redacted copy');
                $logged++;
            }
        }

        $this->assertSame(2, $logged, 'the two request log calls of the admin screen are not both there: this guard needs re-measuring');
    }

    /**
     * TODAY'S BEHAVIOUR, NOT A DECISION, and the half of round 9 item 1 that is still open. The SMS branch computes `$testOtp` and
     * `$message` from the configured template and then sends NEITHER: the payload carries the literal `'Test SMS from Postman'`. An
     * operator who tests their SMS settings is told the gateway works without their own template ever being sent, and a template the
     * gateway would have refused passes the test.
     *
     * The log half of that item is closed above. This half is not touched here because it changes what is really sent to a messaging
     * gateway from an admin screen, which is option (b) and the owner's to take; the dead `$testOtp` is the symptom, and whoever
     * takes (b) should use it rather than delete it.
     */
    public function test_current_behaviour_the_admin_sms_test_send_sends_a_message_nobody_configured(): void
    {
        $source = (string) file_get_contents(base_path(self::ADMIN_SCREEN));

        $this->assertStringContainsString("\$testOtp = random_int(100000, 999999);", $source);
        $this->assertStringContainsString("'message' => 'Test SMS from Postman',", $source, 'the SMS test send now sends something configured: re-measure this finding and close owner item 1');
    }

    /** @return list<string> the source text of every Log:: call of the file, from the call to its closing brackets */
    private function logCalls(string $relativePath): array
    {
        $source = (string) file_get_contents(base_path($relativePath));
        $this->assertNotSame('', $source, "{$relativePath} was not found: the scan would pass on nothing");

        preg_match_all('/Log::(?:info|debug|notice|warning|error|critical)\s*\(.*?\);/s', $source, $matches);

        return $matches[0];
    }
}

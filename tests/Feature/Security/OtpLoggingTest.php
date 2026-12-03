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

    public function test_the_gateway_hides_the_message_in_the_whatsapp_debug_payload(): void
    {
        $source = (string) file_get_contents(base_path(self::GATEWAY));

        $this->assertStringContainsString("\$debugPayload['message'] = '***HIDDEN***';", $source);
    }

    /**
     * TODAY'S BEHAVIOUR, NOT A DECISION. The gateway SERVICE hides the message in its debug payload, and the admin screen that sends
     * through the same gateway does not: `ZenderSettingController::testSend` builds a real six-digit code, substitutes it into the
     * configured template, and writes the whole payload -- message and recipient -- to the log with only `secret` hidden.
     *
     * So A2-05's criterion ("the application log never holds a one-time code or the SMS text that carries it") is false in this tree,
     * in a file no test pinned. The code is a TEST code rather than a customer's, which is why this is a reported finding and not a
     * stopped line, and it is for the owner: see `docs/gcc/tracker/owner-decisions.md`.
     *
     * The assertions name the exact lines, so whoever redacts them has to come back here and turn this into the ban it should be.
     */
    public function test_current_behaviour_the_admin_whatsapp_test_send_writes_the_one_time_code_and_the_recipient_into_the_log(): void
    {
        $source = (string) file_get_contents(base_path(self::ADMIN_SCREEN));

        $this->assertStringContainsString("\$testOtp = random_int(100000, 999999);", $source);
        $this->assertStringContainsString("'message' => \$message,", $source, 'the WhatsApp payload no longer carries the substituted template');
        $this->assertStringContainsString("'recipient' => \$request->phone,", $source);
        $this->assertStringContainsString("\$debugPayload = \$payload;\n    \$debugPayload['secret'] = '***HIDDEN***';", $source, 'only the secret is hidden: the message and the recipient are not');
        $this->assertStringNotContainsString("\$debugPayload['message'] = '***HIDDEN***';", $source, 'the admin screen now hides the message too -- make this test the ban, as the service\'s is');

        foreach ($this->logCalls(self::ADMIN_SCREEN) as $call) {
            if (str_contains($call, 'WhatsApp Request')) {
                $this->assertStringContainsString("'payload' => \$debugPayload,", $call, 'the WhatsApp request log no longer writes the payload');

                return;
            }
        }

        $this->fail('the WhatsApp request log call is gone: this finding needs re-measuring');
    }

    /**
     * TODAY'S BEHAVIOUR, NOT A DECISION, and a second thing in the same method: the SMS branch computes `$testOtp` and `$message` from
     * the configured template and then sends neither. The payload carries the literal `'Test SMS from Postman'`, so an operator testing
     * their SMS settings is told the gateway works without the template they configured ever being exercised -- and the destination
     * phone number still reaches the log.
     */
    public function test_current_behaviour_the_admin_sms_test_send_logs_the_recipient_and_sends_a_message_nobody_configured(): void
    {
        $source = (string) file_get_contents(base_path(self::ADMIN_SCREEN));

        $this->assertStringContainsString("'message' => 'Test SMS from Postman',", $source, 'the SMS test send now sends something configured: re-measure this finding');
        $this->assertStringContainsString("'phone' => \$request->phone,", $source);

        foreach ($this->logCalls(self::ADMIN_SCREEN) as $call) {
            if (str_contains($call, 'Zender SMS Request')) {
                $this->assertStringContainsString("'payload' => \$debugPayload,", $call);

                return;
            }
        }

        $this->fail('the SMS request log call is gone: this finding needs re-measuring');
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

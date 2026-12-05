<?php

namespace Tests\Unit\Security;

use App\Services\Security\LoggableMessagingPayload;
use PHPUnit\Framework\TestCase;

/**
 * What a messaging-gateway payload may look like once it is in the application log (A2-05).
 *
 * The three nouns of the criterion are asserted one at a time, on the two payload shapes this platform actually sends: the SMS form
 * (`phone`, `message`) and the WhatsApp multipart form (`recipient`, `message`, `account`). A pure class, so each rule is read here
 * rather than through a gateway, a session or a settings table -- the senders' own behaviour is read by
 * {@see \Tests\Feature\Security\WhatTheVendorPasswordResetWritesToTheLogTest}, which drives them and reads the log events.
 */
class LoggableMessagingPayloadTest extends TestCase
{
    private const CODE = '481593';

    private const PHONE = '+966512340987';

    private function smsPayload(): array
    {
        return [
            'secret' => 'the-gateway-credential',
            'mode' => 'credits',
            'phone' => self::PHONE,
            'message' => 'Your code is ' . self::CODE,
            'priority' => 0,
            'gateway' => 'a-gateway',
        ];
    }

    private function whatsAppPayload(): array
    {
        return [
            'secret' => 'the-gateway-credential',
            'account' => 'an-account',
            'recipient' => self::PHONE,
            'type' => 'text',
            'message' => 'Your code is ' . self::CODE,
            'priority' => 2,
        ];
    }

    public function test_the_message_that_carries_the_code_is_replaced_in_both_payload_shapes(): void
    {
        foreach (['sms' => $this->smsPayload(), 'whatsapp' => $this->whatsAppPayload()] as $shape => $payload) {
            $loggable = LoggableMessagingPayload::of(payload: $payload);

            $this->assertSame(LoggableMessagingPayload::HIDDEN, $loggable['message'], "the {$shape} message reaches the log");
            $this->assertStringNotContainsString(
                self::CODE,
                json_encode($loggable),
                "the one-time code is somewhere in the {$shape} payload a log would keep, so whoever reads the log can use it",
            );
        }
    }

    public function test_the_gateway_credential_is_replaced_in_both_payload_shapes(): void
    {
        foreach (['sms' => $this->smsPayload(), 'whatsapp' => $this->whatsAppPayload()] as $shape => $payload) {
            $loggable = LoggableMessagingPayload::of(payload: $payload);

            $this->assertSame(LoggableMessagingPayload::HIDDEN, $loggable['secret'], "the {$shape} credential reaches the log");
            $this->assertStringNotContainsString('the-gateway-credential', json_encode($loggable));
        }
    }

    public function test_the_destination_is_masked_rather_than_dropped_so_a_send_can_still_be_matched_to_a_ticket(): void
    {
        $sms = LoggableMessagingPayload::of(payload: $this->smsPayload());
        $whatsApp = LoggableMessagingPayload::of(payload: $this->whatsAppPayload());

        foreach (['phone' => $sms['phone'], 'recipient' => $whatsApp['recipient']] as $key => $masked) {
            $this->assertNotSame(self::PHONE, $masked, "the destination under {$key} is in the log in clear");
            $this->assertStringNotContainsString('51234', $masked, "enough of the number survives under {$key} to dial it");
            $this->assertStringEndsWith('987', $masked, "nothing of the number survives under {$key}, so a send cannot be matched to a support ticket");
        }
    }

    /**
     * The keys an operator debugs with are the reason the log call exists at all: a payload whose every value is hidden is the same
     * as no log call, which is the option this one was chosen over.
     */
    public function test_what_is_not_a_credential_a_message_or_a_destination_is_left_alone(): void
    {
        $sms = LoggableMessagingPayload::of(payload: $this->smsPayload());

        $this->assertSame('credits', $sms['mode']);
        $this->assertSame('a-gateway', $sms['gateway']);
        $this->assertSame(0, $sms['priority']);

        $whatsApp = LoggableMessagingPayload::of(payload: $this->whatsAppPayload());

        $this->assertSame('an-account', $whatsApp['account']);
        $this->assertSame('text', $whatsApp['type']);
    }

    public function test_the_keys_of_the_payload_are_the_keys_of_the_log_line(): void
    {
        $payload = $this->whatsAppPayload();

        $this->assertSame(array_keys($payload), array_keys(LoggableMessagingPayload::of(payload: $payload)));
    }

    /** A gateway that names the destination differently must not slip past: the senders disagree on the key already. */
    public function test_every_name_the_senders_use_for_a_destination_is_masked(): void
    {
        foreach (['phone', 'recipient', 'mobile', 'whatsapp', 'to', 'number', 'msisdn', 'Recipient', 'PHONE'] as $key) {
            $loggable = LoggableMessagingPayload::of(payload: [$key => self::PHONE]);

            $this->assertNotSame(self::PHONE, $loggable[$key], "a destination under {$key} reaches the log in clear");
        }
    }

    /** A gateway that echoes the queued message back puts the code in the log from the far side, under keys nobody chose. */
    public function test_what_the_gateway_echoes_back_is_taken_out_of_its_answer_at_any_depth(): void
    {
        $answer = [
            'status' => 200,
            'message' => 'API call success',
            'data' => [
                'id' => 9182,
                'message' => 'Your code is ' . self::CODE,
                'recipient' => self::PHONE,
                'nested' => [['echo' => 'Your code is ' . self::CODE]],
            ],
        ];

        $loggable = LoggableMessagingPayload::ofResponse(
            body: $answer,
            message: 'Your code is ' . self::CODE,
            code: self::CODE,
            destination: self::PHONE,
        );

        $flat = json_encode($loggable);

        $this->assertStringNotContainsString(self::CODE, $flat, 'the echoed code is in the answer a log would keep');
        $this->assertStringNotContainsString(self::PHONE, $flat, 'the echoed destination is in the answer in clear');
        $this->assertSame('API call success', $loggable['message'], "the gateway's own words were removed with ours");
        $this->assertSame(9182, $loggable['data']['id'], "the gateway's identifier for the send was removed");
        $this->assertSame(200, $loggable['status']);
    }

    public function test_a_raw_text_answer_is_redacted_too_because_a_failed_decode_is_logged_as_a_string(): void
    {
        $redacted = LoggableMessagingPayload::ofResponse(
            body: '<html>queued: Your code is ' . self::CODE . ' to ' . self::PHONE . '</html>',
            message: 'Your code is ' . self::CODE,
            code: self::CODE,
            destination: self::PHONE,
        );

        $this->assertStringNotContainsString(self::CODE, (string) $redacted);
        $this->assertStringNotContainsString(self::PHONE, (string) $redacted);
        $this->assertStringContainsString('queued:', (string) $redacted);
    }

    /** An echo of the code alone, as an integer, under a key of the gateway's choosing. */
    public function test_a_code_echoed_on_its_own_is_taken_out_whether_it_is_text_or_a_number(): void
    {
        foreach ([self::CODE, (int) self::CODE] as $echoed) {
            $loggable = LoggableMessagingPayload::ofResponse(
                body: ['ref' => $echoed],
                message: 'Your code is ' . self::CODE,
                code: self::CODE,
                destination: self::PHONE,
            );

            $this->assertSame(LoggableMessagingPayload::HIDDEN, $loggable['ref']);
        }
    }

    /**
     * A short code would make the replacement take more of the answer than it leaves -- '200' would blank the status of every send --
     * so under four characters only the message and the destination are removed. Stated here so the bound is a decision and not a bug.
     */
    public function test_a_code_too_short_to_remove_safely_is_left_to_the_message_and_the_destination(): void
    {
        $loggable = LoggableMessagingPayload::ofResponse(
            body: ['status' => 200, 'echo' => 'sent 200'],
            message: 'your code is 200',
            code: '200',
            destination: self::PHONE,
        );

        $this->assertSame(200, $loggable['status'], 'a three-character code blanked the gateway status');
        $this->assertSame('sent 200', $loggable['echo']);
    }

    public function test_an_answer_with_nothing_of_ours_in_it_is_logged_exactly_as_it_arrived(): void
    {
        $answer = ['status' => 200, 'message' => 'API call success', 'data' => ['id' => 9182]];

        $this->assertSame(
            $answer,
            LoggableMessagingPayload::ofResponse(body: $answer, message: 'Your code is ' . self::CODE, code: self::CODE, destination: self::PHONE),
        );
    }

    public function test_an_empty_or_missing_destination_is_left_as_it_was(): void
    {
        $this->assertSame(['phone' => ''], LoggableMessagingPayload::of(payload: ['phone' => '']));
        $this->assertSame(['phone' => null], LoggableMessagingPayload::of(payload: ['phone' => null]));
        $this->assertSame([], LoggableMessagingPayload::of(payload: []));
    }
}

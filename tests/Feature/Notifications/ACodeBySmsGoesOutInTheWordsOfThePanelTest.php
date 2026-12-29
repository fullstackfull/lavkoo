<?php

namespace Tests\Feature\Notifications;

use App\Traits\SmsGateway;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\Support\SmsRequestsOnHold;
use Tests\TestCase;

/** Paradox and SignalWire sent "Your otp is 4321." whatever text was saved for them, though the panel asks for a text and shows it as what customers see. */
final class ACodeBySmsGoesOutInTheWordsOfThePanelTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plainTable(name: 'addon_settings', columns: 'id key_name settings_type live_values test_values mode is_active');
        SmsRequestsOnHold::hold(isHolding: true);
    }

    protected function tearDown(): void
    {
        SmsRequestsOnHold::hold(isHolding: false);
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function gateways(): array
    {
        return ['paradox' => ['paradox'], 'signal_wire' => ['signal_wire']];
    }

    #[DataProvider('gateways')]
    public function test_the_text_saved_for_the_gateway_is_the_text_that_leaves(string $gateway): void
    {
        $this->assertSame('رمزك في متجرنا هو 4321 & لا تعطه لأحد', $this->wordsSentThrough(gateway: $gateway, saved: ['otp_template' => 'رمزك في متجرنا هو #OTP# & لا تعطه لأحد']));
    }

    #[DataProvider('gateways')]
    public function test_a_gateway_without_a_text_of_its_own_sends_what_it_has_always_sent(string $gateway): void
    {
        foreach (['nothing saved' => [], 'an empty text' => ['otp_template' => ''], 'a text without the code' => ['otp_template' => 'Welcome']] as $what => $saved) {
            $this->assertSame('Your otp is 4321.', $this->wordsSentThrough(gateway: $gateway, saved: $saved), $what);
        }
    }

    /** @param array<string, string> $saved */
    private function wordsSentThrough(string $gateway, array $saved): string
    {
        $settings = ['status' => 1, 'api_key' => 'k', 'sender_id' => 's', 'project_id' => 'p', 'token' => 't', 'space_url' => 'sms.test', 'from' => 'SHOP'];
        DB::table('addon_settings')->delete();
        DB::table('addon_settings')->insert(['id' => '1', 'key_name' => $gateway, 'settings_type' => 'sms_config', 'live_values' => json_encode($saved + $settings)]);
        SmsRequestsOnHold::hold(isHolding: true);

        $sender = new class {
            use SmsGateway;
        };
        $this->assertSame('success', $sender::send('+96550000001', '4321'));
        $this->assertCount(1, SmsRequestsOnHold::$bodies);

        if ($gateway === 'paradox') {
            return json_decode(SmsRequestsOnHold::$bodies[0], true)['message'];
        }
        parse_str(SmsRequestsOnHold::$bodies[0], $fields);

        return $fields['Body'];
    }
}

<?php

namespace Tests\Feature\Notifications;

use App\Utils\SMSModule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What the platform says of a one-time code follows what the SMS gateway answered. Any answer at all was read as a message on its way: a refused
 * key, an empty balance, an error page. Two gateways were waited for without an end, with the customer at the form.
 */
class ACodeThatNoGatewayTookIsNotToldAsSentTest extends TestCase
{
    private const SETTINGS = [
        'status' => 1, 'from' => 'LAVKOO', 'otp_template' => 'Your code & nothing else: #OTP#', 'api_key' => 'k', 'api_secret' => 's', 'template_id' => 't1', 'auth_key' => 'a',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id')->nullable();
            $table->string('key_name');
            $table->string('settings_type');
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
        });
    }

    /** @return array<string, array{string, string, array<string, mixed>, array<string, mixed>}> the gateway, the word its message holds, what it answers when it took it and when it did not */
    public static function gateways(): array
    {
        return [
            'nexmo' => ['nexmo', 'to=%2B96550000001', ['messages' => [['status' => '0', 'message-id' => '1']]], ['messages' => [['status' => '9', 'error-text' => 'Quota exceeded']]]],
            '2factor' => ['2factor', '/SMS/%2B96550000001/4321/', ['Status' => 'Success', 'Details' => '1'], ['Status' => 'Error', 'Details' => 'Invalid API Key']],
            'msg91' => ['msg91', '{"OTP":"4321"}', ['type' => 'success'], ['type' => 'error', 'message' => 'authkey is missing']],
            'releans' => ['releans', 'mobile=%2B96550000001', ['status' => 'success'], ['status' => 'success']],
            'alphanet_sms' => ['alphanet_sms', '96550000001', ['error' => 0, 'msg' => 'Request successfully submitted'], ['error' => 405, 'msg' => 'Authorization required']],
        ];
    }

    #[DataProvider('gateways')]
    public function test_a_code_is_sent_when_the_gateway_took_it(string $gateway, string $word, array $took): void
    {
        $this->sendThrough($gateway);
        Http::fake(['*' => Http::response($took)]);

        $this->assertSame('success', SMSModule::send('+96550000001', '4321'));
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url() . ' ' . $request->body(), $word));
    }

    #[DataProvider('gateways')]
    public function test_a_code_is_not_sent_when_the_gateway_refused_or_did_not_answer(string $gateway, string $word, array $took, array $refused): void
    {
        $this->sendThrough($gateway);
        $answers = ['no key' => Http::response(['error' => 'refused'], 401), 'an error page' => Http::response('<html>Down</html>', 503), 'nobody' => fn () => throw new ConnectionException('timed out')];
        if ($refused !== $took) {
            $answers['refused with a 200'] = Http::response($refused);
        }

        foreach ($answers as $how => $answer) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake(['*' => $answer]);
            $this->assertSame('error', SMSModule::send('+96550000001', '4321'), $how);
        }
    }

    #[DataProvider('gateways')]
    public function test_no_gateway_is_waited_for_without_an_end(string $gateway, string $word, array $took): void
    {
        $this->sendThrough($gateway);
        $seconds = null;
        Http::fake(function (Request $request, array $options) use (&$seconds, $took) {
            $seconds = [$options['connect_timeout'] ?? 0, $options['timeout'] ?? 0];

            return Http::response($took);
        });

        SMSModule::send('+96550000001', '4321');
        $this->assertSame([5, 15], $seconds);
    }

    private function sendThrough(string $gateway): void
    {
        DB::table('addon_settings')->insert(['id' => '1', 'key_name' => $gateway, 'settings_type' => 'sms_config', 'live_values' => json_encode(self::SETTINGS)]);
    }
}

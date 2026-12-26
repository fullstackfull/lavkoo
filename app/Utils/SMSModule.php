<?php

namespace App\Utils;

use App\Services\Notification\NotificationProfiles;
use App\Services\Settings\StoredCredentials;
use Closure;
use Exception;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Twilio\Http\CurlClient;
use Twilio\Rest\Client;
use Modules\Gateways\Traits\SmsGateway;

class SMSModule
{
    /** A customer stands at the form while their code is sent. */
    private const SECONDS_TO_REACH = 5;

    private const SECONDS_TO_ANSWER = 15;

    /**
     * A one-time code leaves through the gateway of the market the request is being served from, where that market has an account of its own
     * (I1-02): the published gateway module reads the one shared `sms_config` and knows nothing about markets, so a market with its own
     * account is sent through the gateway chain below, which does. Every market without one, and every market while the switch is off, goes
     * exactly where it goes today.
     */
    public static function sendCentralizedSMS($phone, $token)
    {
        $paymentPublishedStatus = config('get_payment_publish_status') ?? 0;
        $marketHasItsOwnGateways = app(NotificationProfiles::class)->for(channel: NotificationProfiles::SMS) !== null;

        return $paymentPublishedStatus == 1 && !$marketHasItsOwnGateways ? SmsGateway::send($phone, $token) : SMSModule::send($phone, $token);
    }

    public static function send($receiver, $otp): string
    {
        $config = self::get_settings('twilio');
        if (isset($config) && $config['status'] == 1) {
            return self::twilio($receiver, $otp);
        }

        $config = self::get_settings('nexmo');
        if (isset($config) && $config['status'] == 1) {
            return self::nexmo($receiver, $otp);
        }

        $config = self::get_settings('2factor');
        if (isset($config) && $config['status'] == 1) {
            return self::two_factor($receiver, $otp);
        }

        $config = self::get_settings('msg91');
        if (isset($config) && $config['status'] == 1) {
            return self::msg_91($receiver, $otp);
        }

        $config = self::get_settings('releans');
        if (isset($config) && $config['status'] == 1) {
            return self::releans($receiver, $otp);
        }

        $config = self::get_settings('alphanet_sms');
        if (isset($config) && $config['status'] == 1) {
            return self::alphanet_sms($receiver, $otp);
        }

        return 'not_found';
    }

    public static function twilio($receiver, $otp): string
    {
        $config = self::get_settings('twilio');
        $response = 'error';
        if (isset($config) && $config['status'] == 1) {
            $message = str_replace("#OTP#", $otp, $config['otp_template']);
            $sid = $config['sid'];
            $token = $config['token'];
            try {
                $twilio = new Client($sid, $token, httpClient: new CurlClient([CURLOPT_CONNECTTIMEOUT => self::SECONDS_TO_REACH, CURLOPT_TIMEOUT => self::SECONDS_TO_ANSWER]));
                $twilio->messages
                    ->create($receiver, // to
                        array(
                            "messagingServiceSid" => $config['messaging_service_sid'],
                            "body" => $message
                        )
                    );
                $response = 'success';
            } catch (Exception $exception) {
                Log::warning('sms.refused', ['gateway' => 'twilio', 'why' => class_basename($exception)]);
            }
        }
        return $response;
    }

    public static function nexmo($receiver, $otp): string
    {
        $config = self::get_settings('nexmo');
        if (!isset($config) || $config['status'] != 1) {
            return 'error';
        }

        return self::ask(
            gateway: 'nexmo',
            call: fn (PendingRequest $http): Response => $http->asForm()->post('https://rest.nexmo.com/sms/json', [
                'from' => $config['from'],
                'text' => str_replace('#OTP#', $otp, $config['otp_template']),
                'to' => $receiver,
                'api_key' => $config['api_key'],
                'api_secret' => $config['api_secret'],
            ]),
            refuses: static fn (Response $answer): bool => (int) $answer->json('messages.0.status', 0) !== 0,
        );
    }

    public static function two_factor($receiver, $otp): string
    {
        $config = self::get_settings('2factor');
        if (!isset($config) || $config['status'] != 1) {
            return 'error';
        }

        return self::ask(
            gateway: '2factor',
            call: fn (PendingRequest $http): Response => $http->get(
                "https://2factor.in/API/V1/{$config['api_key']}/SMS/" . urlencode($receiver) . "/$otp/" . urlencode($config['otp_template'] ?? ''),
            ),
            refuses: static fn (Response $answer): bool => $answer->json('Status') === 'Error',
        );
    }

    public static function msg_91($receiver, $otp): string
    {
        $config = self::get_settings('msg91');
        if (!isset($config) || $config['status'] != 1) {
            return 'error';
        }

        return self::ask(
            gateway: 'msg91',
            call: fn (PendingRequest $http): Response => $http->withBody(json_encode(['OTP' => (string) $otp]), 'application/json')->send(
                'GET',
                "https://api.msg91.com/api/v5/otp?template_id={$config['template_id']}&mobile=" . str_replace('+', '', $receiver) . "&authkey={$config['auth_key']}",
            ),
            refuses: static fn (Response $answer): bool => $answer->json('type') === 'error',
        );
    }

    public static function releans($receiver, $otp): string
    {
        $config = self::get_settings('releans');
        if (!isset($config) || $config['status'] != 1) {
            return 'error';
        }

        return self::ask(
            gateway: 'releans',
            call: fn (PendingRequest $http): Response => $http->withOptions(['allow_redirects' => true])->withToken($config['api_key'])->asForm()->post('https://api.releans.com/v2/message', [
                'sender' => $config['from'],
                'mobile' => $receiver,
                'content' => str_replace('#OTP#', $otp, $config['otp_template']),
            ]),
        );
    }

    public static function alphanet_sms($receiver, $otp): string
    {
        $config = self::get_settings('alphanet_sms');
        if (!isset($config) || $config['status'] != 1) {
            return 'error';
        }

        return self::ask(
            gateway: 'alphanet_sms',
            call: fn (PendingRequest $http): Response => $http->asMultipart()->post('https://api.sms.net.bd/sendsms', [
                'api_key' => $config['api_key'],
                'msg' => str_replace('#OTP#', $otp, $config['otp_template']),
                'to' => str_replace('+', '', $receiver),
            ]),
            refuses: static fn (Response $answer): bool => (int) $answer->json('error', 0) !== 0,
        );
    }

    /**
     * Whether a gateway took the message. One that does not answer, answers with an error or says in so many words that it refuses has not
     * taken it: all of those were told to the customer as a code on its way, and two of the gateways could keep them waiting without an end.
     *
     * @param Closure(PendingRequest): Response $call
     * @param (Closure(Response): bool)|null $refuses what this gateway writes in an answer of 200 when it will not send
     */
    private static function ask(string $gateway, Closure $call, ?Closure $refuses = null): string
    {
        try {
            $answer = $call(Http::connectTimeout(self::SECONDS_TO_REACH)->timeout(self::SECONDS_TO_ANSWER)->withoutRedirecting());
        } catch (HttpClientException) {
            // Without the message of the exception: it holds the address, and some gateways take their key in it.
            Log::warning('sms.unreachable', ['gateway' => $gateway]);

            return 'error';
        }

        if ($answer->successful() && !($refuses !== null && $refuses($answer))) {
            return 'success';
        }
        Log::warning('sms.refused', ['gateway' => $gateway, 'status' => $answer->status()]);

        return 'error';
    }

    /**
     * One gateway's configuration for the market this message belongs to (I1-02).
     *
     * Where the market has an account of its own, that account is the WHOLE answer for this channel: a gateway it does not name answers
     * nothing, and the shared `addon_settings` row is not read. A Kuwaiti one-time code going out through whichever gateway the Saudi
     * account happens to have enabled is the leak this exists to close, and it would be exactly what a per-gateway fallback did.
     *
     * A market with no account of its own -- which is every market until an operator writes a row, and every market while the switch is off
     * -- reads the shared row, by the same query, with the same result.
     */
    public static function get_settings($name)
    {
        $market = app(NotificationProfiles::class)->for(channel: NotificationProfiles::SMS);

        if ($market !== null && $market->namesGateways()) {
            return $market->gateway($name);
        }

        try {
            $config = DB::table('addon_settings')->where('key_name', $name)
                ->where('settings_type', 'sms_config')->first();
        } catch (Exception $exception) {
            return null;
        }

        return (isset($config)) ? json_decode(app(StoredCredentials::class)->row(row: $config)->live_values, true) : null;
    }
}

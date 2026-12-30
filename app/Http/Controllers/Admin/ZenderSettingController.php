<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Models\ZenderSetting;
use App\Services\Security\LoggableMessagingPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class ZenderSettingController extends Controller
{
    public function __construct()
    {
        // D2-08: one configuration for the whole installation, so an employee the country scopes restrict is answered like for a page that does
        // not exist (StaffGatewayRoutes). Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

 public function show()
{
    $settings = ZenderSetting::first();

    if (!$settings) {
        $settings = ZenderSetting::create([
            'enabled' => false,
            'base_url' => 'https://otp.lynomia.com',
            'type' => 'sms',
            'message' => 'Your verification code is {{otp}}',
            'expire' => 300,
            'priority' => 2,
        ]);
    }

    return view(
        'admin-views.integrations.otpsettings',
        compact('settings') + ['missing' => $this->whatIsMissing(settings: $settings)]
    );
}

    /** The first thing without which no code can leave, or null when all of it is there. */
    private function whatIsMissing(ZenderSetting $settings): ?string
    {
        return match (true) {
            $settings->hasASecretThatDoesNotOpen() => translate('the_stored_zender_secret_does_not_open_with_the_app_key_of_this_shop_enter_it_once_more'),
            empty($settings->secret) => translate('zender_api_secret_is_missing'),
            empty($settings->base_url) => translate('zender_base_url_is_missing'),
            $settings->type === 'whatsapp' => empty($settings->account) ? translate('whatsapp_account_is_missing') : null,
            empty($settings->mode) => translate('sms_mode_is_missing'),
            $settings->mode === 'devices' => empty($settings->device) ? translate('device_id_is_missing') : null,
            $settings->mode === 'credits' => empty($settings->gateway) ? translate('gateway_id_is_missing') : null,
            default => null,
        };
    }

    public function toggleStatus(Request $request): RedirectResponse
    {
        $settings = ZenderSetting::first();
        $settings?->forceFill(['enabled' => $request->boolean('enabled')])->save();

        return back()->with('success', $settings ? translate('settings_saved_successfully') : translate('zender_settings_not_found'));
    }

    public function update(Request $request)
    {
        $settings = ZenderSetting::first();

        if (!$settings) {
            $settings = new ZenderSetting();
        }

        $validated = $request->validate([
            'enabled' => [
                'nullable',
                'boolean',
            ],

            'base_url' => [
                'required',
                'url',
                'max:500',
            ],

            'secret' => [
                'nullable',
                'string',
            ],

            'type' => [
                'required',
                Rule::in(['sms', 'whatsapp']),
            ],

            'message' => [
                'required',
                'string',
            ],

            'expire' => [
                'required',
                'integer',
                'min:30',
            ],

            'priority' => [
                'nullable',
                'integer',
                Rule::in([1, 2]),
            ],

            'account' => [
                'nullable',
                'string',
                'max:255',
            ],

            'mode' => [
                'nullable',
                Rule::in(['devices', 'credits']),
            ],

            'device' => [
                'nullable',
                'string',
                'max:255',
            ],

            'gateway' => [
                'nullable',
                'string',
                'max:255',
            ],

            'sim' => [
                'nullable',
                'integer',
                Rule::in([1, 2]),
            ],
        ]);

        $validated['enabled'] = $request->boolean('enabled');

        $validated['base_url'] = rtrim(
            $validated['base_url'],
            '/'
        );

        if (empty($validated['secret'])) {
            unset($validated['secret']);
        }

        /*
        |--------------------------------------------------------------------------
        | Clean settings depending on sending type
        |--------------------------------------------------------------------------
        */

        if ($validated['type'] === 'whatsapp') {

            $validated['mode'] = null;
            $validated['device'] = null;
            $validated['gateway'] = null;
            $validated['sim'] = null;

            if (empty($validated['priority'])) {
                $validated['priority'] = 2;
            }
        }

        if ($validated['type'] === 'sms') {

            $validated['account'] = null;
            $validated['priority'] = null;

            if (($validated['mode'] ?? null) === 'devices') {
                $validated['gateway'] = null;
            }

            if (($validated['mode'] ?? null) === 'credits') {
                $validated['device'] = null;
                $validated['sim'] = null;
            }
        }

        $settings->fill($validated);
        $settings->save();

        return redirect()
            ->route('admin.zender.settings')
            ->with(
                'success',
                translate('settings_saved_successfully')
            );
    }

public function test(Request $request)
{
    $request->validate([
        'phone' => ['required', 'string', 'max:30'],
    ]);

    $settings = ZenderSetting::first();

    if (!$settings) {
        return response()->json([
            'success' => false,
            'message' => translate('zender_settings_not_found'),
        ], 404);
    }

    if (empty($settings->secret)) {
        return response()->json([
            'success' => false,
            'message' => $this->whatIsMissing(settings: $settings),
        ], 422);
    }

    if (empty($settings->base_url)) {
        return response()->json([
            'success' => false,
            'message' => translate('zender_base_url_is_missing'),
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | SMS
    |--------------------------------------------------------------------------
    */
    if ($settings->type === 'sms') {

        if (empty($settings->mode)) {
            return response()->json([
                'success' => false,
                'message' => translate('sms_mode_is_missing'),
            ], 422);
        }

        $testOtp = random_int(100000, 999999);

        $message = str_replace(
            '{{otp}}',
            (string) $testOtp,
            $settings->message
        );

        $url = rtrim($settings->base_url, '/') . '/api/send/sms';

        $payload = [
            'secret' => $settings->secret,
            'mode' => $settings->mode,
            'phone' => $request->phone,
         'message' => 'Test SMS from Postman',

            // ثبتنا بالتجربة أن 0 يعمل كـ high priority
            'priority' => 0,
        ];

        /*
        |--------------------------------------------------------------------------
        | Device mode
        |--------------------------------------------------------------------------
        */
        if ($settings->mode === 'devices') {

            if (empty($settings->device)) {
                return response()->json([
                    'success' => false,
                    'message' => translate('device_id_is_missing'),
                ], 422);
            }

            $payload['device'] = $settings->device;

            if (!empty($settings->sim)) {
                $payload['sim'] = (int) $settings->sim;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Credits mode
        |--------------------------------------------------------------------------
        */
        elseif ($settings->mode === 'credits') {

            if (empty($settings->gateway)) {
                return response()->json([
                    'success' => false,
                    'message' => translate('gateway_id_is_missing'),
                ], 422);
            }

            $payload['gateway'] = $settings->gateway;
        }

        /*
        |--------------------------------------------------------------------------
        | Debug - SMS
        |--------------------------------------------------------------------------
        */
        $debugPayload = LoggableMessagingPayload::of(payload: $payload);

        \Log::info('========== ZENDER SMS TEST ==========');

        \Log::info('Zender SMS Request', [
            'method' => 'POST',
            'url' => $url,
            'content_type' => 'application/x-www-form-urlencoded',
            'payload' => $debugPayload,
        ]);

        try {

            /*
            |--------------------------------------------------------------------------
            | SMS MUST use asForm()
            |--------------------------------------------------------------------------
            */
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(30)
                ->post($url, $payload);

            $responseData = $response->json();

            \Log::info('Zender SMS Response', [
                'http_status' => $response->status(),
                'body' => LoggableMessagingPayload::ofResponse(
                    body: $responseData ?? $response->body(),
                    message: $message,
                    code: (string) $testOtp,
                    destination: (string) $request->phone,
                ),
            ]);

            \Log::info('=====================================');

            if ($response->successful()) {
                return response()->json([
                    'success' => true,
                    'message' => translate('test_sms_was_handed_over'),
                    'data' => $responseData,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => translate('zender_refused_the_text_message'),
                'status' => $response->status(),
                'data' => $responseData ?: $response->body(),
            ], $response->status());

        } catch (\Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' => translate('the_test_text_message_could_not_be_sent'),
                'error' => translate($e instanceof ConnectionException ? 'connection_status_failed' : 'something_went_wrong'),
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | WhatsApp
    |--------------------------------------------------------------------------
    */
  if ($settings->type === 'whatsapp') {

    if (empty($settings->account)) {
        return response()->json([
            'success' => false,
            'message' => translate('whatsapp_account_is_missing'),
        ], 422);
    }

    $testOtp = random_int(100000, 999999);

    $template = trim((string) $settings->message);

    $message = str_contains($template, '{{otp}}')
        ? str_replace('{{otp}}', (string) $testOtp, $template)
        : $template . ' ' . $testOtp;

    $url = rtrim($settings->base_url, '/') . '/api/send/whatsapp';

    $payload = [
        'secret' => $settings->secret,
        'account' => $settings->account,
        'recipient' => $request->phone,
        'type' => 'text',
        'message' => $message,
        'priority' => (int) ($settings->priority ?? 2),
    ];

    $debugPayload = LoggableMessagingPayload::of(payload: $payload);

    \Log::info('========== ZENDER WHATSAPP TEST ==========');

    \Log::info('Zender WhatsApp Request', [
        'method' => 'POST',
        'url' => $url,
        'content_type' => 'multipart/form-data',
        'payload' => $debugPayload,
    ]);

    try {

        $http = Http::asMultipart()
            ->acceptJson()
            ->timeout(30);

        foreach ($payload as $key => $value) {
            if ($value !== null && $value !== '') {
                $http = $http->attach(
                    $key,
                    (string) $value
                );
            }
        }

        $response = $http->post($url);

        $responseData = $response->json();

        \Log::info('Zender WhatsApp Response', [
            'http_status' => $response->status(),
            'body' => LoggableMessagingPayload::ofResponse(
                body: $responseData ?? $response->body(),
                message: $message,
                code: (string) $testOtp,
                destination: (string) $request->phone,
            ),
        ]);

        \Log::info('==========================================');

        if ($response->successful()) {
            return response()->json([
                'success' => true,
                'message' => translate('test_whatsapp_message_was_handed_over'),
                'data' => $responseData,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => translate('zender_refused_the_whatsapp_message'),
            'status' => $response->status(),
            'data' => $responseData ?: $response->body(),
        ], $response->status());

    } catch (\Throwable $e) {

        report($e);

        return response()->json([
            'success' => false,
            'message' => translate('the_test_whatsapp_message_could_not_be_sent'),
            'error' => translate($e instanceof ConnectionException ? 'connection_status_failed' : 'something_went_wrong'),
        ], 500);
    }
}


    return response()->json([
        'success' => false,
        'message' => translate('choose_how_zender_sends'),
    ], 422);
}



}
<?php

namespace Modules\AI\app\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Services\Settings\MaskedCredentials;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\AI\app\Http\Requests\AISettingRequest;
use Modules\AI\app\Http\Requests\AICustomerUsagesLimitRequest;
use Modules\AI\app\Http\Requests\AIVendorUsagesLimitRequest;
use Modules\AI\app\Models\AISetting;
use Modules\AI\app\Models\AISettingLog;

class AISettingController extends Controller
{
    public function __construct()
    {
        // D2-08: one configuration for the whole installation, so an employee the country scopes restrict is answered like for a page that does
        // not exist (StaffGatewayRoutes). Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    public function index()
    {
        $AiSetting = AISetting::first();
        return view('ai::admin-views.ai-setting.index', compact('AiSetting'));
    }

    public function getVendorUsagesLimitView()
    {
        $AiSetting = AISetting::first();
        // What has been written so far, as it is counted when an account writes. Whose account it was is not told here.
        $counted = AISettingLog::query()->selectRaw('sum(total_generated_count) as words, max(total_generated_count) as most_words, sum(total_image_generated_count) as pictures, max(total_image_generated_count) as most_pictures')->first();
        $used = [
            'words' => ['all' => $counted->words, 'most' => $counted->most_words],
            'pictures' => ['all' => $counted->pictures, 'most' => $counted->most_pictures],
        ];

        return view('ai::admin-views.ai-setting.vendors-usage-limits', compact('AiSetting', 'used'));
    }

    public function getCustomerUsagesLimitView()
    {
        $AiSetting = AISetting::first();
        return view('ai::admin-views.ai-setting.customers-usage-limits', compact('AiSetting'));
    }


    public function store(AISettingRequest $request): RedirectResponse
    {
        Cache::forget('active_ai_provider');
        self::addFirstAISetting();

        try {
            $AiSetting = AISetting::first();
            // A key the form showed as a mask is the key that is kept (G-16).
            $key = app(MaskedCredentials::class)->restore(submitted: ['api_key' => $request['api_key']], stored: ['api_key' => $AiSetting->api_key]);
            $AiSetting->update($this->howItWrites(request: $request) + [
                'api_key' => $key['api_key'],
                'organization_id' => $request['organization_id'],
                'status' => !empty($request['api_key']) && !empty($request['organization_id']) && $request['status'] == 1 ? 1 : 0,
            ]);

            ToastMagic::success(translate('AI_configuration_saved_successfully'));
        } catch (Exception $exception) {
            ToastMagic::error(translate('Failed_to_save_AI_configuration'));
        }
        return redirect()->back();
    }

    /**
     * What the operator chose the texts to be written with. A shop whose table has no such columns yet keeps saving the rest.
     *
     * @return array<string, mixed>
     */
    private function howItWrites(AISettingRequest $request): array
    {
        if (!Schema::hasColumn('ai_settings', 'temperature')) {
            return [];
        }

        return ['model' => $request['model'] ?: null, 'temperature' => is_numeric($request['temperature']) ? (float) $request['temperature'] : null];
    }

    public function updateVendorUsagesLimit(AIVendorUsagesLimitRequest $request): RedirectResponse
    {
        Cache::forget('active_ai_provider');
        self::addFirstAISetting();

        try {
            $AiSetting = AISetting::first();
            $AiSetting->update([
                'image_upload_limit' => $request['image_upload_limit'] ?? 0,
                'generate_limit' => $request['generate_limit'] ?? 0
            ]);

            ToastMagic::success(translate('AI_configuration_saved_successfully'));
        } catch (Exception $exception) {
            ToastMagic::error(translate('Failed_to_save_AI_configuration'));
        }
        return redirect()->back();
    }

    public function updateCustomerUsagesLimit(AICustomerUsagesLimitRequest $request): RedirectResponse
    {
        Cache::forget('active_ai_provider');
        self::addFirstAISetting();

        try {
            $AiSetting = AISetting::first();
            $AiSetting->update([
                'customer_generate_limit' => $request['customer_generate_limit'] ?? 0,
                'customer_image_upload_limit' => $request['customer_image_upload_limit'] ?? 0,
            ]);

            ToastMagic::success(translate('AI_configuration_saved_successfully'));
        } catch (Exception $exception) {
            ToastMagic::error(translate('Failed_to_save_AI_configuration'));
        }
        return redirect()->back();
    }


    public function addFirstAISetting(): void
    {
        Cache::forget('active_ai_provider');
        if (!AISetting::first()) {
            AISetting::create([
                'ai_name' => 'OpenAI',
                'api_key' => '',
                'organization_id' => '',
                'image_upload_limit' => 0,
                'generate_limit' => 0,
                'customer_generate_limit' => 0,
                'customer_image_upload_limit' => 0,
                'status' => 0,
            ]);
        }
    }
}

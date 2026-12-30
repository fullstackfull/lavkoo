<?php

namespace Modules\AI\app\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Services\Settings\MaskedCredentials;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\AI\app\Http\Requests\AISettingRequest;
use Modules\AI\app\Http\Requests\AICustomerUsagesLimitRequest;
use Modules\AI\app\Http\Requests\AIVendorUsagesLimitRequest;
use Modules\AI\app\Models\AISetting;
use Modules\AI\app\Models\AISettingLog;
use Modules\AI\app\Utils\CurrentAuthUser;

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
        $used = $this->whatWasWritten();

        return view('ai::admin-views.ai-setting.vendors-usage-limits', compact('AiSetting', 'used'));
    }

    /**
     * What has been written so far by all accounts, and the most one account had written in this month, the span a limit is for. Whose account it was is not told here.
     *
     * @return array{words: array{all: mixed, most: mixed}, pictures: array{all: mixed, most: mixed}}
     */
    private function whatWasWritten(): array
    {
        $lines = AISettingLog::query();
        $thisMonth = clone $lines;
        if (Schema::hasColumn('ai_setting_logs', 'month')) {
            $lines->where(static fn (Builder $of): Builder => $of->whereNull('actor_type')->orWhereIn('actor_type', [CurrentAuthUser::SELLER, CurrentAuthUser::CUSTOMER]));
            $thisMonth->where(['actor_type' => CurrentAuthUser::SELLER, 'month' => now()->format('Y-m')]);
        }
        $all = $lines->selectRaw('sum(total_generated_count) as words, sum(total_image_generated_count) as pictures')->first();
        $most = $thisMonth->selectRaw('max(total_generated_count) as words, max(total_image_generated_count) as pictures')->first();

        return [
            'words' => ['all' => $all->words, 'most' => $most->words],
            'pictures' => ['all' => $all->pictures, 'most' => $most->pictures],
        ];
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

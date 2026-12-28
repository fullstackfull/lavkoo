<?php

namespace App\Http\Controllers\Admin\ThirdParty;

use App\Contracts\Repositories\SettingRepositoryInterface;
use App\Enums\GlobalConstant;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Http\Requests\Admin\SMSModuleUpdateRequest;
use App\Services\FirebaseService;
use App\Services\Notification\NotificationAccountBoard;
use App\Services\Notification\NotificationProfiles;
use App\Services\RecaptchaService;
use App\Services\SettingService;
use App\Services\Settings\MaskedCredentials;
use App\Services\Settings\StoredCredentials;
use App\Utils\SMSModule;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class SMSModuleController extends BaseController
{
    public function __construct(
        private readonly SettingRepositoryInterface $settingRepo,
        private readonly SettingService             $settingService,
        private readonly FirebaseService            $firebaseService,
    )
    {
        // D2-08: one configuration for the whole installation, so an employee the country scopes restrict is answered like for a page that does
        // not exist (StaffGatewayRoutes). Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $firebaseOtpVerification = getWebConfig(name: 'firebase_otp_verification') ?? ['status' => 0, 'web_api_key' => ''];
        $companyPhone = getWebConfig(name: 'company_phone');
        $paymentPublishedStatus = config('get_payment_publish_status') ?? 0;
        $paymentGatewayPublishedStatus = isset($paymentPublishedStatus[0]['is_published']) ? $paymentPublishedStatus[0]['is_published'] : 0;
        $smsGatewaysList = $this->settingRepo->getListWhereIn(
            whereInFilters: ['settings_type' => ['sms_config'], 'key_name' => GlobalConstant::DEFAULT_SMS_GATEWAYS],
            dataLimit: 'all',
        );

        $smsGateways = $smsGatewaysList->sortBy(function ($item) {
            return count($item['live_values']);
        })->values()->all();

        $paymentUrl = $this->settingService->getVacationData(type: 'sms_setup');
        $sendersOfTheMarkets = app(NotificationAccountBoard::class)->sendersOf(channel: NotificationProfiles::SMS);
        return view('admin-views.third-party.sms-index', compact('smsGateways', 'paymentGatewayPublishedStatus', 'paymentUrl', 'firebaseOtpVerification', 'companyPhone', 'sendersOfTheMarkets'));
    }

    public function update(SMSModuleUpdateRequest $request, SettingService $settingService): RedirectResponse
    {
        $service = $settingService->getSMSModuleValidationData(request: $request);
        // A credential the form showed as a mask is put back from the row it was read from (G-16). Off, the submitted set is unchanged.
        $stored = $this->settingRepo->getFirstWhere(params: ['key_name' => $request['gateway'], 'settings_type' => 'sms_config']);
        $service = app(MaskedCredentials::class)->restore(
            submitted: $service,
            stored: is_array($stored['live_values'] ?? null) ? $stored['live_values'] : null,
        );
        $this->settingRepo->updateOrInsert(params: ['key_name' => $request['gateway'], 'settings_type' => 'sms_config'], data: [
            'key_name' => $request['gateway'],
            'live_values' => $service,
            'test_values' => $service,
            'settings_type' => 'sms_config',
            'mode' => $request['mode'],
            'is_active' => $request['status'],
        ]);

        if ($request['status'] == 1) {
            foreach (['releans', 'twilio', 'nexmo', '2factor', 'msg91', 'hubtel', 'paradox', 'signal_wire', '019_sms', 'viatech', 'global_sms', 'akandit_sms', 'sms_to', 'alphanet_sms'] as $gateway) {
                $keep = $this->settingRepo->getFirstWhere(params: ['key_name' => $gateway, 'settings_type' => 'sms_config']);
                if (isset($keep)) {
                    // Only this gateway's switch changes here, so its credentials are put back as they stand in the row and are not opened.
                    $hold = app(StoredCredentials::class)->asStored(text: $keep->getRawOriginal('live_values'));
                    if ($request['gateway'] != $gateway) {
                        $hold['status'] = 0;
                        $this->settingRepo->updateWhere(params: ['key_name' => $gateway, 'settings_type' => 'sms_config'], data: [
                            'live_values' => $hold,
                            'test_values' => $hold,
                            'is_active' => 0,
                        ]);
                    }
                }
            }
        }

        ToastMagic::success(GATEWAYS_DEFAULT_UPDATE_200['message']);
        return back();
    }

    public function sendSMS(Request $request): RedirectResponse
    {
        $request->validate(['phone' => 'required|string|max:20']);

        $result = RecaptchaService::verificationStatus(request: $request, session: 'smsTestRecaptchaSessionKey', action: "login", firebase: true);
        if ($result && !$result['status']) {
            ToastMagic::error($result['message']);
            return back();
        }

        $status = 'error';
        $phoneNumber = $request['phone'];
        $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification') ?? [];
        $errorMessage = translate('SMS_sent_failed');

        if ($firebaseOTPVerification && $firebaseOTPVerification['status']) {
            $firebaseResponse = $this->firebaseService->sendOtp($phoneNumber);
            if ($firebaseResponse['status'] == 'success') {
                $status = $firebaseResponse['status'];
            } else {
                $errorMessage = translate(ucfirst(strtolower($firebaseResponse['errors'])));
            }
        } else {
            $response = SMSModule::sendCentralizedSMS($phoneNumber, rand(1111, 9999));
            $status = $response == 'success' ? $response : 'error';
        }

        $status == 'success' ? ToastMagic::success(translate('SMS_sent_successfully')) : ToastMagic::error($errorMessage);
        return redirect()->back();
    }
}

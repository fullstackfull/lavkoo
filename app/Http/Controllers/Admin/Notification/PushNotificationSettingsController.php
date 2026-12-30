<?php

namespace App\Http\Controllers\Admin\Notification;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\NotificationMessageRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Services\Notification\MarketNotificationText;
use App\Services\Notification\MarketWording;
use App\Services\Notification\PartForBrowsers;
use App\Services\PushNotificationService;
use App\Services\Settings\MaskedCredentials;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PushNotificationSettingsController extends BaseController
{

    /**
     * @param BusinessSettingRepositoryInterface $businessSettingRepo
     * @param NotificationMessageRepositoryInterface $notificationMessageRepo
     * @param PushNotificationService $pushNotificationService
     * @param TranslationRepositoryInterface $translationRepo
     */
    public function __construct(
        private readonly BusinessSettingRepositoryInterface     $businessSettingRepo,
        private readonly NotificationMessageRepositoryInterface $notificationMessageRepo,
        private readonly PushNotificationService                $pushNotificationService,
        private readonly TranslationRepositoryInterface         $translationRepo,
        private readonly MarketNotificationText                 $marketText,
        private readonly MarketWording                          $marketWording,
    )
    {
        // D2-08: the Firebase credentials are one configuration for the whole installation, so an employee the country scopes restrict is answered
        // like for a page that does not exist (StaffGatewayRoutes). The push texts of this controller are another screen with another permission
        // and are not listed. Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class)->only(['getFirebaseConfigurationView', 'getFirebaseConfigurationUpdate']);
    }

    /**
     * This screen edits the PLATFORM's push wording, never a market's override of one (I1-03).
     *
     * A market's row shares `(user_type, key)` with the platform's and this table has no unique key, so without the narrowing the save
     * below would rewrite every market's wording with what the form holds, and the screen would count an override as the row for its key.
     * The filter is empty until the column exists, so every query here is unchanged on an installation that
     * has not run the migration.
     *
     * @return array<string, mixed>
     */
    private function thePlatformsMessagesOf(string $userType): array
    {
        return array_merge(['user_type' => $userType], $this->marketText->thePlatformsOwnRow());
    }

    /**
     * The platform's rows of the messages this screen offers today.
     *
     * A row of any other message -- of an add-on that is switched off, or of an earlier version -- holds what somebody wrote. It is neither shown nor
     * written here, and until now opening the screen deleted it.
     */
    private function theOfferedMessagesOf(string $userType): Collection
    {
        return $this->notificationMessageRepo
            ->getListWhere(orderBy: ['key' => 'asc'], filters: $this->thePlatformsMessagesOf(userType: $userType))
            ->whereIn('key', $this->pushNotificationService->getMessageKeyData(userType: $userType))
            ->values();
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $customerMessages = $this->getPushNotificationMessageData(userType: 'customer');
        $vendorMessages = $this->getPushNotificationMessageData(userType: 'seller');
        $deliveryManMessages = $this->getPushNotificationMessageData(userType: 'delivery_man');
        $language = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'pnc_language']);

        // The market whose wording is being written, or null for the platform's own, which is this screen as it has always been (I1-03).
        // The three collections above stay the PLATFORM's: a market's screen shows the platform's words as the placeholder for every
        // message it has not written, which is what a market with no row of its own is actually sent.
        $market = $this->marketWording->chosen($request?->input('market'));
        $marketChoices = $this->marketWording->choices();
        $marketWording = $market === null ? [] : [
            'customer' => $this->marketWording->rowsOf(market: $market, userType: 'customer'),
            'seller' => $this->marketWording->rowsOf(market: $market, userType: 'seller'),
            'delivery_man' => $this->marketWording->rowsOf(market: $market, userType: 'delivery_man'),
        ];

        return view('admin-views.push-notification.index', compact(
            'customerMessages', 'vendorMessages', 'deliveryManMessages', 'language', 'market', 'marketChoices', 'marketWording',
        ));
    }

    /**
     * @param $userType
     * @return Collection
     */
    protected function getPushNotificationMessageData($userType): Collection
    {
        $offered = $this->theOfferedMessagesOf(userType: $userType);
        foreach (array_diff($this->pushNotificationService->getMessageKeyData(userType: $userType), $offered->pluck('key')->all()) as $missing) {
            $this->notificationMessageRepo->add(data: $this->pushNotificationService->getAddData(userType: $userType, value: $missing));
        }

        return $this->theOfferedMessagesOf(userType: $userType);
    }


    public function updatePushNotificationMessage(Request $request): RedirectResponse
    {
        $userType = (string) $request['type'];
        $asked = $request->input('market');
        $market = $this->marketWording->chosen($asked);
        $pushNotificationMessages = $this->theOfferedMessagesOf(userType: $userType);

        // A save that NAMES a market this employee may not write is refused rather than treated as a save of the platform's own wording
        // (I1-03). The two halves of this screen carry different fields -- the platform's by row id, a market's by message key -- so a
        // market's form that fell through to the platform's save would find none of its own fields and write an empty message over the
        // wording EVERY market falls back to. Reading the same value is harmless and is left alone: `index()` shows such a request the
        // platform's screen, which is the screen that employee already has.
        if ($market === null && $this->marketWording->namesAMarket($asked)) {
            ToastMagic::error(translate('access_Denied') . '!');

            return redirect()->route('admin.push-notification.index', ['type' => $request->input('tab')]);
        }

        // A market's save writes that market's rows and never the platform's, and the market is taken from the employee's own scope
        // rather than from the form. The keys are the PLATFORM's own, because a market may only have wording for a message the platform
        // has; the platform's save below is untouched.
        if ($market !== null) {
            $this->marketWording->save(
                market: $market,
                userType: $userType,
                keys: $pushNotificationMessages->pluck('key')->all(),
                submitted: $request->all(),
            );
            ToastMagic::success(translate('update_successfully'));

            return redirect()->route('admin.push-notification.index', ['type' => $request->input('tab'), 'market' => $market]);
        }

        foreach ($pushNotificationMessages as $pushNotificationMessage) {
            $message = 'message' . $pushNotificationMessage['id'];
            $status = 'status' . $pushNotificationMessage['id'];
            $lang = 'lang' . $pushNotificationMessage['id'];
            $this->notificationMessageRepo->update(
                id: $pushNotificationMessage['id'],
                data: $this->pushNotificationService->getUpdateData(
                    request: $request,
                    message: $message,
                    status: $status,
                    lang: $lang
                )
            );
            $langs = $request->input($lang, []);
            $messages = $request->input($message, []);
            if (is_array($langs) && is_array($messages)) {
                foreach ($langs as $index => $langValue) {
                    $msgValue = $messages[$index] ?? null;
                    if ($msgValue && $langValue != 'en') {
                        $this->translationRepo->updateData(
                            model: 'App\Models\NotificationMessage',
                            id: $pushNotificationMessage['id'],
                            lang: $langValue,
                            key: $pushNotificationMessage['key'],
                            value: $msgValue
                        );
                    } elseif ($langValue != 'en' && blank($msgValue)) {
                        // A text that was emptied is gone, and this language is sent the English one again; it used to stay as it was.
                        $this->translationRepo->deleteData(
                            model: 'App\Models\NotificationMessage',
                            id: $pushNotificationMessage['id'],
                            lang: $langValue,
                            key: $pushNotificationMessage['key'],
                        );
                    }
                }
            }
        }

        updateSetupGuideCacheKey(key: 'notification_configuration', panel: 'admin');
        ToastMagic::success(translate('update_successfully'));

        return redirect()->route('admin.push-notification.index', ['type' => ['seller' => 'vendor', 'delivery_man' => 'deliveryman'][$userType] ?? 'customer']);
    }

    public function getFirebaseConfigurationView(): View
    {
        $firebaseOTPVerification = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'firebase_otp_verification'])?->value ?? '';
        $configStatus = $this->checkFirebaseConfigAbility();
        $pushNotificationKey = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'push_notification_key'])->value ?? '';
        $configData = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'fcm_credentials'])->value ?? '';
        $projectId = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'fcm_project_id'])->value ?? '';
        return view("admin-views.third-party.firebase-configuration.index", [
            'firebaseOTPVerification' => json_decode($firebaseOTPVerification, true),
            'pushNotificationKey' => $pushNotificationKey,
            'projectId' => $projectId,
            'configData' => json_decode($configData),
            'configStatus' => json_decode($configStatus),
        ]);
    }

    private function checkFirebaseConfigAbility(): bool
    {
        $config = getWebConfig('fcm_credentials') ?? [];
        $configStatus = true;

        if (
            empty($config) || empty($config['apiKey']) || empty($config['authDomain']) ||
            empty($config['projectId']) || empty($config['storageBucket']) || empty($config['messagingSenderId']) || empty($config['appId'])
        ) {
            $configStatus = false;
        }

        return $configStatus;
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     * @throws Exception
     */
    public function getFirebaseConfigurationUpdate(Request $request): RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'fcm_project_id', value: $request['fcm_project_id']);
        // A service account the form showed as a mask is the one that is kept (G-16).
        $account = app(MaskedCredentials::class)->restore(
            submitted: ['push_notification_key' => $request['push_notification_key']],
            stored: ['push_notification_key' => $this->businessSettingRepo->getFirstWhere(params: ['type' => 'push_notification_key'])?->value],
        );
        $this->businessSettingRepo->updateOrInsert(type: 'push_notification_key', value: $account['push_notification_key']);

        $configData = $this->pushNotificationService->getFCMCredentialsArray(request: $request);
        $this->pushNotificationService->firebaseConfigFileGenerate(config: $configData + ['icon' => app(PartForBrowsers::class)->icon()]);
        $this->businessSettingRepo->updateOrInsert(type: 'fcm_credentials', value: json_encode($configData));
        clearWebConfigCacheKeys();

        ToastMagic::success(translate('settings_updated'));
        return back();
    }

}

<?php

namespace App\Http\Controllers\Admin\ThirdParty;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\CurrencyRepositoryInterface;
use App\Contracts\Repositories\OfflinePaymentMethodRepositoryInterface;
use App\Contracts\Repositories\SettingRepositoryInterface;
use App\Enums\GlobalConstant;
use App\Http\Controllers\BaseController;
use App\Http\Controllers\Payment_Methods\MtnCashPaymentController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Http\Requests\Admin\PaymentMethodUpdateRequest;
use App\Services\Payments\GatewayCurrencySupport;
use App\Services\Payments\GatewayReadiness;
use App\Services\Payments\TerminalCurrency;
use App\Services\Payments\WaysToPayInEachMarket;
use App\Services\SettingService;
use App\Services\Settings\MaskedCredentials;
use App\Services\Settings\StoredCredentials;
use App\Traits\PaymentGatewayTrait;
use App\Traits\Processor;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\MtnCashTerminal;
use Brian2694\Toastr\Facades\Toastr;


class PaymentMethodController extends BaseController
{
    use Processor;
    use PaymentGatewayTrait;

    public function __construct(
        private readonly SettingRepositoryInterface              $settingRepo,
        private readonly BusinessSettingRepositoryInterface      $businessSettingRepo,
        private readonly SettingService                          $settingService,
        private readonly CurrencyRepositoryInterface             $currencyRepo,
        private readonly OfflinePaymentMethodRepositoryInterface $offlinePaymentMethodRepo,
    )
    {
        // D2-08: a gateway's configuration is ONE row for the whole installation, so reading or rewriting it is not an act of one
        // market. An employee the country scopes restrict is answered like for a page that does not exist rather than being handed the
        // secret key every market takes card payments with. Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $paymentGatewayPublishedStatus = config('get_payment_publish_status') ?? 0;
        $paymentGatewaysList = $this->settingRepo->getListWhereIn(
            whereInFilters: ['settings_type' => ['payment_config'], 'key_name' => GlobalConstant::DEFAULT_PAYMENT_GATEWAYS],
            dataLimit: 'all',
        );

        $currencies = $this->currencyRepo->getListWhere(
            dataLimit: 'all',
        );

  $paymentGatewaysList->map(function ($gateway) use ($currencies, $paymentGatewaysList) {

    $checkedData = self::checkPaymentGatewaySupportedCurrencies(
        $gateway,
        $currencies,
        $paymentGatewaysList
    );

    $gateway['is_enabled_to_use'] = $checkedData['is_enabled_to_use'];
    $gateway['total_supported_currencies'] = $checkedData['total_supported_currencies'];
    $gateway['must_required_for_currency'] = $checkedData['must_required_for_currency'];
    $gateway['supported_currency'] = $checkedData['supported_currency'];

    // MTN Cash terminal status
    if ($gateway->key_name === 'mtn_cash') {

        $liveValues = is_array($gateway->live_values)
            ? $gateway->live_values
            : json_decode($gateway->live_values, true);

        $terminalId = $liveValues['terminal_id'] ?? null;

        $gateway['mtn_terminal'] = $terminalId
            ? MtnCashTerminal::where('terminal_id', $terminalId)->first()
            : null;
        $gateway['mtn_key_files_are_there'] = MtnCashPaymentController::originalKeyFilesAreThere();
    }
});

        $paymentGatewaysList = $paymentGatewaysList->sortBy(function ($item) {
            return count($item['live_values']);
        })->values()->all();

        $paymentUrl = $this->settingService->getVacationData(type: 'payment_setup');
        $readiness = app(GatewayReadiness::class);

        return view('admin-views.third-party.payment-method.index', [
            'paymentGatewaysList' => $paymentGatewaysList,
            'paymentGatewayPublishedStatus' => $paymentGatewayPublishedStatus,
            'paymentUrl' => $paymentUrl,
            'cashOnDelivery' => getWebConfig(name: 'cash_on_delivery'),
            'digitalPayment' => getWebConfig(name: 'digital_payment'),
            'offlinePayment' => getWebConfig(name: 'offline_payment'),
            'currencyRefusal' => app(GatewayCurrencySupport::class)->enabled(),
            'brokenGateways' => $this->ofThisPage(gateways: $readiness->broken(), shown: $paymentGatewaysList),
            'rehearsingGateways' => $this->ofThisPage(gateways: array_filter($readiness->all(), static fn (array $gateway): bool => $gateway['rehearsing']), shown: $paymentGatewaysList),
            'waysToPay' => app(WaysToPayInEachMarket::class)->seenBy(admin: auth('admin')->user()),
        ]);
    }

    /**
     * The gateways this page has a plate for, by the key of each: the platform may keep rows of others that no checkout offers.
     *
     * @param array<int, array{gateway: string}> $gateways
     * @return list<string>
     */
    private function ofThisPage(array $gateways, array $shown): array
    {
        return array_values(array_intersect(array_column($gateways, 'gateway'), array_map(static fn (object $gateway): string => $gateway->key_name, $shown)));
    }

    /** @param array<string, string>|null $supported the currencies to judge by, where they are not the ones the stored settings of the gateway say */
    function checkPaymentGatewaySupportedCurrencies($gateway, $currencyCodes, $paymentGateways, ?array $supported = null): array
    {
        $getPaymentGatewaySupportedCurrencies = $supported ?? $this->getPaymentGatewaySupportedCurrencies(key: $gateway->key_name);
        $isEnabledToUse = 0;
        $supportForCurrency = [];
        $totalSupportedCurrencies = 0;
        $mustRequiredForCurrency = 1;
        foreach ($currencyCodes as $singleCode) {
            if ($singleCode->status == 1 && array_key_exists($singleCode->code, $getPaymentGatewaySupportedCurrencies)) {
                $isEnabledToUse = 1;
                $totalSupportedCurrencies += 1;
                $supportForCurrency[] = $singleCode->code;
            }
        }
        if (count($supportForCurrency) != 1) {
            $mustRequiredForCurrency = 0;
        }

        return [
            'is_enabled_to_use' => $isEnabledToUse,
            'total_supported_currencies' => $totalSupportedCurrencies,
            'must_required_for_currency' => $mustRequiredForCurrency,
            'supported_currency' => $supportForCurrency,
        ];
    }

    /** The currencies of the terminal being saved: the stored one is what this save replaces, so it is not what the save is judged by. */
    private function currenciesOfTheTerminalBeingSaved(PaymentMethodUpdateRequest $request): ?array
    {
        return $request['gateway'] === TerminalCurrency::GATEWAY
            ? TerminalCurrency::among(
                currencies: $this->getPaymentGatewaySupportedCurrencies()[TerminalCurrency::GATEWAY],
                recorded: $request->validated(TerminalCurrency::SETTING),
            )
            : null;
    }

    private function checkMinimumOneDigitalPayment(): bool
    {
        $paymentGatewayStatus = config('get_payment_publish_status') ?? 0;

        $gatewayKeys = [];
        foreach (GATEWAYS_PAYMENT_METHODS as $method) {
            $gatewayKeys[] = $method["key"];
        }
        $paymentGatewaysList = $this->settingRepo->getListWhereIn(
            filters: ['is_active' => 1],
            whereInFilters: [
                'settings_type' => ['payment_config'],
                'key_name' => $paymentGatewayStatus ? $gatewayKeys : GlobalConstant::DEFAULT_PAYMENT_GATEWAYS
            ],
            dataLimit: 'all',
        );
        return !(count($paymentGatewaysList) == 0);
    }

    public function UpdatePaymentConfig(PaymentMethodUpdateRequest $request): RedirectResponse
    {
        if (config('app.mode') == 'demo') {
            Toastr::info(translate('this_option_is_disabled_for_demo'));
            return back();
        }
        collect(['status'])->each(fn($item, $key) => $request[$item] = $request->has($item) ? (int)$request[$item] : 0);
        $settings = $this->settingRepo->getFirstWhere(params: ['key_name' => $request['gateway'], 'settings_type' => 'payment_config']);
        $additionalDataImage = $settings['additional_data'] != null ? json_decode($settings['additional_data']) : null;
        $request->validate(['gateway_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif']], [
            'gateway_image.file' => translate('upload_file_must_be_jpeg_jpg_png_gif_webp_format'),
            'gateway_image.mimes' => translate('upload_file_must_be_jpeg_jpg_png_gif_webp_format'),
        ]);
        if ($request->has('gateway_image')) {
            $gatewayImage = $this->file_uploader('payment_modules/gateway_image/', 'png', $request['gateway_image'], $additionalDataImage != null ? $additionalDataImage->gateway_image : '');
        } else {
            $gatewayImage = $additionalDataImage != null ? $additionalDataImage->gateway_image : '';
        }
        $request->validate(['gateway_title' => 'required']);

        $status = $request['status'] ?? 0;
        if ($request['status'] == 1) {
            $gateway = $this->settingRepo->getFirstWhere(params: ['key_name' => $request['gateway'], 'settings_type' => 'payment_config']);
            if ($gateway) {
                $paymentGatewayPublishedStatus = config('get_payment_publish_status') ?? 0;
                $paymentGatewaysList = $this->settingRepo->getListWhereIn(
                    whereInFilters: ['settings_type' => ['payment_config'], 'key_name' => GlobalConstant::DEFAULT_PAYMENT_GATEWAYS],
                    dataLimit: 'all',
                );
                $currencies = $this->currencyRepo->getListWhere(
                    dataLimit: 'all',
                );
                $checkedData = self::checkPaymentGatewaySupportedCurrencies(
                    $gateway,
                    $currencies,
                    $paymentGatewaysList,
                    supported: $this->currenciesOfTheTerminalBeingSaved(request: $request),
                );
                if ($checkedData['is_enabled_to_use'] != 1) {
                    $status = 0;
                    ToastMagic::error(translate(GATEWAYS_STATUS_UPDATE_FAIL['message']));
                }
            }
        }

        // A credential the form showed as a mask is put back from the row it was read from (G-16), or pressing Save on any other field of
        // this screen would replace every secret with asterisks. Off, this hands the validated set straight back.
        $stored = $this->settingRepo->getFirstWhere(params: ['key_name' => $request['gateway'], 'settings_type' => 'payment_config']);
        $values = app(MaskedCredentials::class)->restore(
            submitted: $request->validated(),
            stored: is_array($stored['live_values'] ?? null) ? $stored['live_values'] : null,
        );

        // The form never shows the key Paymera gave the shop, so the one that lies there is put back as it lies there, whether it opens or not.
        $lying = app(StoredCredentials::class)->asStored(text: $stored?->getRawOriginal('live_values'));
        if ($request['gateway'] === 'paymera' && !isset($values['secret_key']) && !$request->boolean('forget_secret_key') && !empty($lying['secret_key'])) {
            $values['secret_key'] = $lying['secret_key'];
        }

        $this->settingRepo->updateOrInsert(params: ['key_name' => $request['gateway'], 'settings_type' => 'payment_config'], data: [
            'key_name' => $request['gateway'],
            'live_values' => $values,
            'test_values' => $values,
            'settings_type' => 'payment_config',
            'mode' => $request['mode'],
            'is_active' => $status,
            'additional_data' => json_encode(['gateway_title' => $request['gateway_title'], 'gateway_image' => $gatewayImage]),
        ]);

        if ($status == ($request['status'] ?? 0)) {
            ToastMagic::success(translate('Updated_successfully'));
        }
        updateSetupGuideCacheKey(key: 'digital_payment_setup', panel: 'admin');
        return redirect()->route('admin.third-party.payment-method.index');
    }

    public function UpdateStatus(Request $request): RedirectResponse
    {
        $payment = $this->settingRepo->getFirstWhere(params: ['key_name' => $request->get('key_name')]);
        if ($request['status'] == 1) {
            foreach ($payment['live_values'] as $key => $value) {
                if (empty($value) && $value != 0) {
                    ToastMagic::error(translate('Please_update_the_configuration_first'));
                    return redirect()->route('admin.third-party.payment-method.index');
                }
            }
        }
        $this->settingRepo->updateWhere(params: ['key_name' => $request['key_name']], data: ['is_active' => $request['status'] ?? 0]);

        updateSetupGuideCacheKey(key: 'digital_payment_setup', panel: 'admin');
        ToastMagic::success(translate('Updated_successfully'));
        return redirect()->route('admin.third-party.payment-method.index');
    }

    /**
     * Turns the gateway-currency refusal on or off (D2-V1).
     *
     * A payment whose gateway does not take the currency the customer shops in is charged in the store's own currency where the
     * gateway takes that one, and refused where it does not. Whether even the store's own currency may stand in for the customer's
     * is an operator's call about their own shop, which is why this is a switch and not a release.
     *
     * Written as the literal `'1'` or `'0'`, which is what {@see GatewayCurrencySupport::enabled()} reads and what the
     * migration wrote: anything else there is off. It is one row for the whole installation, like every gateway's
     * credentials on this page, so the country scopes of the constructor answer this the same way they answer the form.
     */
    public function UpdateCurrencyRefusal(Request $request): RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(
            type: GatewayCurrencySupport::SETTING,
            value: $request->boolean('status') ? '1' : '0',
        );

        ToastMagic::success(translate('Updated_successfully'));

        return redirect()->route('admin.third-party.payment-method.index');
    }
}
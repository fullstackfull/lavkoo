<?php

namespace App\Http\Requests\Admin;

use App\Enums\GlobalConstant;
use App\Http\Controllers\Payment_Methods\PaymeraController;
use App\Models\Setting;
use App\Services\Payments\PaymentGatewayCatalog;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @property string $gateway
 */
class PaymentMethodUpdateRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $validationRules = [
            // The list below used to sit on a line of its own, with no `=>`, so it took the array's next integer key and became the
            // rule set of an attribute named `0` -- which no request carries, so it refused nothing for the life of the file. It now
            // bounds the field it was written for, and reads the list the screen itself reads rather than a second copy of it: the
            // typed-out 36 were missing `mtn_cash`, `cashfree`, `instamojo` and `phonepe`, each of which this screen configures.
            // The list below used to sit on a line of its own, with no `=>`, so it took the array's next integer key and became the
            // rule set of an attribute named `0` -- which no request carries, so it refused nothing for the life of the file. It now
            // bounds the field it was written for, and reads the list the screen itself reads rather than a second copy of it: the
            // typed-out 36 were missing `mtn_cash`, `cashfree`, `instamojo` and `phonepe`, each of which this screen configures.
            'gateway' => ['required', Rule::in(GlobalConstant::configurablePaymentGateways())],
            'mode' => 'required|in:live,test',
        ];
        $additionalDataRules = $this->getAdditionalDataRules();
        return array_merge($validationRules, $additionalDataRules);
    }

    public function messages(): array
    {
        return [
            'gateway.required' => translate('the_gateway_field_is_required'),
            'gateway_title.required' => translate('the_gateway_title_field_is_required'),
            'gateway_image.required' => translate('gateway_image_is_required'),
        ];
    }

    protected function getAdditionalDataRules(): array
    {
        collect(['status'])->each(fn($item, $key) => $this[$item] = $this->has($item) ? (int)$this[$item] : 0);
        // $gatewayImgPath and $isFileExist were computed here from the gateway's stored row and then read by nothing: dead
        // locals, and the only reader of that row. Their first line indexed a row that may not exist, which Laravel turns into
        // an ErrorException, so a save naming a gateway with no row answered a 500 from inside rules() -- BEFORE any rule could
        // refuse it. Gone, so the bound on `gateway` above is the thing that answers, and the admin is told what was wrong.

        if ($this['gateway'] == 'paymob_accept' && !$this['supported_country'] && !$this['secret_key']) {
            Setting::updateOrCreate(['key_name' => 'paymob_accept', 'settings_type' => 'payment_config'], [
                'key_name' => 'paymob_accept',
                'live_values' => [
                    'gateway' => "",
                    'mode' => "live",
                    'status' => "0",
                    'supported_country' => "",
                    'public_key' => "",
                    'secret_key' => "",
                    'integration_id' => "",
                    'hmac' => "",
                ],
                'test_values' => [
                    'gateway' => "",
                    'mode' => "test",
                    'status' => "0",
                    'supported_country' => "",
                    'public_key' => "",
                    'secret_key' => "",
                    'integration_id' => "",
                    'hmac' => "",
                ],
                'settings_type' => 'payment_config',
                'mode' => 'test',
                'is_active' => 0,
                'additional_data' => null,
            ]);
        }

        $additionalDataRules = [];
        if ($this['gateway'] == 'ssl_commerz') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'store_id' => 'required',
                'store_password' => 'required'
            ];
        } elseif ($this['gateway'] == 'paypal') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'client_id' => 'required',
                'client_secret' => 'required'
            ];
        } elseif ($this['gateway'] == 'stripe') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'api_key' => 'required',
                'published_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'razor_pay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'api_key' => 'required',
                'api_secret' => 'required'
            ];
        } elseif ($this['gateway'] == 'senang_pay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'callback_url' => 'required',
                'secret_key' => 'required',
                'merchant_id' => 'required'
            ];
        } elseif ($this['gateway'] == 'paytabs') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'profile_id' => 'required',
                'server_key' => 'required',
                'base_url' => 'required'
            ];
        } elseif ($this['gateway'] == 'paystack') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'public_key' => 'required',
                'secret_key' => 'required',
                'merchant_email' => 'required'
            ];
        } elseif ($this['gateway'] == 'paymob_accept') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'supported_country' => 'required',
                'public_key' => 'required',
                'secret_key' => 'required',
                'integration_id' => 'required',
                'hmac' => 'required',
                // Asked for by Paymob's questions about a transaction. Left empty it stays what it is, because the form never shows the saved one.
                'api_key' => [Rule::excludeIf(blank($this['api_key'])), 'string', 'max:2048'],
            ];
        } elseif ($this['gateway'] == 'mercadopago') {
            if (!isset($this['supported_country']) || $this['supported_country'] == '') {
                $this->merge(['supported_country' => 'argentina']);
            }
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'supported_country' => 'required',
                'access_token' => 'required',
                'public_key' => 'required'
            ];
        } elseif ($this['gateway'] == 'liqpay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'private_key' => 'required',
                'public_key' => 'required'
            ];
        } elseif ($this['gateway'] == 'flutterwave') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'secret_key' => 'required',
                'public_key' => 'required',
                'hash' => 'required'
            ];
        } elseif ($this['gateway'] == 'paytm') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'merchant_key' => 'required',
                'merchant_id' => 'required',
                'merchant_website_link' => 'required'
            ];
        } elseif ($this['gateway'] == 'bkash') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'app_key' => 'required',
                'app_secret' => 'required',
                'username' => 'required',
                'password' => 'required',
            ];
        } elseif ($this['gateway'] == 'cash_after_service') {
            $additionalDataRules = [
                'status' => 'required|in:1,0'
            ];
        } elseif ($this['gateway'] == 'digital_payment') {
            $additionalDataRules = [
                'status' => 'required|in:1,0'
            ];
        } elseif ($this['gateway'] == 'momo') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'api_key' => 'required',
                'api_user' => 'required',
                'subscription_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'hyper_pay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'entity_id' => 'required',
                'access_code' => 'required',
            ];
        } elseif ($this['gateway'] == 'amazon_pay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'pass_phrase' => 'required',
                'access_code' => 'required',
                'merchant_identifier' => 'required',
            ];
        } elseif ($this['gateway'] == 'sixcash') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'public_key' => 'required',
                'secret_key' => 'required',
                'merchant_number' => 'required',
                'base_url' => 'required',
            ];
        } elseif ($this['gateway'] == 'worldpay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'OrgUnitId' => 'required',
                'jwt_issuer' => 'required',
                'mac' => 'required',
                'merchantCode' => 'required',
                'xml_password' => 'required',
            ];
        } elseif ($this['gateway'] == 'payfast') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'merchant_id' => 'required',
                'secured_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'swish') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'number' => 'required',
            ];
        } elseif ($this['gateway'] == 'esewa') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'merchantCode' => 'required',
            ];
        } elseif ($this['gateway'] == 'maxicash') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'merchantId' => 'required',
                'merchantPassword' => 'required',
            ];
        } elseif ($this['gateway'] == 'hubtel') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'account_number' => 'required',
                'api_id' => 'required',
                'api_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'viva_wallet') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'client_id' => 'required',
                'client_secret' => 'required',
                'source_code' => 'required',
            ];
        } elseif ($this['gateway'] == 'tap') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'secret_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'thawani') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'public_key' => 'required',
                'private_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'moncash') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'client_id' => 'required',
                'secret_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'pvit') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'mc_tel_merchant' => 'required',
                'access_token' => 'required',
                'mc_merchant_code' => 'required',
            ];
        } elseif ($this['gateway'] == 'ccavenue') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'merchant_id' => 'required',
                'working_key' => 'required',
                'access_code' => 'required',
            ];
        } elseif ($this['gateway'] == 'foloosi') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'merchant_key' => 'required',
            ];
        } elseif ($this['gateway'] == 'iyzi_pay') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'api_key' => 'required',
                'secret_key' => 'required',
                'base_url' => 'required',
            ];
        } elseif ($this['gateway'] == 'xendit') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'api_key' => 'required',
            ];
        } 

         elseif ($this['gateway'] == 'mtn_cash') {
    $additionalDataRules = [
        'status' => 'required|in:1,0',
        'serial' => 'required|string',
        'api_url' => 'required|url',
        'terminal_id' => 'required|string',
        'activation_code' => 'required|string|size:8',
    ];}

elseif ($this['gateway'] == 'paymera') {
            $additionalDataRules = [
                'status' => 'required|in:1,0',
                'terminal_id' => 'required',
                'username' => 'required',
                'token' => 'required',
                // Left empty it stays what it is: the form never shows the one that is saved, so nobody has it to type again.
                'secret_key' => [Rule::excludeIf(blank($this['secret_key'])), 'string', 'max:512'],
                // May be left out as well: not recorded is an answer of its own, so nothing is stored for it.
                'terminal_currency' => [
                    Rule::excludeIf(blank($this['terminal_currency'])),
                    Rule::in(array_keys(app(PaymentGatewayCatalog::class)->declaredCurrencies()['paymera'])),
                ],
                PaymeraController::WHOLE_AMOUNTS_ONLY => [Rule::excludeIf(blank($this[PaymeraController::WHOLE_AMOUNTS_ONLY])), Rule::in(['1'])],
            ];
        } elseif (in_array($this['gateway'], PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE, true)) {
            $additionalDataRules = [
                'status' => [static fn (string $attribute, mixed $value, Closure $fail) => $fail(translate('this_gateway_is_set_up_with_an_account_of_a_company_and_not_here'))],
            ];
        }

        return $additionalDataRules;
    }
}
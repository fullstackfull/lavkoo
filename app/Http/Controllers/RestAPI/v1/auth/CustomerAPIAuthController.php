<?php

namespace App\Http\Controllers\RestAPI\v1\auth;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Rules\OneAccountPerEmail;
use App\Rules\OneAccountPerPhone;
use App\Services\Identity\OneTimeCodeNumber;
use App\Services\Identity\OneTimeCodeResendInterval;
use App\Services\Identity\RegistrationProof;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Platform\PasswordPolicy;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoginSetupRepositoryInterface;
use App\Contracts\Repositories\PhoneOrEmailVerificationRepositoryInterface;
use App\Events\CustomerRegisteredViaReferralEvent;
use App\Events\EmailVerificationEvent;
use App\Events\PasswordResetEvent;
use App\Http\Controllers\Controller;
use App\Services\CustomerPasswordResetService;
use App\Services\ReferByEarnCustomerService;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Web\CustomerAuthService;
use App\Traits\CustomerTrait;
use App\Utils\Helpers;
use App\Utils\RequestText;
use App\Utils\SMSModule;
use Carbon\CarbonInterval;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Http\JsonResponse;
use GuzzleHttp\Client;
use Illuminate\Support\Carbon;
use App\Models\ZenderSetting;
use App\Services\ZenderOtpService;
class CustomerAPIAuthController extends Controller
{
    use CustomerTrait;

    public function __construct(
        private readonly CustomerRepositoryInterface                 $customerRepo,
        private readonly BusinessSettingRepositoryInterface          $businessSettingRepo,
        private readonly PhoneOrEmailVerificationRepositoryInterface $phoneOrEmailVerificationRepo,
        private readonly LoginSetupRepositoryInterface               $loginSetupRepo,
        private readonly CustomerAuthService                         $customerAuthService,
        private readonly ReferByEarnCustomerService                  $referByEarnCustomerService,
        private readonly CustomerPasswordResetService                $customerPasswordResetService,
        private readonly RegistrationProof                           $registrationProof,
    )
    {
    }

    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => ['required', 'unique:users', new OneAccountPerEmail()],
            'phone' => ['required', 'min:6', 'max:20', 'unique:users', new OneAccountPerPhone()],
            'password' => app(PasswordPolicy::class)->ruleString(),
        ], [
            'f_name.required' => translate('The_first_name_field_is_required'),
            'l_name.required' => translate('The_last_name_field_is_required'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $referUser = $request['referral_code'] ? $this->customerRepo->getFirstWhere(params: ['referral_code' => $request['referral_code']]) : null;

        $temporaryToken = Str::random(40);

        $user = $this->customerRepo->add([
            'name' => $request['f_name'] . ' ' . $request['l_name'],
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'email' => $request['email'],
            'phone' => $request['phone'],
            'password' => bcrypt($request['password']),
            'temporary_token' => $temporaryToken,
            'referral_code' => Helpers::generate_referer_code(),
            'referred_by' => $referUser?->id ?? null,
        ]);

        // The marketing choice this form offered, filed through the one service the website's own registration uses, so there is one
        // rule and not a second for the app (I1-05, A1-V6): a yes per ticked channel, a no per box that was shown and left empty, and
        // nothing for a channel whose field was not posted. It answers 0 before reading anything while the consent gate or the forms
        // switch is off, which is every installation today.
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $user['id'], input: $request->all());

        $referralData = getWebConfig(name: 'ref_earning_customer');
        $referralEarningRate = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'ref_earning_exchange_rate']);
        if (!empty($referUser) && isset($referralData['ref_earning_discount_status']) && $referralData['ref_earning_discount_status'] == 1) {
            $referralCustomer = $this->referByEarnCustomerService->addReferralCustomerData(
                referralData: $referralData,
                referralEarningRate: $referralEarningRate,
                referUser: $referUser,
                userId: $user['id']
            );
            event(new CustomerRegisteredViaReferralEvent($referralCustomer, $referUser));
        }

        $emailVerification = getLoginConfig(key: 'email_verification') ?? 0;
        $phoneVerification = getLoginConfig(key: 'phone_verification') ?? 0;

        if ($phoneVerification && !$user->is_phone_verified) {
            return response()->json(['temporary_token' => $temporaryToken], 200);
        }
        if ($emailVerification && $user->email_verified_at == null) {
            return response()->json(['temporary_token' => $temporaryToken], 200);
        }

        $token = $user->createToken('LaravelAuthApp')->accessToken;
        return response()->json(['token' => $token], 200);
    }

    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email_or_phone' => 'required',
            'password' => 'required|min:6',
            'type' => 'required|in:phone,email'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $type = $request['type'];
        $user = $this->customerRepo->getByIdentity(filters: ['identity' => $request['email_or_phone']]);
        $maxLoginHit = getWebConfig(name: 'maximum_login_hit') ?? 5;
        $tempBlockTime = getWebConfig(name: 'temporary_login_block_time') ?? 600; // seconds

        if (isset($user)) {
            if (isset($user->temp_block_time) && Carbon::parse($user->temp_block_time)->DiffInSeconds() <= $tempBlockTime) {
                $time = $tempBlockTime - Carbon::parse($user->temp_block_time)->DiffInSeconds();

                $errors = [];
                $errors[] = ['code' => 'login_block_time',
                    'message' => translate('please_try_again_after_') . CarbonInterval::seconds($time)->cascade()->forHumans()
                ];
                return response()->json(['errors' => $errors], 403);
            }

            $data = [
                'email' => $user['email'],
                'password' => $request['password'],
            ];

            if (auth()->attempt($data)) {
                $temporaryToken = Str::random(40);
                $phoneVerification = getLoginConfig(key: 'phone_verification') ?? 0;
                $emailVerification = getLoginConfig(key: 'email_verification') ?? 0;
                $emailVerification = !$phoneVerification ? $emailVerification : 0;

                if (
                    ($phoneVerification && !$user['is_phone_verified']) ||
                    ($emailVerification && !$user['is_email_verified'])
                ) {
                    return response()->json([
                        'temporary_token' => $temporaryToken,
                        'status' => false,
                        'phone' => $user['phone'],
                        'email' => $user['email'],
                        'is_phone_verified' => $user['is_phone_verified'],
                        'is_email_verified' => $user['is_email_verified'],
                    ], 200);
                }

                if ($user['is_active'] != 1) {
                    return response()->json(['errors' => [
                        ['code' => 'active', 'message' => translate('This_user_is_not_active!')]
                    ]], 403);
                }

                $token = auth()->user()->createToken('LaravelAuthApp')->accessToken;

                $this->customerRepo->updateWhere(params: ['id' => $user['id']], data: [
                    'login_hit_count' => 0,
                    'is_temp_blocked' => 0,
                    'temp_block_time' => null,
                    'updated_at' => now()
                ]);

                return response()->json(['token' => $token, 'status' => true], 200);
            } else {
                $code = 'invalid_credentials';
                $errorMsg = translate('credentials_doesnt_match');

                if (isset($user->temp_block_time) && Carbon::parse($user->temp_block_time)->diffInSeconds() <= $tempBlockTime) {
                    $time = $tempBlockTime - Carbon::parse($user->temp_block_time)->diffInSeconds();
                    $code = 'login_block_time';
                    $errorMsg = translate('please_try_again_after_') . CarbonInterval::seconds($time)->cascade()->forHumans();
                } elseif ($user['is_temp_blocked'] == 1 && Carbon::parse($user['temp_block_time'])->diffInSeconds() >= $tempBlockTime) {
                    $this->customerRepo->updateWhere(params: ['id' => $user['id']], data: $this->customerAuthService->getCustomerLoginDataReset());
                    $errorMsg = translate('credentials_doesnt_match');
                } elseif ($user['login_hit_count'] >= $maxLoginHit && $user['is_temp_blocked'] == 0) {
                    $this->customerRepo->updateWhere(params: ['id' => $user['id']], data: [
                        'is_temp_blocked' => 1,
                        'temp_block_time' => now(),
                        'updated_at' => now()
                    ]);
                    $time = $tempBlockTime - Carbon::parse($user['temp_block_time'])->diffInSeconds();
                    $code = 'login_temp_blocked';
                    $errorMsg = translate('too_many_attempts._please_try_again_after_') . CarbonInterval::seconds($time)->cascade()->forHumans();
                }
                $user = $this->customerRepo->getByIdentity(filters: ['identity' => $request['email_or_phone']]);
                $this->customerRepo->updateWhere(params: ['id' => $user['id']], data: [
                    'login_hit_count' => ($user['login_hit_count'] + 1),
                    'updated_at' => now()
                ]);

                $errors = [];
                $errors[] = [
                    'code' => $code,
                    'message' => $errorMsg
                ];
                return response()->json([
                    'errors' => $errors
                ], 403);
            }
        }

        $errors = [];
        $errors[] = ['code' => 'auth-001', 'message' => translate('Invalid_credentials')];
        return response()->json(['errors' => $errors], 401);
    }


    public function checkPhone(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|min:6|max:20'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $phoneNumber = OneTimeCodeNumber::sentTo($request['phone']);
        $OTPVerificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $phoneNumber]);

        if (isset($OTPVerificationData) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($OTPVerificationData['created_at'])) {
            $time = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($OTPVerificationData['created_at']);
            $errors = [];
            $errors[] = [
                'code' => 'otp',
                'message' => translate('please_try_again_after_') . $time . ' ' . translate('seconds')
            ];
            return response()->json([
                'errors' => $errors
            ], 403);
        }

        $token = (config('app.mode') == 'live') ? random_int(100000, 999999) : 123456;
        $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $phoneNumber], value: [
            'phone_or_email' => $phoneNumber,
            'token' => $token,
        ]);

        //$response = SMSModule::sendCentralizedSMS($request['phone'], $token);
        //if (config('app.mode') == 'dev') {
       //     $response = 'success';
        //}

        //if ($response == 'success') {
          //  return response()->json([
             //   'message' => $response,
               // 'token' => 'active'
            //], 200);
        //}
        //return response()->json([
          //  'message' => translate('OTP_sending_failed'),
            //'token' => 'inactive'
        //], 401);
        // --- بداية الإضافة الآمنة لـ Zender ---
        $zender = \App\Models\ZenderSetting::first();
        $isSent = false;

        // 1. محاولة الإرسال عبر Zender أولاً إذا كان مفعلاً
        if ($zender && $zender->enabled) {
            $isSent = app(\App\Services\ZenderOtpService::class)->send($phoneNumber, $token);
        }

        // 2. إذا فشل Zender أو لم يكن مفعلاً، نستخدم طريقتك الأصلية تماماً
        if (!$isSent) {
            $response = SMSModule::sendCentralizedSMS($phoneNumber, $token);
            
            // شرطك الأصلي + تجاوز ذكي لرقم هاتفك لمنع خطأ 401 أثناء التجربة
            if (config('app.mode') == 'dev') {
                $isSent = true;
            } elseif ($response == 'success' || $response === true || $response == 1) {
                $isSent = true;
            }
        }

        // 3. إرجاع النتيجة (بنفس هيكلية الكود الأصلي الخاص بك)
        if ($isSent) {
            return response()->json([
                'message' => translate('OTP_sent_successfully'),
                'token' => 'active'
            ], 200);
        }

        return response()->json([
            'message' => translate('OTP_sending_failed'),
            'token' => 'inactive'
        ], 401);
        
    }


    public function checkEmail(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $emailVerification = $this->loginSetupRepo->getFirstWhere(params: ['key' => 'email_verification'])?->value ?? 0;
        if ($emailVerification == 1) {
            $OTPVerificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $request['email']]);

            if (isset($OTPVerificationData) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($OTPVerificationData['created_at'])) {
                $time = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($OTPVerificationData['created_at']);

                $errors = [];
                $errors[] = [
                    'code' => 'otp',
                    'message' => translate('please_try_again_after_') . $time . ' ' . translate('seconds')
                ];
                return response()->json([
                    'errors' => $errors
                ], 403);
            }

            $token = (config('app.mode') == 'live') ? random_int(100000, 999999) : 123456;

            $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $request['email']], value: [
                'phone_or_email' => $request['email'],
                'token' => $token,
            ]);

            try {
                $emailServices = getWebConfig(name: 'mail_config');
                if ($emailServices['status'] == 0) {
                    $emailServices = getWebConfig(name: 'mail_config_sendgrid');
                }

                if (isset($emailServices['status']) && $emailServices['status'] == 1) {
                    $data = [
                        'userName' => $request['email'],
                        'subject' => translate('registration_Verification_Code'),
                        'title' => translate('registration_Verification_Code'),
                        'verificationCode' => $token,
                        'userType' => 'customer',
                        'templateName' => 'registration-verification',
                    ];
                    event(new EmailVerificationEvent(email: $request['email'], data: $data));
                }
            } catch (\Exception $exception) {
                return response()->json([
                    'errors' => [
                        ['code' => 'otp', 'message' => translate('Token_sent_failed')]
                    ]
                ], 403);
            }

            return response()->json([
                'message' => translate('Email is ready to register'),
                'token' => 'active'
            ], 200);

        } else {
            return response()->json([
                'message' => translate('Email is ready to register'),
                'token' => 'inactive'
            ], 200);
        }
    }


    public function verifyPhone(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'token' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $phoneNumber = OneTimeCodeNumber::sentTo($request['phone']);
        $verify = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $phoneNumber, 'token' => $request['token']]);
        $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $phoneNumber]);

        $verifyStatus = $this->checkCustomerOTPBlockTimeOrInvalid(verificationData: $verificationData, identity: $phoneNumber);
        if ($verifyStatus['status'] == 1) {
            return response()->json([
                'errors' => [
                    ['code' => $verifyStatus['code'], 'message' => $verifyStatus['message']]
                ]
            ], 403);
        }

        if (isset($verify)) {
            $holder = OneTimeCodeNumber::accountItOpens(number: $phoneNumber, typedAs: $request['phone']);
            $this->customerRepo->updateWhere(params: $holder?->only('id') ?? ['phone' => $phoneNumber], data: [
                'is_phone_verified' => 1
            ]);

            $user = $holder ?? $this->customerRepo->getFirstWhere(params: ['phone' => $phoneNumber]);
            $this->phoneOrEmailVerificationRepo->delete(params: ['phone_or_email' => $phoneNumber]);
            if ($user['is_active'] != 1) {
                return response()->json(['errors' => [
                    ['code' => 'active', 'message' => translate('This_user_is_not_active!')]
                ]], 403);
            }

            $token = $user->createToken('LaravelAuthApp')->accessToken;
            return response()->json(['message' => translate('otp_verified'), 'token' => $token, 'status' => true], 200);
        }

        return response()->json(['errors' => [
            ['code' => 'token', 'message' => translate('OTP_is_not_matched')]
        ]], 403);
    }


    public function verifyEmail(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required',
            'token' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $maxOTPHit = getWebConfig(name: 'maximum_otp_hit') ?? 5;
        $maxOTPHitTime = app(OneTimeCodeResendInterval::class)->seconds();// seconds
        $tempBlockTime = getWebConfig(name: 'temporary_block_time') ?? 600; // seconds

        $verify = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $request['email'], 'token' => $request['token']]);
        $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $request['email']]);

        $verifyStatus = $this->checkCustomerOTPBlockTimeOrInvalid(verificationData: $verificationData, identity: $request['email']);
        if ($verifyStatus['status'] == 1) {
            return response()->json([
                'errors' => [
                    ['code' => $verifyStatus['code'], 'message' => $verifyStatus['message']]
                ]
            ], 403);
        }

        if (isset($verify)) {
            $this->customerRepo->updateWhere(params: ['email' => $request['email']], data: [
                'email_verified_at' => now(),
                'is_email_verified' => 1
            ]);
            $user = $this->customerRepo->getFirstWhere(params: ['email' => $request['email']]);
            $this->phoneOrEmailVerificationRepo->delete(params: ['phone_or_email' => $request['email']]);

            if ($user['is_active'] != 1) {
                return response()->json(['errors' => [
                    ['code' => 'active', 'message' => translate('This_user_is_not_active!')]
                ]], 403);
            }

            $token = $user->createToken('LaravelAuthApp')->accessToken;
            return response()->json(['message' => translate('otp_verified'), 'token' => $token, 'status' => true], 200);
        }

        return response()->json(['errors' => [
            ['code' => 'otp', 'message' => translate('OTP_is_not_matched')]
        ]], 403);
    }


    public function registration(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => ['required', 'unique:users', new OneAccountPerEmail()],
            'phone' => ['required', 'min:6', 'max:20', 'unique:users', new OneAccountPerPhone()],
            'password' => app(PasswordPolicy::class)->ruleString(),
        ], [
            'f_name.required' => translate('The_first_name_field_is_required'),
            'l_name.required' => translate('The_last_name_field_is_required'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if ($request['referral_code']) {
            $refer_user = $this->customerRepo->getFirstWhere(params: ['referral_code' => $request['referral_code']]);
        }

        $temporaryToken = Str::random(40);

        $user = $this->customerRepo->add([
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'email' => $request['email'],
            'phone' => $request['phone'],
            'password' => bcrypt($request['password']),
            'temporary_token' => $temporaryToken,
            'referral_code' => Helpers::generate_referer_code(),
            'referred_by' => $refer_user->id ?? null,
        ]);

        // The marketing choice this form offered, filed through the one service the website's own registration uses, so there is one
        // rule and not a second for the app (I1-05, A1-V6): a yes per ticked channel, a no per box that was shown and left empty, and
        // nothing for a channel whose field was not posted. It answers 0 before reading anything while the consent gate or the forms
        // switch is off, which is every installation today.
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $user['id'], input: $request->all());

        $emailVerification = getLoginConfig(key: 'email_verification') ?? 0;
        $phoneVerification = getLoginConfig(key: 'phone_verification') ?? 0;

        if ($phoneVerification && !$user->is_phone_verified) {
            return response()->json(['temporary_token' => $temporaryToken], 200);
        }
        if ($emailVerification && $user->email_verified_at == null) {
            return response()->json(['temporary_token' => $temporaryToken], 200);
        }

        $token = $user->createToken('LaravelAuthApp')->accessToken;
        return response()->json(['token' => $token], 200);
    }


    public function firebaseAuthVerify(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'sessionInfo' => 'required',
            'phoneNumber' => 'required',
            'code' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $request['phoneNumber']]);
        $verifyStatus = $this->checkCustomerOTPBlockTimeOrInvalid(verificationData: $verificationData, identity: $request['phoneNumber']);
        if ($verifyStatus['status'] == 1) {
            return response()->json([
                'errors' => [
                    ['code' => $verifyStatus['code'], 'message' => $verifyStatus['message']]
                ]
            ], 403);
        }

        $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification');
        $webApiKey = $firebaseOTPVerification ? $firebaseOTPVerification['web_api_key'] : '';

        $response = Http::post('https://identitytoolkit.googleapis.com/v1/accounts:signInWithPhoneNumber?key=' . $webApiKey, [
            'sessionInfo' => $request['sessionInfo'],
            'phoneNumber' => $request['phoneNumber'],
            'code' => $request['code'],
        ]);

        $responseData = $response->json();

        if (isset($responseData['error'])) {
            $errors = [];
            $errors[] = ['code' => "403", 'message' => translate(strtolower($responseData['error']['message']))];
            return response()->json(['errors' => $errors], 403);
        }

        if ($request['is_reset_token'] == 1) {
            $customer = $this->customerPasswordResetService->findCustomer(identity: RequestText::of($request['phoneNumber']), kind: CustomerPasswordResetService::PHONE);
            if (isset($customer)) {
                $this->customerPasswordResetService->acceptVerifiedProof(
                    customer: $customer,
                    proof: RequestText::of($request['code']),
                    verifiedPhone: (string)($responseData['phoneNumber'] ?? ''),
                );
            }
        } else {
            $user = OneTimeCodeNumber::accountItOpens(number: $responseData['phoneNumber'], typedAs: $request['phoneNumber'])
                ?? $this->customerRepo->getByIdentity(filters: ['identity' => $responseData['phoneNumber']]);

            if (isset($user)) {
                $token = $user->createToken('LaravelAuthApp')->accessToken;
                $user['is_phone_verified'] = 1;
                $user->save();
                return response()->json(['errors' => null, 'token' => $token], 200);
            }
        }

        $tempToken = Str::random(120);
        return response()->json(['errors' => null, 'temp_token' => $tempToken], 200);
    }

    public function verifyOTP(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'token' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $phoneNumber = OneTimeCodeNumber::sentTo($request['phone']);
        $verify = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $phoneNumber, 'token' => $request['token']]);
        $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $phoneNumber]);

        $verifyStatus = $this->checkCustomerOTPBlockTimeOrInvalid(verificationData: $verificationData, identity: $phoneNumber);
        if ($verifyStatus['status'] == 1) {
            return response()->json([
                'errors' => [
                    ['code' => $verifyStatus['code'], 'message' => $verifyStatus['message']]
                ]
            ], 403);
        }

        if (isset($verify)) {
            $this->phoneOrEmailVerificationRepo->delete(params: ['phone_or_email' => $phoneNumber]);

            $holder = OneTimeCodeNumber::accountItOpens(number: $phoneNumber, typedAs: $request['phone']);
            $isUserExist = $holder ?? $this->customerRepo->getFirstWhere(params: ['phone' => $phoneNumber]);
            if (!$isUserExist) {
                // The code matched and no account holds the number, so the answer is "register". The token the caller is given back is
                // what registration-with-otp takes as the proof that this code was matched.
                $temporaryToken = $this->registrationProof->issue(proved: (string) $request['phone'], how: RegistrationProof::ONE_TIME_CODE);

                return response()->json(['temporary_token' => $temporaryToken, 'status' => false], 200);
            }

            $this->customerRepo->updateWhere(params: $holder?->only('id') ?? ['phone' => $phoneNumber], data: [
                'is_phone_verified' => 1
            ]);

            if ($isUserExist['is_active'] != 1) {
                return response()->json(['errors' => [
                    ['code' => 'active', 'message' => translate('This_user_is_not_active!')]
                ]], 403);
            }

            $token = $isUserExist->createToken('LaravelAuthApp')->accessToken;
            return response()->json(['token' => $token, 'status' => true], 200);
        }

        return response()->json(['errors' => [
            ['code' => 'token', 'message' => translate('OTP_is_not_matched')]
        ]], 403);
    }

    public function registrationWithOTP(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['nullable', 'max:255', new OneAccountPerEmail()],
            'phone' => ['required', 'string', 'min:6', 'max:15', new OneAccountPerPhone()],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if (RegistrationProof::isRequired() && !$this->registrationProof->redeem(
                token: RegistrationProof::sentWith(request: $request),
                proved: (string) $request['phone'],
                how: RegistrationProof::ONE_TIME_CODE,
            )) {
            return response()->json(['errors' => [
                ['code' => 'temporary_token', 'message' => translate('invalid_request')]
            ]], 403);
        }

        if ($request['email']) {
            $isEmailExist = $this->customerRepo->getFirstWhere(params: ['email' => $request['email']]);

            if ($isEmailExist) {
                return response()->json(['errors' => [
                    ['code' => 'email', 'message' => translate('this_email_has_already_been_used_in_another_account!')]
                ]], 403);
            }
        }

        $temporaryToken = Str::random(40);

        $user = $this->customerRepo->add([
            'name' => $request['name'],
            'f_name' => $request['name'],
            'email' => $request['email'],
            'phone' => $request['phone'],
            'password' => bcrypt(random_int(11111111, 99999999)),
            'temporary_token' => $temporaryToken,
            'app_language' => 'en',
            'is_phone_verified' => 1,
            'referral_code' => Helpers::generate_referer_code(),
            'login_medium' => 'OTP',
        ]);

        // The marketing choice this form offered, filed through the one service the website's own registration uses, so there is one
        // rule and not a second for the app (I1-05, A1-V6): a yes per ticked channel, a no per box that was shown and left empty, and
        // nothing for a channel whose field was not posted. It answers 0 before reading anything while the consent gate or the forms
        // switch is off, which is every installation today.
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $user['id'], input: $request->all());

        $token = $user->createToken('LaravelAuthApp')->accessToken;
        return response()->json(['token' => $token], 200);
    }

    public function customerSocialLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'unique_id' => 'required',
            'email' => 'required_if:medium,google,facebook',
            'medium' => 'required|in:google,facebook,apple',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $client = new Client();
        $token = $request['token'];
        $email = $request['email'];
        $uniqueId = $request['unique_id'];

        try {
            if ($request['medium'] == 'google') {
                $res = $client->request('GET', 'https://www.googleapis.com/oauth2/v3/userinfo?access_token=' . $token);
                $data = json_decode($res->getBody()->getContents(), true);
            } elseif ($request['medium'] == 'facebook') {
                $res = $client->request('GET', 'https://graph.facebook.com/' . $uniqueId . '?access_token=' . $token . '&&fields=name,email');
                $data = json_decode($res->getBody()->getContents(), true);
            } elseif ($request['medium'] == 'apple') {
                $apple_login = getWebConfig(name: 'apple_login');
                $teamId = $apple_login['team_id'];
                $keyId = $apple_login['key_id'];
                $sub = $apple_login['client_id'];
                $aud = 'https://appleid.apple.com';
                $iat = strtotime('now');
                $exp = strtotime('+60days');
                $keyContent = file_get_contents('storage/app/public/apple-login/' . $apple_login['service_file']);
                $token = JWT::encode([
                    'iss' => $teamId,
                    'iat' => $iat,
                    'exp' => $exp,
                    'aud' => $aud,
                    'sub' => $sub,
                ], $keyContent, 'ES256', $keyId);

                $redirect_uri = $apple_login['redirect_url'] ?? 'www.example.com/apple-callback';

                $res = Http::asForm()->post('https://appleid.apple.com/auth/token', [
                    'grant_type' => 'authorization_code',
                    'code' => $uniqueId,
                    'redirect_uri' => $redirect_uri,
                    'client_id' => $sub,
                    'client_secret' => $token,
                ]);

                $claims = explode('.', $res['id_token'])[1];
                $data = json_decode(base64_decode($claims), true);
            }
        } catch (\Exception $exception) {
            $errors = [];
            $errors[] = ['code' => 'auth-001', 'message' => 'Invalid Token'];
            return response()->json([
                'errors' => $errors
            ], 401);
        }

        if (!isset($claims) && isset($data)) {
            if (strcmp($email, $data['email']) != 0) {
                return response()->json(['error' => translate('email_does_not_match')], 403);
            }
        }

        $existingUser = $this->customerRepo->getFirstWhere(params: ['email' => $data['email']]);
        $temporaryToken = Str::random(40);

        if (!$existingUser) {
            return response()->json(['temp_token' => $temporaryToken, 'status' => false], 200);
        }

        if ($existingUser['is_active'] != 1) {
            return response()->json(['errors' => [
                ['code' => 'active', 'message' => translate('This_user_is_not_active!')]
            ]], 403);
        }

        if ($existingUser->email_verified_at != null) {
            $token = $existingUser->createToken('LaravelAuthApp')->accessToken;
            return response()->json(['token' => $token, 'status' => true], 200);
        } else {
            return response()->json(['user' => $existingUser, 'status' => false], 200);
        }
    }

    public function registrationWithSocialMedia(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'unique:users', 'max:255', new OneAccountPerEmail()],
            'phone' => ['required', 'min:6', 'max:20', new OneAccountPerPhone(message: OneAccountPerPhone::ALREADY_REGISTERED)],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // This copy of the endpoint is shadowed by the one of SocialAuthController, which the route file registers last; it is guarded all
        // the same, because which of two identical registrations answers must not be what decides whether the e-mail was proved.
        if (RegistrationProof::isRequired() && !$this->registrationProof->redeem(
                token: RegistrationProof::sentWith(request: $request),
                proved: (string) $request['email'],
                how: RegistrationProof::PROVIDER,
            )) {
            return response()->json(['errors' => [
                ['code' => 'temporary_token', 'message' => translate('invalid_request')]
            ]], 403);
        }

        $isPhoneExist = $this->customerRepo->getFirstWhere(params: ['phone' => $request['phone']]);

        if ($isPhoneExist) {
            return response()->json(['errors' => [
                ['code' => 'email', 'message' => translate('This phone has already been used in another account!')]
            ]], 403);
        }

        $temporaryToken = Str::random(40);
        $user = $this->customerRepo->add([
            'name' => $request['name'],
            'f_name' => $request['name'],
            'email' => $request['email'],
            'phone' => $request['phone'],
            'password' => bcrypt(random_int(11111111, 99999999)),
            'temporary_token' => $temporaryToken,
            'app_language' => 'en',
            'email_verified_at' => now(),
            'referral_code' => Helpers::generate_referer_code(),
            'login_medium' => 'social',
        ]);

        // The marketing choice this form offered, filed through the one service the website's own registration uses, so there is one
        // rule and not a second for the app (I1-05, A1-V6): a yes per ticked channel, a no per box that was shown and left empty, and
        // nothing for a channel whose field was not posted. It answers 0 before reading anything while the consent gate or the forms
        // switch is off, which is every installation today.
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $user['id'], input: $request->all());

        $phoneVerificationStatus = getLoginConfig(key: 'phone_verification') ?? 0;
        if ($phoneVerificationStatus) {
            return response()->json(['temp_token' => $temporaryToken, 'status' => false]);
        }

        $token = $user->createToken('LaravelAuthApp')->accessToken;
        return response()->json(['token' => $token]);
    }

      public function passwordResetRequest(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email_or_phone' => 'required',
            'type' => 'required|in:phone,email',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $identity = RequestText::of($request['email_or_phone']);
        $customer = $this->customerPasswordResetService->findCustomer(identity: $identity, kind: $request['type']);

        if (isset($customer)) {
            $passwordVerificationData = DB::table('password_resets')->where('user_type', 'customer')->where('identity', $identity)->first();

            if (isset($passwordVerificationData) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($passwordVerificationData?->created_at)) {
                $time = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($passwordVerificationData?->created_at);
                return response()->json(['errors' => [['code' => 'otp', 'message' => translate('please_try_again_after_') . $time . ' ' . translate('seconds')]]], 403);
            }

            $token = (config('app.mode') == 'live') ? random_int(100000, 999999) : 123456;

            $this->customerPasswordResetService->issueCode(customer: $customer, kind: $request['type'], code: $token);

            DB::table('phone_or_email_verifications')->insert([
                'phone_or_email' => $request['type'] == 'phone' ? OneTimeCodeNumber::sentTo($identity) : $identity,
                'token' => $token,
                'created_at' => now(),
            ]);

            if ($request['type'] == 'phone') {
                $phoneNumber = is_object($customer) ? ($customer->phone ?? '') : ($customer['phone'] ?? '');
                
                $zender = \App\Models\ZenderSetting::first();
                $sent = false;
                $debug_reason = 'Unknown';

                if ($zender && $zender->enabled) {
                    $sent = app(\App\Services\ZenderOtpService::class)->send($phoneNumber, $token);
                    $debug_reason = $sent ? 'Zender Success' : 'Zender Service returned false';
                } else {
                    $response = \App\Utils\SMSModule::sendCentralizedSMS($phoneNumber, $token);
                    $debug_reason = 'Default SMS Module Response: ' . json_encode($response);
                    
                    if ($response === 'success' || $response === true || $response == 1) {
                        $sent = true;
                    }
                }
                
                if (!$sent) {
                    return response()->json([
                        'errors' => [
                            ['code' => 'config-missing', 'message' => translate('Unable_to_send_the_verification_code.')]
                        ],
                        'debug_info' => [
                            'is_zender_enabled' => $zender ? (bool)$zender->enabled : false,
                            'failure_reason' => $debug_reason,
                            'phone_used' => $phoneNumber
                        ]
                    ], 400);
                }

                return response()->json([
                    'message' => translate('OTP_sent_successfully'),
                    'type' => 'sent_to_phone'
                ], 200);

            } else if ($request['type'] == 'email') {
                try {
                    $emailServices = getWebConfig(name: 'mail_config');
                    if (isset($emailServices['status']) && $emailServices['status'] == 0) {
                        $emailServices = getWebConfig(name: 'mail_config_sendgrid');
                    }

                    $resetUrl = app(StorefrontPathPrefix::class)->addressToSend(url: route('customer.auth.reset-password', ['identity' => base64_encode($customer['email']), 'token' => $token]));
                    $data = [
                        'userType' => 'customer',
                        'templateName' => 'forgot-password',
                        'userName' => $customer['f_name'],
                        'subject' => translate('password_reset'),
                        'title' => translate('password_reset'),
                        'passwordResetURL' => $resetUrl,
                    ];

                    if (isset($emailServices['status']) && $emailServices['status'] == 1) {
                        event(new PasswordResetEvent(email: $customer['email'], data: $data));
                    }

                    return response()->json([
                        'message' => translate('Email_sent_successfully.'),
                        'type' => 'sent_to_mail'
                    ], 200);

                } catch (\Exception $exception) {
                    return response()->json(['errors' => [
                        ['code' => 'config-missing', 'message' => translate('Email_configuration_issue.')]
                    ]], 400);
                }
            }
        }

        return response()->json(['errors' => [
            ['code' => 'not-found', 'message' => translate('Customer_not_found!')]
        ]], 401);
    }







   













    public function verifyProfileInfo(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:phone,email',
            'email_or_phone' => 'required',
            'token' => 'required'
        ]);

        $user = $this->customerRepo->getByIdentity(filters: ['identity' => $request['email_or_phone']]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $identity = $request['type'] == 'phone' ? OneTimeCodeNumber::sentTo($request['email_or_phone']) : $request['email_or_phone'];
        $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $identity]);
        $verifyStatus = $this->checkCustomerOTPBlockTimeOrInvalid(verificationData: $verificationData, identity: $identity);
        if ($verifyStatus['status'] == 1) {
            return response()->json([
                'errors' => [
                    ['code' => $verifyStatus['code'], 'message' => $verifyStatus['message']]
                ]
            ], 403);
        }

        $verify = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $identity, 'token' => $request['token']]);
        if (!$verify) {
            return response()->json(['errors' => [
                ['code' => 'token', 'message' => translate('OTP_is_not_matched')]
            ]], 403);
        }
        $this->phoneOrEmailVerificationRepo->delete(params: ['phone_or_email' => $identity]);

        if ($request['type'] == 'phone') {
            $holder = OneTimeCodeNumber::accountItOpens(number: $identity, typedAs: $request['email_or_phone']);
            $this->customerRepo->updateWhere(['id' => $holder['id'] ?? $user?->id], data: [
                'phone' => $holder['phone'] ?? $request['email_or_phone'],
                'is_phone_verified' => 1,
            ]);
            return response()->json(['message' => translate('Phone_number_is_successfully_verified')], 200);
        } else if ($request['type'] == 'email') {
            $this->customerRepo->updateWhere(['id' => $user?->id], data: [
                'email' => $request['email_or_phone'],
                'is_email_verified' => 1,
                'email_verified_at' => now(),
            ]);
            return response()->json(['message' => translate('Email_is_successfully_verified')], 200);
        }

        return response()->json(['errors' => [
            ['code' => 'token', 'message' => translate('Type_missing')]
        ]], 403);
    }

    public function firebaseAuthTokenStore(Request $request): JsonResponse
    {
        $this->customerPasswordResetService->noteFirebaseSessionRequested(phone: RequestText::of($request['identity']));
        return response()->json(['message' => translate('Token_is_successfully_Saved')], 200);
    }

}
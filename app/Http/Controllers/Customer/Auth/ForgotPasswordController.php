<?php

namespace App\Http\Controllers\Customer\Auth;

use App\Enums\SessionKey;
use Carbon\Carbon;
use App\Models\User;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Identity\OneTimeCodeResendInterval;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Utils\Helpers;
use App\Utils\RequestText;
use App\Utils\SMSModule;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\PasswordReset;
use App\Utils\CustomerManager;
use App\Services\FirebaseService;
use Illuminate\Http\JsonResponse;
use App\Events\PasswordResetEvent;
use App\Services\CustomerPasswordResetService;
use App\Services\RecaptchaService;
use Illuminate\Routing\Redirector;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\RedirectResponse;
use function Laravel\Prompts\password;
use Illuminate\Support\Facades\Session;
use Modules\Gateways\Traits\SmsGateway;
use App\Services\Web\CustomerAuthService;
use Illuminate\Support\Facades\Validator;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\PhoneOrEmailVerificationRepositoryInterface;
use App\Models\ZenderSetting;
use App\Services\Identity\OneTimeCodeBlock;
use App\Services\ZenderOtpService;
class ForgotPasswordController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService                         $customerAuthService,
        private readonly CustomerRepositoryInterface                 $customerRepo,
        private readonly FirebaseService                             $firebaseService,
        private readonly PhoneOrEmailVerificationRepositoryInterface $phoneOrEmailVerificationRepo,
        private readonly CustomerPasswordResetService                $customerPasswordResetService,
    ) {
        $this->middleware('guest:customer', ['except' => ['logout']]);
    }

    public function reset_password()
    {
        return view(VIEW_FILE_NAMES['recover_password'], [
            'verification_by' => getWebConfig(name: 'forgot_password_verification'),
            'mayBeAMail' => $this->customerPasswordResetService->answersMails(),
            'diallingCode' => MarketPhone::diallingCodeOf(StorefrontCatalog::countryOfTheVisitor()) ?? HomeCountry::diallingCode(),
        ]);
    }

    public function resetPasswordRequest(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate([
            'identity' => 'required',
        ]);

        $result = RecaptchaService::verificationStatus(request: $request, session: 'default_recaptcha_id_customer_auth', action: "customer_auth", firebase: true);
        if ($result && !$result['status']) {
            if ($request->ajax()) {
                return response()->json([
                    'error' => $result['message'],
                ]);
            }
            Toastr::error($result['message']);
            return back();
        }

        $verificationBy = $this->customerPasswordResetService->kindOf(identity: RequestText::of($request['identity']));
        $customer = $this->customerPasswordResetService->findCustomer(identity: RequestText::of($request['identity']), kind: $verificationBy);
        if (!$customer) {
            Toastr::error(translate('no_such_user_found'));
            return back();
        }

        if ($customer->is_active == 0) {
            Toastr::error(translate('Your_account_is_deactivated'));
            return back();
        }

        session()->put('forgot_password_identity', $request['identity']);
        $smsErrorMsg = translate('something_went_wrong.') . ' ' . translate('please_try_again_after_sometime');

        $OTPVerificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $request['identity']]);

        if (isset($OTPVerificationData) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($OTPVerificationData->created_at)) {
            $time = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($OTPVerificationData->created_at);
            Toastr::error(translate('please_try_again_after_') . waitingTime(seconds: $time));
            return back();
        } else {
            $token = $this->customerAuthService->getCustomerVerificationToken();

            $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification') ?? [];
            $sentByFirebase = $verificationBy == 'phone' && $firebaseOTPVerification && $firebaseOTPVerification['status'];
            if ($sentByFirebase) {
                $firebaseResponse = $this->firebaseService->sendOtp($customer['phone']);
                if ($firebaseResponse['status'] == 'success') {
                    $token = $firebaseResponse['sessionInfo'];
                    $response = $firebaseResponse['status'];
                } else {
                    $smsErrorMsg = translate(strtolower($firebaseResponse['errors']));
                }
            } else if ($verificationBy == 'phone') {
                  $zender = ZenderSetting::first();

    if ($zender && $zender->enabled) {

        $sent = app(ZenderOtpService::class)->send(
            $customer['phone'],
            $token
        );

        $response = $sent || SMSModule::sendCentralizedSMS($customer['phone'], $token) === 'success' ? 'success' : 'not_found';

    } else {

        $oldResponse = $this->customerAuthService
            ->sendCustomerPhoneVerificationToken(
                $customer['phone'],
                $token
            );

        $response = $oldResponse['status'];
    }

    if (config('app.mode') == 'dev') {
        $response = 'success';
    }
            } else {
                try {
                    $token = Str::random(120);
                    $resetUrl = route('customer.auth.reset-password', ['identity' => base64_encode($customer['email']), 'token' => $token]);
                    $data = [
                        'userType' => 'customer',
                        'templateName' => 'forgot-password',
                        'userName' => $customer['f_name'],
                        'subject' => translate('password_reset'),
                        'title' => translate('password_reset'),
                        'passwordResetURL' => $resetUrl,
                    ];
                    $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $customer['email']], value: [
                        'phone_or_email' => $customer['email'],
                        'token' => $token,
                    ]);
                    $this->customerPasswordResetService->issueCode(customer: $customer, kind: CustomerPasswordResetService::EMAIL, code: $token);
                    event(new PasswordResetEvent(email: $customer['email'], data: $data));
                    Toastr::success(translate('check_your_email') . ' ' . translate('Password_reset_url_sent'));
                } catch (\Exception $exception) {
                    Toastr::error(translate('email_is_not_configured') . '. ' . translate('contact_with_the_administrator'));
                }
                return back();
            }

            if (isset($response) && $response == 'success') {
                $identity = $verificationBy == 'phone' ? $customer['phone'] : $customer['email'];
                $type = $verificationBy == 'phone' ? 'phone_verification' : 'email_verification';
                $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $identity], value: [
                    'phone_or_email' => $identity,
                    'token' => $token,
                ]);
                if (!$sentByFirebase) {
                    $this->customerPasswordResetService->issueCode(customer: $customer, kind: CustomerPasswordResetService::PHONE, code: $token);
                }
                Toastr::success(translate('Check_your_phone') . ' ' . translate('password_reset_otp_sent'));
                return redirect()->route('customer.auth.login.verify-account', ['identity' => base64_encode($identity), 'type' => base64_encode($type), 'action' => base64_encode('password-reset')]);
            } else {
                Toastr::error($smsErrorMsg);
                return back();
            }
        }
    }

    public function resendPhoneOTPRequest(Request $request): JsonResponse|RedirectResponse
    {
        $result = RecaptchaService::verificationStatus(request: $request, session: 'default_recaptcha_id_customer_auth', action: "customer_auth", firebase: true);
        if ($result && !$result['status']) {
            if ($request->ajax()) {
                return response()->json([
                    'error' => $result['message'],
                ]);
            }

            Toastr::error($result['message']);
            return back();
        }

        $customer = $this->customerPasswordResetService->findCustomer(identity: base64_decode(RequestText::of($request['identity'])));
        if ($customer) {
            $tokenInfo = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $customer['phone']]);

            if (isset($tokenInfo) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($tokenInfo->updated_at)) {
                $time = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($tokenInfo->updated_at);
                Toastr::error(translate('please_try_again_after_') . waitingTime(seconds: $time));
                return redirect()->back();
            } else {
                $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification') ?? [];
                $sentByFirebase = $firebaseOTPVerification && $firebaseOTPVerification['status'];
                $token = $this->customerAuthService->getCustomerVerificationToken();
                $response = 'not_found';
                if ($sentByFirebase) {
                    $firebaseResponse = $this->firebaseService->sendOtp($customer['phone']);
                    if ($firebaseResponse['status'] == 'success') {
                        $token = $firebaseResponse['sessionInfo'];
                        $response = $firebaseResponse['status'];
                    }
             /*   } else {
                    $response = $this->customerAuthService->sendCustomerPhoneVerificationToken($customer['phone'], $token);
                    $response = $response['status'];
                }*/
 } else {

    $zender = ZenderSetting::first();

    if ($zender && $zender->enabled) {

        $sent = app(ZenderOtpService::class)->send(
            $customer['phone'],
            $token
        );

        $response = $sent || SMSModule::sendCentralizedSMS($customer['phone'], $token) === 'success' ? 'success' : 'not_found';
} else {

        $oldResponse = $this->customerAuthService
            ->sendCustomerPhoneVerificationToken(
                $customer['phone'],
                $token
            );

        $response = $oldResponse['status'];
    }
}

                $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $customer['phone']], value: [
                    'phone_or_email' => $customer['phone'],
                    'token' => $token,
                    'otp_hit_count' => 0,
                    'is_temp_blocked' => 0,
                    // `null` and not `0`: the column is a nullable `timestamp` (the migration of 2023-05-21), and `0` is a zero date that a
                    // server enforcing NO_ZERO_DATE refuses outright -- which matters here more than anywhere, because the code has
                    // ALREADY been texted to the customer four lines above, so a refused write leaves them holding a code the server never
                    // stored. Measured: tests/Feature/Security/CustomerPasswordResetWebTest::test_the_code_sent_again_by_the_website_resets_the_password
                    // fails under DB_STRICT_TESTS=1 and passes without it. `null` is also what this controller's own sibling path writes
                    // for "not blocked" (`$password_reset->temp_block_time = null;` below), and every reader treats the two the same:
                    // OneTimeCodeBlock answers not-blocked for null, and for a zero date the elapsed seconds exceed any block length.
                    'temp_block_time' => null,
                    'created_at' => now(),
                ]);
                if (!$sentByFirebase) {
                    $this->customerPasswordResetService->issueCode(customer: $customer, kind: CustomerPasswordResetService::PHONE, code: $token);
                }

                if ($response == "not_found") {
                    Toastr::error(translate('something_went_wrong.') . ' ' . translate('please_try_again_after_sometime'));
                    return redirect()->back();
                }
                Toastr::success(translate('OTP_sent_successfully'));
                return redirect()->back();
            }
        } else {
            Toastr::error(translate('Invalid_user'));
            return redirect()->back();
        }
    }

    public function otp_verification(Request $request):RedirectResponse|View
    {
        $token_info = PasswordReset::where('identity', $request['identity'])->latest()->first();
        if (!$token_info) {
            return redirect()->route('customer.auth.recover-password');
        }

        $time_count = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter(issuedAt: $token_info->created_at);

        return view(VIEW_FILE_NAMES['otp_verification'], compact('time_count'));
    }

    public function otp_verification_submit(Request $request)
    {
        $max_otp_hit = getWebConfig(name: 'maximum_otp_hit') ?? 5;
        $temp_block_time = app(OneTimeCodeBlock::class)->blockLength(); // seconds
        $id = session('forgot_password_identity');

        $password_reset_token = PasswordReset::where(['token' => RequestText::of($request['otp']), 'user_type' => 'customer', 'identity' => (string)$id])
            ->withinLifetime()
            ->latest()
            ->first();

        if (isset($password_reset_token)) {
            if (isset($password_reset_token->temp_block_time) && Carbon::parse($password_reset_token->temp_block_time)->diffInSeconds() <= $temp_block_time) {
                $time = $temp_block_time - Carbon::parse($password_reset_token->temp_block_time)->diffInSeconds();

                Toastr::error(translate('please_try_again_after_') . waitingTime(seconds: $time));
                return redirect()->back();
            }

            $token = $request['otp'];
            return redirect()->route('customer.auth.reset-password', ['token' => $token]);
        } else {
            $password_reset = PasswordReset::where(['user_type' => 'customer', 'identity' => (string)$id])
                ->latest()
                ->first();

            if ($password_reset) {
                if (isset($password_reset->temp_block_time) && Carbon::parse($password_reset->temp_block_time)->diffInSeconds() <= $temp_block_time) {
                    $time = $temp_block_time - Carbon::parse($password_reset->temp_block_time)->diffInSeconds();

                    Toastr::error(translate('please_try_again_after_') . waitingTime(seconds: $time));
                } elseif ($password_reset->is_temp_blocked == 1 && Carbon::parse($password_reset->created_at)->diffInSeconds() >= $temp_block_time) {
                    $password_reset->otp_hit_count = 1;
                    $password_reset->is_temp_blocked = 0;
                    $password_reset->temp_block_time = null;
                    $password_reset->updated_at = now();
                    $password_reset->save();

                    Toastr::error(translate('invalid_otp'));
                } elseif ($password_reset->otp_hit_count >= $max_otp_hit && $password_reset->is_temp_blocked == 0) {
                    $password_reset->is_temp_blocked = 1;
                    $password_reset->temp_block_time = now();
                    $password_reset->updated_at = now();
                    $password_reset->save();

                    $time = $temp_block_time - Carbon::parse($password_reset->temp_block_time)->diffInSeconds();

                    Toastr::error(translate('Too_many_attempts. please_try_again_after_') . waitingTime(seconds: $time));
                } else {
                    $password_reset->otp_hit_count += 1;
                    $password_reset->save();

                    Toastr::error(translate('invalid_OTP'));
                }
            } else {
                Toastr::error(translate('invalid_OTP'));
            }

            return redirect()->back();
        }
    }

    public function resetPasswordView(Request $request): View|RedirectResponse
    {
        $customer = $this->customerPasswordResetService->findCustomerHoldingCode(identity: base64_decode(RequestText::of($request['identity'])), code: RequestText::of($request['token']));
        if (isset($customer)) {
            $token = $request['token'];
            return view(VIEW_FILE_NAMES['reset_password'], compact('token'));
        }
        Toastr::error(translate('Invalid_credentials'));
        return back();
    }

    public function resetPasswordSubmit(Request $request): View|Redirector|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|same:confirm_password',
        ]);

        $token = $request['reset_token'];
        if ($validator->fails()) {
            Toastr::error(translate('password_mismatch'));
            return view(VIEW_FILE_NAMES['reset_password'], compact('token'));
        }

        $customer = $this->customerPasswordResetService->findCustomerHoldingCode(identity: base64_decode(RequestText::of($request['identity'])), code: (string)$token);

        if (isset($customer)) {
            $this->customerPasswordResetService->resetPassword(customer: $customer, password: $request['password'], alsoSet: ['is_email_verified' => 1]);
            Toastr::success(translate('Password_reset_successfully'));
            return redirect('/');
        }
        Toastr::error(translate('Invalid_data'));
        return back();
    }

    public function verifyRecoverPassword(Request $request): View|RedirectResponse|JsonResponse
    {
        if (!$request->has('token') || empty($request['token'])) {
            if (request()->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => translate('The_token_field_is_required'),
                ]);
            }
            Toastr::error(translate('The_token_field_is_required'));
            return redirect()->back();
        }

        $result = RecaptchaService::verificationStatus(request: $request, session: 'default_recaptcha_id_customer_auth', action: "customer_auth", firebase: true);
        if ($result && !$result['status']) {
            if ($request->ajax()) {
                return response()->json([
                    'error' => $result['message'],
                ]);
            }

            Toastr::error($result['message']);
            return back();
        }

        $firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification') ?? [];
        $phoneVerification = base64_decode($request['type']) == 'phone_verification';
        $identity = base64_decode(RequestText::of($request['identity']));

        $maxOTPHit = getWebConfig(name: 'maximum_otp_hit') ?? 5;
        $maxOTPHitTime = app(OneTimeCodeResendInterval::class)->seconds(); // seconds
        $tempBlockTime = app(OneTimeCodeBlock::class)->blockLength(); // seconds
        $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $identity]);
        $customer = $this->customerPasswordResetService->findCustomer(identity: $identity);

        if ($verificationData) {
            $validateBlock = 0;
            $errorMsg = translate('OTP_is_not_matched');
            if (isset($verificationData->temp_block_time) && Carbon::parse($verificationData->temp_block_time)->DiffInSeconds() <= $tempBlockTime) {
                $time = $tempBlockTime - Carbon::parse($verificationData->temp_block_time)->DiffInSeconds();
                $validateBlock = 1;
                $errorMsg = translate('please_try_again_after_') . waitingTime(seconds: $time);
            } else if ($verificationData['is_temp_blocked'] == 1 && Carbon::parse($verificationData['updated_at'])->DiffInSeconds() >= $tempBlockTime) {
                $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $identity], value: [
                    'otp_hit_count' => 0,
                    'is_temp_blocked' => 0,
                    'temp_block_time' => null,
                ]);
                $validateBlock = 1;
                $errorMsg = translate('OTP_is_not_matched');
            } else if ($verificationData['otp_hit_count'] >= $maxOTPHit && Carbon::parse($verificationData['updated_at'])->DiffInSeconds() < $maxOTPHitTime && $verificationData['is_temp_blocked'] == 0) {
                $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $identity], value: [
                    'is_temp_blocked' => 1,
                    'temp_block_time' => now(),
                ]);

                $validateBlock = 1;
                $time = $tempBlockTime - Carbon::parse($verificationData['temp_block_time'])->DiffInSeconds();
                $errorMsg = translate('Too_many_attempts.') . ' ' . translate('please_try_again_after_') . waitingTime(seconds: $time);
            }
            $verificationData = $this->phoneOrEmailVerificationRepo->getFirstWhere(params: ['phone_or_email' => $identity]);
            $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $identity], value: [
                'otp_hit_count' => ($verificationData['otp_hit_count'] + 1),
                'updated_at' => now(),
            ]);
            if ($validateBlock) {
                if (request()->ajax()) {
                    return response()->json([
                        'status' => 0,
                        'message' => $errorMsg
                    ]);
                }
                Toastr::error($errorMsg);
                return redirect()->back();
            }
        }

        $tokenVerifyStatus = false;
        $proof = RequestText::of($request['token']);
        if ($verificationData && $phoneVerification && $firebaseOTPVerification && $firebaseOTPVerification['status']) {
            $firebaseVerify = $this->firebaseService->verifyOtp($verificationData['token'], $verificationData['phone_or_email'], $request['token']);
            $tokenVerifyStatus = (bool)($firebaseVerify['status'] == 'success');
            if (!$tokenVerifyStatus) {
                $this->phoneOrEmailVerificationRepo->updateOrCreate(params: ['phone_or_email' => $identity], value: [
                    'otp_hit_count' => ($verificationData['otp_hit_count'] + 1),
                    'updated_at' => now(),
                    'temp_block_time' => null,
                ]);
                Toastr::error(translate(strtolower($firebaseVerify['errors'])));
                return back();
            }
            $proof = (string)$verificationData['token'];
            $tokenVerifyStatus = isset($customer) && $this->customerPasswordResetService->acceptVerifiedProof(
                    customer: $customer,
                    proof: $proof,
                    verifiedPhone: (string)($firebaseVerify['result']['phoneNumber'] ?? ''),
                );
        } else {
            $tokenVerifyStatus = (bool)$this->customerPasswordResetService->findCustomerHoldingCode(identity: $identity, code: $proof);
        }

        if ($tokenVerifyStatus) {
            if (isset($verificationData->temp_block_time) && \Illuminate\Support\Carbon::parse($verificationData->temp_block_time)->DiffInSeconds() <= $tempBlockTime) {
                $time = $tempBlockTime - Carbon::parse($verificationData->temp_block_time)->DiffInSeconds();
                $errorMsg = translate('please_try_again_after_') . waitingTime(seconds: $time);
                if (request()->ajax()) {
                    return response()->json([
                        'status' => 0,
                        'message' => $errorMsg
                    ]);
                }
                Toastr::error($errorMsg);
                return redirect()->back();
            }

            $this->customerRepo->updateWhere(params: ['id' => $customer['id']], data: [
                'is_phone_verified' => 1,
            ]);
            return redirect()->route('customer.auth.reset-password', ['identity' => base64_encode($identity), 'token' => $proof]);
        }

        $errorMsg = translate('OTP_is_not_matched');
        if (request()->ajax()) {
            return response()->json([
                'status' => 0,
                'message' => $errorMsg
            ]);
        }
        Toastr::error($errorMsg);
        return redirect()->back();
    }
}
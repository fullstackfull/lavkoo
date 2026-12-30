<?php

namespace App\Http\Controllers\RestAPI\v1\auth;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoginSetupRepositoryInterface;
use App\Contracts\Repositories\PhoneOrEmailVerificationRepositoryInterface;
use App\Exceptions\ProviderRefusedException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Marketing\MarketingConsentChoice;
use App\Rules\OneAccountPerEmail;
use App\Rules\OneAccountPerPhone;
use App\Services\Identity\CustomerPhone;
use App\Services\Identity\PasswordOfAProviderAccount;
use App\Services\Identity\RegistrationProof;
use App\Services\Identity\WhoAProviderVouchesFor;
use App\Services\SocialLoginConfirmationService;
use App\Utils\CartManager;
use App\Utils\Helpers;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SocialAuthController extends Controller
{
    public function __construct(
        private readonly CustomerRepositoryInterface                 $customerRepo,
        private readonly PhoneOrEmailVerificationRepositoryInterface $phoneOrEmailVerificationRepo,
        private readonly LoginSetupRepositoryInterface               $loginSetupRepo,
        private readonly SocialLoginConfirmationService              $socialLoginConfirmationService,
        private readonly RegistrationProof                           $registrationProof,
        private readonly WhoAProviderVouchesFor                      $providers,
    )
    {
    }

    public function social_login(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'unique_id' => 'required',
            'medium' => 'required|in:google,facebook,apple',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        try {
            $data = $this->providers->ask(medium: $request['medium'], token: (string) $request['token'], uniqueId: (string) $request['unique_id']);
        } catch (ProviderRefusedException $refused) {
            report($refused);

            return response()->json(['error' => translate('wrong_credential')]);
        }

        $email = $request['email'];
        if (($request['medium'] == 'apple' || $email === $data['email']) && User::query()->where(['email' => $data['email'], 'is_active' => 0])->exists()) {
            return response()->json(['error_message' => translate('customer_not_found_or_account_has_been_suspended')]);
        }

        if ($request['medium'] == 'apple' && isset($data['email'])) {
            $fast_name = strstr($data['email'], '@', true);
            $user = User::where('email', $data['email'])->first();
            if (isset($user) == false) {
                $user = User::create([
                    'f_name' => $fast_name,
                    'email' => $data['email'],
                    'phone' => '',
                    'password' => PasswordOfAProviderAccount::nobodyKnows(),
                    'is_active' => 1,
                    'login_medium' => $request['medium'],
                    'social_id' => $data['sub'],
                    'is_phone_verified' => 0,
                    'is_email_verified' => 1,
                    'referral_code' => Helpers::generate_referer_code(),
                    'temporary_token' => Str::random(40)
                ]);
            } else {
                $user->temporary_token = Str::random(40);
                $user->save();
            }
            if (!isset($user->phone)) {
                return response()->json([
                    'token_type' => 'update phone number',
                    'temporary_token' => $user->temporary_token]);
            }

            $token = self::login_process_passport($user);
            if ($token != null) {

                CartManager::cartListSessionToDatabase($request);
                return response()->json(['token' => $token]);
            }
            return response()->json(['error_message' => translate('customer_not_found_or_account_has_been_suspended')]);


        } elseif (strcmp($email, $data['email']) === 0) {
            $name = explode(' ', $data['name'] ?? strstr($email, '@', true));
            if (count($name) > 1) {
                $fast_name = implode(" ", array_slice($name, 0, -1));
                $last_name = end($name);
            } else {
                $fast_name = implode(" ", $name);
                $last_name = '';
            }
            $user = User::where('email', $email)->first();
            if (isset($user) == false) {
                $user = User::create([
                    'f_name' => $fast_name,
                    'l_name' => $last_name,
                    'email' => $email,
                    'phone' => '',
                    'password' => PasswordOfAProviderAccount::nobodyKnows(),
                    'is_active' => 1,
                    'login_medium' => $request['medium'],
                    'social_id' => $data['sub'] ?? $data['id'],
                    'is_phone_verified' => 0,
                    'is_email_verified' => 1,
                    'referral_code' => Helpers::generate_referer_code(),
                    'temporary_token' => Str::random(40)
                ]);
            } else {
                $user->temporary_token = Str::random(40);
                $user->save();
            }
            if (!isset($user->phone)) {
                return response()->json([
                    'token_type' => 'update phone number',
                    'temporary_token' => $user->temporary_token]);
            }

            $token = self::login_process_passport($user);
            if ($token != null) {

                CartManager::cartListSessionToDatabase($request);
                return response()->json(['token' => $token]);
            }
            return response()->json(['error_message' => translate('customer_not_found_or_account_has_been_suspended')]);
        }

        return response()->json(['error' => translate('email_does_not_match')]);
    }

    public static function login_process_passport($user):?string
    {
        $token = null;
        if (isset($user)) {
            auth()->login($user);
            $token = auth()->user()->createToken('LaravelAuthApp')->accessToken;
        }

        return $token;
    }

    public function update_phone(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'temporary_token' => 'required',
            'phone' => 'required|min:11|max:14'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = User::where(['temporary_token' => $request->temporary_token])->first();
        if (!$user) {
            return response()->json(['errors' => [
                ['code' => 'temporary_token', 'message' => translate('invalid_request')]
            ]], 403);
        }

        // An account is opened here with no phone at all, so this is where its number arrives, and nothing has proved it yet.
        if (CustomerPhone::takenBy($request->phone, exceptId: $user->id) !== null) {
            return response()->json(['errors' => [
                ['code' => 'phone', 'message' => OneAccountPerPhone::alreadyRegistered()]
            ]], 403);
        }

        $user->phone = $request->phone;
        $user->save();


        $phoneVerification = getLoginConfig(key: 'phone_verification');

        if ($phoneVerification == 1) {
            return response()->json([
                'token_type' => 'phone verification on',
                'temporary_token' => $request['temporary_token']
            ]);

        } else {
            return response()->json(['message' => translate('phone_number_updated_successfully')]);
        }
    }

    public function customerSocialLogin(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|string',
            'unique_id' => ['required', Rule::prohibitedIf(static fn (): bool => is_array($request['unique_id']))],
            'email' => 'required_if:medium,google,facebook',
            'medium' => 'required|in:google,facebook,apple',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        try {
            $person = $this->providers->ask(medium: $request['medium'], token: (string) $request['token'], uniqueId: (string) $request['unique_id']);
        } catch (ProviderRefusedException $refused) {
            report($refused);

            return response()->json([
                'errors' => [['code' => 'auth-001', 'message' => 'Invalid Token']],
                'message' => 'Invalid Token',
            ], 401);
        }

        if ($request['medium'] !== 'apple' && $request['email'] !== $person['email']) {
            return response()->json(['error' => translate('email_does_not_match')], 403);
        }

        $existingUser = $this->customerRepo->getFirstWhere(params: ['email' => $person['email']]);

        if (!$existingUser) {
            // The provider has just vouched for this address and no account holds it, so the answer is "register". The token the caller is
            // given back is what registration-with-social-media takes as the proof that this call happened.
            $temporaryToken = $this->registrationProof->issue(proved: (string) $person['email'], how: RegistrationProof::PROVIDER);

            return response()->json(['temp_token' => $temporaryToken, 'status' => false, 'new_user' => 0, 'socialResponse' => []]);
        }

        if (!$existingUser['is_active'] || (getLoginConfig(key: 'phone_verification') && !$existingUser['is_phone_verified'])) {
            return response()->json([
                'user' => $existingUser,
                'status' => false,
                'temporary_token' => $this->socialLoginConfirmationService->issue(customer: $existingUser, medium: $request['medium']),
            ]);
        }

        $this->customerRepo->updateWhere(params: ['email' => $person['email']], data: [
            'is_email_verified' => 1,
            'email_verified_at' => now()
        ]);
        $token = $existingUser->createToken('LaravelAuthApp')->accessToken;
        return response()->json(['token' => $token, 'status' => true]);
    }

    public function existingAccountCheck(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'user_response' => 'required|in:0,1',
            'medium' => 'required|in:google,facebook,apple',
            'temporary_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $user = $this->socialLoginConfirmationService->redeem(
            temporaryToken: $request['temporary_token'],
            email: $request['email'],
            medium: $request['medium'],
        );

        if (!$user) {
            return response()->json(['errors' => [
                ['code' => 'temporary_token', 'message' => translate('invalid_request')]
            ]], 403);
        }

        if (!$user['is_active']) {
            return response()->json(['errors' => [
                ['code' => 'active', 'message' => translate('account_suspended')]
            ]], 403);
        }

        if ($request['user_response'] == 1) {
            $this->customerRepo->updateWhere(params: ['id' => $user['id']], data: [
                'email_verified_at' => now(),
                'login_medium' => $request['medium'],
            ]);

            $token = $user->createToken('LaravelAuthApp')->accessToken;
            return response()->json(['token' => $token, 'status' => true]);
        }

        $this->customerRepo->updateWhere(params: ['id' => $user['id']], data: [
            'email' => null,
            'email_verified_at' => null,
        ]);

        return response()->json(['temp_token' => Str::random(40), 'status' => false]);
    }

    public function registrationWithSocialMedia(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', new OneAccountPerEmail()],
            'phone' => ['required', 'min:6', 'max:20', new OneAccountPerPhone(message: OneAccountPerPhone::ALREADY_REGISTERED)],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // Before the phone is looked up, not after: an answer about who already holds a number is itself something a caller who has
        // proved nothing should not be given.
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

        $user = $this->customerRepo->add(data: [
            'name' => $request['name'],
            'f_name' => $request['name'],
            'l_name' => '',
            'email' => $request['email'],
            'phone' => $request['phone'],
            'password' => PasswordOfAProviderAccount::nobodyKnows(),
            'temporary_token' => $temporaryToken,
            'email_verified_at' => now(),
            'referral_code' => Helpers::generate_referer_code(),
            'login_medium' => 'social',
        ]);

        // The marketing choice this form offered, through the one service the website's registration uses (I1-05, A1-V6): a yes
        // per ticked channel, a no per box that was shown and left empty, and 0 before anything is read while the gate or the
        // forms switch is off. A SOCIAL LOGIN that creates an account is not this: it shows no boxes, so it files no choice.
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $user['id'], input: $request->all());

        $phoneVerificationStatus = getLoginConfig(key: 'phone_verification') ?? 0;
        if ($phoneVerificationStatus) {
            return response()->json(['temp_token' => $temporaryToken, 'status' => false]);
        }

        $token = $user->createToken('LaravelAuthApp')->accessToken;
        return response()->json(['token' => $token]);
    }
}

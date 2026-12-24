<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Models\Admin;
use App\Enums\UserRole;
use App\Enums\SessionKey;
use Illuminate\Http\Request;
use App\Services\AdminService;
use App\Services\RecaptchaService;
use App\Services\Staff\AdminSecondFactor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use App\Http\Controllers\BaseController;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class LoginController extends BaseController
{
    public function __construct(private readonly Admin $admin, private readonly AdminService $adminService, private readonly AdminSecondFactor $secondFactor)
    {
        $this->middleware('guest:admin', ['except' => ['logout']]);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable
    {

        $loginTypes = [
            UserRole::ADMIN => getWebConfig(name: 'admin_login_url'),
            UserRole::EMPLOYEE => getWebConfig(name: 'employee_login_url')
        ];

        $userType = array_search($type, $loginTypes);
        abort_if(!$userType, 404);

        return view('admin-views.auth.login')->with(['role' => $userType, 'asksForACode' => $this->secondFactor->isRequired()]);
    }

    public function login(Request $request): RedirectResponse
    {
        $sessionKey = ($request['role'] == 'admin') ? SessionKey::ADMIN_RECAPTCHA_KEY: SessionKey::EMPLOYEE_RECAPTCHA_KEY;

        $result = RecaptchaService::verificationStatus(request: $request, session: $sessionKey, action: "login");
        if ($result && !$result['status']) {
            ToastMagic::error($result['message']);
            return back();
        }

        $admin = $this->admin->where('email', $request['email'])->first();
        if (isset($admin) && in_array($request['role'], [UserRole::ADMIN, UserRole::EMPLOYEE]) && $admin->status) {
            if ($admin['id'] == 1 && $request['role'] != 'admin') {
                return redirect()->back()->withInput($request->only('email', 'remember'))
                    ->withErrors([translate('Please_login_from_the_admin_login_page')]);
            }
            if ($admin['id'] != 1 && $request['role'] != 'employee') {
                return redirect()->back()
                    ->withInput($request->only('email', 'remember'))
                    ->withErrors([translate('Please_login_from_the_employee_login_page')]);
            }
            $signedIn = $this->adminService->isLoginSuccessful(
                email: $request['email'],
                password: $request['password'],
                rememberToken: $this->secondFactor->isRequiredOf(admin: $admin) ? null : $request['remember'],
                alsoProven: fn (Admin $proven): bool => $this->secondFactor->letsIn(admin: $proven, request: $request),
            );
            if ($signedIn) {
                return redirect()->route('admin.dashboard.index');
            }
        }

        ToastMagic::error($this->secondFactor->isRequired()
            ? translate('the_e_mail_the_password_or_the_code_is_not_right_or_too_many_codes_were_tried_or_the_account_is_suspended')
            : translate('credentials_does_not_match_or_your_account_has_been_suspended'));
        return redirect()->back()->withInput($request->only('email', 'remember'));
    }

    public function logout(): RedirectResponse
    {
        $authType = auth('admin')->id() == 1 ? 'admin' : 'employee';
        $this->adminService->logout();
        // The key the vendor panel's own logout names, and the one the language files hold a translation for. This line named
        // `'logged out successfully'` -- the same sentence written as prose rather than as a key -- and the two are different keys:
        // `resources/lang/sa/messages.php` translates `logged_out_successfully` and holds no spaced spelling at all, so an operator
        // reading Saudi Arabic was shown the humanised key while a seller logging out of the other panel was shown Arabic. In `ae` the
        // spaced spelling exists and its text is ENGLISH, which is the same gap one step further on. See
        // `Tests\Unit\Localization\BothPanelsSayGoodbyeInTheReadersLanguageTest`.
        session()->flash('success', translate('logged_out_successfully'));
        if ($authType == 'employee') {
            return redirect('login/' . getWebConfig(name: 'employee_login_url'));
        } else {
            return redirect('login/' . getWebConfig(name: 'admin_login_url'));
        }
    }
}

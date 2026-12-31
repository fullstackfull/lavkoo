<?php

namespace App\Http\Controllers\Vendor\Auth;

use App\Enums\SessionKey;
use App\Models\Seller;
use App\Services\Profiles\Members\MemberDoor;
use App\Services\VendorService;
use App\Services\RecaptchaService;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\RedirectResponse;
use App\Http\Requests\Vendor\LoginRequest;
use App\Repositories\VendorWalletRepository;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use App\Contracts\Repositories\VendorRepositoryInterface;

class LoginController extends Controller
{
    public function __construct(
        private readonly VendorRepositoryInterface $vendorRepo,
        private readonly VendorService             $vendorService,
        private readonly VendorWalletRepository    $vendorWalletRepo,
    )
    {
        $this->middleware('guest:seller', ['except' => ['logout']]);
    }

    public function getLoginView(MemberDoor $members): View|RedirectResponse
    {
        return $members->principal() === null ? view('vendor-views.auth.login') : redirect()->route('member.page');
    }

    public function login(LoginRequest $request, MemberDoor $members): RedirectResponse
    {
        $result = RecaptchaService::verificationStatus(request: $request, session: SessionKey::VENDOR_RECAPTCHA_KEY, action: "login");
        if ($result && !$result['status']) {
            ToastMagic::error($result['message']);
            return back()->withInput($request->only('email'));
        }

        $vendor = $this->vendorRepo->getFirstWhere(['email' => $request['email']]);
        if (!$vendor) {
            ToastMagic::error(translate('credentials_doesnt_match'));
            return back()->withInput($request->only('email'));
        }
        $passwordCheck = Hash::check($request['password'], $vendor['password']);
        // One address for everybody: whoever looks after a page and sells nothing is led to it, and never into the panel of a seller.
        if ($passwordCheck && $vendor['status'] === Seller::MEMBER && $members->signIn(email: $request['email'], password: $request['password'])) {
            return redirect()->route('member.page');
        }

        if ($passwordCheck && $vendor['status'] !== 'approved') {
            ToastMagic::error(translate('Not_approve_yet') . '!');
            return back()->withInput($request->only('email'));
        }
        if ($this->vendorService->isLoginSuccessful($request->email, $request->password, $request->remember)) {
            if ($this->vendorWalletRepo->getFirstWhere(params: ['id' => auth('seller')->id()]) === false) {
                $this->vendorWalletRepo->add($this->vendorService->getInitialWalletData(vendorId: auth('seller')->id()));
            }
            ToastMagic::info(translate('welcome_to_your_dashboard') . '.');
            return redirect()->route('vendor.dashboard.index');
        } else {
            ToastMagic::error(translate('credentials_doesnt_match'));
            return back()->withInput($request->only('email'));
        }
    }

    public function logout(): RedirectResponse
    {
        $this->vendorService->logout();
        ToastMagic::success(translate('logged_out_successfully') . '.');
        return redirect()->route('vendor.auth.login');
    }
}

<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\VendorPasswordRequest;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberDoor;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** How a person comes to their own page: by the link the shop gave them, and then by address and password. */
class DoorController extends Controller
{
    public function __construct(private readonly MemberDoor $door)
    {
    }

    public function show(): View|RedirectResponse
    {
        abort_unless($this->door->isOpen(), 404);

        return $this->door->principal() === null ? view('web-views.member.login') : redirect()->route('member.page');
    }

    public function signIn(Request $request): RedirectResponse
    {
        abort_unless($this->door->isOpen(), 404);
        $sent = $request->validate(['email' => ['required', 'string', 'email', 'max:255'], 'password' => ['required', 'string', 'max:255']]);
        if (!$this->door->signIn(email: $sent['email'], password: $sent['password'])) {
            ToastMagic::error(translate('credentials_doesnt_match'));

            return back()->withInput(['email' => $sent['email']]);
        }

        return redirect()->route('member.page');
    }

    public function invited(MemberAccounts $accounts, string $word): View
    {
        abort_unless($this->door->isOpen(), 404);

        return view('web-views.member.invited', ['word' => $word, 'member' => $accounts->invitedBy($word)]);
    }

    public function accept(VendorPasswordRequest $request, MemberAccounts $accounts, string $word): RedirectResponse
    {
        abort_unless($this->door->isOpen(), 404);
        if (!$accounts->accept(word: $word, password: $request->validated('password'))) {
            return redirect()->route('member.invited', $word);
        }
        ToastMagic::success(translate('your_password_is_kept_now_sign_in'));

        return redirect()->route('member.login');
    }
}

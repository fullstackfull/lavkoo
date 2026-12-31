<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Exceptions\PlatformAdminGrantRefusedException;
use App\Exceptions\PlatformAdminMfaRefusedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PhoneAccessRequest;
use App\Services\Analytics\Support\QrCode;
use App\Services\PlatformAdmin\PanelOperator;
use App\Services\PlatformAdmin\PhoneAccessOfThePanel;
use App\Services\PlatformAdmin\PhoneKeys;
use App\Services\Staff\AdminStepUp;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Who may manage the shop from the phone: the main administrator reads it here, gives it, takes it back and enrols the second factor. The route lets nobody else in.
 *
 * Giving and enrolling ask for the administrator's own password each time, whatever the shop's setting for sensitive actions says: they open the shop to a device.
 * Withdrawing asks for nothing, because it only ever closes.
 */
class PhoneAccessController extends Controller
{
    public function __construct(private readonly PhoneAccessOfThePanel $access, private readonly AdminStepUp $stepUp)
    {
    }

    public function index(Request $request): View
    {
        $state = $this->access->state();
        $people = $state['ready'] ? $this->access->people() : collect();

        return view('admin-views.settings.phone-access', [
            'state' => $state,
            'people' => $people,
            'employees' => $state['may_give'] ? $this->access->employees() : collect(),
            'markets' => $this->access->markets(),
            'rooms' => PhoneKeys::rooms(),
            'changes' => $state['ready'] ? $this->access->lastChanges() : collect(),
            'chosen' => $people->first(static fn (array $one): bool => (int) $one['admin']->id === $request->integer('of')),
        ]);
    }

    public function give(PhoneAccessRequest $request): RedirectResponse
    {
        if (!$this->stepUp->confirmFromRequest(request: $request)) {
            return $this->backWithoutTheProof($request);
        }

        try {
            $this->access->give(
                operator: $this->operator($request),
                adminId: $request->integer('admin_id'),
                countries: $request->validated('countries'),
                keys: $request->validated('keys'),
                until: $request->until(),
                approval: $request->validated('approval'),
            );
        } catch (PlatformAdminGrantRefusedException) {
            ToastMagic::error(translate('access_was_not_given_read_the_page_again'));

            return back()->withInput($request->except(AdminStepUp::PASSWORD_FIELD));
        }
        ToastMagic::success(translate('access_was_given'));

        return redirect()->route('admin.settings.phone-access.index');
    }

    public function withdraw(Request $request, int $admin): RedirectResponse
    {
        try {
            $this->access->withdraw(operator: $this->operator($request), adminId: $admin);
        } catch (PlatformAdminGrantRefusedException) {
            abort(404);
        }
        ToastMagic::success(translate('access_was_withdrawn_and_every_phone_signed_out'));

        return redirect()->route('admin.settings.phone-access.index');
    }

    public function signOut(Request $request, int $admin): RedirectResponse
    {
        $this->access->signOutEverywhere(operator: $this->operator($request), adminId: $admin);
        ToastMagic::success(translate('every_phone_of_this_person_was_signed_out'));

        return back();
    }

    /** The secret is drawn once, in this answer, and is kept nowhere it could be read again: not in the session, not in a log, not in the cache of the browser. */
    public function enrol(Request $request, int $admin, QrCode $codes): Response|RedirectResponse
    {
        if (!$this->stepUp->confirmFromRequest(request: $request)) {
            return $this->backWithoutTheProof($request);
        }

        try {
            $factor = $this->access->enrol(operator: $this->operator($request), adminId: $admin);
        } catch (PlatformAdminMfaRefusedException) {
            ToastMagic::error(translate('give_this_person_access_first'));

            return redirect()->route('admin.settings.phone-access.index');
        }

        return response()->view('admin-views.settings.phone-access-factor', [
            'person' => $this->access->people()->firstWhere(static fn (array $one): bool => (int) $one['admin']->id === $admin)['admin'],
            'factor' => $factor,
            'picture' => $codes->svg(text: $factor->uri, size: 208),
        ])->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    public function confirm(Request $request, int $admin): RedirectResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:12']], ['code.*' => translate('type_the_six_digits_the_app_shows')])['code'];

        try {
            $this->access->confirm(operator: $this->operator($request), adminId: $admin, code: $code);
            ToastMagic::success(translate('the_second_factor_is_in_force'));
        } catch (PlatformAdminMfaRefusedException) {
            ToastMagic::error(translate('that_is_not_the_code_the_app_shows_now'));
        }

        return redirect()->route('admin.settings.phone-access.index');
    }

    private function operator(Request $request): PanelOperator
    {
        return new PanelOperator(adminId: (int) auth('admin')->id(), ip: $request->ip());
    }

    private function backWithoutTheProof(Request $request): RedirectResponse
    {
        ToastMagic::error(translate('that_is_not_your_password'));

        return redirect()->route('admin.settings.phone-access.index')->withInput($request->except(AdminStepUp::PASSWORD_FIELD));
    }
}

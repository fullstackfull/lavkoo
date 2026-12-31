<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Services\AdminService;
use App\Services\Profiles\Commission\CommissionStage;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;

/** What the pages of the commission share. While the shop has it off they are not there, but for the master administrator and the one page that turns it on. */
abstract class CommissionPages extends Controller
{
    /** What the master administrator reaches while it is off. */
    protected const WHILE_IT_IS_OFF = [];

    public function callAction($method, $parameters): mixed
    {
        // What a person earns comes from every country at once, so whoever works for some of them alone is not shown it.
        $countries = app(StaffCountryScope::class);
        abort_if($countries->enabled() && $countries->countriesOf(auth('admin')->user()) !== null, 403);
        abort_unless(app(CommissionStage::class)->isOn() || (in_array($method, static::WHILE_IT_IS_OFF, true) && $this->isTheMaster()), 404);

        return parent::callAction($method, $parameters);
    }

    protected function isTheMaster(): bool
    {
        return app(AdminService::class)->isMasterAdmin(admin: auth('admin')->user());
    }

    protected function me(): int
    {
        return (int) auth('admin')->id();
    }

    protected function done(Closure $act, string $said): RedirectResponse
    {
        try {
            $act();
            ToastMagic::success($said);
        } catch (ProfileRefusedException $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }

        return back();
    }
}

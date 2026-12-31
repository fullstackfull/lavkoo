<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Services\Profiles\QuietProfiles;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Proposes to hide the pages nothing happens on. The administration ticks those it agrees to. */
class QuietProfilesController extends Controller
{
    public function __construct(private readonly QuietProfiles $quiet)
    {
    }

    public function callAction($method, $parameters): mixed
    {
        abort_unless($this->quiet->isOn(), 404);

        return parent::callAction($method, $parameters);
    }

    public function index(): View
    {
        return view('admin-views.profiles.quiet', ['pages' => $this->quiet->all(), 'days' => $this->quiet->days(), 'areOpeningsCounted' => $this->quiet->areOpeningsCounted()]);
    }

    public function hide(Request $request): RedirectResponse
    {
        $ids = $request->validate(['profiles' => ['required', 'array'], 'profiles.*' => ['integer']])['profiles'];
        ToastMagic::success(translate('pages_hidden_now') . ': ' . $this->quiet->hide(ids: array_map(intval(...), $ids)));

        return redirect()->route('admin.profiles.quiet.index');
    }
}

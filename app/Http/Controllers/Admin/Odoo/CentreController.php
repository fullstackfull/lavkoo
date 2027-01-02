<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Http\Controllers\Controller;
use App\Models\Odoo\OdooInstallation;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Engine\Centre;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\Stops;
use App\Services\Odoo\Engine\WaitingRoom;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The first page of the centre of the shops and Odoo, the switch of the whole, what is stopped, and the trail. */
class CentreController extends Controller
{
    public function __construct(private readonly Centre $centre, private readonly Installation $installation, private readonly Stops $stops, private readonly WaitingRoom $waiting)
    {
    }

    public function index(): View
    {
        return view('admin-views.odoo.engine.centre', [
            'isOn' => OdooInstallation::query()->first()?->is_on === true,
            'hostIsOn' => (bool) config('odoo.enabled'),
            'hostWrites' => (bool) config('odoo.external_writes_enabled'),
            'hasMoved' => $this->installation->hasMoved(),
            'streams' => $this->centre->streams(),
            'markets' => $this->centre->markets(),
            'connections' => $this->centre->connections(),
            'stops' => $this->stops->all(),
            'waiting' => $this->waiting->counts(),
            'domains' => OdooDomain::cases(),
        ]);
    }

    public function turn(Request $request): RedirectResponse
    {
        $asked = $request->validate(['is_on' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:190']]);
        $this->installation->turn(isOn: (bool) $asked['is_on'], adminId: (int) auth('admin')->id(), reason: $asked['reason']);
        SafeToast::success(translate($asked['is_on'] ? 'odoo_the_centre_is_on' : 'odoo_the_centre_is_off'));

        return back();
    }

    public function settle(): RedirectResponse
    {
        $this->installation->settleHere(adminId: (int) auth('admin')->id());
        SafeToast::success(translate('saved'));

        return back();
    }

    public function stop(Request $request): RedirectResponse
    {
        $asked = $request->validate([
            'level' => ['required', Rule::in(Stops::LEVELS)], 'of' => ['nullable', 'string', 'max:100', 'required_unless:level,everything'], 'reason' => ['required', 'string', 'max:190'],
        ]);
        $this->stops->stop(level: $asked['level'], of: (string) ($asked['of'] ?? ''), adminId: (int) auth('admin')->id(), reason: $asked['reason']);
        SafeToast::success(translate('odoo_it_is_stopped'));

        return back();
    }

    public function lift(Request $request, int $stop): RedirectResponse
    {
        $asked = $request->validate(['reason' => ['required', 'string', 'max:190']]);
        $this->stops->lift(stopId: $stop, adminId: (int) auth('admin')->id(), reason: $asked['reason']);
        SafeToast::success(translate('odoo_it_goes_on'));

        return back();
    }

    public function trail(Request $request): View
    {
        $asked = $request->validate(['scope' => ['nullable', 'integer', 'min:1'], 'what' => ['nullable', 'string', 'max:80']]);

        return view('admin-views.odoo.engine.trail', [
            'lines' => $this->centre->trail(scopeId: isset($asked['scope']) ? (int) $asked['scope'] : null, what: (string) ($asked['what'] ?? '')),
            'streams' => $this->centre->streams(),
            'asked' => $asked,
        ]);
    }
}

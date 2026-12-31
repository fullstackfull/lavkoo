<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Services\AdminService;
use App\Services\Features\FeatureRegistry;
use App\Services\Features\FeaturesOfThePage;
use App\Services\Features\FeatureState;
use App\Services\Features\FeatureTurn;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Every feature of the shop on one page: on, off or not usable yet, why, where it reaches, and where it is changed. Whoever has the door reads it; the master administrator alone switches. */
class FeatureController extends Controller
{
    public function __construct(private readonly AdminService $admins)
    {
    }

    public function index(Request $request, FeaturesOfThePage $page): View
    {
        $show = in_array($request->query('show'), [FeatureState::ON, FeatureState::OFF, FeatureState::NOT_YET], true) ? $request->query('show') : null;

        return view('admin-views.settings.features', [
            'groups' => $page->groups(show: $show),
            'counts' => $page->counts(),
            'show' => $show,
            'maySwitch' => $this->isTheMaster(),
        ]);
    }

    public function turn(Request $request, FeatureTurn $turn, string $feature): RedirectResponse
    {
        abort_unless($this->isTheMaster(), 403);
        $chosen = FeatureRegistry::of($feature) ?? abort(404);
        $on = $request->validate(['to' => ['required', Rule::in([FeatureState::ON, FeatureState::OFF])]])['to'] === FeatureState::ON;

        try {
            $turn->turn($chosen, on: $on);
            ToastMagic::success($chosen->name() . ': ' . translate($on ? 'feature_is_on' : 'feature_is_off'));
        } catch (DomainException $refused) {
            ToastMagic::error($refused->getMessage());
        }

        return back();
    }

    private function isTheMaster(): bool
    {
        return $this->admins->isMasterAdmin(admin: auth('admin')->user());
    }
}

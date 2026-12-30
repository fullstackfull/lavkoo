<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\BaseController;
use App\Services\Approvals\SecondApproverSettings;
use App\Services\Platform\HelpOfARule;
use App\Services\Platform\Policy;
use App\Services\Platform\PolicyRegistry;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The screen behind PolicyRegistry.
 *
 * One page for every rule the platform applies to itself, because the alternative the audit found —
 * a number per class, changeable only by deploying — is what let three definitions of "low stock"
 * and two minimum password lengths coexist without anyone noticing.
 *
 * The form, its validation and its help text are all generated from the declarations, so a rule
 * added to the registry appears here correctly bounded without a line being written in this class.
 *
 * A form that changes a setting which asks for a second person is itself asked about, and until it is approved nothing on it is saved
 * (`SecondApproverSettings`). The values come back to the form as they were typed.
 */
class PlatformPolicyController extends BaseController
{
    public function __construct(private readonly Policy $policy, private readonly SecondApproverSettings $guardedSettings)
    {
    }

    public function index(?Request $request = null, ?string $type = null): View
    {
        $group = $type && isset(PolicyRegistry::GROUPS[$type]) ? $type : array_key_first(PolicyRegistry::GROUPS);
        $groups = collect(PolicyRegistry::GROUPS)->map(fn (array $meta, string $name): array => ['policies' => $this->policy->shownIn($name)] + HelpOfARule::inThisShop($meta))->all();

        return view('admin-views.settings.policies', [
            'groups' => $groups,
            'group' => $group,
            'meta' => $groups[$group],
            'values' => $this->policy->all($group),
            'asksASecondPerson' => $this->guardedSettings->oneIsOnAmong(keys: PolicyRegistry::keysIn($group)),
        ]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        if (!isset(PolicyRegistry::GROUPS[$group])) {
            return redirect()->route('admin.settings.policies.index');
        }

        $validated = $request->validate($this->policy->rules($group));
        $waits = $this->guardedSettings->whyThePoliciesStay(request: $request, values: $validated);

        if ($waits !== null) {
            ToastMagic::warning($waits);

            return back()->withInput($validated);
        }

        $changes = $this->policy->save($validated);

        ToastMagic::success(translate($changes === [] ? 'nothing_changed' : 'the_policy_was_updated'));

        return back();
    }
}

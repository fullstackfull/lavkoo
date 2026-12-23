<?php

namespace App\Http\Middleware;

use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\OneStepOfTheAddress;
use App\Services\Approvals\PanelChange;
use App\Services\Approvals\SecondApprover;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Reflector;

/**
 * The door in front of a critical write of the panel that, by the shop's policy, a second person has to approve (G-14).
 *
 * Declared as `second_approver:{action}` after `admin_step_up`, so the person who asks has proved who they are before anything is opened in
 * their name. While the policy of the action is off, which is how it ships, it reads one setting and lets the request through.
 *
 * A change its own form would refuse is refused by that form first: a second person is not asked to approve what cannot be done. A request
 * that gives one field two values, or a switch that is neither on nor off, is not a change anybody could be asked about, and goes no further.
 * Nor is one that could not be shown whole to the person who decides.
 *
 * An address that ends in the step a person takes may name, after the action, the steps it guards: `second_approver:stock_release,release`. Its
 * other steps go through as they always did.
 */
class EnsureSecondApprover
{
    public function __construct(private readonly SecondApprover $approver, private readonly PanelChange $changes)
    {
    }

    public function handle(Request $request, Closure $next, string $action, string ...$steps): mixed
    {
        $guarded = GuardedAction::from($action);

        if (!OneStepOfTheAddress::isAmong(request: $request, steps: $steps) || !$this->approver->isOn(action: $guarded)) {
            return $next($request);
        }

        abort_if(
            $this->changes->saysTwoThings(request: $request) || $this->changes->isNeitherOnNorOff(request: $request),
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );

        if ($this->changes->onlyTakesAccessAway(request: $request)) {
            return $next($request);
        }

        $this->refuseWhatItsOwnFormRefuses(request: $request);

        $change = $this->changes->of(request: $request, action: $guarded);

        if ($this->changes->cannotBeShownWhole(request: $request, action: $guarded, change: $change)) {
            return $this->notMade(request: $request, why: translate('this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed'));
        }

        $waits = $this->approver->whyItWaits(change: $change, asker: auth('admin')->user(), reason: $this->changes->reasonOf(request: $request, action: $guarded));

        return $waits === null ? $next($request) : $this->notMade(request: $request, why: $waits);
    }

    private function notMade(Request $request, string $why): JsonResponse|RedirectResponse
    {
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(data: ['status' => 'error', 'code' => 'second_approver_required', 'message' => $why], status: 403);
        }

        ToastMagic::warning($why);

        return back();
    }

    /** Making a form request validates it, which is all that is wanted of it here: the controller makes its own. */
    private function refuseWhatItsOwnFormRefuses(Request $request): void
    {
        foreach ($request->route()->signatureParameters(['subClass' => FormRequest::class]) as $parameter) {
            app()->make((string) Reflector::getParameterClassName($parameter));
        }
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Approvals\OneStepOfTheAddress;
use App\Services\Staff\AdminStepUp;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;

/**
 * The door in front of a panel action that changes who may do what (G-14).
 *
 * Declared on the write routes of staff management, of the role form and of the database-settings clean, never on the screens that only
 * show them: a form an employee cannot open is not a form they can confirm.
 *
 * It refuses rather than redirects to a confirmation page, and the refusal is the whole point: a sensitive action that is not confirmed
 * must write NOTHING. The employee proves who they are by sending their own password with the action, which the panel asks for in the
 * screen's own confirmation field; until a screen carries that field the action is refused, which is why the switch above this ships off.
 *
 * An address that ends in the step a person takes may name the steps it asks for: `admin_step_up:release` ({@see OneStepOfTheAddress}).
 */
class EnsureAdminStepUp
{
    /** A forgotten password must not cost a person the page he has just written. Nothing else is put away: other forms carry keys. */
    private const WORDS_THAT_COME_BACK = ['title', 'description'];

    public function __construct(private readonly AdminStepUp $stepUp)
    {
    }

    public function handle(Request $request, Closure $next, string ...$steps): mixed
    {
        if (!OneStepOfTheAddress::isAmong(request: $request, steps: $steps) || !$this->stepUp->isRequired()) {
            return $next($request);
        }

        if ($this->stepUp->isFresh(request: $request) || $this->stepUp->confirmFromRequest(request: $request)) {
            return $next($request);
        }

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(data: ['status' => 'error', 'code' => 'step_up_required', 'message' => translate('confirm_your_password_to_continue')], status: 403);
        }

        ToastMagic::warning(translate('confirm_your_password_to_continue'));

        return back()->withInput($request->only(self::WORDS_THAT_COME_BACK));
    }
}

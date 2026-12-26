<?php

namespace App\Http\Controllers\Admin\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Support\SafeToast;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

/**
 * What the storefront screens share: a step is taken by the service that owns it, and what comes back to the person is the step done or the reason the service refused it, in
 * the words of the service. The service decides; the screen does not repeat its rules.
 */
abstract class StorefrontAdminController extends Controller
{
    /**
     * Takes one step and answers on the page the person was on: with the step done, or with why it was refused, keeping what they typed.
     *
     * `$done` may be a closure over what the step answered, for a step whose outcome decides what the person is told -- withdrawing a
     * record that was never there changed nothing, and showing the success of a withdrawal for it would say otherwise.
     *
     * `$next` names another page to go on to once the step is done, for a step after which the page the person was on has nothing left to do.
     *
     * @param Closure(): mixed $step
     * @param string|Closure(mixed): string $done
     * @param Closure(mixed): RedirectResponse|null $next
     */
    protected function attempt(Closure $step, string|Closure $done, ?Closure $next = null): RedirectResponse
    {
        try {
            $outcome = $step();
        } catch (PDOException $failure) {
            // A failure of the database is not a refusal, and its message holds the statement: it must not reach the screen. A deadlock inside a step that opened
            // a transaction within another comes as a PDOException of its own and not as a QueryException.
            throw $failure;
        } catch (InvalidArgumentException|RuntimeException $refusal) {
            SafeToast::error(translate('this_step_was_refused'), $refusal->getMessage());

            return back()->withInput();
        }

        ToastMagic::success(translate($done instanceof Closure ? $done($outcome) : $done));

        return $next === null ? back() : $next($outcome);
    }
}

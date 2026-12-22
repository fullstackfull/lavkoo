<?php

namespace App\Services\Storefront;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Who a lifecycle change is recorded against, and whether they may make it (I2-11, the owner's decision of 2026-12-02).
 *
 * The screens had this right from the start: the person of a change is the admin who is SIGNED IN, a name typed into the form is ignored,
 * and the route carries the `storefront_lifecycle` permission. `gcc:storefront:state` did not. It took the same four steps from a shell
 * with a typed `--by` and no role check at all -- honestly recorded, because its audit line files the SYSTEM as the actor and keeps the
 * typed name as context, but not permission-gated. The owner was asked which reading of "every change is permission-gated" they meant and
 * chose the wider one: **every route, the console included.**
 *
 * So this is the one place that answers both questions, for the screens and for the command, because a rule in two places is a rule that
 * can disagree with itself. The permission is asked through `StorefrontPermissionService`, which reads the panel's own role access through
 * `StaffModuleAccess` -- the console signs the named employee in on the admin guard first, so the rule it meets is literally the panel's and
 * not a second implementation of it.
 *
 * **It ships OFF** (`gcc.storefronts.lifecycle.console_requires_an_employee`). With the switch closed the command behaves exactly as it
 * does today: the typed `--by` is the person recorded and no role is asked for. That is deliberate and it is the owner's to open, because
 * turning it on takes the step away from an operator who holds a shell and nothing else -- a real operational change, on a platform where
 * the shell may be the only way in during an incident. The code is here, tested in both states, waiting for that decision.
 *
 * `status` is never gated either way: it reads and writes nothing, and an operator who cannot see what a market still needs cannot fix it.
 */
final class LifecycleActor
{
    /**
     * The name a change is recorded against, in the one format every surface uses.
     *
     * Was written out twice, in `StorefrontLifecycleRequest::person()` and `StorefrontDefaultRequest::person()`, and a third copy was
     * about to be written for the console. One place instead, so an audit trail read a year from now spells the actor the same way
     * whichever surface made the change.
     */
    public static function nameOf(?Admin $admin): string
    {
        return trim(sprintf('%s (admin %s)', (string) $admin?->name, (string) $admin?->getKey()));
    }

    /** Whether the console asks for an employee at all. Off as the platform ships; see the class note for why that is the owner's. */
    public function theConsoleAsksForAnEmployee(): bool
    {
        return (bool) config('gcc.storefronts.lifecycle.console_requires_an_employee', false);
    }

    /**
     * The person a console change is recorded against.
     *
     * @param string|null $named what `--as` carried: an admin's id or e-mail
     * @param string $typedBy what `--by` carried, which is the person recorded while the switch is closed
     * @param string|null $country the storefront that is changed: an employee may hold the permission in one country and not in another (g:254)
     * @throws RuntimeException when the switch is open and the named employee is missing, suspended, or holds no lifecycle permission
     */
    public function forTheConsole(?string $named, string $typedBy, ?string $country = null): string
    {
        if (!$this->theConsoleAsksForAnEmployee()) {
            return $typedBy;
        }

        $named = trim((string) $named);

        if ($named === '') {
            throw new RuntimeException(
                'Say which employee is making this change: --as=<admin id or e-mail>. A storefront\'s state is a decision somebody is '
                . 'answerable for, and --by is only a name typed in.',
            );
        }

        $admin = Admin::query()
            ->when(ctype_digit($named), fn ($query) => $query->whereKey((int) $named), fn ($query) => $query->where('email', $named))
            ->first();

        if ($admin === null) {
            throw new RuntimeException("No employee [{$named}]: --as takes the id or the e-mail of an admin of this panel.");
        }

        if ((int) $admin->status !== 1) {
            throw new RuntimeException("Employee [{$named}] is not active, so they may not change a storefront's state.");
        }

        // Signed in on the admin guard so the permission asked below is the PANEL'S own rule -- `StorefrontPermissionService` asks about
        // `auth('admin')`, the master admin holds every permission, and a switched-off role holds none. Nothing of this reaches a request:
        // a console process has no session to leave it in.
        Auth::guard('admin')->setUser($admin);

        if (!StorefrontPermissionService::canFor(permission: StorefrontPermissionService::LIFECYCLE, country: $country)) {
            throw new RuntimeException(
                "Employee [{$named}] does not hold the " . StorefrontPermissionService::LIFECYCLE . ' permission, which is what the '
                . 'admin panel asks for before the same step.',
            );
        }

        return self::nameOf($admin);
    }
}

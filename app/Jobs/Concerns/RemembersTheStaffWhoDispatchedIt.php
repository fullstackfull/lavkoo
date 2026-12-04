<?php

namespace App\Jobs\Concerns;

use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Makes a queued job remember WHICH EMPLOYEE dispatched it, and re-read that employee's scope when it runs (G1-13).
 *
 * A job dispatched from the panel is constructed in that employee's request and run later in a worker, where nothing is signed in. So a
 * job carried no actor beyond, at best, a display name for a message — and, worse, it carried no scope: an employee whose countries were
 * taken away, whose role was switched off, or who was deleted while their job waited in the queue had that job run anyway, with the reach
 * the platform gave it rather than the reach they still had. A queue is a delay, and a permission revoked during the delay has to be
 * honoured when the work happens; checking at dispatch alone is checking at the moment that cannot be the last word.
 *
 * What it records at construction, which happens inside the dispatching request:
 *
 *  - `staffActorId` — the employee's own id, which is what a scope is read by. A NAME cannot be re-checked.
 *  - `staffActorLabel` — their name or e-mail, for a message or an audit line, kept because a deleted employee still has to be nameable.
 *  - `staffCountriesAtDispatch` — the countries they held when they pressed the button, so that a reader of the trail can see what the
 *    reach WAS as well as what it became. It is a record and never an authority: the check below re-reads the database.
 *
 * What it does when the job runs: `theStaffScopeStillAllowsThis()` re-reads the employee's scope from the database and answers whether
 * the work may still be done. It answers **true** for a job nobody dispatched (a scheduled task, a console run, a test) and for an
 * employee who is unrestricted — those are the platform's own jobs and today's behaviour — and **false** when the employee no longer
 * exists, their role is switched off, or the countries the work needs are no longer theirs. A job that is refused writes a line saying so
 * and does nothing: a refusal is not a failure to be retried, because retrying cannot restore a permission.
 *
 * It is NOT a replacement for the permission check in the controller. That check is what stops the work being queued at all; this is what
 * stops work that was queued legitimately from being done after the right to do it has gone.
 */
trait RemembersTheStaffWhoDispatchedIt
{
    public ?int $staffActorId = null;

    public ?string $staffActorLabel = null;

    /** @var list<string>|null the countries the employee held when the job was dispatched; null means they were unrestricted */
    public ?array $staffCountriesAtDispatch = null;

    /** Called from the job's constructor, in the dispatching request. Records nothing at all outside one. */
    protected function rememberTheStaffWhoDispatchedIt(): void
    {
        $admin = auth('admin')->check() ? auth('admin')->user() : null;

        if ($admin === null) {
            return;
        }

        $this->staffActorId = (int) (data_get($admin, 'id') ?? 0) ?: null;
        $this->staffActorLabel = (string) (data_get($admin, 'name') ?? data_get($admin, 'email') ?? '') ?: null;
        $this->staffCountriesAtDispatch = $admin instanceof Admin
            ? app(StaffCountryScope::class)->countriesOfAdmin($admin)
            : null;
    }

    /**
     * Whether the employee who dispatched this job may still have it done, re-read from the database rather than from the payload.
     *
     * @param list<string>|null $countriesTheWorkNeeds the markets the work touches; null for work that belongs to no single market (an
     *                                                 index rebuild, a platform-wide sweep), which only an unrestricted employee may have
     */
    protected function theStaffScopeStillAllowsThis(?array $countriesTheWorkNeeds = null): bool
    {
        if ($this->staffActorId === null) {
            return true;
        }

        if (!Schema::hasTable('admins')) {
            return true;
        }

        $admin = Admin::query()->with('role')->find($this->staffActorId);

        if ($admin === null) {
            return $this->refuse(reason: 'the employee who dispatched it no longer exists');
        }

        if ((int) (data_get($admin, 'role.status') ?? 1) !== 1) {
            return $this->refuse(reason: 'the role of the employee who dispatched it is switched off');
        }

        $countriesNow = app(StaffCountryScope::class)->countriesOfAdmin($admin);

        if ($countriesNow === null) {
            return true;
        }

        if ($countriesTheWorkNeeds === null) {
            return $this->refuse(reason: 'the work belongs to no single market and the employee is now restricted to ' . implode(', ', $countriesNow));
        }

        $lost = array_values(array_diff($countriesTheWorkNeeds, $countriesNow));

        return $lost === [] ? true : $this->refuse(reason: 'the employee no longer holds ' . implode(', ', $lost));
    }

    private function refuse(string $reason): bool
    {
        Log::warning('A queued job was refused when it ran, because the scope that allowed it has changed.', [
            'job' => static::class,
            'staff_actor_id' => $this->staffActorId,
            'staff_countries_at_dispatch' => $this->staffCountriesAtDispatch,
            'reason' => $reason,
        ]);

        return false;
    }
}

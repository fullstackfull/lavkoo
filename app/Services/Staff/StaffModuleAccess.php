<?php

namespace App\Services\Staff;

use App\Models\Admin;
use App\Models\AdminRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an employee may do, and in which of their countries (GCC-14, g:254).
 *
 * THE ONE READER of a role's permissions for the whole admin panel: `Helpers::module_permission_check()`, the `module:` middleware, the
 * finer permissions of the analytics, monitoring, developer and theme screens, the regulated products and the searches all ask here, so a
 * country row that carries a role cannot be skipped by a class that read `module_access` for itself
 * (`tests/Unit/Architecture/OnlyTheSharedCheckReadsWhatARoleHoldsTest`).
 *
 * The employee's own role is asked first and exactly as it always was. Then, and only while `gcc.staff.country_roles` is on and a row of
 * theirs that is still in force names a role, that role is asked as well for the row's country. **It only takes away**: a thing may be done
 * in a country when the own role AND the role of the country both allow it, so no row, and no command that writes one, can hand out a
 * permission. A country whose row names no role is the own role's. A role that is switched off or gone allows nothing in its country.
 *
 * Which countries a question is about is the caller's to say, because it depends on what is being read:
 *
 *   {@see somewhere}          a menu, and a screen that covers several countries: it opens, and shows only {@see countriesHolding}
 *   {@see inCountry}          a record: the country it belongs to, or every country in force when nobody can tell which that is
 *   {@see everywhere}         a screen of no country: every country in force has to allow it
 *
 * An employee who holds no country in force is judged by their own role alone, which is what they have today; what belongs to a market is
 * closed to them by {@see StaffCountryScope}, not here.
 *
 * A permission is the name of a module, or a closure that is given the permissions of ONE role and says whether they allow the thing, for the
 * capabilities a module implies. A list of them is met by any one, and it has to be the same one the own role and the country's role allow.
 */
final class StaffModuleAccess
{
    private const MASTER_ADMIN_ROLE_ID = 1;

    /** What the rows of an employee were read to hold in this request, kept there so a page that asks for forty menu entries reads them once. */
    private const REQUEST_ATTRIBUTE = 'staff_country_role_permissions';

    public function __construct(private readonly StaffCountryScope $scope)
    {
    }

    /**
     * Whether the employee's own role allows one of these, whatever their countries say: the answer of the platform before a row could name a
     * role. The master admin is allowed everything there is to ask, and nobody is allowed an empty list.
     *
     * @param list<string|Closure(list<string>): bool> $permissions
     */
    public function ownRoleAllows(mixed $admin, array $permissions): bool
    {
        if ($admin === null || $permissions === []) {
            return false;
        }

        if ($this->isMasterAdmin(admin: $admin)) {
            return true;
        }

        $own = $this->keysOfTheOwnRole(admin: $admin);

        return $this->bothAllow(own: $own, other: $own, permissions: $permissions);
    }

    /** @param list<string|Closure(list<string>): bool> $permissions */
    public function somewhere(mixed $admin, array $permissions): bool
    {
        $countries = $this->countriesUnderRoles(admin: $admin);

        return $this->ownRoleAllows(admin: $admin, permissions: $permissions)
            && ($countries === [] || $this->countriesHolding(admin: $admin, countries: $countries, permissions: $permissions) !== []);
    }

    /** @param list<string|Closure(list<string>): bool> $permissions */
    public function everywhere(mixed $admin, array $permissions): bool
    {
        return $this->ownRoleAllows(admin: $admin, permissions: $permissions) && $this->noCountryTakesAway(admin: $admin, permissions: $permissions);
    }

    /**
     * Whether no role of a country in force takes this away, for a figure of no country that is worked out for everybody before the view asks for
     * the permission: it is left as it is until such a role exists.
     *
     * @param list<string|Closure(list<string>): bool> $permissions
     */
    public function noCountryTakesAway(mixed $admin, array $permissions): bool
    {
        $countries = $this->countriesUnderRoles(admin: $admin);

        return $this->countriesHolding(admin: $admin, countries: $countries, permissions: $permissions) === $countries;
    }

    /** @param list<string|Closure(list<string>): bool> $permissions */
    public function inCountry(mixed $admin, ?string $country, array $permissions): bool
    {
        return $country === null
            ? $this->everywhere(admin: $admin, permissions: $permissions)
            : $this->inEveryOneOf(admin: $admin, countries: [$country], permissions: $permissions);
    }

    /**
     * Whether the employee may do this in every one of these countries. Once a row of theirs names a role, a country they hold no row in
     * force for is not one of theirs and allows nothing; before that the countries are not asked about at all, as today.
     *
     * @param list<string> $countries
     * @param list<string|Closure(list<string>): bool> $permissions
     */
    public function inEveryOneOf(mixed $admin, array $countries, array $permissions): bool
    {
        return $this->ownRoleAllows(admin: $admin, permissions: $permissions)
            && $this->countriesHolding(admin: $admin, countries: $countries, permissions: $permissions) === array_values($countries);
    }

    /**
     * Keeps the countries where the employee may do this, in the order they were given. Every country is kept while no row in force names a
     * role: there is nothing to ask beyond the own role, which the caller has asked.
     *
     * @param list<string> $countries
     * @param list<string|Closure(list<string>): bool> $permissions
     * @return list<string>
     */
    public function countriesHolding(mixed $admin, array $countries, array $permissions): array
    {
        $rows = $this->permissionsByCountry(admin: $admin);
        if ($rows === []) {
            return array_values($countries);
        }

        $own = $this->keysOfTheOwnRole(admin: $admin);

        return array_values(array_filter(
            $countries,
            fn (string $country): bool => array_key_exists($country, $rows) && $this->bothAllow(own: $own, other: $rows[$country] ?? $own, permissions: $permissions),
        ));
    }

    /**
     * The countries in force of an employee who holds at least one row that names a role; none for everybody else, whose own role answers
     * for every country alike.
     *
     * @return list<string>
     */
    public function countriesUnderRoles(mixed $admin): array
    {
        return array_keys($this->permissionsByCountry(admin: $admin));
    }

    /**
     * The modules a route asks for, one list for each `module:` middleware on it: any one of a list is enough, and every list has to be met.
     *
     * Read from what the route declares and never from the gathered middleware, which would build the controller to ask it.
     *
     * @return list<list<string>>
     */
    public static function modulesOf(Request $request): array
    {
        $route = $request->route();
        if (!$route instanceof Route) {
            return [];
        }

        $declared = array_diff(array_filter((array) $route->middleware(), 'is_string'), array_filter($route->excludedMiddleware(), 'is_string'));
        $modules = array_filter($declared, static fn (string $middleware): bool => str_starts_with($middleware, 'module:'));

        return array_values(array_map(static fn (string $middleware): array => explode(',', substr($middleware, strlen('module:'))), $modules));
    }

    /**
     * What the role of every country in force holds, by country: null where the row names no role and the own role answers. Empty when nothing
     * is to be asked beyond the own role: the setting is off, the employee is not restricted, or no row in force names a role.
     *
     * @return array<string, list<string>|null>
     */
    private function permissionsByCountry(mixed $admin): array
    {
        if (!$admin instanceof Admin || $this->isMasterAdmin(admin: $admin) || !$this->scope->rowsMayNameARole()) {
            return [];
        }

        $request = request();
        // Kept only for a request that reached a route: a console command and a queue worker live on one request for as long as they run,
        // and would go on answering with the roles of an hour ago.
        if ($request->route() === null) {
            return $this->readPermissionsByCountry(admin: $admin);
        }

        $known = $request->attributes->get(self::REQUEST_ATTRIBUTE, []);
        $id = (int) $admin->getKey();
        if (!array_key_exists($id, $known)) {
            $known[$id] = $this->readPermissionsByCountry(admin: $admin);
            $request->attributes->set(self::REQUEST_ATTRIBUTE, $known);
        }

        return $known[$id];
    }

    /** @return array<string, list<string>|null> */
    private function readPermissionsByCountry(Admin $admin): array
    {
        $roles = $this->scope->rolesByCountryOf(admin: $admin);
        $named = array_values(array_unique(array_filter($roles, static fn (?int $roleId): bool => $roleId !== null)));
        if ($named === []) {
            return [];
        }

        $byId = DB::table('admin_roles')->whereIn('id', $named)->get(['id', 'module_access', 'status'])->keyBy('id');

        return array_map(static fn (?int $roleId): ?array => $roleId === null ? null : self::keysOf(role: $byId->get($roleId)), $roles);
    }

    /**
     * @param list<string> $own
     * @param list<string> $other
     * @param list<string|Closure(list<string>): bool> $permissions
     */
    private function bothAllow(array $own, array $other, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            $allows = $permission instanceof Closure
                ? $permission($own) && $permission($other)
                : in_array($permission, $own, true) && in_array($permission, $other, true);

            if ($allows) {
                return true;
            }
        }

        return false;
    }

    private function isMasterAdmin(mixed $admin): bool
    {
        return (int) data_get($admin, 'admin_role_id') === self::MASTER_ADMIN_ROLE_ID;
    }

    /** @return list<string> what a role holds: nothing while it is switched off or missing */
    public static function keysOf(mixed $role): array
    {
        $keys = data_get($role, 'module_access');
        $keys = is_string($keys) ? json_decode($keys, true) : $keys;

        return (int) data_get($role, 'status') === 1 ? array_values(array_filter((array) $keys, 'is_string')) : [];
    }

    /** @return list<string> */
    private function keysOfTheOwnRole(mixed $admin): array
    {
        return self::keysOf(role: data_get($admin, 'role') ?? $this->roleOfAnAdminThatCarriesNone(admin: $admin));
    }

    /** An employee handed over without their role, as the value of a job or of a check that was given an id: the role is read. */
    private function roleOfAnAdminThatCarriesNone(mixed $admin): ?AdminRole
    {
        $roleId = (int) data_get($admin, 'admin_role_id');

        return $admin instanceof Admin || $roleId <= 0 || !Schema::hasTable('admin_roles') ? null : AdminRole::query()->find($roleId);
    }
}

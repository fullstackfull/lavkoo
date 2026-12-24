<?php

namespace App\Services\Staff;

use App\Exceptions\StaffCountryScopeRefusedException;
use App\Models\AdminRole;
use App\Services\Approvals\StaffCountryApproval;
use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Giving an employee countries, taking them back and reading them. It is called only by the console commands an operator runs on the server: nothing a request
 * can reach creates or widens a scope. An employee with no country is unrestricted, so the one change that can widen an employee, taking back their last
 * country, has to be asked for by name.
 *
 * A country may be given with a role of its own (g:254), which only takes away from what the employee's own role allows there. A role that holds more than
 * their own is refused here, although it would hand nothing out: whoever types it believes it does.
 */
final class StaffCountryAssignments
{
    private const MASTER_ADMIN_ROLE_ID = 1;

    public function __construct(private readonly StaffCountryScope $scope, private readonly AuditLogger $audit, private readonly StaffCountryApproval $approval)
    {
    }

    public function tableExists(): bool
    {
        return Schema::hasTable(StaffCountryScope::TABLE);
    }

    /**
     * The codes of a list the operator typed, in any case, as the countries they name.
     *
     * @return list<string>
     *
     * @throws StaffCountryScopeRefusedException
     */
    public function parseCountries(string $given): array
    {
        $codes = array_values(array_unique(array_filter(array_map(static fn (string $code): string => strtoupper(trim($code)), explode(',', $given)), static fn (string $code): bool => $code !== '')));

        if ($codes === []) {
            throw new StaffCountryScopeRefusedException('Name at least one country, as a comma separated list of codes.');
        }

        $configured = $this->scope->configuredCountries();
        foreach ($codes as $code) {
            if (!in_array($code, $configured, true)) {
                throw new StaffCountryScopeRefusedException("{$code} is not a configured country. The configured countries are " . implode(', ', $configured) . '.');
            }
        }

        sort($codes);

        return $codes;
    }

    /**
     * @return object{id: int, name: string|null, admin_role_id: int|null}|null
     */
    public function adminOf(int $adminId): ?object
    {
        return DB::table('admins')->where('id', $adminId)->first(['id', 'name', 'admin_role_id']);
    }

    /**
     * Adds the countries the employee does not hold yet, each with the role named for it when one is.
     *
     * @param list<string> $countries codes the operator typed, already parsed
     * @return array{admin: object, added: list<string>, held: list<string>}
     *
     * @throws StaffCountryScopeRefusedException
     */
    public function assign(
        int $adminId,
        array $countries,
        ?int $grantedBy = null,
        ?CarbonInterface $expiresAt = null,
        ?string $reason = null,
        ?int $roleId = null,
    ): array {
        $admin = $this->employeeWhoMayBeRestricted(adminId: $adminId);
        $whoAndWhy = $this->whoAndWhy(as: 'granted_by', askedBy: $grantedBy, reason: $reason);

        if ($expiresAt !== null && !$expiresAt->isFuture()) {
            throw new StaffCountryScopeRefusedException('An expiry in the past would grant nothing. Name a time in the future, or leave it out for a scope that lasts until it is revoked.');
        }

        $held = $this->scope->storedCountriesOf(adminId: $adminId);
        $rolesBefore = $this->rolesNamedFor(adminId: $adminId);
        if ($roleId !== null) {
            $this->refuseARoleThatMayNotBeNamed(admin: $admin, roleId: $roleId);
            $this->refuseToChangeARoleByGranting(
                adminId: $adminId,
                countries: array_values(array_intersect($countries, $held)),
                named: $rolesBefore,
                roleId: $roleId,
            );
        }

        $added = array_values(array_diff($countries, $held));

        if ($added !== []) {
            $this->approval->required(
                operation: StaffCountryApproval::GIVING,
                employee: $admin,
                countries: $added,
                askedBy: $grantedBy,
                reason: $reason,
                until: $expiresAt,
                role: $roleId === null ? null : $this->roleInWords(roleId: $roleId),
            );
        }

        $now = now();
        $trail = $this->grantTrail(grantedBy: $grantedBy, expiresAt: $expiresAt) + ($roleId === null ? [] : [StaffCountryScope::ROLE => $roleId]);
        DB::table(StaffCountryScope::TABLE)->insertOrIgnore(array_map(static fn (string $country): array => $trail + ['admin_id' => $adminId, 'country' => $country, 'created_at' => $now, 'updated_at' => $now], $added));

        $outcome = ['admin' => $admin, 'added' => $added, 'held' => $this->scope->storedCountriesOf(adminId: $adminId)];

        // A permission change whose line cannot be written is not a permission change this platform makes (G1-08): recordOrFail, not
        // record. The rows and the trail are the whole record of who may see which country's customers.
        if ($added !== []) {
            $this->audit->recordOrFail(
                action: 'staff_country_scope.granted',
                subject: ['type' => 'admin', 'id' => $adminId],
                before: ['countries' => $held] + $this->asAuditedRoles(roles: $rolesBefore),
                after: ['countries' => $outcome['held']] + $this->asAuditedRoles(roles: $this->rolesNamedFor(adminId: $adminId)),
                context: array_filter(['granted' => $added, 'expires_at' => $expiresAt?->toIso8601String(), 'by' => 'console']) + $whoAndWhy,
            );
        }

        return $outcome;
    }

    /**
     * Who asked for a change and why, as its line carries them.
     *
     * @return array<string, int|string>
     *
     * @throws StaffCountryScopeRefusedException when the admin named does not exist
     */
    private function whoAndWhy(string $as, ?int $askedBy, ?string $reason): array
    {
        $asker = $askedBy === null ? null : $this->adminOf(adminId: $askedBy) ?? throw new StaffCountryScopeRefusedException("There is no admin {$askedBy} to record as the one who asked.");

        return array_filter([$as => $askedBy, $as . '_name' => $asker?->name, 'reason' => $reason]);
    }

    /**
     * Sets, changes or empties (null) the role of countries the employee already holds. An emptied one follows the employee's own role again, which is as wide
     * as a country can be, and its line says so.
     *
     * @param list<string> $countries codes the operator typed, already parsed
     * @return array{admin: object, changed: list<string>}
     *
     * @throws StaffCountryScopeRefusedException
     */
    public function changeRole(int $adminId, array $countries, ?int $roleId, ?int $grantedBy = null, ?string $reason = null): array
    {
        $admin = $this->employeeWhoMayBeRestricted(adminId: $adminId);
        $whoAndWhy = $this->whoAndWhy(as: 'granted_by', askedBy: $grantedBy, reason: $reason);
        $roleId === null ? $this->refuseWhereNoRoleCanBeKept() : $this->refuseARoleThatMayNotBeNamed(admin: $admin, roleId: $roleId);
        $this->refuseACountryThatIsNotHeld(adminId: $adminId, countries: $countries);

        // Naming a role where none was named only takes away. Exchanging one for another, or emptying it, may give back.
        $freed = $this->countriesUnderAnotherRole(countries: $countries, named: $this->rolesNamedFor(adminId: $adminId), roleId: $roleId);
        if ($freed !== []) {
            $this->approval->required(
                operation: StaffCountryApproval::CHANGING_THE_ROLE,
                employee: $admin,
                countries: $freed,
                askedBy: $grantedBy,
                reason: $reason,
                role: $this->roleInWords(roleId: $roleId),
            );
        }

        return DB::transaction(function () use ($admin, $adminId, $countries, $roleId, $whoAndWhy, $freed): array {
            DB::table(StaffCountryScope::TABLE)->where('admin_id', $adminId)->lockForUpdate()->pluck('id');
            $this->refuseACountryThatIsNotHeld(adminId: $adminId, countries: $countries);
            $before = $this->rolesNamedFor(adminId: $adminId);
            if ($this->countriesUnderAnotherRole(countries: $countries, named: $before, roleId: $roleId) !== $freed) {
                throw new StaffCountryScopeRefusedException("The roles of admin {$adminId} were changed by somebody else meanwhile. Read them with gcc:staff-country:list and ask again.");
            }

            $changed = array_values(array_filter($countries, static fn (string $country): bool => ($before[$country] ?? null) !== $roleId));

            if ($changed !== []) {
                DB::table(StaffCountryScope::TABLE)
                    ->where('admin_id', $adminId)
                    ->whereIn('country', $changed)
                    ->update([StaffCountryScope::ROLE => $roleId, 'updated_at' => now()]);
                $this->audit->recordOrFail(
                    action: 'staff_country_scope.role_changed',
                    subject: ['type' => 'admin', 'id' => $adminId],
                    before: ['roles' => $before],
                    after: ['roles' => $this->rolesNamedFor(adminId: $adminId)],
                    context: array_filter([
                        'changed' => $changed, 'by' => 'console',
                        'widens' => $roleId === null ? 'the own role of the employee decides in these countries again' : null,
                    ]) + $whoAndWhy,
                );
            }

            return ['admin' => $admin, 'changed' => $changed];
        });
    }

    /**
     * @param list<string> $countries
     *
     * @throws StaffCountryScopeRefusedException
     */
    private function refuseACountryThatIsNotHeld(int $adminId, array $countries): void
    {
        $absent = array_values(array_diff($countries, $this->scope->storedCountriesOf(adminId: $adminId)));

        if ($absent !== []) {
            throw new StaffCountryScopeRefusedException(
                "Admin {$adminId} does not hold " . implode(', ', $absent) . '. Give the country first, with gcc:staff-country:assign and --role.'
            );
        }
    }

    /**
     * The countries of these that name a role today, and another one than the role asked for.
     *
     * @param list<string> $countries
     * @param array<string, int> $named
     * @return list<string>
     */
    private function countriesUnderAnotherRole(array $countries, array $named, ?int $roleId): array
    {
        return array_values(array_filter($countries, static fn (string $country): bool => isset($named[$country]) && $named[$country] !== $roleId));
    }

    private function roleInWords(?int $roleId): string
    {
        return $roleId === null ? 'their own role' : $this->rolesInWords(named: [$roleId])[0];
    }

    /** @throws StaffCountryScopeRefusedException for an id that is nobody's, and for the master admin */
    private function employeeWhoMayBeRestricted(int $adminId): object
    {
        $admin = $this->adminOf(adminId: $adminId) ?? throw new StaffCountryScopeRefusedException("There is no admin {$adminId}.");
        if ((int) $admin->admin_role_id === self::MASTER_ADMIN_ROLE_ID) {
            throw new StaffCountryScopeRefusedException("Admin {$adminId} is the master admin. The master admin is never restricted, so a country on it would do nothing.");
        }

        return $admin;
    }

    /** @throws StaffCountryScopeRefusedException */
    private function refuseWhereNoRoleCanBeKept(): void
    {
        if (!$this->scope->rowsCanNameARole()) {
            throw new StaffCountryScopeRefusedException(
                'The column ' . StaffCountryScope::TABLE . '.' . StaffCountryScope::ROLE . ' does not exist yet, so a country can name no role. Run the migrations first.'
            );
        }
    }

    /**
     * A role a country may not name: the master role, one that is gone or switched off, and one that holds what the employee's own role does not.
     *
     * @throws StaffCountryScopeRefusedException
     */
    private function refuseARoleThatMayNotBeNamed(object $admin, int $roleId): void
    {
        $this->refuseWhereNoRoleCanBeKept();
        if ($roleId === self::MASTER_ADMIN_ROLE_ID) {
            throw new StaffCountryScopeRefusedException('The master role belongs to the master admin and to no country.');
        }

        $roles = AdminRole::query()->findMany([$roleId, (int) $admin->admin_role_id])->keyBy('id');
        $role = $roles->get($roleId) ?? throw new StaffCountryScopeRefusedException("There is no role {$roleId}.");
        if ((int) $role->status !== 1) {
            throw new StaffCountryScopeRefusedException("Role {$roleId} ({$role->name}) is switched off, so it would allow nothing in a country.");
        }

        $wider = array_diff(StaffModuleAccess::keysOf(role: $role), StaffModuleAccess::keysOf(role: $roles->get((int) $admin->admin_role_id)));
        if ($wider !== []) {
            throw new StaffCountryScopeRefusedException(
                "Role {$roleId} ({$role->name}) holds " . implode(', ', $wider) . ", which admin {$admin->id}'s own role does not. "
                . "The role of a country only takes away from the employee's own."
            );
        }
    }

    /**
     * A grant adds countries and changes none, so a role asked for on a country the employee holds without it is refused before anything is written.
     *
     * @param list<string> $countries the countries asked for that the employee holds already
     * @param array<string, int> $named
     *
     * @throws StaffCountryScopeRefusedException
     */
    private function refuseToChangeARoleByGranting(int $adminId, array $countries, array $named, int $roleId): void
    {
        $others = array_values(array_filter($countries, static fn (string $country): bool => ($named[$country] ?? null) !== $roleId));
        if ($others !== []) {
            throw new StaffCountryScopeRefusedException(
                "Admin {$adminId} holds " . implode(', ', $others) . " already, and not under role {$roleId}. "
                . 'Change the role of a country they hold with gcc:staff-country:role.'
            );
        }
    }

    /** @return array<string, int> the role each stored country names, by country; a country that names none is not here */
    private function rolesNamedFor(int $adminId): array
    {
        if (!$this->scope->rowsCanNameARole()) {
            return [];
        }

        return DB::table(StaffCountryScope::TABLE)
            ->where('admin_id', $adminId)
            ->whereNotNull(StaffCountryScope::ROLE)
            ->orderBy('country')
            ->pluck(StaffCountryScope::ROLE, 'country')
            ->map(static fn ($roleId): int => (int) $roleId)
            ->all();
    }

    /**
     * What a line about countries adds for their roles: nothing while none of them names one, so the line is the one it has always been.
     *
     * @param array<string, int> $roles
     * @return array{roles?: array<string, int>}
     */
    private function asAuditedRoles(array $roles): array
    {
        return $roles === [] ? [] : ['roles' => $roles];
    }

    /**
     * The two facts a grant records about itself, while the columns are there to hold them (G1-14).
     *
     * Before the migration this is empty and a grant is the row it has always been. `granted_by` left empty means "granted on the server
     * console before this was recorded", which is what every existing row is.
     *
     * @return array<string, mixed>
     */
    private function grantTrail(?int $grantedBy, ?CarbonInterface $expiresAt): array
    {
        if (!$this->scope->rowsRecordTheirGrant()) {
            return [];
        }

        return ['granted_by' => $grantedBy, 'expires_at' => $expiresAt];
    }

    /**
     * Takes back the countries named, and refuses to leave the employee with none: that would make them unrestricted.
     *
     * @param list<string> $countries codes the operator typed, already parsed
     * @return array{admin: object|null, removed: list<string>, absent: list<string>, held: list<string>}
     *
     * @throws StaffCountryScopeRefusedException
     */
    public function revoke(int $adminId, array $countries, ?int $revokedBy = null, ?string $reason = null): array
    {
        $whoAndWhy = $this->whoAndWhy(as: 'revoked_by', askedBy: $revokedBy, reason: $reason);

        return DB::transaction(function () use ($adminId, $countries, $whoAndWhy): array {
            $held = DB::table(StaffCountryScope::TABLE)->where('admin_id', $adminId)->lockForUpdate()->pluck('country')->map(static fn ($country): string => (string) $country)->all();
            $removed = array_values(array_intersect($countries, $held));

            if ($removed !== [] && array_diff($held, $removed) === []) {
                throw new StaffCountryScopeRefusedException('Taking back ' . implode(', ', $removed) . " would leave admin {$adminId} with no country, which makes the employee unrestricted. Use --all if that is what you mean.");
            }

            $roles = $this->rolesNamedFor(adminId: $adminId);
            DB::table(StaffCountryScope::TABLE)->where('admin_id', $adminId)->whereIn('country', $removed)->delete();

            $left = array_values(array_diff($held, $removed));

            if ($removed !== []) {
                $this->audit->recordOrFail(
                    action: 'staff_country_scope.revoked',
                    subject: ['type' => 'admin', 'id' => $adminId],
                    before: ['countries' => $held] + $this->asAuditedRoles(roles: $roles),
                    after: ['countries' => $left] + $this->asAuditedRoles(roles: $this->rolesNamedFor(adminId: $adminId)),
                    context: ['revoked' => $removed, 'by' => 'console'] + $whoAndWhy,
                );
            }

            return ['admin' => $this->adminOf(adminId: $adminId), 'removed' => $removed, 'absent' => array_values(array_diff($countries, $held)), 'held' => $left];
        });
    }

    /**
     * Takes back every country of an employee, or the rows an admin that was deleted left behind. The employee is unrestricted afterwards,
     * which is why this one is asked for by name -- and why its line names what it widened.
     *
     * @throws StaffCountryScopeRefusedException
     */
    public function revokeAll(int $adminId, ?int $revokedBy = null, ?string $reason = null): int
    {
        $whoAndWhy = $this->whoAndWhy(as: 'revoked_by', askedBy: $revokedBy, reason: $reason);
        $held = $this->scope->storedCountriesOf(adminId: $adminId);
        $employee = $this->adminOf(adminId: $adminId);

        if ($held !== [] && $employee !== null) {
            $this->approval->required(operation: StaffCountryApproval::LIFTING, employee: $employee, countries: $held, askedBy: $revokedBy, reason: $reason);
        }

        $roles = $this->rolesNamedFor(adminId: $adminId);
        $removed = DB::table(StaffCountryScope::TABLE)->where('admin_id', $adminId)->delete();

        if ($removed > 0) {
            $this->audit->recordOrFail(
                action: 'staff_country_scope.revoked_all',
                subject: ['type' => 'admin', 'id' => $adminId],
                before: ['countries' => $held] + $this->asAuditedRoles(roles: $roles),
                after: ['countries' => [], 'restricted' => false],
                context: ['rows' => $removed, 'by' => 'console', 'widens' => 'the employee holds no country afterwards, which makes them unrestricted'] + $whoAndWhy,
            );
        }

        return $removed;
    }

    /**
     * Every employee that has at least one stored value, or the one named, with what is stored for them and the role each country names, in words.
     *
     * @return list<array{admin_id: int, name: string|null, role_id: int|null, stored: list<string>, roles: array<string, string>}>
     */
    public function scopes(?int $adminId = null): array
    {
        $rows = DB::table(StaffCountryScope::TABLE)
            ->leftJoin('admins', 'admins.id', '=', StaffCountryScope::TABLE . '.admin_id')
            ->when($adminId !== null, static fn ($query) => $query->where(StaffCountryScope::TABLE . '.admin_id', $adminId))
            ->orderBy(StaffCountryScope::TABLE . '.admin_id')
            ->orderBy(StaffCountryScope::TABLE . '.country')
            ->get([StaffCountryScope::TABLE . '.admin_id', StaffCountryScope::TABLE . '.country', 'admins.name', 'admins.admin_role_id']);

        $byAdmin = [];
        foreach ($rows as $row) {
            $byAdmin[$row->admin_id] ??= [
                'admin_id' => (int) $row->admin_id, 'name' => $row->name, 'role_id' => $row->admin_role_id === null ? null : (int) $row->admin_role_id, 'stored' => [],
                'roles' => $this->rolesInWords(named: $this->rolesNamedFor(adminId: (int) $row->admin_id)),
            ];
            $byAdmin[$row->admin_id]['stored'][] = (string) $row->country;
        }

        return array_values($byAdmin);
    }

    /**
     * The role of each country as the operator reads it: its id and name, and that it allows nothing when it is switched off or gone.
     *
     * @param array<string, int> $named
     * @return array<string, string>
     */
    public function rolesInWords(array $named): array
    {
        $roles = $named === [] ? collect() : AdminRole::query()->findMany(array_unique(array_values($named)))->keyBy('id');

        return array_map(static function (int $roleId) use ($roles): string {
            $role = $roles->get($roleId);

            return match (true) {
                $role === null => "role {$roleId}, which is gone and allows nothing",
                (int) $role->status !== 1 => "role {$roleId} ({$role->name}), which is switched off and allows nothing",
                default => "role {$roleId} ({$role->name})",
            };
        }, $named);
    }
}

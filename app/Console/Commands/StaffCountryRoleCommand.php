<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ChecksStaffCountryCommandInput;
use App\Exceptions\StaffCountryScopeRefusedException;
use App\Services\Staff\StaffCountryAssignments;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Console\Command;

class StaffCountryRoleCommand extends Command
{
    use ChecksStaffCountryCommandInput;

    protected $signature = 'gcc:staff-country:role
        {admin_id : The id of the employee}
        {countries : Comma-separated codes of countries the employee already holds, such as SA,KW}
        {--role= : The id of the role the employee works with in these countries. It only takes away from their own role}
        {--none : Empty the role, so that the own role of the employee decides in these countries again}
        {--granted-by= : Required. The id of the admin who decided this, recorded on the audit trail}
        {--reason= : Required. Why the role is changed, recorded on the audit trail}';

    protected $description = 'Set, change or empty the role an employee works with in countries they hold. Only an operator on the server can do this; no request can';

    public function handle(StaffCountryAssignments $assignments, StaffCountryScope $scope): int
    {
        if ($this->tableMissing(assignments: $assignments)) {
            return self::FAILURE;
        }

        $adminId = $this->adminIdArgument();
        if ($adminId === null) {
            return self::FAILURE;
        }

        try {
            $roleId = $this->idOption(option: 'role', of: 'a role');
            if ($this->option('none') === ($roleId !== null)) {
                throw new StaffCountryScopeRefusedException(
                    $roleId === null ? 'Name the role with --role, or use --none to empty it.' : 'Use either --role or --none, not both.'
                );
            }

            $result = $assignments->changeRole(
                adminId: $adminId,
                countries: $assignments->parseCountries(given: (string) $this->argument('countries')),
                roleId: $roleId,
                grantedBy: $this->whoAsked(option: 'granted-by'),
                reason: $this->reason(),
            );
        } catch (StaffCountryScopeRefusedException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $employee = "admin {$adminId} ({$result['admin']->name})";
        $role = $roleId === null ? 'their own role' : "role {$roleId}";
        $this->info($result['changed'] === []
            ? "Nothing to change: {$employee} already works so."
            : ucfirst($employee) . " works with {$role} in " . implode(', ', $result['changed']) . '.');
        $this->sayTheRolesOf(assignments: $assignments, adminId: $adminId);
        $this->sayWhetherScopesAreEnforced(scope: $scope);

        return self::SUCCESS;
    }
}

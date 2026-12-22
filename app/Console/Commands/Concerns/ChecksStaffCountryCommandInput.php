<?php

namespace App\Console\Commands\Concerns;

use App\Exceptions\StaffCountryScopeRefusedException;
use App\Services\Staff\StaffCountryAssignments;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\Schema;

/** What the commands that manage the countries of employees check before they change or show anything: that the table exists, which admin they were asked about, and whether anything they save is enforced yet. */
trait ChecksStaffCountryCommandInput
{
    /** Tells the operator, and answers true, when the migration of the staff countries has not run. */
    private function tableMissing(StaffCountryAssignments $assignments): bool
    {
        if ($assignments->tableExists()) {
            return false;
        }

        $this->error('The table ' . StaffCountryScope::TABLE . ' does not exist yet. Run the migrations first.');

        return true;
    }

    /** The admin id argument, or null, after telling the operator, when it is not a positive whole number. */
    private function adminIdArgument(): ?int
    {
        $given = (string) $this->argument('admin_id');

        if (preg_match('/^[1-9][0-9]*$/', $given) !== 1) {
            $this->error('The admin id must be a positive whole number.');

            return null;
        }

        return (int) $given;
    }

    /**
     * The admin who asked for the change. Nobody is signed in on the server, so this is the one name the trail can carry.
     *
     * @throws StaffCountryScopeRefusedException when it is left out or is not the id of an admin
     */
    private function whoAsked(string $option): int
    {
        $given = trim((string) $this->option($option));

        if (!ctype_digit($given) || (int) $given < 1) {
            throw new StaffCountryScopeRefusedException("Say who asked for this: --{$option} must be the id of an admin.");
        }

        return (int) $given;
    }

    /**
     * The id an option names, or null when it was left out.
     *
     * @throws StaffCountryScopeRefusedException when it is not a number
     */
    private function idOption(string $option, string $of): ?int
    {
        $given = trim((string) $this->option($option));

        if ($given === '') {
            return null;
        }

        if (!ctype_digit($given) || (int) $given < 1) {
            throw new StaffCountryScopeRefusedException("--{$option} must be the id of {$of}.");
        }

        return (int) $given;
    }

    /** @throws StaffCountryScopeRefusedException when it is left out */
    private function reason(): string
    {
        $given = trim((string) $this->option('reason'));

        if ($given === '') {
            throw new StaffCountryScopeRefusedException('Say why: --reason is kept on the audit trail beside the change.');
        }

        return $given;
    }

    /** Says which role decides in each country that names one. A country it does not name follows the employee's own role. */
    private function sayTheRolesOf(StaffCountryAssignments $assignments, int $adminId): void
    {
        foreach ($assignments->scopes(adminId: $adminId)[0]['roles'] ?? [] as $country => $role) {
            $this->line("In {$country} admin {$adminId} works with {$role}.");
        }
    }

    /** Says what keeps what the operator saved from being enforced, when something does. */
    private function sayWhetherScopesAreEnforced(StaffCountryScope $scope): void
    {
        if (!$scope->isOn()) {
            $this->warn('GCC_STAFF_COUNTRY_SCOPES is off: the countries are saved and nothing is enforced yet.');

            return;
        }

        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            $this->warn('products.' . StorefrontCatalog::COLUMN . ' does not exist yet: nothing is enforced until the products migration has run.');

            return;
        }

        $this->info('Scopes are enforced.');

        if ($scope->aRowNamesARole() && !$scope->rowsMayNameARole()) {
            $this->warn('GCC_STAFF_COUNTRY_ROLES is off: the role of a country is saved and nobody asks it yet, so the own role decides in every country.');
        }
    }
}

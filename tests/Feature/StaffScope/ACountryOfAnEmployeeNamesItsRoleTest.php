<?php

namespace Tests\Feature\StaffScope;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\Staff\StaffCountryAssignments;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/**
 * An operator names the role of a country, changes it and empties it, and every one of those is on record (GCC-14, g:254).
 *
 * The countries of an employee are given on the server alone and so are their roles. What this class holds is the writing: which role may be named and which is
 * refused, that a refusal leaves nothing behind, that each change has a line of its own in the audit trail, that the list says which role decides where, and that
 * the column behind it is added and taken back without losing what a row says. What the roles then do to a request is
 * {@see AnEmployeeWorksWithTheRoleOfEachCountryTest}.
 *
 * Employee 2 has role 3 here, the catalog and the marketplace; role 2 holds the catalog alone and role 4 the orders.
 */
class ACountryOfAnEmployeeNamesItsRoleTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCatalog;

    private const EMPLOYEE = 2;

    private const OWN = 3;

    private const CATALOG = 2;

    private const MARKETPLACE = 60;

    private const MIGRATION = '2027_02_21_140700_let_a_staff_country_scope_name_a_role.php';

    private const WHO_AND_WHY = ['--granted-by' => 1, '--reason' => 'They work for both markets'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();
        $this->switchCountryRolesOn();
        $this->insertStaffRole(id: self::MARKETPLACE, modules: ['marketplace']);
        DB::table('admins')->where('id', self::EMPLOYEE)->update(['admin_role_id' => self::OWN]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists(StaffCountryScope::TABLE);
        StaffCountryScope::forgetTheSchema();

        parent::tearDown();
    }

    // ---- a role given with the country --------------------------------------------------------------------------------------------------

    public function test_a_country_is_given_with_its_role_and_the_line_says_which(): void
    {
        $grant = ['admin_id' => self::EMPLOYEE, 'countries' => 'KW,SA', '--role' => self::CATALOG, '--expires' => '2999-01-31'] + self::WHO_AND_WHY;
        $this->artisan('gcc:staff-country:assign', $grant)
            ->expectsOutputToContain('Added KW, SA.')
            ->expectsOutputToContain('In KW admin 2 works with role 2 (Catalog).')
            ->expectsOutputToContain('In SA admin 2 works with role 2 (Catalog).')
            ->assertExitCode(0);

        $this->assertSame(['KW' => self::CATALOG, 'SA' => self::CATALOG], $this->rolesStored());

        $line = $this->lastLine(action: 'staff_country_scope.granted');
        $this->assertSame(['countries' => []], $line->before);
        // Not in one array: MySQL keeps the keys of a json column in an order of its own.
        $this->assertSame([['KW', 'SA'], ['KW' => self::CATALOG, 'SA' => self::CATALOG]], [$line->after['countries'], $line->after['roles']]);
        $this->assertSame(1, $line->context['granted_by']);
        $this->assertStringStartsWith('2999-01-31', $line->context['expires_at'], 'and the rest of the trail is what it was');
    }

    public function test_a_country_given_without_a_role_is_written_and_recorded_as_it_always_was(): void
    {
        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW'] + self::WHO_AND_WHY)
            ->doesntExpectOutputToContain('works with role')->assertExitCode(0);

        $this->assertSame(['KW' => null], $this->rolesStored());
        $line = $this->lastLine(action: 'staff_country_scope.granted');
        $this->assertSame([['countries' => []], ['countries' => ['KW']]], [$line->before, $line->after], 'no word about a role where none is named');
    }

    public function test_a_grant_never_changes_the_role_of_a_country_that_is_held_already(): void
    {
        $this->assign(countries: 'KW', role: self::CATALOG);

        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW,SA', '--role' => self::MARKETPLACE] + self::WHO_AND_WHY)
            ->expectsOutputToContain('gcc:staff-country:role')
            ->assertExitCode(1);
        $this->assertSame(['KW' => self::CATALOG], $this->rolesStored(), 'refused whole: Saudi Arabia is not added either');

        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW,SA', '--role' => self::CATALOG] + self::WHO_AND_WHY)
            ->expectsOutputToContain('Added SA.')->assertExitCode(0);
        $this->assertSame(['KW' => self::CATALOG, 'SA' => self::CATALOG], $this->rolesStored(), 'the role it has already is no change');
    }

    // ---- a role set, changed and emptied on a country that is held ------------------------------------------------------------------------

    public function test_the_role_of_a_country_is_set_changed_and_emptied_and_each_has_a_line_of_its_own(): void
    {
        $this->assign(countries: 'KW,SA');

        $this->changeRole(countries: 'KW', role: self::CATALOG)->expectsOutputToContain('Admin 2 (Catalog one) works with role 2 in KW.')->assertExitCode(0);
        $this->assertSame(['KW' => self::CATALOG, 'SA' => null], $this->rolesStored());

        $this->changeRole(countries: 'KW,SA', role: self::MARKETPLACE)->expectsOutputToContain('works with role 60 in KW, SA.')->assertExitCode(0);
        $this->assertSame(['KW' => self::MARKETPLACE, 'SA' => self::MARKETPLACE], $this->rolesStored());

        $this->changeRole(countries: 'SA', role: null)->expectsOutputToContain('works with their own role in SA.')->assertExitCode(0);
        $this->assertSame(['KW' => self::MARKETPLACE, 'SA' => null], $this->rolesStored());

        $lines = AuditLog::query()->where('action', 'staff_country_scope.role_changed')->orderBy('id')->get();
        $this->assertSame([[], ['KW' => 2], ['KW' => 60, 'SA' => 60]], $lines->map(static fn (AuditLog $line): array => $line->before['roles'])->all());
        $this->assertSame([['KW' => 2], ['KW' => 60, 'SA' => 60], ['KW' => 60]], $lines->map(static fn (AuditLog $line): array => $line->after['roles'])->all());
        $this->assertSame([['KW'], ['KW', 'SA'], ['SA']], $lines->map(static fn (AuditLog $line): array => $line->context['changed'])->all());
        $this->assertSame(
            [false, false, true],
            $lines->map(static fn (AuditLog $line): bool => isset($line->context['widens']))->all(),
            'emptying a role is the one change that widens, and its line says so',
        );
        $this->assertSame([1, 1, 1], $lines->map(static fn (AuditLog $line): int => $line->context['granted_by'])->all());
        $this->assertSame([(string) self::EMPLOYEE], $lines->pluck('subject_id')->map(static fn ($id): string => (string) $id)->unique()->values()->all());
    }

    public function test_a_change_that_changes_nothing_writes_no_line(): void
    {
        $this->assign(countries: 'KW', role: self::CATALOG);

        $this->changeRole(countries: 'KW', role: self::CATALOG)->expectsOutputToContain('Nothing to change')->assertExitCode(0);

        $this->assertSame(0, AuditLog::query()->where('action', 'staff_country_scope.role_changed')->count());
    }

    public function test_a_role_whose_line_cannot_be_written_is_not_changed(): void
    {
        $this->assign(countries: 'KW', role: self::CATALOG);
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            app(StaffCountryAssignments::class)->changeRole(adminId: self::EMPLOYEE, countries: ['KW'], roleId: null);
            $this->fail('the role went with no line to show for it');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('audit_logs', $refused->getMessage());
        }

        $this->assertSame(['KW' => self::CATALOG], $this->rolesStored(), 'and the own role did not come back into force');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function changesThatAreRefused(): array
    {
        return [
            'neither a role nor --none' => [['admin_id' => 2, 'countries' => 'KW'], '--none'],
            'both of them' => [['admin_id' => 2, 'countries' => 'KW', '--role' => 2, '--none' => true], 'not both'],
            'a role that is no number' => [['admin_id' => 2, 'countries' => 'KW', '--role' => 'catalog'], '--role must be the id of a role'],
            'a country the employee does not hold' => [['admin_id' => 2, 'countries' => 'KW,AE', '--role' => 2], 'does not hold AE'],
            'a country that is not configured' => [['admin_id' => 2, 'countries' => 'ZZ', '--role' => 2], 'ZZ is not a configured country'],
            'an employee who does not exist' => [['admin_id' => 999, 'countries' => 'KW', '--role' => 2], 'There is no admin 999'],
            'the master admin' => [['admin_id' => 1, 'countries' => 'KW', '--role' => 2], 'is the master admin'],
            'a decider who does not exist' => [['admin_id' => 2, 'countries' => 'KW', '--role' => 2, '--granted-by' => 999], 'There is no admin 999'],
            'a role wider than their own' => [['admin_id' => 2, 'countries' => 'KW', '--role' => 4], 'holds orders'],
            'the master role' => [['admin_id' => 2, 'countries' => 'KW', '--role' => 1], 'master role'],
        ];
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('changesThatAreRefused')]
    public function test_a_change_that_is_refused_says_why_and_leaves_nothing_behind(array $arguments, string $why): void
    {
        $this->assign(countries: 'KW', role: self::MARKETPLACE);
        $lines = AuditLog::query()->count();

        $this->artisan('gcc:staff-country:role', $arguments + self::WHO_AND_WHY)->expectsOutputToContain($why)->assertExitCode(1);

        $this->assertSame(['KW' => self::MARKETPLACE], $this->rolesStored());
        $this->assertSame($lines, AuditLog::query()->count(), 'a refusal is no change, so it has no line');
    }

    public function test_the_line_of_a_country_taken_back_keeps_the_role_that_went_with_it(): void
    {
        $this->assign(countries: 'KW', role: self::CATALOG);
        $this->assign(countries: 'SA');

        Artisan::call('gcc:staff-country:revoke', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW'] + ['--revoked-by' => 1, '--reason' => 'They changed teams']);
        $revoked = $this->lastLine(action: 'staff_country_scope.revoked');
        $this->assertSame([['KW' => self::CATALOG], ['countries' => ['SA']]], [$revoked->before['roles'], $revoked->after]);

        $this->assign(countries: 'KW', role: self::MARKETPLACE);
        Artisan::call('gcc:staff-country:revoke', ['admin_id' => self::EMPLOYEE, '--all' => true] + ['--revoked-by' => 1, '--reason' => 'They changed teams']);
        $this->assertSame(['KW' => self::MARKETPLACE], $this->lastLine(action: 'staff_country_scope.revoked_all')->before['roles']);
    }

    // ---- where grants are listed ---------------------------------------------------------------------------------------------------------

    public function test_the_list_says_which_role_decides_in_which_country_and_when_one_allows_nothing(): void
    {
        $this->assign(countries: 'KW', role: self::CATALOG);
        $this->assign(countries: 'SA', role: self::MARKETPLACE);
        $this->assign(countries: 'AE');
        $this->giveCountries(adminId: 3, countries: ['SA']);

        Artisan::call('gcc:staff-country:list');
        $everyone = Artisan::output();
        $this->assertStringContainsString('Role of a country', $everyone);
        $this->assertStringContainsString('KW: role 2 (Catalog); SA: role 60 (marketplace)', $everyone);
        $this->assertStringContainsString('their own', $everyone, 'employee 3, whose row names none');

        DB::table('admin_roles')->where('id', self::CATALOG)->update(['status' => 0]);
        DB::table('admin_roles')->where('id', self::MARKETPLACE)->delete();
        Artisan::call('gcc:staff-country:list', ['admin_id' => self::EMPLOYEE]);
        $one = Artisan::output();
        $this->assertStringContainsString('In KW admin 2 works with role 2 (Catalog), which is switched off and allows nothing.', $one);
        $this->assertStringContainsString('In SA admin 2 works with role 60, which is gone and allows nothing.', $one);
        $this->assertStringNotContainsString('In AE', $one, 'a country with no role follows the own role and needs no word');
    }

    public function test_the_operator_is_told_when_a_role_is_saved_that_nobody_asks_yet(): void
    {
        config([StaffCountryScope::COUNTRY_ROLES => false]);
        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA'] + self::WHO_AND_WHY)
            ->doesntExpectOutputToContain('GCC_STAFF_COUNTRY_ROLES')->assertExitCode(0);
        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW', '--role' => self::CATALOG] + self::WHO_AND_WHY)
            ->expectsOutputToContain('GCC_STAFF_COUNTRY_ROLES is off')
            ->assertExitCode(0);

        config([StaffCountryScope::COUNTRY_ROLES => true]);
        $this->artisan('gcc:staff-country:list')->doesntExpectOutputToContain('GCC_STAFF_COUNTRY_ROLES')->assertExitCode(0);
    }

    // ---- the column ----------------------------------------------------------------------------------------------------------------------

    public function test_the_column_is_added_empty_beside_rows_that_exist_and_running_it_twice_changes_nothing(): void
    {
        $this->takeTheColumnBack();
        $this->giveCountries(adminId: self::EMPLOYEE, countries: ['KW']);
        $before = (array) DB::table(StaffCountryScope::TABLE)->first();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame($before + ['admin_role_id' => null], (array) DB::table(StaffCountryScope::TABLE)->first(), 'the row is the one it was, and names no role');
    }

    public function test_the_column_is_not_taken_back_while_a_row_names_a_role_and_goes_when_none_does(): void
    {
        $this->assign(countries: 'KW', role: self::CATALOG);

        try {
            $this->migration()->down();
            $this->fail('the role of Kuwait was forgotten by a rollback');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('gcc:staff-country:role --none', $refused->getMessage(), 'and it says what to do first');
        }
        $this->assertSame(['KW' => self::CATALOG], $this->rolesStored());

        $this->changeRole(countries: 'KW', role: null)->assertExitCode(0);
        $this->migration()->down();
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn(StaffCountryScope::TABLE, 'admin_role_id'));
        $this->assertSame(1, DB::table(StaffCountryScope::TABLE)->where(['admin_id' => self::EMPLOYEE, 'country' => 'KW'])->count(), 'the country itself stays');
    }

    public function test_before_the_column_exists_a_country_is_given_and_listed_as_today_and_a_role_is_refused(): void
    {
        $this->takeTheColumnBack();

        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA'] + self::WHO_AND_WHY)->assertExitCode(0);
        $this->artisan('gcc:staff-country:list', ['admin_id' => self::EMPLOYEE])->expectsOutputToContain('works with SA only')->assertExitCode(0);
        $this->artisan('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW', '--role' => self::CATALOG] + self::WHO_AND_WHY)
            ->expectsOutputToContain('Run the migrations first')->assertExitCode(1);
        $this->artisan('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA', '--none' => true] + self::WHO_AND_WHY)
            ->expectsOutputToContain('Run the migrations first')->assertExitCode(1);

        $this->assertSame(['SA'], DB::table(StaffCountryScope::TABLE)->pluck('country')->all());
    }

    private function assign(string $countries, ?int $role = null): void
    {
        $this->assertSame(0, Artisan::call('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => $countries, '--role' => $role] + self::WHO_AND_WHY), Artisan::output());
    }

    private function changeRole(string $countries, ?int $role): PendingCommand
    {
        $said = $role === null ? ['--none' => true] : ['--role' => $role];

        return $this->artisan('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => $countries] + $said + self::WHO_AND_WHY);
    }

    /** @return array<string, int|null> */
    private function rolesStored(): array
    {
        return DB::table(StaffCountryScope::TABLE)->where('admin_id', self::EMPLOYEE)->orderBy('country')->pluck('admin_role_id', 'country')
            ->map(static fn ($role): ?int => $role === null ? null : (int) $role)->all();
    }

    private function lastLine(string $action): AuditLog
    {
        return AuditLog::query()->where('action', $action)->orderByDesc('id')->firstOrFail();
    }

    private function migration(): object
    {
        return require database_path('migrations/' . self::MIGRATION);
    }

    private function takeTheColumnBack(): void
    {
        $this->migration()->down();
        StaffCountryScope::forgetTheSchema();
    }
}

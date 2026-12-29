<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What a role of the admin panel holds is read in one place, and every permission is asked there (GCC-14, g:254).
 *
 * An employee may hold a role of its own in each of their countries, and that role takes away what it does not hold there. The rule lives in
 * `StaffModuleAccess` and nowhere else: a class that reads `admin_roles.module_access` for itself answers with the employee's own role in every
 * country, for every record, and nothing about its answer looks wrong. Eight classes read it so before the rule existed; they ask the shared
 * check now, and this guard is here for the ninth.
 *
 * A file may name the column for another reason: the screens that write a role, the lists that print one, the command that renames its keys.
 * None of them decides what an employee may do, and each is listed with what it does instead.
 */
class OnlyTheSharedCheckReadsWhatARoleHoldsTest extends TestCase
{
    private const DIRECTORIES = ['app', 'Modules', 'routes', 'resources/views', 'resources/themes'];

    private const COLUMN = 'module_access';

    private const THE_SHARED_CHECK = 'app/Services/Staff/StaffModuleAccess.php';

    /** @var array<string, string> the files that name the column and decide nothing, and what they do with it */
    private const DECIDES_NOTHING = [
        'app/Models/AdminRole.php' => 'the model of the row',
        'app/Http/Controllers/Admin/Employee/CustomRoleController.php' => 'writes a role',
        'app/Console/Commands/AuditAdminRoleModuleKeys.php' => 'renames the old keys of every role',
        'app/Console/Commands/BootstrapTestSchema.php' => 'builds the table of a test database',
        'app/Services/Fulfillment/Readiness/Compatibility/CheckoutSection.php' => 'counts who holds the permission of the integration centre, for a report',
        'app/Services/Fulfillment/Readiness/Compatibility/CompatibilitySpec.php' => 'lists the column among those the table must have',
        'resources/views/admin-views/custom-role/create.blade.php' => 'prints the roles beside the form of a new one',
        'resources/views/admin-views/custom-role/edit.blade.php' => 'ticks the boxes of the role being edited',
        'resources/views/admin-views/employee/partials/_sheet.blade.php' => 'shows beside the form which doors the chosen role would open',
        'resources/views/admin-views/employee/view.blade.php' => 'prints the role of the employee being looked at',
        'resources/views/file-exports/employee-list.blade.php' => 'prints the role of every employee',
        'resources/views/file-exports/employee-role-list.blade.php' => 'prints every role',
    ];

    /** The eight that read the column themselves until the check was shared, and what each of them asks it through now. */
    private const ASKS_THE_SHARED_CHECK = [
        'app/Services/Analytics/AnalyticsPermissionService.php' => 'StaffModuleAccess',
        'app/Services/DeveloperPortal/DeveloperPortalPermissionService.php' => 'StaffModuleAccess',
        'app/Services/Monitoring/MonitoringPermissionService.php' => 'StaffModuleAccess',
        'app/Services/Theme/ThemePermissionService.php' => 'StaffModuleAccess',
        'app/Services/SalesChannels/Listings/RegulatedProductGate.php' => 'StaffModuleAccess',
        'app/Services/Shipping/RegulatedShippingGate.php' => 'StaffModuleAccess',
        'app/Services/Staff/StaffEveryCountryTransactions.php' => 'StaffModuleAccess',
        'app/Services/Approvals/ApprovalAccess.php' => 'StaffModuleAccess $modules',
        'app/Packages/AdvanceSearch/Traits/AdminMenuWithRoutesTrait.php' => 'module_permission_check(',
        'app/Utils/Helpers.php' => 'app(StaffModuleAccess::class)->somewhere(',
        'app/Http/Middleware/ModulePermissionMiddleware.php' => '$this->screens->opens(',
        'app/Services/Staff/StaffMarketScreens.php' => 'StaffModuleAccess $access',
    ];

    /**
     * The two answers of the shared check that leave the countries out, and who may take them: the screen check, which asks the countries right
     * after, and the grant of a role, which compares two roles.
     *
     * @var array<string, list<string>>
     */
    private const WITHOUT_THE_COUNTRIES = [
        'ownRoleAllows(' => ['app/Services/Staff/StaffMarketScreens.php'],
        'StaffModuleAccess::keysOf(' => ['app/Services/Staff/StaffCountryAssignments.php'],
    ];

    /** @var array<string, string> the code of every file, by its path from the root, read once for the class */
    private static array $sources = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 3) . '/';
        foreach (self::DIRECTORIES as $directory) {
            if (!is_dir($root . $directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . $directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    self::$sources[str_replace($root, '', $file->getPathname())] = self::withoutComments(path: $file->getPathname());
                }
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$sources = [];

        parent::tearDownAfterClass();
    }

    public function test_nothing_but_the_shared_check_reads_what_a_role_holds(): void
    {
        $readers = array_diff($this->filesHolding(code: self::COLUMN), [self::THE_SHARED_CHECK], array_keys(self::DECIDES_NOTHING));

        $this->assertSame([], array_values($readers), 'These files read what a role holds for themselves, so they answer with the own role of an employee in a country '
            . 'whose row names another one. Ask StaffModuleAccess (or Helpers::module_permission_check() for a menu); a file that decides nothing with it is listed '
            . 'above with what it does.');
    }

    public function test_every_file_that_is_excused_still_names_the_column(): void
    {
        $gone = array_diff([self::THE_SHARED_CHECK, ...array_keys(self::DECIDES_NOTHING)], $this->filesHolding(code: self::COLUMN));

        $this->assertSame([], array_values($gone), 'An excuse for a file that no longer reads the column would excuse whatever is written there next.');
    }

    public function test_every_permission_that_was_read_beside_the_shared_check_is_asked_of_it_now(): void
    {
        foreach (self::ASKS_THE_SHARED_CHECK as $file => $question) {
            $this->assertStringContainsString($question, self::$sources[$file] ?? '', $file . ' has to ask the shared check what an employee may do');
        }
    }

    public function test_the_answers_that_leave_the_countries_out_are_taken_where_the_countries_are_asked_next_or_not_meant(): void
    {
        foreach (self::WITHOUT_THE_COUNTRIES as $answer => $callers) {
            $found = array_diff($this->filesHolding(code: $answer), [self::THE_SHARED_CHECK]);

            $this->assertSame(
                $callers,
                array_values($found),
                $answer . ' says nothing about the role of a country; what is about a country asks inCountry(), and a screen of no country everywhere()',
            );
        }
    }

    /** @return list<string> */
    private function filesHolding(string $code): array
    {
        $files = array_keys(array_filter(self::$sources, static fn (string $source): bool => str_contains($source, $code)));
        sort($files);

        return $files;
    }

    /** A comment may explain the column as often as it likes. */
    private static function withoutComments(string $path): string
    {
        $source = str_ends_with($path, '.blade.php') ? (string) file_get_contents($path) : php_strip_whitespace($path);

        return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
    }
}

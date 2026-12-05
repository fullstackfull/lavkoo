<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Depends;
use ReflectionClass;
use Tests\TestCase;

/**
 * One test that renders an admin panel page must not narrow every string column every later test builds.
 *
 * ## The defect this pins, which was found rather than supposed
 *
 * `AppServiceProvider::boot()` ends its panel branch -- `if (!App::runningInConsole() && (Request::is('admin') ||
 * Request::is('admin/*')))` -- with `Schema::defaultStringLength(191)`. That is a STATIC on
 * `Illuminate\Database\Schema\Builder`: it outlives the request, the test and the application instance, and nothing in
 * the framework puts it back. A PHPUnit process is a console whatever address it calls, so the branch is normally
 * dead in tests -- except in the files that switch `isRunningInConsole` off on purpose to exercise exactly this boot
 * path, of which `tests/Feature/StaffScope/StaffRealViewsTest` is one.
 *
 * From that moment on, every `$table->string('x')` with no explicit length in every LATER file of the process builds
 * a `varchar(191)` instead of a `varchar(255)`. Measured on MariaDB 10.11.14, three files in one process:
 *
 * 1. `StaffRealViewsTest` (renders the panel) -- green;
 * 2. a probe reading the static -- **191**, not 255;
 * 3. `tests/Unit/Http/Middleware/ModulePermissionMiddlewareTest` -- ERROR, `SQLSTATE[22001] 1406 Data too long for
 *    column 'name'`, inserting `BuildsAdminEmployees`' 204-character role name `Role of ["dashboard","pos",...]`.
 *
 * It was found as the single error of a 2,933-test run of the 102 files that share the `is_pause` fixtures, at test
 * 2,930 of 2,933, and the same file passes alone in 3 seconds. On a LENIENT server there is no error at all: the name
 * is truncated to 191 characters and whatever the test asserts about it reads a value nobody wrote.
 *
 * ## What is fixed, and what is deliberately not
 *
 * `Tests\TestCase::setUp()` restores Laravel's own 255 before each test builds anything, beside the other
 * process-wide memos it already clears for the same reason. Production is NOT changed: it never builds a table while
 * serving a request, so narrowing the default there costs nothing, and `StaffRealViewsTest` must keep switching the
 * flag off -- that is the behaviour it exists to prove.
 */
class TheHarnessKeepsLaravelsStringLengthTest extends TestCase
{
    /** Laravel's own default, which a `string()` with no length is given. */
    private const LARAVEL = 255;

    /** What the panel branch of `AppServiceProvider::boot()` sets it to. */
    private const PANEL = 191;

    private const PROBE_TABLE = 'string_length_probe';

    /** A role name of the length `BuildsAdminEmployees` builds: longer than 191, shorter than 255. */
    private const A_NAME_OF_204_CHARACTERS = 204;

    public function test_a_test_starts_with_laravels_own_default(): void
    {
        $this->assertSame(self::LARAVEL, $this->theDefault(),
            'a string column with no declared length must be as wide here as it is in a fresh process');
    }

    /**
     * The narrowing itself, done the way the panel branch does it, so the next case has something to put back.
     *
     * It asserts the mechanism as well: that this one call is enough to change what a table built afterwards HOLDS,
     * not merely what a static says.
     */
    public function test_rendering_a_panel_page_narrows_what_a_later_table_holds(): void
    {
        Schema::defaultStringLength(self::PANEL);

        $this->assertSame(self::PANEL, $this->theDefault());
        $this->assertSame(self::PANEL, $this->widthOfAFreshlyBuiltNameColumn());
    }

    /**
     * The case that would have caught the defect: the narrowing of the test before it is not this test's problem.
     *
     * `Depends` is what makes it one test rather than a coincidence of declaration order -- it states that the case
     * above has run first, and PHPUnit refuses to run this one if it did not.
     */
    #[Depends('test_rendering_a_panel_page_narrows_what_a_later_table_holds')]
    public function test_the_next_test_is_given_laravels_own_default_back(): void
    {
        $this->assertSame(self::LARAVEL, $this->theDefault(),
            'an earlier test narrowed every later string column; Tests\TestCase::setUp is supposed to put it back');
        $this->assertSame(self::LARAVEL, $this->widthOfAFreshlyBuiltNameColumn());
    }

    /** The symptom, rather than the cause: the name the admin-employee fixture builds is stored whole. */
    #[Depends('test_rendering_a_panel_page_narrows_what_a_later_table_holds')]
    public function test_a_role_name_of_the_length_the_fixtures_build_is_stored_whole(): void
    {
        $name = str_repeat('a', self::A_NAME_OF_204_CHARACTERS);

        $this->buildTheProbeTable();
        DB::table(self::PROBE_TABLE)->insert(['name' => $name]);

        $this->assertSame($name, DB::table(self::PROBE_TABLE)->value('name'));
    }

    /**
     * The reason this guard exists, read in production rather than remembered.
     *
     * If the panel branch stops narrowing the default, the restore in `setUp` is harmless but every docblock here is
     * describing something that no longer happens -- which is how a guard becomes folklore.
     */
    public function test_production_still_narrows_the_default_on_a_panel_request(): void
    {
        $provider = (string) file_get_contents(dirname(__DIR__, 3) . '/app/Providers/AppServiceProvider.php');

        $this->assertStringContainsString('Schema::defaultStringLength(' . self::PANEL . ');', $provider,
            'AppServiceProvider no longer narrows the default string length, so the reason given here is stale');
    }

    private function theDefault(): int
    {
        return (int) (new ReflectionClass(Builder::class))->getProperty('defaultStringLength')->getValue();
    }

    private function widthOfAFreshlyBuiltNameColumn(): int
    {
        $this->buildTheProbeTable();

        if (DB::connection()->getDriverName() !== 'mysql') {
            return $this->theDefault();
        }

        $type = (string) DB::selectOne(
            'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [self::PROBE_TABLE, 'name'],
        )->type;

        return (int) filter_var($type, FILTER_SANITIZE_NUMBER_INT);
    }

    private function buildTheProbeTable(): void
    {
        Schema::dropIfExists(self::PROBE_TABLE);
        Schema::create(self::PROBE_TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
        });
    }
}

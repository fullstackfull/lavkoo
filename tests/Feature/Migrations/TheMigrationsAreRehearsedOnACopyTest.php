<?php

namespace Tests\Feature\Migrations;

use App\Services\Migrations\DatabaseStructure;
use App\Services\Migrations\MigrationRehearsal;
use App\Services\Migrations\ProgrammeMigrations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsWhatTheMigrationsRelyOn;
use Tests\TestCase;

/**
 * A copy of the database is compared with what this programme's migrations rely on before the first of them runs, and each is then applied,
 * taken back and applied again (`m:860`, `m:997`).
 *
 * The world here holds the listed tables and columns and NOTHING else, so the list is proved at the same time: a column a migration needs
 * and the list does not name fails the rehearsal of that migration.
 */
class TheMigrationsAreRehearsedOnACopyTest extends TestCase
{
    use BuildsWhatTheMigrationsRelyOn;

    /** A migration that alters a table of the installation, and the column it relies on there. */
    private const ALTERS_A_TABLE = '2026_12_30_100000_add_markets_to_notifications_table';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropAllTables();
        $this->addWhatTheMigrationsRelyOn();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();

        parent::tearDown();
    }

    public function test_every_migration_goes_forward_back_and_forward_again_on_a_copy_that_has_what_they_rely_on(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rehearsal');

        [$exitCode, $output] = $this->rehearse(['--write' => true, '--report' => $file]);
        $report = json_decode((string) file_get_contents($file), true);
        unlink($file);

        $failed = array_filter($report['steps'] ?? [], static fn (array $step): bool => $step['result'] === MigrationRehearsal::FAILED);
        $this->assertSame([], $failed, $output);
        $this->assertSame(0, $exitCode, $output);
        $this->assertSame(app(ProgrammeMigrations::class)->names(), array_column($report['steps'], 'migration'));
        $this->assertSame(app(ProgrammeMigrations::class)->names(), DB::table('migrations')->where('migration', '>=', ProgrammeMigrations::FIRST)->orderBy('id')->pluck('migration')->all());
    }

    public function test_a_missing_column_stops_it_before_the_first_statement(): void
    {
        Schema::table('notifications', static fn (Blueprint $table) => $table->dropColumn('sent_to'));

        $this->assertStoppedNaming('column notifications.sent_to (needed first by ' . self::ALTERS_A_TABLE . ')');
    }

    public function test_a_missing_table_stops_it_before_the_first_statement(): void
    {
        Schema::drop('notifications');

        $this->assertStoppedNaming('table notifications (needed first by ' . self::ALTERS_A_TABLE . ')');
    }

    public function test_an_empty_database_is_not_a_copy(): void
    {
        Schema::dropAllTables();

        [$exitCode, $output] = $this->rehearse(['--write' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('not a restored copy', $output);
        $this->assertSame([], app(DatabaseStructure::class)->now());
    }

    public function test_without_write_it_only_reads(): void
    {
        $before = app(DatabaseStructure::class)->now();

        [$exitCode, $output] = $this->rehearse([]);

        $this->assertSame(0, $exitCode, $output);
        $this->assertSame($before, app(DatabaseStructure::class)->now());
        $this->assertSame(0, DB::table('migrations')->where('migration', '>=', ProgrammeMigrations::FIRST)->count());
    }

    public function test_it_never_runs_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->assertNothingIsWritten(['--write' => true], 'APP_ENV is production');
    }

    public function test_another_database_than_the_one_expected_is_refused(): void
    {
        $this->assertNothingIsWritten(['--write' => true, '--expect-database' => 'some_other_database'], 'different database');
    }

    public function test_a_run_that_writes_has_to_name_the_copy_and_its_database(): void
    {
        $this->assertNothingIsWritten(['--write' => true, '--connection' => null], 'name the connection of the copy');
        $this->assertNothingIsWritten(['--write' => true, '--expect-database' => null], 'has to name the database it writes to');
    }

    public function test_a_migration_that_adds_nothing_is_a_failure_and_ends_the_run(): void
    {
        $names = app(ProgrammeMigrations::class)->names();
        DB::table('migrations')->insert(array_map(
            static fn (string $name): array => ['migration' => $name, 'batch' => 1],
            array_values(array_diff($names, [self::ALTERS_A_TABLE, '2026_12_31_100000_add_storefront_country_to_subscriptions'])),
        ));
        Schema::table('notifications', static fn (Blueprint $table) => $table->text('storefront_countries')->nullable());

        [$exitCode, $output] = $this->rehearse(['--write' => true]);

        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString('added nothing', $output);
        $this->assertFalse(Schema::hasColumn('subscriptions', 'storefront_country'), 'the run went on after a failure');
    }

    public function test_the_applied_ones_are_listed_with_their_batch_and_the_name_of_the_database(): void
    {
        DB::table('migrations')->insert(['migration' => self::ALTERS_A_TABLE, 'batch' => 7]);

        $exitCode = Artisan::call('gcc:migrations:applied', ['--expect-database' => $this->database()]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('"' . $this->database() . '"', $output);
        $this->assertMatchesRegularExpression('/' . self::ALTERS_A_TABLE . ' +\| 7 +\| yes/', $output);
        $this->assertStringContainsString('1 of this programme\'s migrations have run here', $output);
        $this->assertStringNotContainsString('2014_10_12', $output, 'the platform\'s own migrations are not this programme\'s');
    }

    private function assertStoppedNaming(string $whatIsMissing): void
    {
        [$exitCode, $output] = $this->rehearse(['--write' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString($whatIsMissing, preg_replace('/\s+/', ' ', str_replace('|', '', $output)));
        $this->assertSame(0, DB::table('migrations')->where('migration', '>=', ProgrammeMigrations::FIRST)->count(), 'a migration ran on a copy that differs');
        $this->assertFalse(Schema::hasTable('provider_fulfillments'));
    }

    /** @param array<string, mixed> $options */
    private function assertNothingIsWritten(array $options, string $because): void
    {
        [$exitCode, $output] = $this->rehearse($options);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString($because, preg_replace('/\s+/', ' ', $output));
        $this->assertSame(0, DB::table('migrations')->where('migration', '>=', ProgrammeMigrations::FIRST)->count());
    }

    /**
     * @param array<string, mixed> $options
     * @return array{int, string}
     */
    private function rehearse(array $options): array
    {
        $exitCode = Artisan::call('gcc:migrations:rehearse', array_filter(
            $options + ['--connection' => DB::getDefaultConnection(), '--expect-database' => $this->database()],
            static fn (mixed $value): bool => $value !== null,
        ));

        return [$exitCode, Artisan::output()];
    }

    private function database(): string
    {
        return DB::connection()->getDatabaseName();
    }
}

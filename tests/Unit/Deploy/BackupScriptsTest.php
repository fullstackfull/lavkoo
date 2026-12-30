<?php

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The scripts that take the backup before a deployment, run against a small synthetic application with stand-ins for `mysql` and
 * `mysqldump`: what matters here is where the backup may be written, what a failure leaves behind and that the database
 * password is never shown, not MySQL.
 */
class BackupScriptsTest extends TestCase
{
    private const PASSWORD = 'PW-SENTINEL-do-not-print-7391';

    private const SCRIPTS = __DIR__ . '/../../../scripts/deploy';

    private string $work;

    private string $app;

    private string $stubs;

    protected function setUp(): void
    {
        parent::setUp();

        if ((new Process(['bash', '--version']))->run() !== 0) {
            $this->markTestSkipped('bash is not available.');
        }

        $this->work = sys_get_temp_dir() . '/backup-test-' . bin2hex(random_bytes(4));
        $this->app = $this->work . '/site/app';
        $this->stubs = $this->work . '/stubs';
        mkdir($this->app . '/storage', 0755, true);
        mkdir($this->stubs, 0755, true);
        file_put_contents($this->app . '/artisan', "<?php\n");
        file_put_contents($this->app . '/storage/upload.txt', 'a customer file');
        file_put_contents($this->app . '/.env', "DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=pharmacy\nDB_USERNAME=shop\nDB_PASSWORD=" . self::PASSWORD . "\n");

        $this->stub('mysql', <<<'BASH'
            [ -n "${STUB_LOG:-}" ] && echo "mysql $*" >> "$STUB_LOG"
            # A real client reads all of a dump piped to it; one that exits early would make the writer fail with a broken pipe.
            case "$*" in *" -e "*) ;; *) if [ -n "${STUB_LOG:-}" ]; then sed 's/^/  sent: /' >> "$STUB_LOG"; else cat >/dev/null; fi ;; esac
            case "$*" in
              *"table_name FROM information_schema.tables"*)
                printf 'table\t%s\n' orders migrations ${STUB_CREATED_SINCE:-}
                seq -f $'table\tstock_level_%05g' "${STUB_MORE_TABLES:-0}"
                # A table that comes while the dump is taken is there for the second reading and not for the first.
                if [ -e "${STUB_ARRIVES:-}" ]; then printf 'table\tarrived\n'; elif [ -n "${STUB_ARRIVES:-}" ]; then : > "$STUB_ARRIVES"; fi ;;
              *"FROM migrations"*) printf 'migration\t2026_11_05_100000_create_provider_fulfillment_tables\t1\n' ;;
              *"@@version_comment"*) [ -n "${STUB_DB_DOWN:-}" ] && exit 1; printf '%s\t%s\tSTRICT_TRANS_TABLES,NO_ZERO_DATE\n' "${STUB_VERSION:-8.0.36}" "${STUB_COMMENT:-MySQL Community Server - GPL}" ;;
              *"SELECT 1"*) [ -n "${STUB_DB_DOWN:-}" ] && exit 1; echo 1 ;;
              *"SUM(data_length"*) echo 100 ;;
              *"@@datadir"*) echo "${STUB_DATADIR:-/nonexistent}" ;;
              *"information_schema.events"*) echo "${STUB_EVENTS:-0}" ;;
              *"COUNT("*) echo 7 ;;
            esac
            BASH);
        $this->stub('mysqldump', <<<'BASH'
            if [ "${1:-}" = "--help" ]; then echo "--no-tablespaces --column-statistics --set-gtid-purged"; exit 0; fi
            case "${STUB_DUMP:-}" in
              fails) printf -- '-- MySQL dump\n-- a partial table\n'; exit 2 ;;
              truncated) printf -- '-- MySQL dump\n-- a partial table\n'; exit 0 ;;
            esac
            printf -- '-- MySQL dump\n-- Dump completed on 2026-11-05 10:00:00\n'
            BASH);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->work]))->run();
        parent::tearDown();
    }

    public function test_a_full_backup_holds_the_database_and_the_files_and_never_shows_the_password(): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups']);

        $this->assertSame(0, $backup->getExitCode(), $backup->getOutput() . $backup->getErrorOutput());
        $directory = $this->theBackupDirectory($this->work . '/backups');
        $sums = (string) file_get_contents($directory . '/SHA256SUMS');
        foreach (['db.sql.gz', 'database-contents.txt', 'files.tar.gz', 'row-counts.txt', 'SHA256SUMS', 'RESTORE.txt'] as $name) {
            $this->assertFileExists($directory . '/' . $name);
        }
        foreach (['backup.sh', 'verify-backup.sh', 'restore-backup.sh', 'database-contents.sh', 'mysql-defaults.php'] as $tool) {
            $this->assertFileEquals(self::SCRIPTS . '/' . $tool, $directory . '/tools/' . $tool, 'the backup can be put back when the package is gone');
            $this->assertStringContainsString('  tools/' . $tool, $sums);
        }
        $this->assertSame(
            "migration\t2026_11_05_100000_create_provider_fulfillment_tables\t1\ntable\tmigrations\ntable\torders\n",
            file_get_contents($directory . '/database-contents.txt'),
        );
        $this->assertStringNotContainsString(self::PASSWORD, $backup->getOutput() . $backup->getErrorOutput());
        $this->assertStringNotContainsString(self::PASSWORD, (string) file_get_contents($directory . '/RESTORE.txt'));
        $this->assertSame(0700, fileperms($directory) & 0777);
    }

    /** @return array<string, array{string, list<string>, list<string>}> */
    public static function partialBackups(): array
    {
        return [
            'only the database' => ['--db-only', ['db.sql.gz', 'database-contents.txt', 'row-counts.txt', 'SHA256SUMS'], ['files.tar.gz']],
            'only the files' => ['--files-only', ['files.tar.gz', 'SHA256SUMS'], ['db.sql.gz', 'database-contents.txt']],
        ];
    }

    /**
     * @dataProvider partialBackups
     *
     * @param list<string> $made
     * @param list<string> $notMade
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('partialBackups')]
    public function test_a_partial_backup_succeeds_and_says_so(string $flag, array $made, array $notMade): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups', $flag]);

        $this->assertSame(0, $backup->getExitCode(), 'the runbook takes a database-only backup before it migrates: ' . $backup->getOutput() . $backup->getErrorOutput());
        $this->assertStringContainsString('Backup complete', $backup->getOutput());
        $this->assertStringContainsString('Keep it off GitHub', $backup->getOutput(), 'the closing reminder is printed');
        $directory = $this->theBackupDirectory($this->work . '/backups');
        array_map(fn (string $name) => $this->assertFileExists($directory . '/' . $name), $made);
        array_map(fn (string $name) => $this->assertFileDoesNotExist($directory . '/' . $name), $notMade);
    }

    public function test_a_backup_directory_that_was_already_there_keeps_its_mode_and_only_the_new_backup_is_made_private(): void
    {
        mkdir($this->work . '/shared-backups', 0755);

        $backup = $this->backup(['--to=' . $this->work . '/shared-backups', '--db-only']);

        $this->assertSame(0, $backup->getExitCode(), $backup->getOutput() . $backup->getErrorOutput());
        clearstatcache();
        $this->assertSame(0755, fileperms($this->work . '/shared-backups') & 0777, 'a shared directory is not ours to lock');
        $this->assertSame(0700, fileperms($this->theBackupDirectory($this->work . '/shared-backups')) & 0777);
    }

    public function test_asking_for_neither_the_database_nor_the_files_is_a_mistake_not_an_empty_backup(): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups', '--db-only', '--files-only']);

        $this->assertSame(2, $backup->getExitCode());
        $this->assertStringContainsString('would back up nothing', $backup->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->work . '/backups');
    }

    /** @return array<string, array{string}> */
    public static function placesInsideTheApplication(): array
    {
        return [
            'an absolute path' => ['ABSOLUTE'],
            'a relative path' => ['./backups-in-the-app'],
            'a relative path that climbs out and back in' => ['../app/./storage/../storage/backup'],
        ];
    }

    /** @dataProvider placesInsideTheApplication */
    #[\PHPUnit\Framework\Attributes\DataProvider('placesInsideTheApplication')]
    public function test_a_backup_is_refused_inside_the_application_however_the_path_is_written(string $to): void
    {
        $to = $to === 'ABSOLUTE' ? $this->app . '/backups' : $to;

        $backup = $this->backup(['--to=' . $to, '--db-only'], cwd: $this->app);

        $this->assertSame(1, $backup->getExitCode(), $backup->getOutput());
        $this->assertStringContainsString('inside the application tree', $backup->getErrorOutput());
        $this->assertSame([], glob($this->app . '/*backup*') ?: [], 'nothing was written into the application');
        $this->assertDirectoryDoesNotExist($this->app . '/storage/backup');
    }

    public function test_a_backup_is_refused_through_a_link_that_points_into_the_application(): void
    {
        symlink($this->app, $this->work . '/shortcut');

        $backup = $this->backup(['--to=' . $this->work . '/shortcut/backups', '--db-only']);

        $this->assertSame(1, $backup->getExitCode());
        $this->assertStringContainsString('inside the application tree', $backup->getErrorOutput());
    }

    public function test_when_the_database_does_not_answer_no_backup_directory_is_left_behind(): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups'], environment: ['STUB_DB_DOWN' => '1']);

        $this->assertSame(1, $backup->getExitCode());
        $this->assertStringContainsString('cannot connect to database', $backup->getErrorOutput());
        $this->assertSame([], glob($this->work . '/backups/*') ?: [], 'an empty, dated directory would look like a backup');
    }

    /** @return array<string, array{string}> */
    public static function dumpsThatGoWrong(): array
    {
        return ['a dump that fails half-way' => ['fails'], 'a dump that is cut short without an error' => ['truncated']];
    }

    /** @dataProvider dumpsThatGoWrong */
    #[\PHPUnit\Framework\Attributes\DataProvider('dumpsThatGoWrong')]
    public function test_a_backup_that_does_not_finish_leaves_nothing_partial_beside_a_real_one(string $failure): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups', '--db-only'], environment: ['STUB_DUMP' => $failure]);

        $this->assertSame(1, $backup->getExitCode(), $backup->getOutput() . $backup->getErrorOutput());
        $this->assertSame([], glob($this->work . '/backups/*') ?: [], 'a truncated db.sql.gz next to a real backup name would be mistaken for a backup');
        $this->assertStringContainsString('was removed', $backup->getErrorOutput());
    }

    public function test_a_second_backup_in_the_same_second_never_removes_the_first(): void
    {
        $first = $this->backup(['--to=' . $this->work . '/backups', '--db-only']);
        $directory = $this->theBackupDirectory($this->work . '/backups');

        $clash = $this->execute(['bash', '-c', 'date() { echo ' . basename($directory) . '; }; export -f date; bash "$@"', 'backup', dirname(__DIR__, 3) . '/scripts/deploy/backup.sh', '--app=' . $this->app, '--to=' . $this->work . '/backups', '--db-only']);

        $this->assertSame(0, $first->getExitCode());
        $this->assertSame(1, $clash->getExitCode(), $clash->getOutput() . $clash->getErrorOutput());
        $this->assertStringContainsString('already exists', $clash->getErrorOutput());
        $this->assertFileExists($directory . '/db.sql.gz', 'the backup that was already there is untouched');
        $this->assertStringNotContainsString('was removed', $clash->getErrorOutput());
    }

    public function test_a_tree_du_cannot_fully_read_does_not_stop_the_backup_silently(): void
    {
        $real = trim((string) shell_exec('command -v du'));
        $this->stub('du', 'case "$1" in -sk) exit 1 ;; *) exec ' . escapeshellarg($real) . ' "$@" ;; esac');

        $backup = $this->backup(['--to=' . $this->work . '/backups']);

        $this->assertSame(0, $backup->getExitCode(), 'the size is only an estimate: ' . $backup->getOutput() . $backup->getErrorOutput());
        $this->assertStringContainsString('Backup complete', $backup->getOutput());
    }

    public function test_a_failure_nobody_planned_for_still_says_where_it_happened(): void
    {
        $this->stub('tar', 'exit 7');

        $backup = $this->backup(['--to=' . $this->work . '/backups', '--files-only']);

        $this->assertSame(1, $backup->getExitCode());
        $this->assertNotSame('', trim($backup->getErrorOutput()), 'a script that stops must say why');
    }

    public function test_without_gnu_realpath_a_destination_that_climbs_back_into_the_application_is_refused(): void
    {
        $this->stub('realpath', 'exit 1');

        $climbing = $this->backup(['--to=' . $this->app . '/../zz/../app/x', '--db-only']);
        $honest = $this->backup(['--to=' . $this->work . '/backups', '--db-only']);

        $this->assertSame(2, $climbing->getExitCode(), $climbing->getOutput() . $climbing->getErrorOutput());
        $this->assertStringContainsString("cannot resolve '..'", $climbing->getErrorOutput());
        $this->assertStringNotContainsString('stopped unexpectedly', $climbing->getErrorOutput(), 'a refusal that was meant is not also reported as a crash');
        $this->assertDirectoryDoesNotExist($this->app . '/x', 'nothing was written into the application');
        $this->assertSame(0, $honest->getExitCode(), 'a plain destination still works without GNU realpath: ' . $honest->getOutput() . $honest->getErrorOutput());
    }

    public function test_a_destination_that_cannot_be_written_is_not_reported_as_a_backup_that_already_exists(): void
    {
        $real = trim((string) shell_exec('command -v mkdir'));
        $this->stub('mkdir', 'if [ "${1:-}" = "-p" ]; then exec ' . escapeshellarg($real) . ' "$@"; fi; echo "mkdir: cannot create directory: Read-only file system" >&2; exit 1');

        $backup = $this->backup(['--to=' . $this->work . '/backups']);

        $this->assertSame(1, $backup->getExitCode(), $backup->getOutput() . $backup->getErrorOutput());
        $this->assertStringContainsString('could not create', $backup->getErrorOutput());
        $this->assertStringNotContainsString('already exists', $backup->getErrorOutput());
    }

    public function test_a_step_nobody_planned_for_is_reported_with_the_line_it_stopped_at(): void
    {
        $this->stub('mktemp', 'exit 1');

        $backup = $this->backup(['--to=' . $this->work . '/backups']);

        $this->assertSame(1, $backup->getExitCode());
        $this->assertStringContainsString('stopped unexpectedly at line', $backup->getErrorOutput());
    }

    public function test_a_copy_of_the_database_alone_on_a_full_disk_is_not_told_to_leave_files_out(): void
    {
        $this->stub('df', 'printf "Filesystem 1024-blocks Used Available Capacity Mounted\\n/dev/x 10 9 1 90%% /\\n"');

        $database = $this->backup(['--to=' . $this->work . '/backups', '--db-only']);
        $all = $this->backup(['--to=' . $this->work . '/backups']);

        $this->assertSame(1, $database->getExitCode());
        $this->assertStringContainsString('choose a folder on another disk', $database->getErrorOutput());
        $this->assertStringNotContainsString('--no-vendor', $database->getErrorOutput());
        $this->assertStringContainsString('--no-vendor', $all->getErrorOutput());
    }

    public function test_a_disk_whose_free_space_cannot_be_read_stops_the_backup_unless_the_check_is_skipped_on_purpose(): void
    {
        $this->stub('df', 'printf "Filesystem 1024-blocks Used Available Capacity Mounted\n"');

        $refused = $this->backup(['--to=' . $this->work . '/backups']);
        $skipped = $this->backup(['--to=' . $this->work . '/backups', '--force-low-disk']);

        $this->assertSame(1, $refused->getExitCode(), $refused->getOutput() . $refused->getErrorOutput());
        $this->assertStringContainsString('cannot read the free space', $refused->getErrorOutput());
        $this->assertSame(0, $skipped->getExitCode(), $skipped->getOutput() . $skipped->getErrorOutput());
    }

    public function test_a_damaged_backup_is_detected_by_its_checksum(): void
    {
        $this->backup(['--to=' . $this->work . '/backups']);
        $directory = $this->theBackupDirectory($this->work . '/backups');
        file_put_contents($directory . '/db.sql.gz', 'damaged');

        $verify = $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/verify-backup.sh', '--backup=' . $directory, '--app=' . $this->app]);

        $this->assertSame(1, $verify->getExitCode());
        $this->assertStringContainsString('the backup is damaged', $verify->getErrorOutput());
    }

    public function test_the_default_check_of_a_backup_only_reads_it_and_says_that_it_is_not_a_restore_test(): void
    {
        $this->backup(['--to=' . $this->work . '/backups']);
        $directory = $this->theBackupDirectory($this->work . '/backups');
        $log = $this->work . '/mysql.log';

        $verify = $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/verify-backup.sh', '--backup=' . $directory, '--app=' . $this->app], environment: ['STUB_LOG' => $log]);

        $this->assertSame(0, $verify->getExitCode(), $verify->getErrorOutput());
        $this->assertStringContainsString('NOT a restore test', $verify->getOutput());
        $this->assertFileDoesNotExist($log, 'the live database server was not asked anything');
    }

    public function test_the_default_check_finds_a_dump_that_was_cut_short(): void
    {
        $this->backup(['--to=' . $this->work . '/backups', '--db-only']);
        $directory = $this->theBackupDirectory($this->work . '/backups');
        $this->execute(['bash', '-c', 'printf "%s\n" "-- MySQL dump" "-- but no completion line" | gzip > "$0/db.sql.gz" && cd "$0" && sha256sum db.sql.gz row-counts.txt > SHA256SUMS', $directory]);

        $verify = $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/verify-backup.sh', '--backup=' . $directory, '--app=' . $this->app]);

        $this->assertSame(1, $verify->getExitCode(), $verify->getOutput());
        $this->assertStringContainsString('truncated', $verify->getErrorOutput());
    }

    public function test_a_restore_test_refuses_when_the_datas_disk_cannot_hold_a_second_copy_and_when_events_would_run_in_the_scratch_database(): void
    {
        $this->backup(['--to=' . $this->work . '/backups']);
        $directory = $this->theBackupDirectory($this->work . '/backups');
        mkdir($this->work . '/datadir');
        $this->stub('df', 'printf "Filesystem 1024-blocks Used Available Capacity Mounted\n/dev/x 10 9 1 90%% /\n"');
        $verify = fn (array $extra, array $environment = []): Process => $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/verify-backup.sh', '--backup=' . $directory, '--app=' . $this->app, '--restore-test', ...$extra], environment: ['STUB_DATADIR' => $this->work . '/datadir'] + $environment);

        $noRoom = $verify([]);
        $this->assertSame(1, $noRoom->getExitCode(), $noRoom->getOutput() . $noRoom->getErrorOutput());
        $this->assertStringContainsString("free in MySQL's data directory", $noRoom->getErrorOutput());
        $this->assertStringNotContainsString('Loading the dump', $noRoom->getOutput(), 'nothing was loaded into the live server');

        $events = $verify(['--force-low-disk'], ['STUB_EVENTS' => '2']);
        $this->assertSame(1, $events->getExitCode(), $events->getOutput() . $events->getErrorOutput());
        $this->assertStringContainsString('scheduled event', $events->getErrorOutput());
        $this->assertStringNotContainsString('Loading the dump', $events->getOutput());

        $allowed = $verify(['--force-low-disk', '--allow-events'], ['STUB_EVENTS' => '2']);
        $this->assertSame(0, $allowed->getExitCode(), $allowed->getOutput() . $allowed->getErrorOutput());
        $this->assertStringContainsString('The backup restores, and its row counts match.', $allowed->getOutput());
    }

    public function test_a_restore_test_that_cannot_read_the_free_space_refuses_unless_the_check_is_skipped_on_purpose(): void
    {
        $this->backup(['--to=' . $this->work . '/backups']);
        $directory = $this->theBackupDirectory($this->work . '/backups');
        mkdir($this->work . '/datadir');
        $this->stub('df', 'printf "Filesystem 1024-blocks Used Available Capacity Mounted\n"');
        $verify = fn (array $extra): Process => $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/verify-backup.sh', '--backup=' . $directory, '--app=' . $this->app, '--restore-test', ...$extra], environment: ['STUB_DATADIR' => $this->work . '/datadir']);

        $refused = $verify([]);
        $skipped = $verify(['--force-low-disk']);

        $this->assertSame(1, $refused->getExitCode(), $refused->getOutput() . $refused->getErrorOutput());
        $this->assertStringContainsString('cannot read the free space', $refused->getErrorOutput());
        $this->assertStringNotContainsString('Loading the dump', $refused->getOutput(), 'nothing was loaded into the live server');
        $this->assertSame(0, $skipped->getExitCode(), $skipped->getOutput() . $skipped->getErrorOutput());
    }

    public function test_a_restore_test_does_not_measure_this_machines_disk_for_a_database_that_runs_on_another_host(): void
    {
        file_put_contents($this->app . '/.env', str_replace('DB_HOST=127.0.0.1', 'DB_HOST=db.internal.test', (string) file_get_contents($this->app . '/.env')));
        $this->backup(['--to=' . $this->work . '/backups']);
        $directory = $this->theBackupDirectory($this->work . '/backups');
        mkdir($this->work . '/datadir');
        $this->stub('df', 'printf "Filesystem 1024-blocks Used Available Capacity Mounted\n/dev/x 10 9 1 90%% /\n"');

        $verify = $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/verify-backup.sh', '--backup=' . $directory, '--app=' . $this->app, '--restore-test'], environment: ['STUB_DATADIR' => $this->work . '/datadir']);

        $this->assertSame(0, $verify->getExitCode(), $verify->getOutput() . $verify->getErrorOutput());
        $this->assertStringContainsString('MySQL runs on db.internal.test, not on this machine', $verify->getOutput());
        $this->assertStringNotContainsString("free in MySQL's data directory", $verify->getErrorOutput());
    }

    /** More names than a pipe holds, so that a reader of the list which stops at the line it looks for is seen every time and not one run in hundreds. */
    public function test_the_migrations_are_in_the_list_however_many_tables_the_database_has(): void
    {
        $many = ['STUB_MORE_TABLES' => '6000'];

        $backup = $this->backup(['--to=' . $this->work . '/backups', '--db-only'], environment: $many);

        $this->assertSame(0, $backup->getExitCode(), $backup->getOutput() . $backup->getErrorOutput());
        $directory = $this->theBackupDirectory($this->work . '/backups');
        $this->assertStringStartsWith(
            "migration\t2026_11_05_100000_create_provider_fulfillment_tables\t1\ntable\tmigrations\ntable\torders\n",
            (string) file_get_contents($directory . '/database-contents.txt'),
        );

        $restore = $this->restore($directory, ['--database=pharmacy'], $many);

        $this->assertSame(0, $restore->getExitCode(), $restore->getOutput() . $restore->getErrorOutput());
        $this->assertStringContainsString('Its 6002 tables and 1 migrations are those of the backup', $restore->getOutput());
    }

    /** @return array<string, array{string, list<string>}> */
    public static function placesABackupMayBeKept(): array
    {
        return [
            'outside the application' => ['site/backups', []],
            'inside it, where that is allowed on purpose' => ['site/app/backups', ['--allow-inside-app']],
        ];
    }

    /**
     * @dataProvider placesABackupMayBeKept
     *
     * @param list<string> $leave
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('placesABackupMayBeKept')]
    public function test_the_line_that_keeps_the_database_as_it_is_runs_as_the_backup_wrote_it_down(string $place, array $leave): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/' . $place, '--db-only', ...$leave]);
        $this->assertSame(0, $backup->getExitCode(), $backup->getErrorOutput());
        $first = $this->theBackupDirectory($this->work . '/' . $place);

        $this->assertSame(1, preg_match('/^ +(bash ".*\/tools\/backup\.sh" .*)$/m', (string) file_get_contents($first . '/RESTORE.txt'), $line));
        $this->assertSame($leave !== [], str_contains($line[1], '--allow-inside-app'), 'the leave is written down where it was given and nowhere else');
        // A backup's directory is named by the second it is made in, and the first one is a second old before a person has read its text.
        rename($first, $first . '-first');
        $keep = $this->execute(['bash', '-c', str_replace($first, $first . '-first', $line[1])]);

        $this->assertSame(0, $keep->getExitCode(), $keep->getOutput() . $keep->getErrorOutput());
        $this->assertCount(2, glob($this->work . '/' . $place . '/*/db.sql.gz') ?: [], 'the database is kept as it was before the restore replaces it');
    }

    public function test_a_backup_during_which_a_table_arrives_is_not_kept(): void
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups', '--db-only'], environment: ['STUB_ARRIVES' => $this->work . '/first-reading-done']);

        $this->assertSame(1, $backup->getExitCode(), $backup->getOutput() . $backup->getErrorOutput());
        $this->assertStringContainsString('came or went while the dump was taken', $backup->getErrorOutput());
        $this->assertSame([], glob($this->work . '/backups/*') ?: [], 'its list would not be the list of the tables in its dump');
    }

    public function test_a_restore_names_what_was_created_since_and_sends_nothing_until_it_is_told_to_drop_it(): void
    {
        $directory = $this->aDatabaseBackup();
        $log = $this->work . '/mysql.log';
        $environment = ['STUB_LOG' => $log, 'STUB_CREATED_SINCE' => 'stock_reviews'];

        $refused = $this->restore($directory, ['--database=pharmacy'], $environment);

        $this->assertSame(1, $refused->getExitCode(), $refused->getOutput() . $refused->getErrorOutput());
        $this->assertMatchesRegularExpression('/^  table +stock_reviews  \(7 rows\)$/m', $refused->getOutput());
        $this->assertStringContainsString('Nothing was changed', $refused->getErrorOutput());
        $this->assertStringContainsString('--drop-created-since', $refused->getErrorOutput());
        $this->assertStringNotContainsString('  sent: ', (string) file_get_contents($log));

        // The stand-in goes on listing the table after it was dropped, so this is also a restore that did not reach the backup's state.
        $dropped = $this->restore($directory, ['--database=pharmacy', '--drop-created-since'], $environment);

        $this->assertStringContainsString("  sent: SET FOREIGN_KEY_CHECKS=0;\n  sent: DROP table `stock_reviews`;\n", (string) file_get_contents($log));
        $this->assertStringContainsString('Dump completed', (string) file_get_contents($log), 'the dump is loaded after the drop');
        $this->assertSame(1, $dropped->getExitCode(), 'a table that is still there afterwards is not a restore');
        $this->assertStringContainsString("> table\tstock_reviews", $dropped->getErrorOutput());
        $this->assertStringContainsString("'pharmacy' is not in the state of the backup", $dropped->getErrorOutput());
    }

    /** @return array<string, array{list<string>, int, string}> */
    public static function restoresThatNameTheWrongDatabase(): array
    {
        return [
            'no name' => [[], 2, 'name the database that is to be replaced'],
            'a name that is not one' => [['--database=pharmacy`; DROP'], 2, 'characters this script will not pass on'],
            'not the one of the application' => [['--database=pharmacy_live'], 1, "the application's .env names 'pharmacy'"],
        ];
    }

    /**
     * @dataProvider restoresThatNameTheWrongDatabase
     *
     * @param list<string> $arguments
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('restoresThatNameTheWrongDatabase')]
    public function test_a_restore_replaces_only_the_database_it_was_told_to_by_name(array $arguments, int $status, string $reason): void
    {
        $log = $this->work . '/mysql.log';

        $restore = $this->restore($this->aDatabaseBackup(), [...$arguments, '--drop-created-since'], ['STUB_LOG' => $log]);

        $this->assertSame($status, $restore->getExitCode(), $restore->getOutput() . $restore->getErrorOutput());
        $this->assertStringContainsString($reason, $restore->getErrorOutput());
        $this->assertFileDoesNotExist($log, 'the server was not asked anything');
    }

    public function test_another_database_is_restored_into_when_that_is_said(): void
    {
        $restore = $this->restore($this->aDatabaseBackup(), ['--database=pharmacy_rehearsal', '--other-database']);

        $this->assertSame(0, $restore->getExitCode(), $restore->getOutput() . $restore->getErrorOutput());
        $this->assertStringContainsString("'pharmacy_rehearsal' is in the state of the backup.", $restore->getOutput());
        $this->assertStringNotContainsString(self::PASSWORD, $restore->getOutput() . $restore->getErrorOutput());
    }

    /** @return array<string, array{string, string}> */
    public static function backupsThatCannotBePutBack(): array
    {
        return [
            'one that is damaged' => ['printf x >> "$0/db.sql.gz"', 'the backup is damaged'],
            'one whose dump was cut short' => ['cd "$0" && echo "-- no completion line" | gzip > db.sql.gz && sha256sum db.sql.gz > SHA256SUMS', 'truncated'],
            'one that does not say what the database held' => ['rm "$0/database-contents.txt"', 'does not say what the database held'],
        ];
    }

    /** @dataProvider backupsThatCannotBePutBack */
    #[\PHPUnit\Framework\Attributes\DataProvider('backupsThatCannotBePutBack')]
    public function test_a_backup_that_cannot_be_put_back_is_refused_before_the_database_is_touched(string $damage, string $reason): void
    {
        $directory = $this->aDatabaseBackup();
        $this->execute(['bash', '-c', $damage, $directory]);
        $log = $this->work . '/mysql.log';

        $restore = $this->restore($directory, ['--database=pharmacy', '--drop-created-since'], ['STUB_LOG' => $log]);

        $this->assertSame(1, $restore->getExitCode(), $restore->getOutput());
        $this->assertStringContainsString($reason, $restore->getErrorOutput());
        $this->assertFileDoesNotExist($log, 'the server was not asked anything');
    }

    /** The two shapes mysqldump writes: all rows on one line, and one row a line. What a customer wrote never counts as a row. */
    public function test_the_rows_of_a_dump_are_counted_whatever_stands_in_them(): void
    {
        file_put_contents($this->work . '/dump.sql', implode("\n", [
            'CREATE TABLE `orders` (', '  `id` int', ');',
            'INSERT INTO `orders` VALUES (1,NULL),(2,\'a (b),(c\\\'d\\\\\'),(3,\'it\'\'s (\\n(x);\'),(4,_binary \'(\');',
            'INSERT INTO `orders` VALUES (5,0x28);',
            'CREATE TABLE `empty``one` (', ');',
            'CREATE TABLE `with columns` (', ');',
            'INSERT INTO `with columns` (`id`, `a)b`) VALUES', '(1,\'x;\'),', '(2,\');\'),', '(-3.5e10,\'\');',
            '/*!50001 CREATE TABLE `a_view` (', 'DELIMITER ;;', 'CREATE PROCEDURE `p`()', 'BEGIN', 'INSERT INTO `orders` VALUES (9,9);', 'END ;;', 'DELIMITER ;',
            '-- Dump completed', '',
        ]));

        $counted = $this->execute(['bash', '-c', 'gzip -c "$1" > "$1.gz" && . "$0/database-contents.sh" && rows_in_dump "$1.gz"', self::SCRIPTS, $this->work . '/dump.sql']);

        $this->assertSame("orders\t5\nempty`one\t0\nwith columns\t3\n", $counted->getOutput(), $counted->getErrorOutput());
    }

    public function test_a_backup_whose_dump_lacks_the_rows_of_a_table_is_not_kept(): void
    {
        $this->stub('mysqldump', 'printf -- "CREATE TABLE \`orders\` (\n);\nCREATE TABLE \`jobs\` (\n);\n-- Dump completed\n"');

        $backup = $this->backup(['--to=' . $this->work . '/backups', '--db-only']);

        $this->assertSame(1, $backup->getExitCode());
        $this->assertStringContainsString('the dump holds no row of a table that has rows: orders.', $backup->getErrorOutput());
        $this->assertSame([], glob($this->work . '/backups/*'));
    }

    public function test_the_help_texts_stop_before_the_first_command(): void
    {
        foreach (['backup.sh', 'verify-backup.sh', 'restore-backup.sh'] as $script) {
            $help = $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/' . $script, '--help']);

            $this->assertSame(0, $help->getExitCode());
            $this->assertStringNotContainsString('set -', $help->getOutput(), $script);
            $this->assertStringContainsString('bash ', $help->getOutput(), "{$script} is run with bash from the package");
        }
    }

    // ── what the server runs, read before anything changes (m:29) ───────────────────────────────────────────

    public function test_the_reading_says_what_the_server_runs_and_nothing_secret(): void
    {
        file_put_contents($this->app . '/.env', "APP_ENV=production\nAPP_MODE=\"live\"\nAPP_KEY=base64:" . self::PASSWORD . "\n", FILE_APPEND);
        $log = $this->work . '/mysql.log';

        $read = $this->reading(['--commit=698aa1e'], ['STUB_LOG' => $log]);

        $this->assertSame(0, $read->getExitCode(), $read->getErrorOutput());
        $written = (string) file_get_contents($this->work . '/reading.json');
        $reading = json_decode($written, true);
        $this->assertSame(
            ['698aa1e', 'stated by the person who ran this script', 'MySQL', '8.0.36', 'STRICT_TRANS_TABLES,NO_ZERO_DATE', 'production', 'live', '.env', PHP_VERSION],
            array_map(static fn (string $fact): string => $reading[$fact], ['commit', 'commit_from', 'engine', 'engine_version', 'sql_mode', 'app_env', 'app_mode', 'configuration_from', 'php']),
        );
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->work . '/reading.json')), -4));
        foreach ([$written, $read->getOutput(), $read->getErrorOutput(), (string) file_get_contents($log)] as $seen) {
            $this->assertStringNotContainsString(self::PASSWORD, $seen);
        }
        $this->assertStringNotContainsString('pharmacy', str_replace($this->work, '', $written), 'not even the name of the database');
        preg_match('/--defaults-extra-file=(\S+)/', (string) file_get_contents($log), $defaults);
        $this->assertFileDoesNotExist($defaults[1], 'the file that carried the password is gone');
    }

    public function test_the_reading_knows_mariadb_and_a_cached_configuration(): void
    {
        file_put_contents($this->app . '/.env', "APP_ENV=local\nAPP_MODE=dev\n", FILE_APPEND);
        mkdir($this->app . '/bootstrap/cache', 0755, true);
        file_put_contents($this->app . '/bootstrap/cache/config.php', "<?php return ['app' => ['env' => 'production', 'mode' => 'live', 'key' => 'k']];");

        $this->assertSame(0, $this->reading(['--commit=698aa1e'], ['STUB_VERSION' => '11.4.2-MariaDB', 'STUB_COMMENT' => 'mariadb.org binary distribution'])->getExitCode());

        $reading = json_decode((string) file_get_contents($this->work . '/reading.json'), true);
        $this->assertSame(['MariaDB', 'production', 'live'], [$reading['engine'], $reading['app_env'], $reading['app_mode']], 'the cached configuration is what runs; .env is then not read');
    }

    public function test_the_commit_is_that_of_the_last_deployment_that_was_not_taken_back(): void
    {
        $this->aDeployment('20261101-100000', '2026-11-01T10:00:00+00:00', str_repeat('a', 40));
        $this->aDeployment('20261103-100000', '2026-11-03T10:00:00+00:00', str_repeat('b', 40));
        $this->aDeployment('20261105-100000', '2026-11-05T10:00:00+00:00', str_repeat('c', 40), ['rolled_back_at' => '2026-11-05T11:00:00+00:00']);
        $this->aDeployment('20261106-100000', '2026-11-06T10:00:00+00:00', str_repeat('d', 40), ['app' => '/srv/another']);

        $this->assertSame(1, $this->reading(['--commit=698aa1e'])->getExitCode(), 'a person who states another commit is not believed over the record');
        $this->assertSame(0, $this->reading([])->getExitCode());

        $this->assertSame(str_repeat('b', 40), json_decode((string) file_get_contents($this->work . '/reading.json'), true)['commit']);
    }

    public function test_no_reading_is_written_where_something_could_not_be_read(): void
    {
        $refusals = [
            'nobody says which commit' => [[], [], 'which commit'],
            'the database does not answer' => [['--commit=698aa1e'], ['STUB_DB_DOWN' => '1'], 'did not answer'],
            'a commit that is not one' => [['--commit=main'], [], 'hexadecimal'],
        ];
        foreach ($refusals as $case => [$arguments, $environment, $reason]) {
            $refused = $this->reading($arguments, $environment);

            $this->assertNotSame(0, $refused->getExitCode(), $case);
            $this->assertStringContainsString($reason, $refused->getErrorOutput(), $case);
            $this->assertFileDoesNotExist($this->work . '/reading.json', $case);
        }

        $this->aDeployment('20261101-100000', '2026-11-01T10:00:00+00:00', str_repeat('a', 40), ['complete' => false]);
        $this->assertStringContainsString('did not finish', $this->reading(['--commit=698aa1e'])->getErrorOutput());
        $this->assertNotSame(0, $this->execute(['php', self::SCRIPTS . '/server-reading.php', '--app=' . $this->app, '--out=' . $this->app . '/reading.json', '--commit=698aa1e'])->getExitCode(), 'never inside the application');
    }

    /** The reading a real engine answers, where this suite has one: the two columns and the mode are its own. */
    public function test_a_real_engine_is_read(): void
    {
        $settings = array_map(static fn (string $name): string => (string) getenv($name), ['DB_CONNECTION' => 'DB_CONNECTION', 'DB_HOST' => 'DB_HOST', 'DB_PORT' => 'DB_PORT', 'DB_SOCKET' => 'DB_SOCKET', 'DB_DATABASE' => 'DB_DATABASE', 'DB_USERNAME' => 'DB_USERNAME', 'DB_PASSWORD' => 'DB_PASSWORD']);
        if (!in_array($settings['DB_CONNECTION'], ['mysql', 'mariadb'], true) || (new Process(['mysql', '--version']))->run() !== 0) {
            $this->markTestSkipped('This run has no MySQL or MariaDB to read, or no client to ask it with.');
        }
        unlink($this->stubs . '/mysql');
        file_put_contents($this->app . '/.env', implode("\n", array_map(static fn (string $name, string $value): string => "{$name}=\"{$value}\"", array_keys($settings), array_map(static fn (string $value): string => addcslashes($value, '"\\'), $settings))));

        $read = $this->reading(['--commit=698aa1e']);

        $this->assertSame(0, $read->getExitCode(), $read->getErrorOutput());
        $reading = json_decode((string) file_get_contents($this->work . '/reading.json'), true);
        $this->assertContains($reading['engine'], ['MySQL', 'MariaDB']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+/', $reading['engine_version']);
        $this->assertSame(['production', 'live'], [$reading['app_env'], $reading['app_mode']], 'the defaults of config/app.php where .env says nothing');
    }

    /** @param list<string> $arguments @param array<string, string> $environment */
    private function reading(array $arguments, array $environment = []): Process
    {
        return $this->execute(['php', self::SCRIPTS . '/server-reading.php', '--app=' . $this->app, '--out=' . $this->work . '/reading.json', '--deployments=' . $this->work . '/deployments', ...$arguments], environment: $environment);
    }

    /** @param array<string, mixed> $record what the record says otherwise */
    private function aDeployment(string $name, string $appliedAt, string $head, array $record = []): void
    {
        $directory = $this->work . '/deployments/' . $name;
        mkdir($directory, 0755, true);
        file_put_contents($directory . '/applied.json', json_encode($record + ['app' => realpath($this->app), 'complete' => true, 'applied_at' => $appliedAt, 'files' => [], 'created_directories' => []]));
        file_put_contents($directory . '/MANIFEST.json', json_encode(['format' => 1, 'head' => $head]));
    }

    private function aDatabaseBackup(): string
    {
        $backup = $this->backup(['--to=' . $this->work . '/backups', '--db-only']);
        $this->assertSame(0, $backup->getExitCode(), $backup->getErrorOutput());

        return $this->theBackupDirectory($this->work . '/backups');
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function restore(string $directory, array $arguments, array $environment = []): Process
    {
        return $this->execute(['bash', self::SCRIPTS . '/restore-backup.sh', '--backup=' . $directory, '--app=' . $this->app, ...$arguments], environment: $environment);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     */
    private function backup(array $arguments, ?string $cwd = null, array $environment = []): Process
    {
        return $this->execute(['bash', dirname(__DIR__, 3) . '/scripts/deploy/backup.sh', '--app=' . $this->app, ...$arguments], $cwd, $environment);
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $environment
     */
    private function execute(array $command, ?string $cwd = null, array $environment = []): Process
    {
        $process = new Process($command, $cwd, ['PATH' => $this->stubs . ':' . getenv('PATH')] + $environment);
        $process->run();

        return $process;
    }

    private function stub(string $name, string $body): void
    {
        file_put_contents($this->stubs . '/' . $name, "#!/usr/bin/env bash\n" . $body . "\n");
        chmod($this->stubs . '/' . $name, 0755);
    }

    private function theBackupDirectory(string $root): string
    {
        $directories = glob($root . '/*', GLOB_ONLYDIR) ?: [];
        $this->assertCount(1, $directories, 'exactly one dated backup directory');

        return $directories[0];
    }
}

<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * No migration is created and run on live data -- the half of that a repository can actually hold to.
 *
 * Two criteria of M2-V5 asked for this and had neither: `No migration is created and run on live data` (MISSING) and
 * `No migration has run on a real database` (CODED on a handoff and a gates report). Their own words said what was absent --
 * "there is neither a guard nor a record, which is what the criterion asks" -- and the two halves are not the same kind of
 * thing. The RECORD of what somebody typed at a shell on the live server can only come from the administrator, and no test
 * will ever supply it. The GUARD is this repository's, and until 2026-12-18 nobody had written it: the measurement existed
 * as a sentence a round had read off the refs once, which is exactly the shape that goes stale without anything noticing.
 *
 * What this holds:
 *
 *  - **The programme's own automation runs no migration.** Neither workflow, the deployment script, nor a composer hook.
 *    Every database CI talks to is a service container on the runner, and no workflow passes a secret into a `DB_*`
 *    variable, so a job cannot be pointed at a real server by changing a repository secret alone.
 *  - **The application's own paths that CAN run one are named, with what triggers each.** This is the part a reading of the
 *    workflows alone would get wrong: the platform ships an admin button (`optimize_type=migrate`), a software-update flow
 *    that runs `migrate --force` after extracting an uploaded zip over the tree, an add-on publish that migrates inside a
 *    silent `catch`, and two installer paths that are in the tree but on route files `RouteServiceProvider` does not load.
 *    "No migration runs on live data" is therefore a property of what an administrator does, not of what the code forbids,
 *    and the register says so rather than leaving a reader to infer it from a green CI badge.
 *  - **The one path that refuses still refuses.** `database:refresh` wipes the whole database and only runs under
 *    `APP_MODE=demo`; the check must stay in front of the wipe.
 *
 * What this does NOT claim: that no migration has ever run on the live server. Nothing here can see that.
 */
class NothingRunsAMigrationButThePathsThisRegisterNamesTest extends TestCase
{
    private const REGISTER = 'docs/gcc/migration-run-paths.json';

    private const CHARTER = 'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md';

    private const SCANNED = ['app', 'Modules', 'database', 'routes', 'config', 'bootstrap'];

    private const WORKFLOWS = ['.github/workflows/ci.yml', '.github/workflows/ci-quick.yml'];

    private const A_REASON_NOT_A_WORD = 20;

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_every_path_that_runs_a_migration_or_wipes_the_database_is_in_the_register(): void
    {
        $found = $this->callSitesInTheTree();
        $registered = array_map(
            static fn (array $entry): string => $entry['path'] . ' => ' . $entry['command'],
            $this->register()['paths'],
        );

        sort($found);
        sort($registered);

        $this->assertSame(
            $registered,
            $found,
            "a path that runs a migration or wipes a database was added, removed or had its command changed, and "
            . self::REGISTER . " does not say so. Read the call, add or correct its entry with what TRIGGERS it and who can "
            . 'reach it, and say in the entry whether anything refuses in front of it',
        );
    }

    public function test_each_registered_path_says_what_triggers_it_and_who_can_reach_it(): void
    {
        foreach ($this->register()['paths'] as $entry) {
            foreach (['trigger', 'reached_from', 'note'] as $field) {
                $this->assertArrayHasKey($field, $entry, "the entry of `{$entry['path']}` has no `{$field}`");
                $this->assertGreaterThanOrEqual(
                    self::A_REASON_NOT_A_WORD,
                    mb_strlen((string) $entry[$field]),
                    "the `{$field}` of `{$entry['path']}` has to be a sentence, not a word: a register of what can run a "
                    . 'migration is only worth reading if each row says when it does',
                );
            }
        }
    }

    public function test_no_continuous_integration_workflow_runs_a_migration(): void
    {
        foreach (self::WORKFLOWS as $workflow) {
            $text = $this->read($workflow);

            $this->assertSame(
                0,
                preg_match_all('/artisan\s+(migrate|db:wipe)|Artisan::call\(\s*\'(migrate|db:wipe)/', $text, $found),
                "{$workflow} runs a migration or wipes a database. CI builds its schema from the migrations on a service "
                . 'container by design, but it must never be the thing that runs one against anything else; if this is a '
                . 'deliberate new job, the register and this case are what have to change, in the same commit',
            );
        }
    }

    public function test_every_database_a_workflow_talks_to_is_a_service_container_on_the_runner(): void
    {
        $hosts = [];

        foreach (self::WORKFLOWS as $workflow) {
            preg_match_all('/^\s*DB_HOST:\s*(\S+)\s*$/m', $this->read($workflow), $found);
            $hosts = [...$hosts, ...$found[1]];
        }

        $this->assertGreaterThan(0, count($hosts), 'no DB_HOST was found at all, so this case would pass vacuously');

        foreach ($hosts as $host) {
            $this->assertContains(
                $host,
                ['127.0.0.1', 'localhost', '::1'],
                "a workflow points a job's database at `{$host}`, which is not this runner. A job that can reach a real "
                . 'server is a job that can migrate one',
            );
        }
    }

    public function test_no_workflow_passes_a_secret_into_a_database_variable(): void
    {
        foreach (self::WORKFLOWS as $workflow) {
            preg_match_all('/^\s*(DB_[A-Z_]+):\s*(.+)$/m', $this->read($workflow), $found, PREG_SET_ORDER);

            foreach ($found as [, $name, $value]) {
                $this->assertStringNotContainsString(
                    'secrets.',
                    $value,
                    "{$workflow} reads `{$name}` from a repository secret, so what database CI uses is no longer "
                    . 'something this repository states. Keep the connection literal and on the runner',
                );
            }
        }
    }

    public function test_the_deployment_script_runs_no_migration_and_still_says_so(): void
    {
        $deploy = $this->read('scripts/deploy/deploy.php');

        $this->assertStringContainsString(
            'This script does not run migrations',
            $deploy,
            'the deployment script no longer promises that it runs no migrations. Either it has started running them, '
            . 'which the case below catches, or the sentence a reader relies on has been edited away',
        );

        foreach ($this->filesUnder('scripts/deploy') as $file) {
            $this->assertSame(
                0,
                preg_match('/artisan\s+(migrate|db:wipe)|Artisan::call\(\s*\'(migrate|db:wipe)/', $this->read($file)),
                "{$file} runs a migration. Applying a release and changing a schema are separate, deliberate steps, and "
                . 'the deployment script exists because the second one needs a person',
            );
        }
    }

    public function test_no_composer_script_runs_a_migration(): void
    {
        $scripts = json_decode($this->read('composer.json'), associative: true)['scripts'] ?? [];

        $this->assertNotSame([], $scripts, 'composer.json declares no scripts at all, so this case would pass vacuously');

        $this->assertStringNotContainsString(
            'migrate',
            json_encode($scripts),
            'a composer hook runs a migration, so `composer install` would change a schema. The platform documents '
            . '`php artisan migrate` as the upgrade step a person takes, and that is where it has to stay',
        );
    }

    public function test_the_one_path_that_wipes_the_database_still_refuses_outside_demo_mode(): void
    {
        $command = $this->read('app/Console/Commands/DatabaseRefresh.php');

        $refusal = mb_strpos($command, "config('app.mode') !== 'demo'");
        $wipe = mb_strpos($command, "Artisan::call('db:wipe')");

        $this->assertIsInt($refusal, 'database:refresh no longer checks APP_MODE before wiping the entire database');
        $this->assertIsInt($wipe, 'database:refresh no longer wipes, so this case and the register both need correcting');
        $this->assertLessThan(
            $wipe,
            $refusal,
            'the APP_MODE check now comes AFTER the wipe, which is the same as having no check: db:wipe on a live store '
            . 'is unrecoverable',
        );
    }

    public function test_the_charter_still_forbids_running_a_migration_on_live_data(): void
    {
        $charter = $this->read(self::CHARTER);

        $this->assertStringContainsString(
            'never run migrations on live data',
            $charter,
            'the charter no longer forbids running migrations on live data in those words. It is the written half of this '
            . 'criterion and the two rows cite it',
        );
        $this->assertStringContainsString(
            'Running migrations/backfills against real environments',
            $charter,
            'the charter no longer lists running migrations against real environments among what is not authorised',
        );
    }

    /** @return list<string> `path => command` for every call site in the tree, as the register spells them. */
    private function callSitesInTheTree(): array
    {
        $sites = [];

        foreach (self::SCANNED as $directory) {
            foreach ($this->filesUnder($directory) as $file) {
                if (!str_ends_with($file, '.php')) {
                    continue;
                }

                preg_match_all(
                    '/Artisan::call\(\s*\'(migrate|migrate:[a-z]+|db:wipe)\'(\s*,\s*\[\s*\'--force\'\s*=>\s*true)?/',
                    $this->read($file),
                    $found,
                    PREG_SET_ORDER,
                );

                foreach ($found as $call) {
                    $sites[] = $file . ' => ' . $call[1] . (($call[2] ?? '') === '' ? '' : ' --force');
                }
            }
        }

        $this->assertNotSame([], $sites, 'the scan found no call site at all: the directories it globs have moved');

        return $sites;
    }

    /** @return list<string> */
    private function filesUnder(string $directory): array
    {
        $root = $this->repositoryRoot() . '/' . $directory;

        if (!is_dir($root)) {
            return [];
        }

        $files = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $files[] = $directory . '/' . ltrim(str_replace($root, '', $file->getPathname()), '/');
            }
        }

        sort($files);

        return $files;
    }

    /** @return array{paths: list<array<string, string>>} */
    private function register(): array
    {
        $register = json_decode($this->read(self::REGISTER), associative: true);

        $this->assertIsArray($register, self::REGISTER . ' is not JSON');
        $this->assertArrayHasKey('paths', $register, self::REGISTER . ' has no `paths`');

        return $register;
    }

    private function read(string $path): string
    {
        $full = $this->repositoryRoot() . '/' . $path;

        $this->assertFileExists($full, "{$path} is not in the tree");

        return (string) file_get_contents($full);
    }
}

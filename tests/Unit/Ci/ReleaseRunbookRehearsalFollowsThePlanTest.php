<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The rehearsal of the release runbook does what the runbook says, step by step (`axis-m`:335).
 *
 * `docs/gcc/tools/rehearse_release_runbook.sh` walks section 4 (H-0 to H-8) and section 5 of SECURITY_RELEASE_PLAN.md on a copy with a
 * database of its own. It is worth something while its steps are the runbook's: a step added to the runbook and not to the script would
 * be taken for the first time on the server. So this holds the two together. The walk itself is a CI job, on both engines in use.
 */
class ReleaseRunbookRehearsalFollowsThePlanTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/rehearse_release_runbook.sh';

    /** What the runbook asks for and a copy cannot give, each with the words the log says it in. */
    private const LEFT_TO_A_PERSON = ['H-7' => 'a panel sign-in, an app or a phone', 'H-8' => "the web server'\"'\"'s own rules for uploads"];

    public function test_every_step_of_the_runbook_is_walked_in_its_order_and_the_rollback_after_them(): void
    {
        preg_match_all('/^\*\*(H-\d)\. /m', $this->section(4), $steps);
        preg_match_all("/^heading '?([^' ]+(?: [^']+)?)'? '/m", $this->tool(), $walked);

        $this->assertSame(['H-0', 'H-1', 'H-2', 'H-3', 'H-4', 'H-5', 'H-6', 'H-7', 'H-8'], $steps[1]);
        $this->assertSame(['The copy', ...$steps[1], 'Rollback', 'The last resort'], $walked[1]);
    }

    /** @return iterable<string, array{string, string, string}> a command of the runbook, the step it is in, and what the script runs for it */
    public static function commands(): iterable
    {
        yield 'the reading' => ['H-0', '"$PHP" "$READER/server-reading.php" --app="$APP" --deployments="$BACKUPS/deploy"', '"$PHP" "$READER/server-reading.php" --app="$APP" --deployments="$BACKUPS/deploy"'];
        yield 'not rolled back' => ['H-0', 'grep -c rolled_back_at', 'grep -c rolled_back_at'];
        yield 'the class map' => ['H-0', 'grep -c setClassMapAuthoritative vendor/composer/autoload_real.php', 'grep -c setClassMapAuthoritative "$APP/vendor/composer/autoload_real.php"'];
        yield 'the package' => ['H-1', '--base=698aa1e --head=$PKGCOMMIT --out="$WORK/overlay" --archive', '--base="$BASELINE" --head="$PKGCOMMIT" --out="$WORK/overlay" --archive'];
        yield 'the checksums' => ['H-2', 'sha256sum -c SHA256SUMS', 'sha256sum --quiet -c SHA256SUMS'];
        yield 'verify' => ['H-3', '"$PHP" "$SECFIX/deploy.php" verify --app="$APP" --package="$SECFIX"', '"$PHP" "$SECFIX/deploy.php" verify --app="$APP" --package="$SECFIX"'];
        yield 'the files by hand before' => ['H-3', 'manual-baseline.sha256', 'by_hand_are manual-baseline.sha256'];
        yield 'the backup' => ['H-4', 'bash "$READER/backup.sh" --app="$APP" --to="$BACKUPS/data"', 'bash "$READER/backup.sh" --app="$APP" --to="$BACKUPS/data"'];
        yield 'the backup is read' => ['H-4', 'bash "$READER/verify-backup.sh"', 'bash "$READER/verify-backup.sh" --backup="$BACKUP" --app="$APP"'];
        yield 'maintenance mode' => ['H-4', 'art down --retry=60', 'art down --retry=60'];
        yield 'the overlay' => ['H-4', 'apply --app="$APP" --package="$SECFIX" --yes --backup-dir="$BACKUPS/deploy/$STAMP-security"', 'apply --app="$APP" --package="$SECFIX" --yes --backup-dir="$BACKUPS/deploy/$STAMP-security"'];
        yield 'the files by hand' => ['H-4', 'cp -p "$APP/$f" "$MANUAL_BACKUP/$f" && cat "$SECMAN/files/$f" > "$APP/$f"', 'cp -p "$APP/$f" "$MANUAL_BACKUP/$f" && cat "$SECMAN/files/$f" > "$APP/$f"'];
        yield 'the caches' => ['H-4', 'art optimize:clear && art queue:restart && art --version', 'art optimize:clear && art queue:restart && art --version'];
        yield 'the site again' => ['H-5', 'art up', 'art up'];
        yield 'the mode' => ['H-6', "var_dump(config('app.mode'));", "var_dump(config('app.mode'));"];
        yield 'the emptied tables' => ['H-6', "whereIn('user_type', ['customer','delivery_man','seller'])->count()", "whereIn('user_type', ['customer','delivery_man','seller'])->count()"];
        yield 'the routes' => ['H-6', 'art route:list --path=barcode/sheet', 'art route:list --path=barcode/sheet'];
        yield 'the old sheet' => ['H-8', 'rm -f "$APP/storage/app/public/product/barcode.pdf"', 'rm -f "$APP/storage/app/public/product/barcode.pdf"'];
        yield 'the files back' => ['Rollback', '"$PHP" "$SECFIX/deploy.php" rollback --backup-dir="$BACKUPS/deploy/$STAMP-security"', '"$PHP" "$SECFIX/deploy.php" rollback --backup-dir="$BACKUPS/deploy/$STAMP-security"'];
        yield 'the files by hand back' => ['Rollback', 'manual-files.txt', 'restore_by_hand'];
        yield 'they are the old ones' => ['Rollback', 'manual-baseline.sha256', 'by_hand_are manual-baseline.sha256'];
        yield 'down for the way back' => ['Rollback', 'art down --retry=60', 'art down --retry=60'];
        yield 'up after it' => ['Rollback', 'art up', 'art up'];
        yield 'the database back' => ['The last resort', 'restoring that dump is the last resort', 'tools/restore-backup.sh" --backup="$BACKUP" --app="$APP" --database="$database"'];
    }

    #[DataProvider('commands')]
    public function test_a_command_of_a_step_is_run_in_that_step(string $step, string $runbook, string $script): void
    {
        $this->assertStringContainsString($runbook, $this->stepOfTheRunbook($step), "{$step} of the runbook no longer says this; change the rehearsal with it");
        $this->assertStringContainsString($script, $this->stepOfTheTool($step), "{$step} is rehearsed without it");
    }

    /** The shop the rehearsal plants was once a file `.gitignore` leaves out: it was on one machine and in no checkout, and the job stopped at its first step. */
    public function test_every_file_a_committed_tool_names_is_in_the_repository(): void
    {
        $tracked = array_flip($this->filesInGit());
        $missing = [];
        foreach (array_keys($tracked) as $tool) {
            if (preg_match('#^(docs/gcc/tools|scripts)/.*\.(sh|php|py)$|^\.github/workflows/#', (string) $tool) !== 1) {
                continue;
            }
            preg_match_all('#(?<![\w/.-])(?:docs|scripts|tests|database)/[\w./-]+\.(?:sql|json|php|sh|md|txt|py|yml|csv)\b#', (string) file_get_contents(dirname(__DIR__, 3) . '/' . $tool), $named);
            foreach (array_unique($named[0]) as $file) {
                if (!isset($tracked[$file])) {
                    $missing[] = "{$file}, named by {$tool}";
                }
            }
        }

        $this->assertArrayHasKey(self::TOOL, $tracked);
        $this->assertSame([], $missing);
    }

    public function test_the_commits_the_numbers_and_the_migrations_are_the_runbooks(): void
    {
        $section = $this->section(4);
        foreach (['BASELINE', 'TIP', 'PKGCOMMIT'] as $name) {
            $this->assertSame(1, preg_match('/^' . $name . '=([0-9a-f]{40})\b/m', $section, $commit), $name);
            $this->assertStringContainsString("\n{$name}={$commit[1]}\n", $this->tool());
        }
        preg_match('/^VERIFY_SUMMARY=\'(.+)\'$/m', $this->tool(), $summary);
        $this->assertStringContainsString("`{$summary[1]}`", $section);
        $this->assertStringContainsString('Expected: `211 files, base 698aa1e74afb43eedc37fe2a683c6aae6002b8bc, head 0969c157305e76bf56ba1353914f59c10d2b4f6d, migrations 3`', $section);
        $this->assertStringContainsString('MANIFEST_LINE="211 files, base $BASELINE, head $PKGCOMMIT, migrations 3"', $this->tool());

        preg_match_all('/--path=database\/migrations\/(\w+)\.php/', $this->stepOfTheRunbook('H-5'), $migrations);
        $this->assertCount(3, $migrations[1]);
        $this->assertStringContainsString('MIGRATIONS=(' . implode(' ', $migrations[1]) . ')', $this->tool());
        $this->assertStringContainsString('"${MIGRATIONS[@]}"', $this->stepOfTheTool('H-5'));
    }

    /** A step half of which is a person's says so in the log, or the log would read as if all of it had been done. */
    public function test_what_a_copy_cannot_show_is_written_down_as_not_rehearsed(): void
    {
        foreach (self::LEFT_TO_A_PERSON as $step => $words) {
            $this->assertMatchesRegularExpression('/^person .*' . preg_quote($words, '/') . '/m', $this->stepOfTheTool($step), $step);
        }
    }

    /** It empties and restores a database, so it takes one that is its own and holds nothing. */
    public function test_a_database_of_another_name_a_used_directory_and_no_database_are_refused(): void
    {
        $nowhere = sys_get_temp_dir() . '/a-rehearsal-that-never-starts-' . bin2hex(random_bytes(4));

        foreach ([[$nowhere, 'multivendor'], [$nowhere, ''], [$nowhere, 'rehearsal; drop'], [sys_get_temp_dir(), 'a_rehearsal']] as [$directory, $database]) {
            exec('DB_DATABASE=' . escapeshellarg($database) . ' bash ' . escapeshellarg(dirname(__DIR__, 3) . '/' . self::TOOL) . ' ' . escapeshellarg($directory) . ' 2>&1', $said, $exit);
            $this->assertSame(2, $exit, implode("\n", $said));
        }
        $this->assertDirectoryDoesNotExist($nowhere);
        $this->assertLessThan(
            strpos($this->tool(), "run 'Plant the invented shop"),
            strpos($this->tool(), "'tables in the database before'"),
            'that the database is empty is asked before anything is written to it',
        );
    }

    public function test_the_workflow_walks_it_on_both_engines_and_keeps_the_log(): void
    {
        $workflow = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/workflows/ci.yml');
        $this->assertSame(1, preg_match('/^  release-runbook-rehearsal:\n.*?(?=^  [a-z-]+:\n|^  #)/ms', $workflow, $job));

        foreach (['if: inputs.rehearse_release_stages', 'image: mysql:8.0', 'image: mariadb:11.4.2', 'bash ' . self::TOOL, 'if: always()', 'path: ${{ runner.temp }}/runbook/log'] as $line) {
            $this->assertStringContainsString($line, $job[0]);
        }
        $this->assertStringContainsString(self::TOOL, $this->section(4), 'the runbook never says that a tool walks it');
    }

    /** @return list<string> */
    private function filesInGit(): array
    {
        $listing = new Process(['git', 'ls-files', '-z'], dirname(__DIR__, 3));

        return array_values(array_filter(explode("\0", $listing->mustRun()->getOutput())));
    }

    private function stepOfTheRunbook(string $step): string
    {
        if (!str_starts_with($step, 'H-')) {
            return $this->section(5);
        }
        $this->assertSame(1, preg_match('/^\*\*' . $step . '\. .*?(?=^\*\*H-\d\. |^### |\z)/ms', $this->section(4), $found), $step);

        return $found[0];
    }

    private function stepOfTheTool(string $step): string
    {
        $this->assertSame(1, preg_match("/^heading '?" . preg_quote($step, '/') . "'? '.*?(?=^heading |\\z)/ms", $this->tool(), $found), $step);

        return $found[0];
    }

    private function section(int $number): string
    {
        $plan = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/SECURITY_RELEASE_PLAN.md');
        $this->assertSame(1, preg_match("/^## {$number}\\. .*?(?=^## )/ms", $plan, $found));

        return $found[0];
    }

    private function tool(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::TOOL);
    }
}

<?php

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/**
 * The tool that changes the live server: building the overlay from two revisions, checking it against a tree that may have
 * drifted, applying it with a backup outside the tree, merging (never overwriting) the language files the application rewrites
 * itself, and taking all of it back. Exercised end to end on a small synthetic repository and a synthetic "live" tree.
 */
class OverlayDeploymentTest extends TestCase
{
    private string $work;

    private string $repo;

    private string $live;

    private string $overlay;

    private string $backups;

    /** @var array<string, string|false> */
    private array $environment = [];

    /** @var list<string>|null how a small disk this test mounted is unmounted: the command words that come before the directory */
    private ?array $unmount = null;

    private ?string $mountedAt = null;

    private const REHEARSALS = 'database/data/migrations/rehearsals.json';

    /** @var array<string, string> the baseline files */
    private const BASE = [
        'artisan' => "<?php\n// artisan\n",
        'bootstrap/app.php' => "<?php\nreturn 'base app';\n",
        'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'base'; }\n",
        'app/Services/Unchanged.php' => "<?php\nclass Unchanged {}\n",
        'config/queue.php' => "<?php\nreturn ['retry_after' => 90];\n",
        'resources/lang/en/new-messages.php' => "<?php\n\nreturn [\n\t'old_key' => 'Old text',\n\t'edited_key' => 'Edited key',\n\t'placeholder_key' => 'Placeholder key',\n];\n",
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if ((new Process(['git', '--version']))->run() !== 0) {
            $this->markTestSkipped('git is not available.');
        }

        $this->work = sys_get_temp_dir() . '/overlay-test-' . bin2hex(random_bytes(4));
        $this->repo = $this->work . '/repo';
        $this->live = $this->work . '/live/app';
        $this->overlay = $this->work . '/overlay';
        $this->backups = $this->work . '/live/backups';
        mkdir($this->repo, 0755, true);
        mkdir($this->live, 0755, true);

        // The developer's own git configuration (signing, hooks) must not decide whether these tests pass.
        foreach (['GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_CONFIG_NOSYSTEM' => '1'] as $name => $value) {
            $this->environment[$name] = getenv($name);
            putenv("{$name}={$value}");
        }
        $this->git(['init', '-q', '-b', 'main']);
        foreach ([['user.email', 'test@example.test'], ['user.name', 'Test'], ['commit.gpgsign', 'false'], ['core.hooksPath', '/dev/null']] as [$key, $value]) {
            $this->git(['config', $key, $value]);
        }
        $this->commit(self::BASE + [self::REHEARSALS => '{"rehearsals":[{"migration":"2026_11_05_100000_create_thing","result":"passed"}]}'], 'base');
        foreach (self::BASE as $path => $content) {
            $this->put($this->live . '/' . $path, $content);
        }
    }

    protected function tearDown(): void
    {
        if ($this->mountedAt !== null && (new Process([...$this->unmount, $this->mountedAt]))->run() !== 0) {
            (new Process([...$this->unmount, '-l', $this->mountedAt]))->run();
        }
        (new Process(['rm', '-rf', $this->work]))->run();
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
        parent::tearDown();
    }

    // ── building ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_the_overlay_holds_exactly_the_added_and_modified_files_that_run_on_the_server(): void
    {
        $this->release();

        $manifest = $this->manifest();
        $byPath = array_column($manifest['files'], null, 'path');

        $this->assertSame(['app/Services/Fulfillment/New.php', 'app/Utils/OrderManager.php', 'database/migrations/2026_11_05_100000_create_thing.php', 'resources/lang/en/new-messages.php'], array_keys($byPath));
        $this->assertSame('M', $byPath['app/Utils/OrderManager.php']['status']);
        $this->assertSame(hash('sha256', self::BASE['app/Utils/OrderManager.php']), $byPath['app/Utils/OrderManager.php']['base_sha256'], 'the baseline checksum is what the live file is compared with');
        $this->assertSame('A', $byPath['app/Services/Fulfillment/New.php']['status']);
        $this->assertArrayNotHasKey('base_sha256', $byPath['app/Services/Fulfillment/New.php']);
        $this->assertSame('merge_language_keys', $byPath['resources/lang/en/new-messages.php']['strategy']);
        $this->assertSame('replace', $byPath['app/Utils/OrderManager.php']['strategy']);
        $this->assertSame(['database/migrations/2026_11_05_100000_create_thing.php'], $manifest['migrations']);
        $this->assertFileDoesNotExist($this->overlay . '/files/docs/guide.md', 'documentation is not deployed');
        $this->assertFileDoesNotExist($this->overlay . '/files/tests/ThingTest.php', 'tests are not deployed');
        $this->assertFileExists($this->overlay . '/deploy.php');
        $this->assertFileExists($this->overlay . '/SHA256SUMS');
    }

    public function test_the_package_keeps_each_modified_files_baseline_and_the_backup_tools_apart_from_what_is_installed(): void
    {
        $this->release();

        $this->assertSame(self::BASE['app/Utils/OrderManager.php'], file_get_contents($this->overlay . '/base/app/Utils/OrderManager.php'), 'what the server changed can be seen against this');
        $this->assertFileDoesNotExist($this->overlay . '/base/app/Services/Fulfillment/New.php', 'a file the release adds has no baseline');
        $sums = (string) file_get_contents($this->overlay . '/SHA256SUMS');
        foreach (['backup.sh', 'verify-backup.sh', 'restore-backup.sh', 'database-contents.sh', 'mysql-defaults.php'] as $tool) {
            $this->assertFileEquals(dirname(__DIR__, 3) . '/scripts/deploy/' . $tool, $this->overlay . '/tools/' . $tool);
            $this->assertStringContainsString('  tools/' . $tool, $sums);
        }
        $this->assertStringContainsString('  base/app/Utils/OrderManager.php', $sums);
        $installed = array_column($this->manifest()['files'], 'path');
        $this->assertSame([], array_values(array_filter($installed, static fn (string $path): bool => str_starts_with($path, 'tools/') || str_starts_with($path, 'base/'))), 'neither is ever installed');
    }

    public function test_the_difference_a_hotfix_made_can_be_read_against_the_packaged_baseline(): void
    {
        $this->release();
        $this->put($this->live . '/app/Utils/OrderManager.php', "<?php\nfunction order() { return 'hotfixed on the server'; }\n");

        $diff = new Process(['diff', '-u', $this->overlay . '/base/app/Utils/OrderManager.php', $this->live . '/app/Utils/OrderManager.php']);
        $diff->run();

        $this->assertSame(1, $diff->getExitCode());
        $this->assertStringContainsString("-function order() { return 'base'; }", $diff->getOutput());
        $this->assertStringContainsString("+function order() { return 'hotfixed on the server'; }", $diff->getOutput(), 'only what the server changed, not the release\'s own changes');
    }

    public function test_a_file_named_by_exclude_stays_out_of_the_package_and_the_manifest_says_so(): void
    {
        $this->release(build: ['--exclude=app/Services/Fulfillment/New.php', '--exclude=/resources/lang/en/new-messages.php']);

        $manifest = $this->manifest();
        $this->assertSame(['app/Utils/OrderManager.php', 'database/migrations/2026_11_05_100000_create_thing.php'], array_column($manifest['files'], 'path'));
        $this->assertSame(['app/Services/Fulfillment/New.php', 'resources/lang/en/new-messages.php'], $manifest['excluded']);
        $this->assertFileDoesNotExist($this->overlay . '/files/app/Services/Fulfillment/New.php');
        $this->assertFileDoesNotExist($this->overlay . '/files/resources/lang/en/new-messages.php');
        $verify = $this->deploy('verify');
        $this->assertSame(0, $verify->getExitCode(), $verify->getOutput() . $verify->getErrorOutput());
    }

    public function test_the_data_files_whose_licence_is_not_settled_never_go_into_a_package(): void
    {
        $this->release(['database/data/address/cities.json' => '{"cities": []}', 'database/data/address/regions.json' => '{"regions": []}', 'database/data/address/aliases.json' => '{"aliases": []}']);

        $manifest = $this->manifest();
        $this->assertSame(['database/data/address/cities.json', 'database/data/address/regions.json'], $manifest['excluded']);
        $this->assertContains('database/data/address/aliases.json', array_column($manifest['files'], 'path'), 'the curated spellings are ours and ship');
        $this->assertFileDoesNotExist($this->overlay . '/files/database/data/address/cities.json');
        $this->assertFileDoesNotExist($this->overlay . '/files/database/data/address/regions.json');
    }

    public function test_a_package_built_without_an_exclusion_has_no_excluded_list(): void
    {
        $this->release();

        $this->assertArrayNotHasKey('excluded', $this->manifest());
    }

    public function test_an_exclusion_that_names_a_file_the_release_does_not_ship_builds_nothing(): void
    {
        $this->commit(['app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n"], 'release');

        $build = $this->build(['--exclude=app/Utils/OrderManagerr.php']);

        $this->assertSame(1, $build->getExitCode());
        $this->assertStringContainsString('--exclude names a file the release does not ship: app/Utils/OrderManagerr.php', $build->getErrorOutput());
        $this->assertFileDoesNotExist($this->overlay . '/MANIFEST.json');
    }

    public function test_a_build_into_a_directory_that_already_holds_files_is_refused(): void
    {
        $this->release();
        $sums = (string) file_get_contents($this->overlay . '/SHA256SUMS');
        file_put_contents($this->overlay . '/files/app/Stale.php', "<?php\n");

        $again = $this->build();

        $this->assertSame(1, $again->getExitCode());
        $this->assertStringContainsString('already holds files', $again->getErrorOutput());
        $this->assertSame($sums, file_get_contents($this->overlay . '/SHA256SUMS'), 'nothing of the earlier package was touched either');
    }

    public function test_a_symbolic_link_or_a_change_of_file_mode_alone_is_refused_rather_than_installed_wrongly(): void
    {
        symlink('../../etc/passwd', $this->repo . '/app/Link.php');
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', 'a link']);
        $link = $this->build();

        $this->assertSame(1, $link->getExitCode());
        $this->assertStringContainsString('app/Link.php is a symbolic link', $link->getErrorOutput());

        $this->git(['reset', '-q', '--hard', 'HEAD~1']);
        chmod($this->repo . '/app/Utils/OrderManager.php', 0755);
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', 'a mode']);
        $mode = $this->build();

        $this->assertSame(1, $mode->getExitCode());
        $this->assertStringContainsString('app/Utils/OrderManager.php changes only its file mode', $mode->getErrorOutput());
    }

    public function test_a_file_that_changes_its_mode_and_its_content_is_refused_because_the_server_would_keep_the_old_mode(): void
    {
        file_put_contents($this->repo . '/app/Utils/OrderManager.php', "<?php\nfunction order() { return 'changed and made executable'; }\n");
        chmod($this->repo . '/app/Utils/OrderManager.php', 0755);
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', 'content and mode']);

        $build = $this->build();

        $this->assertSame(1, $build->getExitCode());
        $this->assertStringContainsString('app/Utils/OrderManager.php changes its file mode as well as its content', $build->getErrorOutput());
        $this->assertFileDoesNotExist($this->overlay . '/MANIFEST.json');
    }

    public function test_a_file_name_a_checksum_list_cannot_carry_is_refused(): void
    {
        $this->commit(["app/odd\nname.php" => "<?php\n", 'app/back\\slash.php' => "<?php\n"], 'odd names');

        $build = $this->build();

        $this->assertSame(1, $build->getExitCode());
        $this->assertStringContainsString('has a control character or a backslash in its name', $build->getErrorOutput());
        $this->assertSame(2, substr_count($build->getErrorOutput(), 'has a control character or a backslash'), 'both names are reported');
    }

    public function test_a_package_never_carries_scripts_that_differ_from_the_ones_in_the_release(): void
    {
        $scripts = dirname(__DIR__, 3) . '/scripts/deploy';
        $this->commit(['scripts/deploy/deploy.php' => "<?php\n// a different deploy.php, committed with the release\n", 'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n"], 'release with its own deploy.php');

        $different = $this->build();

        $this->assertSame(1, $different->getExitCode());
        $this->assertStringContainsString('would carry deploy.php from the checkout this builder runs from', $different->getErrorOutput());
        $this->assertFileDoesNotExist($this->overlay . '/deploy.php');

        $this->commit(['scripts/deploy/deploy.php' => (string) file_get_contents($scripts . '/deploy.php'), 'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'second release'; }\n"], 'the same deploy.php');
        $same = $this->build();

        $this->assertSame(0, $same->getExitCode(), $same->getErrorOutput());
    }

    public function test_a_checkout_with_windows_line_endings_is_told_so_and_not_asked_to_check_out_what_it_already_has(): void
    {
        $scripts = dirname(__DIR__, 3) . '/scripts/deploy';
        $builder = $this->work . '/crlf-builder';
        mkdir($builder);
        foreach (glob($scripts . '/*') ?: [] as $file) {
            $content = (string) file_get_contents($file);
            file_put_contents($builder . '/' . basename($file), in_array(basename($file), ['deploy.php', 'backup.sh'], true) ? str_replace("\n", "\r\n", $content) : $content);
        }
        $this->commit(['scripts/deploy/deploy.php' => (string) file_get_contents($scripts . '/deploy.php'), 'scripts/deploy/backup.sh' => (string) file_get_contents($scripts . '/backup.sh'), 'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n"], 'release');

        $build = new Process(['php', $builder . '/build-overlay.php', '--repo=' . $this->repo, '--base=HEAD~1', '--head=HEAD', '--out=' . $this->overlay]);
        $build->run();

        $this->assertSame(1, $build->getExitCode(), $build->getErrorOutput());
        $this->assertStringContainsString('deploy.php, backup.sh in this checkout have Windows line endings', $build->getErrorOutput());
        $this->assertStringNotContainsString('Check out', $build->getErrorOutput());
        $this->assertFileDoesNotExist($this->overlay . '/deploy.php');
    }

    public function test_the_archive_comes_with_the_checksum_to_check_the_download_against(): void
    {
        if (!class_exists(\PharData::class)) {
            $this->markTestSkipped('The phar extension is not available.');
        }
        $this->release(archive: true);

        $check = new Process(['sha256sum', '-c', 'overlay.tar.gz.sha256'], $this->work);
        $check->run();

        $this->assertSame(0, $check->getExitCode(), $check->getOutput() . $check->getErrorOutput());
        $this->assertStringContainsString('overlay.tar.gz: OK', $check->getOutput());
    }

    /** @return array<string, array{array<string, string|null>, string}> */
    public static function releasesAnOverlayCannotDeploy(): array
    {
        return [
            'a deleted file' => [['app/Services/Unchanged.php' => null], 'is deleted by the release'],
            'a changed dependency list' => [['composer.json' => '{"require": {}}'], 'needs `composer install`'],
            // These two were refused OUTRIGHT until the tool learned to carry them, and the old expectations ('outside app, bootstrap,
            // ...' and 'Deploy it by hand') were right while an overlay could not install a module or a public asset at all. It can now,
            // with `--outside`, so the refusal is no longer "never" but "not until somebody says so" -- and that is still a refusal, which
            // is what this case is here to hold: a release that quietly starts writing to the document root must not install itself.
            'a changed public asset nobody said to carry' => [['public/js/app.js' => 'x'], 'Add --outside=public'],
            'a changed module nobody said to carry' => [['Modules/Gateways/x.php' => '<?php'], 'Add --outside=Modules'],
            'a file outside every directory an overlay may carry' => [['storage/app/thing.txt' => 'x'], 'Deploy it by hand'],
        ];
    }

    /** @dataProvider releasesAnOverlayCannotDeploy */
    #[\PHPUnit\Framework\Attributes\DataProvider('releasesAnOverlayCannotDeploy')]
    public function test_a_release_an_overlay_cannot_deploy_is_refused_by_name(array $changes, string $reason): void
    {
        $this->commit($changes, 'release');

        $process = $this->build();

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString($reason, $process->getErrorOutput());
        $this->assertFileDoesNotExist($this->overlay . '/MANIFEST.json', 'nothing is produced for a release that cannot be deployed');
    }


    // ── --check-only: what ONE change asks of a deployment ──────────────────────────────────────────────────────

    /**
     * The question a package built against the deployed commit cannot answer. That package reports how far the server is behind --
     * on this repository, 37 standing items that belong to no pull request -- so a reader learns nothing about the change in front
     * of them, and learns to skip the report. This mode asks the change's own diff instead, with the same examination.
     */
    public function test_a_change_whose_every_file_an_overlay_deploys_is_reported_as_nothing_to_do(): void
    {
        $this->commit(['app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n"], 'release');

        $check = $this->checkOnly();

        $this->assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        $this->assertStringContainsString('1 file(s) an overlay deploys as it is', $check->getOutput());
        $this->assertStringContainsString('Nothing in this change is beyond what an overlay can deploy.', $check->getOutput());
    }

    /**
     * The case that decides whether this check is worth having: on this repository most pull requests are documentation and tests,
     * and a check that calls those a problem is one more red square nobody reads. A release build refuses this very diff ('the
     * release changes no file that runs on the server'), because a release of nothing is a mistake; a pull request of nothing that
     * runs is an ordinary pull request.
     *
     * The developer's own tooling is the same case and was read as the opposite one: on 2026-12-12 this check told pull request
     * 228 to deploy `graphify-out/GRAPH_REPORT.md` and `.graphifyignore` 'by hand, deliberately', which is advice about a
     * knowledge graph no route, command or view can reach. Both now sit in DEV_ONLY beside `.claude/` and are asserted here, so
     * the list is kept by the rule its docblock states rather than by whichever paths somebody happened to think of.
     */
    public function test_a_change_of_only_documentation_and_tests_is_not_a_finding(): void
    {
        $this->commit([
            'docs/guide.md' => '# guide',
            'tests/ThingTest.php' => "<?php\n",
            'CLAUDE.md' => '# rules',
            '.graphifyignore' => "public/assets/\n",
            'graphify-out/GRAPH_REPORT.md' => '# the map of this repository',
            'graphify-out/.graphify_labels.json' => '{"0": "a community name"}',
        ], 'docs, tests and the developer\'s own tooling');

        $check = $this->checkOnly();
        $build = $this->build();

        $this->assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        $this->assertStringContainsString('0 file(s) an overlay deploys as it is', $check->getOutput());
        $this->assertSame(1, $build->getExitCode(), 'a release of nothing that runs is still refused');
        $this->assertStringContainsString('changes no file that runs on the server', $build->getErrorOutput());
    }

    /** @return array<string, array{array<string, string|null>, string}> */
    public static function changesAnOverlayCannotDeployAtAll(): array
    {
        return [
            'a deleted file' => [['app/Services/Unchanged.php' => null], 'is deleted by the release'],
            'a changed dependency list' => [['composer.json' => '{"require": {}}'], 'needs `composer install`'],
            'a file outside every directory an overlay may carry' => [['files.txt' => "one\ntwo\n"], 'Deploy it by hand'],
            'the web server configuration' => [['.htaccess' => "# rules\n"], 'Deploy it by hand'],
        ];
    }

    /**
     * @param array<string, string|null> $changes
     * @dataProvider changesAnOverlayCannotDeployAtAll
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('changesAnOverlayCannotDeployAtAll')]
    public function test_what_an_overlay_cannot_deploy_at_all_is_a_finding_against_the_change(array $changes, string $reason): void
    {
        $this->commit($changes, 'release');

        $check = $this->checkOnly();

        $this->assertSame(1, $check->getExitCode());
        $this->assertStringContainsString($reason, $check->getErrorOutput());
        $this->assertStringContainsString('1 it cannot deploy', $check->getOutput());
    }

    /**
     * The real case this was built for, and the reason the sentence had to move: a stray `files.txt` committed by accident sat in ten
     * branches' packages reading as one more standing item, and the ten commits that removed it DELETE a path outside the application
     * directories -- which satisfies both the 'outside every directory' branch and the deletion branch. Only the second sentence is
     * true of it, and a reader told that a removal 'changes' a file has been told the wrong thing.
     */
    public function test_a_deleted_file_outside_the_application_directories_is_named_as_a_deletion_not_as_a_change(): void
    {
        $this->commit(['files.txt' => "a scratch list\n"], 'the accident');
        $this->commit(['files.txt' => null, 'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n"], 'the removal');

        $check = $this->checkOnly();

        $this->assertSame(1, $check->getExitCode(), 'an overlay still cannot do it, so it is still a finding');
        $this->assertStringContainsString('files.txt is deleted by the release', $check->getErrorOutput());
        $this->assertStringNotContainsString('files.txt changes', $check->getErrorOutput());
    }

    /**
     * `Modules/` and `public/` are the other news, and they are not a defect in the change: an overlay carries them as soon as the
     * person building the package names them, which is a thing release day must do and a reviewer should know is coming. Reporting
     * them as a failure would re-make the problem this check exists to remove, so they are printed and the exit code stays 0 --
     * while a release build of the same diff still refuses until somebody has looked.
     */
    public function test_a_change_under_modules_or_public_is_what_release_day_must_carry_deliberately_not_a_finding(): void
    {
        $this->commit([
            'Modules/Gateways/Config/config.php' => "<?php\nreturn [];\n",
            'public/assets/app.js' => "// app\n",
            'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n",
        ], 'release');

        $check = $this->checkOnly();
        $build = $this->build();

        $this->assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        $this->assertStringContainsString('2 a build must be told to carry with --outside', $check->getOutput());
        $this->assertStringContainsString('Modules/Gateways/Config/config.php is outside the application directories', $check->getOutput());
        $this->assertStringContainsString('public/assets/app.js is outside the application directories', $check->getOutput());
        $this->assertSame(1, $build->getExitCode(), 'a release still refuses both until --outside names them');
        $this->assertStringContainsString('Add --outside=Modules', $build->getErrorOutput());
    }

    /**
     * The diff starts where the change diverged, not at the branch tip it is aimed at. A target branch that has moved on since the
     * change branched has files the change simply never saw, and a two-point diff calls those deletions -- so without the merge-base
     * the check would report, as this change's doing, work somebody else did after it branched. That is the failure mode of the
     * baseline report in miniature, and it would discredit this check the same way.
     */
    public function test_the_target_branch_moving_on_is_not_this_changes_doing(): void
    {
        $this->git(['checkout', '-q', '-b', 'change']);
        $this->commit(['app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'the change'; }\n"], 'the change');
        $this->git(['checkout', '-q', 'main']);
        $this->commit(['app/Services/AddedOnMainAfterwards.php' => "<?php\nclass AddedOnMainAfterwards {}\n", '.htaccess' => "# added on main\n"], 'main moves on');

        $check = $this->checkOnly(base: 'main', head: 'change');

        $this->assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        $this->assertStringContainsString('1 file(s) an overlay deploys as it is', $check->getOutput());
        $this->assertStringNotContainsString('AddedOnMainAfterwards', $check->getOutput() . $check->getErrorOutput());
        $this->assertStringNotContainsString('.htaccess', $check->getOutput() . $check->getErrorOutput());
    }

    public function test_the_check_writes_nothing_and_needs_nowhere_to_write_it(): void
    {
        $this->commit(['app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n"], 'release');

        $check = $this->checkOnly();
        $status = new Process(['git', '-C', $this->repo, 'status', '--porcelain']);
        $status->mustRun();

        $this->assertSame(0, $check->getExitCode(), $check->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->overlay, '--check-only takes no --out and produces no package');
        $this->assertSame('', $status->getOutput(), 'the checkout it read is left exactly as it was');
    }

    /**
     * `--outside` and `--exclude` are a person saying they have read a particular change, and `--out`/`--archive` build something.
     * This mode asks what the change needs BEFORE any of that, so a flag that would quietly answer the release-day question instead
     * is refused rather than ignored: a check whose answer depends on a flag CI happens to pass is not a check.
     */
    public function test_the_release_flags_are_refused_rather_than_ignored(): void
    {
        $this->commit(['Modules/Gateways/Config/config.php' => "<?php\nreturn [];\n"], 'release');

        foreach (['--outside=Modules', '--exclude=Modules/Gateways/Config/config.php', '--archive', '--out=' . $this->overlay] as $flag) {
            $refused = $this->checkOnly(extra: [$flag]);

            $this->assertSame(2, $refused->getExitCode(), "{$flag} is refused");
            $this->assertStringContainsString('asks what a change needs before anybody has read it', $refused->getErrorOutput());
            $this->assertStringContainsString(explode('=', $flag)[0], $refused->getErrorOutput());
        }
    }

    // ── the files outside the application directories (M1-11) ───────────────────────────────────────────────────

    /**
     * The 17 files of the security release that went by a shell loop and two sha256 lists -- the one step of a deployment with no verify
     * and no rollback, where a mistyped path was undetectable and unrecoverable. They are part of the package now, and the flag is what
     * says a person read what the release does there.
     */
    private function releaseWithFilesOutsideTheApplication(array $build = ['--outside=Modules', '--outside=public']): void
    {
        $this->put($this->live . '/Modules/Gateways/Config/config.php', "<?php
return ['live' => false];
");
        $this->commit(['Modules/Gateways/Config/config.php' => "<?php
return ['live' => false];
"], 'the module as the server has it');
        $this->release([
            'Modules/Gateways/Config/config.php' => "<?php
return ['live' => true];
",
            'public/css/theme.css' => ".brand { color: red }\n",
        ], build: $build);
    }

    public function test_a_module_or_a_public_file_is_carried_only_when_outside_names_it_and_the_manifest_says_which(): void
    {
        $this->releaseWithFilesOutsideTheApplication();

        $manifest = $this->manifest();
        $byPath = array_column($manifest['files'], null, 'path');

        $this->assertSame(['Modules/Gateways/Config/config.php', 'public/css/theme.css'], $manifest['outside']);
        $this->assertTrue($byPath['Modules/Gateways/Config/config.php']['outside']);
        $this->assertTrue($byPath['public/css/theme.css']['outside']);
        $this->assertArrayNotHasKey('outside', $byPath['app/Utils/OrderManager.php'], 'a file of the application directories is not marked');
        $this->assertSame('M', $byPath['Modules/Gateways/Config/config.php']['status']);
        $this->assertSame(hash('sha256', "<?php\nreturn ['live' => false];\n"), $byPath['Modules/Gateways/Config/config.php']['base_sha256'], 'checked against the baseline like everything else');
        $this->assertSame("<?php\nreturn ['live' => false];\n", file_get_contents($this->overlay . '/base/Modules/Gateways/Config/config.php'), 'and its baseline is in the package to read a hotfix against');
    }

    public function test_an_outside_flag_that_names_nothing_the_release_changes_builds_nothing(): void
    {
        $this->put($this->live . '/Modules/Gateways/Config/config.php', "<?php\nreturn ['live' => false];\n");
        $this->commit(['Modules/Gateways/Config/config.php' => "<?php\nreturn ['live' => false];\n"], 'the module as the server has it');
        $this->commit([
            'Modules/Gateways/Config/config.php' => "<?php\nreturn ['live' => true];\n",
            'public/css/theme.css' => '.brand { color: red }',
        ], 'release');

        $process = $this->build(['--outside=Modules', '--outside=public', '--outside=public/js/typo.js']);

        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('--outside names something the release does not change', $process->getErrorOutput());
        $this->assertStringContainsString('public/js/typo.js', $process->getErrorOutput());
    }

    public function test_naming_one_file_carries_that_file_and_refuses_the_rest_of_its_directory(): void
    {
        $this->put($this->live . '/Modules/Gateways/Config/config.php', "<?php
return ['live' => false];
");
        $this->commit(['Modules/Gateways/Config/config.php' => "<?php
return ['live' => false];
"], 'the module as the server has it');
        $this->commit([
            'Modules/Gateways/Config/config.php' => "<?php
return ['live' => true];
",
            'public/css/theme.css' => '.brand { color: red }',
        ], 'release');

        $process = $this->build(['--outside=Modules/Gateways/Config/config.php']);

        $this->assertSame(1, $process->getExitCode(), 'the public file was not named, so the build stops');
        $this->assertStringContainsString('Add --outside=public', $process->getErrorOutput());
        $this->assertStringNotContainsString('Modules/Gateways/Config/config.php is outside', $process->getErrorOutput(), 'the one that was named is not complained about');
    }

    public function test_the_tool_says_which_files_it_would_write_outside_the_application_before_anything_is_applied(): void
    {
        $this->releaseWithFilesOutsideTheApplication();

        $verify = $this->deploy('verify');

        $this->assertSame(0, $verify->getExitCode(), $verify->getOutput() . $verify->getErrorOutput());
        $this->assertStringContainsString('Outside the application directories (Modules, public): Modules/Gateways/Config/config.php, public/css/theme.css', $verify->getOutput());
    }

    public function test_a_module_file_the_server_changed_since_the_release_was_built_stops_the_deployment(): void
    {
        $this->releaseWithFilesOutsideTheApplication();
        $this->put($this->live . '/Modules/Gateways/Config/config.php', "<?php
return ['live' => false, 'hotfixed' => true];
");

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(1, $apply->getExitCode());
        $this->assertStringContainsString('DRIFT', $apply->getOutput());
        $this->assertStringContainsString('Modules/Gateways/Config/config.php', $apply->getOutput());
        $this->assertStringContainsString("'hotfixed' => true", (string) file_get_contents($this->live . '/Modules/Gateways/Config/config.php'), 'nothing was written');
        $this->assertFileDoesNotExist($this->live . '/public/css/theme.css');
    }

    public function test_the_files_outside_the_application_are_applied_and_a_rollback_puts_them_back_exactly(): void
    {
        $this->releaseWithFilesOutsideTheApplication();
        $before = $this->treeHash($this->live);

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(0, $apply->getExitCode(), $apply->getOutput() . $apply->getErrorOutput());
        $this->assertSame("<?php\nreturn ['live' => true];\n", file_get_contents($this->live . '/Modules/Gateways/Config/config.php'));
        $this->assertSame('.brand { color: red }' . "\n", file_get_contents($this->live . '/public/css/theme.css'));

        $rollback = $this->deploy('rollback', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput() . $rollback->getErrorOutput());
        $this->assertSame($before, $this->treeHash($this->live), 'the module file is back and the public file the release added is gone');
        $this->assertFileDoesNotExist($this->live . '/public/css/theme.css');
        $this->assertFileDoesNotExist($this->live . '/public', 'the directory the deployment created is gone too');
    }

    public function test_a_rollback_refuses_to_destroy_a_module_file_that_was_changed_after_the_deployment(): void
    {
        $this->releaseWithFilesOutsideTheApplication();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->put($this->live . '/Modules/Gateways/Config/config.php', "<?php
return ['live' => true, 'and then someone edited it' => true];
");

        $rollback = $this->deploy('rollback', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(1, $rollback->getExitCode());
        $this->assertStringContainsString('Modules/Gateways/Config/config.php', $rollback->getOutput() . $rollback->getErrorOutput());
        $this->assertStringContainsString('and then someone edited it', (string) file_get_contents($this->live . '/Modules/Gateways/Config/config.php'), 'what a person wrote after the deployment is not thrown away');
    }

    // ── verifying ────────────────────────────────────────────────────────────────────────────────────────────

    public function test_a_tree_identical_to_the_baseline_can_be_deployed(): void
    {
        $this->release();

        $report = $this->verify();

        $this->assertTrue($report['ok']);
        $this->assertSame(['CLEAN' => 1, 'MERGE' => 1, 'NEW' => 2], $report['counts']);
    }

    public function test_a_file_that_drifted_from_the_baseline_stops_the_deployment_and_changes_nothing(): void
    {
        $this->release();
        $this->put($this->live . '/app/Utils/OrderManager.php', "<?php\nfunction order() { return 'hotfixed on the server'; }\n");
        $before = $this->treeHash($this->live);

        $verify = $this->deploy('verify', ['--json']);
        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $report = json_decode($verify->getOutput(), true);
        $this->assertSame(1, $verify->getExitCode());
        $this->assertFalse($report['ok']);
        $this->assertCount(1, $report['problems']);
        $this->assertStringStartsWith('app/Utils/OrderManager.php: DRIFTED. Differs from the baseline the release was built against (a hotfix or a runtime rewrite).', $report['problems'][0]);
        $this->assertStringContainsString('diff -u ' . $this->overlay . '/base/app/Utils/OrderManager.php ' . $this->live . '/app/Utils/OrderManager.php', $report['problems'][0], 'the person is told how to see what the server changed');
        $this->assertSame(1, $apply->getExitCode());
        $this->assertStringContainsString('Refusing to apply', $apply->getOutput());
        $this->assertSame($before, $this->treeHash($this->live), 'a refused deployment writes nothing');
        $this->assertDirectoryDoesNotExist($this->backups);
    }

    public function test_a_person_can_accept_a_drifted_file_by_name_and_the_live_version_is_backed_up(): void
    {
        $this->release();
        $hotfix = "<?php\nfunction order() { return 'hotfixed on the server'; }\n";
        $this->put($this->live . '/app/Utils/OrderManager.php', $hotfix);

        $apply = $this->deploy('apply', ['--yes', '--accept-drift=app/Utils/OrderManager.php', '--backup-dir=' . $this->backups]);

        $this->assertSame(0, $apply->getExitCode(), $apply->getOutput());
        $this->assertStringContainsString("'release'", (string) file_get_contents($this->live . '/app/Utils/OrderManager.php'));
        $this->assertSame($hotfix, file_get_contents($this->backups . '/files/app/Utils/OrderManager.php'), 'what was on the server is kept');
    }

    public function test_a_file_missing_from_the_server_means_this_is_not_the_code_the_release_was_built_against(): void
    {
        $this->release();
        unlink($this->live . '/app/Utils/OrderManager.php');

        $report = $this->verify(expect: 1);

        $this->assertStringContainsString('app/Utils/OrderManager.php: MISSING', $report['problems'][0]);
    }

    public function test_a_new_file_that_already_exists_with_other_content_is_a_conflict(): void
    {
        $this->release();
        $this->put($this->live . '/app/Services/Fulfillment/New.php', "<?php\n// something else\n");

        $report = $this->verify(expect: 1);

        $this->assertStringContainsString('app/Services/Fulfillment/New.php: CONFLICT', $report['problems'][0]);
    }

    public function test_a_damaged_upload_is_detected_before_anything_is_looked_at(): void
    {
        $this->release();
        file_put_contents($this->overlay . '/files/app/Services/Fulfillment/New.php', "<?php\n// truncated");

        $process = $this->deploy('verify');

        $this->assertSame(2, $process->getExitCode());
        $this->assertStringContainsString('The package is damaged', $process->getOutput());
    }

    public function test_a_package_cannot_name_a_path_it_may_not_touch(): void
    {
        $this->release();
        $genuine = $this->manifest();
        // `public/index.php` is in this list on purpose, and stays in it now that a package CAN carry a public file: the widening belongs
        // to the manifest's own `outside` flag, which the builder writes only for a file `--outside` named, so an entry that merely names a
        // path under the document root is refused exactly as it was before.
        foreach (['../outside.php', '.env', 'storage/logs/laravel.log', 'vendor/autoload.php', '/etc/passwd', 'public/index.php', 'Modules/Gateways/x.php', 'app/../.env'] as $path) {
            $manifest = $genuine;
            $manifest['files'][] = ['path' => $path, 'status' => 'A', 'strategy' => 'replace', 'mode' => '0644', 'new_sha256' => str_repeat('0', 64)];
            $this->writeManifest($manifest);

            $process = $this->deploy('verify');

            $this->assertSame(2, $process->getExitCode(), $path);
            $this->assertStringContainsString("may not touch: '{$path}'", $process->getOutput(), $path);
        }
    }

    public function test_it_will_not_write_through_a_symbolic_link(): void
    {
        $this->release();
        unlink($this->live . '/app/Utils/OrderManager.php');
        file_put_contents($this->work . '/elsewhere.php', "<?php\n");
        symlink($this->work . '/elsewhere.php', $this->live . '/app/Utils/OrderManager.php');

        $report = $this->verify(expect: 1);

        $this->assertStringContainsString('SYMLINK', $report['problems'][0]);
    }

    // ── applying ─────────────────────────────────────────────────────────────────────────────────────────────

    public function test_a_plain_apply_is_a_dry_run(): void
    {
        $this->release();
        $before = $this->treeHash($this->live);

        $process = $this->deploy('apply');

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString('Dry run: nothing was changed', $process->getOutput());
        $this->assertSame($before, $this->treeHash($this->live));
    }

    public function test_applying_replaces_adds_and_merges_and_backs_up_outside_the_tree(): void
    {
        $this->release();

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(0, $apply->getExitCode(), $apply->getOutput());
        $this->assertStringContainsString("'release'", (string) file_get_contents($this->live . '/app/Utils/OrderManager.php'));
        $this->assertFileExists($this->live . '/app/Services/Fulfillment/New.php');
        $this->assertFileExists($this->live . '/database/migrations/2026_11_05_100000_create_thing.php');
        $this->assertSame(self::BASE['app/Utils/OrderManager.php'], file_get_contents($this->backups . '/files/app/Utils/OrderManager.php'));
        $this->assertFileExists($this->backups . '/applied.json');
        $this->assertSame(0700, fileperms($this->backups) & 0777);
        $this->assertSame(self::BASE['app/Services/Unchanged.php'], file_get_contents($this->live . '/app/Services/Unchanged.php'), 'a file the release does not change is not touched');
        $this->assertSame(0, (new Process(['php', '-l', $this->live . '/resources/lang/en/new-messages.php']))->run());
    }

    public function test_language_files_are_merged_never_overwritten(): void
    {
        $this->release();
        // What the live site did since the baseline: asked for a key nobody had translated (a placeholder), and an admin edited another.
        $this->put($this->live . '/resources/lang/en/new-messages.php', "<?php\n\nreturn [\n\t'old_key' => 'Old text',\n\t'edited_key' => 'Edited by the owner',\n\t'placeholder_key' => 'Placeholder key',\n\t'live_runtime_key' => 'Added by translate() on the live site',\n];\n");

        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $messages = include $this->live . '/resources/lang/en/new-messages.php';

        $this->assertSame('Old text', $messages['old_key']);
        $this->assertSame('Added by translate() on the live site', $messages['live_runtime_key'], 'nothing the live site accumulated is lost');
        $this->assertSame('Edited by the owner', $messages['edited_key'], 'the live value wins over the release for a key the owner edited');
        $this->assertSame('Real text for the placeholder', $messages['placeholder_key'], 'a placeholder translate() made is replaced by the real text');
        $this->assertSame('A brand new key', $messages['new_key']);
        $this->assertSame(['old_key', 'edited_key', 'placeholder_key', 'live_runtime_key', 'new_key'], array_keys($messages), 'live order kept, new keys appended');
    }

    public function test_the_backup_may_not_be_inside_the_application_tree_or_reuse_another_deployments_folder(): void
    {
        $this->release();

        $inside = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->live . '/storage/backup']);
        $this->assertSame(2, $inside->getExitCode());
        $this->assertStringContainsString('inside the application tree', $inside->getOutput());

        mkdir($this->backups, 0700, true);
        file_put_contents($this->backups . '/something', 'x');
        $reused = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->assertSame(2, $reused->getExitCode());
        $this->assertStringContainsString('not empty', $reused->getOutput());
    }

    public function test_a_file_this_servers_php_cannot_parse_is_refused_before_anything_is_written(): void
    {
        $this->release();
        $this->replaceInPackage('app/Services/Fulfillment/New.php', "<?php\nclass New_ { public function broken( }\n");
        $before = $this->treeHash($this->live);

        $report = $this->verify(expect: 1);
        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertStringContainsString('app/Services/Fulfillment/New.php: UNPARSEABLE', $report['problems'][0]);
        $this->assertStringContainsString('cannot parse it', $report['problems'][0]);
        $this->assertSame(1, $apply->getExitCode());
        $this->assertSame($before, $this->treeHash($this->live), 'not even the files that were fine are written');
        $this->assertDirectoryDoesNotExist($this->backups);
    }

    public function test_a_deployment_cut_off_part_way_can_still_be_taken_back(): void
    {
        $this->requireFileSizeLimit();
        $this->release(['app/Utils/OrderManager.php' => "<?php\n// " . str_repeat('x', 300_000) . "\nfunction order() { return 'release'; }\n"]);
        $before = $this->treeHash($this->live);

        $cutOff = $this->applyWithFileSizeLimit(kilobytes: 100);

        $journal = (array) json_decode((string) file_get_contents($this->backups . '/applied.json'), true);
        $this->assertTrue($cutOff->hasBeenSignaled(), 'the process was killed while writing the large file');
        $this->assertNotSame($before, $this->treeHash($this->live), 'the tree really was left half-updated');
        $this->assertFalse($journal['complete'], 'the record says the deployment never finished');
        $this->assertContains('app/Services/Fulfillment/New.php', array_column($journal['files'], 'path'));
        $this->assertContains('app/Utils/OrderManager.php', array_column($journal['files'], 'path'), 'the file being written when it stopped is recorded before it is touched');

        $retry = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->work . '/live/retry-backups']);
        $this->assertSame(2, $retry->getExitCode(), 'a second apply must not pile onto a half-updated tree: its own journal would not know what the first one did');
        $this->assertStringContainsString('did not finish and was not rolled back', $retry->getOutput());
        $this->assertStringContainsString('rollback --backup-dir=' . $this->backups, $retry->getOutput());

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertStringContainsString('did not finish', $rollback->getOutput());
        $this->assertSame($before, $this->treeHash($this->live), 'every file, every directory and the half-written temporary file are back as they were');

        $again = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);
        $this->assertSame(0, $again->getExitCode());
        $this->assertStringContainsString('already rolled back', $again->getOutput());

        $afterwards = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->work . '/live/retry-backups']);
        $this->assertSame(0, $afterwards->getExitCode(), 'once the unfinished deployment is rolled back, a new one may start: ' . $afterwards->getOutput());
    }

    public function test_a_full_disk_never_installs_a_truncated_file_and_the_deployment_takes_itself_back(): void
    {
        $this->requireFileSizeLimit();
        $this->release(['app/Utils/OrderManager.php' => "<?php\n// " . str_repeat('x', 300_000) . "\nfunction order() { return 'release'; }\n"]);
        $before = $this->treeHash($this->live);
        $inode = fileinode($this->live . '/app/Utils/OrderManager.php');

        $full = $this->applyWithFileSizeLimit(kilobytes: 100, survive: true);

        clearstatcache();
        $this->assertSame($inode, fileinode($this->live . '/app/Utils/OrderManager.php'), 'the file whose replacement never happened is not written again by the undo: a full disk would refuse it');
        $this->assertSame(2, $full->getExitCode(), $full->getOutput());
        $this->assertStringContainsString('is the disk full', $full->getOutput());
        $this->assertStringContainsString('every change it had made was taken back', $full->getOutput());
        $this->assertStringContainsString('optimize:clear', $full->getOutput(), 'and it says what to do next, as a rollback does');
        $this->assertSame($before, $this->treeHash($this->live), 'the tree is exactly as it was: no truncated file, no half-written temporary file, no stray directory');
        $this->assertArrayHasKey('rolled_back_at', (array) json_decode((string) file_get_contents($this->backups . '/applied.json'), true), 'the record says it was taken back, so it blocks nothing');
    }

    public function test_a_language_file_whose_merge_never_reached_the_disk_is_not_written_again_by_the_undo(): void
    {
        $this->requireFileSizeLimit();
        $this->release(['resources/lang/en/new-messages.php' => "<?php\n\nreturn [\n\t'old_key' => 'Old text',\n\t'new_key' => '" . str_repeat('x', 150_000) . "',\n];\n"]);
        $before = $this->treeHash($this->live);
        $inode = fileinode($this->live . '/resources/lang/en/new-messages.php');

        $full = $this->applyWithFileSizeLimit(kilobytes: 100, survive: true);

        clearstatcache();
        $this->assertSame(2, $full->getExitCode(), $full->getOutput());
        $this->assertStringContainsString('every change it had made was taken back', $full->getOutput());
        $this->assertSame($inode, fileinode($this->live . '/resources/lang/en/new-messages.php'), 'nothing of the release was in the language file, so it is left as the site has it');
        $this->assertSame($before, $this->treeHash($this->live));
    }

    public function test_a_full_disk_that_refuses_a_restore_is_tried_again_once_the_files_the_release_added_are_gone(): void
    {
        $big = static fn (string $label): string => "<?php\n// {$label} " . str_repeat('x', 200_000) . "\n";
        $this->commit(['app/Utils/OrderManager.php' => $big('original manager'), 'config/queue.php' => $big('original queue')], 'larger files');
        $this->put($this->live . '/app/Utils/OrderManager.php', $big('original manager'));
        $this->put($this->live . '/config/queue.php', $big('original queue'));
        $this->release([
            'app/Utils/OrderManager.php' => $big('release manager'), 'config/queue.php' => $big('release queue'),
            'app/Services/Fulfillment/New.php' => "<?php\n// " . str_repeat('x', 800_000) . "\nclass New_ {}\n",
        ]);
        // The application and its backup share a disk that holds them, the release's new file and not much else: the last replaced
        // file cannot be written, and putting the one before it back needs more room than there is until the new file is gone.
        $copy = $this->work . '/live-copy';
        (new Process(['cp', '-a', $this->work . '/live', $copy]))->mustRun();
        $this->mountSmallDisk($this->work . '/live', kilobytes: 1700);
        (new Process(['cp', '-a', $copy . '/.', $this->work . '/live/']))->mustRun();
        $before = $this->treeHash($this->live);

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(2, $apply->getExitCode(), $apply->getOutput());
        $this->assertStringContainsString('is the disk full', $apply->getOutput());
        $this->assertStringContainsString('every change it had made was taken back', $apply->getOutput(), $apply->getOutput());
        $this->assertSame($before, $this->treeHash($this->live));
        $this->assertArrayHasKey('rolled_back_at', (array) json_decode((string) file_get_contents($this->backups . '/applied.json'), true));
    }

    /** @return array<string, array{string}> */
    public static function languageFilesTheSiteLeftUnreadable(): array
    {
        return [
            'cut off while the site was writing it' => ["<?php\nreturn [\n\t'old_key' => 'SECRET-SENTINEL-DO-NOT-PRINT\n"],
            'empty' => [''],
            'not an array' => ["<?php\nreturn 'SECRET-SENTINEL-DO-NOT-PRINT';\n"],
        ];
    }

    /** @dataProvider languageFilesTheSiteLeftUnreadable */
    #[\PHPUnit\Framework\Attributes\DataProvider('languageFilesTheSiteLeftUnreadable')]
    public function test_a_language_file_the_site_left_unreadable_is_found_before_anything_is_written(string $contents): void
    {
        $this->release();
        $this->put($this->live . '/resources/lang/en/new-messages.php', $contents);
        $before = $this->treeHash($this->live);

        $report = $this->verify(expect: 1);
        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertStringContainsString('resources/lang/en/new-messages.php: UNREADABLE', $report['problems'][0]);
        $this->assertSame(1, $apply->getExitCode());
        $this->assertStringNotContainsString('SECRET-SENTINEL', $apply->getOutput() . $apply->getErrorOutput(), 'what is in the live file is never printed');
        $this->assertSame($before, $this->treeHash($this->live));
        $this->assertDirectoryDoesNotExist($this->backups);
    }

    /** @return array<string, array{string, string}> */
    public static function obstaclesOnTheServer(): array
    {
        return [
            'a directory where a file goes' => ['app/Services/Fulfillment/New.php', 'BLOCKED. A directory exists where the release puts a file.'],
            'a file where a directory must be' => ['app/Services/Fulfillment', 'BLOCKED. A file exists where the release needs a directory.'],
        ];
    }

    /** @dataProvider obstaclesOnTheServer */
    #[\PHPUnit\Framework\Attributes\DataProvider('obstaclesOnTheServer')]
    public function test_an_obstacle_on_the_server_is_found_before_anything_is_written(string $obstacle, string $expected): void
    {
        $this->release();
        $path = $this->live . '/' . $obstacle;
        str_ends_with($obstacle, '.php') ? mkdir($path, 0755, true) : $this->put($path, 'a file');
        $before = $this->treeHash($this->live);

        $report = $this->verify(expect: 1);
        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertStringContainsString($expected, implode("\n", $report['problems']));
        $this->assertSame(1, $apply->getExitCode());
        $this->assertSame($before, $this->treeHash($this->live), 'nothing is written, not even the files that were fine');
    }

    public function test_it_will_not_write_through_a_symbolic_link_to_a_directory(): void
    {
        $this->release();
        mkdir($this->work . '/elsewhere/Utils', 0755, true);
        rename($this->live . '/app/Utils/OrderManager.php', $this->work . '/elsewhere/Utils/OrderManager.php');
        rmdir($this->live . '/app/Utils');
        symlink($this->work . '/elsewhere/Utils', $this->live . '/app/Utils');

        $report = $this->verify(expect: 1);

        $this->assertStringContainsString('app/Utils/OrderManager.php: SYMLINK. A directory on the way to this file is a symbolic link', $report['problems'][0]);
    }

    public function test_an_option_that_is_misspelt_or_misused_is_an_error_not_something_quietly_ignored(): void
    {
        $this->release();
        $before = $this->treeHash($this->live);

        foreach ([
            ['apply', '--yes=false', "--yes is a switch and takes no value"],
            ['apply', '--backup-dir', "--backup-dir needs a value"],
            ['apply', '--accept-drifts=a.php', 'Unknown option --accept-drifts'],
            ['apply', '--yes', 'Unexpected argument'],
        ] as [$command, $argument, $message]) {
            $arguments = $argument === '--yes' ? ['--yes', '/elsewhere'] : [$argument];
            $process = $this->deploy($command, $arguments);

            $this->assertSame(2, $process->getExitCode(), $argument);
            $this->assertStringContainsString($message, $process->getOutput(), $argument);
        }
        $this->assertSame($before, $this->treeHash($this->live));
    }

    public function test_a_relative_backup_directory_inside_the_tree_is_refused_like_an_absolute_one(): void
    {
        $this->release();

        $inside = $this->deploy('apply', ['--yes', '--backup-dir=./backup-in-the-app'], cwd: $this->live);
        $through = $this->deploy('apply', ['--yes', '--backup-dir=../app/../app/storage/backup'], cwd: $this->live);

        foreach ([$inside, $through] as $process) {
            $this->assertSame(2, $process->getExitCode(), $process->getOutput());
            $this->assertStringContainsString('inside the application tree', $process->getOutput());
        }
        $this->assertDirectoryDoesNotExist($this->live . '/backup-in-the-app');
    }

    public function test_the_release_that_was_deployed_is_kept_with_its_backup(): void
    {
        $this->release();

        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertFileEquals($this->overlay . '/MANIFEST.json', $this->backups . '/MANIFEST.json');
        $this->assertSame($this->manifest()['head'], json_decode((string) file_get_contents($this->backups . '/MANIFEST.json'), true)['head'], 'the next release is built from this head');
    }

    public function test_new_files_are_written_before_the_files_they_may_be_used_by(): void
    {
        $this->release();

        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $journal = (array) json_decode((string) file_get_contents($this->backups . '/applied.json'), true);
        $this->assertSame(['app/Services/Fulfillment/New.php', 'database/migrations/2026_11_05_100000_create_thing.php', 'app/Utils/OrderManager.php', 'resources/lang/en/new-messages.php'], array_column($journal['files'], 'path'));
        $this->assertTrue($journal['complete']);
    }

    public function test_a_package_whose_manifest_was_edited_after_it_was_built_is_refused(): void
    {
        $this->release();
        $manifest = $this->manifest();
        $manifest['files'][0]['base_sha256'] = str_repeat('a', 64);
        file_put_contents($this->overlay . '/MANIFEST.json', json_encode($manifest));

        $process = $this->deploy('verify');

        $this->assertSame(2, $process->getExitCode());
        $this->assertStringContainsString('MANIFEST.json does not match SHA256SUMS', $process->getOutput());
    }

    public function test_the_ownership_of_a_replaced_file_survives_a_deployment_run_as_root(): void
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            $this->markTestSkipped('Only root can give files to another user.');
        }
        $this->release();
        foreach (['/app/Utils/OrderManager.php', '/app/Utils', '/app/Services', '/resources/lang/en/new-messages.php'] as $path) {
            chown($this->live . $path, 33);
            chgrp($this->live . $path, 33);
        }
        chown($this->live . '/app', 33);
        chgrp($this->live . '/app', 33);

        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        clearstatcache();
        $this->assertSame(33, fileowner($this->live . '/app/Utils/OrderManager.php'), 'a replaced file stays the web user\'s');
        $this->assertSame(33, filegroup($this->live . '/app/Utils/OrderManager.php'));
        $this->assertSame(33, fileowner($this->live . '/resources/lang/en/new-messages.php'), 'the language files must stay writable by the site');
        $this->assertSame(33, fileowner($this->live . '/app/Services/Fulfillment'), 'a directory the deployment creates takes its parent\'s owner');
        $this->assertSame(33, fileowner($this->live . '/app/Services/Fulfillment/New.php'), 'and so does a new file');
    }

    public function test_applying_twice_changes_nothing_the_second_time(): void
    {
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $report = $this->verify();

        $this->assertSame(['ALREADY_APPLIED' => 4], $report['counts'], 'a language file that already holds every key of the release has nothing left to merge');

        $again = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->work . '/second-backup']);

        $this->assertSame(0, $again->getExitCode(), $again->getOutput());
        $this->assertStringContainsString('Nothing to apply', $again->getOutput());
        $this->assertDirectoryDoesNotExist($this->work . '/second-backup', 'and no backup, journal or "To undo" line is made for a run that changed nothing');
    }

    // ── rolling back ─────────────────────────────────────────────────────────────────────────────────────────

    public function test_a_rollback_puts_every_file_back_exactly_as_it_was(): void
    {
        $this->release();
        $before = $this->treeHash($this->live);
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->assertNotSame($before, $this->treeHash($this->live));

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertSame($before, $this->treeHash($this->live));
        $this->assertFileDoesNotExist($this->live . '/app/Services/Fulfillment/New.php');
        $this->assertDirectoryDoesNotExist($this->live . '/app/Services/Fulfillment', 'a directory the deployment created is removed with it');
        $this->assertDirectoryDoesNotExist($this->live . '/database', 'and so is every directory it created');
    }

    public function test_a_second_rollback_changes_nothing(): void
    {
        $this->release();
        $before = $this->treeHash($this->live);
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $again = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(0, $again->getExitCode(), $again->getOutput());
        $this->assertSame($before, $this->treeHash($this->live));
    }

    public function test_a_rollback_removes_only_the_language_keys_the_deployment_added_and_keeps_what_the_site_wrote_since(): void
    {
        $this->release();
        $this->put($this->live . '/resources/lang/en/new-messages.php', "<?php\n\nreturn [\n\t'old_key' => 'Old text',\n\t'edited_key' => 'Edited key',\n\t'placeholder_key' => 'Placeholder key',\n];\n");
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $messages = include $this->live . '/resources/lang/en/new-messages.php';
        $messages['written_after_the_deployment'] = 'Written after the deployment';
        $contents = "<?php\n\nreturn [\n";
        foreach ($messages as $key => $value) {
            $contents .= "\t" . var_export($key, true) . ' => ' . var_export($value, true) . ",\n";
        }
        $this->put($this->live . '/resources/lang/en/new-messages.php', $contents . "];\n");

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);
        $after = include $this->live . '/resources/lang/en/new-messages.php';

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertArrayNotHasKey('new_key', $after);
        $this->assertSame('Placeholder key', $after['placeholder_key'], 'the placeholder is back');
        $this->assertSame('Written after the deployment', $after['written_after_the_deployment'], 'what the site wrote since is not erased');
    }

    public function test_a_rollback_puts_a_language_file_nothing_was_written_to_since_back_byte_for_byte(): void
    {
        $this->release();
        // The live site writes these files itself, and not every locale of this application is written the same way: some quote
        // with " where this tool quotes with '. A rollback that re-serialised an untouched file would leave the same messages in
        // a different file, and the checksum a runbook compares against the backup would not match.
        $asTheSiteWroteIt = "<?php\n\nreturn [\n\t\"old_key\" => \"Old text\",\n\t\"edited_key\" => \"Edited key\",\n\t\"placeholder_key\" => \"Placeholder key\",\n];\n";
        $this->put($this->live . '/resources/lang/en/new-messages.php', $asTheSiteWroteIt);

        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $merged = (string) file_get_contents($this->live . '/resources/lang/en/new-messages.php');
        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertStringContainsString('A brand new key', $merged, 'the deployment did merge its own keys in');
        $this->assertSame($asTheSiteWroteIt, file_get_contents($this->live . '/resources/lang/en/new-messages.php'));
    }

    public function test_a_merged_language_file_whose_saved_original_is_damaged_still_comes_back_by_its_keys(): void
    {
        $this->release();
        $this->put($this->live . '/resources/lang/en/new-messages.php', "<?php\n\nreturn [\n\t\"old_key\" => \"Old text\",\n\t\"edited_key\" => \"Edited key\",\n\t\"placeholder_key\" => \"Placeholder key\",\n];\n");
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->put($this->backups . '/files/resources/lang/en/new-messages.php', "<?php\n// the copy in the backup was damaged\n");

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);
        $after = include $this->live . '/resources/lang/en/new-messages.php';

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertIsArray($after, 'the damaged copy was not written over the live file');
        $this->assertArrayNotHasKey('new_key', $after, "the release's own key is gone");
        $this->assertSame('Edited key', $after['edited_key'], 'the value the site had is back');
    }

    public function test_a_language_file_the_site_wrote_to_since_the_deployment_comes_back_by_its_keys_not_by_its_bytes(): void
    {
        $this->release();
        $asTheSiteWroteIt = "<?php\n\nreturn [\n\t\"old_key\" => \"Old text\",\n\t\"edited_key\" => \"Edited key\",\n\t\"placeholder_key\" => \"Placeholder key\",\n];\n";
        $this->put($this->live . '/resources/lang/en/new-messages.php', $asTheSiteWroteIt);
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->put(
            $this->live . '/resources/lang/en/new-messages.php',
            str_replace('];', "\t\"written_since\" => \"Written since\",\n];", (string) file_get_contents($this->live . '/resources/lang/en/new-messages.php')),
        );

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);
        $after = include $this->live . '/resources/lang/en/new-messages.php';

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertArrayNotHasKey('new_key', $after, "the release's own key is gone");
        $this->assertSame('Edited key', $after['edited_key'], 'the value the site had is back');
        $this->assertSame('Written since', $after['written_since'], 'what the site wrote since is kept');
        $this->assertNotSame(
            $asTheSiteWroteIt,
            file_get_contents($this->live . '/resources/lang/en/new-messages.php'),
            'a file the site wrote to since the deployment is rebuilt from its keys, so its formatting is this tool\'s and a checksum against the backup is not the way to check it',
        );
    }

    public function test_a_rollback_refuses_to_destroy_a_file_that_was_changed_after_the_deployment(): void
    {
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->put($this->live . '/app/Utils/OrderManager.php', "<?php\n// edited after the deployment\n");

        $refused = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);
        $this->assertSame(1, $refused->getExitCode());
        $this->assertStringContainsString('was changed after the deployment', $refused->getOutput());
        $this->assertStringContainsString('edited after the deployment', (string) file_get_contents($this->live . '/app/Utils/OrderManager.php'));

        $forced = $this->deploy('rollback', ['--backup-dir=' . $this->backups, '--force'], withApp: false);
        $this->assertSame(0, $forced->getExitCode());
        $this->assertSame(self::BASE['app/Utils/OrderManager.php'], file_get_contents($this->live . '/app/Utils/OrderManager.php'));
    }

    public function test_the_tool_never_prints_the_contents_of_a_file(): void
    {
        $this->release();
        $this->put($this->live . '/app/Utils/OrderManager.php', "<?php\n// SECRET-SENTINEL-DO-NOT-PRINT\n");

        $output = $this->deploy('verify')->getOutput() . $this->deploy('apply', ['--yes', '--accept-drift=app/Utils/OrderManager.php', '--backup-dir=' . $this->backups])->getOutput();

        $this->assertStringNotContainsString('SECRET-SENTINEL-DO-NOT-PRINT', $output);
    }


    // ── a rollback is only as good as what it restores from ──────────────────────────────────────────────────

    public function test_a_rollback_whose_saved_originals_are_gone_restores_nothing_and_says_so_even_with_force(): void
    {
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $deployed = $this->treeHash($this->live);
        (new Process(['rm', '-rf', $this->backups . '/files']))->run();

        foreach ([[], ['--force']] as $extra) {
            $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups, ...$extra], withApp: false);

            $this->assertSame(1, $rollback->getExitCode(), $rollback->getOutput());
            $this->assertStringContainsString('the saved original', $rollback->getOutput());
            $this->assertStringContainsString('files.tar.gz', $rollback->getOutput(), 'and it says where the original can be had from');
            $this->assertStringNotContainsString('restored to what they were', $rollback->getOutput());
            $this->assertSame($deployed, $this->treeHash($this->live), 'no live file was replaced by an empty one');
        }
        $this->assertArrayNotHasKey('rolled_back_at', (array) json_decode((string) file_get_contents($this->backups . '/applied.json'), true), 'and the record still says it can be taken back');
    }

    public function test_a_rollback_will_not_write_a_saved_original_that_no_longer_matches_what_was_saved(): void
    {
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        file_put_contents($this->backups . '/files/app/Utils/OrderManager.php', "<?php\n// truncated by a partial copy back from off-server storage\n");
        $deployed = $this->treeHash($this->live);

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(1, $rollback->getExitCode());
        $this->assertStringContainsString('app/Utils/OrderManager.php: the saved original', $rollback->getOutput());
        $this->assertSame($deployed, $this->treeHash($this->live));
    }

    public function test_a_deployment_record_cut_off_while_it_was_written_ends_in_a_message_not_a_php_fatal(): void
    {
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $deployed = $this->treeHash($this->live);

        foreach (['{"complete": tru' => 'cannot be read', '{}' => 'is not a record this deploy.php wrote'] as $contents => $message) {
            file_put_contents($this->backups . '/applied.json', $contents);

            $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

            $this->assertSame(2, $rollback->getExitCode(), $contents);
            $this->assertStringContainsString($message, $rollback->getOutput(), $contents);
            $this->assertStringNotContainsString('Fatal error', $rollback->getOutput() . $rollback->getErrorOutput(), $contents);
            $this->assertStringNotContainsString('Uncaught', $rollback->getOutput() . $rollback->getErrorOutput(), $contents);
            $this->assertSame($deployed, $this->treeHash($this->live));
        }
    }

    /** @return array<string, array{string, mixed}> */
    public static function recordsThatNameWhatTheyShouldNot(): array
    {
        return [
            'a directory outside the application' => ['created_directories', ['/tmp/outside-the-application']],
            'a directory that climbs out' => ['created_directories', ['__APP__/../elsewhere']],
            'the environment file' => ['files', [['path' => '.env', 'existed' => false, 'sha256_before' => null, 'sha256_after' => 'x', 'merge' => null, 'strategy' => 'replace']]],
            'a path that climbs out' => ['files', [['path' => 'app/../../etc/passwd', 'existed' => false, 'sha256_before' => null, 'sha256_after' => 'x', 'merge' => null, 'strategy' => 'replace']]],
            'an entry that is not one' => ['files', ['not an entry']],
        ];
    }

    /** @dataProvider recordsThatNameWhatTheyShouldNot */
    #[DataProvider('recordsThatNameWhatTheyShouldNot')]
    public function test_a_rollback_acts_only_on_a_record_that_names_paths_a_release_may_touch(string $field, mixed $value): void
    {
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $outside = $this->work . '/outside-the-application';
        mkdir($outside);
        $journal = (array) json_decode((string) file_get_contents($this->backups . '/applied.json'), true);
        $journal[$field] = json_decode(str_replace('__APP__', $this->live, (string) json_encode($value)), true);
        if ($field === 'created_directories') {
            $journal[$field][] = $outside;
        }
        file_put_contents($this->backups . '/applied.json', json_encode($journal));
        $deployed = $this->treeHash($this->live);

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(2, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertSame($deployed, $this->treeHash($this->live));
        $this->assertDirectoryExists($outside, 'a directory outside the application is never removed');
    }

    public function test_when_the_automatic_undo_fails_too_the_operator_is_told_the_tree_is_half_updated_and_how_to_take_it_back(): void
    {
        $this->release();
        mkdir($this->backups, 0700, true);
        $deploy = $this->deployLibrary();
        $journal = new \AppliedJournal(path: $this->backups . '/applied.json', app: $this->live);
        (new \ReflectionProperty($journal, 'files'))->setValue($journal, ['an entry that cannot be undone']);

        ob_start();
        $code = (new \ReflectionMethod($deploy, 'stopped'))->invoke($deploy, new \RuntimeException('disk full'), $journal, $this->backups, $this->live);
        $output = (string) ob_get_clean();

        $this->assertSame(2, $code);
        $this->assertStringContainsString('disk full', $output);
        $this->assertStringContainsString('Taking the changes back failed too', $output);
        $this->assertStringContainsString('half-updated', $output);
        $this->assertStringContainsString('rollback --backup-dir=' . $this->backups, $output, 'the command that takes it back is printed');
        $this->assertStringNotContainsString('as it was before', $output);
    }

    // ── the guards that stop a second deployment landing on a half-updated tree ────────────────────────────

    public function test_an_unfinished_deployment_blocks_the_next_one_whatever_characters_the_backup_path_holds(): void
    {
        $this->requireFileSizeLimit();
        $this->release(['app/Utils/OrderManager.php' => "<?php\n// " . str_repeat('x', 300_000) . "\nfunction order() { return 'release'; }\n"]);
        $this->backups = $this->work . '/live/bk [2026] *?/first';
        $this->applyWithFileSizeLimit(kilobytes: 100);

        $second = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->work . '/live/bk [2026] *?/second']);
        $same = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(2, $second->getExitCode(), $second->getOutput());
        $this->assertStringContainsString('did not finish and was not rolled back', $second->getOutput());
        $this->assertStringContainsString("rollback '--backup-dir=" . $this->backups . "'", $second->getOutput(), 'the command can be pasted: a path with spaces is quoted');
        $this->assertSame(2, $same->getExitCode(), 'the same, non-empty directory is refused too');
        $this->assertStringContainsString('is not empty', $same->getOutput());
    }

    public function test_a_record_another_tool_wrote_does_not_block_a_deployment_and_is_reported(): void
    {
        $this->release();
        mkdir($this->work . '/live/foreign', 0700, true);
        file_put_contents($this->work . '/live/foreign/applied.json', '{"name":"some other tool"}');

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(0, $apply->getExitCode(), $apply->getOutput());
        $this->assertStringContainsString('foreign/applied.json is not a record this deploy.php wrote; it is ignored', $apply->getOutput());
    }

    public function test_a_record_this_user_may_not_read_is_reported_and_neither_blocks_nor_sends_the_operator_to_a_rollback_that_cannot_work(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('Root can read any file.');
        }
        $this->release();
        mkdir($this->work . '/live/theirs', 0700, true);
        file_put_contents($this->work . '/live/theirs/applied.json', json_encode(['app' => $this->live, 'complete' => false, 'files' => [], 'created_directories' => []]));
        chmod($this->work . '/live/theirs/applied.json', 0000);

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->work . '/live/theirs'], withApp: false);

        $this->assertSame(0, $apply->getExitCode(), $apply->getOutput());
        $this->assertStringContainsString('theirs/applied.json cannot be read by this user', $apply->getOutput());
        $this->assertNotSame(0, $rollback->getExitCode());
        $this->assertStringContainsString('cannot be read by this user', $rollback->getOutput());
        $this->assertStringNotContainsString('cut off', $rollback->getOutput(), 'a permission problem is not a record that was cut off, and copying old files over the live code would be the wrong advice');
    }

    public function test_a_backup_directory_that_holds_only_a_dot_file_is_not_empty(): void
    {
        $this->release();
        mkdir($this->backups, 0700, true);
        file_put_contents($this->backups . '/.hidden', 'x');

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(2, $apply->getExitCode());
        $this->assertStringContainsString('is not empty', $apply->getOutput());
    }

    public function test_a_record_that_cannot_be_read_counts_as_a_deployment_that_did_not_finish(): void
    {
        $this->release();
        mkdir($this->work . '/live/old', 0700, true);
        file_put_contents($this->work . '/live/old/applied.json', '{"complete": tru');

        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        $this->assertSame(2, $apply->getExitCode(), $apply->getOutput());
        $this->assertStringContainsString('A deployment recorded in ' . $this->work . '/live/old did not finish', $apply->getOutput());
    }

    public function test_a_directory_whose_name_merely_contains_two_dots_can_be_rolled_back(): void
    {
        $this->release(['app/Services/Foo..Bar/Thing.php' => "<?php\nclass Thing {}\n"]);
        $before = $this->treeHash($this->live);
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $this->assertDirectoryExists($this->live . '/app/Services/Foo..Bar');

        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertSame($before, $this->treeHash($this->live));
    }

    // ── what the deployment creates ────────────────────────────────────────────────────────────────────────

    public function test_directories_the_deployment_creates_do_not_depend_on_the_umask_of_whoever_runs_it(): void
    {
        $this->release();

        $apply = new Process(['bash', '-c', 'umask 077; php "$@"', 'deploy', $this->overlay . '/deploy.php', 'apply', '--app=' . $this->live, '--package=' . $this->overlay, '--yes', '--reading=' . $this->aReading(), '--backup-dir=' . $this->backups]);
        $apply->run();

        $this->assertSame(0, $apply->getExitCode(), $apply->getOutput());
        $parent = fileperms($this->live . '/app/Services') & 0777;
        foreach (['/app/Services/Fulfillment', '/database', '/database/migrations'] as $created) {
            $this->assertSame($parent, fileperms($this->live . $created) & 0777, "{$created} is as readable as the directory it was made in, not 0700");
        }
    }

    public function test_a_chain_of_new_directories_all_take_the_owner_of_the_directory_they_were_made_in(): void
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
            $this->markTestSkipped('Only root can give files to another user.');
        }
        $this->release(['app/Services/Fulfillment/Sub/Deep/Thing.php' => "<?php\nclass Thing {}\n"]);
        foreach (['/app', '/app/Services', '/database'] as $path) {
            @mkdir($this->live . $path, 0755, true);
            chown($this->live . $path, 33);
            chgrp($this->live . $path, 33);
        }

        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        clearstatcache();
        foreach (['/app/Services/Fulfillment', '/app/Services/Fulfillment/Sub', '/app/Services/Fulfillment/Sub/Deep', '/app/Services/Fulfillment/Sub/Deep/Thing.php', '/database/migrations', '/database/migrations/2026_11_05_100000_create_thing.php'] as $created) {
            $this->assertSame(33, fileowner($this->live . $created), "{$created} belongs to the web user, however deep the chain");
        }
    }

    public function test_a_deployment_killed_while_it_records_the_directories_it_is_about_to_create_has_made_none_of_them(): void
    {
        $this->requireFileSizeLimit();
        $chain = implode('/', array_map(static fn (int $level): string => 'level' . $level . str_repeat('d', 40), range(1, 12)));
        $this->release(['app/Services/Fulfillment/' . $chain . '/Thing.php' => "<?php\nclass Thing {}\n"]);
        $before = $this->treeHash($this->live);
        $limit = (int) ceil(filesize($this->overlay . '/MANIFEST.json') / 1024) + 1;

        $killed = $this->applyWithFileSizeLimit(kilobytes: $limit);
        $rollback = $this->deploy('rollback', ['--backup-dir=' . $this->backups], withApp: false);

        $this->assertTrue($killed->hasBeenSignaled(), 'the record of the chain of directories outgrew the limit, and the process was killed writing it');
        $this->assertSame(0, $rollback->getExitCode(), $rollback->getOutput());
        $this->assertSame($before, $this->treeHash($this->live), 'a directory that exists is a directory the record names: the record is written before the directories are');
    }

    // ── a rollback puts the replaced files back before it removes the ones the release added ──────────────

    public function test_a_rollback_restores_what_it_replaced_before_it_deletes_what_it_added(): void
    {
        if ((new Process(['strace', '-V']))->run() !== 0) {
            $this->markTestSkipped('strace is not available.');
        }
        $this->release();
        $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);
        $trace = $this->work . '/trace.txt';

        $process = new Process(['strace', '-f', '-qq', '-e', 'trace=unlink,unlinkat,rename,renameat,renameat2', '-o', $trace, 'php', $this->overlay . '/deploy.php', 'rollback', '--backup-dir=' . $this->backups]);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        $lines = file($trace, FILE_IGNORE_NEW_LINES);
        $firstRestore = $firstDelete = null;
        foreach ($lines as $number => $line) {
            if ($firstRestore === null && preg_match('/rename(at2?)?\(.*"[^"]*\/app\/Utils\/OrderManager\.php"/', $line) === 1) {
                $firstRestore = $number;
            }
            if ($firstDelete === null && preg_match('/unlink(at)?\(.*"[^"]*\/app\/Services\/Fulfillment\/New\.php"/', $line) === 1) {
                $firstDelete = $number;
            }
        }
        $this->assertNotNull($firstRestore, 'the replaced file was put back');
        $this->assertNotNull($firstDelete, 'the added file was removed');
        $this->assertLessThan($firstDelete, $firstRestore, 'a request in flight never meets a replaced file whose new class is already gone');
    }

    // ── a language file is data: whatever it does when it is loaded stays out of the report ───────────────

    /** @return array<string, array{string, string}> */
    public static function languageFilesThatDoMoreThanReturnAnArray(): array
    {
        return [
            'one that ends the process' => ["<?php\nexit;\n", 'ended the process'],
            'one that exits with a status' => ["<?php\nexit(3);\n", 'ended the process'],
            'one that prints before it returns' => ["<?php\necho 'SECRET-SENTINEL-ECHO';\nreturn ['a' => 'b'];\n", 'prints text'],
            'one with text before the php tag' => ["SECRET-SENTINEL-PRINT\n<?php\nreturn ['a' => 'b'];\n", 'prints text'],
            'one with a byte-order mark' => ["\xEF\xBB\xBF<?php\nreturn ['a' => 'b'];\n", 'prints text'],
        ];
    }

    /** @dataProvider languageFilesThatDoMoreThanReturnAnArray */
    #[\PHPUnit\Framework\Attributes\DataProvider('languageFilesThatDoMoreThanReturnAnArray')]
    public function test_a_language_file_that_prints_or_exits_when_loaded_cannot_hide_a_failure_or_leak_into_the_report(string $contents, string $message): void
    {
        $this->release();
        $this->put($this->live . '/resources/lang/en/new-messages.php', $contents);
        $before = $this->treeHash($this->live);

        $verify = $this->deploy('verify', ['--json']);
        $apply = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups]);

        foreach ([$verify, $apply] as $process) {
            $this->assertNotSame(0, $process->getExitCode(), 'a file that ends the run must not look like success: ' . $process->getOutput());
            $this->assertStringNotContainsString('SECRET-SENTINEL', $process->getOutput() . $process->getErrorOutput());
            $this->assertStringContainsString($message, $process->getOutput() . $process->getErrorOutput());
        }
        $this->assertSame($before, $this->treeHash($this->live));
        $this->assertDirectoryDoesNotExist($this->backups);
    }

    // ── the output contract ──────────────────────────────────────────────────────────────────────────────────

    public function test_with_json_an_error_in_the_options_goes_where_every_other_error_goes(): void
    {
        $this->release();

        $process = $this->deploy('verify', ['--json', '--bogus']);

        $this->assertSame(2, $process->getExitCode());
        $this->assertSame('', $process->getOutput(), 'stdout holds only JSON');
        $this->assertStringContainsString('Unknown option --bogus', $process->getErrorOutput());
    }

    public function test_without_the_posix_extension_it_says_that_owners_cannot_be_kept(): void
    {
        $this->release();

        $process = new Process(['php', '-d', 'disable_functions=posix_geteuid', $this->overlay . '/deploy.php', 'verify', '--app=' . $this->live, '--package=' . $this->overlay]);
        $process->run();

        $this->assertStringContainsString('[warn]', $process->getOutput());
        $this->assertStringContainsString('posix', $process->getOutput());
    }

    // ── what was rehearsed, and what the server runs ─────────────────────────────────────────────────────────

    public function test_a_migration_no_rehearsal_names_stops_the_package(): void
    {
        $this->commit(['database/migrations/2026_11_06_100000_nobody_ran_this.php' => "<?php\nreturn new class {};\n"], 'release');

        $refused = $this->build();

        $this->assertSame(1, $refused->getExitCode());
        $this->assertStringContainsString('2026_11_06_100000_nobody_ran_this.php', $refused->getErrorOutput());
        $this->assertStringContainsString('--unrehearsed=', $refused->getErrorOutput(), 'the way past it is named, and it leaves a trace');
        $this->assertDirectoryDoesNotExist($this->overlay);
    }

    /** @return array<string, array{0: string}> */
    public static function recordsThatNameNothing(): array
    {
        return [
            'no record at all' => [''],
            'a rehearsal that failed' => ['{"rehearsals":[{"migration":"2026_11_06_100000_nobody_ran_this","result":"failed"}]}'],
            'one that is still empty' => ['{"rehearsals":[]}'],
        ];
    }

    #[DataProvider('recordsThatNameNothing')]
    public function test_only_a_rehearsal_that_passed_counts(string $record): void
    {
        $this->commit([self::REHEARSALS => $record === '' ? null : $record, 'app/Services/Unchanged.php' => "<?php\nclass Unchanged { }\n"], 'the record');
        $this->commit(['database/migrations/2026_11_06_100000_nobody_ran_this.php' => "<?php\nreturn new class {};\n"], 'release');

        $this->assertSame(1, $this->build()->getExitCode());
    }

    public function test_an_unrehearsed_package_says_so_in_its_manifest_and_on_the_server(): void
    {
        $migration = 'database/migrations/2026_11_06_100000_nobody_ran_this.php';
        $this->commit([$migration => "<?php\nreturn new class {};\n"], 'release');

        $this->assertSame(1, $this->build(['--unrehearsed'])->getExitCode(), 'a reason is asked for');
        $built = $this->build(['--unrehearsed=the copy is not there yet']);

        $this->assertSame(0, $built->getExitCode(), $built->getErrorOutput());
        $this->assertSame(['why' => 'the copy is not there yet', 'migrations' => [$migration]], $this->manifest()['unrehearsed']);
        $this->assertStringContainsString('the copy is not there yet', $this->deploy('verify')->getOutput());
        $this->assertStringContainsString('the copy is not there yet', $this->deploy('apply')->getOutput());
    }

    public function test_a_package_whose_migrations_were_all_rehearsed_may_not_say_otherwise(): void
    {
        $this->release();
        $this->assertArrayNotHasKey('unrehearsed', $this->manifest());

        (new Process(['rm', '-rf', $this->overlay]))->run();
        $this->assertSame(1, $this->build(['--unrehearsed=no reason'])->getExitCode());
    }

    public function test_nothing_is_changed_before_what_the_server_runs_was_read(): void
    {
        $this->release();

        $this->assertStringContainsString('server-reading.php', $this->execute(['php', $this->overlay . '/deploy.php', 'apply', '--app=' . $this->live, '--yes'])->getOutput(), 'none given');
        foreach ([
            'no such file' => '--reading=' . $this->work . '/none.json',
            'of another application' => '--reading=' . $this->aReading(['app' => '/srv/another']),
            'two days old' => '--reading=' . $this->aReading(['read_at' => gmdate('c', time() - 2 * 86400)]),
            'without the mode' => '--reading=' . $this->aReading(['app_mode' => '']),
            'without the engine' => '--reading=' . $this->aReading(['engine' => null]),
        ] as $case => $reading) {
            $refused = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups, $reading]);

            $this->assertSame(2, $refused->getExitCode(), $case);
            $this->assertStringContainsString('server-reading.php', $refused->getOutput(), $case);
            $this->assertStringEqualsFile($this->live . '/app/Utils/OrderManager.php', self::BASE['app/Utils/OrderManager.php'], $case);
            $this->assertDirectoryDoesNotExist($this->backups, $case);
        }
    }

    public function test_the_reading_is_kept_beside_what_was_replaced(): void
    {
        $this->release();
        $reading = $this->aReading();

        $applied = $this->deploy('apply', ['--yes', '--backup-dir=' . $this->backups, '--reading=' . $reading]);

        $this->assertSame(0, $applied->getExitCode(), $applied->getOutput());
        $this->assertFileEquals($reading, $this->backups . '/SERVER.json');
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->backups . '/SERVER.json')), -4));
        $this->assertStringContainsString('MariaDB 11.4.2-MariaDB, as production in live mode', $applied->getOutput());
    }

    // ── helpers ──────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * The release: one modified code file, one new file, one new migration, new language keys, and documentation and a test.
     *
     * @param array<string, string> $overrides different content for any of those files
     */
    private function release(array $overrides = [], bool $archive = false, array $build = []): void
    {
        $this->commit($overrides + [
            'app/Utils/OrderManager.php' => "<?php\nfunction order() { return 'release'; }\n",
            'app/Services/Fulfillment/New.php' => "<?php\nclass New_ {}\n",
            'database/migrations/2026_11_05_100000_create_thing.php' => "<?php\nreturn new class {};\n",
            'resources/lang/en/new-messages.php' => "<?php\n\nreturn [\n\t'old_key' => 'Old text',\n\t'edited_key' => 'Release text',\n\t'placeholder_key' => 'Real text for the placeholder',\n\t'new_key' => 'A brand new key',\n];\n",
            'docs/guide.md' => '# guide',
            'tests/ThingTest.php' => "<?php\n",
        ], 'release');

        $process = $this->build([...($archive ? ['--archive'] : []), ...$build]);
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
    }

    /** deploy.php as a library: its classes without the line that runs it (the tool is a script, and tests reach inside it only here). */
    private function deployLibrary(): object
    {
        if (!class_exists('Deploy', false)) {
            $source = (string) file_get_contents(dirname(__DIR__, 3) . '/scripts/deploy/deploy.php');
            $source = preg_replace(['/^#!.*\n/', '/^exit\(\(new Deploy\(\)\)->run\(\$argv\)\);\n/m'], '', $source, -1, $replaced);
            $this->assertSame(2, $replaced, 'the shebang and the line that runs the tool were found');
            $file = sys_get_temp_dir() . '/deploy-library-' . bin2hex(random_bytes(4)) . '.php';
            file_put_contents($file, $source);
            require $file;
            unlink($file);
        }

        return new \Deploy();
    }

    /** @param list<string> $extra */
    private function checkOnly(string $base = 'HEAD~1', string $head = 'HEAD', array $extra = []): Process
    {
        $process = new Process(['php', dirname(__DIR__, 3) . '/scripts/deploy/build-overlay.php', '--check-only', '--repo=' . $this->repo, '--base=' . $base, '--head=' . $head, ...$extra]);
        $process->run();

        return $process;
    }

    /** @param list<string> $extra */
    private function build(array $extra = []): Process
    {
        $process = new Process(['php', dirname(__DIR__, 3) . '/scripts/deploy/build-overlay.php', '--repo=' . $this->repo, '--base=HEAD~1', '--head=HEAD', '--out=' . $this->overlay, ...$extra]);
        $process->run();

        return $process;
    }

    /** @param list<string> $arguments */
    private function deploy(string $command, array $arguments = [], bool $withApp = true, ?string $cwd = null): Process
    {
        $reading = $command === 'apply' && in_array('--yes', $arguments, true) && !array_filter($arguments, static fn (string $argument): bool => str_starts_with($argument, '--reading')) ? ['--reading=' . $this->aReading()] : [];
        $process = new Process(['php', $this->overlay . '/deploy.php', $command, ...($withApp ? ['--app=' . $this->live] : []), '--package=' . $this->overlay, ...$reading, ...$arguments], $cwd);
        $process->run();

        return $process;
    }

    /** @param list<string> $command */
    private function execute(array $command): Process
    {
        $process = new Process($command);
        $process->run();

        return $process;
    }

    /** @param array<string, mixed> $facts what the reading says otherwise than the script writes it for this server */
    private function aReading(array $facts = []): string
    {
        $file = $this->work . '/reading-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($file, json_encode($facts + [
            'format' => 1, 'read_at' => gmdate('c'), 'app' => realpath($this->live), 'commit' => $this->manifest()['base'] ?? '0000000', 'commit_from' => 'a test',
            'engine' => 'MariaDB', 'engine_version' => '11.4.2-MariaDB', 'sql_mode' => 'STRICT_TRANS_TABLES', 'app_env' => 'production', 'app_mode' => 'live', 'php' => PHP_VERSION,
        ]));

        return $file;
    }

    /**
     * Runs `apply` the way a failing disk or a dropped connection would stop it: once a file it writes grows past the limit the
     * process is killed, or, when it survives, the write is cut short (as on a full disk).
     */
    private function applyWithFileSizeLimit(int $kilobytes, bool $survive = false): Process
    {
        $process = new Process(['bash', '-c', ($survive ? 'trap "" XFSZ; ' : '') . 'ulimit -f "$0" && php "$@"', (string) $kilobytes, $this->overlay . '/deploy.php', 'apply', '--app=' . $this->live, '--package=' . $this->overlay, '--yes', '--reading=' . $this->aReading(), '--backup-dir=' . $this->backups]);
        try {
            $process->run();
        } catch (ProcessSignaledException) {
            // Killed on purpose by the limit; the process object still describes how it ended.
        }

        return $process;
    }

    /** Mounts a small in-memory disk over a directory (as root, or with passwordless sudo), or skips the test. */
    private function mountSmallDisk(string $directory, int $kilobytes): void
    {
        $options = 'size=' . $kilobytes . 'k,uid=' . getmyuid() . ',gid=' . getmygid() . ',mode=0755';
        $asRoot = function_exists('posix_geteuid') && posix_geteuid() === 0;
        foreach ($asRoot ? [[], ['sudo', '-n']] : [['sudo', '-n']] as $prefix) {
            if ((new Process([...$prefix, 'mount', '-t', 'tmpfs', '-o', $options, 'tmpfs', $directory]))->run() === 0) {
                $this->mountedAt = $directory;
                $this->unmount = [...$prefix, 'umount'];

                return;
            }
        }

        $this->markTestSkipped('A small disk cannot be mounted here (it takes root or passwordless sudo).');
    }

    private function requireFileSizeLimit(): void
    {
        if ((new Process(['bash', '-c', 'ulimit -f 100']))->run() !== 0) {
            $this->markTestSkipped('This system cannot limit the size of a written file.');
        }
    }

    /** What a package damaged on purpose, with its checksum made to match, would look like to the server. */
    private function replaceInPackage(string $path, string $content): void
    {
        file_put_contents($this->overlay . '/files/' . $path, $content);
        $manifest = $this->manifest();
        foreach ($manifest['files'] as &$entry) {
            if ($entry['path'] === $path) {
                $entry['new_sha256'] = hash('sha256', $content);
            }
        }
        $this->writeManifest($manifest);
        $this->reseal('files/' . $path);
    }

    /** @param array<string, mixed> $manifest written as the package's manifest, and recorded in SHA256SUMS as if the builder had made it */
    private function writeManifest(array $manifest): void
    {
        file_put_contents($this->overlay . '/MANIFEST.json', json_encode($manifest));
        $this->reseal('MANIFEST.json');
    }

    private function reseal(string $relative): void
    {
        $sums = $this->overlay . '/SHA256SUMS';
        $lines = array_map(
            fn (string $line): string => str_ends_with($line, '  ' . $relative) ? hash_file('sha256', $this->overlay . '/' . $relative) . '  ' . $relative : $line,
            explode("\n", rtrim((string) file_get_contents($sums))),
        );
        file_put_contents($sums, implode("\n", $lines) . "\n");
    }

    /** @return array<string, mixed> */
    private function verify(int $expect = 0): array
    {
        $process = $this->deploy('verify', ['--json']);
        $this->assertSame($expect, $process->getExitCode(), $process->getOutput());

        return (array) json_decode($process->getOutput(), true);
    }

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return (array) json_decode((string) file_get_contents($this->overlay . '/MANIFEST.json'), true);
    }

    /** @param array<string, string|null> $files a null deletes the file */
    private function commit(array $files, string $message): void
    {
        foreach ($files as $path => $content) {
            if ($content === null) {
                unlink($this->repo . '/' . $path);
            } else {
                $this->put($this->repo . '/' . $path, $content);
            }
        }
        $this->git(['add', '-A']);
        $this->git(['commit', '-q', '-m', $message]);
    }

    /** @param list<string> $arguments */
    private function git(array $arguments): void
    {
        $process = new Process(['git', '-C', $this->repo, ...$arguments]);
        $process->mustRun();
    }

    private function put(string $path, string $content): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $content);
    }

    private function treeHash(string $directory): string
    {
        $hashes = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            $hashes[] = substr($file->getPathname(), strlen($directory)) . ($file->isFile() ? ':' . hash_file('sha256', $file->getPathname()) : '/');
        }
        sort($hashes);

        return hash('sha256', implode("\n", $hashes));
    }
}

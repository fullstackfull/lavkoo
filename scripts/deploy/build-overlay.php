#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Builds the overlay package for deploy.php from two git revisions: every file the release ADDS or MODIFIES under the
 * application directories, with the checksum of its baseline version, so that the server can tell whether the file it is about
 * to replace is still the one the release was built against.
 *
 *   php scripts/deploy/build-overlay.php --base=<baseline> --head=<release> --out=build/overlay [--repo=.] [--archive] [--exclude=<path>]...
 *       [--unrehearsed="<why>"]
 *
 * `--check-only --base=<branch> --head=<change>` answers a different question with the same examination: what does THIS change
 * ask of a deployment? It reads the change's own diff, writes nothing and packages nothing, and it tells apart what an overlay
 * cannot deploy at all from what it carries once `--outside` names it. See `checkChange`. A package built with `--base` set to
 * the deployed commit answers how far the server is behind, which is not the same question and not a property of one change.
 *
 * It refuses, rather than guesses, whenever the release does something an overlay cannot do: a deleted file, a changed
 * dependency list, a symbolic link or submodule, or a change of file mode alone. Those need a person's decision and are named
 * in the error. Documentation, tests and CI files are not part of what runs, and are left out.
 *
 * A change under `Modules/` or `public/` is OUTSIDE the application directories and needs the person building the package to
 * say so: `--outside=Modules` (or `--outside=public/css/theme.css` for one file) makes it part of the package, with its
 * baseline checksum like everything else, and the manifest records it so a reader can see at a glance what the package carries
 * beyond app/, config/ and the rest. Without the flag such a change is still refused and the error names the flag -- a release
 * that quietly starts changing the web server's document root must not install itself because nobody looked. These are the
 * files the runbook used to move with a shell loop and two sha256 lists (17 of them in the security release), which is the one
 * step of a deployment that had no verify and no rollback: a mistyped path in that loop was undetectable and unrecoverable,
 * and the tool now checks, applies and takes back these files exactly as it does the rest.
 *
 * Beside files/ (what is installed) the package holds base/ (the baseline version of every file the release modifies, so a person
 * can see exactly what a hotfix on the server changed) and tools/ (the backup scripts, which must run BEFORE anything is
 * installed). Neither is ever copied into the application. The output directory must be new or empty, so that nothing from an
 * earlier build can end up in the package.
 *
 * NEVER_PACKAGED names data files that no package carries (their licence is not settled). `--exclude=<path>` (repeatable) keeps one more
 * file the release changes out of a package. The manifest lists what was left out, and the build refuses an `--exclude` that names a
 * file the release does not change, so that a typing mistake cannot let the file through.
 *
 * A migration the package adds must be named by the release's own record of rehearsals (REHEARSALS): it was run, taken back and run again
 * on a disposable copy. One that is not named refuses the build. `--unrehearsed="<why>"` builds it all the same, and the manifest then
 * says which migrations nobody rehearsed and why, and deploy.php prints both on the server.
 */

const FORMAT = 1;
const SHIPPED_TOP_LEVEL = ['app', 'bootstrap', 'config', 'database', 'resources', 'routes'];
/**
 * Directories a package may carry only when `--outside` names them. They hold code and assets that RUN (`Modules/` is loaded by
 * nwidart/laravel-modules exactly as `app/` is; `public/` is the document root), so an overlay can install them faithfully --
 * what it cannot do is decide on its own that a release meant to change the document root.
 */
const OUTSIDE_TOP_LEVEL = ['Modules', 'public'];
/**
 * Paths a deployment never hears about, because nothing in them runs on the server: this repository's tests, its documentation,
 * its CI definitions, its own tools, and the configuration of the tools a developer runs here. They are not excluded from a
 * package -- they are not a deployment's business at all, so a change confined to them asks a deployment for nothing and
 * `--check-only` says so (`test_a_change_of_only_documentation_and_tests_is_not_a_finding`). The test of whether a path belongs
 * on this list is that one question: can the running application read it? `graphify-out/` is the knowledge graph of this
 * repository, written by `graphify` for a reading session and committed so the next one need not rebuild it, and
 * `.graphifyignore` tells that tool what to leave out -- neither is reachable from any route, command or view.
 */
const DEV_ONLY = ['tests/', 'docs/', '.github/', 'scripts/', '.claude/', 'graphify-out/', 'CLAUDE.md', '.gitignore', '.graphifyignore', '.env.example', 'phpunit.xml', 'phpunit.mysql.xml', 'README.md'];
const LANGUAGE_FILE = '#^resources/lang/[a-z_]+/new-messages\.php$#';
const TOOLS = ['backup.sh', 'verify-backup.sh', 'restore-backup.sh', 'database-contents.sh', 'mysql-defaults.php', 'server-reading.php', 'export-structure.sh'];
/** Which migrations passed on a copy, as the release records it. Written by a person after the report of `gcc:migrations:rehearse` was read. */
const REHEARSALS = 'database/data/migrations/rehearsals.json';
/** Data files whose licence is not settled: no package carries them, whoever builds it. The store reads its own copy from the source (`php artisan address:fetch-spl`). */
const NEVER_PACKAGED = ['database/data/address/cities.json', 'database/data/address/regions.json'];

exit(build($argv));

/** @param list<string> $argv */
function build(array $argv): int
{
    $options = [];
    $excluded = [];
    $outside = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $match) === 1) {
            if ($match[1] === 'exclude') {
                $excluded[] = ltrim((string) ($match[2] ?? ''), '/');

                continue;
            }
            if ($match[1] === 'outside') {
                $outside[] = ltrim((string) ($match[2] ?? ''), '/');

                continue;
            }
            $options[$match[1]] = $match[2] ?? true;
        }
    }

    $checkOnly = isset($options['check-only']);
    foreach ($checkOnly ? ['base', 'head'] : ['base', 'head', 'out'] as $required) {
        if (!isset($options[$required]) || $options[$required] === true) {
            fwrite(STDERR, "Usage: php build-overlay.php --base=REV --head=REV --out=DIR [--repo=.] [--archive] [--exclude=PATH]... [--outside=PATH]... [--unrehearsed=WHY]\n");
            fwrite(STDERR, "   or: php build-overlay.php --check-only --base=REV --head=REV [--repo=.]\n");

            return 2;
        }
    }
    $releaseOnly = array_keys(array_filter([
        '--out' => isset($options['out']),
        '--archive' => isset($options['archive']),
        '--outside' => $outside !== [],
        '--exclude' => $excluded !== [],
        '--unrehearsed' => isset($options['unrehearsed']),
    ]));
    if ($checkOnly && $releaseOnly !== []) {
        fwrite(STDERR, 'build-overlay: --check-only asks what a change needs before anybody has read it, so it takes none of '
            . implode(', ', $releaseOnly) . ". Build the package itself to answer a release-day question.\n");

        return 2;
    }

    try {
        $repo = realpath((string) ($options['repo'] ?? '.')) ?: throw new RuntimeException('--repo is not a directory.');
        $base = git($repo, ['rev-parse', '--verify', $options['base'] . '^{commit}']);
        $head = git($repo, ['rev-parse', '--verify', $options['head'] . '^{commit}']);
        if ($checkOnly) {
            return checkChange($repo, $base, $head);
        }
        $outside = array_values(array_unique($outside));
        $changes = changes($repo, $base, $head, $outside);
        [$changes, $excluded] = withoutExcluded($changes, array_values(array_unique($excluded)));
        assertScriptsAreTheOnesInTheRelease($repo, $head);
        $out = rtrim((string) $options['out'], '/');
        if (is_dir($out) && array_diff(scandir($out) ?: [], ['.', '..']) !== []) {
            throw new RuntimeException("{$out} already holds files, and a package must hold only this build. Use a new or empty directory.");
        }

        $manifest = ['format' => FORMAT, 'base' => $base, 'head' => $head, 'built_at' => gmdate('c'), 'files' => [], 'migrations' => []];
        if ($excluded !== []) {
            $manifest['excluded'] = $excluded;
        }
        $carried = array_values(array_filter(array_column($changes, 1), static fn (string $path): bool => isOutside($path)));
        assertEveryOutsideFlagIsUsed($outside, $carried);
        if ($carried !== []) {
            $manifest['outside'] = $carried;
        }
        $unrehearsed = unrehearsedMigrations($repo, $head, $changes, $options['unrehearsed'] ?? null);
        if ($unrehearsed !== null) {
            $manifest['unrehearsed'] = $unrehearsed;
        }
        foreach ($changes as [$status, $path]) {
            $content = git($repo, ['show', "{$head}:{$path}"], trim: false);
            $target = "{$out}/files/{$path}";
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                throw new RuntimeException("Could not create the directory for {$path}.");
            }
            file_put_contents($target, $content);

            $baseline = $status === 'M' ? git($repo, ['show', "{$base}:{$path}"], trim: false) : null;
            if ($baseline !== null) {
                keepBaseline("{$out}/base/{$path}", $baseline);
            }

            $manifest['files'][] = array_filter([
                'path' => $path,
                'status' => $status,
                'outside' => isOutside($path) ?: null,
                'strategy' => preg_match(LANGUAGE_FILE, $path) === 1 ? 'merge_language_keys' : 'replace',
                'mode' => fileMode($repo, $head, $path),
                'base_sha256' => $baseline === null ? null : hash('sha256', $baseline),
                'new_sha256' => hash('sha256', $content),
            ], static fn (mixed $value): bool => $value !== null);

            if (addsAMigration($status, $path)) {
                $manifest['migrations'][] = $path;
            }
        }

        file_put_contents("{$out}/MANIFEST.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        copy(__DIR__ . '/deploy.php', "{$out}/deploy.php");
        keepTools($out);
        checksums($out);
        if (isset($options['archive'])) {
            archive($out);
        }
    } catch (RuntimeException $exception) {
        fwrite(STDERR, 'build-overlay: ' . $exception->getMessage() . "\n");

        return 1;
    }

    echo count($manifest['files']) . " file(s) in {$out} (" . count(array_filter($manifest['files'], static fn (array $file): bool => $file['status'] === 'M')) . ' modified, ' . count(array_filter($manifest['files'], static fn (array $file): bool => $file['status'] === 'A')) . " added), built from {$base} to {$head}.\n";
    if (($manifest['outside'] ?? []) !== []) {
        echo 'Outside the application directories, because --outside said so: ' . implode(', ', $manifest['outside']) . ".\n";
    }

    if (isset($manifest['unrehearsed'])) {
        echo count($manifest['unrehearsed']['migrations']) . " migration(s) that no rehearsal names, because --unrehearsed said so: {$manifest['unrehearsed']['why']}\n";
    }

    return 0;
}

function addsAMigration(string $status, string $path): bool
{
    return $status === 'A' && (str_starts_with($path, 'database/migrations/') || str_starts_with($path, 'database/installation-tables/'));
}

/**
 * The migrations of the package that the release's record does not name as rehearsed, with the reason it is built all the same.
 *
 * @param list<array{0: string, 1: string}> $changes
 * @return array{why: string, migrations: list<string>}|null null when every one was rehearsed
 */
function unrehearsedMigrations(string $repo, string $head, array $changes, string|true|null $why): ?array
{
    $record = json_decode(git($repo, ['ls-tree', '--name-only', $head, '--', REHEARSALS]) === '' ? '{}' : git($repo, ['show', $head . ':' . REHEARSALS]), true);
    if (!is_array($record)) {
        throw new RuntimeException(REHEARSALS . " of {$head} cannot be read, so nobody can tell which migrations were rehearsed.");
    }
    $passed = array_column(array_filter($record['rehearsals'] ?? [], static fn (array $entry): bool => ($entry['result'] ?? null) === 'passed'), 'migration');
    $missing = [];
    foreach ($changes as [$status, $path]) {
        if (addsAMigration($status, $path) && !in_array(basename($path, '.php'), $passed, true)) {
            $missing[] = $path;
        }
    }

    if ($missing === [] && $why !== null) {
        throw new RuntimeException('--unrehearsed was given and every migration of the package was rehearsed. Leave it out, so that the manifest does not say otherwise.');
    }
    if ($missing === []) {
        return null;
    }
    if (!is_string($why) || trim($why) === '') {
        throw new RuntimeException(count($missing) . ' migration(s) of this release are not named by ' . REHEARSALS . ', so nobody ran them on a copy: ' . implode(', ', $missing)
            . '. Rehearse them (php artisan gcc:migrations:rehearse, docs/gcc/E01-REHEARSAL-RUNBOOK.md) and record the result, or build with --unrehearsed="<why>", which the manifest keeps.');
    }

    return ['why' => trim($why), 'migrations' => $missing];
}

/**
 * @param list<array{0: string, 1: string}> $changes
 * @param list<string> $excluded the paths --exclude named
 * @return array{0: list<array{0: string, 1: string}>, 1: list<string>} what is shipped, and every path left out (sorted)
 */
function withoutExcluded(array $changes, array $excluded): array
{
    $paths = array_column($changes, 1);
    $unknown = array_diff($excluded, $paths);
    if ($unknown !== []) {
        throw new RuntimeException('--exclude names a file the release does not ship: ' . implode(', ', $unknown) . '. Nothing was built, so that a mistake cannot let the file through.');
    }

    $left = array_values(array_unique([...$excluded, ...array_intersect(NEVER_PACKAGED, $paths)]));
    sort($left);

    return [array_values(array_filter($changes, static fn (array $change): bool => !in_array($change[1], $left, true))), $left];
}

/**
 * @param list<string> $outside the top-level directories, or exact paths, `--outside` named
 * @return list<array{0: string, 1: string}> [status, path] of what the overlay ships; throws on what it cannot
 */
function changes(string $repo, string $base, string $head, array $outside = []): array
{
    [$shipped, $problems] = examineChanges($repo, $base, $head, $outside);

    if ($problems !== []) {
        throw new RuntimeException("this release cannot be deployed as an overlay:\n  - " . implode("\n  - ", array_column($problems, 'message')));
    }
    if ($shipped === []) {
        throw new RuntimeException('the release changes no file that runs on the server.');
    }

    return $shipped;
}

/**
 * What an overlay can carry from this diff, and what it cannot. A problem's `tier` is `blocked` when the tool cannot deploy the
 * file at all and somebody has to act outside it, and `needs-outside-flag` when it can deploy the file as soon as `--outside`
 * names it. A release refuses both, in `changes` above; only `--check-only` tells the two apart, because to a reader of a single
 * change they are not the same news.
 *
 * @param list<string> $outside the top-level directories, or exact paths, `--outside` named
 * @return array{0: list<array{0: string, 1: string}>, 1: list<array{tier: string, message: string}>} what ships, and every problem in diff order
 */
function examineChanges(string $repo, string $base, string $head, array $outside): array
{
    $shipped = [];
    $problems = [];

    foreach (rawChanges(git($repo, ['diff', '--raw', '-z', '--no-renames', $base, $head], trim: false)) as $change) {
        $path = $change['path'];
        $status = $change['status'];
        $top = explode('/', $path)[0];

        if (isDevOnly($path)) {
            continue;
        }
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $path) === 1) {
            $problems[] = ['tier' => 'blocked', 'message' => json_encode($path, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . ' has a control character or a backslash in its name, which neither a checksum list nor a shell command can carry safely. Rename it.'];
        } elseif (in_array($path, ['composer.json', 'composer.lock', 'package.json', 'package-lock.json'], true)) {
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} changes: the dependency list differs, so the release needs `composer install` (or an npm build) that an overlay does not do."];
        } elseif ($status === 'D') {
            // Before the two branches below, which ask only WHERE the file is. A deleted file outside the application directories
            // satisfies both, and of the two sentences only this one is true of it: the change removes the file, and what the reader
            // needs to know is that an overlay never removes one. Both branches refuse, so which comes first changes the sentence,
            // not the outcome.
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} is deleted by the release: an overlay adds and modifies files, it never deletes one. Remove it by hand after the deployment, once you are sure nothing needs it."];
        } elseif (!in_array($top, SHIPPED_TOP_LEVEL, true) && !isOutside($path)) {
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} changes, and an overlay does not deploy anything outside " . implode(', ', SHIPPED_TOP_LEVEL) . ' or, with --outside, ' . implode(', ', OUTSIDE_TOP_LEVEL) . '. Deploy it by hand, deliberately.'];
        } elseif (isOutside($path) && !namedByAnOutsideFlag($path, $outside)) {
            $problems[] = ['tier' => 'needs-outside-flag', 'message' => "{$path} is outside the application directories. Add --outside={$top} (or --outside={$path}) if the release means to install it, after reading what it changes: a release that silently starts writing to {$top} must not install itself because nobody looked."];
        } elseif (in_array($change['mode'], ['120000', '160000'], true)) {
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} is " . ($change['mode'] === '120000' ? 'a symbolic link' : 'a submodule') . ', which an overlay cannot install faithfully. Set it up by hand.'];
        } elseif ($status === 'M' && $change['blob'] === $change['previous_blob']) {
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} changes only its file mode, which an overlay does not apply. Set it by hand."];
        } elseif ($status === 'M' && $change['previous_mode'] !== $change['mode']) {
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} changes its file mode as well as its content, and an overlay gives a mode only to a file it adds: the file would keep its old mode. Set the mode by hand, or make the change in two releases."];
        } elseif (!in_array($status, ['A', 'M'], true)) {
            $problems[] = ['tier' => 'blocked', 'message' => "{$path} has the change type '{$status}', which an overlay does not handle."];
        } else {
            $shipped[] = [$status, $path];
        }
    }

    usort($shipped, static fn (array $left, array $right): int => strcmp($left[1], $right[1]));

    return [$shipped, $problems];
}

/**
 * `--check-only`: what a single change asks of a deployment. It writes nothing and packages nothing.
 *
 * The diff starts where the change DIVERGED from `--base`, not at `--base` itself. A pull request whose target branch has moved
 * on would otherwise read as deleting every file the target gained since it branched, and a deletion is one of the things an
 * overlay cannot do -- so the check would report, as this change's doing, work this change has never touched.
 *
 * The two kinds of answer are not the same news to somebody reading one change, so they are not reported the same way. A
 * deletion, a dependency list, a symbolic link, a submodule, a mode change or a path outside every directory an overlay may
 * carry cannot be deployed by this tool at all: that is a finding about this change, printed, and the exit code is 1. A change
 * under `Modules/` or `public/` CAN be deployed, as soon as the person building the package names it with `--outside` after
 * reading it: that is what release day will need, printed, and the exit code stays 0.
 *
 * Neither tier changes what a release does. `changes()` above still refuses both, this mode suppresses nothing, excludes
 * nothing and allow-lists nothing, and a package built against the deployed commit still reports every file the server is
 * behind on.
 */
function checkChange(string $repo, string $base, string $head): int
{
    $divergedAt = git($repo, ['merge-base', $base, $head]);
    [$shipped, $problems] = examineChanges($repo, $divergedAt, $head, []);
    $cannotDeploy = messagesOfTier($problems, 'blocked');
    $needTheFlag = messagesOfTier($problems, 'needs-outside-flag');

    echo "From {$divergedAt} to {$head}: " . count($shipped) . ' file(s) an overlay deploys as it is, ' . count($needTheFlag)
        . ' a build must be told to carry with --outside, ' . count($cannotDeploy) . " it cannot deploy.\n";
    if ($needTheFlag !== []) {
        echo "Outside the application directories, which an overlay carries once somebody has read them:\n  - " . implode("\n  - ", $needTheFlag) . "\n";
    }
    if ($cannotDeploy === []) {
        echo "Nothing in this change is beyond what an overlay can deploy.\n";

        return 0;
    }

    fwrite(STDERR, 'build-overlay: this change asks for ' . count($cannotDeploy) . " thing(s) an overlay cannot do:\n  - " . implode("\n  - ", $cannotDeploy) . "\n");

    return 1;
}

/**
 * @param list<array{tier: string, message: string}> $problems
 * @return list<string>
 */
function messagesOfTier(array $problems, string $tier): array
{
    return array_values(array_column(array_filter($problems, static fn (array $problem): bool => $problem['tier'] === $tier), 'message'));
}

/**
 * `git diff --raw -z`: ":oldmode newmode oldblob newblob status" and the path, each ended by a NUL.
 *
 * @return list<array{status: string, path: string, mode: string, previous_mode: string, blob: string, previous_blob: string}>
 */
function rawChanges(string $output): array
{
    $fields = explode("\0", $output);
    $changes = [];
    for ($index = 0; isset($fields[$index + 1]) && $fields[$index] !== ''; $index += 2) {
        [$previousMode, $mode, $previousBlob, $blob, $status] = explode(' ', ltrim($fields[$index], ':'));
        $changes[] = ['status' => $status[0], 'path' => $fields[$index + 1], 'mode' => $mode, 'previous_mode' => $previousMode, 'blob' => $blob, 'previous_blob' => $previousBlob];
    }

    return $changes;
}

/**
 * deploy.php and the backup tools in the package are copied from the checkout this builder runs from, not read from the release. When the
 * release carries its own copy and it differs, the package would hold scripts nobody reviewed together with the files it ships: build
 * again from a checkout of the release.
 */
function assertScriptsAreTheOnesInTheRelease(string $repo, string $head): void
{
    $different = [];
    $lineEndingsOnly = true;
    foreach (['deploy.php', ...TOOLS] as $script) {
        try {
            $inRelease = git($repo, ['show', "{$head}:scripts/deploy/{$script}"], trim: false);
        } catch (RuntimeException) {
            continue;
        }
        $here = (string) file_get_contents(__DIR__ . '/' . $script);
        if ($inRelease !== $here) {
            $different[] = $script;
            $lineEndingsOnly = $lineEndingsOnly && str_replace("\r\n", "\n", $here) === $inRelease;
        }
    }

    if ($different !== [] && $lineEndingsOnly) {
        throw new RuntimeException(implode(', ', $different) . ' in this checkout have Windows line endings (git\'s core.autocrlf), and bash cannot run copies of the shell scripts that have them. Build from a Linux checkout, or set core.autocrlf=false and check the files out again.');
    }
    if ($different !== []) {
        throw new RuntimeException('the package would carry ' . implode(', ', $different) . ' from the checkout this builder runs from (' . __DIR__ . "), and the release {$head} has a different version of " . (count($different) === 1 ? 'it' : 'them') . ". Check out {$head} and build again.");
    }
}

/** Whether this path is in a directory a package carries only when `--outside` names it. */
function isOutside(string $path): bool
{
    return in_array(explode('/', $path)[0], OUTSIDE_TOP_LEVEL, true);
}

/**
 * Whether an `--outside` value covers this path: the top-level directory it is in, or the path itself. A value that is neither is a
 * value the build refuses, so a typed directory name cannot widen a package by accident.
 *
 * @param list<string> $outside
 */
function namedByAnOutsideFlag(string $path, array $outside): bool
{
    return in_array($path, $outside, true) || in_array(explode('/', $path)[0], $outside, true);
}

/**
 * An `--outside` that covers nothing the release ships refuses the build, for the reason `--exclude` does: the flag is a person saying
 * they looked at a particular change, and one that names nothing means they looked at something else.
 *
 * @param list<string> $outside
 * @param list<string> $carried every outside path the package holds
 */
function assertEveryOutsideFlagIsUsed(array $outside, array $carried): void
{
    $unused = array_values(array_filter($outside, static fn (string $flag): bool => !in_array($flag, $carried, true)
        && array_filter($carried, static fn (string $path): bool => explode('/', $path)[0] === $flag) === []));

    if ($unused !== []) {
        throw new RuntimeException('--outside names something the release does not change outside the application directories: ' . implode(', ', $unused) . '. Nothing was built, so that a mistake cannot read as a file having been looked at.');
    }
}

function isDevOnly(string $path): bool
{
    foreach (DEV_ONLY as $prefix) {
        if ($path === $prefix || str_starts_with($path, $prefix)) {
            return true;
        }
    }

    return false;
}

function fileMode(string $repo, string $revision, string $path): string
{
    return str_starts_with(git($repo, ['ls-tree', $revision, '--', $path]), '100755') ? '0755' : '0644';
}

function keepBaseline(string $target, string $content): void
{
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('Could not create the directory for ' . $target . '.');
    }
    file_put_contents($target, $content);
}

/** The backup scripts go in the package so they can be run before it is installed; they stay in tools/ and never reach the application. */
function keepTools(string $out): void
{
    if (!is_dir("{$out}/tools") && !mkdir("{$out}/tools", 0755, true)) {
        throw new RuntimeException('Could not create tools/.');
    }
    foreach (TOOLS as $tool) {
        if (!copy(__DIR__ . '/' . $tool, "{$out}/tools/{$tool}")) {
            throw new RuntimeException("Could not add {$tool} to the package.");
        }
    }
}

/** Writes SHA256SUMS for the package, so an upload can be checked with `sha256sum -c SHA256SUMS`. */
function checksums(string $out): void
{
    $lines = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($out, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $relative = ltrim(substr($file->getPathname(), strlen($out)), '/');
        if ($file->isFile() && $relative !== 'SHA256SUMS') {
            $lines[$relative] = hash_file('sha256', $file->getPathname()) . '  ' . $relative;
        }
    }
    ksort($lines);
    file_put_contents("{$out}/SHA256SUMS", implode("\n", $lines) . "\n");
}

function archive(string $out): void
{
    if (!class_exists(PharData::class)) {
        throw new RuntimeException('--archive needs the phar extension; zip or tar the directory by hand.');
    }

    $tar = $out . '.tar';
    @unlink($tar);
    @unlink($tar . '.gz');
    @unlink($tar . '.gz.sha256');
    $phar = new PharData($tar);
    $phar->buildFromDirectory($out);
    $phar->compress(Phar::GZ);
    unlink($tar);

    // The anchor a person checks the download against, made where the archive is: `sha256sum -c` from its directory.
    file_put_contents($tar . '.gz.sha256', hash_file('sha256', $tar . '.gz') . '  ' . basename($tar . '.gz') . "\n");
}

/** @param list<string> $arguments */
function git(string $repo, array $arguments, bool $trim = true): string
{
    $process = proc_open(['git', '-C', $repo, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('git could not be started.');
    }

    $output = (string) stream_get_contents($pipes[1]);
    $error = (string) stream_get_contents($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('git ' . implode(' ', $arguments) . ' failed: ' . trim($error));
    }

    return $trim ? trim($output) : $output;
}

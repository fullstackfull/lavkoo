<?php

/**
 * Which test files name the things a change touched -- the local net to run before a commit.
 *
 * Written on 2026-12-08 because the net run before `67a765b0` was narrower than the change: `tests/Feature/Notifications` and
 * `tests/Unit/{Ci,Architecture}` were run, and `tests/Unit/Storefront` -- which holds the census that asserts the EXACT list of files
 * naming `StorefrontMarketingStop` -- was not. CI caught it, which is CI's job, but a red push is a slower way to learn it than a grep.
 *
 * Usage, from the repository root:
 *
 *     php docs/gcc/tools/which_tests_name.php                 # the files `git diff HEAD --name-only` reports
 *     php docs/gcc/tools/which_tests_name.php app/Foo.php ...  # named files instead
 *
 * It prints the test FILES that name the class, trait, interface or enum DECLARED by each changed PHP file, the directories those files
 * are in, and a phpunit command. A file that declares no class -- a generator script, a workflow, a register this programme generates --
 * is looked up BY ITS PATH, because that is how a test names such a thing: `MigrationRegisterIsCompleteTest` names
 * `docs/gcc/tools/build_migration_register.php`, and the citation guard names `docs/gcc/app-repository-citations.json`. A name counts
 * however it is written, a path string included -- which is what would have caught that
 * push: the census names the broadcast controller as `'app/Http/Controllers/Admin/Notification/NotificationController.php'`, twice, in
 * the version of the file that was live at `67a765b0` (`git show 67a765b0:tests/Unit/Storefront/NotificationTypeRegistryTest.php | grep
 * -c NotificationController` answers 2), and that controller was one of the changed files.
 *
 * The FILE column is what a session hands to phpunit, so it must be runnable AS PRINTED. For a while it was not: the grep covers all
 * of `tests/`, so a helper -- a trait or a scanner under `tests/Support` -- could be printed beside the test classes, and phpunit
 * answers `Class CallsSellerProductApi cannot be found in ...`, runs ZERO tests, and EXITS 0. That is the worst failure an instrument
 * of this kind can have: a session that reads the exit code and not the output records a net as passed when nothing ran at all. It cost
 * one such run on 2026-12-12, on a change whose printed list held nine support files.
 *
 * Dropping the helpers would have thrown away a real signal, because a trait that names a changed class is named in turn by the tests
 * that `use` it, and those are the tests that exercise the change. So a helper is EXPANDED instead: looked up by its own declared name,
 * replaced in the table by the test files that name it, and listed separately with a count, so the reader can see the path the signal
 * took. The directory column was always safe -- phpunit's directory scan filters by the `Test.php` suffix -- and `tests/Support` now
 * leaves it too, since nothing there is a test.
 *
 * It is a suggestion, not a gate: a test can exercise code without naming it -- through a route, a container binding or a string the
 * scan cannot connect to a class -- so a green net here is not proof that nothing else broke. The suite in CI is that.
 */

$root = dirname(__DIR__, 3);
chdir($root);

$changed = array_slice($argv, 1);

if ($changed === []) {
    exec('git diff HEAD --name-only', $changed);
    exec('git ls-files --others --exclude-standard', $untracked);
    $changed = array_merge($changed, $untracked ?? []);
}

/**
 * The kinds of file a test in this repository can name: code, the data registers this programme generates, the documents its guards read,
 * and the workflow the CI guards read. A `.php`-only filter had been quietly dropping the rest -- so a session that changed
 * `table-ownership.json` or `ci.yml` was told nothing names it, by the very net that exists to answer that question.
 */
const LOOKED_UP = ['.php', '.json', '.md', '.yml', '.yaml'];

$changed = array_values(array_filter(
    $changed,
    static fn (string $path): bool => !str_starts_with($path, 'tests/')
        && is_file($path)
        && array_filter(LOOKED_UP, static fn (string $kind): bool => str_ends_with($path, $kind)) !== [],
));

if ($changed === []) {
    fwrite(STDERR, 'No changed ' . implode('/', LOOKED_UP) . " files outside tests/ to look up.\n");
    exit(0);
}

$needles = [];

foreach ($changed as $path) {
    $source = (string) file_get_contents($path);

    // The DECLARED name only, and only in a PHP file. Constants were tried first and are deliberately not looked up: `TABLE`, `TYPE`,
    // `COLUMN` and `SETTING` are what this codebase calls its constants, so they match hundreds of test files and the answer becomes
    // "run everything", which is not an answer. A test that exercises a class almost always names the class or a class that names it.
    //
    // The `.php` condition is not tidiness. This pattern was applied to every looked-up file for one pass, and the documents of this
    // programme are English: `docs/gcc/EXECUTION_STATE.md` says "trait set, every creation `hasTable`-guarded", which the pattern read
    // as a declaration of a type called `set`, which 1,446 of this repository's test files name somewhere. The net's answer to a changed
    // document was the whole suite -- the same non-answer the constants were dropped for, from a sentence in prose.
    $declared = str_ends_with($path, '.php')
        ? declaredNameIn($source)
        : null;

    if ($declared !== null) {
        $needles[$declared] = $path;

        continue;
    }

    // A file that declares no class is looked up by its PATH, which is how a test can name it at all: the generators under
    // `docs/gcc/tools/` are scripts of plain functions, and `MigrationRegisterIsCompleteTest` holds the path of one of them in a
    // constant and runs it. Without this the net answered "no test file names any of them" for a changed generator, which is the one
    // answer that reads as "nothing checks this" when something does.
    $needles[$path] = $path;

    $byPath[$path] = true;
}

$hits = [];

foreach ($needles as $needle => $from) {
    foreach (namedIn((string) $needle) as $file) {
        $hits[$file][(string) $needle] = true;
    }
}

// A guard over a SET of files names the set and not one of them: the tracker guards read `docs/gcc/tracker`, so a changed card is named by
// nothing under its own path while two of them would go red for it. So a file looked up by path and found by nothing falls back to its
// DIRECTORY -- and only then, because a directory names every test that cites any file in it, which for a file something does name would
// bury the answer in tests that merely mention a neighbour.
foreach (array_keys($byPath ?? []) as $path) {
    if (isset($hits[$path]) || hasAHit($hits, (string) $path)) {
        continue;
    }

    $directory = dirname((string) $path);

    if ($directory === '.' || $directory === '') {
        continue;
    }

    $needles[$directory] = $path;

    foreach (namedIn($directory) as $file) {
        $hits[$file][$directory] = true;
    }
}

// A hit that is not a test CLASS is a helper -- a trait or a scanner under `tests/Support` -- and handing one to phpunit is fatal:
// it answers `Class X cannot be found in ...`, runs NOTHING, and exits 0. A session that reads the exit code and not the output
// records that as a green net. So each helper is expanded to the test files that name IT, which are the tests that `use` the trait and
// therefore the tests that exercise the changed code through it. The signal is kept; only the unrunnable path leaves the command.
$throughAHelper = [];
$seen = [];

while (true) {
    $helpers = array_filter(
        array_keys($hits),
        static fn (string $file): bool => !str_ends_with($file, 'Test.php') && !isset($seen[$file]),
    );

    if ($helpers === []) {
        break;
    }

    foreach ($helpers as $helper) {
        $seen[$helper] = true;
        $why = implode(', ', array_keys($hits[$helper]));
        unset($hits[$helper]);

        $name = declaredNameIn((string) file_get_contents($helper)) ?? $helper;

        foreach (namedIn($name) as $file) {
            if ($file === $helper) {
                continue;
            }

            $hits[$file][$helper . ' (' . $why . ')'] = true;
            $throughAHelper[$helper][$file] = true;
        }
    }
}

// One helper's expansion can name ANOTHER helper, which puts it back in the table after its own turn has passed -- so the table is
// swept once more at the end. Without this two support files survived into the printed command, which is the whole defect again.
foreach (array_keys($hits) as $file) {
    if (!str_ends_with((string) $file, 'Test.php')) {
        unset($hits[$file]);
    }
}

ksort($hits);

echo 'Changed: ' . implode(', ', $changed) . "\n";
echo 'Looked up: ' . implode(', ', array_keys($needles)) . "\n\n";

if ($hits === []) {
    echo "No test file names any of them. Write one, or say in the commit why none is needed.\n";
    exit(0);
}

$directories = [];

foreach ($hits as $file => $names) {
    printf("%-78s %s\n", $file, implode(', ', array_keys($names)));
    $directories[dirname((string) $file)] = true;
}

if ($throughAHelper !== []) {
    echo "\nThrough a helper (the file names the change; these tests name the helper):\n";

    foreach ($throughAHelper as $helper => $files) {
        printf("  %-62s -> %d test file(s)\n", $helper, count($files));
    }
}

$directories = array_keys($directories);
sort($directories);

echo "\nDirectories: " . implode(' ', $directories) . "\n";
echo "\n  ./vendor/bin/phpunit " . implode(' ', array_keys($hits)) . "\n";
echo "\n  ./vendor/bin/phpunit " . implode(' ', $directories) . "\n";
echo "\nA phpunit run that prints no `Tests:` line ran nothing, whatever it exited with.\n";

/** @return string|null the class, trait, interface or enum this PHP source declares, if it declares one */
function declaredNameIn(string $source): ?string
{
    $found = preg_match('/^\s*(?:final\s+|abstract\s+|readonly\s+)*(?:class|trait|interface|enum)\s+(\w+)/m', $source, $m) === 1;

    return $found ? $m[1] : null;
}

/** @return list<string> the test files that name this needle */
function namedIn(string $needle): array
{
    exec('grep -rl --include=*.php ' . escapeshellarg($needle) . ' tests 2>/dev/null', $files);

    return $files;
}

/**
 * Did anything name this path already?
 *
 * @param array<string, array<string, true>> $hits
 */
function hasAHit(array $hits, string $path): bool
{
    foreach ($hits as $names) {
        if (isset($names[$path])) {
            return true;
        }
    }

    return false;
}

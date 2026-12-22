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
 * A guard that RUNS A GENERATOR is the one shape neither the name lookup nor the directory fallback can reach, and it cost two reds on
 * `4df28848`. `MigrationRegisterIsCompleteTest` names `docs/gcc/tools/build_migration_register.php` and the register it writes; the
 * generator walks all of `tests/` and counts, per migration, the test files that name what it made -- so a test file that names one of
 * those things moves the register and turns the guard red, while the change's own test files are the files the net deliberately does not
 * look up. (Measured both ways on 2026-12-13: the register was stale at `4df28848` and four of its counts moved, 734 to 735, 96 to 97 and
 * 725 to 727; the test file added at `d3a65fda` names nothing a migration made and moved nothing. Which of the two a new file is cannot be
 * known without running the generator, which is the argument for selecting its guard rather than guessing.) `ExecutiveAssessmentIsCurrentTest` is the same shape one hop further out: it names
 * `refresh_executive_assessment.php`, which runs `docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which counts
 * `docs/gcc/tracker`. Neither was in that commit's 416-file list. So the trees each generator reads are resolved from the generator's own
 * source, a generator whose tree holds a changed file becomes a needle, and the closure runs over the generators as well, because one
 * script runs another. This pass reads the change WHOLE -- test files included -- and a change that is nothing but a new test file is now
 * answered with the three guards it moves, where it used to print `No changed ... files outside tests/ to look up` and exit 0.
 *
 * The two defects of 2026-12-17, which between them made the net answer THE WHOLE SUITE for a change to one seller API controller --
 * 1,560 files, which is no answer at all, and the shape that had cost a session a hand-built run of 3,079 tests the day before.
 *
 * The first is the bare class name. `OrderController` is declared by seven files of this codebase and `ProductController` by seven more,
 * so a test holding the bare word may be about any of the seven, and the answer for a change to one held all 76 files holding the word.
 * The tests here name the one they mean by its path, so the tail that tells the namesakes apart is looked up as well: 12 test files hold
 * `RestAPI/v2/seller/OrderController` and 5 the same with backslashes, against 76 for the bare name. That list is printed as a command of
 * its own, and the ambiguity is reported, because the bare name is kept -- a test that names the class and nothing else is still evidence.
 *
 * The second is that the helper expansion was a CLOSURE and not one hop. It ran until nothing new appeared, which is until it reached
 * `tests/TestCase.php`, and every test in this suite extends that. The chain printed beside one Odoo screen was
 * `tests/TestCase.php (BuildsAdminEmployees.php (BuildsFulfillmentSchema.php (GrantsSellerMarkets.php (OrderController))))` -- four hops
 * from a seller order controller to an Odoo screen, whose first hop is a sentence in a docblock. Measured that day: unbounded 1,560 rows,
 * three hops 438, two 206, one 113. Every one of the 1,560 was selected through a nested chain, so there was no part of that answer the
 * degeneration had not reached. The expansion now follows the helpers a NEEDLE found and reports the rest with their own reach, so a
 * reader who finds one hop too thin can follow a named chain by hand.
 *
 * The guard over the expansion, `test_a_helper_that_names_the_change_is_replaced_by_the_tests_that_name_the_helper`, had been green
 * throughout: it asserts that every user of one helper trait is in the answer, which an answer of every test file satisfies the way a
 * haystack satisfies a needle. It now also asserts the answer is under half the suite, which is the assertion that would have failed.
 *
 * One measurement was taken and NOT acted on. Matching only outside comments, as `namedAsAPathIn()` does for a path, would drop the
 * docblock hop that starts the chain above -- and also 14 of the 76 `OrderController` namers, among them
 * `WhoMayMoveADeliveredOrderTest` and `AnEditedOrdersMoneyIsSettledBeforeItMovesTest`, whose docblocks cite the controller by name while
 * their bodies drive its routes. A citation in a docblock is how the tests of this programme say what they are about, so for a CLASS name
 * prose is evidence, where for a PATH it is not. The rule was measured, rejected, and is written down here so it is not tried again.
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

/**
 * The top-level directories whose BARE name is a path in this codebase and nothing else, so a guard that walks the tree holds it as a
 * quoted literal and the slash condition below must be lifted for it.
 *
 * `tests` is the only one measured so far. On 2026-12-14 the quoted literal `'tests'` appeared in 18 test files and every one of the 18
 * walks that tree (`RecursiveDirectoryIterator(base_path('tests'))`, `private const TREE = 'tests'`, `filesNamed('tests', ...)`); there
 * was no other reading of the word. `'app'` selects 125 test files and is also a config key, a disk name and a role name, which is why
 * the bare rule was measured and rejected in the hundred and forty-second pass; `'public'` selects 60, `'routes'` 38, `'storage'` and
 * `'database'` 29 each, `'config'` 26. None of those is added here without the same reading of what the word means in each hit.
 *
 * Why it matters: `FixturesKeepProductionsNullabilityTest` and `InlineTablesDoNotDivergeFurtherFromProductionTest` both hold
 * `private const TREE = 'tests'`, so a fixture made faithful moves their census and the net could not name them. `d42b91cf` made six
 * fixtures faithful, left the first guard's ceiling stale, and that failure reached CI (run 49263289346, job 151562797061) instead of
 * this tool.
 */
const BARE_TREES_THAT_ARE_ONLY_PATHS = ['tests'];

// The generator pass reads the change WHOLE, test files included, because a generator that walks `tests/` is moved by a new test file and
// by nothing else: that is how `MigrationRegisterIsCompleteTest` went red on `4df28848` for a commit whose only register-moving file was
// the test it added. The lookup below then drops the test files, as it always has -- a test is what the net is looking FOR.
$allChanged = array_values(array_filter($changed, 'is_file'));
$generators = generatorsReading($allChanged);

$changed = array_values(array_filter(
    $changed,
    static fn (string $path): bool => !str_starts_with($path, 'tests/')
        && is_file($path)
        && array_filter(LOOKED_UP, static fn (string $kind): bool => str_ends_with($path, $kind)) !== [],
));

if ($changed === [] && $generators === []) {
    fwrite(STDERR, 'No changed ' . implode('/', LOOKED_UP) . " files outside tests/ to look up.\n");
    exit(0);
}

$needles = [];

/** @var array<string, list<string>> a class name several files declare => the files that declare it */
$ambiguous = [];

/** @var array<string, true> the needles that are a PATH fragment, which are looked up with either separator */
$precise = [];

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

        // A bare class name is ambiguous whenever more than one file declares it, and in this codebase that is the normal case for a
        // controller: `OrderController` is declared by seven files and `ProductController` by seven more. A test file holding the bare
        // word may be about any of the seven, so the answer for a change to one of them held all 76 files that hold the word -- and a
        // helper holding it in a docblock started the chain that made the answer the whole suite. The tests of this programme name the
        // one they mean by its PATH, in a string or in a namespace, so the tail that tells the namesakes apart is looked up as well:
        // measured on 2026-12-17, `RestAPI/v2/seller/OrderController` selects 12 test files and `RestAPI/v3/seller/ProductController`
        // 26, against 76 and 60 for the bare names. The bare name is kept -- a test that names the class and nothing else is still
        // evidence -- and the ambiguity is reported, so a reader knows which rows are certainly about this file.
        $declarers = filesDeclaring($declared);

        if (count($declarers) > 1) {
            $ambiguous[$declared] = $declarers;
            $fragment = whatTellsThemApart(path: $path, declarers: $declarers);

            if ($fragment !== null) {
                $needles[$fragment] = $path;
                $precise[$fragment] = true;
            }
        }

        // A CONTROLLER is also named by the URL it serves, and a Feature test that drives a route by URL names no class at all. That
        // blind spot cost a CI round: `V3PosPaidAmountGuardTest` posts to `/api/v3/seller/pos/place-order` and holds the word
        // `POSController` nowhere, so DR-7(a) -- a change to that very controller -- ran a green local net of 2,024 tests and then went
        // red in five CI shards on that one file. Measured over that change: **20 test files drive a v3 seller POS route by URL and the
        // net named 13 of them**, the three real test files missed being `TheTillOfAStoppedMarketSellsNothingTest`,
        // `ATillWalletDebitNamesItsSaleTest` and `V3PosPaidAmountGuardTest`.
        foreach (routeUrlsServedBy($declared) as $url) {
            $needles[$url] = $path;
            $precise[$url] = true;
        }

        continue;
    }

    // A file that declares no class is looked up by its PATH, which is how a test can name it at all: the generators under
    // `docs/gcc/tools/` are scripts of plain functions, and `MigrationRegisterIsCompleteTest` holds the path of one of them in a
    // constant and runs it. Without this the net answered "no test file names any of them" for a changed generator, which is the one
    // answer that reads as "nothing checks this" when something does.
    $needles[$path] = $path;

    $byPath[$path] = true;
}

// A guard that RUNS A GENERATOR is named by nothing the generator reads. `MigrationRegisterIsCompleteTest` names
// `docs/gcc/tools/build_migration_register.php` and the register it writes, and nothing else; the generator walks all of `tests/`
// (`testSources()`, line 651), so a new test file can change the register and turn that guard red. `ExecutiveAssessmentIsCurrentTest`
// is the same shape one hop further out: it names `refresh_executive_assessment.php`, which runs
// `docs/gcc/audits/2026-11-24-post-merge-assessment/count.php`, which counts `docs/gcc/tracker`. Both went red on `4df28848` for a
// change whose net list held 416 files and neither of them (`grep -c` answered 0 and 0), because the net asks what a change NAMES and a
// tree is named by none of its files.
//
// So the trees each generator reads are resolved, and a generator that reads a tree a changed file is IN becomes a needle itself -- which
// selects the tests that name it. The closure runs over the generators too, because one script runs another: the counter is reached from
// the assessment's refresh tool and not from the tracker directly. `$generators` is built above, from the unfiltered change.
foreach (array_keys($generators) as $generator) {
    $needles[$generator] = $generator;
}

$hits = [];

foreach ($needles as $needle => $from) {
    $found = isset($precise[$needle]) ? namedByEitherSeparatorIn((string) $needle) : namedIn((string) $needle);

    foreach ($found as $file) {
        $hits[$file][(string) $needle] = true;
    }
}

// A guard over a TREE names the tree and nothing in it, and neither lookup above can reach it. `NoSecondStockEngineTest` holds
// `app/Services/Storefront` and `app/Services/Catalog` and asks which files of those trees name the stock figure at all; it names no
// class, so the class lookup misses it, and the directory fallback below cannot help either, because that fires only for a file nothing
// names and a service of this programme is named by its own tests. So when `TheVariantsASellerFormPosts` was added to that tree, the
// net's answer held neither that guard nor the second guard of the same tree, and the census went red in CI on `75cf9f0d` -- in ALL
// SEVEN required test jobs, each with that one failure, on a head that then merged.
//
// Every ancestor directory of a changed file is therefore looked up, with ONE condition that is the whole difference between this rule
// and the named-directory rule measured and rejected in the hundred and forty-second pass: the ancestor must have a slash in it, so the
// top-level name is never a needle. `'app'`, `'public'`, `'storage'` and `'config'` are also config keys, disk names and role names in
// this codebase, and a bare one selected 123 test files for any change under `app/`. A literal with a slash is a path and nothing else.
//
// And the match is on the QUOTED literal, not on the text: measured on 2026-12-13, `app/Services/Catalog` appears somewhere in 108 test
// files and inside quotes in 2. Prose discusses paths; a guard that reads a tree holds it as a string. Across seven representative
// changed paths the quoted rule selected between 2 and 7 test files each, where the text rule selected between 33 and 142.
//
// Read from the unfiltered change, as the generator pass is, so that adding a file under `tests/` also reaches the guards that name
// that directory -- which is the shape of the four meta-guard reds a new unit directory caused on run 47919429049.
foreach ($allChanged as $path) {
    foreach (directoriesAbove((string) $path) as $directory) {
        $needles[$directory] = $path;

        foreach (namedAsAPathIn($directory) as $file) {
            $hits[$file][$directory] = true;
        }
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
$notFollowed = [];

// ONE HOP, not a closure, and this is the whole of the second defect of 2026-12-17. The argument for expanding a helper is one hop long:
// a trait that names a changed class is named in turn by the tests that `use` it, and those tests exercise the change through it. The
// loop that did the expanding was unbounded for a different reason -- one helper's expansion can name another, which put it back in the
// table after its own turn had passed and left an unrunnable support file in the printed command -- and the sweep below already answers
// that. Following the chain further is sound in logic and useless in fact: `tests/TestCase.php` names `BuildsAdminEmployees`, which is
// reached from `BuildsFulfillmentSchema`, which is reached from a helper that names the change, and EVERY test extends `TestCase`. So
// the answer became the suite. The chain the tool printed for one Odoo screen was, verbatim:
//
//     tests/TestCase.php (BuildsAdminEmployees.php (BuildsFulfillmentSchema.php (GrantsSellerMarkets.php (OrderController))))
//
// Four hops from a seller order controller to an Odoo screen, and the first hop is a sentence in a docblock. Measured for a change to
// `RestAPI/v2/seller/OrderController.php`: unbounded 1,560 rows -- the whole suite, every one of them selected through a nested chain --
// three hops 438, two hops 206, one hop 113. So the helpers a NEEDLE found are expanded, and a helper that arrives in an expansion is
// reported with its own reach instead, where a reader can follow it by hand if the one hop was not enough.
$namedTheChange = array_values(array_filter(
    array_keys($hits),
    static fn (string $file): bool => !str_ends_with($file, 'Test.php'),
));

foreach ($namedTheChange as $helper) {
    $why = implode(', ', array_keys($hits[$helper]));
    unset($hits[$helper]);

    $name = declaredNameIn((string) file_get_contents($helper)) ?? $helper;

    foreach (namedIn($name) as $file) {
        if ($file === $helper) {
            continue;
        }

        if (!str_ends_with($file, 'Test.php')) {
            // Unless it named the change itself, in which case its own turn in this loop has expanded it already and reporting it as a
            // chain not followed would be false: three of the nine lines of the first run said that of a helper standing in the
            // expansion report two sections above.
            if (!in_array($file, $namedTheChange, true)) {
                $notFollowed[$file][$helper] = true;
            }

            continue;
        }

        $hits[$file][$helper . ' (' . $why . ')'] = true;
        $throughAHelper[$helper][$file] = true;
    }
}

// A support file can still be in the table from a needle of its own -- the directory fallback greps all of `tests` -- so the table is
// swept once more at the end. Without this two support files survived into the printed command, which is the whole first defect again.
foreach (array_keys($hits) as $file) {
    if (!str_ends_with((string) $file, 'Test.php')) {
        unset($hits[$file]);
    }
}

/*
 * The change's OWN test files, which until round 25-U were among this tool's needles and never in its answer.
 *
 * Measured that day on the one test file R25-U edited: `php docs/gcc/tools/which_tests_name.php
 * tests/Feature/Catalogue/OnePriceWriteTouchesOneRowTest.php` printed twenty-five test files and not that one. A session that runs the
 * printed command and nothing else therefore does not run the test it has just written, which is a net narrower than the change -- the
 * defect this tool was written for -- in the one place nobody thought to look. It has cost nothing so far only because every round of
 * this programme has run the edited file by hand as well, and two of them ran it only because another test happened to name its
 * directory. `$allChanged` is already filtered by `is_file`, so a DELETED test file cannot reach this: phpunit is handed paths, and one
 * that is gone makes it refuse the whole run rather than skip the file.
 */
foreach ($allChanged as $changedPath) {
    if (str_starts_with($changedPath, 'tests/') && str_ends_with($changedPath, 'Test.php')) {
        $hits[$changedPath]['the change itself'] = true;
    }
}

ksort($hits);

echo 'Changed: ' . implode(', ', $allChanged) . "\n";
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

if ($generators !== []) {
    echo "\nThrough a generator (the guard names the tool; the tool reads a tree your change is in):\n";

    foreach ($generators as $generator => $tree) {
        printf("  %-62s reads %s\n", $generator, $tree);
    }
}

if ($throughAHelper !== []) {
    echo "\nThrough a helper (the file names the change; these tests name the helper):\n";

    foreach ($throughAHelper as $helper => $files) {
        printf("  %-62s -> %d test file(s)\n", $helper, count($files));
    }
}

if ($ambiguous !== []) {
    echo "\nDeclared by several files (a row found by the bare name alone may be about any of them):\n";

    foreach ($ambiguous as $name => $declarers) {
        printf("  %-24s declared by %d files: %s\n", $name, count($declarers), implode(', ', $declarers));
    }
}

if ($notFollowed !== []) {
    echo "\nNot followed (reached THROUGH a helper, so one hop from the change already; follow one by hand if the list above is thin):\n";

    foreach ($notFollowed as $file => $from) {
        $reach = array_filter(
            namedIn(declaredNameIn((string) file_get_contents((string) $file)) ?? (string) $file),
            static fn (string $named): bool => str_ends_with($named, 'Test.php'),
        );

        printf("  %-56s %4d test file(s) name it, via %s\n", $file, count($reach), array_key_first($from));
    }
}

$directories = array_keys($directories);
sort($directories);

echo "\nDirectories: " . implode(' ', $directories) . "\n";
echo "\n  ./vendor/bin/phpunit " . implode(' ', array_keys($hits)) . "\n";
echo "\n  ./vendor/bin/phpunit " . implode(' ', $directories) . "\n";
echo "\nA phpunit run that prints no `Tests:` line ran nothing, whatever it exited with.\n";

// The rows a PATH needle found, which for a class several files declare are the only rows certainly about the changed one. Printed as a
// command of its own because that is the list a session runs first when the bare name's answer is too wide to run at all.
$certainly = array_keys(array_filter(
    $hits,
    static function (array $names) use ($precise): bool {
        foreach (array_keys($names) as $name) {
            if (isset($precise[$name])) {
                return true;
            }
        }

        return false;
    },
));

if ($certainly !== []) {
    echo "\nNamed by the path that tells the namesakes apart, so certainly about THIS file:\n";
    echo "\n  ./vendor/bin/phpunit " . implode(' ', $certainly) . "\n";
}

// Both commands above run on SQLite, because phpunit.xml pins it with `<server name="DB_CONNECTION" value="sqlite"/>`, and a
// <server> entry WINS over the environment. So `DB_CONNECTION=mysql ... ./vendor/bin/phpunit` is still SQLite, silently, and a
// fixture-type change proved that way is not proved at all. On 2026-12-14 four runs of round 21 were recorded as MariaDB and had
// run on SQLite; CI never had the bug (every MySQL job passes -c phpunit.mysql.xml, and
// CiEveryTestDirectoryRunsOnARealEngineTest counts a job as a real-engine job only if it does), but nothing told a session the
// same thing, so this tool now does. EXPECT_DB_DRIVER=mysql makes a run that fell back to SQLite fail instead of passing quietly.
echo "\nOn a real engine -- a type, a width or a bound is only proved here:\n";
echo "\n  DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=pharmacy_testing DB_USERNAME=<user> DB_PASSWORD=<password> \\\n";
echo "    DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql ./vendor/bin/phpunit -c phpunit.mysql.xml " . implode(' ', array_keys($hits)) . "\n";
echo "\nWithout `-c phpunit.mysql.xml` that run is SQLite whatever DB_CONNECTION says: phpunit.xml pins it.\n";

/** @return string|null the class, trait, interface or enum this PHP source declares, if it declares one */
/**
 * The route URLs a controller serves, so a test that drives one by URL is in the net for a change to that controller.
 *
 * Read in two steps, and NEITHER of them parses braces -- a brace-counting reader of PHP source is the kind of fragile pattern this
 * tool's own history argues against:
 *
 *  1. In each route file, the lines after `Route::controller(<Class>::class)` up to the next `Route::controller(` or `Route::group(`
 *     give the SEGMENTS: the first string argument of each `Route::get|post|put|patch|delete|match|any(`. Over-collecting a segment that
 *     belongs to the next block only WIDENS the net, which is the safe direction for a net; under-collecting is the defect being fixed.
 *  2. Each segment is resolved against `tests/Fixtures/routes-on-main.txt` -- the route list this repository already keeps and guards --
 *     by taking every URI that ENDS with `/<segment>`. So the prefixes are not assembled here either; they come from the live list.
 *
 * A segment that resolves to no URI is dropped rather than guessed at, and one that resolves to several contributes all of them: a
 * `products` under two prefixes is two real URLs and a test naming either is about this controller.
 *
 * @return list<string>
 */
function routeUrlsServedBy(string $class): array
{
    $segments = [];

    foreach (glob(dirname(__DIR__, 3) . '/routes/{,*/,*/*/,*/*/*/}*.php', GLOB_BRACE) ?: [] as $routeFile) {
        $lines = file($routeFile) ?: [];
        $inside = false;

        foreach ($lines as $line) {
            if (preg_match('/Route::controller\\(\\s*(?:[\\w\\\\]+\\\\)?' . preg_quote($class, '/') . '::class/', $line) === 1) {
                $inside = true;

                continue;
            }

            if ($inside && preg_match('/Route::(?:controller|group)\(/', $line) === 1) {
                $inside = false;
            }

            if ($inside && preg_match('/Route::(?:get|post|put|patch|delete|match|any)\\(\\s*[\'"]([^\'"]+)[\'"]/', $line, $found) === 1) {
                $segment = trim($found[1], '/');

                // A segment must be DISTINCTIVE, which here means hyphenated, and that is the same argument this tool already makes
                // about a bare class name and a bare tree name. Measured on POSController before the rule: its segments include
                // `products`, `customers` and `/`, and resolving those against the route list gave 23 needles -- `products`, `/`,
                // `admin/reviews/search-product`, `api/platform-admin/v1/products` -- of which `products` alone selects most of the
                // suite. That is the whole-suite non-answer the tool was written to stop giving. `place-order`, `get-invoice`,
                // `get-categories`, `product-list` and `customer-store` survive the rule and are what a test about this till holds.
                if (!str_contains($segment, '-')) {
                    continue;
                }

                $segments[$segment] = true;
            }
        }
    }

    if ($segments === []) {
        return [];
    }

    $urls = [];
    $routeList = @file(dirname(__DIR__, 3) . '/tests/Fixtures/routes-on-main.txt') ?: [];

    foreach ($routeList as $row) {
        $uri = trim(explode('|', $row, 2)[0]);
        $uri = trim((string) preg_replace('/^[A-Z|]+\s+/', '', $uri));

        foreach (array_keys($segments) as $segment) {
            if ($uri !== $segment && !str_ends_with($uri, '/' . $segment)) {
                continue;
            }

            $urls[$uri] = true;
        }
    }

    return array_keys($urls);
}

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
 * The files of this codebase that declare a class, trait, interface or enum of this name.
 *
 * `app` and `Modules` only, because those are where this codebase declares the kind of thing a test names: a class under `database`,
 * `scripts` or `docs/gcc/tools` is a migration, a gate or a generator, and those are looked up by their path, not by a name.
 *
 * @return list<string>
 */
function filesDeclaring(string $name): array
{
    $pattern = '^\\s*(final\\s+|abstract\\s+|readonly\\s+)*(class|trait|interface|enum)\\s+' . $name . '\\b';

    exec('grep -rlE --include=*.php ' . escapeshellarg($pattern) . ' app Modules 2>/dev/null', $files);

    return $files;
}

/**
 * The tail of a path that tells it from its namesakes: the path without its extension, minus the directory every declarer shares.
 *
 * The seven files declaring `OrderController` all live under `app/Http/Controllers`, so the tail of
 * `app/Http/Controllers/RestAPI/v2/seller/OrderController.php` is `RestAPI/v2/seller/OrderController` -- which is how the tests of this
 * programme name the one they mean. Null when nothing is left to tell them apart: two files of the same name in one directory cannot
 * happen, but a declarer list of one would leave the bare name, and that is the needle we already have.
 *
 * @param list<string> $declarers
 */
function whatTellsThemApart(string $path, array $declarers): ?string
{
    $shared = explode('/', dirname((string) reset($declarers)));

    foreach ($declarers as $declarer) {
        $segments = explode('/', dirname((string) $declarer));
        $common = [];

        foreach ($shared as $depth => $segment) {
            if (($segments[$depth] ?? null) !== $segment) {
                break;
            }

            $common[] = $segment;
        }

        $shared = $common;
    }

    $tail = (string) preg_replace('/\\.php$/', '', $path);

    if ($shared !== []) {
        $tail = (string) preg_replace('#^' . preg_quote(implode('/', $shared), '#') . '/#', '', $tail);
    }

    return str_contains($tail, '/') ? $tail : null;
}

/**
 * The test files that name a path fragment with EITHER separator, which is how a namespace and a string spell the same class.
 *
 * `RestAPI/v2/seller/OrderController` in a census row and `RestAPI2\seller\OrderController` in a `use` statement or a docblock name
 * the same file. Measured on 2026-12-17: 12 test files hold the first spelling for that controller and 5 hold the second.
 *
 * @return list<string>
 */
function namedByEitherSeparatorIn(string $fragment): array
{
    $pattern = str_replace(['.', '/'], ['\\.', '[\\\\/]'], $fragment);

    exec('grep -rlE --include=*.php ' . escapeshellarg($pattern) . ' tests 2>/dev/null', $files);

    return $files;
}

/**
 * The ancestor directories of a changed file that a guard could hold as a path, deepest first.
 *
 * The top-level name is left out unless BARE_TREES_THAT_ARE_ONLY_PATHS names it: see the block that calls this for the measurement that
 * condition rests on, and that constant for the reading of the one name it lifts.
 *
 * @return list<string>
 */
function directoriesAbove(string $path): array
{
    $directories = [];

    for ($directory = dirname($path); str_contains($directory, '/'); $directory = dirname($directory)) {
        if (is_dir($directory)) {
            $directories[] = $directory;
        }
    }

    $top = explode('/', $path)[0];

    if (in_array($top, BARE_TREES_THAT_ARE_ONLY_PATHS, true) && is_dir($top)) {
        $directories[] = $top;
    }

    return $directories;
}

/**
 * The test files that hold this directory as a QUOTED string, which is how a guard that reads a tree names it.
 *
 * An optional trailing slash, because `base_path('app/Services/')` and `base_path('app/Services')` are the same tree. Not
 * `namedIn()`, because that matches the text of a file and these paths are discussed in prose as often as they are read: the
 * difference is 108 test files against 2 for `app/Services/Catalog`.
 *
 * @return list<string>
 */
function namedAsAPathIn(string $directory): array
{
    $quoted = '[\'"]' . str_replace('.', '\\.', $directory) . '/?[\'"]';

    exec('grep -rlE --include=*.php ' . escapeshellarg($quoted) . ' tests 2>/dev/null', $files);

    return $files;
}

/**
 * The generators of this programme, and the tree each reads, for every generator that reads a tree one of these files is in.
 *
 * A literal is resolved against the repository root AND against each `dirname(__DIR__, N)` of the script's own directory, because that is
 * how these scripts name their trees: `build_migration_register.php` writes `REPOSITORY_ROOT . '/database/migrations'`, and `count.php`
 * writes `dirname(__DIR__, 2) . '/tracker'`, which is `docs/gcc/tracker` and is a directory under no other reading.
 *
 * @param list<string> $changed
 *
 * @return array<string, string> script => the tree it reads that a changed file is in
 */
function generatorsReading(array $changed): array
{
    $scripts = array_merge(
        glob('docs/gcc/tools/*.php') ?: [],
        glob('docs/gcc/audits/*/*.php') ?: [],
        glob('scripts/ci/*.php') ?: [],
    );

    $reading = [];

    foreach ($scripts as $script) {
        foreach (treesReadBy((string) $script) as $tree) {
            foreach ($changed as $path) {
                if (str_starts_with($path, $tree . '/')) {
                    $reading[(string) $script] = $tree;

                    break 2;
                }
            }
        }
    }

    // One script runs another, so a generator named by a selected generator is selected too -- and only a generator, which is why this
    // greps `docs` and `scripts` and not the whole tree. Without this hop the assessment's guard is still missed: the counter reads the
    // tracker, and the guard names the refresh tool that runs the counter.
    for ($pass = 0; $pass < 3; $pass++) {
        $before = count($reading);

        foreach (array_keys($reading) as $selected) {
            exec('grep -rl --include=*.php ' . escapeshellarg($selected) . ' docs scripts 2>/dev/null', $namers);

            foreach ($namers ?? [] as $namer) {
                if (in_array($namer, $scripts, true) && !isset($reading[$namer])) {
                    $reading[$namer] = 'the tool it runs: ' . $selected;
                }
            }

            $namers = null;
        }

        if (count($reading) === $before) {
            break;
        }
    }

    ksort($reading);

    return $reading;
}

/** @return list<string> every directory this script could read, as a repository-relative path */
function treesReadBy(string $script): array
{
    $bases = ['.'];

    for ($up = 1; $up <= 5; $up++) {
        $bases[] = dirname($script, $up);
    }

    $trees = [];

    preg_match_all("/'([A-Za-z0-9_.\/*-]{2,80})'/", (string) file_get_contents($script), $literals);

    foreach ($literals[1] as $literal) {
        // a glob tail is not part of the directory: `/database/migrations/*.php` is read as `database/migrations`
        $fragment = trim((string) preg_replace('#/[^/]*\*.*$#', '', $literal), '/');

        if ($fragment === '' || $fragment === '.') {
            continue;
        }

        foreach ($bases as $base) {
            $candidate = (string) preg_replace('#^\./#', '', $base === '.' ? $fragment : rtrim($base, '/') . '/' . $fragment);

            if (is_dir($candidate)) {
                $trees[$candidate] = true;
            }
        }
    }

    return array_keys($trees);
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

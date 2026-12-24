<?php

declare(strict_types=1);

/**
 * Which job of a CI run executed each test class the tracker names.
 *
 * 105 MET criteria are proved by "PR 83 jobs", "PR 64" or "run 285" -- pull requests whose runs are gone and whose heads nobody can
 * check out. Each names a test class a current run really does execute. Nothing could say WHICH job executed it, so nobody could
 * re-cite them without reading a workflow of 1,000 lines once per row.
 *
 * ## What this tool collects, and what the sibling guard actually holds
 *
 * The scan below reads every `<Something>Test` token in a whole axis file. `EveryTestACriterionNamesIsInTheTreeTest` reads ONLY the
 * `- [MET]`, `- [CODED]` and `- [MISSING]` rows, and says why in its own docblock: a card's `(7) Tests` and `(10) Next coding task`
 * name tests that do not exist yet ON PURPOSE, because `(10)` proposes work. So that guard being green does NOT mean every name this
 * tool collects is in the tree, and an earlier version of this paragraph said it did.
 *
 * Measured 2026-12-13 over the thirteen axis files: 1,134 names collected, **79 in no file**, of which **two** are named on a criterion
 * row -- `SettlementInStorefrontTest` and `PosOrderIdConcurrencyTest`, both already listed in that guard's `NAMED_BUT_NOT_IN_THE_TREE`
 * with the card's own sentence saying the test was never written. The other 77 are proposals in prose, doing their job. The output
 * therefore reports the two groups under separate keys, so a reader of the JSON can tell a criterion's missing evidence from a card's
 * plan.
 *
 * The mapping rests on the log of each job rather than on a guess. A log prints every call of PHPUnit with its matrix filled in, and names
 * every case the call skipped:
 *
 *  - the SQLite shards run the WHOLE suite between them -- one `--filter` of `SHARD_PATTERN`, one `--exclude-filter` of it -- which
 *    `tests/Unit/Ci/CiTheSqliteSuiteSplitRunsEveryTestTest` holds. So for ANY test class, the shard its fully-qualified name falls in was
 *    given it, on both PHP versions;
 *  - every other call names the DIRECTORIES or the files it was given, on one line or on several that a backslash joins. A call that also
 *    picks its classes by the beginning of their name, `'/^Tests...'`, is held to both. One with any other `--filter` of its own is recorded
 *    as covering nothing, because what it ran depends on a pattern this does not read, and so is one in which no path can be read:
 *    silence is not the whole suite.
 *
 * ## A job that skipped a case proves nothing about it
 *
 * Until 2026-12-22 a class was credited with every job its directory falls in, by the job's conclusion alone. A skipped case leaves a job
 * green, so `AuditCitationsResolveTest` was credited with jobs in which twelve of its thirteen cases had not run, and each test that needs
 * a real engine with the SQLite jobs that skip it. Now `jobs` holds the jobs that ran a class WHOLE, and a job that left out any case of it
 * stands apart with the cases it left out. A job whose log cannot be read to its end credits nothing and is named, and no class is credited
 * with a run whose head does not hold its file.
 *
 * Usage:
 *   php docs/gcc/tools/map_tests_to_ci_jobs.php --run=<id> [--repo=fullstackfull/lavkoo] > docs/gcc/tests-to-ci-jobs.json
 */

$options = getopt('', ['run:', 'repo::']) ?: [];
$runId = (string) ($options['run'] ?? '');
$repository = (string) ($options['repo'] ?? 'fullstackfull/lavkoo');

if ($runId === '') {
    fwrite(STDERR, "Give --run=<id>.\n");
    exit(2);
}

chdir(dirname(__DIR__, 3));

/** What GitHub answers for a path, as it sends it. */
function answerTo(string $path): string
{
    return (string) shell_exec('gh api ' . escapeshellarg($path) . ' 2>/dev/null');
}

/** @return array<mixed> */
function ask(string $path): array
{
    $answer = answerTo($path);

    if (trim($answer) === '') {
        fwrite(STDERR, "GitHub answered nothing for {$path}.\n");
        exit(1);
    }

    /** @var array<mixed> $decoded */
    $decoded = json_decode($answer, true, flags: JSON_THROW_ON_ERROR);

    return $decoded;
}

/**
 * Each call of PHPUnit a job made, as its log prints it: what it was given, and the cases it skipped by the class they are in.
 *
 * @return list<array{given: string, shardPattern: string, skipped: array<string, list<string>>}>|null null when what it ran cannot be told:
 *         there is no log, a call has no result or counts more skips than it lists, its shard has no pattern, or it names no path at all
 */
function callsOfPhpunitIn(string $log): ?array
{
    if (trim($log) === '') {
        return null;
    }

    $calls = [];
    $given = null;
    $shardPattern = '';
    $skipped = [];
    $stillToCome = 0;

    // A runner prints a command as the workflow writes it, so one written over several lines is one line again before it is read.
    $printed = (string) preg_replace(['/^\S+Z /m', '/\e\[[0-9;]*m/', '/\\\\\R\s*/'], ['', '', ''], $log);

    foreach (preg_split('/\R/', $printed) ?: [] as $line) {
        if (preg_match('/^(?!\s*#).*vendor\/bin\/phpunit (.+?)(?: \|\| |$)/', $line, $command) === 1) {
            $given = $command[1];
        } elseif (preg_match('/^\s*SHARD_PATTERN: (.+)$/', $line, $pattern) === 1) {
            $shardPattern = $pattern[1];
        } elseif (preg_match('/^There (?:was|were) (\d+) skipped tests?:/', $line, $total) === 1) {
            $stillToCome = (int) $total[1];
        } elseif ($stillToCome > 0 && preg_match('/^\d+\) ([\w\\\\]+)::(\w+)/', $line, $case) === 1) {
            $skipped[$case[1]][] = $case[2];
            $stillToCome--;
        } elseif ($given !== null && preg_match('/^(?:OK \(|Tests: )/', $line) === 1) {
            $counted = preg_match('/\bSkipped: (\d+)/', $line, $total) === 1 ? (int) $total[1] : 0;

            if ($counted !== array_sum(array_map(count(...), $skipped)) || !saysWhatItWasGiven($given, $shardPattern)) {
                return null;
            }

            $calls[] = ['given' => $given, 'shardPattern' => $shardPattern, 'skipped' => $skipped];
            $given = null;
            $skipped = [];
        }
    }

    return $given === null ? $calls : null;
}

function isAShard(string $given): bool
{
    return str_contains($given, 'filter "$SHARD_PATTERN"');
}

/**
 * The pattern by which a call picks classes from the beginning of their name, and whether it leaves those classes out; null when it has none.
 *
 * @return array{pattern: string, leavesOut: bool}|null
 */
function classesPickedBy(string $given): ?array
{
    return preg_match("#--(exclude-)?filter '(/\^Tests[^']+/)'#", $given, $picked) === 1
        ? ['pattern' => $picked[2], 'leavesOut' => $picked[1] !== '']
        : null;
}

/** Whether a call of PHPUnit picks its cases with a pattern of its own, which this does not read. */
function hasAFilterOfItsOwn(string $given): bool
{
    return str_contains($given, 'filter ') && !isAShard($given) && classesPickedBy($given) === null;
}

/** @return list<string> the directories and the files a call of PHPUnit names */
function pathsNamedIn(string $given): array
{
    preg_match_all('#\btests/[\w./-]+#', $given, $paths);

    return $paths[0];
}

/** Whether a call can be held to anything: a shard by its pattern, and any other by the paths it names or the filter it is set aside for. */
function saysWhatItWasGiven(string $given, string $shardPattern): bool
{
    return isAShard($given) ? $shardPattern !== '' : hasAFilterOfItsOwn($given) || pathsNamedIn($given) !== [];
}

/** Whether a call of PHPUnit was given a test class, for all this can tell. */
function wasGiven(array $call, string $file, string $fqcn): bool
{
    if (hasAFilterOfItsOwn($call['given'])) {
        return false;
    }

    if (isAShard($call['given'])) {
        return (preg_match($call['shardPattern'], $fqcn) === 1) !== str_contains($call['given'], '--exclude-filter ');
    }

    $picked = classesPickedBy($call['given']);
    if ($picked !== null && (preg_match($picked['pattern'], $fqcn) === 1) === $picked['leavesOut']) {
        return false;
    }

    foreach (pathsNamedIn($call['given']) as $path) {
        if ($file === $path || str_starts_with($file, rtrim($path, '/') . '/')) {
            return true;
        }
    }

    return false;
}

/**
 * The cases of a class that a job was given and did not run; null when it was not given the class. The tests of file ownership are skipped
 * by the job's own user and run by root in a second call, so a case counts as left out only where every call given its class skipped it.
 *
 * @param list<array{given: string, shardPattern: string, skipped: array<string, list<string>>}> $calls
 *
 * @return list<string>|null
 */
function casesLeftOutBy(array $calls, string $file, string $fqcn): ?array
{
    $leftOut = array_map(
        static fn (array $call): array => $call['skipped'][$fqcn] ?? [],
        array_values(array_filter($calls, static fn (array $call): bool => wasGiven($call, $file, $fqcn))),
    );

    return $leftOut === [] ? null : array_values(array_unique(array_intersect(...$leftOut)));
}

/** Every `<Something>Test` the tracker names => whether an ACCEPTANCE CRITERION row names it, rather than only a card's prose. */
$named = [];
foreach ((array) glob('docs/gcc/tracker/axis-*.md') as $axis) {
    foreach (preg_split('/\R/', (string) file_get_contents($axis)) ?: [] as $line) {
        $onACriterion = preg_match('/^\s*-\s*\[(MET|CODED|MISSING)\]/', $line) === 1;

        preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', $line, $found);
        foreach ($found[1] as $class) {
            $named[$class] = ($named[$class] ?? false) || $onACriterion;
        }
    }
}

/** path => the fully-qualified class it declares, for every test file in the tree. */
$declared = [];
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('tests', FilesystemIterator::SKIP_DOTS));
foreach ($walk as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $source = (string) file_get_contents($file->getPathname());
    $hasNamespace = preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) === 1;
    $hasClass = preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', $source, $class) === 1;

    if (!$hasNamespace || !$hasClass) {
        continue;
    }

    $path = str_replace(dirname(__DIR__, 3) . '/', '', $file->getPathname());
    $declared[$class[1]] = ['file' => $path, 'fqcn' => trim($namespace[1]) . '\\' . $class[1]];
}

$run = ask("repos/{$repository}/actions/runs/{$runId}");
$jobs = (array) (ask("repos/{$repository}/actions/runs/{$runId}/jobs?per_page=100")['jobs'] ?? []);
$testsAtThatHead = ask("repos/{$repository}/git/trees/{$run['head_sha']}:tests?recursive=1");

if ($testsAtThatHead['truncated'] ?? true) {
    fwrite(STDERR, "GitHub did not list every test of {$run['head_sha']}, so which class that head holds cannot be told.\n");
    exit(1);
}

$atThatHead = array_flip(array_map(static fn (string $path): string => 'tests/' . $path, array_column($testsAtThatHead['tree'], 'path')));

/** @var list<array{id: int, name: string, conclusion: string, calls: list<array<string, mixed>>}> $testJobs */
$testJobs = [];
$conditional = [];
$unreadable = [];

foreach ($jobs as $job) {
    if ($job['conclusion'] === 'skipped') {
        continue;
    }

    $calls = callsOfPhpunitIn(answerTo("repos/{$repository}/actions/jobs/{$job['id']}/logs"));

    if ($calls === null) {
        $unreadable[] = $job['name'];
    } elseif (array_filter(array_column($calls, 'given'), hasAFilterOfItsOwn(...)) !== []) {
        $conditional[] = $job['name'];
    } elseif ($calls !== []) {
        $testJobs[] = ['id' => $job['id'], 'name' => $job['name'], 'conclusion' => $job['conclusion'], 'calls' => $calls];
    }
}

if ($testJobs === []) {
    fwrite(STDERR, "No job of run {$runId} holds a result of PHPUnit that could be read.\n");
    exit(1);
}

$classes = [];
$ranNowhere = [];
$notAtThatHead = [];
$citedAndMissing = [];
$proposedInProse = [];

foreach ($named as $class => $onACriterion) {
    if (!isset($declared[$class])) {
        if ($onACriterion) {
            $citedAndMissing[] = $class;
        } else {
            $proposedInProse[] = $class;
        }

        continue;
    }

    ['file' => $file, 'fqcn' => $fqcn] = $declared[$class];

    if (!isset($atThatHead[$file])) {
        $notAtThatHead[] = $class;

        continue;
    }

    $whole = [];
    $inPart = [];

    foreach ($testJobs as $job) {
        $leftOut = casesLeftOutBy($job['calls'], $file, $fqcn);
        unset($job['calls']);

        if ($leftOut === []) {
            $whole[] = $job;
        } elseif ($leftOut !== null) {
            $inPart[] = [...$job, 'skipped' => $leftOut];
        }
    }

    $classes[$class] = [
        'file' => $file,
        'jobs' => $whole,
        ...($inPart === [] ? [] : ['jobs_that_skipped_a_case_of_it' => $inPart]),
    ];

    if ($whole === [] && $inPart !== [] && array_intersect(...array_column($inPart, 'skipped')) !== []) {
        $ranNowhere[$class] = array_values(array_intersect(...array_column($inPart, 'skipped')));
    }
}

ksort($classes);
ksort($ranNowhere);
sort($citedAndMissing);
sort($proposedInProse);
sort($notAtThatHead);

echo json_encode([
    'why' => 'Which job of a run executed each test class the tracker names, so a criterion proved on a dead draft head can be re-cited to a '
        . 'run anyone can open.',
    'how' => 'The log of each job prints what each call of PHPUnit was given, and the cases it skipped. The SQLite shards were given the whole '
        . 'suite between them (CiTheSqliteSuiteSplitRunsEveryTestTest holds that), and every other call names its directories or its files. '
        . '`jobs` holds the jobs that ran a class whole; `jobs_that_skipped_a_case_of_it` holds the others, with the cases that did not run '
        . 'there and are not proved by it.',
    'measured' => gmdate('Y-m-d H:i') . ' UTC',
    'repository' => $repository,
    'run' => (int) $runId,
    'head' => $run['head_sha'] ?? null,
    'run_conclusion' => $run['conclusion'] ?? null,
    'jobs_that_credit_nothing_because_a_filter_of_their_own_decided_what_they_ran' => $conditional,
    'jobs_that_credit_nothing_because_their_log_does_not_say_what_they_ran_and_skipped' => $unreadable,
    'cases_that_ran_in_no_job_that_was_read' => $ranNowhere,
    'names_whose_file_is_not_at_that_head' => $notAtThatHead,
    'names_an_acceptance_criterion_cites_that_are_in_no_file' => $citedAndMissing,
    'names_only_a_cards_prose_proposes_and_that_are_in_no_file' => $proposedInProse,
    'classes' => $classes,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

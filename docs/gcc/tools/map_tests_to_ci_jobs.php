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
 * The mapping rests on two facts about `.github/workflows/ci.yml` rather than on a guess:
 *
 *  - the two SQLite shards run the WHOLE suite between them -- one `--filter` of `SHARD_PATTERN`, one `--exclude-filter` of it -- which
 *    `tests/Unit/Ci/CiTheSqliteSuiteSplitRunsEveryTestTest` holds. So for ANY test class, the shard its fully-qualified name falls in
 *    executed it, on both PHP versions;
 *  - the engine jobs name the DIRECTORIES they run in their matrix, so a class under one of them was executed on that engine too. An
 *    entry whose paths carry a `--filter` is recorded as covering nothing, because what it ran depends on a pattern this does not read.
 *
 * Usage:
 *   php docs/gcc/tools/map_tests_to_ci_jobs.php --run=<id> [--repo=fullstackfull/lavkoo] > docs/gcc/tests-to-ci-jobs.json
 */

require __DIR__ . '/../../../vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

const WORKFLOW = '.github/workflows/ci.yml';

/** The jobs whose matrix names the directories it runs. */
const JOBS_WITH_PATHS = ['tests-mysql', 'tests-mysql-sales-channels', 'tests-strict-mode'];

$options = getopt('', ['run:', 'repo::']) ?: [];
$runId = (string) ($options['run'] ?? '');
$repository = (string) ($options['repo'] ?? 'fullstackfull/lavkoo');

if ($runId === '') {
    fwrite(STDERR, "Give --run=<id>.\n");
    exit(2);
}

chdir(dirname(__DIR__, 3));

/** @return array<mixed> */
function ask(string $path): array
{
    $command = 'gh api ' . escapeshellarg($path) . ' 2>/dev/null';
    $answer = shell_exec($command);

    if (!is_string($answer) || trim($answer) === '') {
        fwrite(STDERR, "GitHub answered nothing for {$path}.\n");
        exit(1);
    }

    /** @var array<mixed> $decoded */
    $decoded = json_decode($answer, true, flags: JSON_THROW_ON_ERROR);

    return $decoded;
}

$workflow = Yaml::parseFile(WORKFLOW);
$shardPattern = (string) ($workflow['jobs']['tests-sqlite']['env']['SHARD_PATTERN'] ?? '');

if ($shardPattern === '') {
    fwrite(STDERR, "The SQLite shard pattern is not in the workflow where this expects it.\n");
    exit(1);
}

$shards = [];
foreach ((array) ($workflow['jobs']['tests-sqlite']['strategy']['matrix']['include'] ?? []) as $entry) {
    $shards[(string) $entry['shard']] = (string) $entry['select'];
}

/** @var array<string, list<string>> $groups group name => the directories it runs */
$groups = [];
/** @var array<string, string> $conditional group name => why it is recorded as covering nothing */
$conditional = [];

foreach (JOBS_WITH_PATHS as $key) {
    foreach ((array) ($workflow['jobs'][$key]['strategy']['matrix']['include'] ?? []) as $entry) {
        if (!isset($entry['group'], $entry['paths'])) {
            continue;
        }

        $group = (string) $entry['group'];
        $paths = (string) $entry['paths'];

        if (str_contains($paths, '--filter')) {
            $conditional[$group] = 'its paths carry a --filter, so what it ran is decided by a pattern this tool does not read';

            continue;
        }

        $groups[$group] = array_values(array_filter(
            preg_split('/\s+/', $paths) ?: [],
            static fn (string $token): bool => str_starts_with($token, 'tests/'),
        ));
    }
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

/** Which job ran which shard or group, by the name the workflow builds. */
$sqlite = [];
$byGroup = [];
foreach ($jobs as $job) {
    $name = (string) $job['name'];

    foreach (array_keys($shards) as $shard) {
        if (str_contains($name, 'Tests, SQLite') && str_contains($name, $shard)) {
            $sqlite[$shard][] = ['id' => $job['id'], 'name' => $name, 'conclusion' => $job['conclusion']];
        }
    }

    foreach (array_keys($groups) as $group) {
        if (str_starts_with($name, $group . ',') || str_contains($name, '(' . $group . ')')) {
            $byGroup[$group][] = ['id' => $job['id'], 'name' => $name, 'conclusion' => $job['conclusion']];
        }
    }
}

$classes = [];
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
    $matchesPattern = preg_match($shardPattern, $fqcn) === 1;
    $shard = $matchesPattern ? 'storefront-security-channels' : 'the-rest';

    $ran = $sqlite[$shard] ?? [];

    foreach ($groups as $group => $directories) {
        foreach ($directories as $directory) {
            if ($file === $directory || str_starts_with($file, rtrim($directory, '/') . '/')) {
                $ran = array_merge($ran, $byGroup[$group] ?? []);

                break;
            }
        }
    }

    $classes[$class] = [
        'file' => $file,
        'shard' => $shard,
        'jobs' => array_values($ran),
    ];
}

ksort($classes);
sort($citedAndMissing);
sort($proposedInProse);

echo json_encode([
    'why' => 'Which job of a run executed each test class the tracker names, so a criterion proved on a dead draft head can be re-cited to a run anyone can open.',
    'how' => 'The two SQLite shards run the whole suite between them (CiTheSqliteSuiteSplitRunsEveryTestTest holds that), so the shard a class name falls in ran it. An engine job that names a directory in its matrix ran what is under it.',
    'measured' => gmdate('Y-m-d H:i') . ' UTC',
    'repository' => $repository,
    'run' => (int) $runId,
    'head' => $run['head_sha'] ?? null,
    'run_conclusion' => $run['conclusion'] ?? null,
    'shard_pattern' => $shardPattern,
    'groups_whose_coverage_is_conditional' => $conditional,
    'names_an_acceptance_criterion_cites_that_are_in_no_file' => $citedAndMissing,
    'names_only_a_cards_prose_proposes_and_that_are_in_no_file' => $proposedInProse,
    'classes' => $classes,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

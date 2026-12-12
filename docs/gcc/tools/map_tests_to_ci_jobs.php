<?php

declare(strict_types=1);

/**
 * Which job of a CI run executed each test class the tracker names.
 *
 * 105 MET criteria are proved by "PR 83 jobs", "PR 64" or "run 285" -- pull requests whose runs are gone and whose heads nobody can
 * check out. Every one of them names a test class that IS in the tree (held by `EveryTestACriterionNamesIsInTheTreeTest`) and that a
 * current run really does execute. Nothing could say WHICH job executed it, so nobody could re-cite them without reading a workflow of
 * 1,000 lines once per row.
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

/** Every `<Something>Test` the tracker names. */
$named = [];
foreach ((array) glob('docs/gcc/tracker/axis-*.md') as $axis) {
    preg_match_all('/\b([A-Z][A-Za-z0-9]*Test)\b/', (string) file_get_contents($axis), $found);
    foreach ($found[1] as $class) {
        $named[$class] = true;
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
$notInTheTree = [];

foreach (array_keys($named) as $class) {
    if (!isset($declared[$class])) {
        $notInTheTree[] = $class;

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
sort($notInTheTree);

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
    'classes_the_tracker_names_that_are_not_in_the_tree' => $notInTheTree,
    'classes' => $classes,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

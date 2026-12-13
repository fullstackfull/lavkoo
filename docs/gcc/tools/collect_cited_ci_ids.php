<?php

/**
 * Asks GitHub what every CI id the tracker cites actually is, so that "MET on run N, job M" can be checked instead of believed.
 *
 * 1,574 criteria are marked MET and most of them rest on a run id or a job id written into the card. Nothing checked those ids. A
 * transposed digit, an id from a run that was cancelled, a job that went red, an id of a repository this programme cannot even see --
 * each reads exactly like proof, and the owner's standing instruction is that results are never invented. An id is cheap to assert and
 * was, until this, impossible to refute without opening a browser.
 *
 * It needs the `gh` CLI and the network, so it runs by hand and never in CI. The answer is recorded in
 * `docs/gcc/cited-ci-ids.json` and `tests/Unit/Ci/EveryCiIdTheTrackerCitesIsRealAndGreenTest` holds the tracker to it.
 *
 * What an id can be:
 *
 *  - a workflow RUN of one of the three repositories: its conclusion, head sha and workflow name are recorded;
 *  - a JOB of such a run: its conclusion, name and run id are recorded;
 *  - neither, in which case it is recorded under `not_found` and the guard fails. There is no third possibility that is evidence.
 *
 * Ids are read as 9 to 12 digits with no leading zero, which is the shape of a GitHub id, and never after a digit or a dot, so the
 * decimal strings this tracker quotes (`"0.000000000000"`) are not mistaken for one.
 *
 * Usage, from the repository root:
 *
 *     php docs/gcc/tools/collect_cited_ci_ids.php > docs/gcc/cited-ci-ids.json
 *     php docs/gcc/tools/collect_cited_ci_ids.php --since=docs/gcc/cited-ci-ids.json > /tmp/next.json
 *
 * `--since` reuses the answers already recorded there and asks GitHub only about ids it does not hold, which is what makes a refresh after
 * a round cost a dozen calls instead of six hundred. A run or job that is still in progress is never carried forward: it is asked again.
 */

const TRACKER = 'docs/gcc/tracker';
const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];
/**
 * A GitHub id as this tracker writes one: 9 to 12 digits, no leading zero, and not part of a longer word. The word boundary has to
 * exclude letters, dots, underscores and hyphens, not only digits: `6d5a9bd3afea669619490b08...` is a commit sha with a ten-digit run
 * inside it, and `'9966-bkJmw-1796389904'` is an order group id a test asserts. The first reading of this tool reported both as cited
 * CI ids that GitHub had never heard of, which is what a fabricated id would look like.
 */
const ID = '/(?<![0-9A-Za-z_-])(?<![0-9][.])[1-9][0-9]{8,11}(?![0-9A-Za-z_-])(?![.][0-9])/';

/**
 * Numbers of this shape that are not CI ids, with the reason each is in the tracker. A number GitHub does not know is otherwise
 * indistinguishable from an invented one, so there is no silent exemption: the reason is written here, in the diff, or the guard fails.
 *
 * @var array<string, string>
 */
const NOT_A_CI_ID = [
    '10234567890' => 'A fabricated transaction_ref in the description of the channel-dispatch test (axis-h): the materialised order carries'
        . ' it as its payment reference, so it is test data written into prose and not a run anybody can read.',
];

$root = dirname(__DIR__, 3);
chdir($root);

$options = getopt('', ['since::']) ?: [];

/** @return array<string, array<string, mixed>> what a previous run already answered, minus anything unfinished */
function alreadyAnswered(string $path): array
{
    $record = json_decode((string) file_get_contents($path), true);
    $known = is_array($record) && isset($record['ids']) && is_array($record['ids']) ? $record['ids'] : [];

    return array_filter(
        $known,
        static fn (array $answer): bool => ($answer['status'] ?? '') === 'completed' && ($answer['conclusion'] ?? '') !== '',
    );
}

/** @return array<string, list<string>> id => the tracker files that cite it */
function citedIds(): array
{
    $cited = [];

    foreach (glob(TRACKER . '/*.md') ?: [] as $file) {
        preg_match_all(ID, (string) file_get_contents($file), $found);

        foreach ($found[0] as $id) {
            $cited[$id][basename((string) $file)] = true;
        }
    }

    ksort($cited);

    return array_map(static fn (array $files): array => array_keys($files), $cited);
}

/** @return array<string, mixed>|null the parsed answer, or null when GitHub does not have it */
function ask(string $repository, string $path): ?array
{
    exec(
        'gh api ' . escapeshellarg('repos/' . $repository . '/actions/' . $path) . ' 2>/dev/null',
        $output,
        $status,
    );

    if ($status !== 0) {
        return null;
    }

    $answer = json_decode(implode('', $output), true);

    return is_array($answer) ? $answer : null;
}

/**
 * The jobs of a run that did not pass, so a citation of a failed run can name what failed in it.
 *
 * @return list<array{id: string, name: string, conclusion: string}>
 */
function failingJobsOf(string $repository, string $run): array
{
    $jobs = ask($repository, 'runs/' . $run . '/jobs?per_page=100');
    $failing = [];

    foreach ((array) ($jobs['jobs'] ?? []) as $job) {
        if (in_array((string) ($job['conclusion'] ?? ''), ['success', 'skipped'], true)) {
            continue;
        }

        $failing[] = [
            'id' => (string) ($job['id'] ?? ''),
            'name' => (string) ($job['name'] ?? ''),
            'conclusion' => (string) ($job['conclusion'] ?? ($job['status'] ?? '')),
        ];
    }

    return $failing;
}

/** @return array<string, mixed> what this id is, asked of each repository in turn */
function whatIs(string $id): array
{
    foreach (REPOSITORIES as $repository) {
        $run = ask($repository, 'runs/' . $id);

        if ($run !== null) {
            return [
                'kind' => 'run',
                'repository' => $repository,
                'name' => (string) ($run['name'] ?? ''),
                'status' => (string) ($run['status'] ?? ''),
                'conclusion' => (string) ($run['conclusion'] ?? ''),
                'head_sha' => substr((string) ($run['head_sha'] ?? ''), 0, 8),
            ];
        }

        $job = ask($repository, 'jobs/' . $id);

        if ($job !== null) {
            return [
                'kind' => 'job',
                'repository' => $repository,
                'name' => (string) ($job['name'] ?? ''),
                'status' => (string) ($job['status'] ?? ''),
                'conclusion' => (string) ($job['conclusion'] ?? ''),
                'run' => (string) ($job['run_id'] ?? ''),
            ];
        }
    }

    return ['kind' => 'not_found', 'repository' => '', 'name' => '', 'status' => '', 'conclusion' => ''];
}

$cited = citedIds();
$known = isset($options['since']) ? alreadyAnswered((string) $options['since']) : [];
$ids = [];
$excused = [];
$notFound = [];
$red = [];
$asked = 0;

foreach ($cited as $id => $files) {
    if (isset(NOT_A_CI_ID[(string) $id])) {
        $excused[(string) $id] = ['reason' => NOT_A_CI_ID[(string) $id], 'cited_in' => $files];

        continue;
    }

    $answer = $known[$id] ?? null;

    if ($answer === null) {
        $answer = whatIs((string) $id);
        $asked++;
    }

    $answer['cited_in'] = $files;
    $ids[(string) $id] = $answer;

    if ($answer['kind'] === 'not_found') {
        $notFound[] = (string) $id;

        continue;
    }

    if (!in_array($answer['conclusion'], ['success', 'skipped', ''], true)) {
        $red[(string) $id] = [
            'conclusion' => $answer['conclusion'],
            'kind' => $answer['kind'],
            // What actually failed, so a correction can name it instead of a reader guessing. A run that failed on the deployment
            // overlay alone and a run that failed on a test job are different facts, and a card that cites either has to say which.
            'failed' => $answer['kind'] === 'run'
                ? failingJobsOf((string) $answer['repository'], (string) $id)
                : [],
        ];
    }
}

$record = [
    'why' => 'What GitHub says every CI id the tracker cites actually is, so "MET on run N, job M" can be checked instead of believed.',
    'ids_are' => 'id => what it is (run or job), the repository that has it, its name, status and conclusion, and the tracker files citing it.',
    'measured' => gmdate('Y-m-d H:i') . ' UTC',
    'asked_of_github' => $asked,
    'ids_cited' => count($ids),
    'not_a_ci_id' => $excused,
    'not_found' => $notFound,
    'not_green' => $red,
    'ids' => $ids,
];

echo json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

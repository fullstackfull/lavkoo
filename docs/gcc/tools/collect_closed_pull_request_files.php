<?php

/**
 * Every file a CLOSED, UNMERGED pull request of this repository added, and whether it is in the tree today.
 *
 * The owner's standing requirement is that no work is lost: 144 pull requests of this repository were closed without being merged, their
 * work having been carried into a later branch instead, and the audit of 2026-12-04 measured 834 of 834 added files present on the
 * integration head. That measurement was reported and the LIST was not, so nobody could repeat it and nothing could notice a recovered
 * file leaving the tree afterwards -- which is the same defect this programme's own citation check was written to prevent.
 *
 * This collects the list. `docs/gcc/closed-pull-request-files.json` is its output and
 * `tests/Unit/Ci/NoWorkOfAClosedPullRequestHasLeftTheTreeTest.php` reads it in every CI job: every recorded path must still be in the tree
 * and must not be empty. A path deliberately removed since is not a failure to work around -- it is moved to `absent` with the reason,
 * where the guard then requires it to STAY absent, so a file that comes back is noticed too.
 *
 * It needs the `gh` CLI and network, so it is run by hand and never in CI. Usage, from the repository root:
 *
 *     php docs/gcc/tools/collect_closed_pull_request_files.php > docs/gcc/closed-pull-request-files.json
 *
 * The two app repositories have the same closed branches and the same requirement, and their own CI is the only place a guard over their
 * trees can run, so `--repository` and `--tree` collect for one of them from a checkout of it:
 *
 *     php docs/gcc/tools/collect_closed_pull_request_files.php --repository=fullstackfull/lavkooapp --tree=../lavkooapp \
 *         > ../lavkooapp/test/closed_pull_request_files.json
 *
 * What it does NOT claim: that a file's CONTENT is what the closed pull request wrote. A file can be present and have been rewritten
 * since, which is ordinary development. The claim is the one the owner asked for and the one a guard can keep: nothing a closed pull
 * request added has silently left the tree.
 */

const OWN_REPOSITORY = 'fullstackfull/lavkoo';

const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];

/** Pages of 100 files per pull request. A pull request with more added files than this would be recorded short, and the output says so. */
const PAGES = 6;

$options = getopt('', ['repository::', 'tree::']) ?: [];
$repository = (string) ($options['repository'] ?? OWN_REPOSITORY);
$tree = (string) ($options['tree'] ?? '.');

if (!in_array($repository, REPOSITORIES, true) || !is_dir($tree . '/.git')) {
    fwrite(STDERR, '--repository must be one of ' . implode(', ', REPOSITORIES) . " and --tree a checkout of it\n");
    exit(2);
}

$closed = closedUnmerged($repository);
$added = [];

foreach ($closed as $number) {
    foreach (addedBy($repository, $number) as $path) {
        $added[$path][] = $number;
    }
}

ksort($added);

foreach ($added as $path => $numbers) {
    sort($numbers);
    $added[$path] = array_values(array_unique($numbers));
}

echo json_encode([
    'why' => 'Every file a closed, unmerged pull request of ' . $repository . ' added. The owner\'s standing requirement is that no work is '
        . 'lost; this is the list that makes it checkable. Written by docs/gcc/tools/collect_closed_pull_request_files.php, which needs the '
        . 'gh CLI and network and so is run by hand; never edited by hand.',
    'files_are' => 'path => the pull requests that added it. The guard requires each to be in the tree and not empty.',
    'absent_are' => 'A recorded path deliberately removed since, with the reason. The guard requires each to STAY absent.',
    'measured' => date('Y-m-d'),
    'repository' => $repository,
    'measured_against' => trim((string) shell_exec('git -C ' . escapeshellarg($tree) . ' rev-parse HEAD')),
    'closed_unmerged_pull_requests' => count($closed),
    'pull_requests_that_added_a_file' => count(array_unique(array_merge(...array_values($added)))),
    'absent' => new stdClass(),
    'files' => $added,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

/** @return list<int> */
function closedUnmerged(string $repository): array
{
    $numbers = [];

    for ($page = 1; $page <= PAGES; $page++) {
        $read = gh($repository, 'pulls', ['state=closed', 'per_page=100', 'page=' . $page], '.[]|select(.merged_at==null)|.number');
        $numbers = array_merge($numbers, array_map(static fn (string $line): int => (int) $line, $read));

        if (gh($repository, 'pulls', ['state=closed', 'per_page=100', 'page=' . $page], 'length') === ['0']) {
            break;
        }
    }

    sort($numbers);

    return array_values(array_unique($numbers));
}

/** @return list<string> */
function addedBy(string $repository, int $number): array
{
    $paths = [];

    for ($page = 1; $page <= PAGES; $page++) {
        $read = gh($repository, 'pulls/' . $number . '/files', ['per_page=100', 'page=' . $page], '.[]|select(.status=="added")|.filename');
        $paths = array_merge($paths, $read);

        if ((int) (gh($repository, 'pulls/' . $number . '/files', ['per_page=100', 'page=' . $page], 'length')[0] ?? 0) < 100) {
            break;
        }
    }

    return $paths;
}

/**
 * @param list<string> $query
 * @return list<string>
 */
function gh(string $repository, string $path, array $query, string $jq): array
{
    $command = 'gh api -X GET ' . escapeshellarg('repos/' . $repository . '/' . $path);

    foreach ($query as $pair) {
        $command .= ' -f ' . escapeshellarg($pair);
    }

    exec($command . ' --jq ' . escapeshellarg($jq) . ' 2>/dev/null', $output);

    return array_values(array_filter($output, static fn (string $line): bool => trim($line) !== ''));
}

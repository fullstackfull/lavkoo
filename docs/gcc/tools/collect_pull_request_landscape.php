<?php

/**
 * How many pull requests each of the three repositories has ever had, how many merged, how many were closed unmerged, and how many are
 * OPEN right now.
 *
 * Nine criteria of the tracker carried, for thirteen days, a bolded sentence in the present tense: "there is ONE open pull request across
 * the three repositories", with the figures of 2026-12-04. Rounds 23, 24 and 25 each merged a round and opened none, so by 2026-12-17 the
 * figure was zero and nine rows still said one. The claim was not wrong when it was written; it was written in a tense that cannot stay
 * true, and nothing could notice it going stale -- which is the defect this programme keeps finding one level up.
 *
 * So the figure is recorded instead of narrated. `docs/gcc/pull-request-landscape.json` is this tool's output and
 * `tests/Unit/Ci/AnOpenPullRequestCountIsStatedAsOfADateTest.php` reads it in every CI job: a document may state the count, but only as of
 * the date the record names, and the figures a document quotes must be the ones the record holds. A present-tense sentence about the open
 * count is a failing test, whatever number it carries.
 *
 * It needs the `gh` CLI and network, so it is run by hand and never in CI. Usage, from the repository root:
 *
 *     php docs/gcc/tools/collect_pull_request_landscape.php > docs/gcc/pull-request-landscape.json
 *
 * What it does NOT claim: that a closed pull request's work is in the tree. That is a different measurement, and
 * `docs/gcc/closed-pull-request-files.json` with its guard is where it lives.
 */

const REPOSITORIES = ['fullstackfull/lavkoo', 'fullstackfull/lavkooapp', 'fullstackfull/lavkooappseller'];

/** Pages of 100 pull requests per repository. A repository with more than this would be counted short, and the output says so. */
const PAGES = 10;

$landscape = [];
$short = [];

foreach (REPOSITORIES as $repository) {
    $pulls = allPullRequests($repository, $short);
    $merged = array_values(array_filter($pulls, static fn (array $pull): bool => $pull['merged']));
    $open = array_values(array_filter($pulls, static fn (array $pull): bool => $pull['state'] === 'open'));
    $closedUnmerged = array_values(array_filter(
        $pulls,
        static fn (array $pull): bool => $pull['state'] === 'closed' && !$pull['merged'],
    ));

    $openNumbers = array_map(static fn (array $pull): int => $pull['number'], $open);
    sort($openNumbers);

    $landscape[$repository] = [
        'ever' => count($pulls),
        'merged' => count($merged),
        'closed_unmerged' => count($closedUnmerged),
        'open' => count($open),
        'open_numbers' => $openNumbers,
    ];
}

echo json_encode([
    'why' => 'The open pull request count of the three repositories, as of the date below. Nine tracker criteria stated it in the present '
        . 'tense and went stale; a document may state it, but only as of this date and only with these figures. Written by '
        . 'docs/gcc/tools/collect_pull_request_landscape.php, which needs the gh CLI and network and so is run by hand; never edited by '
        . 'hand.',
    'measured' => date('Y-m-d'),
    'counted_short' => $short,
    'repositories' => $landscape,
    'totals' => [
        'ever' => array_sum(array_column($landscape, 'ever')),
        'merged' => array_sum(array_column($landscape, 'merged')),
        'closed_unmerged' => array_sum(array_column($landscape, 'closed_unmerged')),
        'open' => array_sum(array_column($landscape, 'open')),
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

/**
 * @param list<string> $short
 * @return list<array{number: int, state: string, merged: bool}>
 */
function allPullRequests(string $repository, array &$short): array
{
    $pulls = [];

    for ($page = 1; $page <= PAGES; $page++) {
        $read = gh(
            $repository,
            ['state=all', 'per_page=100', 'page=' . $page],
            '.[]|"\(.number) \(.state) \(if .merged_at == null then "unmerged" else "merged" end)"',
        );

        foreach ($read as $line) {
            [$number, $state, $merged] = explode(' ', $line);
            $pulls[] = ['number' => (int) $number, 'state' => $state, 'merged' => $merged === 'merged'];
        }

        if (count($read) < 100) {
            return $pulls;
        }
    }

    $short[] = $repository;

    return $pulls;
}

/**
 * @param list<string> $query
 * @return list<string>
 */
function gh(string $repository, array $query, string $jq): array
{
    $command = 'gh api -X GET ' . escapeshellarg('repos/' . $repository . '/pulls');

    foreach ($query as $pair) {
        $command .= ' -f ' . escapeshellarg($pair);
    }

    exec($command . ' --jq ' . escapeshellarg($jq) . ' 2>/dev/null', $output);

    return array_values(array_filter($output, static fn (string $line): bool => trim($line) !== ''));
}

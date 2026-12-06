<?php

/**
 * Builds `docs/gcc/CI_PER_HEAD.md`: for every pull request head in the ledger, the CI of that head **per job**, with the time it was read
 * (M1-04, M3-13).
 *
 * Why per job, and why a time. The tracker's own rule is that CI is read per job on a named SHA and never inferred -- a run is green or red
 * as a whole for reasons that have nothing to do with the job a reader cares about, and a head moves, so a reading with no time is a claim
 * about nothing. The ledger deliberately carried no CI column for exactly that reason. This fills it the only way that is honest: one row
 * per job of one head, the conclusion GitHub reports, and the moment this tool asked.
 *
 * Read-only. One `git ls-remote` for the heads the remote really has, then one `check-runs` read per head through `gh api`. It writes the
 * table and nothing else; it dispatches no run, re-runs nothing, and never writes to GitHub.
 *
 * usage: php docs/gcc/tools/build_ci_per_head.php [--limit=N] [--repo=owner/name] [--check]
 *   --limit  read only the N highest-numbered pull requests (the ones a reader is normally asking about)
 *   --check  write nothing; exit 1 if the committed table is missing or names a head the remote no longer has
 *   --source the checkout whose `origin` holds the pull request refs (default: this repository)
 *   --out    the file to write, relative to the repository root (default: docs/gcc/CI_PER_HEAD.md)
 */

const ROOT = __DIR__ . '/../../..';
const TABLE = 'docs/gcc/CI_PER_HEAD.md';
const LEDGER = 'docs/gcc/PR_LEDGER.md';

function argumentValue(string $name, ?string $fallback = null): ?string
{
    foreach ($GLOBALS['argv'] as $argument) {
        if (str_starts_with($argument, '--' . $name . '=')) {
            return substr($argument, strlen($name) + 3);
        }
    }

    return $fallback;
}

function run(string $command): string
{
    exec($command . ' 2>/dev/null', $output, $status);

    return $status === 0 ? implode("\n", $output) : '';
}

/** @return array<int, string> the head SHA of each pull request the remote has */
function headsOfTheRemote(): array
{
    $heads = [];

    $checkout = argumentValue('source', ROOT);

    foreach (explode("\n", run('git -C ' . escapeshellarg((string) $checkout) . " ls-remote origin 'refs/pull/*/head'")) as $line) {
        if (preg_match('#^([0-9a-f]{40})\s+refs/pull/(\d+)/head$#', trim($line), $found) === 1) {
            $heads[(int) $found[2]] = $found[1];
        }
    }

    krsort($heads);

    return $heads;
}

/** @return array<int, string> the title of each pull request, as the ledger records it */
function titlesOfTheLedger(): array
{
    $titles = [];
    $ledger = ROOT . '/' . LEDGER;

    if (!is_file($ledger)) {
        return $titles;
    }

    foreach (explode("\n", (string) file_get_contents($ledger)) as $line) {
        if (preg_match('#^\| \[(\d+)\]\([^)]*\) \| ([^|]+) \|#', $line, $found) === 1) {
            $titles[(int) $found[1]] = trim($found[2]);
        }
    }

    return $titles;
}

/**
 * The check runs of one head, per job.
 *
 * @return list<array{name: string, conclusion: string, status: string}>|null null when GitHub could not be asked at all, which is reported
 *                                                                           as "not read" rather than as "no run"
 */
function checkRunsOf(string $repository, string $sha): ?array
{
    // One page of 100, with the TOTAL beside the rows: an empty answer then means GitHub could not be asked, while a total of zero means
    // the head genuinely has no run -- two different facts that `--paginate` of the rows alone cannot tell apart.
    $json = run(sprintf(
        'gh api %s --jq %s',
        escapeshellarg('repos/' . $repository . '/commits/' . $sha . '/check-runs?per_page=100'),
        escapeshellarg('{total: .total_count, runs: [.check_runs[] | {name: .name, conclusion: .conclusion, status: .status}]} | @json'),
    ));

    $answer = json_decode(trim($json), true);

    if (!is_array($answer) || !array_key_exists('total', $answer)) {
        return null;
    }

    $runs = [];

    foreach ((array) ($answer['runs'] ?? []) as $run) {
        if (!is_array($run) || !is_string($run['name'] ?? null)) {
            continue;
        }

        $runs[] = [
            'name' => $run['name'],
            'conclusion' => (string) ($run['conclusion'] ?? ''),
            'status' => (string) ($run['status'] ?? ''),
        ];
    }

    usort($runs, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

    return $runs;
}

/** What a reader needs from a head's jobs: how many of each conclusion, and the names of the ones that are not success. */
function summarise(?array $runs): array
{
    if ($runs === null) {
        return ['verdict' => 'NOT READ', 'detail' => 'GitHub could not be asked for this head'];
    }

    if ($runs === []) {
        return ['verdict' => 'NO RUN', 'detail' => 'no check run exists for this head'];
    }

    $counts = [];
    $notSuccess = [];

    foreach ($runs as $run) {
        $verdict = $run['status'] !== 'completed' ? $run['status'] : ($run['conclusion'] ?: 'unknown');
        $counts[$verdict] = ($counts[$verdict] ?? 0) + 1;

        if (!in_array($verdict, ['success', 'skipped', 'neutral'], true)) {
            $notSuccess[] = $run['name'] . ' (' . $verdict . ')';
        }
    }

    ksort($counts);
    $detail = [];

    foreach ($counts as $verdict => $count) {
        $detail[] = $count . ' ' . $verdict;
    }

    return [
        'verdict' => $notSuccess === [] ? 'every job success or skipped' : 'NOT GREEN',
        'detail' => implode(', ', $detail) . ($notSuccess === [] ? '' : ' -- ' . implode('; ', array_slice($notSuccess, 0, 6))),
    ];
}

$repository = argumentValue('repo', 'fullstackfull/lavkoo');
$out = argumentValue('out', TABLE);
$limit = (int) argumentValue('limit', '0');
$heads = headsOfTheRemote();
$titles = titlesOfTheLedger();

if ($heads === []) {
    fwrite(STDERR, "no pull request refs could be read from the remote; nothing was written\n");
    exit(2);
}

if (in_array('--check', $GLOBALS['argv'], true)) {
    $committed = is_file(ROOT . '/' . $out) ? (string) file_get_contents(ROOT . '/' . $out) : '';

    if ($committed === '') {
        fwrite(STDERR, $out . " is not in the tree; run this tool\n");
        exit(1);
    }

    $stale = [];

    foreach ($heads as $number => $sha) {
        if (preg_match('/^\| ' . $number . ' \|.*' . substr($sha, 0, 8) . '/m', $committed) !== 1 && str_contains($committed, '| ' . $number . ' |')) {
            $stale[] = $number;
        }
    }

    if ($stale !== []) {
        fwrite(STDERR, 'these heads have moved since the table was written: ' . implode(', ', $stale) . "\n");
        exit(1);
    }

    echo "every head in the table is the head the remote has\n";
    exit(0);
}

$read = $limit > 0 ? array_slice($heads, 0, $limit, preserve_keys: true) : $heads;
$readAt = gmdate('Y-m-d H:i') . ' UTC';
$rows = '';
$jobRows = '';
$green = 0;
$notGreen = 0;
$noRun = 0;
$notRead = 0;

foreach ($read as $number => $sha) {
    $runs = checkRunsOf(repository: $repository, sha: $sha);
    $summary = summarise($runs);

    match ($summary['verdict']) {
        'every job success or skipped' => $green++,
        'NOT GREEN' => $notGreen++,
        'NO RUN' => $noRun++,
        default => $notRead++,
    };

    $rows .= sprintf(
        "| %d | [`%s`](https://github.com/%s/pull/%d/commits/%s) | %s | %s | %s | %s |\n",
        $number,
        substr($sha, 0, 8),
        $repository,
        $number,
        $sha,
        $summary['verdict'],
        $summary['detail'],
        $readAt,
        $titles[$number] ?? '',
    );

    foreach ($runs ?? [] as $run) {
        $verdict = $run['status'] !== 'completed' ? $run['status'] : ($run['conclusion'] ?: 'unknown');

        if (in_array($verdict, ['success', 'skipped', 'neutral'], true)) {
            continue;
        }

        $jobRows .= sprintf("| %d | `%s` | %s | %s | %s |\n", $number, substr($sha, 0, 8), $run['name'], $verdict, $readAt);
    }
}

$table = sprintf(<<<'MARKDOWN'
# LAVKOO GCC — the CI of each pull request head, per job (%s)

**Generated by `docs/gcc/tools/build_ci_per_head.php`. Do not edit by hand.** Read-only: one `git ls-remote` for the heads the remote
really has and one `check-runs` read per head. It dispatches no run and writes nothing to GitHub.

Every reading below carries **the time it was taken**, because a head moves and a reading with no time is a claim about nothing. A head
whose row says `NOT READ` is one GitHub could not be asked about — which is not the same as a head with no run, and the two are never
merged here. `--check` fails when a head in this table is no longer the head the remote has, so a stale table is caught rather than read.

- Heads read: **%d** of the %d the remote has%s.
- **%d** have every job success or skipped, **%d** are NOT GREEN, **%d** have no run at all, **%d** could not be read.
- Read at **%s**. A job's verdict is its `conclusion`, or its `status` while it has not completed.

## 1. Per head

| PR | head | verdict | jobs | read at | title |
|---|---|---|---|---|---|
%s
## 2. Every job that is not success or skipped

The rows a reader of the tracker needs: the job, not the run. An empty table means every job of every head read above was success or
skipped at the time stated.

| PR | head | job | verdict | read at |
|---|---|---|---|---|
%s
MARKDOWN,
    $repository,
    count($read),
    count($heads),
    $limit > 0 ? sprintf(' (the %d highest-numbered, `--limit=%d`)', count($read), $limit) : '',
    $green,
    $notGreen,
    $noRun,
    $notRead,
    $readAt,
    $rows,
    $jobRows,
);

file_put_contents(ROOT . '/' . $out, $table);

printf("wrote %s: %d heads read, %d green, %d not green, %d with no run, %d not read\n", $out, count($read), $green, $notGreen, $noRun, $notRead);

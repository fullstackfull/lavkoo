<?php

declare(strict_types=1);

/**
 * The CI of every pull request head of one repository, **per job**, with the time it was read (M1-04, M3-13), and what became of each head
 * whose jobs did not all pass (axis-m: 1303).
 *
 * Why per job, and why a time. The tracker's own rule is that CI is read per job on a named SHA and never inferred -- a run is green or red
 * as a whole for reasons that have nothing to do with the job a reader cares about, and a head moves, so a reading with no time is a claim
 * about nothing. The ledger deliberately carried no CI column for exactly that reason. This fills it the only way that is honest: the
 * conclusion GitHub reports for each job of one head, and the moment this tool asked.
 *
 * Why two jobs are told apart. The deployment jobs report work for whoever deploys and are red on nearly every pull request BY DESIGN; the
 * merge gate leaves them out. Counted with the others they made 232 heads of 233 read NOT GREEN, and the seventy on which a test or a gate
 * had really not passed could not be seen among them.
 *
 * Why it follows a red head. A red on a closed pull request is history or it is a loss, and the table could not say which. Each one is
 * followed to where its commits went by questions GitHub answers: merged, in `main`, in the head of a pull request that was merged, or the
 * same tree as one. What none of those answers is written down, with its evidence, in FATES; a head nobody has followed is named and the
 * tool exits 1.
 *
 * Why the titles come from GitHub. They came from the backend's ledger whatever repository was asked for, so both app tables printed the
 * backend's titles beside the apps' heads.
 *
 * Read-only. Every question is a GET through `gh api`. It writes its table and nothing else; it dispatches no run, re-runs nothing, and never
 * writes to GitHub.
 *
 * usage: php docs/gcc/tools/build_ci_per_head.php [--repo=owner/name] [--limit=N] [--out=<file>] [--check]
 *        php docs/gcc/tools/build_ci_per_head.php --heads=<list> [--out=<file>] [--check]
 *   --repo   the repository whose pull requests are read (default: fullstackfull/lavkoo); each has its own table, in TABLES
 *   --limit  read only the N highest-numbered pull requests (the ones a reader is normally asking about)
 *   --heads  read the heads NAMED in this list instead, whatever their pull requests hold today, and say whether GitHub still answers what
 *            the document that named them said
 *   --out    the file to write, absolute or relative to the repository root
 *   --check  write nothing; exit 1 when the committed table is missing, leaves a head out, or names one its pull request no longer has
 */

const ROOT = __DIR__ . '/../../..';

const TABLES = [
    'fullstackfull/lavkoo' => 'docs/gcc/CI_PER_HEAD.md',
    'fullstackfull/lavkooapp' => 'docs/gcc/CI_PER_HEAD_CUSTOMER_APP.md',
    'fullstackfull/lavkooappseller' => 'docs/gcc/CI_PER_HEAD_SELLER_APP.md',
];

/** What became of a red head that none of the questions below answers, with the evidence. */
const FATES = 'docs/gcc/tools/data/what-became-of-a-red-head.json';

/** The jobs that fail by design, and what each reports. `docs/gcc/MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md` is the reasoning. */
const RED_BY_DESIGN = [
    'Deployment overlay (artifact, deploys nothing)' => 'what a file-copy release could not carry from the commit the server runs to this '
        . 'head: the same backlog on every pull request',
    'What this change asks of a deployment' => 'what this pull request leaves for a person to do by hand on the day it is deployed',
];

const PASSED = ['success', 'skipped', 'neutral'];

const GREEN = 'every job success or skipped';
const GREEN_BUT_FOR_DEPLOYMENT = 'only the deployment jobs are red';
const NOT_GREEN = 'NOT GREEN';
const NO_RUN = 'NO RUN';
const NOT_READ = 'NOT READ';

const NOBODY_HAS_SAID = '**nobody has said**';

/** How often a question is put before a head is written down as NOT READ: a table takes hundreds of them, and one or two fail in passing. */
const ATTEMPTS = 3;

function argumentValue(string $name, ?string $fallback = null): ?string
{
    foreach ($GLOBALS['argv'] as $argument) {
        if (str_starts_with($argument, '--' . $name . '=')) {
            return substr($argument, strlen($name) + 3);
        }
    }

    return $fallback;
}

function stopWith(string $reason, int $status): never
{
    fwrite(STDERR, $reason . "\n");
    exit($status);
}

function placeOf(string $path): string
{
    return str_starts_with($path, '/') ? $path : ROOT . '/' . $path;
}

/** @return array<mixed>|null null when GitHub could not be asked, which is never the same as an empty answer */
function ask(string $path): ?array
{
    for ($attempt = 1; $attempt <= ATTEMPTS; $attempt++) {
        $output = [];
        exec('gh api ' . escapeshellarg($path) . ' 2>/dev/null', $output, $status);
        $answer = $status === 0 ? json_decode(implode("\n", $output), true) : null;

        if (is_array($answer)) {
            return $answer;
        }
    }

    return null;
}

/**
 * The pull requests of one repository, newest first, with the titles and the heads GitHub has for them.
 *
 * @return array<int, array{title: string, head: string, state: string, merged: ?string, base: string}>
 */
function pullRequestsOf(string $repository): array
{
    static $read = [];

    if (isset($read[$repository])) {
        return $read[$repository];
    }

    $pulls = [];

    for ($page = 1; ; $page++) {
        $answer = ask("repos/{$repository}/pulls?state=all&per_page=100&page={$page}")
            ?? stopWith("the pull requests of {$repository} could not be read; nothing was written", 2);

        foreach ($answer as $pull) {
            $pulls[(int) $pull['number']] = [
                'title' => (string) $pull['title'],
                'head' => (string) $pull['head']['sha'],
                'state' => (string) $pull['state'],
                'merged' => $pull['merged_at'],
                'base' => (string) $pull['base']['ref'],
            ];
        }

        if (count($answer) < 100) {
            break;
        }
    }

    krsort($pulls);

    return $read[$repository] = $pulls;
}

function headOfMain(string $repository): string
{
    static $read = [];

    return $read[$repository] ??= (string) (ask("repos/{$repository}/commits/main")['sha']
        ?? stopWith("the head of main of {$repository} could not be read; nothing was written", 2));
}

/**
 * The check runs of one head, per job, however many pages they fill.
 *
 * @return list<array{name: string, verdict: string}>|null null when GitHub could not be asked at all, which is reported as "not read" rather
 *                                                         than as "no run"
 */
function checkRunsOf(string $repository, string $sha): ?array
{
    static $read = [];

    if (array_key_exists($repository . $sha, $read)) {
        return $read[$repository . $sha];
    }

    $runs = [];

    for ($page = 1; ; $page++) {
        $answer = ask("repos/{$repository}/commits/{$sha}/check-runs?per_page=100&page={$page}");

        if (!isset($answer['total_count'], $answer['check_runs'])) {
            return $read[$repository . $sha] = null;
        }

        foreach ($answer['check_runs'] as $run) {
            $runs[] = [
                'name' => (string) $run['name'],
                'verdict' => (string) ($run['status'] === 'completed' ? $run['conclusion'] : $run['status']),
            ];
        }

        if (count($runs) >= $answer['total_count'] || $answer['check_runs'] === []) {
            break;
        }
    }

    usort($runs, static fn (array $one, array $other): int => strcmp($one['name'], $other['name']));

    return $read[$repository . $sha] = $runs;
}

/**
 * What the jobs of one head come to: the verdict, how many of each conclusion, and the jobs behind it, the deployment ones apart.
 *
 * @param list<array{name: string, verdict: string}>|null $runs
 *
 * @return array{verdict: string, detail: string, others: list<array{name: string, verdict: string}>, deployment: list<string>}
 */
function readingOf(?array $runs): array
{
    if ($runs === null) {
        return ['verdict' => NOT_READ, 'detail' => 'GitHub could not be asked for this head', 'others' => [], 'deployment' => []];
    }

    if ($runs === []) {
        return ['verdict' => NO_RUN, 'detail' => 'no check run exists for this head', 'others' => [], 'deployment' => []];
    }

    $notPassed = array_filter($runs, static fn (array $run): bool => !in_array($run['verdict'], PASSED, true));
    $others = array_values(array_filter($notPassed, static fn (array $run): bool => !isset(RED_BY_DESIGN[$run['name']])));
    $deployment = array_filter($notPassed, static fn (array $run): bool => isset(RED_BY_DESIGN[$run['name']]));

    return [
        'verdict' => $others !== [] ? NOT_GREEN : ($deployment !== [] ? GREEN_BUT_FOR_DEPLOYMENT : GREEN),
        'detail' => countsOf(array_column($runs, 'verdict')) . namesOf($others),
        'others' => $others,
        'deployment' => array_values(array_unique(array_column($deployment, 'name'))),
    ];
}

/** @param list<string> $verdicts */
function countsOf(array $verdicts): string
{
    $counts = array_count_values($verdicts);
    ksort($counts);

    return implode(', ', array_map(static fn (string $verdict, int $count): string => "{$count} {$verdict}", array_keys($counts), $counts));
}

/** @param list<array{name: string, verdict: string}> $runs the first six by name; section 2 has them all */
function namesOf(array $runs): string
{
    $names = array_map(static fn (array $run): string => $run['name'] . ' (' . $run['verdict'] . ')', array_slice($runs, 0, 6));

    return $names === [] ? '' : ' -- ' . implode('; ', $names) . (count($runs) > 6 ? '; and ' . (count($runs) - 6) . ' more' : '');
}

/** Whether every commit of $part is in the history of $whole; null when GitHub could not be asked. The second page carries no list of files. */
function holds(string $repository, string $whole, string $part): ?bool
{
    $answer = ask("repos/{$repository}/compare/{$whole}...{$part}?per_page=1&page=2");

    return isset($answer['ahead_by']) ? $answer['ahead_by'] === 0 : null;
}

function treeOf(string $repository, string $sha): ?string
{
    static $read = [];

    return $read[$repository . $sha] ??= ask("repos/{$repository}/git/commits/{$sha}")['tree']['sha'] ?? null;
}

/** Where the commits of a head that did not pass went, or that nobody has said. */
function whatBecameOf(string $repository, int $number, string $sha): string
{
    $pull = pullRequestsOf($repository)[$number];

    if ($pull['state'] === 'open') {
        return $sha === $pull['head'] ? 'open: its next run answers for it' : 'open, and its head has moved since';
    }

    if ($sha === $pull['head'] && $pull['merged'] !== null && $pull['base'] === 'main') {
        return 'merged into main on ' . substr($pull['merged'], 0, 10);
    }

    if (holds($repository, headOfMain($repository), $sha) === true) {
        return 'closed, and every commit of it is in main';
    }

    return carriedBy($repository, $number, $sha) ?? writtenFates()[$sha] ?? NOBODY_HAS_SAID;
}

/** The later pull request, merged into main, that holds every commit of a head or its very tree. */
function carriedBy(string $repository, int $number, string $sha): ?string
{
    /** Those that carried another head are asked first: the heads of one round went in together, and every question costs seconds. */
    static $carriers = [];

    $mergedLater = array_filter(
        array_reverse(pullRequestsOf($repository), preserve_keys: true),
        static fn (array $pull, int $later): bool => $later > $number && $pull['merged'] !== null && $pull['base'] === 'main',
        ARRAY_FILTER_USE_BOTH,
    );

    foreach (array_intersect_key($carriers[$repository] ?? [], $mergedLater) + $mergedLater as $later => $carrier) {
        $merged = "pull request {$later}, merged into main on " . substr($carrier['merged'], 0, 10);

        if (holds($repository, $carrier['head'], $sha) === true) {
            $carriers[$repository][$later] = $carrier;

            return "closed, and every commit of it is in {$merged}";
        }

        if (treeOf($repository, $sha) !== null && treeOf($repository, $sha) === treeOf($repository, $carrier['head'])) {
            return "closed, and its whole tree is the tree of {$merged}";
        }
    }

    return null;
}

/** @return array<string, string> */
function writtenFates(): array
{
    return array_map(
        static fn (array $fate): string => $fate['what_became_of_it'] . ' (' . $fate['how_a_reader_checks_it'] . ')',
        json_decode((string) file_get_contents(ROOT . '/' . FATES), true, flags: JSON_THROW_ON_ERROR)['heads'],
    );
}

/**
 * What each job answers on main today. A job main skips, because it runs on pull requests only, answers on the head of the last pull request
 * that was merged into it.
 *
 * @return array<string, string> job name => its verdict, with where it was read when that is not main
 */
function answersOfToday(string $repository): array
{
    static $read = [];

    if (isset($read[$repository])) {
        return $read[$repository];
    }

    $answers = array_column(checkRunsOf($repository, headOfMain($repository)) ?? [], 'verdict', 'name');
    $merged = array_filter(pullRequestsOf($repository), static fn (array $pull): bool => $pull['merged'] !== null && $pull['base'] === 'main');
    uasort($merged, static fn (array $one, array $other): int => strcmp($other['merged'], $one['merged']));

    foreach (array_slice($merged, 0, 1, preserve_keys: true) as $number => $pull) {
        foreach (checkRunsOf($repository, $pull['head']) ?? [] as $run) {
            if (($answers[$run['name']] ?? 'skipped') === 'skipped' && $run['verdict'] !== 'skipped') {
                $answers[$run['name']] = $run['verdict'] . " on pull request {$number}";
            }
        }
    }

    return $read[$repository] = $answers;
}

/**
 * The jobs of today that answer for a job of then: the one of that name, or those it was split into since. A name that still holds its
 * `${{ matrix }}` is a matrix GitHub cancelled before it opened, and stands for every job of it.
 *
 * @param array<string, string> $today
 *
 * @return list<string>
 */
function jobsOfTodayFor(string $name, array $today): array
{
    if (isset($today[$name])) {
        return [$name];
    }

    $pattern = str_contains($name, '${{')
        ? '/^' . preg_replace('/\\\\\$\\\\{\\\\{.*?\\\\}\\\\}/', '.+', preg_quote($name, '/')) . '$/'
        : '/^' . preg_quote(rtrim($name, ')'), '/') . '[ ,)]/';

    return array_values(array_filter(
        (array) preg_grep($pattern, array_keys($today)),
        static fn (string $job): bool => !isset(RED_BY_DESIGN[$job]),
    ));
}

/** What the same job answers today, in a word or two. */
function answerOfToday(string $repository, string $name): string
{
    $today = answersOfToday($repository);
    $jobs = jobsOfTodayFor($name, $today);

    if ($jobs === []) {
        return 'no job of this name today';
    }

    $verdicts = array_values(array_unique(array_intersect_key($today, array_flip($jobs))));

    return implode(', ', $verdicts) . (count($jobs) > 1 ? ', as ' . count($jobs) . ' jobs' : '');
}

/** Whether a job passes today, by what `answerOfToday()` says of it: one split into several since passes when every one of them does. */
function passesToday(string $answer): bool
{
    $verdicts = explode(', ', (string) preg_replace('/, as \d+ jobs$/', '', $answer));

    return preg_grep('/^(?:success|skipped)\b/', $verdicts, PREG_GREP_INVERT) === [];
}

/** @param list<string> $answers what each job that did not pass on a head answers today */
function howManyPassToday(array $answers): string
{
    $passing = count(array_filter($answers, passesToday(...)));

    return $passing === count($answers) ? "all {$passing} pass" : "{$passing} of " . count($answers) . ' pass';
}

/**
 * One head, read: its jobs, and what became of it when they did not all pass.
 *
 * @return array{repository: string, number: int, sha: string, title: string, fate: string, verdict: string, detail: string,
 *               others: list<array{name: string, verdict: string}>, deployment: list<string>}
 */
function headRead(string $repository, int $number, string $sha): array
{
    $reading = readingOf(checkRunsOf($repository, $sha));
    $followed = in_array($reading['verdict'], [NOT_GREEN, NO_RUN], true);

    return [
        'repository' => $repository,
        'number' => $number,
        'sha' => $sha,
        'title' => pullRequestsOf($repository)[$number]['title'],
        ...$reading,
        'fate' => $followed ? whatBecameOf($repository, $number, $sha) : '',
    ];
}

function cell(string $text): string
{
    return str_replace(['|', "\n"], ['\\|', ' '], $text);
}

function linkTo(array $head): string
{
    return sprintf(
        '[`%s`](https://github.com/%s/pull/%d/commits/%s)',
        substr($head['sha'], 0, 8),
        $head['repository'],
        $head['number'],
        $head['sha'],
    );
}

/** @param list<string> $cells */
function row(array $cells): string
{
    return '| ' . implode(' | ', array_map(cell(...), $cells)) . " |\n";
}

/** How a head is named in the first column: by its number, and by its repository too where the table holds more than one. */
function nameOf(array $head, bool $severalRepositories): string
{
    return $severalRepositories ? substr($head['repository'], strlen('fullstackfull/')) . ' ' . $head['number'] : (string) $head['number'];
}

/** @param list<array<string, mixed>> $heads */
function countOf(array $heads, string $verdict): int
{
    return count(array_filter($heads, static fn (array $head): bool => $head['verdict'] === $verdict));
}

/**
 * The three sections every table shares: each job that did not pass, what became of each head behind them, and the deployment jobs.
 *
 * @param list<array<string, mixed>> $heads
 */
function whatDidNotPass(array $heads, bool $severalRepositories, string $readAt): string
{
    $jobs = '';
    $fates = '';
    $byDesign = array_fill_keys(array_keys(RED_BY_DESIGN), []);

    foreach ($heads as $head) {
        $name = nameOf($head, $severalRepositories);
        $today = [];

        foreach ($head['others'] as $run) {
            $answer = answerOfToday($head['repository'], $run['name']);
            $today[] = $answer;
            $jobs .= row([$name, '`' . substr($head['sha'], 0, 8) . '`', $run['name'], $run['verdict'], $answer, $readAt]);
        }

        foreach ($head['deployment'] as $job) {
            $byDesign[$job][] = $name;
        }

        if ($head['fate'] !== '') {
            $what = $head['others'] === [] ? 'no job ran' : countsOf(array_column($head['others'], 'verdict'));
            $fates .= row([$name, linkTo($head), $what, $head['fate'], $today === [] ? '—' : howManyPassToday($today)]);
        }
    }

    $deployment = '';

    foreach (RED_BY_DESIGN as $job => $reports) {
        $deployment .= row([$job, (string) count($byDesign[$job]), $reports]);
    }

    return <<<MARKDOWN
        ## 2. Every job that did not pass, the deployment jobs apart

        The rows a reader of the tracker needs: the job, not the run. The fifth column is what the job of that name answers today on `main`, or,
        where `main` skips it because it runs on pull requests only, on the head of the last pull request merged into it. An empty table means
        every such job of every head read above was success or skipped at the time stated.

        | PR | head | job | verdict | the same job today | read at |
        |---|---|---|---|---|---|
        {$jobs}
        ## 3. What became of each head whose job failed, was cancelled, never finished or never ran

        A head is followed to where its commits went by asking GitHub; what GitHub cannot answer is written, with its evidence, in
        `docs/gcc/tools/data/what-became-of-a-red-head.json`.

        | PR | head | what did not pass | what became of the head | the same jobs today |
        |---|---|---|---|---|
        {$fates}
        ## 4. The deployment jobs, which fail by design

        They read no behaviour and are not required to merge: each reports work for whoever deploys. The reasoning is in
        [`MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md`](MERGE-VERSUS-DEPLOY-WHAT-THE-OVERLAY-REDS-MEAN.md).

        | job | red on so many of the heads above | what its red reports |
        |---|---:|---|
        {$deployment}
        MARKDOWN;
}

/** The names of the heads that did not pass and that nobody has followed. */
function unfollowed(array $heads): array
{
    return array_map(
        static fn (array $head): string => nameOf($head, severalRepositories: true) . ' ' . substr($head['sha'], 0, 8),
        array_values(array_filter($heads, static fn (array $head): bool => $head['fate'] === NOBODY_HAS_SAID)),
    );
}

function writeTable(string $out, string $table, array $heads): never
{
    file_put_contents(placeOf($out), rtrim($table) . "\n");

    printf(
        "wrote %s: %d heads read, %d green, %d green but for the deployment jobs, %d not green, %d with no run, %d not read\n",
        $out,
        count($heads),
        countOf($heads, GREEN),
        countOf($heads, GREEN_BUT_FOR_DEPLOYMENT),
        countOf($heads, NOT_GREEN),
        countOf($heads, NO_RUN),
        countOf($heads, NOT_READ),
    );

    if (unfollowed($heads) !== []) {
        stopWith('nobody has said what became of these heads, and GitHub does not either; write it in ' . FATES . ': '
            . implode(', ', unfollowed($heads)), 1);
    }

    exit(0);
}

/** The committed table, or a refusal that says to write it. */
function committed(string $out): string
{
    return is_file(placeOf($out))
        ? (string) file_get_contents(placeOf($out))
        : stopWith("{$out} is not in the tree; run this tool", 1);
}

/** @param array<int|string, string> $expected how a row names a head => the head it must name */
function checkTheHeadsOf(string $out, array $expected): never
{
    $table = committed($out);
    $wrong = [];

    foreach ($expected as $name => $sha) {
        if (preg_match('/^\| ' . preg_quote((string) $name, '/') . ' \| \[`([0-9a-f]{8})`\]/m', $table, $row) !== 1) {
            $wrong[] = "{$name} has no row";
        } elseif ($row[1] !== substr($sha, 0, 8)) {
            $wrong[] = "{$name} has moved to " . substr($sha, 0, 8);
        }
    }

    if ($wrong !== []) {
        stopWith("{$out} is not what GitHub has: " . implode('; ', $wrong), 1);
    }

    echo "every head is in {$out}, and each is the head its pull request has\n";
    exit(0);
}

/** The table of one repository: every pull request it has, or the newest of them. */
function tableOfTheRepository(string $repository, int $limit, ?string $out): never
{
    $out ??= TABLES[$repository] ?? stopWith("{$repository} has no table of its own; name one with --out", 2);
    $pulls = pullRequestsOf($repository);
    $asked = $limit > 0 ? array_slice($pulls, 0, $limit, preserve_keys: true) : $pulls;

    if ($asked === []) {
        stopWith("{$repository} has no pull request to read; nothing was written", 2);
    }

    if (in_array('--check', $GLOBALS['argv'], true)) {
        checkTheHeadsOf($out, array_map(static fn (array $pull): string => $pull['head'], $asked));
    }

    $readAt = gmdate('Y-m-d H:i') . ' UTC';
    $heads = [];
    $rows = '';

    foreach ($asked as $number => $pull) {
        $heads[] = $head = headRead($repository, $number, $pull['head']);
        $rows .= row([(string) $number, linkTo($head), $head['verdict'], $head['detail'], $readAt, $head['title']]);
    }

    $main = readingOf(checkRunsOf($repository, headOfMain($repository)));

    writeTable($out, sprintf(
        <<<'MARKDOWN'
            # LAVKOO GCC — the CI of each pull request head, per job (%s)

            **Generated by `docs/gcc/tools/build_ci_per_head.php`. Do not edit by hand.** Read-only: it asks GitHub for the pull requests of this
            repository, with their titles and heads, and for the check runs of each head. It dispatches no run and writes nothing to GitHub.

            Every reading below carries **the time it was taken**, because a head moves and a reading with no time is a claim about nothing. A head
            whose row says `NOT READ` is one GitHub could not be asked about — which is not the same as a head with no run, and the two are never
            merged here. `--check` fails when a pull request has no row or its head is no longer the one in it, so a stale table is caught rather
            than read.

            - Heads read: **%d** of the %d the repository has%s.
            - **%d** have every job success or skipped, and on **%d** only the deployment jobs are red, which they are by design (section 4).
            - **%d** are NOT GREEN for another job, **%d** have no run at all, **%d** could not be read. Section 3 says what became of each.
            - Read at **%s**. A job's verdict is its `conclusion`, or its `status` while it has not completed.
            - `main` was `%s` at that time: %s.

            ## 1. Per head

            | PR | head | verdict | jobs | read at | title |
            |---|---|---|---|---|---|
            %s
            %s
            MARKDOWN,
        $repository,
        count($heads),
        count($pulls),
        $limit > 0 ? sprintf(' (the %d highest-numbered, `--limit=%d`)', count($heads), $limit) : '',
        countOf($heads, GREEN),
        countOf($heads, GREEN_BUT_FOR_DEPLOYMENT),
        countOf($heads, NOT_GREEN),
        countOf($heads, NO_RUN),
        countOf($heads, NOT_READ),
        $readAt,
        substr(headOfMain($repository), 0, 8),
        $main['detail'],
        $rows,
        whatDidNotPass($heads, severalRepositories: false, readAt: $readAt),
    ), $heads);
}

/** The record of a list of heads somebody named: what the document that named them said, and what GitHub answers now. */
function recordOfTheNamedHeads(string $listPath, ?string $out): never
{
    $list = json_decode((string) file_get_contents(placeOf($listPath)), true, flags: JSON_THROW_ON_ERROR);
    $document = (string) file_get_contents(placeOf($list['named_by']));
    $out ??= $list['record'];
    $readAt = gmdate('Y-m-d H:i') . ' UTC';
    $named = [];

    foreach ($list['statements'] as $statement) {
        if (substr_count($document, $statement['words']) !== 1) {
            stopWith("these words are not in {$list['named_by']} once: {$statement['words']}", 1);
        }

        foreach ($statement['heads'] as $number => $sha) {
            $named[] = [...$statement, 'number' => (int) $number, 'sha' => $sha];
        }
    }

    if (in_array('--check', $GLOBALS['argv'], true)) {
        $names = array_map(static fn (array $one): string => nameOf($one, severalRepositories: true), $named);
        checkTheHeadsOf($out, array_combine($names, array_column($named, 'sha')));
    }

    $heads = [];
    $moved = [];
    $rows = '';
    $same = 0;

    foreach ($named as $one) {
        $sha = ask("repos/{$one['repository']}/commits/{$one['sha']}")['sha']
            ?? stopWith("GitHub does not know {$one['sha']} in {$one['repository']}; nothing was written", 2);
        $heads[] = $head = headRead($one['repository'], $one['number'], $sha);
        $today = pullRequestsOf($one['repository'])[$one['number']]['head'];
        $agrees = $head['verdict'] === $one['verdict'];
        $same += (int) $agrees;

        if ($today !== $sha) {
            $moved[] = nameOf($head, severalRepositories: true) . ' (`' . substr($sha, 0, 8) . '`)';
        }

        $rows .= row([
            nameOf($head, severalRepositories: true),
            linkTo($head),
            $today === $sha ? 'the same' : '`' . substr($today, 0, 8) . '`',
            $one['verdict'],
            $agrees ? 'the same' : '**' . $head['verdict'] . '**',
            $head['detail'],
            $readAt,
            $head['title'],
        ]);
    }

    $statements = implode("\n", array_map(
        static fn (array $statement): string => '- ' . implode(', ', array_keys($statement['heads'])) . ' of `' . $statement['repository']
            . '`, read as "' . $statement['verdict'] . '": «' . $statement['words'] . '»',
        $list['statements'],
    ));

    writeTable($out, sprintf(
        <<<'MARKDOWN'
            # LAVKOO GCC — %s

            **Generated by `docs/gcc/tools/build_ci_per_head.php --heads=%s`. Do not edit by hand.** Read-only: it
            asks GitHub for the check runs of each head named below. It dispatches no run and writes nothing to GitHub.

            %s

            - Heads named: **%d**, by [`%s`](%s). The pull requests of **%d** have moved since: %s.
            - GitHub answers today what that document said on **%d** of them.
            - On **%d** only the deployment jobs are red, which they are by design (section 4); **%d** are green outright.
            - **%d** are NOT GREEN for another job, **%d** have no run at all, **%d** could not be read. Section 3 says what became of each.
            - Read at **%s**. A job's verdict is its `conclusion`, or its `status` while it has not completed.

            What the document said, in its own words:

            %s

            ## 1. Per head

            | PR | head | the pull request's head today | the document said | GitHub says today | jobs | read at | title |
            |---|---|---|---|---|---|---|---|
            %s
            %s
            MARKDOWN,
        $list['title'],
        $listPath,
        wordwrap($list['why'], 140),
        count($heads),
        basename($list['named_by']),
        substr($list['named_by'], strlen('docs/gcc/')),
        count($moved),
        implode(', ', $moved),
        $same,
        countOf($heads, GREEN_BUT_FOR_DEPLOYMENT),
        countOf($heads, GREEN),
        countOf($heads, NOT_GREEN),
        countOf($heads, NO_RUN),
        countOf($heads, NOT_READ),
        $readAt,
        $statements,
        $rows,
        whatDidNotPass($heads, severalRepositories: true, readAt: $readAt),
    ), $heads);
}

$listPath = argumentValue('heads');
$out = argumentValue('out');

$listPath === null
    ? tableOfTheRepository((string) argumentValue('repo', 'fullstackfull/lavkoo'), (int) argumentValue('limit', '0'), $out)
    : recordOfTheNamedHeads($listPath, $out);

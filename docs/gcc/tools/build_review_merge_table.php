<?php

declare(strict_types=1);

/**
 * Writes into `docs/gcc/REVIEW_GATES.md` one row for everything that went into `main` since 2026-11-12: the day, the head that went in, the
 * reviews that had to read it and whether anybody had (M1-13).
 *
 * Why generated: a gate that nobody opened leaves no trace by itself. Work of all six packs reached `main` between 23 November and 16
 * December, and the only document that names the gates went on saying "no review has been requested" as if nothing had passed them. A list
 * written by hand would have been true for one day; this one is read off the history, so a merge without a row is something a check can
 * find.
 *
 * HOW A ROW IS READ. A step is a commit of `main`'s own line: a merge, a pull request squashed into one commit, or a commit pushed straight
 * onto it. The reviews of a step are those `scripts/ci/review-gates-touched.php` names, by the same rule, for the paths `main` changed in
 * it and for those the head that went in had changed, and those whose pack names that head. The first alone would miss the morning of 23
 * November, when an integration branch carried nearly everything in at once and the heads behind it were merged one by one, changing
 * nothing any more and unread like the rest; the second alone would miss what was settled in a merge itself. What a head had changed is
 * therefore everything since it left `main`'s own line: since the newest step it holds, whatever `main` held of it when it went in, and
 * what it was stacked on included. "merged with the gate open" means that no pack holds an approval of that head dated on or before that
 * day.
 *
 * WHAT WENT IN INSIDE A STEP has no step of its own: a branch that carried several pull requests leaves their numbers nowhere on `main`'s
 * line. The second table is of those, read off GitHub's own list of the pull requests: each whose last head `main` holds and no step names,
 * with the step that carried it.
 *
 * WHICH LINE IS `main`'S. Git's first parent, except where somebody merged `main` into a line of their own and pushed that, as on the
 * customer app's `main` on 2026-12-22: its first parent is then what went in, and `main` as it was is the other one. The steps already
 * recorded say which, so such a push adds its row and takes none of the others away.
 *
 * WHICH STEPS ARE ASKED FOR. Those the checkout's own history holds, without the checkout's own commit: a merge cannot carry its own row,
 * and a branch that has not taken a merge in cannot be asked to record it. So the branch that is cut from a new `main` writes the row, and
 * no other open pull request turns red because somebody merged. On `main` itself nobody could have written the rows of the steps that came
 * after the last recorded one -- two pull requests merged one after the other leave the first of them without a row -- so there they are
 * named and not refused, and the next branch is where they are asked for.
 *
 * Usage: php docs/gcc/tools/build_review_merge_table.php [--check] [--head=<revision>] [--main=<revision>] [--root=<repository>]
 *        php docs/gcc/tools/build_review_merge_table.php --print --history=<clone of an app> --pulls=<its list> --since=<commit>
 *   --check   write nothing, exit 1 when the tables are not what this would write
 *   --print   write nothing, print the rows: how the tables of the two apps are made, whose history is not in this repository
 *   --pulls   the pull requests as GitHub gave them, written by tracker-generator/fetch_lavkoo_pulls.py --repo=<owner/name> --out=<file>;
 *             lavkoo's own list is the default for lavkoo, and an app has none here
 * Needs the whole history of `main` (a shallow clone is refused with exit 2).
 */

require_once dirname(__DIR__, 3) . '/scripts/ci/review-gates-touched.php';

use ReviewGates\Outcome;
use ReviewGates\Register;
use ReviewGates\Repository;
use ReviewGates\WhatEachReviewReads;

/** `main` as it stood on 2026-11-12, when the owner's charter was written into it: the last commit before the first merge. */
const SINCE = 'c5c04b7b';

const BEGIN = '<!-- merge table: written by docs/gcc/tools/build_review_merge_table.php -->';
const END = '<!-- end of the merge table -->';

const HEADER = "| Day (UTC) | On `main` | Head that went in | Came as | Reviews it touches | State |\n|---|---|---|---|---|---|\n";

const HEADER_OF_WHAT_WENT_IN_INSIDE = "| Pull request | Its last head | Inside the step | Day (UTC) | On GitHub | Reviews it touches | State |\n"
    . "|---|---|---|---|---|---|---|\n";

/** What stands for the head of a squashed pull request GitHub's list does not record as merged: no commit of `main` is that head. */
const NOT_KNOWN = 'not known here';

/** The numbers and heads of the pull requests as GitHub gave them, for the merges whose message names none. */
const PULL_REQUESTS = 'docs/gcc/tools/tracker-generator/data/lavkoo-pulls.json';

/**
 * `main`'s own line of commits since the table's first day: its steps, which of them brought a commit in, and what a head had changed.
 *
 * @phpstan-type Step array{commit: string, before: string, brought: ?string, day: string, subject: string}
 */
final class LineOfMain
{
    /** @var array<string, array{parents: list<string>, day: string, subject: string}> every commit `main` gained, by its name */
    private readonly array $commits;

    /** @var array<string, Step> the steps by their commits, oldest first */
    private readonly array $steps;

    /** @var array<string, Step> for every commit `main` gained, the first step that holds it */
    private readonly array $broughtBy;

    /** @param list<string> $recorded the steps the register names, oldest first */
    public function __construct(private readonly Repository $history, private readonly string $since, string $main, array $recorded)
    {
        $this->commits = $this->commitsUpTo($main);
        $this->steps = $this->stepsUpTo($main, array_values(array_filter($recorded, fn (string $step): bool => isset($this->commits[$step]))));
        $this->broughtBy = $this->commitsByTheirStep();
    }

    /** @return list<Step> oldest first */
    public function steps(): array
    {
        return array_values($this->steps);
    }

    /**
     * The steps a checkout can be asked for: those it holds, without the commit whose own row this would be.
     *
     * @return list<Step>
     */
    public function stepsAskedOf(string $head): array
    {
        $held = array_flip(explode("\n", trim($this->history->read(['rev-list', "{$this->since}..{$head}"]))));

        return array_values(array_diff_key(array_intersect_key($this->steps, $held), [$head => true]));
    }

    public function isStep(string $commit): bool
    {
        return isset($this->steps[$commit]);
    }

    /** @return ?Step the step that brought a commit into `main`, null when `main` does not hold it or held it before the first day */
    public function stepThatBrought(string $commit): ?array
    {
        return $this->broughtBy[$commit] ?? null;
    }

    /** @return list<string> the paths a head had changed since it left this line */
    public function changedBy(string $head): array
    {
        return $this->history->changedPaths($this->newestStepUnder($head) ?? $this->history->mergeBase($this->since, $head), $head);
    }

    /** The newest step a head was built on, null when it was cut before the first of them. A step holds the older ones, so none is looked behind. */
    private function newestStepUnder(string $head): ?string
    {
        $found = [];
        $seen = [];
        $toFollow = $this->commits[$head]['parents'] ?? [];
        while ($toFollow !== []) {
            $commit = array_pop($toFollow);
            if ($this->isStep($commit)) {
                $found[$commit] = true;
            } elseif (isset($this->commits[$commit]) && !isset($seen[$commit])) {
                $seen[$commit] = true;
                array_push($toFollow, ...$this->commits[$commit]['parents']);
            }
        }

        return array_key_last(array_intersect_key($this->steps, $found));
    }

    /** @return array<string, array{parents: list<string>, day: string, subject: string}> */
    private function commitsUpTo(string $main): array
    {
        $commits = [];
        $log = $this->history->read(['log', '--format=%H%x1f%P%x1f%ct%x1f%s', "{$this->since}..{$main}"]);
        foreach (array_filter(explode("\n", $log)) as $line) {
            [$commit, $parents, $time, $subject] = explode("\x1f", $line, 4);
            $commits[$commit] = ['parents' => explode(' ', $parents), 'day' => gmdate('Y-m-d', (int) $time), 'subject' => $subject];
        }

        return $commits;
    }

    /**
     * @param list<string> $recorded
     * @return array<string, Step>
     */
    private function stepsUpTo(string $main, array $recorded): array
    {
        $steps = [];
        for ($commit = $main; isset($this->commits[$commit]); $commit = $before) {
            ['parents' => $parents, 'day' => $day, 'subject' => $subject] = $this->commits[$commit];
            $recorded = array_values(array_diff($recorded, [$commit]));
            $before = $this->mainBefore($parents, $recorded);
            $brought = array_values(array_diff($parents, [$before]))[0] ?? null;
            $steps[$commit] = ['commit' => $commit, 'before' => $before, 'brought' => $brought, 'day' => $day, 'subject' => $subject];
        }

        return array_reverse($steps);
    }

    /**
     * The parent that is `main` as it stood before a step: the one that holds the newest of the older steps recorded, and git's first
     * parent when nothing is recorded or both hold it.
     *
     * @param list<string> $parents
     * @param list<string> $recorded the recorded steps older than this one, oldest first
     */
    private function mainBefore(array $parents, array $recorded): string
    {
        $newest = end($recorded);
        if ($newest === false || count($parents) === 1) {
            return $parents[0];
        }

        foreach ($parents as $parent) {
            if ($parent === $newest || $this->history->holds($parent, $newest)) {
                return $parent;
            }
        }

        return $parents[0];
    }

    /** @return array<string, Step> */
    private function commitsByTheirStep(): array
    {
        $broughtBy = [];
        foreach ($this->steps as $step) {
            $toFollow = [$step['commit']];
            while ($toFollow !== []) {
                $commit = array_pop($toFollow);
                if (isset($this->commits[$commit]) && !isset($broughtBy[$commit])) {
                    $broughtBy[$commit] = $step;
                    array_push($toFollow, ...$this->commits[$commit]['parents']);
                }
            }
        }

        return $broughtBy;
    }
}

/**
 * The steps after the last recorded one, for a checkout that is a commit of `main` itself; none for a branch, which can write their rows.
 *
 * @param list<array{commit: string, before: string, brought: ?string, day: string, subject: string}> $steps
 * @param list<string> $recorded
 * @return list<array{commit: string, before: string, brought: ?string, day: string, subject: string}>
 */
function stepsNobodyCouldRecord(string $head, LineOfMain $line, array $steps, array $recorded): array
{
    $written = array_keys(array_intersect(array_column($steps, 'commit'), $recorded));

    return $line->isStep($head) ? array_slice($steps, $written === [] ? 0 : max($written) + 1) : [];
}

/** @return list<string> the steps the tables of the register name and this history holds, oldest first */
function stepsRecorded(string $register, Repository $history): array
{
    preg_match_all('/^\| \d{4}-\d\d-\d\d \| `([0-9a-f]{8})` \|/m', $register, $rows);

    return array_values(array_filter(array_map($history->commitOrNull(...), $rows[1])));
}

/**
 * The pull requests by number, as GitHub gave them.
 *
 * @return array<int, array{number: int, sha: string, merged: bool}>
 */
function pullRequests(string $file): array
{
    return is_file($file) ? array_column(json_decode((string) file_get_contents($file), true), null, 'number') : [];
}

/**
 * What a step was: the head that went in, and whether it came as a pull request, as a branch no pull request has as its head, or as a push.
 *
 * @param array{commit: string, before: string, brought: ?string, day: string, subject: string} $step
 * @param array<int, array{number: int, sha: string, merged: bool}> $pulls
 * @return array{head: ?string, as: string, number: ?int}
 */
function whatWentIn(array $step, array $pulls): array
{
    $merged = $step['brought'];
    $number = preg_match('/^Merge pull request #(\d+)|\(#(\d+)\)$/', $step['subject'], $named) === 1
        ? (int) end($named)
        : (array_search($merged ?? $step['commit'], array_column($pulls, 'sha', 'number'), true) ?: null);
    $head = $number !== null && $merged === null ? lastHeadOf($number, $pulls) : $merged ?? $step['commit'];

    return ['head' => $head, 'number' => $number, 'as' => match (true) {
        $number !== null && $head === $step['commit'] => "PR {$number}, fast-forward",
        $number !== null && $merged === null => "PR {$number}, squashed",
        $number !== null => "PR {$number}",
        $merged !== null => 'a branch',
        default => 'a push',
    }];
}

/**
 * The head of a pull request whose commit on `main` is another one. While it was open its head could still move, so a list that does not
 * record it as merged does not say which head went in.
 *
 * @param array<int, array{number: int, sha: string, merged: bool}> $pulls
 */
function lastHeadOf(int $number, array $pulls): ?string
{
    return ($pulls[$number]['merged'] ?? false) ? $pulls[$number]['sha'] : null;
}

/**
 * The reviews that have to read a step: by the paths `main` changed in it, by those the head that went in had changed, and by the packs
 * that name that head.
 *
 * @param array{commit: string, before: string, brought: ?string, day: string, subject: string} $step
 * @return list<string>
 */
function reviewsOfStep(array $step, ?string $head, LineOfMain $line, Register $register, Repository $history): array
{
    $paths = $history->changedPaths($step['before'], $step['commit']);
    if ($step['brought'] !== null) {
        $paths = [...$paths, ...$line->changedBy($step['brought'])];
    }

    return reviewsAmong($paths, $head, $register);
}

/**
 * @param list<string> $paths
 * @return list<string>
 */
function reviewsAmong(array $paths, ?string $head, Register $register): array
{
    $reviews = [...array_keys(WhatEachReviewReads::among($paths)), ...($head === null ? [] : $register->reviewsThatName($head))];
    sort($reviews);

    return array_values(array_unique($reviews));
}

/**
 * The reviews among these that no approval of this head had opened by that day: all of them when it is not known which head went in.
 *
 * @param list<string> $reviews
 * @return list<string>
 */
function openOn(string $day, ?string $head, array $reviews, Register $register, Repository $history): array
{
    if ($head === null) {
        return $reviews;
    }

    return array_values(array_filter($reviews, static function (string $review) use ($day, $head, $register, $history): bool {
        $readInTime = array_filter($register->outcomesOf($review), static fn (Outcome $outcome): bool => $outcome->isComplete()
            && $outcome->date <= $day && $outcome->isAbout($head, $history));

        return $readInTime === [] || !end($readInTime)->approves();
    }));
}

/**
 * @param list<string> $reviews
 * @param list<string> $open
 */
function stateOf(array $reviews, array $open, bool $pushed, bool $headIsKnown = true): string
{
    $went = $pushed ? 'pushed' : 'merged';

    return match (true) {
        $reviews === [] => 'no review reads it',
        !$headIsKnown => "{$went}, and no reading can be looked for without its head",
        $open === [] => 'approved before it went in',
        $open === $reviews => "{$went} with the gate open",
        default => "{$went} with " . implode(', ', $open) . ' open',
    };
}

/** @param list<string> $cells */
function row(array $cells): string
{
    return '| ' . implode(' | ', $cells) . " |\n";
}

function short(?string $commit): string
{
    return $commit === null ? NOT_KNOWN : '`' . substr($commit, 0, 8) . '`';
}

/**
 * How many of the rows touch each review.
 *
 * @param list<list<string>> $reviewsOfEach
 */
function counted(array $reviewsOfEach): string
{
    $all = array_merge(...$reviewsOfEach);

    return implode(', ', array_map(
        static fn (string $review): string => "{$review} " . count(array_keys($all, $review, true)),
        array_keys(WhatEachReviewReads::PATHS),
    ));
}

/**
 * The table of the steps and the sentence that counts it.
 *
 * @param list<array{commit: string, before: string, brought: ?string, day: string, subject: string}> $steps
 * @param array<int, array{number: int, sha: string, merged: bool}> $pulls
 */
function tableOfSteps(Repository $history, Register $register, array $steps, LineOfMain $line, array $pulls): string
{
    $rows = '';
    $touched = [];
    $unread = 0;

    foreach ($steps as $step) {
        ['head' => $head, 'as' => $as] = whatWentIn($step, $pulls);
        $reviews = reviewsOfStep($step, $head, $line, $register, $history);
        $open = openOn($step['day'], $head, $reviews, $register, $history);
        $touched[] = $reviews;
        $unread += $open === [] ? 0 : 1;
        $rows .= row([
            $step['day'],
            short($step['commit']),
            short($head),
            $as,
            $reviews === [] ? 'none' : implode(', ', $reviews),
            stateOf($reviews, $open, pushed: $as === 'a push', headIsKnown: $head !== null),
        ]);
    }

    return count($steps) . ' steps of `main`. ' . count(array_filter($touched)) . ' of them touch a review (' . counted($touched)
        . "; one step can touch several), and {$unread} of those went in with a gate open.\n\n" . HEADER . $rows;
}

/**
 * @param array<int, array{number: int, sha: string, merged: bool}> $pulls
 * @return array<int, int> the numbers the steps of `main` name, as keys
 */
function pullRequestsThatAreSteps(LineOfMain $line, array $pulls): array
{
    $numbers = array_map(static fn (array $step): ?int => whatWentIn($step, $pulls)['number'], $line->steps());

    return array_flip(array_filter($numbers));
}

/**
 * The table of the pull requests that went in inside a step, and the sentence that counts it.
 *
 * @param list<array{commit: string, before: string, brought: ?string, day: string, subject: string}> $steps
 * @param array<int, array{number: int, sha: string, merged: bool}> $pulls
 */
function tableOfWhatWentInInside(Repository $history, Register $register, array $steps, LineOfMain $line, array $pulls): string
{
    $rows = '';
    $touched = [];
    $unread = 0;
    $asked = array_column($steps, 'commit');

    foreach (array_diff_key($pulls, pullRequestsThatAreSteps($line, $pulls)) as $number => $pull) {
        $carrier = $line->stepThatBrought($pull['sha']);
        if ($carrier === null || !in_array($carrier['commit'], $asked, true)) {
            continue;
        }
        $reviews = reviewsAmong($line->changedBy($pull['sha']), $pull['sha'], $register);
        $open = openOn($carrier['day'], $pull['sha'], $reviews, $register, $history);
        $touched[] = $reviews;
        $unread += $open === [] ? 0 : 1;
        $rows .= row([
            "PR {$number}",
            short($pull['sha']),
            short($carrier['commit']),
            $carrier['day'],
            $pull['merged'] ? 'merged' : 'not merged',
            $reviews === [] ? 'none' : implode(', ', $reviews),
            stateOf($reviews, $open, pushed: false),
        ]);
    }

    return $rows === '' ? '' : "\n" . count($touched) . ' more pull requests went in inside one of these steps. ' . count(array_filter($touched))
        . ' of them touch a review (' . counted($touched) . "), and {$unread} of those went in with a gate open.\n\n"
        . HEADER_OF_WHAT_WENT_IN_INSIDE . $rows;
}

/** The document with the text between the two marks replaced. */
function withTable(string $document, string $table): string
{
    $begin = strpos($document, BEGIN);
    $end = strpos($document, END);
    if ($begin === false || $end === false || $end < $begin) {
        throw new RuntimeException(Register::PATH . ' does not hold the two marks the table is written between.');
    }

    return substr($document, 0, $begin + strlen(BEGIN)) . "\n" . $table . substr($document, $end);
}

$options = getopt('', ['check', 'print', 'head:', 'main:', 'root:', 'history:', 'since:', 'pulls:']);
$root = $options['root'] ?? dirname(__DIR__, 3);
$unwritten = [];

try {
    $history = new Repository($options['history'] ?? $root);
    if (trim($history->read(['rev-parse', '--is-shallow-repository'])) === 'true') {
        throw new RuntimeException('this is a shallow clone, and the table needs the whole history of main.');
    }

    $main = $history->commit($options['main'] ?? 'origin/main');
    $head = $history->commit($options['head'] ?? 'HEAD');
    $since = $history->commit($options['since'] ?? SINCE);
    $committed = (string) file_get_contents($root . '/' . Register::PATH);
    $recorded = stepsRecorded($committed, $history);
    $line = new LineOfMain(history: $history, since: $since, main: $main, recorded: $recorded);
    $steps = isset($options['print']) ? $line->steps() : $line->stepsAskedOf($head);
    if (isset($options['check'])) {
        $unwritten = stepsNobodyCouldRecord($head, $line, $steps, $recorded);
        $steps = array_slice($steps, 0, count($steps) - count($unwritten));
    }
    $register = Register::in(new Repository($root));
    $pulls = pullRequests($options['pulls'] ?? (isset($options['history']) ? '' : $root . '/' . PULL_REQUESTS));
    $table = tableOfSteps($history, $register, $steps, $line, $pulls)
        . tableOfWhatWentInInside($history, $register, $steps, $line, $pulls);

    if (isset($options['print'])) {
        echo $table;

        exit(0);
    }

    $document = withTable($committed, $table);
} catch (RuntimeException $exception) {
    fwrite(STDERR, 'build_review_merge_table: ' . $exception->getMessage() . "\n");

    exit(2);
}

if (isset($options['check'])) {
    if ($committed === $document) {
        echo 'build_review_merge_table: ' . count($steps) . " steps of main, each with its row.\n";
        if ($unwritten !== []) {
            echo count($unwritten) . ' step(s) went in after the last row was written: '
                . implode(', ', array_map(static fn (array $step): string => substr($step['commit'], 0, 8), $unwritten))
                . ". main cannot write them itself; the next branch cut from it does.\n";
        }

        exit(0);
    }

    $missing = array_diff(explode("\n", $table), explode("\n", $committed));
    fwrite(STDOUT, "build_review_merge_table: the merge table of " . Register::PATH . " is not what main's history gives. Rows it does not hold:\n\n"
        . implode("\n", $missing) . "\n\nWrite them with: php docs/gcc/tools/build_review_merge_table.php\n");

    exit(1);
}

file_put_contents($root . '/' . Register::PATH, $document);
printf("wrote the merge table of %s (%d steps)\n", Register::PATH, count($steps));

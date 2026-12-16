<?php

/**
 * Places each owner approval against the work it enables, by reading git history.
 *
 * The rule is axis-m:1385's third criterion: "Each owner approval precedes the work it enables". Half of it is already asserted by
 * `tests/Unit/Ci/TheCharterStillSaysWhatItGrantsAndWhatItKeepsTest` -- each approval still carries its date, still says it is APPROVED and
 * still says what it does not approve. The other half is an ORDER, and that is a statement about commits, not about a document's text.
 *
 * Why a tool and not a unit test, in the criterion's own words: "a CI clone is shallow, so asserting it in a test would either pass
 * vacuously or fail on a legitimate checkout". That is exactly right and it is why this reads the history itself, says out loud which
 * refs it could not find, and exits 0 when it could place nothing. A guard that cannot tell "nothing was wrong" from "nothing was read"
 * is worse than no guard. `tests/Unit/Ci/EachApprovalPrecedesTheWorkItEnablesTest` runs this and asserts that the two are distinguished.
 *
 * HOW THE WORK IS IDENTIFIED, and why this is not circular. "The work an approval enables" is not "the commits after its date" -- that
 * would assume what is being measured. Each of the three narrower approvals names two things in its own text:
 *
 *  - the HEAD it was approved against, as a 40-character commit id ("approved against lavkoo/main@...");
 *  - the BRANCH the work may be done on (`gcc/p0-saudi-baseline-ci`, `gcc/p0-coupon-minimum-boundary`).
 *
 * So the work it enables is, mechanically, the commits reachable from that branch and NOT reachable from the head it cites: everything
 * that branch grew after the state the owner was shown. The assertion is then that every one of those commits is dated at or after the
 * commit that first added the approval to the repository. An approval written after the work it blesses fails here, which is the whole
 * failure this criterion exists to catch.
 *
 * It reproduces, independently, the measurement M2-V1 recorded by hand: report 04 at 2026-11-12 00:12 UTC, the earliest commit that was
 * not on main at 13:19 UTC. That 13:19 commit is `7f5c4906`, and this tool places it 21 minutes after the Saudi-regression approval.
 *
 * A document names a branch for two different reasons, and reading them the same way is how the first version of this tool reported a
 * false failure: the Saudi-regression authorization names `claude/exciting-shannon-4mh2ok` only to say that the audit branch CONTAINS the
 * Discovery reports, and counting that branch as work the approval enabled put 77 finished audit commits before their own approval. A
 * branch is therefore read as work only when its own line asks for a PR, a workstream or a feature branch; a line that says a branch WAS AT
 * a commit or CONTAINS reports is a statement of what already existed. A branch whose line says neither is printed and not counted.
 *
 * WHAT IT DOES NOT CLAIM. `AUTONOMOUS_DEVELOPMENT_CHARTER.md` names no head and no branch of its own: it is a standing delegation over
 * three repositories, not an authorization for one branch. Its work therefore cannot be placed from history, and this says so rather than
 * inventing a branch for it. The charter's date is held by the guard named above; what is not held by anything is which commits it covers.
 *
 * Author dates are used, not commit dates, because a rebase rewrites the second and the first is when the work was done. Both are printed.
 *
 * Read-only: it writes no file and touches no ref.
 *
 * Usage: php docs/gcc/tools/each_approval_precedes_its_work.php [--check|--json]
 *   (no argument)  print the table
 *   --check        print the table and exit 1 if any approval is dated after work it enables
 *   --json         print the measurement as JSON, for the guard to read exactly
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

/** Where the approvals live. Discovered rather than listed, so a fifth one is placed the day it is committed. */
const APPROVALS_GLOB = REPOSITORY_ROOT . '/docs/gcc/*.md';

/** An approval is a document whose NAME says it is one. The three narrower ones and the charter all match. */
const APPROVAL_NAME = '/(AUTHORIZATION|APPROVAL|CHARTER)/';

/** A branch an approval may name as the place the work is done. `*` suffixes (`gcc/p0-saudi-baseline-ci-*`) are patterns, not branches. */
const BRANCH_TOKEN = '/^(?:gcc|claude)\/[a-z0-9][a-z0-9._\/-]*$/';

/**
 * A document names a branch for one of two reasons and the difference decides everything, so each is read off the branch's own line.
 *
 * CONTEXT is tried first: a line that says a branch WAS AT a commit, or CONTAINS reports, is stating what existed when the owner looked,
 * and the work on it was done under whatever authorized it -- not under this approval. Reading those as work this approval enables is what
 * the first version of this tool did, and it reported the Saudi-regression authorization as failing on 77 commits of the Discovery-01
 * audit branch: commits that were finished and pushed before the owner was even asked. The verdict was wrong and the reading was the bug.
 *
 * Every phrase in both lists was taken off a line of one of the four documents; none is a guess about how one might be phrased.
 */
const BRANCH_IS_CONTEXT = '/\b(?:was at|contains|prior handoff|still OPEN|during review)\b/i';

const BRANCH_IS_AUTHORIZED = '/\b(?:first PR|separate PR|feature branch|workstream|create a|proposed name|push(?:es)? to|work on)\b/i';

function git(string ...$arguments): array
{
    $command = 'git -C ' . escapeshellarg(realpath(REPOSITORY_ROOT))
        . ' ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>/dev/null';

    exec($command, $output, $status);

    return ['status' => $status, 'lines' => $output];
}

function gitLine(string ...$arguments): ?string
{
    $result = git(...$arguments);

    return $result['status'] === 0 && $result['lines'] !== [] ? trim($result['lines'][0]) : null;
}

/** The commit that first added this document anywhere in the repository, as [sha, author time, commit time]. */
function firstCommitOf(string $path): ?array
{
    $result = git('log', '--all', '--diff-filter=A', '--reverse', '--format=%H %at %ct', '--', $path);

    if ($result['status'] !== 0 || $result['lines'] === []) {
        return null;
    }

    [$sha, $authored, $committed] = explode(' ', trim($result['lines'][0]));

    return ['sha' => $sha, 'authored' => (int) $authored, 'committed' => (int) $committed];
}

/** Every 40-character commit id the document names, kept only when this clone holds the commit. */
function citedHeads(string $text): array
{
    preg_match_all('/\b[0-9a-f]{40}\b/', $text, $matches);

    $resolved = [];
    $absent = [];

    foreach (array_unique($matches[0]) as $sha) {
        if (gitLine('cat-file', '-t', $sha) === 'commit') {
            $resolved[] = $sha;
        } else {
            $absent[] = $sha;
        }
    }

    return ['resolved' => $resolved, 'absent' => $absent];
}

/**
 * Every branch the document names in backticks, each classified by its own line and resolved to a ref this clone holds.
 *
 * Returns the authorized branches that are here, the authorized ones that are not, the ones named only as context, and the ones whose
 * line says neither -- the last so that a branch this reading cannot place is PRINTED rather than quietly dropped.
 */
function namedBranches(string $text): array
{
    $resolved = [];
    $absent = [];
    $context = [];
    $unclassified = [];

    foreach (explode("\n", $text) as $line) {
        preg_match_all('/`([^`\n]+)`/', $line, $matches);

        foreach ($matches[1] as $token) {
            if (preg_match(BRANCH_TOKEN, $token) !== 1) {
                continue;
            }

            if (preg_match(BRANCH_IS_CONTEXT, $line) === 1) {
                $context[$token] = trim($line);

                continue;
            }

            if (preg_match(BRANCH_IS_AUTHORIZED, $line) !== 1) {
                $unclassified[$token] = trim($line);

                continue;
            }

            $ref = gitLine('rev-parse', '--verify', '--quiet', 'refs/remotes/origin/' . $token)
                ?? gitLine('rev-parse', '--verify', '--quiet', 'refs/heads/' . $token);

            if ($ref === null) {
                $absent[] = $token;

                continue;
            }

            $resolved[$token] = $ref;
        }
    }

    foreach (array_keys($context) as $token) {
        unset($resolved[$token], $unclassified[$token]);
    }

    ksort($resolved);
    ksort($context);
    ksort($unclassified);
    sort($absent);

    return [
        'resolved' => $resolved,
        'absent' => array_values(array_unique($absent)),
        'context' => $context,
        'unclassified' => $unclassified,
    ];
}

/** The commits a branch grew after the state an approval cites, oldest first. */
function workAfter(string $branchRef, array $citedHeads): array
{
    $arguments = array_merge(['log', '--format=%H %at %ct %s', $branchRef, '--not'], $citedHeads);

    $result = git(...$arguments);

    if ($result['status'] !== 0) {
        return [];
    }

    $commits = [];

    foreach ($result['lines'] as $line) {
        [$sha, $authored, $committed, $subject] = explode(' ', trim($line), 4);
        $commits[] = ['sha' => $sha, 'authored' => (int) $authored, 'committed' => (int) $committed, 'subject' => $subject];
    }

    return array_reverse($commits);
}

function measure(): array
{
    $shallow = gitLine('rev-parse', '--is-shallow-repository') === 'true';
    $haveGit = gitLine('rev-parse', '--git-dir') !== null;

    $approvals = [];

    foreach (glob(APPROVALS_GLOB) as $absolutePath) {
        $name = basename($absolutePath);

        if (preg_match(APPROVAL_NAME, $name) !== 1) {
            continue;
        }

        $relativePath = 'docs/gcc/' . $name;
        $text = file_get_contents($absolutePath);

        $record = [
            'document' => $relativePath,
            'approved_at' => $haveGit && ! $shallow ? firstCommitOf($relativePath) : null,
            'cited_heads' => citedHeads($text),
            'branches' => namedBranches($text),
            'names_approvals' => [],
            'work' => [],
            'violations' => [],
            'verdict' => null,
        ];

        $approvals[$relativePath] = $record;
    }

    foreach ($approvals as $path => $record) {
        $text = file_get_contents(REPOSITORY_ROOT . '/' . $path);

        foreach (array_keys($approvals) as $other) {
            if ($other !== $path && str_contains($text, basename($other))) {
                $approvals[$path]['names_approvals'][] = $other;
            }
        }
    }

    foreach ($approvals as $path => $record) {
        if (! $haveGit) {
            $approvals[$path]['verdict'] = 'not read: this is not a git checkout';

            continue;
        }

        if ($shallow) {
            $approvals[$path]['verdict'] = 'not read: the clone is shallow, so no commit can be placed';

            continue;
        }

        if ($record['approved_at'] === null) {
            $approvals[$path]['verdict'] = 'not read: no commit in this clone adds the document';

            continue;
        }

        if ($record['branches']['resolved'] === [] || $record['cited_heads']['resolved'] === []) {
            $approvals[$path]['verdict'] = 'not placeable: the document names '
                . ($record['branches']['resolved'] === [] ? 'no branch' : 'no head')
                . ' this clone holds, so the work it enables cannot be identified from history';

            continue;
        }

        $placed = 0;

        foreach ($record['branches']['resolved'] as $branch => $ref) {
            $commits = workAfter($ref, $record['cited_heads']['resolved']);

            if ($commits === []) {
                $approvals[$path]['work'][$branch] = ['count' => 0, 'earliest' => null];

                continue;
            }

            $earliest = $commits[0];
            $placed += count($commits);

            $approvals[$path]['work'][$branch] = ['count' => count($commits), 'earliest' => $earliest];

            foreach ($commits as $commit) {
                if ($commit['authored'] < $record['approved_at']['authored']) {
                    $approvals[$path]['violations'][] = ['branch' => $branch] + $commit;
                }
            }
        }

        if ($approvals[$path]['violations'] !== []) {
            $approvals[$path]['verdict'] = sprintf(
                'FAILS: %d commit(s) of the work it enables are dated before the approval itself',
                count($approvals[$path]['violations']),
            );

            continue;
        }

        $approvals[$path]['verdict'] = $placed === 0
            ? 'not placeable: the branches it names grew nothing after the head it cites'
            : sprintf('precedes the work: %d commit(s) placed, none before the approval', $placed);
    }

    foreach ($approvals as $path => $record) {
        foreach ($record['names_approvals'] as $other) {
            $mine = $record['approved_at']['authored'] ?? null;
            $theirs = $approvals[$other]['approved_at']['authored'] ?? null;

            if ($mine !== null && $theirs !== null && $mine < $theirs) {
                $approvals[$path]['violations'][] = [
                    'branch' => '(names ' . basename($other) . ')',
                    'sha' => $approvals[$other]['approved_at']['sha'],
                    'authored' => $theirs,
                    'committed' => $approvals[$other]['approved_at']['committed'],
                    'subject' => 'the approval it cites is dated after it',
                ];
                $approvals[$path]['verdict'] = 'FAILS: it cites an approval that is dated after it';
            }
        }
    }

    return ['shallow' => $shallow, 'is_git' => $haveGit, 'approvals' => $approvals];
}

function when(?int $timestamp): string
{
    return $timestamp === null ? '(unknown)' : gmdate('Y-m-d H:i:s', $timestamp) . ' UTC';
}

function render(array $measurement): string
{
    $out = "Each owner approval against the work it enables\n";
    $out .= str_repeat('=', 46) . "\n\n";

    if (! $measurement['is_git']) {
        return $out . "This is not a git checkout, so nothing was read.\n";
    }

    if ($measurement['shallow']) {
        return $out . "The clone is SHALLOW. No commit can be placed in a shallow clone, so nothing was read and nothing is claimed.\n"
            . "Run this on a full clone: git fetch --unshallow\n";
    }

    foreach ($measurement['approvals'] as $path => $record) {
        $out .= $path . "\n";
        $out .= sprintf(
            "  approved at   %s  %s (authored)\n",
            substr($record['approved_at']['sha'] ?? '', 0, 8) ?: '(none)',
            when($record['approved_at']['authored'] ?? null),
        );

        $heads = $record['cited_heads'];
        $out .= sprintf(
            "  cites heads   %s%s\n",
            $heads['resolved'] === [] ? 'none in this clone' : implode(' ', array_map(static fn (string $s): string => substr($s, 0, 8), $heads['resolved'])),
            $heads['absent'] === [] ? '' : '   (not here: ' . implode(' ', array_map(static fn (string $s): string => substr($s, 0, 8), $heads['absent'])) . ')',
        );

        $branches = $record['branches'];
        $out .= sprintf(
            "  names branch  %s%s\n",
            $branches['resolved'] === [] ? 'none' : implode(' ', array_keys($branches['resolved'])),
            $branches['absent'] === [] ? '' : '   (not here: ' . implode(' ', $branches['absent']) . ')',
        );

        foreach ($branches['context'] as $branch => $line) {
            $out .= sprintf("    %-34s named as context, not as work: %s\n", $branch, mb_strimwidth($line, 0, 96, '...'));
        }

        foreach ($branches['unclassified'] as $branch => $line) {
            $out .= sprintf("    %-34s NAMED, NOT PLACED by this reading: %s\n", $branch, mb_strimwidth($line, 0, 88, '...'));
        }

        foreach ($record['work'] as $branch => $work) {
            $out .= sprintf(
                "    %-34s %d commit(s) after the cited head%s\n",
                $branch,
                $work['count'],
                $work['earliest'] === null
                    ? ''
                    : sprintf(', earliest %s %s', substr($work['earliest']['sha'], 0, 8), when($work['earliest']['authored'])),
            );
        }

        foreach ($record['violations'] as $violation) {
            $out .= sprintf(
                "    BEFORE THE APPROVAL  %s  %s  %s  %s\n",
                substr($violation['sha'], 0, 8),
                when($violation['authored']),
                $violation['branch'],
                $violation['subject'],
            );
        }

        $out .= '  verdict       ' . $record['verdict'] . "\n\n";
    }

    $failing = array_filter($measurement['approvals'], static fn (array $r): bool => $r['violations'] !== []);
    $placed = array_filter($measurement['approvals'], static fn (array $r): bool => str_starts_with((string) $r['verdict'], 'precedes'));

    $out .= sprintf(
        "%d of %d approvals are placed against the work they enable; %d fail; %d could not be placed from history.\n",
        count($placed),
        count($measurement['approvals']),
        count($failing),
        count($measurement['approvals']) - count($placed) - count($failing),
    );

    return $out;
}

$measurement = measure();

if (in_array('--json', $argv, true)) {
    echo json_encode($measurement, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";

    exit(0);
}

echo render($measurement);

if (in_array('--check', $argv, true)) {
    foreach ($measurement['approvals'] as $record) {
        if ($record['violations'] !== []) {
            exit(1);
        }
    }
}

exit(0);

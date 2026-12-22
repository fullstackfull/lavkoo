<?php

/**
 * Places each owner approval against the work it enables, by reading git history, and lists what every merge into `main` rests on.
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
 * would assume what is being measured. An approval is placed by what its own text names, and there are three ways a text names work:
 *
 *  - the HEAD it was approved against, as a 40-character commit id ("approved against lavkoo/main@..."), together with the BRANCH the work
 *    may be done on (`gcc/p0-saudi-baseline-ci`, `gcc/p0-coupon-minimum-boundary`). The work is, mechanically, the commits reachable from
 *    that branch and NOT reachable from that head: everything the branch grew after the state the owner was shown;
 *  - the OUTPUT DIRECTORY its reports go to, with the day and the hour left open. `PHASE0-D01B-LIMITED-AUTHORIZATION.md` names no branch and
 *    does name `docs/gcc/audits/YYYY-MM-DD-HHMM-phase0-d01b-limited/`. The work is every commit that directory received;
 *  - a KIND OF WORK. The charter names no head, no branch and no directory: it is a standing delegation to write runtime code. The work is
 *    every commit that touches runtime code and that no narrower approval covers.
 *
 * The assertion is then that every one of those commits is dated at or after the commit that first added the approval to the repository. An
 * approval written after the work it blesses fails here, which is the whole failure this criterion exists to catch.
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
 * THE APPROVALS THAT ARE NOT DOCUMENTS OF THEIR OWN. Most of what the owner approved stands under a dated heading of `DECISIONS.md`,
 * `OWNER_DECISION_REGISTER.md` or `STATUS.md`, and until 2026-12-22 this read four files by their names and said "4 approvals". Every dated
 * heading of those three is now either PLACED (`work`) or LISTED WITH THE REASON it cannot be, in `data/approvals-and-merges.json`: it
 * allowed something the history does not show (`not_placed`), or it allowed nothing (`approves_nothing`: a report, an open question). The
 * commits an approval allowed are chosen there by a reader; the order is not taken from there. It is measured, between the commit that
 * first wrote the approval's words and the commits it is said to have allowed, and there are three answers: before, in the same commit,
 * after. The last is a COUNTER-EXAMPLE and is printed as one. A date inside the text proves nothing: a line can carry any date.
 *
 * A SENTENCE that dates an answer of the owner is asked for less: that an approval of its day is listed. An entry that approves nothing does
 * not count. Two approvals of one day are not told apart by this, so what gives a new approval its place is a heading of its own.
 *
 * WHAT EACH MERGE INTO `main` RESTS ON. The same file says it for every merge of the programme, of all three repositories, in one of three
 * ways, and each is checked: an approval written down before it (the order is measured); WORDS ONLY, when what allows it is quoted in a
 * commit message (the quotation is looked up) or does not say whether it means this merge; or nothing, a COUNTER-EXAMPLE. An approval that
 * names the one branch it is for (`only_for_branch`) allows no merge of another branch, neither as an approval nor as words. A later
 * confirmation is never counted as proof of an order. The page `docs/gcc/WHAT-EACH-MERGE-RESTS-ON.md` is written from it. A merge later
 * than the list is counted and reported, and fails nothing: it cannot be in the file that it brings to `main`.
 *
 * Author dates are used, not commit dates, because a rebase rewrites the second and the first is when the work was done. Both are printed.
 *
 * It writes no file unless it is asked to with --write, and touches no ref.
 *
 * Usage: php docs/gcc/tools/each_approval_precedes_its_work.php [--check|--json|--write] [--apps=<directory>]
 *   (no argument)  print what was measured
 *   --check        print it, and exit 1 if an approval is dated after work it enables, if a dated heading is neither placed nor listed, if a
 *                  claim of the data file does not hold, or if the page is not what this writes
 *   --json         print the measurement as JSON, for the guard to read exactly
 *   --write        write the page. It needs the whole history and both app repositories
 *   --apps         the directory that holds the clones of the two apps; the one that holds this repository when it is left out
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

/** The folder an approval names for its reports. What is captured is the part of the name that does not change with the day. */
const OUTPUT_DIRECTORY = '#`docs/gcc/audits/YYYY-MM-DD-HHMM-([a-z0-9-]+)/`#';

/** The words by which the charter allows a kind of work, and the paths that work is in. */
const ALLOWS_RUNTIME_CODE = '/\bwrite runtime code\b/i';

const RUNTIME_PATHS = ['app', 'bootstrap', 'config', 'database', 'Modules', 'public', 'resources', 'routes'];

/** The documents that hold approvals inside them, each under a heading that carries its date. */
const RECORDS_OF_APPROVALS = ['docs/gcc/DECISIONS.md', 'docs/gcc/OWNER_DECISION_REGISTER.md', 'docs/gcc/STATUS.md'];

const DATED_HEADING = '/^#{2,4} (?<heading>.*\b20\d\d-\d\d-\d\d\b.*)$/';

/** `STATUS.md` also dates its reports of a day's work. Those approve nothing by what they are, so they are not asked for. */
const REPORT_OF_A_DAY = '/^(?:What happened on|What was true|History)\b/';

/** A sentence outside a heading that ties a date to the owner's answer. On that DATE an approval has to be listed, and not only a report. */
const DATED_ANSWER = '/\bANSWERED\b(?:\*\*)?(?: on)? (20\d\d-\d\d-\d\d)'
    . '|\bowner(?:\'s)?\b[^.|]{0,80}?\b(?:answer|approv|authori[sz]|decided|decision|instruction|word|delegation)[^.|]{0,60}?(20\d\d-\d\d-\d\d)'
    . '|(20\d\d-\d\d-\d\d)[^.|]{0,40}?\bthe owner\b[^.|]{0,40}?\b(?:answered|approved|authori[sz]ed|decided)\b/i';

const LEDGER = 'docs/gcc/tools/data/approvals-and-merges.json';

const PAGE = 'docs/gcc/WHAT-EACH-MERGE-RESTS-ON.md';

const APPS = ['lavkooapp', 'lavkooappseller'];

/** What an entry of the data file says of itself. It says exactly one of them. */
const WHAT_AN_ENTRY_SAYS = ['work', 'not_placed', 'approves_nothing'];

/** What a merge can rest on, in the order the page's columns have. */
const KINDS = ['approval' => 'an approval written before it', 'words' => 'words only', 'counter-example' => '**COUNTER-EXAMPLE**'];

function gitIn(string $repository, string ...$arguments): array
{
    $command = 'git -C ' . escapeshellarg($repository) . ' ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>/dev/null';

    exec($command, $output, $status);

    return ['status' => $status, 'lines' => $output];
}

function git(string ...$arguments): array
{
    return gitIn((string) realpath(REPOSITORY_ROOT), ...$arguments);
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

/** The commits a `git log` of these arguments gives, oldest first. */
function commitsOf(string ...$arguments): array
{
    $commits = [];

    foreach (git('log', '--format=%H %at %ct %s', ...$arguments)['lines'] as $line) {
        [$sha, $authored, $committed, $subject] = explode(' ', trim($line), 4) + [3 => ''];
        $commits[] = ['sha' => $sha, 'authored' => (int) $authored, 'committed' => (int) $committed, 'subject' => $subject];
    }

    usort($commits, static fn (array $one, array $other): int => $one['authored'] <=> $other['authored']);

    return $commits;
}

const BY_BRANCH = 'the head it cites and the branch it names';

const BY_DIRECTORY = 'the output directory it names';

const BY_KIND = 'the kind of work it names';

/** What an approval document names that its work can be found by. It is read from the text alone, so a shallow clone answers it too. */
function whatItNames(string $text, array $heads, array $branches): ?string
{
    return match (true) {
        [...$heads['resolved'], ...$heads['absent']] !== [] && [...$branches['resolved'], ...$branches['absent']] !== [] => BY_BRANCH,
        preg_match(OUTPUT_DIRECTORY, $text) === 1 => BY_DIRECTORY,
        preg_match(ALLOWS_RUNTIME_CODE, $text) === 1 => BY_KIND,
        default => null,
    };
}

/**
 * The commits an approval document enables, under a label for each thing they were found by.
 *
 * A directory and a kind of work are looked for in the history of THIS tree and not on every branch, so that nobody's new branch can change
 * the answer.
 *
 * @param list<string> $branchesOfTheOthers the branches the narrower approvals name, whose work is not a wider one's
 * @return array<string, list<array{sha: string, authored: int, committed: int, subject: string}>>
 */
function workOf(array $record, string $text, array $branchesOfTheOthers): array
{
    $work = [];

    if ($record['placed_by'] === BY_BRANCH && $record['cited_heads']['resolved'] !== []) {
        foreach ($record['branches']['resolved'] as $branch => $ref) {
            $work[$branch] = commitsOf($ref, '--not', ...$record['cited_heads']['resolved']);
        }
    }

    if ($record['placed_by'] === BY_DIRECTORY) {
        preg_match_all(OUTPUT_DIRECTORY, $text, $directories);

        foreach (array_unique($directories[1]) as $name) {
            $work['docs/gcc/audits/*-' . $name . '/'] = commitsOf('HEAD', '--', ':(glob)docs/gcc/audits/*-' . $name . '/**');
        }
    }

    if ($record['placed_by'] === BY_KIND) {
        $covered = [$record['approved_at']['sha'], ...$branchesOfTheOthers];
        $work['runtime code no narrower approval covers'] = commitsOf('HEAD', '--not', ...$covered, ...['--', ...RUNTIME_PATHS]);
    }

    return $work;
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
        $heads = citedHeads($text);
        $branches = namedBranches($text);

        $record = [
            'document' => $relativePath,
            'approved_at' => $haveGit && ! $shallow ? firstCommitOf($relativePath) : null,
            'cited_heads' => $heads,
            'branches' => $branches,
            'names_approvals' => [],
            'placed_by' => whatItNames($text, $heads, $branches),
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

        if ($record['placed_by'] === null) {
            $approvals[$path]['verdict'] = 'not placeable: the document names no head with a branch, no output directory and no kind of work, '
                . 'so the work it enables cannot be identified from history';

            continue;
        }

        $others = array_merge(...array_map(
            static fn (array $other): array => array_values($other['branches']['resolved']),
            array_values(array_diff_key($approvals, [$path => true])),
        ));
        $placed = 0;

        foreach (workOf($record, (string) file_get_contents(REPOSITORY_ROOT . '/' . $path), $others) as $label => $commits) {
            $placed += count($commits);
            $approvals[$path]['work'][$label] = ['count' => count($commits), 'earliest' => $commits[0] ?? null];

            foreach ($commits as $commit) {
                if ($commit['authored'] < $record['approved_at']['authored']) {
                    $approvals[$path]['violations'][] = ['branch' => $label] + $commit;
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
            ? 'not placeable: what it names is not in this clone, or has received no commit'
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

    $ledger = ledger();
    $readable = $haveGit && ! $shallow;

    return [
        'shallow' => $shallow,
        'is_git' => $haveGit,
        'approvals' => $approvals,
        ...datedApprovals($ledger['approvals'], $readable),
        ...mergesIntoMain($ledger, $readable),
    ];
}

/** @return array{approvals: list<array<string, mixed>>, merges: array<string, array<string, mixed>>} */
function ledger(): array
{
    return json_decode((string) file_get_contents(REPOSITORY_ROOT . '/' . LEDGER), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The dated approvals of the data file, held against the documents they are in and against the history.
 *
 * @param list<array<string, mixed>> $entries
 * @return array{dated_approvals: array<string, array<string, mixed>>, not_listed: list<string>, not_in_the_document: list<string>,
 *     neither_placed_nor_explained: list<string>, misquoted: list<string>}
 */
function datedApprovals(array $entries, bool $readable): array
{
    $approvals = [];
    $gone = [];
    $silent = [];
    $misquoted = [];

    foreach ($entries as $entry) {
        $line = lineOf($entry);

        if ($line === null) {
            $gone[] = $entry['in'] . ': "' . ($entry['heading'] ?? $entry['sentence']) . '"';
        }

        if (count(array_intersect(WHAT_AN_ENTRY_SAYS, array_keys($entry))) !== 1) {
            $silent[] = $entry['key'];
        }

        if ($readable && isset($entry['quoted_in']) && ! says((string) realpath(REPOSITORY_ROOT), $entry['quoted_in'], $entry['quote'])) {
            $misquoted[] = $entry['quoted_in'] . ' does not say "' . $entry['quote'] . '"';
        }

        $order = $readable ? orderOf($entry) : ['first_written' => null, 'orders' => [], 'standing' => 'not read'];
        $approvals[$entry['key']] = [...$entry, 'line' => $line, ...$order];
    }

    return [
        'dated_approvals' => $approvals,
        'not_listed' => notListed($entries),
        'not_in_the_document' => $gone,
        'neither_placed_nor_explained' => $silent,
        'misquoted' => $misquoted,
    ];
}

/** The line an entry stands on: the one dated heading that begins with its words, or the one line that holds its sentence. */
function lineOf(array $entry): ?int
{
    $lines = [];

    foreach (linesOf($entry['in']) as $index => $line) {
        $stands = isset($entry['heading'])
            ? preg_match(DATED_HEADING, $line, $found) === 1 && str_starts_with($found['heading'], $entry['heading'])
            : str_contains($line, $entry['sentence']);

        if ($stands) {
            $lines[] = $index + 1;
        }
    }

    return count($lines) === 1 ? $lines[0] : null;
}

/** @return list<string> */
function linesOf(string $document): array
{
    return explode("\n", (string) file_get_contents(REPOSITORY_ROOT . '/' . $document));
}

/**
 * What the three records date and the data file does not know: a heading with no entry, or a day on which the owner is said to have answered.
 *
 * @param list<array<string, mixed>> $entries
 * @return list<string>
 */
function notListed(array $entries): array
{
    $missing = [];
    $daysOfAnApproval = array_column(array_filter($entries, static fn (array $entry): bool => ! isset($entry['approves_nothing'])), 'date');

    foreach (RECORDS_OF_APPROVALS as $document) {
        $known = array_column(array_filter($entries, static fn (array $entry): bool => $entry['in'] === $document), 'heading');

        foreach (linesOf($document) as $index => $line) {
            $where = $document . ':' . ($index + 1) . ' ';

            if (preg_match(DATED_HEADING, $line, $found) === 1) {
                $isKnown = array_filter($known, static fn (string $heading): bool => str_starts_with($found['heading'], $heading)) !== [];
                $missing = [...$missing, ...$isKnown || preg_match(REPORT_OF_A_DAY, $found['heading']) === 1 ? [] : [$where . $found['heading']]];

                continue;
            }

            preg_match_all(DATED_ANSWER, $line, $answers);
            $days = array_filter(array_merge($answers[1], $answers[2], $answers[3]));

            foreach (array_diff($days, $daysOfAnApproval) as $day) {
                $missing[] = $where . 'an answer of the owner dated ' . $day . ', a day on which no approval is listed';
            }
        }
    }

    return $missing;
}

/**
 * Where an entry stands to the work it names: `before` it, in the `same commit`, `after` it, or `not placed` when it names none.
 *
 * @return array{first_written: ?array<string, mixed>, orders: array<string, array<string, mixed>>, standing: string}
 */
function orderOf(array $entry): array
{
    $written = firstWritingOf($entry);
    $orders = [];

    foreach ($entry['work'] ?? [] as $commit => $what) {
        [$sha, $authored] = explode(' ', gitLine('log', '-1', '--format=%H %at', (string) $commit) ?? ' 0');
        $orders[$commit] = [
            'what' => $what,
            'order' => match (true) {
                $written === null || $sha === '' => 'not read',
                $sha === $written['sha'] => 'same commit',
                $written['authored'] <= (int) $authored => 'before',
                default => 'after',
            },
            'seconds' => abs((int) $authored - ($written['authored'] ?? 0)),
        ];
    }

    $found = array_column($orders, 'order');
    $standing = array_values(array_intersect(['not read', 'after', 'before', 'same commit'], $found))[0] ?? 'not placed';

    return ['first_written' => $written, 'orders' => $orders, 'standing' => $written === null ? 'not read' : $standing];
}

/**
 * The commit that first wrote an approval down: in the document, or in its own message when it quotes the owner there and is the older of
 * the two. `in_the_document` is the first alone, because that is the one a reader of the document needs.
 *
 * @return ?array{sha: string, authored: int, in_the_document: array{sha: string, authored: int}}
 */
function firstWritingOf(array $entry): ?array
{
    $words = $entry['first_words'] ?? $entry['heading'] ?? $entry['sentence'];
    $ref = isset($entry['history']) ? 'refs/remotes/origin/' . $entry['history'] : 'HEAD';
    $written = null;

    foreach (writingsOf(document: $entry['in'], ref: $ref) as $writing) {
        if (str_contains($writing['added'], $words)) {
            $written = ['sha' => $writing['sha'], 'authored' => $writing['authored']];

            break;
        }
    }

    if ($written === null || ! isset($entry['quoted_in'])) {
        return $written === null ? null : [...$written, 'in_the_document' => $written];
    }

    [$sha, $authored] = explode(' ', gitLine('log', '-1', '--format=%H %at', $entry['quoted_in']) ?? ' 0');
    $isQuotedFirst = $sha !== '' && (int) $authored < $written['authored'];

    return [...$isQuotedFirst ? ['sha' => $sha, 'authored' => (int) $authored] : $written, 'in_the_document' => $written];
}

/**
 * Every commit of a document's history with the lines it added, oldest first. Read once per document, because thirty entries ask.
 *
 * @return list<array{sha: string, authored: int, added: string}>
 */
function writingsOf(string $document, string $ref): array
{
    static $read = [];

    if (! isset($read[$ref . $document])) {
        $writings = [];

        foreach (git('log', $ref, '--reverse', '--format=%x00%H %at', '-p', '-U0', '--', $document)['lines'] as $line) {
            if (str_starts_with($line, "\0")) {
                [$sha, $authored] = explode(' ', substr($line, 1));
                $writings[] = ['sha' => $sha, 'authored' => (int) $authored, 'added' => ''];
            } elseif (str_starts_with($line, '+')) {
                $writings[array_key_last($writings)]['added'] .= substr($line, 1) . "\n";
            }
        }

        $read[$ref . $document] = $writings;
    }

    return $read[$ref . $document];
}

/**
 * What every merge into `main` rests on, repository by repository, and every claim of the data file that the history does not bear out.
 *
 * @return array{merges: array<string, ?array<string, mixed>>, problems: list<string>}
 */
function mergesIntoMain(array $ledger, bool $readable): array
{
    $merges = [];
    $problems = [];
    $approvals = array_column($ledger['approvals'], null, 'key');

    foreach ($ledger['merges'] as $name => $stretch) {
        $repository = $readable ? checkoutOf($name) : null;
        $merges[$name] = $repository === null ? null : mergesOf($repository, $stretch, $approvals);

        foreach ($merges[$name]['problems'] ?? [] as $problem) {
            $problems[] = $name . ': ' . $problem;
        }
    }

    return ['merges' => $merges, 'problems' => $problems];
}

/** Where a repository's whole history can be read, or null when it is not here. */
function checkoutOf(string $name): ?string
{
    if (! in_array($name, APPS, true)) {
        return (string) realpath(REPOSITORY_ROOT);
    }

    $beside = getopt('', ['apps:'])['apps'] ?? dirname((string) realpath(REPOSITORY_ROOT));
    $shallow = gitIn($beside . '/' . $name, 'rev-parse', '--is-shallow-repository');

    return $shallow['status'] === 0 && $shallow['lines'] === ['false'] ? $beside . '/' . $name : null;
}

/**
 * The merges of one stretch of `main`, in the groups the data file gives. The groups follow each other and leave no merge out.
 *
 * A merge LATER than the stretch is counted and is no problem: it cannot be in the file that it brings to `main`.
 *
 * @return array{before: string, groups: list<array<string, mixed>>, straight: int, later: int, problems: list<string>}
 */
function mergesOf(string $repository, array $stretch, array $approvals): array
{
    $line = lineOfMain($repository, $stretch['from'] . '^', [...$stretch['through'] ?? [], $stretch['to']]);
    $places = array_flip(array_column($line['merges'], 'sha'));
    $groups = [];
    $problems = [];
    $next = 0;

    foreach ($stretch['groups'] as $group) {
        $first = $places[$group['from']] ?? null;
        $last = $places[$group['to']] ?? null;

        if ($first !== $next || $last === null || $last < $first) {
            $problems[] = $group['from'] . ' to ' . $group['to'] . ' does not follow the group before it on `main`';

            continue;
        }

        $next = $last + 1;
        $group['merges'] = array_slice($line['merges'], $first, $next - $first);
        $approval = $approvals[$group['approval'] ?? ''] ?? null;
        $group['first_written'] = $approval === null ? null : firstWritingOf($approval);
        $groups[] = $group;
        $problems = [...$problems, ...whatDoesNotHold($repository, $group, $approval)];
    }

    if ($next !== count($line['merges'])) {
        $problems[] = count($line['merges']) - $next . ' merge(s) after ' . ($line['merges'][$next - 1]['sha'] ?? 'the start') . ' are in no group';
    }

    return [
        'before' => $stretch['before'],
        'groups' => $groups,
        'straight' => $line['straight'],
        'later' => count(lineOfMain($repository, $stretch['to'], ['refs/remotes/origin/main'])['merges']),
        'problems' => $problems,
    ];
}

/**
 * The merges on `main`'s own line, oldest first, and how many commits were made straight on it between them.
 *
 * A pull request that was squashed is a merge with one parent, and its subject ends in the pull request's number.
 *
 * A merge can also take `main` as its SECOND parent, when somebody merged `main` into a line of their own and pushed the result to `main`.
 * From there the first parents lead along the other line, so the heads `main` stood at before such merges are named in the data file
 * (`through`), and the line is read from one head to the next.
 *
 * @param list<string> $heads the heads `main` stood at after `$after`, oldest first
 * @return array{merges: list<array{sha: string, landed: int, subject: string}>, straight: int}
 */
function lineOfMain(string $repository, string $after, array $heads): array
{
    $merges = [];
    $straight = 0;

    foreach ($heads as $head) {
        foreach (commitsThatStandOn($repository, $after, $head) as $commit) {
            [$sha, $landed, $parents, $subject] = explode("\t", $commit, 4);

            if (str_contains($parents, ' ') || preg_match('/\(#\d+\)$/', $subject) === 1) {
                $merges[] = ['sha' => substr($sha, 0, 8), 'landed' => (int) $landed, 'subject' => $subject];
            } else {
                $straight++;
            }
        }

        $after = $head;
    }

    return ['merges' => $merges, 'straight' => $straight];
}

/**
 * The first parents of `$head`, oldest first, from the commit that stands on `$after`. The history lists older ones before it when that
 * commit is a merge into another line: they are that line's, and came with the merge.
 *
 * @return list<string> one commit each: its id, when it landed, its parents and its subject, separated by tabs
 */
function commitsThatStandOn(string $repository, string $after, string $head): array
{
    $commits = gitIn($repository, 'log', '--first-parent', '--reverse', '--format=%H%x09%ct%x09%P%x09%s', $after . '..' . $head)['lines'];
    $standing = gitIn($repository, 'rev-parse', $after)['lines'][0] ?? '';

    foreach ($commits as $place => $commit) {
        if (in_array($standing, explode(' ', explode("\t", $commit, 4)[2]), true)) {
            return array_slice($commits, $place);
        }
    }

    return $commits;
}

/**
 * The merges an approval for one branch says nothing about. The subject is what tells the branch, because the branch itself may be gone.
 *
 * @param  list<array{sha: string, subject: string}>  $merges
 * @return list<string>
 */
function mergesOfAnotherBranch(array $merges, ?string $onlyFor): array
{
    if ($onlyFor === null) {
        return [];
    }

    return array_column(array_filter($merges, static fn (array $merge): bool => ! str_contains($merge['subject'], $onlyFor)), 'sha');
}

/** @return list<string> what a group says it rests on and the history does not bear out */
function whatDoesNotHold(string $repository, array $group, ?array $approval): array
{
    $first = $group['merges'][0];

    if ($group['rests_on'] === 'approval' && isset($group['quoted_in'])) {
        return [$first['sha'] . ' is said to rest on an approval written before it, and names a message that quotes one: those are words only'];
    }

    if ($group['rests_on'] !== 'counter-example' && ! isset($group['approval']) && ! isset($group['quoted_in'])) {
        return [$first['sha'] . ' names neither an approval nor the message that quotes one'];
    }

    if (isset($group['approval']) && $group['first_written'] === null) {
        return [$first['sha'] . ' leans on `' . $group['approval'] . '`, which is not listed, or not in this clone'];
    }

    if (isset($approval['approves_nothing'])) {
        return [$first['sha'] . ' leans on `' . $group['approval'] . '`, which approves nothing'];
    }

    $ofAnotherBranch = mergesOfAnotherBranch($group['merges'], $approval['only_for_branch'] ?? null);

    if ($ofAnotherBranch !== []) {
        return array_map(
            static fn (string $sha): string => sprintf('%s leans on `%s`, which is for the branch `%s` alone, and its subject names another',
                $sha, $group['approval'], $approval['only_for_branch']),
            $ofAnotherBranch,
        );
    }

    if (isset($group['quoted_in'])) {
        $isItself = $group['quoted_in'] === 'itself';
        $silent = array_filter(
            $isItself ? array_column($group['merges'], 'sha') : [$group['quoted_in']],
            static fn (string $commit): bool => ! says($repository, $commit, $group['quote']),
        );
        $isOlder = $isItself || gitIn($repository, 'merge-base', '--is-ancestor', $group['quoted_in'], $first['sha'])['status'] === 0;

        return [
            ...array_map(static fn (string $commit): string => $commit . ' does not say "' . $group['quote'] . '"', array_values($silent)),
            ...$isOlder ? [] : ['the words of ' . $group['quoted_in'] . ' are not on `main` before ' . $first['sha']],
        ];
    }

    return match ($group['rests_on']) {
        'approval' => $group['first_written']['authored'] < $first['landed']
            ? []
            : [$first['sha'] . ' is said to rest on an approval written before it, and `' . $group['approval'] . '` was not'],
        'words' => ($group['short_of'] ?? '') !== '' ? [] : [$first['sha'] . ' does not say why `' . $group['approval'] . '` proves no order'],
        'counter-example' => ($group['why'] ?? '') !== '' ? [] : [$first['sha'] . ' is a counter-example and does not say why'],
    };
}

/** Whether a commit's message holds a quotation, wherever the message was wrapped. */
function says(string $repository, string $commit, string $quote): bool
{
    $message = implode("\n", gitIn($repository, 'log', '-1', '--format=%B', $commit)['lines']);

    return str_contains((string) preg_replace('/\s+/', ' ', $message), $quote);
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

    $short = static fn (array $commits): array => array_map(static fn (string $commit): string => substr($commit, 0, 8), $commits);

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
            $heads['resolved'] === [] ? 'none in this clone' : implode(' ', $short($heads['resolved'])),
            $heads['absent'] === [] ? '' : '   (not here: ' . implode(' ', $short($heads['absent'])) . ')',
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
                "    %-34s %d commit(s)%s\n",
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

        $out .= '  placed by     ' . ($record['placed_by'] ?? 'nothing it names') . "\n";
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

    $standings = array_count_values(array_column($measurement['dated_approvals'], 'standing'));
    $out .= sprintf(
        "%d dated approvals: %d written before their work, %d in one commit with it, %d AFTER it, %d listed with the reason they have no place.\n",
        count($measurement['dated_approvals']),
        $standings['before'] ?? 0,
        $standings['same commit'] ?? 0,
        $standings['after'] ?? 0,
        $standings['not placed'] ?? 0,
    );

    foreach ($measurement['merges'] as $name => $merges) {
        $out .= $merges === null
            ? $name . ": not read, because its whole history is not here.\n"
            : sprintf(
                "%s: merges written before %d, words only %d, counter-examples %d. Later than the list, and judged by nothing yet: %d.\n",
                $name,
                ...[...array_values(countsOf($merges)), $merges['later']],
            );
    }

    return $out;
}

/** What is wrong, in the words of whoever has to put it right. Nothing here is a counter-example: those are known, and named on the page. */
function whatIsWrong(array $measurement): array
{
    $dated = array_filter($measurement['approvals'], static fn (array $record): bool => $record['violations'] !== []);
    $unread = array_filter($measurement['dated_approvals'], static fn (array $approval): bool => $approval['standing'] === 'not read');

    return [
        ...array_map(static fn (string $path): string => $path . ' is dated after work it enables', array_keys($dated)),
        ...array_map(static fn (string $line): string => $line . ' -- neither placed nor listed in ' . LEDGER, $measurement['not_listed']),
        ...array_map(static fn (string $line): string => $line . ' -- listed in ' . LEDGER . ' and no longer there, or there twice',
            $measurement['not_in_the_document']),
        ...array_map(static fn (string $key): string => '`' . $key . '` says neither which commits it allowed nor why it has no place',
            $measurement['neither_placed_nor_explained']),
        ...$measurement['misquoted'],
        ...array_map(static fn (string $key): string => '`' . $key . '`: the commit that wrote it, or one it names, is not in this clone',
            $measurement['shallow'] ? [] : array_keys($unread)),
        ...$measurement['problems'],
    ];
}

/** How long, in the units a reader needs. */
function howLong(int $seconds): string
{
    $minutes = intdiv($seconds, 60);

    return match (true) {
        $seconds < 60 => $seconds . ' s',
        $minutes < 60 => $minutes . ' min',
        $minutes < 2880 => intdiv($minutes, 60) . ' h ' . $minutes % 60 . ' min',
        default => intdiv($minutes, 1440) . ' days',
    };
}

function minute(int $timestamp): string
{
    return gmdate('Y-m-d H:i', $timestamp);
}

/** The page a reader opens: which approval came first, which did not, and what every merge rests on. */
function page(array $measurement, string $committed): string
{
    $page = <<<'MARKDOWN'
    # What each merge into `main` rests on

    > Written by [`tools/each_approval_precedes_its_work.php`](tools/each_approval_precedes_its_work.php) `--write`, from the history of the
    > three repositories and [`tools/data/approvals-and-merges.json`](tools/data/approvals-and-merges.json). Do not edit it by hand.
    > `--check` says whether it is current, and `tests/Unit/Ci/EachApprovalPrecedesTheWorkItEnablesTest.php` asks it in CI.

    The rule, in [`COLLABORATION.md`](COLLABORATION.md) under "Scope / approvals", is that an approval is committed before the merge it
    allows. **This was not always done**, and each row says which of three things the history shows:

    - **Written before.** The approval was written down first.
    - **Words only.** There was something when the merge was made: a commit message that quotes the owner, or an approval that does not say
      whether it means this merge too. The history cannot show that it was given for this merge and before it.
    - **COUNTER-EXAMPLE.** When the work was done or merged, nothing in the three repositories said that it was allowed. An instruction
      that names other work does not say so: the one of 2026-11-24 is for the branch `gcc/development` alone, and allows no merge of
      another branch.

    A confirmation written afterwards is worth having. It is no proof of the order, and it is never counted as one here (`axis-m`:1387).

    All times are UTC. "First written" is the commit that first put the words down. The date the words carry is not used.

    | | Written before | Words only, or in the same commit | COUNTER-EXAMPLE |
    |---|---|---|---|

    MARKDOWN;

    $page .= summaryOf($measurement, $committed) . <<<'MARKDOWN'

    ## The approvals that are documents of their own

    | Document | First written | Placed by | Its first work |
    |---|---|---|---|

    MARKDOWN;

    foreach ($measurement['approvals'] as $path => $record) {
        $page .= rowOfADocument($path, $record);
    }

    $page .= <<<'MARKDOWN'

    ## The dated approvals inside other documents

    Every dated heading of `DECISIONS.md`, `OWNER_DECISION_REGISTER.md` and `STATUS.md` is in one of these two tables, except the reports of
    a day's work. A reader chose the commits each approval allowed. The order between them is measured.

    | Approval | First written | What the history shows |
    |---|---|---|

    MARKDOWN;

    $whyNot = static fn (array $approval): ?string => $approval['not_placed'] ?? $approval['approves_nothing'] ?? null;
    $listed = '';

    foreach ($measurement['dated_approvals'] as $approval) {
        $page .= $whyNot($approval) === null ? rowOfADatedApproval($approval, whatTheHistoryShows($approval)) : '';
        $listed .= $whyNot($approval) === null ? '' : rowOfADatedApproval($approval, $whyNot($approval));
    }

    $page .= "\n### Listed, because the history cannot place them\n\n| Heading or sentence | First written | Why |\n|---|---|---|\n" . $listed;

    foreach ($measurement['merges'] as $name => $merges) {
        $heading = '## Merges into `main` of `' . $name . '`';
        $page .= "\n" . ($merges === null
            ? sectionOf($committed, $heading)
            : $heading . "\n\n" . mergesAsTables($merges, $measurement['dated_approvals']));
    }

    return $page;
}

/** The answer first: one line for each kind of approval and for each repository. */
function summaryOf(array $measurement, string $committed): string
{
    $late = count(array_filter(array_column($measurement['approvals'], 'violations')));
    $standings = array_count_values(array_column($measurement['dated_approvals'], 'standing'));
    $rows = summaryRow('Approval documents', [count($measurement['approvals']) - $late, 0, $late])
        . summaryRow('Dated approvals inside other documents', [$standings['before'] ?? 0, $standings['same commit'] ?? 0, $standings['after'] ?? 0]);

    foreach ($measurement['merges'] as $name => $merges) {
        $label = 'Merges into `main` of `' . $name . '`';
        $rows .= $merges === null ? rowStarting($committed, $label) : summaryRow($label, array_values(countsOf($merges)));
    }

    return $rows;
}

/** @param array{0: int, 1: int, 2: int} $counts */
function summaryRow(string $label, array $counts): string
{
    return sprintf("| %s (%d) | %d | %d | %d |\n", $label, array_sum($counts), ...$counts);
}

function rowOfADocument(string $path, array $record): string
{
    $first = array_filter(array_column($record['work'], 'earliest'));
    usort($first, static fn (array $one, array $other): int => $one['authored'] <=> $other['authored']);

    return sprintf(
        "| [`%s`](%s) | `%s`, %s | %s | %s |\n",
        basename($path),
        basename($path),
        substr($record['approved_at']['sha'] ?? '', 0, 8),
        minute($record['approved_at']['authored'] ?? 0),
        ucfirst($record['placed_by'] ?? 'nothing it names'),
        $first === [] ? 'none found' : sprintf(
            '`%s`, %s, %s after it',
            substr($first[0]['sha'], 0, 8),
            minute($first[0]['authored']),
            howLong($first[0]['authored'] - $record['approved_at']['authored']),
        ),
    );
}

function rowOfADatedApproval(array $approval, string $shows): string
{
    $written = $approval['first_written'];
    $here = $written['in_the_document'];
    $when = static fn (array $writing): string => sprintf('`%s`, %s', substr($writing['sha'], 0, 8), minute($writing['authored']));

    return sprintf(
        "| %s | %s | %s |\n",
        nameOf($approval),
        $written['sha'] === $here['sha'] ? $when($here) : sprintf('%s, in its message. Here only by %s', $when($written), $when($here)),
        rtrim($shows . ' ' . ($approval['note'] ?? '')),
    );
}

/** The document, and enough of the heading or the sentence to find it by. */
function nameOf(array $approval): string
{
    $document = substr($approval['in'], strlen('docs/gcc/'));
    $words = str_replace(['`', '*', '|'], '', $approval['heading'] ?? $approval['sentence']);

    return sprintf('[`%s`](%s), "%s"', basename($document), $document, $words);
}

function whatTheHistoryShows(array $approval): string
{
    $found = ['before' => [], 'same commit' => [], 'after' => []];

    foreach ($approval['orders'] as $commit => $order) {
        $work = sprintf('`%s` (%s)', $commit, $order['what']);
        $found[$order['order']][] = match ($order['order']) {
            'same commit' => $work,
            default => howLong($order['seconds']) . ' ' . $order['order'] . ' ' . $work,
        };
    }

    return implode(' ', array_filter([
        $found['after'] === [] ? '' : '**COUNTER-EXAMPLE.** Written down ' . implode(', ', $found['after']) . '.',
        $found['before'] === [] ? '' : 'Written ' . implode(', ', $found['before']) . '.',
        $found['same commit'] === [] ? '' : 'No order to read in ' . implode(', ', $found['same commit']) . ', the commit that wrote it down.',
    ]));
}

function mergesAsTables(array $merges, array $approvals): string
{
    $tables = sprintf(
        "%s On `main` itself, %d commits were made between the first of these and the last. They are no merges and are not judged here.\n\n",
        $merges['before'],
        $merges['straight'],
    );
    $tables .= "| Merges | Landed | What they rest on |\n|---|---|---|\n";
    $each = '';

    foreach ($merges['groups'] as $group) {
        $first = $group['merges'][0];
        $last = $group['merges'][count($group['merges']) - 1];
        $many = count($group['merges']) > 1;
        $tables .= sprintf(
            "| `%s`%s | %s%s | %s |\n",
            $first['sha'],
            $many ? sprintf(' to `%s`, %d of them', $last['sha'], count($group['merges'])) : '',
            minute($first['landed']),
            $many ? ' to ' . minute($last['landed']) : '',
            basisOf($group, $approvals),
        );

        foreach ($group['merges'] as $merge) {
            $subject = str_replace('|', '\\|', mb_strimwidth($merge['subject'], 0, 110, '...'));
            $each .= sprintf("| `%s` | %s | %s | %s |\n", $merge['sha'], minute($merge['landed']), $subject, KINDS[$group['rests_on']]);
        }
    }

    return $tables . "\n### Each of them\n\n| Merge | Landed | Subject | Rests on |\n|---|---|---|---|\n" . $each;
}

/** @return array{approval: int, words: int, counter-example: int} */
function countsOf(array $merges): array
{
    $counts = array_fill_keys(array_keys(KINDS), 0);

    foreach ($merges['groups'] as $group) {
        $counts[$group['rests_on']] += count($group['merges']);
    }

    return $counts;
}

function basisOf(array $group, array $approvals): string
{
    $many = count($group['merges']) > 1;

    if ($group['rests_on'] === 'counter-example') {
        return '**COUNTER-EXAMPLE.** ' . $group['why'];
    }

    if (isset($group['quoted_in'])) {
        $whose = match (true) {
            $group['quoted_in'] === 'itself' => $many ? 'Their own messages' : 'Its own message',
            default => sprintf('The message of `%s`, which was on `main` before %s', $group['quoted_in'], $many ? 'them' : 'it'),
        };

        return rtrim(sprintf('**Words only.** %s: "%s". %s', $whose, $group['quote'], $group['note'] ?? ''));
    }

    $gap = $group['merges'][0]['landed'] - $group['first_written']['authored'];

    return rtrim(sprintf(
        '**%s.** %s, first written by `%s`, %s %s %s. %s',
        $group['rests_on'] === 'approval' ? 'Written before' : 'Words only',
        nameOf($approvals[$group['approval']]),
        substr($group['first_written']['sha'], 0, 8),
        howLong(abs($gap)),
        $gap > 0 ? 'before' : 'after',
        $many ? 'the first of them' : 'it',
        $group['short_of'] ?? $group['note'] ?? '',
    ));
}

/** One line of the committed page, for a repository that is not here to be read again. */
function rowStarting(string $page, string $label): string
{
    return preg_match('/^\| ' . preg_quote($label, '/') . ' .*\n/m', $page, $row) === 1 ? $row[0] : '';
}

/** The text under one second-level heading of a page, with the heading, up to the next. */
function sectionOf(string $page, string $heading): string
{
    return preg_match('/^' . preg_quote($heading, '/') . '$.*?(?=^## |\z)/ms', $page, $section) === 1 ? rtrim($section[0], "\n") . "\n" : '';
}

$measurement = measure();
$asked = static fn (string $option): bool => in_array($option, $argv, true);

if ($asked('--json')) {
    echo json_encode($measurement, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";

    exit(0);
}

echo render($measurement);

$wrong = whatIsWrong($measurement);
$isReadable = $measurement['is_git'] && ! $measurement['shallow'];
$page = REPOSITORY_ROOT . '/' . PAGE;

if ($asked('--write') && (! $isReadable || in_array(null, $measurement['merges'], true))) {
    fwrite(STDERR, "Nothing was written: the page needs the whole history and a clone of each app (--apps=<directory>).\n");

    exit(1);
}

// The page is written, and compared, only from data that holds. A page that repeats a false claim is not up to date, it is wrong.
if ($wrong === [] && $asked('--write')) {
    file_put_contents($page, page($measurement, ''));
    echo 'wrote ' . PAGE . "\n";
}

if ($wrong === [] && $asked('--check') && $isReadable) {
    $committed = is_file($page) ? (string) file_get_contents($page) : '';
    $wrong = page($measurement, $committed) === $committed ? [] : [PAGE . ' is not what this writes. Write it again with --write'];
}

foreach ($wrong as $what) {
    echo 'WRONG: ' . $what . "\n";
}

exit($wrong !== [] && ($asked('--check') || $asked('--write')) ? 1 : 0);

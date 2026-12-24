<?php

/**
 * Builds `docs/gcc/FINAL_COMPLETION_DASHBOARD.md`: the one page that says where the programme has reached against the master plan,
 * what is finished, what remains, and which of what remains is code at all.
 *
 * The owner asked for it in the FINAL MASTER PLAN COMPLETION DIRECTIVE, point 6, and again on 2026-12-24, with thirteen things in it and one rule over all of
 * them: "لا تعرض نسبًا تقديرية دون أساس قابل للقياس" -- show no estimated percentage that has no measurable basis. So every figure here
 * is counted off a file in this repository, each section names the file it was counted from, and a reader who doubts a number can run
 * this tool and get the same one. Nothing is averaged, weighted or rounded up to a nicer figure.
 *
 * Why generated and not written: the directive also asks that it be updated after each batch, and a hand-written thirteen-section page
 * is stale the day after it is written. This programme has been there twice -- `AFTER-THE-MERGE-WHAT-IS-ACTIONABLE.md` was written
 * against 130 CODED / 89 MISSING and described a world that three merges had already replaced. The counting is mechanical, so it is
 * done by a tool; the sentences that are a judgement -- what to do next, what the owner has to answer -- are in
 * `data/final-dashboard-context.json` where a reader can see that a person wrote them.
 *
 * Where each figure comes from, so that no section invents its own:
 *  - requirements and acceptance criteria: `docs/gcc/tracker/axis-*.md`, counted per axis. A requirement is a `#### ` card; a criterion
 *    is a `  - [STATUS]` line of that card. These are the published tracker's own marks and this tool never re-judges one.
 *  - what the not-MET criteria wait on: `docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md`, which `build_blocked_list.php` generates and
 *    `tests/Unit/Ci/TheBlockedListIsWhatItsToolProducesTest` guards. Read rather than re-derived, deliberately: two tools classifying
 *    the same lines by two sets of patterns would disagree, and then neither could be believed.
 *  - launch readiness: the ten items of `docs/gcc/G0_AND_STAGING_READINESS_PACK.md` section 1, by their own verdict words. Launch
 *    readiness is NOT code completion and this page keeps them in separate sections, which is the directive's point 2.
 *  - the six markets: `config/gcc.php`, read as text because the file calls `env()` and will not `require` outside the application.
 *  - `main` of record: the one line of `docs/gcc/EXECUTION_STATE.md` that states it.
 *  - heads, CI, open pull requests, next actions, what the owner decided and what waits outside the code: `data/final-dashboard-context.json`,
 *    with the time they were read.
 *
 * Three limits, stated rather than left to be assumed:
 *  - It counts CRITERIA, not requirements, wherever it counts status. One requirement holds several, so a criterion percentage is not a
 *    requirement percentage and this page never prints one as the other.
 *  - A criterion marked MET is taken as met. Whether the cited run really proves it is `AuditCitationsResolveTest`'s question and
 *    `TheCitedCiJobsAreRealAndGreenTest`'s, not this tool's.
 *  - The context file is read, not checked. A head in it is what a person read at the time stamped beside it, and goes stale the way
 *    any reading does.
 *
 * Read-only on everything except the dashboard itself.
 *
 * Usage: php docs/gcc/tools/build_final_completion_dashboard.php [--check]
 *   --check  write nothing, exit 1 when the committed dashboard is not what this would write
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

const DASHBOARD_PATH = REPOSITORY_ROOT . '/docs/gcc/FINAL_COMPLETION_DASHBOARD.md';

const TRACKER_DIRECTORY = REPOSITORY_ROOT . '/docs/gcc/tracker';

const BLOCKED_LIST_PATH = REPOSITORY_ROOT . '/docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md';

const G0_PACK_PATH = REPOSITORY_ROOT . '/docs/gcc/G0_AND_STAGING_READINESS_PACK.md';

const EXECUTION_STATE_PATH = REPOSITORY_ROOT . '/docs/gcc/EXECUTION_STATE.md';

const GCC_CONFIG_PATH = REPOSITORY_ROOT . '/config/gcc.php';

const CONTEXT_PATH = __DIR__ . '/data/final-dashboard-context.json';

/** The axis letter to the name the tracker file gives it. Order is the plan's A to M and is the order every table here keeps. */
const AXIS_NAMES = [
    'A' => 'Six-country base and customer identity',
    'B' => 'Catalogue and products',
    'C' => 'Inventory and fulfillment',
    'D' => 'Orders, checkout and payments',
    'E' => 'Wallets, loyalty and financial records',
    'F' => 'Themes and brand',
    'G' => 'Admin panel and staff permissions',
    'H' => 'Shipping and integrations',
    'I' => 'Marketing, policies and operations',
    'J' => 'Flutter customer app',
    'K' => 'Flutter seller app',
    'L' => 'GCC-20 super admin',
    'M' => 'Security, tests and deployment',
];

/** The statuses a criterion line can carry, in the order the tables print them. */
/**
 * The marks a criterion can carry. **WITHDRAWN is counted and then left OUT of the denominator**, which is the whole point of it: on
 * 2026-12-19 the owner approved decision 56 of `docs/gcc/OWNER_DECISIONS_AR.md`, withdrawing the nine criteria whose subject -- a set of
 * open pull requests with conflicts and stacked bases -- was ended on purpose by merging every pull request of the programme. They are not
 * MET, because nothing proves them; they are not open, because no work of any kind closes them. So they leave the count with the reason
 * recorded on each row, and every share below is of the criteria that remain. A WITHDRAWN row is never a way to make a number look better:
 * it takes an owner's decision, it is recorded in `docs/gcc/DECISIONS.md`, and `TheFinalCompletionDashboardIsWhatItsToolProducesTest`
 * holds the figure the tracker actually carries.
 */
const STATUSES = ['MET', 'CODED', 'MISSING', 'BLOCKED', 'WITHDRAWN'];

/**
 * Counts the requirements and the criteria of every axis.
 *
 * @return array<string, array{requirements:int, MET:int, CODED:int, MISSING:int, BLOCKED:int, WITHDRAWN:int}>
 */
function countTheTracker(): array
{
    $counted = [];

    foreach (array_keys(AXIS_NAMES) as $letter) {
        $matches = glob(TRACKER_DIRECTORY . '/axis-' . strtolower($letter) . '-*.md');

        if (count($matches) !== 1) {
            fwrite(STDERR, "Axis {$letter} is not one file in " . TRACKER_DIRECTORY . ", it is " . count($matches) . ".\n");
            exit(1);
        }

        $row = ['requirements' => 0, 'MET' => 0, 'CODED' => 0, 'MISSING' => 0, 'BLOCKED' => 0, 'WITHDRAWN' => 0];

        foreach (file($matches[0], FILE_IGNORE_NEW_LINES) as $line) {
            if (str_starts_with($line, '#### ')) {
                $row['requirements']++;

                continue;
            }

            foreach (STATUSES as $status) {
                if (str_starts_with($line, '  - [' . $status . ']')) {
                    $row[$status]++;

                    break;
                }
            }
        }

        $counted[$letter] = $row;
    }

    return $counted;
}

/**
 * Counts the cards by the state of their criteria, and their `(10) Next coding task` line with them.
 *
 * The directive asks for the real number of remaining programming work rather than the number of MISSING criteria, and the `(10)` line is
 * where a reader looks for it. It does not answer: it was written once, per card, during Discovery, and the rounds that followed updated
 * the criteria beneath it and not the line. So this counts both halves of each card and lets section 10 say how far apart they are. A
 * `(10)` line counts as closed when it opens with Done, None, Nothing or Complete; everything else counts as open, which is deliberately
 * the generous reading.
 *
 * @return array{fully_met: int, with_an_open_criterion: int, next_closed: int, next_open_on_a_met_card: int, next_open_on_an_open_card: int}
 */
function countTheCardsAndTheirNextTask(): array
{
    $tally = [
        'fully_met' => 0,
        'with_an_open_criterion' => 0,
        'next_closed' => 0,
        'next_open_on_a_met_card' => 0,
        'next_open_on_an_open_card' => 0,
    ];

    $flush = static function (?array $card) use (&$tally): void {
        if ($card === null) {
            return;
        }

        $open = $card['open'] > 0;
        $tally[$open ? 'with_an_open_criterion' : 'fully_met']++;

        if ($card['next'] === null) {
            $tally['next_closed']++;

            return;
        }

        $head = strtolower(ltrim(preg_replace('/[`*_]/', '', $card['next'])));

        foreach (['done', 'none', 'nothing', 'no code work', 'complete'] as $word) {
            if (str_starts_with($head, $word)) {
                $tally['next_closed']++;

                return;
            }
        }

        $tally[$open ? 'next_open_on_an_open_card' : 'next_open_on_a_met_card']++;
    };

    foreach (array_keys(AXIS_NAMES) as $letter) {
        $card = null;

        foreach (file(glob(TRACKER_DIRECTORY . '/axis-' . strtolower($letter) . '-*.md')[0], FILE_IGNORE_NEW_LINES) as $line) {
            if (str_starts_with($line, '#### ')) {
                $flush($card);
                $card = ['open' => 0, 'next' => null];

                continue;
            }

            if ($card === null) {
                continue;
            }

            if (str_starts_with($line, '  - [CODED]') || str_starts_with($line, '  - [MISSING]')) {
                $card['open']++;

                continue;
            }

            if (str_starts_with(ltrim($line), '- **(10) Next coding task.**')) {
                $card['next'] = trim(substr(ltrim($line), strlen('- **(10) Next coding task.**')));
            }
        }

        $flush($card);
    }

    return $tally;
}

/**
 * Reads the blocked list's summary table: what each not-MET criterion waits on, and how many wait on it.
 *
 * @return array<string, int>
 */
function readWhatTheyWaitOn(): array
{
    $waits = [];
    $inTable = false;

    foreach (file(BLOCKED_LIST_PATH, FILE_IGNORE_NEW_LINES) as $line) {
        if (str_starts_with($line, '| what it waits on |')) {
            $inTable = true;

            continue;
        }

        if (! $inTable) {
            continue;
        }

        if (! str_starts_with($line, '|')) {
            break;
        }

        if (preg_match('/^\| ([^|]+?) \| (\d+) \|$/', $line, $found) === 1) {
            $waits[trim($found[1])] = (int) $found[2];
        }
    }

    if ($waits === []) {
        fwrite(STDERR, "The blocked list's summary table was not found in " . BLOCKED_LIST_PATH . ".\n");
        exit(1);
    }

    return $waits;
}

/** How many of the criteria whose text names no blocker were read, each with what a session still has to do for it. */
function readHowManyASessionCanClose(): int
{
    if (preg_match('/^## Of those, closable by code — (\d+)$/mu', (string) file_get_contents(BLOCKED_LIST_PATH), $found) !== 1) {
        fwrite(STDERR, "The section of what a session can close was not found in " . BLOCKED_LIST_PATH . ".\n");
        exit(1);
    }

    return (int) $found[1];
}

/**
 * Reads the ten G0 items and the verdict each carries.
 *
 * @return list<array{number:string, item:string, verdict:string, waits_for:string}>
 */
function readTheG0Items(): array
{
    $items = [];

    foreach (file(G0_PACK_PATH, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^\| (\d+) \| ([^|]+) \| \*\*([A-Z ]+(?: for what it covers)?)\*\* \| ([^|]*) \| ([^|]*) \|$/', $line, $found) !== 1) {
            continue;
        }

        $items[] = [
            'number' => $found[1],
            'item' => trim($found[2]),
            'verdict' => trim($found[3]),
            'waits_for' => trim($found[5]),
        ];
    }

    if (count($items) !== 10) {
        fwrite(STDERR, 'The G0 pack holds ' . count($items) . " items with a verdict, not ten.\n");
        exit(1);
    }

    return $items;
}

/**
 * Reads the six markets out of `config/gcc.php` as text. The file calls `env()`, so it cannot be required outside the application.
 *
 * @return list<array{code:string, path:string, currency:string, active:bool, name:string}>
 */
function readTheMarkets(): array
{
    $markets = [];
    $pattern = "/^\\s*'([A-Z]{2})' => \\['path' => '([a-z]{2})', 'currency' => '([A-Z]{3})', 'active' => (true|false), 'name' => '([^']+)'/";

    foreach (file(GCC_CONFIG_PATH, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match($pattern, $line, $found) === 1) {
            $markets[] = [
                'code' => $found[1],
                'path' => $found[2],
                'currency' => $found[3],
                'active' => $found[4] === 'true',
                'name' => $found[5],
            ];
        }
    }

    if (count($markets) !== 6) {
        fwrite(STDERR, 'The market registry holds ' . count($markets) . " entries this tool can read, not six.\n");
        exit(1);
    }

    return $markets;
}

/** Reads the one line of EXECUTION_STATE.md that states what `main` is. */
function readMainOfRecord(): string
{
    foreach (file(EXECUTION_STATE_PATH, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^\*\*`main` of record: `([0-9a-f]{8})`\*\* — (.*)$/u', $line, $found) === 1) {
            return $found[1] . ' — ' . rtrim($found[2], ',');
        }
    }

    fwrite(STDERR, "EXECUTION_STATE.md states no `main` of record.\n");
    exit(1);
}

/** A whole-number percentage of a part in a total, with the fraction it was taken from printed beside it by the caller. */
function share(int $part, int $total): string
{
    return $total === 0 ? 'n/a' : number_format($part / $total * 100, 1) . '%';
}

function thousands(int $number): string
{
    return number_format($number);
}

$axes = countTheTracker();
$cards = countTheCardsAndTheirNextTask();
$waits = readWhatTheyWaitOn();
$g0 = readTheG0Items();
$markets = readTheMarkets();
$mainOfRecord = readMainOfRecord();

$context = json_decode((string) file_get_contents(CONTEXT_PATH), true, 512, JSON_THROW_ON_ERROR);

$total = ['requirements' => 0, 'MET' => 0, 'CODED' => 0, 'MISSING' => 0, 'BLOCKED' => 0, 'WITHDRAWN' => 0];

foreach ($axes as $row) {
    foreach ($total as $key => $_) {
        $total[$key] += $row[$key];
    }
}

$criteria = $total['MET'] + $total['CODED'] + $total['MISSING'] + $total['BLOCKED'];
$inCode = $total['MET'] + $total['CODED'];
$notMet = $criteria - $total['MET'];

$g0Met = count(array_filter($g0, static fn (array $i): bool => $i['verdict'] === 'MET'));
$g0Conditional = count(array_filter($g0, static fn (array $i): bool => str_contains($i['verdict'], 'for what it covers')));
$g0Partly = count($g0) - $g0Met - $g0Conditional;

$activeMarkets = array_filter($markets, static fn (array $m): bool => $m['active']);

$out = [];
$out[] = '# LAVKOO — the final completion dashboard';
$out[] = '';
$out[] = 'Generated by `php docs/gcc/tools/build_final_completion_dashboard.php`. Do not edit this file by hand: a guard test fails when it is';
$out[] = 'not what that tool produces. To change a figure, change what it is counted from.';
$out[] = '';
$out[] = 'The owner asked for this page in the final completion directive, point 6, under one rule: no percentage without a measurable basis.';
$out[] = 'Every figure below is counted off a file in this repository and names the file beside it. **Code completion and launch readiness are';
$out[] = 'two different states** and are two different sections here, which is that directive\'s point 2.';
$out[] = '';
$out[] = '**Counted on ' . $context['as_of'] . '.** The heads, the CI and the pull-request counts were read at ' . $context['read_at'] . '.';
$out[] = '';
$out[] = '---';
$out[] = '';
$out[] = '## 1. The three figures';
$out[] = '';
$out[] = '| figure | value | what it is counted from |';
$out[] = '|---|---|---|';
$out[] = '| **Code completion** | **' . share($inCode, $criteria) . '** (' . thousands($inCode) . ' of ' . thousands($criteria) . ' acceptance criteria are MET or CODED) | `docs/gcc/tracker/axis-*.md` |';
$out[] = '| **Proven by a passing test** | **' . share($total['MET'], $criteria) . '** (' . thousands($total['MET']) . ' of ' . thousands($criteria) . ' are MET) | the same files; MET means a named test or CI job on a named head |';
$out[] = '| **Launch readiness** | **' . $g0Met . ' of ' . count($g0) . ' G0 items fully met** (' . $g0Conditional . ' met for what it covers, ' . $g0Partly . ' partly met) | `docs/gcc/G0_AND_STAGING_READINESS_PACK.md` section 1 |';
$out[] = '';
$out[] = '';
$out[] = 'The denominator is **' . thousands($criteria) . '**, not ' . thousands($criteria + $total['WITHDRAWN']) . ': '
    . $total['WITHDRAWN'] . ' criteria are WITHDRAWN, on the owner\'s decision of 2026-12-19 recorded in '
    . '[`DECISIONS.md`](DECISIONS.md). What they asked about -- the conflicts, stacked bases, merge order and read CI state of a set of '
    . 'open pull requests -- was ended on purpose by merging every pull request of this programme, so nothing proves them and no work '
    . 'closes them. They were not raised to MET: a list reading "zero open, nothing to list" would be true and would prove nothing.';
$out[] = '';
$out[] = 'Launch readiness is deliberately not a percentage of criteria. Not one of the G0 items is closed by writing code: they are a staging';
$out[] = 'host, production access, a signed baseline, an error sink and a device. A programme can have ' . thousands($inCode) . ' of ' . thousands($criteria)
    . ' criteria in code and still not be';
$out[] = 'allowed to open a market, and that is the state this page reports.';
$out[] = '';
$out[] = '## 2. The axes, A to M';
$out[] = '';
$out[] = '| axis | name | requirements | criteria | MET | CODED | MISSING | in code | proven |';
$out[] = '|---|---|---:|---:|---:|---:|---:|---:|---:|';

foreach ($axes as $letter => $row) {
    $axisCriteria = $row['MET'] + $row['CODED'] + $row['MISSING'] + $row['BLOCKED'];
    $out[] = '| **' . $letter . '** | ' . AXIS_NAMES[$letter] . ' | ' . $row['requirements'] . ' | ' . $axisCriteria . ' | ' . $row['MET']
        . ' | ' . $row['CODED'] . ' | ' . $row['MISSING'] . ' | ' . share($row['MET'] + $row['CODED'], $axisCriteria)
        . ' | ' . share($row['MET'], $axisCriteria) . ' |';
}

$out[] = '| | **total** | **' . $total['requirements'] . '** | **' . thousands($criteria) . '** | **' . thousands($total['MET']) . '** | **'
    . $total['CODED'] . '** | **' . $total['MISSING'] . '** | **' . share($inCode, $criteria) . '** | **' . share($total['MET'], $criteria) . '** |';
$out[] = '';
$weakest = null;

foreach ($axes as $letter => $row) {
    $axisCriteria = $row['MET'] + $row['CODED'] + $row['MISSING'] + $row['BLOCKED'];

    if ($axisCriteria === 0) {
        continue;
    }

    $ratio = ($row['MET'] + $row['CODED']) / $axisCriteria;

    if ($weakest === null || $ratio < $weakest['ratio']) {
        $weakest = ['letter' => $letter, 'ratio' => $ratio, 'in_code' => $row['MET'] + $row['CODED'], 'criteria' => $axisCriteria];
    }
}

$out[] = 'The axis furthest from done is **' . $weakest['letter'] . ' (' . AXIS_NAMES[$weakest['letter']] . ')**, at '
    . $weakest['in_code'] . ' of ' . $weakest['criteria'] . ' criteria in code. Section 3 counts what its open rows wait on.';
$out[] = 'A requirement count is not a criterion count: one requirement holds several criteria, so the two columns do not divide into each other.';
$out[] = '';
$out[] = '## 3. What is not proven, and what each row of it waits on';
$out[] = '';
$out[] = 'Of the ' . thousands($criteria) . ' criteria, ' . thousands($total['MET']) . ' are MET and **' . $notMet . ' are not**. Those ' . $notMet . ' are classified by what their own text says';
$out[] = 'blocks them, in `docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md`, which `build_blocked_list.php` generates and a guard test pins. This page';
$out[] = 'reads that classification rather than making a second one, because two tools judging the same lines would disagree and then neither';
$out[] = 'could be believed.';
$out[] = '';
$out[] = '| list | what it holds | criteria |';
$out[] = '|---|---|---:|';

$namesNoBlocker = $waits['nothing of the kinds above'] ?? 0;
$unread = $namesNoBlocker - readHowManyASessionCanClose();
$listA = ($waits['one of the two app repositories'] ?? 0) + $namesNoBlocker;
$listB = ($waits['a CI run reading a test already written'] ?? 0) + ($waits['a switch that ships off, or a migration not run'] ?? 0);
$listC = ($waits['a decision that is the owner\'s'] ?? 0) + ($waits['a human reviewer (legal, accounting, translation)'] ?? 0);
$listD = ($waits['production data, or a schema only the deployed install has'] ?? 0)
    + ($waits['a staging or pilot environment'] ?? 0)
    + ($waits['a device, an app store or a signed build'] ?? 0)
    + ($waits['the source of an add-on this repository does not hold'] ?? 0);

$out[] = '| **A — remaining development** | work in one of our own three repositories (' . ($waits['one of the two app repositories'] ?? 0)
    . '), and the criteria whose text names no blocker of any kind (' . $namesNoBlocker . ')'
    . match (true) {
        $namesNoBlocker === 0 => ' -- none is left',
        $unread === 0 => ' -- each read, and the blocked list says under `closable by code` what it still needs',
        default => ', of which ' . $unread . ' are UNREAD, which is not the same as actionable',
    } . ' | **' . $listA . '** |';
$out[] = '| **B — verification and testing** | waiting on a CI run that reads a test already written (' . ($waits['a CI run reading a test already written'] ?? 0)
    . '), and behind a switch that ships off or a migration not yet run (' . ($waits['a switch that ships off, or a migration not run'] ?? 0) . ') | **' . $listB . '** |';
$out[] = '| **C — people** | a human reviewer in law, accounting, translation or security (' . ($waits['a human reviewer (legal, accounting, translation)'] ?? 0)
    . '), a word of the owner\'s (' . ($waits['a decision that is the owner\'s'] ?? 0) . ') | **' . $listC . '** |';
$out[] = '| **D — launch and operations** | production data or the deployed schema (' . ($waits['production data, or a schema only the deployed install has'] ?? 0)
    . '), a staging or pilot host (' . ($waits['a staging or pilot environment'] ?? 0) . '), a device or an app store (' . ($waits['a device, an app store or a signed build'] ?? 0)
    . '), the source of an add-on this repository does not hold (' . ($waits['the source of an add-on this repository does not hold'] ?? 0) . ') | **' . $listD . '** |';
$settled = $waits['settled by the owner, and not to be done now'] ?? 0;
$past = $waits['the past, which no work changes'] ?? 0;
$gone = $waits['a set of open pull requests that no longer exists'] ?? 0;
$out[] = '| **E — settled, and not to be done now** | the owner decided it: level 3 of the platform administrator stays shut, `main` is not protected for now, and no risk is recorded as accepted because he accepts none | **' . $settled . '** |';
$out[] = '| **F — the past** | an approval that was to stand before work that is finished: no work changes the order of days that have passed | **' . $past . '** |';

if ($gone > 0) {
    $out[] = '| *in no list* | criteria about a set of open pull requests that no longer exists | **' . $gone . '** |';
}

$listed = $listA + $listB + $listC + $listD + $settled + $past + $gone;

if ($listed !== $notMet) {
    fwrite(STDERR, "The lists hold {$listed} criteria and {$notMet} are not MET: the blocked list has a class this page does not print.\n");
    exit(1);
}

$out[] = '| | **total not MET** | **' . $listed . '** |';
$out[] = '';
$out[] = 'Lists C to F are not closed by writing code. The rows themselves, each with the sentence that says what it waits on, are in';
$out[] = '[`WHAT-WAITS-ON-SOMEONE-ELSE.md`](WHAT-WAITS-ON-SOMEONE-ELSE.md). How every open row was read one by one in December 2026, and what the reading';
$out[] = 'corrected, is [a record of its own](audits/2026-12-18-every-open-row-read-in-its-own-words.md).';
$out[] = '';
$out[] = '## 4. The three repositories';
$out[] = '';
$out[] = '| repository | what it holds | `main` | working branch | open PRs | CI |';
$out[] = '|---|---|---|---|---:|---|';

foreach ($context['repositories'] as $repository) {
    $workingBranch = $repository['working_branch'] === null ? 'none' : '`' . $repository['working_branch'] . '`, ' . $repository['working_head'];
    $out[] = '| [`' . $repository['name'] . '`](https://github.com/' . $repository['name'] . ') | ' . $repository['role'] . ' | `' . $repository['main']
        . '` (' . $repository['main_merged'] . ') | ' . $workingBranch . ' | ' . $repository['open_pull_requests'] . ' | ' . $repository['ci'] . ' |';
}

$out[] = '';
$out[] = '`main` of record, as `docs/gcc/EXECUTION_STATE.md` states it: **`' . $mainOfRecord . '`**';
$out[] = '';
$out[] = '## 5. The six markets';
$out[] = '';
$out[] = 'Read from `config/gcc.php`. A market being configured is not a market being open: opening one is an act of the owner\'s and a G0 gate.';
$out[] = '';
$out[] = '| market | code | path | currency | in the registry |';
$out[] = '|---|---|---|---|---|';

foreach ($markets as $market) {
    $out[] = '| ' . $market['name'] . ' | `' . $market['code'] . '` | `/' . $market['path'] . '` | ' . $market['currency'] . ' | '
        . ($market['active'] ? '**active**' : 'configured, inactive') . ' |';
}

$out[] = '';
$out[] = count($activeMarkets) . ' of ' . count($markets) . ' markets ship active. The other ' . (count($markets) - count($activeMarkets))
    . ' are built and dormant: the resolver ignores an inactive market in query, header and path, and';
$out[] = 'the whole six-country body of work is written to be switched on a market at a time rather than all at once.';
$out[] = '';
$out[] = '## 6. The G0 launch gates';
$out[] = '';
$out[] = '| # | item | verdict | what it waits for |';
$out[] = '|---|---|---|---|';

foreach ($g0 as $item) {
    $out[] = '| ' . $item['number'] . ' | ' . $item['item'] . ' | **' . $item['verdict'] . '** | ' . $item['waits_for'] . ' |';
}

$out[] = '';
$out[] = '## 7. What is decided, and what waits for an act outside the code';
$out[] = '';
$out[] = '**Decided by the owner, and not asked again.** The record of each is in [`DECISIONS.md`](DECISIONS.md), under 2026-12-24.';
$out[] = '';

foreach ($context['owner_decisions_settled'] as $decision) {
    $out[] = '- ' . $decision;
}

$out[] = '';
$out[] = '**Waiting for an act outside the repositories.** None of it is a question, and none of it is done by building more.';
$out[] = '';

foreach ($context['acts_outside_the_code'] as $act) {
    $out[] = '- ' . $act;
}

$out[] = '';
$out[] = '**Left open by the owner as a risk, and not as safe:** the rows of [`DEFERRED_RISKS.md`](DEFERRED_RISKS.md).';
$out[] = '';

if ($context['owner_decisions_pending'] !== []) {
    $out[] = '**Still the owner\'s own word, and no work waits for it:**';
    $out[] = '';

    foreach ($context['owner_decisions_pending'] as $decision) {
        $out[] = '- ' . $decision;
    }

    $out[] = '';
}

// The heading counts what the context holds rather than saying five: the directive asks for the next five actions, and a list that says five
// while holding four is the same kind of stale number this dashboard exists to stop.
$out[] = '## 8. The next ' . count($context['next_actions']) . ' actions';
$out[] = '';

$position = 1;

foreach ($context['next_actions'] as $action) {
    $out[] = $position++ . '. ' . $action;
}

$out[] = '';
$out[] = '## 9. Is the development complete';
$out[] = '';
$out[] = 'It is when lists A and B of section 3 are empty, when every other row that is not proven is written down against whoever can close it, and when the last';
$out[] = 'runs of the three repositories hold no failure of the code. This page says it by itself, from the count.';
$out[] = '';

if ($listA === 0 && $listB === 0) {
    $out[] = '**DEVELOPMENT COMPLETE — LAUNCH READINESS PENDING**';
    $out[] = '';
    $out[] = 'List A is 0 and list B is 0. The ' . $notMet . ' criteria that are left stand in lists C to F.';
} else {
    $out[] = '**Not yet:** list A is ' . $listA . ' and list B is ' . $listB . '.';
}

$out[] = '';
$out[] = '## 10. A line of the tracker that is not the backlog';
$out[] = '';
$out[] = 'Each of the ' . $total['requirements'] . ' requirement cards carries a `(10) Next coding task` line. It was written once, during Discovery, and is kept as it was';
$out[] = 'written: ' . $cards['next_open_on_a_met_card'] . ' of those that read as work sit on a card whose every criterion is MET. What is left is section 3 and nothing else.';
$out[] = '';

$document = implode("\n", $out) . "\n";

if (in_array('--check', $argv, true)) {
    $committed = is_file(DASHBOARD_PATH) ? (string) file_get_contents(DASHBOARD_PATH) : '';

    if ($committed === $document) {
        exit(0);
    }

    fwrite(STDOUT, "docs/gcc/FINAL_COMPLETION_DASHBOARD.md is not what this tool produces.\n");
    fwrite(STDOUT, "Regenerate it: php docs/gcc/tools/build_final_completion_dashboard.php\n");
    exit(1);
}

file_put_contents(DASHBOARD_PATH, $document);
fwrite(STDOUT, 'Wrote ' . DASHBOARD_PATH . ' (' . count($out) . " lines).\n");

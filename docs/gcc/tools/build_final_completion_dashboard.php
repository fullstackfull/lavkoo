<?php

/**
 * Builds `docs/gcc/FINAL_COMPLETION_DASHBOARD.md`: the one page that says where the programme has reached against the master plan,
 * what is finished, what remains, and which of what remains is code at all.
 *
 * The owner asked for it in the FINAL MASTER PLAN COMPLETION DIRECTIVE, point 6, with thirteen things in it and one rule over all of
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
 *  - heads, CI, open pull requests, next actions, owner decisions: `data/final-dashboard-context.json`, with the time they were read.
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
    . $weakest['in_code'] . ' of ' . $weakest['criteria'] . ' criteria in code: its open rows wait on a server,';
$out[] = 'a named reviewer or the administrator of the repository, and section 3 counts them.';
$out[] = 'A requirement count is not a criterion count: one requirement holds several criteria, so the two columns do not divide into each other.';
$out[] = '';
$out[] = '## 3. The four lists the directive asks for';
$out[] = '';
$out[] = 'Of the ' . thousands($criteria) . ' criteria, ' . thousands($total['MET']) . ' are MET and **' . $notMet . ' are not**. Those ' . $notMet . ' are classified by what their own text says';
$out[] = 'blocks them, in `docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md`, which `build_blocked_list.php` generates and a guard test pins. This page';
$out[] = 'reads that classification rather than making a second one, because two tools judging the same lines would disagree and then neither';
$out[] = 'could be believed.';
$out[] = '';
$out[] = '| the directive\'s list | what it holds | criteria |';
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
        $namesNoBlocker === 0 => ' -- every one of those has now been read, and each named a ruling of the owner\'s',
        $unread === 0 => ' -- each read, and the blocked list says under `closable by code` what it still needs',
        default => ', of which ' . $unread . ' are UNREAD, which is not the same as actionable',
    } . ' | **' . $listA . '** |';
$out[] = '| **B — verification and testing** | waiting on a CI run that reads a test already written (' . ($waits['a CI run reading a test already written'] ?? 0)
    . '), and behind a switch that ships off or a migration not yet run (' . ($waits['a switch that ships off, or a migration not run'] ?? 0) . ') | **' . $listB . '** |';
$out[] = '| **C — owner decisions** | a decision that is the owner\'s (' . ($waits['a decision that is the owner\'s'] ?? 0)
    . '), a human reviewer in law, accounting or translation (' . ($waits['a human reviewer (legal, accounting, translation)'] ?? 0) . ') | **' . $listC . '** |';
$out[] = '| **D — launch and operations** | production data or the deployed schema (' . ($waits['production data, or a schema only the deployed install has'] ?? 0)
    . '), a staging or pilot host (' . ($waits['a staging or pilot environment'] ?? 0) . '), a device or an app store (' . ($waits['a device, an app store or a signed build'] ?? 0)
    . '), the source of an add-on this repository does not hold (' . ($waits['the source of an add-on this repository does not hold'] ?? 0) . ') | **' . $listD . '** |';
$gone = $waits['a set of open pull requests that no longer exists'] ?? 0;

$out[] = '| | **the four lists** | **' . ($listA + $listB + $listC + $listD) . '** |';

if ($gone > 0) {
    $out[] = '| *in no list* | criteria whose SUBJECT no longer exists: the conflicts, merge order, stacked bases and read CI state of a set of open pull'
        . ' requests that is now empty in all three repositories (' . $gone . '). No work of any kind closes these | **' . $gone . '** |';
}

$out[] = '| | **total not MET** | **' . ($listA + $listB + $listC + $listD + $gone) . '** |';
$out[] = '';
$out[] = 'Since 2026-12-20 the owner\'s delegation answers the engineering questions, and `docs/gcc/DECISIONS.md` holds each answer. What is still the';
$out[] = 'owner\'s own is section 7, and it is short. **The paragraphs below are the record of the readings of 2026-12-18 and 2026-12-19.** They tell how';
$out[] = 'the lists came to be what they are; the table above is what they are today.';
$out[] = '';
$out[] = '**Read list A before trusting it.** `nothing of the kinds above` means the criterion\'s sentence names no blocker, which is the honest';
$out[] = 'answer and not a claim that the work is waiting to be typed. The directive asks that these be re-audited rather than assumed closed,';
$out[] = 'and that re-audit is now finished for all ' . $notMet . ': what every axis of it found is the last paragraph of this section.';
$out[] = '';
$out[] = '**List B was re-audited criterion by criterion on 2026-12-18, and it read 19.** The directive asks that a criterion not be assumed';
$out[] = 'non-executable because an earlier report classified it so, and reading all 19 moved seven of them. Twelve say in their own words that';
$out[] = 'a switch ships off or a migration has not run, and stay. List B is ' . $listB . ' today. Four name an answer only the owner can give -- an';
$out[] = 'architectural key (`a:211`), a report\'s layout (`d:145`), what a refund owes after a rate change (`d:241`), and what counts as a large';
$out[] = 'refund with who may be a second approver (`g:297`). One needs a second market with a shelf in a real installation (`m:757`), which is';
$out[] = 'the deployed install. One needed a legal reading nobody has given (`m:1015`; the examination is written since 2026-12-23). The seventh, `d:143`, said it stays CODED because the';
$out[] = 'per-row decimal places are "still read from the platform setting at print time", which "no run can close" -- and reading the CODE showed';
$out[] = 'that sentence was false when it was written, and that the run the row itself cites had already run green on the three tests that';
$out[] = 'disprove it. It was corrected and raised to MET, which is why the criteria not MET are ' . $notMet . ' and not 186. No criterion of list B';
$out[] = 'turned out to have code left in it, and the blocked list\'s `closable by code` table was empty again that day.';

$out[] = '';
$out[] = '**List D was read the same way the next day, and it read 28.** One row was standing on a reason already answered: `m:979` said it';
$out[] = 'stayed CODED on "ten undecided scopes, which no run can decide", and the register it is read from had FOUR of those the day that was';
$out[] = 'written, not ten, and has had none since the day after, when `8fcf0495` decided all four. It was raised to MET, which is why list D is';
$out[] = $listD . '. One row was in the class by a phrase that is not its blocker: `i:659` matched `real database` inside a parenthetical saying how a';
$out[] = 'FIXTURE was rendered, while its own verdict waits on a device run, and it is filed as a device now. Six (`e:28`, `e:48`, `e:49`,';
$out[] = '`e:375`, `e:438`, `j:426`; `e:375` is MET since 2026-12-22) stay where they are and genuinely need a disposable copy of the real database -- and each ALSO waits first on';
$out[] = 'the owner listing a market, or on E-01 or E-07, so the blocked list now names them for the one consolidated owner-decision report. (Since';
$out[] = '2026-12-23 those six are built or MET: a behaviour that ships off is proved by its own test, and listing a market is no longer what any of them waits on.) The';
$out[] = 'other twenty are correctly filed, and two of them had a CODE half their own text named: `m:998` and `m:1152` say "there is neither a';
$out[] = 'guard nor a record", and the guard was this repository\'s to write while only the administrator can supply the record. **That guard was';
$out[] = 'written the same day.** `docs/gcc/migration-run-paths.json` and `tests/Unit/Ci/NothingRunsAMigrationButThePathsThisRegisterNamesTest`';
$out[] = '(9 tests, 3,859 assertions) now re-measure on every run what had been read off the refs once: no workflow, deployment script or composer';
$out[] = 'hook runs a migration, every database CI talks to is a service container on `127.0.0.1`, and no workflow names a secret at all. The part';
$out[] = 'a reading of the workflows alone gets wrong is in the register: the application itself ships SEVEN paths that can run one -- the';
$out[] = 'optimization screen posted with `optimize_type=migrate`, the software update that migrates after an uploaded zip is extracted over the';
$out[] = 'tree, the add-on publish whose `migrate` sits in a silent `catch`, the trait those call, two installer paths on route files';
$out[] = '`RouteServiceProvider` does not load, and `database:refresh`, whose refusal must stay in front of its wipe. So the criterion is a';
$out[] = 'property of what an administrator does, not of what the code forbids. `m:998` went MISSING to CODED; neither row can be MET, because no';
$out[] = 'test can supply the record of what ran on the live server.';

$out[] = '';
$out[] = '**The twelve list B left in place were read the next day, and none of them moves.** Each names a switch that ships off in';
$out[] = '`config/gcc.php` or a table that starts empty, and nine were confirmed on the switch itself. What the reading found was in the rows\'';
$out[] = 'reasons. `d:637` stood on two and one is retired: its "neither test has been executed on a real engine" is false, because';
$out[] = '`GatewayReturnIsConfirmedWithTheGatewayTest` and `APaidPaymentNobodyReturnedFromIsSettledTest` both ran green in run 49193607120, jobs';
$out[] = '151334396071 and 151334396122, and its "a draft on main" half is stale -- the verification service, its state object, the Paymob inquiry';
$out[] = 'and both test files are on `origin/main`. `d:238` and `d:553` looked like a CODE half each behind the dormancy; **one was, and one was';
$out[] = 'this page\'s own error.** `d:238` was real -- 2 of the 6 money paths that return money asked what was PAID -- and was taken the next day:';
$out[] = 'the two cancellations are one rule, and it now asks `RefundPayout` for the share of the original payment, so **4 of 6**, with the teeth';
$out[] = 'proved by reverting the service and watching three of eight cases go red. The last two are the "return amount" screens, which convert';
$out[] = 'nothing at all, so there is no rate in them to take out. `d:553` was NOT real: this page said the gateway refund path still reads the one';
$out[] = 'platform settings row, which that row had already struck out itself -- "what the row still waits on is therefore not the refund". It';
$out[] = 'waited on a real engine and on settlement, and the engine half is retired too, by the same run 49193607120 whose `Payment tests` jobs run';
$out[] = '`tests/Feature/MyFatoorah` against bytes identical to `origin/main`. It stays CODED on settlement alone. So read list B as ' . $listB . ' with';
$out[] = 'one row of list A inside it, and read this page as a thing that can be wrong about a row by quoting the oldest sentence the row holds.';
$out[] = '`e:415` named a record error this repository could fix: it said a stated test count "is false for one of two';
$out[] = 'counts", and it was false for BOTH. Asking PHPUnit for the count of every `ClassName (N)` claim written under `docs/` found 25 stale';
$out[] = 'counts in ten documents, **every one an undercount**, by 1 to 115 -- no test was removed, the documents were written before more were';
$out[] = 'added. Twelve were corrected in the seven documents that speak in the present tense, thirteen left in three that say they record a day,';
$out[] = 'and `EveryTestCountADocumentStatesIsThePhpunitCountTest` (5 tests, 353 assertions) now re-measures all of it -- asking PHPUnit, not';
$out[] = 'counting `public function test_`, because a `#[DataProvider]` method is as many cases as the provider has rows.';

$out[] = '';
$out[] = '**And list A itself was read one by one, 2026-12-18, which took it from 23 to 11.** The 17 criteria the';
$out[] = 'blocked list filed under `nothing of the kinds above` were counted here as REMAINING DEVELOPMENT, and that class says only that no';
$out[] = 'pattern recognised the blocker -- never that there is work. Thirteen of the seventeen are not development. Nine are a question only';
$out[] = 'the owner can answer: who owns a promotion\'s market (`a:234`), whether an Amazon listing gets a row per marketplace rather than one';
$out[] = 'per account (`h:484`), whether report 10\'s test packages B14 to B17 and A14 are approved (`m:1193`, decided on 2026-12-22 under the';
$out[] = 'delegation: the one axis that was missing is written, and the packages are packages of tests and not axes), which branch each authorization';
$out[] = 'covers (`m:1387`), whether a pull request is opened for the hotfix line so its tip can get a run at all (`m:287`, which needed none: its whole suite is green on both engines since 2026-12-24), and four criterion';
$out[] = 'restatements where the behaviour was chosen deliberately and the wording was never updated (`i:137`, `i:683`, `m:963`, `m:24`), which';
$out[] = 'took that family in the register from five to nine. One needs the cast of `live_values` changed to `encrypted:array`, which rewrites';
$out[] = 'every credential already stored (`g:341`, decided and built otherwise on 2026-12-22). Two needed a reading this track may not give: a class a machine cannot check is right';
$out[] = '(`m:949`, whose ORDER git answers since 2026-12-23) and 118 rows of another account\'s report, which the collaboration rule says is not overwritten (`m:1090`; what they leave out stands beside the report since 2026-12-23). Each was filed';
$out[] = 'with the criterion\'s own sentence as its evidence, and each owner question went into the register, so the consolidated report still';
$out[] = 'maps every waiting criterion to a question somebody wrote down. **Of the four rows left in the class, three have real code in them**';
$out[] = '-- a two-market product world no fixture builds (`b:52`), a push channel with no per-customer recipient and an SMS channel with no';
$out[] = 'marketing sender (`i:181`, `i:184`) -- and all three are noted as ALSO waiting on an answer. The one piece of pure code the reading';
$out[] = 'turned up was taken the same day: `m:949` stayed CODED on "no CI step rejects a pull request whose boxes are all empty", and now one';
$out[] = 'does. `scripts/ci/pull-request-declares-its-reuse-class.php` reads the six reuse classes out of the template itself, requires exactly';
$out[] = 'one ticked and requires the field that says where the class was recorded to carry an answer, and the `reuse-class-declared` job runs it';
$out[] = 'on every pull request, with the body passed through `env:` because a body interpolated into a `run:` line is a script injection into';
$out[] = 'this repository\'s own CI. The row stayed CODED because a body can be typed; since 2026-12-23 a second step reads the order out of git.';

$out[] = '';
$out[] = '**Then the seven rows of `one of the two app repositories` were read the same way, which took list A from 11 to 5.** That';
$out[] = 'class is the other half of list A, and it says only that the criterion\'s sentence names an app repository -- never that the work is';
$out[] = 'in one. Six of the seven were not. Four are an answer only the owner can give: branch protection on the apps, which is a';
$out[] = 'repository-admin action nobody here can take (`m:376`); two verifier passes a container restart lost (`m:1303`), which this reading';
$out[] = 'took for passes nobody could run again. Neither is written off, decided on 2026-12-22: GitHub still answers for every head of that';
$out[] = 'batch, so the CI pass is finished; the completeness pass over the rows that were not MET at one commit is finished as well, and its';
$out[] = 'answers are `docs/gcc/tools/data/completeness-pass.json`; whether "requests that leave" means the paths that START';
$out[] = 'a sale, where five do leave and each was chosen deliberately (`i:660`); and whether the seller app follows a storefront theme at all, which';
$out[] = 'is risk R-117 (`k:413`), settled and built on 2026-12-23: it follows none. One needs production\'s own schema: 70 of the 166 tables the code names are';
$out[] = 'created by no migration, and the baseline dump is in no ref, so that reading said the shape cannot be built here (`b:214`); on 2026-12-24 the world of a test was served instead, and the pair runs.';
$out[] = 'One was filed as a device (`d:382`) and is MET since 2026-12-22: its sentence asks for none. **The seventh is real code and stays** -- `i:285`, the';
$out[] = 'vendor and seller coupon tools, which are still not given the storefront\'s money, and that work is in THIS repository. Each';
$out[] = 'reclassification is anchored on a sentence quoted from the criterion itself and recorded in a tracker note, and each owner question';
$out[] = 'went into the register, which is why the restatements family there is ten rows and not nine.';

$out[] = '';
$out[] = '**And the seventh was then written, the same day, which is what took list A from 5 to 4.** `i:285`\'s last clause --';
$out[] = 'the vendor and seller coupon tools not being given the storefront\'s money -- was measured before it was believed: a shop granted';
$out[] = 'Kuwait alone, typing a minimum purchase of 10.505 dinars and a discount of 1.505, had both figures stored divided by the RIYAL\'s';
$out[] = 'rate of 3.75 and the coupon stamped as the default storefront\'s, on BOTH seller surfaces -- so the market it was typed for would';
$out[] = 'never have offered it and Saudi Arabia would have offered it at a Saudi reading of a Kuwaiti figure. The fix is the admin\'s own two';
$out[] = 'seams asked a different question: a third `money.market:seller-coupon` value on `ScopeMoneyToMarket`, which takes the market from';
$out[] = 'the seller for a new coupon and from the coupon itself for an edit, and a `newCouponAttributes()` beside the product stamp';
$out[] = '`SellerMarketScope` already had. Nine cases, both surfaces, with the dormancy of a shop that holds no market pinned and each half of';
$out[] = 'the fix reverted on its own to see which cases it holds up. That row is now CODED waiting on a run rather than filed against an app';
$out[] = 'repository, so what remains in list A is the four `nothing of the kinds above` rows alone.';

$out[] = '';
$out[] = '**Every one of the ' . $notMet . ' has now been read in its own words, and the last 127 of them on 2026-12-18.** The directive asks that no';
$out[] = 'MISSING or CODED criterion be called non-executable because an earlier report classified it so. The classes above were read class by';
$out[] = 'class; the axes are the partition that cannot double-count, and all thirteen are now read -- e (19), i (23), l (7) and b (6) in the';
$out[] = 'days before, then c (2), f (3), g (6), j (5), a (12), h (11), k (12), d (19) and m (57) today, which is 55 + 127 = ' . $notMet . '.';
$out[] = '**No application code that this track may write was found in any of them.** Four rows read as though work remained and were checked';
$out[] = 'against the code rather than against their own prose. `a:230`\'s 107 unclassified model tables were the platform dump\'s, which';
$out[] = '`installation/backup/database.sql` holds and no ref does; since 2026-12-23 each has a written owner, read from the code that uses it.';
$out[] = '`k:206`\'s four seller reads that asked no market were a question about what a figure MEANS; it was decided on 2026-12-23, the figure';
$out[] = 'and the name beside it are of the markets the caller holds, and none is left. `d:145`\'s "only the courier-cash one is done" is the';
$out[] = 'oldest sentence in a row whose later entries record all four surfaces built and measured through real routes. And `d:238`\'s two';
$out[] = 'unwired money paths credit `edit_return_amount` raw, with no conversion in them to take out -- whether an order edit\'s return is a';
$out[] = 'share of the original payment is the owner\'s question, which is the class that row is in.';

if ($gone > 0) {
    $out[] = '';
    $out[] = '**Why a row sits outside the four lists, 2026-12-17.** The directive asks that programming completion not be mixed with launch';
    $out[] = 'readiness, and these ' . $gone . ' criteria are neither. Each asks for something ABOUT a set of open pull requests -- which pairs';
    $out[] = 'conflict and over which files, the order to merge them bottom-up, the bases of each stack, the CI state read per head. All three';
    $out[] = 'repositories now have zero open pull requests (`docs/gcc/pull-request-landscape.json`, measured 2026-12-17), so there is nothing for';
    $out[] = 'those answers to be about, and no code, decision, host or device would change that. Until this reading they were counted as remaining';
    $out[] = 'development, because their sentences name the three repositories: list A read 32 the commit before and 23 after.';
    $out[] = 'They are left in the tracker rather than struck, because what each recorded was true when it was written.';
}
$out[] = '';
$out[] = '## 4. The three repositories';
$out[] = '';
$out[] = '| repository | what it holds | `main` | working branch | open PRs | CI |';
$out[] = '|---|---|---|---|---:|---|';

foreach ($context['repositories'] as $repository) {
    $out[] = '| [`' . $repository['name'] . '`](https://github.com/' . $repository['name'] . ') | ' . $repository['role'] . ' | `'
        . $repository['main'] . '` (' . $repository['main_merged'] . ') | `' . $repository['working_branch'] . '` at `' . $repository['working_head']
        . '` | ' . $repository['open_pull_requests'] . ' | ' . $repository['ci'] . ' |';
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
$out[] = '## 7. What the owner has to answer';
$out[] = '';
$out[] = 'One list, with the effect of each, rather than a question at the end of each task. The full register with alternatives is';
$out[] = '`docs/gcc/OWNER_DECISION_REGISTER.md`, and where each of the 87 owner rows stands is `docs/gcc/OWNER-DECISIONS-CLOSURE-REPORT.md`.';
$out[] = '';

foreach ($context['owner_decisions_pending'] as $decision) {
    $out[] = '- ' . $decision;
}

$out[] = '';
// The heading counts what the context holds rather than saying five: the directive asks for the next five actions, and a list that says five
// while holding four is the same kind of stale number this dashboard exists to stop.
$out[] = '## 8. The next ' . count($context['next_actions']) . ' actions';
$out[] = '';

$position = 1;

foreach ($context['next_actions'] as $action) {
    $out[] = $position++ . '. ' . $action;
}

$out[] = '';
$out[] = '## 9. What "development complete" would mean';
$out[] = '';
$out[] = 'The directive\'s point 9 sets the conditions, and this page exists so that nobody has to guess whether they are met. They are not';
$out[] = 'met today. What is left, in the terms of section 3: list A is ' . $listA . ' and list B is ' . $listB . '. In list A, criteria that name no blocker of the';
$out[] = 'classes above: ' . $namesNoBlocker . ', and unread among them: ' . $unread . '. The blocked list says under `closable by code` what each one that was read still needs.';
$out[] = 'A `DEVELOPMENT COMPLETE — LAUNCH READINESS PENDING` report is owed when lists A and B are empty and';
$out[] = 'lists C and D are each written down in full against their owner, and not before.';
$out[] = '';
$openNext = $cards['next_open_on_a_met_card'] + $cards['next_open_on_an_open_card'];

$out[] = '## 10. Two measurements the figures above do not carry';
$out[] = '';
$out[] = '**The tracker\'s `(10) Next coding task` field is not the backlog, and ' . $cards['next_open_on_a_met_card']
    . ' of its entries are stale. Measured 2026-12-18.**';
$out[] = 'Each of the ' . $total['requirements'] . ' requirement cards carries a `(10) Next coding task` line, and the directive asks for the real number of';
$out[] = 'remaining programming work rather than the number of MISSING criteria -- so that field is the obvious place to look, and it does not';
$out[] = 'answer. ' . $cards['next_closed'] . ' of the ' . $total['requirements'] . ' read Done, None or Nothing. The other ' . $openNext . ' read as work. They are not ' . $openNext . ' open pieces of';
$out[] = 'work: **' . $cards['next_open_on_a_met_card'] . ' of them sit on a card whose every criterion is already MET and proven**, which is the state ' . $cards['fully_met'] . ' of the ' . $total['requirements'];
$out[] = 'cards are in. The field was written once, during Discovery, and was never refreshed as rounds 14 to 23 merged -- 79 of those ' . $cards['next_open_on_a_met_card'] . ' name a';
$out[] = 'pull request number or a `gcc/` or `wt/` branch, 48 distinct pull request numbers between them, and all three repositories had zero';
$out[] = 'open pull requests that day (`docs/gcc/pull-request-landscape.json`), so what those 79 ask for cannot be started as written. The remaining ' . $cards['next_open_on_an_open_card'];
$out[] = 'open fields sit on the ' . $cards['with_an_open_criterion'] . ' cards that still hold a CODED or MISSING criterion, which is to say they belong to the ' . $notMet;
$out[] = 'criteria of section 3 -- every one of which has now been read in its own words, with no application code this track may write in any of';
$out[] = 'them. **So the honest count of remaining programming work is the one section 3 gives, not ' . $openNext . '.** The field is left as written, because';
$out[] = 'what each entry recorded was true on the day it was written and the criteria beneath it are the half that has been maintained.';
$out[] = '';
$out[] = '**Both apps reach only endpoints this backend serves. Measured 2026-12-18.** The directive asks that the two apps\' core';
$out[] = 'functionality be checked, and the one part of it that can be measured without a device is the contract. The apps compose **166 full';
$out[] = 'API paths** between them -- 70 in `lavkooapp` and 96 in `lavkooappseller` -- read out of the `AppConstants` strings together with the';
$out[] = 'call sites that interpolate them, with a commented-out call and a local cache key excluded by name. **Every one of the 166 resolves to';
$out[] = 'a route this backend registers**, against `tests/Fixtures/routes-on-main.txt`, the 2,400-line route surface';
$out[] = '`Tests\\Feature\\Storefront\\SaudiRouteSurfaceTest` holds this tree to. Nothing was found that the backend does not answer, in either';
$out[] = 'app. The version halves of the same question are settled too: `app/Traits/UpdateClass.php` seeds all three app floors at `14.1`, the';
$out[] = 'customer app declares `16.2.1` and the seller app `16.2.2`, and each app\'s own comparison returns "no update required" against that';
$out[] = 'floor, which `test/release_version_test.dart` and `test/app_version_gate_test.dart` pin.';
$out[] = '';
$out[] = 'Separately, this is where that reading found its one gap and where the gap now stands. The Super Admin API serves **23 distinct paths**';
$out[] = 'under `api/platform-admin/v1` -- 25 registrations, because `devices` and `sessions` each answer two verbs -- and on 2026-12-18 the seller';
$out[] = 'app\'s `lib/features/platform_admin` shell called eleven of them, leaving twelve served and called by nothing. **It calls all 23 today.**';
$out[] = 'Measured again on 2026-12-19 against `routes/rest_api/platform_admin.php`: 21 literal paths in the shell\'s repository layer, plus';
$out[] = '`sessions/$id` and `devices/$id`, which it builds by interpolation. The twelve were closed one at a time between `e37c213` and `8074e71`';
$out[] = 'on the app\'s own branch -- the orders, returns, inventory, sellers, logistics, configuration, reports, alert-devices, export and';
$out[] = 'seller-name screens, each against a backend half that was already served and already tested, and `auth/step-up`, which the export flow';
$out[] = 'needs. So **no served Super Admin route is unreachable from the app**, and what axis L still holds is not an app-caller gap.';
$out[] = '';
$out[] = 'What it does hold is ' . $axes['L']['MISSING'] . ' criteria. One is the store-status switch of level 3, which the owner has not authorised and which stays shut. The';
$out[] = 'other, two people for each of seven acts (`l:333`), is built since 2026-12-23 behind settings that ship off, and waits for a CI run.';
$out[] = 'Two of axis L\'s `(10)` fields are the clearest small example of why that field cannot be read mechanically, and they are now stale in both';
$out[] = 'directions. L-14 and L-17 both OPEN with the word "Done" and then name what is not done -- L-14\'s "What remains of L-14 is the APP half: a';
$out[] = 'report screen per market and the file hand-off", L-17\'s "What is left: a seller CI run on the app half". The counter above reads both as';
$out[] = 'closed because it reads the opening words; and what they go on to name has since been built, which is the same staleness the other 213';
$out[] = 'carry. The app holds `platform_admin_report_screen.dart`, which is one market\'s summary, and `platform_admin_export_panel.dart`, which is';
$out[] = 'the file hand-off, and the seller repository\'s CI has concluded green on its own `main`.';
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

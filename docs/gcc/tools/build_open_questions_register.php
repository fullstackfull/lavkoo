<?php

/**
 * Builds `docs/gcc/OPEN_QUESTIONS.md`: ONE register of every open question put to the owner, with its status, its answer where one was
 * given, the file that gives it, and which pull request names each P0 of the gap register (M2-09).
 *
 * Why generated and not written: the questions live in five lists in three numbering schemes -- Q-01..Q-46 and Q-47..Q-50 in the
 * discovery-02 follow-up, the same Q numbers again in discovery-01's report 11, D-01..D-10 in that follow-up's decision pack, and the
 * R- ids of the gap register -- and a hand-merged sixth list would be stale the day after it was written and would then disagree with the
 * five. This reads them where they are, every time it runs, and writes nothing but the register.
 *
 * Read-only on everything except the register itself. `tests/Unit/Ci/OpenQuestionsRegisterIsCurrentTest` runs it and fails when the file
 * in the tree is not what it produces, so the register cannot drift from the lists it is made of.
 *
 * Usage: php docs/gcc/tools/build_open_questions_register.php [--check]
 *   --check  print nothing, write nothing, exit 1 when the committed register differs from what this would write
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';
const REGISTER = 'docs/gcc/OPEN_QUESTIONS.md';
const QUESTIONS = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md';
const GAP_REGISTER = 'docs/gcc/audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md';
const PR_LEDGER = 'docs/gcc/PR_LEDGER.md';

/**
 * The bridge between the two numbering schemes. The questions here are Q-/D-/R- ids; a decision taken under the owner's delegation is
 * recorded in DECISIONS.md under a heading that names the CRITERION it changes, so no string match can tell that one answers the other.
 * This file says which does, and how much of it -- a judgement, declared once and then read mechanically.
 */
const ANSWERING_DECISIONS = 'docs/gcc/tools/data/which-decisions-answer-which-questions.json';

/** Files that may carry an owner's answer. The audits are the QUESTIONS; an answer is recorded in the live documents. */
const ANSWER_SOURCES = [
    'docs/gcc/DECISIONS.md',
    'docs/gcc/DEFERRED_RISKS.md',
    'docs/gcc/EXECUTION_STATE.md',
    'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md',
    'docs/gcc/tracker/owner-decisions.md',
    'docs/gcc/PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md',
    'docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md',
    'docs/gcc/PHASE0-D01B-LIMITED-AUTHORIZATION.md',
    'docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md',
    'docs/gcc/OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md',
];

/** A line that mentions an id AND one of these is an answer to it, not another statement of the question. */
const ANSWER_MARKERS = ['APPROVED', 'ANSWERED', 'DEFERRED', 'ACCEPTED', 'option A', 'option B', 'Option A', 'Option B', 'موافق', 'مؤجل', 'الخيار'];

function read(string $path): string
{
    $full = REPOSITORY_ROOT . '/' . $path;

    if (!is_file($full)) {
        fwrite(STDERR, "missing source: {$path}\n");
        exit(2);
    }

    return (string) file_get_contents($full);
}

/** Every `| Q-07 | text | P0 | ...` row of the follow-up's two tables, keyed by id: the id, its grade and its short text. */
function questions(): array
{
    $rows = [];

    foreach (explode("\n", read(QUESTIONS)) as $line) {
        if (preg_match('/^\|\s*(Q-\d{2})\s*\|\s*(.+?)\s*\|\s*(P[012]|INFO)\s*\|/u', $line, $found) !== 1) {
            continue;
        }

        $rows[$found[1]] ??= ['id' => $found[1], 'text' => cell($found[2]), 'grade' => $found[3]];
    }

    ksort($rows);

    return $rows;
}

/** The ten decisions of the follow-up's OWNER_DECISION_PACK, keyed by id. */
function decisions(): array
{
    $rows = [];

    // The pack writes a decision as a heading and its options beneath it, not as a table row.
    foreach (explode("\n", read(QUESTIONS)) as $line) {
        if (preg_match('/^#{2,4}\s*\*{0,2}(D-\d{2})\*{0,2}\s*[—–-]\s*(.+?)\s*$/u', $line, $found) !== 1) {
            continue;
        }

        $rows[$found[1]] ??= ['id' => $found[1], 'text' => cell($found[2])];
    }

    ksort($rows);

    return $rows;
}

/** The P0 rows of the gap register, keyed by R- id, with the category each was filed under. */
function p0Risks(): array
{
    $rows = [];
    $category = '';

    foreach (explode("\n", read(GAP_REGISTER)) as $line) {
        if (preg_match('/^###\s*3\.\d+\s+([a-z-]+)/u', $line, $heading) === 1) {
            $category = $heading[1];
        }

        if (preg_match('/^\|\s*\*{0,2}(R-\d{3})\*{0,2}\s*\|(.+)$/u', $line, $found) !== 1) {
            continue;
        }

        if (!preg_match('/\|\s*\*{0,2}P0\*{0,2}\s*\|/u', $found[2])) {
            continue;
        }

        $cells = array_map('cell', explode('|', trim($found[2], "| \t")));
        $rows[$found[1]] ??= [
            'id' => $found[1],
            'category' => $category !== '' ? $category : ($cells[0] ?? ''),
            'text' => $cells[1] ?? ($cells[0] ?? ''),
        ];
    }

    ksort($rows);

    return $rows;
}

/**
 * What a decision recorded against a CRITERION says about this question, or null when the map claims none.
 *
 * The map is a judgement and this is not: a row counts only while EVERY record it names is still a heading of `DECISIONS.md`. So a
 * record that is renamed or removed stops answering the question here rather than leaving a claim nothing backs.
 *
 * @return array{extent: string, records: array<int, string>}|null
 */
function decisionAnswering(string $id): ?array
{
    static $map = null;
    static $decisionsDocument = null;

    if ($map === null) {
        $path = REPOSITORY_ROOT . '/' . ANSWERING_DECISIONS;
        $map = is_file($path) ? (array) json_decode((string) file_get_contents($path), true)['answers'] ?? [] : [];
        $decisionsDocument = (string) @file_get_contents(REPOSITORY_ROOT . '/docs/gcc/DECISIONS.md');
    }

    if (!isset($map[$id]['records']) || $map[$id]['records'] === []) {
        return null;
    }

    foreach ((array) $map[$id]['records'] as $record) {
        if (!str_contains((string) $decisionsDocument, '### ' . $record)) {
            return null;
        }
    }

    return ['extent' => (string) ($map[$id]['extent'] ?? 'part'), 'records' => (array) $map[$id]['records']];
}

/** The first line of a live document that answers [$id], as `path:line`, or null while nobody has answered it. */
function answerOf(string $id): ?string
{
    foreach (ANSWER_SOURCES as $path) {
        if (!is_file(REPOSITORY_ROOT . '/' . $path)) {
            continue;
        }

        foreach (explode("\n", (string) file_get_contents(REPOSITORY_ROOT . '/' . $path)) as $number => $line) {
            if (!str_contains($line, $id)) {
                continue;
            }

            foreach (ANSWER_MARKERS as $marker) {
                if (str_contains($line, $marker)) {
                    return $path . ':' . ($number + 1);
                }
            }
        }
    }

    return null;
}

/** The pull requests whose ledger row names [$id], as a comma-separated list, or null when none does. */
function pullRequestsNaming(string $id, string $ledger): ?string
{
    $numbers = [];

    foreach (explode("\n", $ledger) as $line) {
        if (!str_contains($line, $id)) {
            continue;
        }

        if (preg_match('/^\|\s*\[(\d+)\]/u', $line, $found) === 1) {
            $numbers[] = $found[1];
        }
    }

    return $numbers === [] ? null : implode(', ', array_unique($numbers));
}

/** The axes whose tracker file names [$id], as a comma-separated list of letters, or null when none does. */
function axesNaming(string $id): ?string
{
    $axes = [];

    foreach (glob(REPOSITORY_ROOT . '/docs/gcc/tracker/axis-*.md') ?: [] as $path) {
        if (preg_match('/axis-([a-z])-/', basename($path), $found) !== 1) {
            continue;
        }

        if (str_contains((string) file_get_contents($path), $id)) {
            $axes[] = strtoupper($found[1]);
        }
    }

    sort($axes);

    return $axes === [] ? null : implode(', ', $axes);
}

/** A table cell: no pipes, no newlines, and short enough that the register stays readable. */
function cell(string $text, int $longest = 200): string
{
    $text = trim(preg_replace('/\s+/u', ' ', str_replace('|', '/', $text)) ?? '');

    return mb_strlen($text) > $longest ? mb_substr($text, 0, $longest - 1) . '…' : $text;
}

$questions = questions();
$decisions = decisions();
$risks = p0Risks();
$ledger = read(PR_LEDGER);

$open = 0;
$answered = 0;
$partly = 0;
$questionRows = '';

foreach ($questions + $decisions as $row) {
    $source = answerOf($row['id']);
    $byDecision = $source === null ? decisionAnswering($row['id']) : null;

    if ($source !== null) {
        $answered++;
        $status = 'ANSWERED';
        $where = '`' . $source . '`';
    } elseif ($byDecision !== null && $byDecision['extent'] === 'whole') {
        $answered++;
        $status = 'ANSWERED';
        $where = '`docs/gcc/DECISIONS.md` — ' . implode('; ', $byDecision['records']);
    } elseif ($byDecision !== null) {
        $partly++;
        $status = '**PART**';
        $where = '`docs/gcc/DECISIONS.md` — ' . implode('; ', $byDecision['records']);
    } else {
        $open++;
        $status = '**OPEN**';
        $where = '—';
    }

    $questionRows .= sprintf("| %s | %s | %s | %s | %s |\n", $row['id'], $row['grade'] ?? '—', $row['text'], $status, $where);
}

$riskRows = '';
$named = 0;

foreach ($risks as $row) {
    $pulls = pullRequestsNaming($row['id'], $ledger);
    $pulls === null ?: $named++;
    $axes = axesNaming($row['id']);
    $riskRows .= sprintf(
        "| %s | %s | %s | %s | %s |\n",
        $row['id'],
        $row['category'],
        $row['text'],
        $pulls === null ? '**none names it**' : $pulls,
        $axes === null ? '—' : $axes,
    );
}

$register = <<<MARKDOWN
# LAVKOO GCC — the open questions, in one register

**Generated by `docs/gcc/tools/build_open_questions_register.php`. Do not edit by hand: the next run overwrites it, and
`tests/Unit/Ci/OpenQuestionsRegisterIsCurrentTest` fails while the committed file is not what the tool produces.**

The questions put to the owner were in five lists in three numbering schemes, so nobody could say what is still open. This reads those
lists where they live and states, for each id, whether an answer is recorded in a live document and which document gives it. It decides
nothing: an id is ANSWERED here only because a file in this tree says so, and the file is named so the answer can be read rather than
trusted.

- **Questions and decisions:** %d, of which **%d are OPEN**, **%d are answered in PART** by a decision recorded against a criterion, and
  **%d have a recorded answer** against their own id.
- **PART** is not a softer OPEN. It names the question's own id beside the decision record that settles some of it, and the map that
  joins the two says in writing what is settled and what is not:
  [`which-decisions-answer-which-questions.json`](tools/data/which-decisions-answer-which-questions.json). A decision recorded under the
  owner's delegation is headed by the CRITERION it changes, not by a Q- id, so without that map this register reported every one of them
  as nothing at all.
- **P0 entries of the gap register:** %d, of which **%d are named by at least one pull request** in [`PR_LEDGER.md`](PR_LEDGER.md).
- Sources: [`04-owner-questions-q01-q50.md`](audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md) (Q-01..Q-50 and
  the D-01..D-10 decision pack), [`05-gap-risk-register.md`](audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md) (the R- ids and
  their grades), and, for answers, %s.
- An id with no recorded answer is not a dormant one: it blocks whatever its own row in the source list says it blocks. This register
  deliberately does not repeat that column, so that the phase an id blocks is read from the list that owns it.

## 1. Questions and decisions

| id | grade | question (short, as the source states it) | status | the file that answers it |
|---|---|---|---|---|
%s
## 2. The P0 entries, and the pull request that names each

A pull request "names" an entry when its row of the ledger carries that id. **none names it** is a statement about the ledger and not
about the work: an entry may well be closed by code whose pull request does not cite the id, and the id is then still unmapped, which is
exactly what this column is for.

| id | category | entry (short, as the register states it) | pull request | tracker axes naming it |
|---|---|---|---|---|
%s
MARKDOWN;

$register = sprintf(
    $register,
    count($questions) + count($decisions),
    $open,
    $partly,
    $answered,
    count($risks),
    $named,
    '`' . implode('`, `', ANSWER_SOURCES) . '`',
    $questionRows,
    $riskRows,
);

$path = REPOSITORY_ROOT . '/' . REGISTER;

if (in_array('--check', $argv, true)) {
    $committed = is_file($path) ? (string) file_get_contents($path) : '';

    if ($committed === $register) {
        echo "the register is current\n";
        exit(0);
    }

    fwrite(STDERR, "the register is NOT what this tool produces; run it without --check\n");
    exit(1);
}

file_put_contents($path, $register);

printf(
    "wrote %s: %d questions and decisions (%d open, %d answered in part), %d P0 entries (%d named by a pull request)\n",
    REGISTER,
    count($questions) + count($decisions),
    $open,
    $partly,
    count($risks),
    $named,
);

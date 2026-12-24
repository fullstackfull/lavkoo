<?php

declare(strict_types=1);

/**
 * Builds `docs/gcc/OPEN_QUESTIONS.md`: ONE register of every open question put to the owner, with its status, the record that answers it and
 * what stays open, and of the 29 P0 entries of the gap register with what closed each and what has not (M2-09, criterion `m:1259`).
 *
 * Why generated and not written: the questions live in five lists in three numbering schemes -- Q-01..Q-46 and Q-47..Q-50 in the
 * discovery-02 follow-up, the same Q numbers again in discovery-01's report 11, D-01..D-10 in that follow-up's decision pack, and the
 * R- ids of the gap register -- and a hand-merged sixth list would be stale the day after it was written and would then disagree with the
 * five. This reads them where they are, every time it runs, and writes nothing but the register.
 *
 * WHAT IS JUDGED AND WHAT IS READ. Two things no string match can tell are written once, by a person, in a data file: which record answers
 * which question, and which acceptance criteria an entry of the gap register stands or falls with. Everything else is read each time: the
 * line a record stands on, the mark a criterion carries today, and what the source list itself says of each question in its column "settled
 * by GCC-07..GCC-20?". So a judgement never carries a status of its own, and a mark that moves moves the register with it.
 *
 * WHAT IT REFUSES, exit 1 and nothing written, every reason at once:
 *   - a question the source list calls settled, or a live line that names an id beside a word of approval, while the map is silent on it;
 *   - a record that is not ONE line of its document, or a document that is a question paper and not a record;
 *   - a P0 entry with no judgement, or a judgement whose criterion opens no line of its axis, whose quoted words are not on one line, whose
 *     pull request is connected to none of its criteria, or that waits on a question which has been answered;
 *   - a P0 entry with nothing left open whose own row names a security id the public triage still carries as OPEN.
 *
 * Read-only on everything except the register itself. `tests/Unit/Ci/OpenQuestionsRegisterIsCurrentTest` runs it and fails when the file
 * in the tree is not what it produces, so the register cannot drift from the lists it is made of.
 *
 * Usage: php docs/gcc/tools/build_open_questions_register.php [--check] [--answers=<file>] [--closers=<file>]
 *   --check           print nothing, write nothing, exit 1 when the committed register differs from what this would write
 *   --answers=<file>  read this map of the records instead of the committed one, which is how the guard proves what is refused
 *   --closers=<file>  the same, for the judgements about the P0 entries
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';
const REGISTER = 'docs/gcc/OPEN_QUESTIONS.md';
const QUESTIONS = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md';
const GAP_REGISTER = 'docs/gcc/audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md';
const SECURITY_TRIAGE = 'docs/gcc/audits/2026-11-12-1240-discovery-02-followup/01-security-triage-public.md';
const PR_LEDGER = 'docs/gcc/PR_LEDGER.md';
const DECISIONS = 'docs/gcc/DECISIONS.md';

/**
 * The bridge between the numbering schemes. The questions here are Q-/D- ids; a decision is recorded under what it decides, so no string
 * match can tell that one answers the other. This file says which does, and how much of it -- a judgement, declared once and read
 * mechanically.
 */
const ANSWERING_RECORDS = 'docs/gcc/tools/data/which-decisions-answer-which-questions.json';

/** Which criteria, pull requests and dated records each P0 entry of the gap register stands or falls with. */
const CLOSERS = 'docs/gcc/tools/data/what-closed-each-p0-entry.json';

/** The documents that may carry an owner's answer. The audits are the QUESTIONS; an answer is recorded in the live documents. */
const ANSWER_SOURCES = [
    DECISIONS,
    'docs/gcc/DEFERRED_RISKS.md',
    'docs/gcc/EXECUTION_STATE.md',
    'docs/gcc/OWNER_DECISIONS_AR.md',
    'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md',
    'docs/gcc/tracker/owner-decisions.md',
    'docs/gcc/PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md',
    'docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md',
    'docs/gcc/PHASE0-D01B-LIMITED-AUTHORIZATION.md',
    'docs/gcc/OPEN-VENDOR-LEDGER-REFERENCE-ID-TYPE.md',
    'docs/gcc/OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md',
];

/** A line that names an id beside one of these looks like an answer to it, so somebody has to say in the map whether it is one. */
const ANSWER_MARKERS = ['APPROVED', 'ANSWERED', 'DEFERRED', 'ACCEPTED', 'option A', 'option B', 'Option A', 'Option B', 'موافق', 'مؤجل', 'الخيار'];

/** How the source list writes, in its own column, whether the approved decisions settle a question. */
const SETTLED_BY_THE_SOURCE = ['نعم' => 'yes', 'جزئي' => 'in part', 'لا' => 'no'];

/** What the register prints for each extent the map may declare, and for a question it is silent on. */
const STATUS = ['whole' => 'ANSWERED', 'part' => '**PART**', 'deferred' => 'DEFERRED', 'none' => '**OPEN**'];

/** A criterion of the tracker: its mark, then its words. */
const CRITERION = '/^\s*- \[([A-Z\/]+)\] (.+)$/u';

/** The marks under which a criterion has not closed anything yet. */
const NOT_PROVED = ['CODED', 'MISSING'];

function read(string $path): string
{
    $full = str_starts_with($path, '/') ? $path : REPOSITORY_ROOT . '/' . $path;

    if (!is_file($full)) {
        fwrite(STDERR, "missing source: {$path}\n");
        exit(2);
    }

    return (string) file_get_contents($full);
}

/** @return array<int, string> the lines of a document, numbered from one as a citation numbers them */
function linesOf(string $path): array
{
    static $lines = [];

    if (!isset($lines[$path])) {
        $read = explode("\n", read($path));
        $lines[$path] = array_combine(range(1, count($read)), $read);
    }

    return $lines[$path];
}

/**
 * Every reason not to write the register, gathered so that a reader corrects them all at once.
 *
 * @return list<string>
 */
function refusals(?string $why = null): array
{
    static $reasons = [];

    if ($why !== null) {
        $reasons[] = $why;
    }

    return $reasons;
}

function option(string $name, string $default): string
{
    foreach (array_slice($GLOBALS['argv'], 1) as $argument) {
        if (str_starts_with($argument, "--{$name}=")) {
            return substr($argument, strlen($name) + 3);
        }
    }

    return $default;
}

/** @return array<string, mixed> */
function judgements(string $path, string $key): array
{
    $decoded = json_decode(read($path), true);

    if (!is_array($decoded) || !is_array($decoded[$key] ?? null)) {
        fwrite(STDERR, "{$path} holds no readable `{$key}`\n");
        exit(2);
    }

    return $decoded[$key];
}

/** @return list<string> */
function cellsOf(string $line): array
{
    return array_map('cell', explode('|', trim($line, "| \t")));
}

/** A table cell: no pipes and no newlines, cut only where the register prints a source's own long text. */
function cell(string $text, int $longest = PHP_INT_MAX): string
{
    $text = trim(preg_replace('/\s+/u', ' ', str_replace('|', '/', $text)) ?? '');

    return mb_strlen($text) > $longest ? mb_substr($text, 0, $longest - 1) . '…' : $text;
}

/** Every `| Q-07 | text | P0 | ... | settled? | ...` row of the follow-up's two tables, keyed by id. */
function questions(): array
{
    $rows = [];

    foreach (linesOf(QUESTIONS) as $line) {
        if (preg_match('/^\|\s*(Q-\d{2})\s*\|\s*(.+?)\s*\|\s*(P[012]|INFO)\s*\|/u', $line, $found) !== 1) {
            continue;
        }

        $rows[$found[1]] ??= [
            'id' => $found[1],
            'text' => cell($found[2], 200),
            'grade' => $found[3],
            'settled' => whatTheSourceSays($found[1], cellsOf($line)[4] ?? ''),
        ];
    }

    ksort($rows);

    return $rows;
}

/** The source list's own answer to "do the approved decisions settle it", which it opens each cell of that column with. */
function whatTheSourceSays(string $id, string $column): string
{
    foreach (SETTLED_BY_THE_SOURCE as $word => $settled) {
        if (str_starts_with($column, $word)) {
            return $settled;
        }
    }

    refusals("{$id}: the source list's own column says neither yes, in part nor no: \"{$column}\"");

    return '—';
}

/** The ten decisions of the follow-up's OWNER_DECISION_PACK, keyed by id. The pack writes one as a heading, and has no column for it. */
function decisions(): array
{
    $rows = [];

    foreach (linesOf(QUESTIONS) as $line) {
        if (preg_match('/^#{2,4}\s*\*{0,2}(D-\d{2})\*{0,2}\s*[—–-]\s*(.+?)\s*$/u', $line, $found) === 1) {
            $rows[$found[1]] ??= ['id' => $found[1], 'text' => cell($found[2], 200), 'grade' => '—', 'settled' => '—'];
        }
    }

    ksort($rows);

    return $rows;
}

/** A line as a reader would quote it: no heading mark, bullet, number or table pipe in front, no emphasis and no backticks inside. */
function asQuoted(string $line): string
{
    return trim(preg_replace('/^[#>\-|\s]*(?:\d+\.\s+)?/u', '', str_replace(['*', '`'], '', $line)) ?? '');
}

/** Where quoted words stand, as `path:line`. They stand on ONE line, or a reader cannot tell which is meant. */
function placeOf(string $document, string $words, string $for, bool $opening = false): string
{
    $holding = array_filter(
        linesOf($document),
        static fn (string $line): bool => $opening ? str_starts_with(asQuoted($line), asQuoted($words)) : str_contains($line, $words),
    );

    if (count($holding) !== 1) {
        refusals(sprintf('%s: "%s" is on %d lines of %s, and a record is one line a reader can open', $for, $words, count($holding), $document));
    }

    return $document . ':' . (array_key_first($holding) ?? '?');
}

/** Where a record of the map stands: a string opens one line of DECISIONS.md, and an object quotes one line of another live document. */
function placeOfTheRecord(string|array $record, string $for): string
{
    if (is_string($record)) {
        return placeOf(document: DECISIONS, words: $record, for: $for, opening: true);
    }

    if (!in_array($record['document'], ANSWER_SOURCES, true)) {
        refusals("{$for}: {$record['document']} is not a document an answer is recorded in");
    }

    return placeOf(document: $record['document'], words: $record['words'], for: $for);
}

/** The live lines that name an id beside a word of approval, as `path:line`, for an id the map is silent on. */
function linesThatLookLikeAnAnswerTo(string $id): array
{
    $found = [];

    foreach (ANSWER_SOURCES as $path) {
        foreach (linesOf($path) as $number => $line) {
            if (str_contains($line, $id) && array_filter(ANSWER_MARKERS, static fn (string $marker): bool => str_contains($line, $marker)) !== []) {
                $found[] = "{$path}:{$number}";
            }
        }
    }

    return $found;
}

/** The map may be silent on a question only while nothing else says that somebody answered it. */
function refuseSilenceAbout(string $id, string $settled): void
{
    if (in_array($settled, ['yes', 'in part'], true)) {
        refusals("{$id}: the source list says it is settled ({$settled}) and the map names no record for it");
    }

    foreach (linesThatLookLikeAnAnswerTo($id) as $place) {
        refusals("{$id}: {$place} reads like an answer to it and the map is silent; say there what it answers");
    }
}

/**
 * Every question and decision with its status, the lines that answer it and what stays open.
 *
 * @return array<string, array<string, string>>
 */
function answered(array $questions, array $answers): array
{
    foreach (array_diff(array_keys($answers), array_keys($questions)) as $unknown) {
        refusals("the map answers {$unknown}, which is no id of the source lists");
    }

    foreach ($questions as $id => $question) {
        $answer = $answers[$id] ?? null;
        $extent = $answer['extent'] ?? 'none';

        if ($answer === null) {
            refuseSilenceAbout($id, $question['settled']);
        } elseif (!isset(STATUS[$extent]) || $extent === 'none') {
            refusals("{$id}: \"{$extent}\" is not an extent an answer can have");
        }

        $places = array_map(static fn (string|array $record): string => '`' . placeOfTheRecord($record, $id) . '`', $answer['records'] ?? []);
        $questions[$id] += [
            'extent' => $extent,
            'status' => STATUS[$extent] ?? '?',
            'answer' => cell($answer['what_is_answered'] ?? '—'),
            'where' => $places === [] ? '—' : implode(', ', $places),
            'open' => cell($answer['what_is_still_open'] ?? ($extent === 'none' ? 'the whole question' : '—')),
        ];
    }

    return $questions;
}

/** The P0 entries of the gap register, keyed by id, in the words of the short list the register itself opens with. */
function p0Entries(): array
{
    $entries = [];
    $graded = [];
    $namedSecurityIds = [];

    foreach (linesOf(GAP_REGISTER) as $line) {
        if (preg_match('/^\|\s*\*{0,2}(R-\d{3})\*{0,2}\s*\|/u', $line, $found) !== 1) {
            continue;
        }

        $cells = cellsOf($line);
        // The short list has five columns and no grade, because every row of it is P0; the register below it has ten and says so in the third.
        if (count($cells) === 5) {
            $entries[$found[1]] = ['id' => $found[1], 'category' => $cells[1], 'text' => $cells[2]];
        } elseif (trim($cells[2] ?? '', '*') === 'P0') {
            $graded[] = $found[1];
            preg_match_all('/SEC-E\d{2}-\d{2}/', $line, $ids);
            $namedSecurityIds[$found[1]] = array_values(array_unique($ids[0]));
        }
    }

    ksort($entries);
    sort($graded);

    if (array_keys($entries) !== $graded) {
        refusals('the gap register opens with a short list of P0 entries that is not the list it grades P0 below');
    }

    foreach ($entries as $id => $entry) {
        $entries[$id]['security_ids'] = $namedSecurityIds[$id] ?? [];
    }

    return $entries;
}

/** @return list<string> those of these security ids that the public triage carries as OPEN and beside no test that closed them */
function openInTheTriage(array $ids): array
{
    return array_values(array_filter(
        $ids,
        static fn (string $id): bool => preg_grep('/^\| ' . $id . ' \|.*\| OPEN \| (?!CLOSED-WITH-TEST)/', linesOf(SECURITY_TRIAGE)) !== [],
    ));
}

/** @return array<string, string> the axis letter of the tracker => its document */
function axes(): array
{
    static $axes = [];

    if ($axes === []) {
        foreach (glob(REPOSITORY_ROOT . '/docs/gcc/tracker/axis-*.md') ?: [] as $path) {
            $axes[substr(basename($path), 5, 1)] = 'docs/gcc/tracker/' . basename($path);
        }
    }

    return $axes;
}

/**
 * The criterion that opens with these words: where it is today, the mark it carries, the card it is on and its own line.
 *
 * @return array{at: string, mark: string, says: string, card: string, line: string}|null
 */
function criterion(string $axis, string $opens, string $for): ?array
{
    $document = axes()[$axis] ?? null;
    $lines = $document === null ? [] : linesOf($document);
    $found = array_filter($lines, static fn (string $line): bool => preg_match(CRITERION, $line, $row) === 1 && str_starts_with($row[2], $opens));

    if (count($found) !== 1) {
        refusals(sprintf('%s: "%s" opens %d criteria of axis %s, and it has to name one', $for, $opens, count($found), $axis));

        return null;
    }

    $number = (int) array_key_first($found);
    preg_match(CRITERION, $lines[$number], $row);

    return ['at' => "{$axis}:{$number}", 'mark' => $row[1], 'says' => cell($opens), 'card' => cardAbove($lines, $number), 'line' => $lines[$number]];
}

/** The card a criterion belongs to: the id its nearest heading opens with. */
function cardAbove(array $lines, int $number): string
{
    while ($number > 0 && preg_match('/^#{2,4} ([A-Z]\d?-V?\d+)\b/', $lines[$number], $heading) !== 1) {
        $number--;
    }

    return $heading[1] ?? '';
}

/** The row of the ledger that is this pull request's, or nothing while the ledger holds none. */
function ledgerRowOf(string $number): string
{
    foreach (linesOf(PR_LEDGER) as $line) {
        if (str_starts_with($line, "| [{$number}](")) {
            return $line;
        }
    }

    return '';
}

/**
 * A pull request as a link, once something connects it to the entry: its row of the ledger carries a card of the entry's criteria, or one of
 * those criteria cites it. The apps have no ledger here, so for theirs only the second can.
 */
function pullRequest(string $named, array $criteria, string $for): string
{
    [$repository, $number] = str_contains($named, '#') ? explode('#', $named) : ['lavkoo', $named];
    $row = $repository === 'lavkoo' ? ledgerRowOf($number) : '';

    $cites = '/(?:PRs?|#|pull\/|pull request)\s*' . $number . '\b/u';
    $connected = array_filter($criteria, static fn (array $criterion): bool => preg_match($cites, $criterion['line']) === 1
        || preg_match('/(?<![A-Z0-9])' . preg_quote($criterion['card'], '/') . '(?!\d)/', $row) === 1);

    if ($repository === 'lavkoo' && $row === '') {
        refusals("{$for}: pull request {$number} is no row of " . PR_LEDGER);
    } elseif ($connected === []) {
        refusals("{$for}: nothing connects pull request {$named} to a criterion of this entry");
    }

    return sprintf('[%s](https://github.com/fullstackfull/%s/pull/%s)', $named, $repository, $number);
}

/** What stays open and no criterion asks for: the line that says so, or the question it waits on, which must itself still be open. */
function openBesides(array $item, array $questions, string $for): string
{
    if (!isset($item['question'])) {
        return sprintf('%s (`%s`)', cell($item['what']), placeOf($item['document'], $item['words'], $for));
    }

    $question = $questions[$item['question']] ?? null;

    if ($question === null || !in_array($question['extent'], ['none', 'part'], true)) {
        refusals("{$for}: it waits on {$item['question']}, which is " . ($question === null ? 'no question of the lists' : 'answered'));
    }

    return sprintf('%s (%s)', cell($item['what']), $item['question']);
}

/**
 * Every P0 entry with its state, which is worked out and never written: OPEN while nothing closes any of it, CLOSED while nothing of it is
 * open, and PART otherwise.
 *
 * @return array<string, array<string, mixed>>
 */
function judged(array $entries, array $judgements, array $questions): array
{
    foreach (array_diff(array_keys($judgements), array_keys($entries)) as $unknown) {
        refusals("{$unknown} is judged and is no P0 entry of the gap register");
    }

    foreach ($entries as $id => $entry) {
        $judgement = $judgements[$id] ?? null;
        if ($judgement === null) {
            refusals("{$id}: nobody has said what closed it or what stays open");

            continue;
        }

        $criteria = array_values(array_filter(array_map(
            static fn (array $criterion): ?array => criterion($criterion['axis'], $criterion['opens'], $id),
            $judgement['criteria'] ?? [],
        )));
        [$met, $unmet] = provedAndNot($criteria, $id);

        $closed = [
            ...($met === [] ? [] : [implode(', ', array_map(static fn (array $criterion): string => "`{$criterion['at']}`", $met))]),
            ...array_map(
                static fn (array $item): string => sprintf('%s (`%s`)', $item['what'], placeOf($item['document'], $item['words'], $id)),
                $judgement['documents_that_close'] ?? [],
            ),
        ];
        $open = [
            ...array_map(static fn (array $criterion): string => "`{$criterion['at']}` {$criterion['mark']}", $unmet),
            ...array_map(static fn (array $item): string => openBesides($item, $questions, $id), $judgement['open_besides'] ?? []),
        ];
        $pulls = array_map(static fn (string $named): string => pullRequest($named, $criteria, $id), $judgement['pull_requests'] ?? []);

        if ($closed === [] && $open === []) {
            refusals("{$id}: its judgement names neither what closed it nor what stays open");
        } elseif ($open === [] && openInTheTriage($entry['security_ids']) !== []) {
            refusals("{$id}: it reads CLOSED, and its own row names " . implode(', ', openInTheTriage($entry['security_ids']))
                . ', which the triage carries as OPEN');
        }

        $entries[$id] += [
            'criteria' => $criteria,
            'state' => $closed === [] ? '**OPEN**' : ($open === [] ? 'CLOSED' : '**PART**'),
            'closed' => implode('; ', [...$closed, ...($pulls === [] ? [] : ['in ' . implode(', ', $pulls)])]) ?: '—',
            'open' => implode('; ', $open) ?: '—',
        ];
    }

    return $entries;
}

/** @return array{list<array<string, string>>, list<array<string, string>>} the criteria that are MET, and those that are not */
function provedAndNot(array $criteria, string $for): array
{
    foreach ($criteria as $criterion) {
        if ($criterion['mark'] !== 'MET' && !in_array($criterion['mark'], NOT_PROVED, true)) {
            refusals("{$for}: {$criterion['at']} is marked {$criterion['mark']}, and an entry cannot stand on it");
        }
    }

    return [
        array_values(array_filter($criteria, static fn (array $criterion): bool => $criterion['mark'] === 'MET')),
        array_values(array_filter($criteria, static fn (array $criterion): bool => in_array($criterion['mark'], NOT_PROVED, true))),
    ];
}

/** One row for each criterion an entry stands on, with the entries that do, in the order of the tracker. */
function rowsOfTheCriteria(array $entries): string
{
    $rows = [];

    foreach ($entries as $entry) {
        foreach ($entry['criteria'] ?? [] as $criterion) {
            $rows[$criterion['at']] ??= $criterion + ['entries' => []];
            $rows[$criterion['at']]['entries'][] = $entry['id'];
        }
    }

    ksort($rows, SORT_NATURAL);

    return implode('', array_map(
        static fn (array $row): string => sprintf("| `%s` | %s | %s | %s |\n", $row['at'], $row['mark'], $row['says'], implode(', ', $row['entries'])),
        $rows,
    ));
}

/** How many rows carry each value of a column. @return array<string, int> */
function tally(array $rows, string $column): array
{
    return array_count_values(array_column($rows, $column));
}

$questions = answered(questions() + decisions(), judgements(option('answers', ANSWERING_RECORDS), 'answers'));
$entries = judged(p0Entries(), judgements(option('closers', CLOSERS), 'entries'), $questions);

if (refusals() !== []) {
    fwrite(STDERR, "the lists and the judgements disagree, and nothing was written:\n  " . implode("\n  ", refusals()) . "\n");
    exit(1);
}

$extents = tally($questions, 'extent') + ['none' => 0, 'part' => 0, 'whole' => 0, 'deferred' => 0];
$settled = tally($questions, 'settled') + ['yes' => 0, 'in part' => 0, 'no' => 0];
$states = tally($entries, 'state') + ['**OPEN**' => 0, '**PART**' => 0, 'CLOSED' => 0];

$questionRows = implode('', array_map(static fn (array $row): string => sprintf(
    "| %s | %s | %s | %s | %s | %s | %s | %s |\n",
    $row['id'],
    $row['grade'],
    $row['text'],
    $row['settled'],
    $row['status'],
    $row['answer'],
    $row['where'],
    $row['open'],
), $questions));

$entryRows = implode('', array_map(static fn (array $row): string => sprintf(
    "| %s | %s | %s | %s | %s | %s |\n",
    $row['id'],
    $row['category'],
    $row['text'],
    $row['state'],
    $row['closed'],
    $row['open'],
), $entries));

$register = <<<MARKDOWN
# LAVKOO GCC — the open questions, in one register

**Generated by `docs/gcc/tools/build_open_questions_register.php`. Do not edit by hand: the next run overwrites it, and
`tests/Unit/Ci/OpenQuestionsRegisterIsCurrentTest` fails while the committed file is not what the tool produces.**

The questions put to the owner were in five lists in three numbering schemes, so nobody could say what is still open. This reads those
lists where they live and states, for each id, whether a live document records an answer, the line of it, and what stays open. It decides
nothing: an id is ANSWERED here only because a line of this tree says so, and the line is named so that the answer can be read rather than
trusted.

- **Questions and decisions:** %d, of which **%d are OPEN**, **%d are answered in PART**, **%d are ANSWERED** and **%d is DEFERRED** by
  the owner.
- **PART** is not a softer OPEN. Its row says what is settled and by which lines, and its last column says what they do not settle. A person
  writes both, and names the record, in one place:
  [`which-decisions-answer-which-questions.json`](tools/data/which-decisions-answer-which-questions.json).
- **DEFERRED** means that the owner answered "not now". The question is closed and the risk is not: it stays open in
  [`DEFERRED_RISKS.md`](DEFERRED_RISKS.md).
- **"Settled, says the source"** is the source list's own column of 2026-11-12, "settled by GCC-07..GCC-20?": yes for %d, in part for %d and
  no for %d. The D- decisions have no such column. A question it calls settled cannot read OPEN here without the tool refusing to run.
- **P0 entries of the gap register:** %d, of which **%d CLOSED**, **%d closed in PART** and **%d OPEN**.
- Sources: [`04-owner-questions-q01-q50.md`](audits/2026-11-12-1240-discovery-02-followup/04-owner-questions-q01-q50.md) (Q-01..Q-50 and
  the D-01..D-10 decision pack), [`05-gap-risk-register.md`](audits/2026-11-12-0115-discovery-01/05-gap-risk-register.md) (the R- ids and
  their grades), and, for answers, %s.
- An id with no recorded answer is not a dormant one: it blocks whatever its own row in the source list says it blocks. This register
  deliberately does not repeat that column, so that the phase an id blocks is read from the list that owns it.

## 1. Questions and decisions

| id | grade | question (short, as the source states it) | settled, says the source | status | the answer | the line that answers it | what stays open |
|---|---|---|---|---|---|---|---|
%s
## 2. The P0 entries, and what closed each

What an entry needs is written as the acceptance criteria it stands or falls with, in
[`what-closed-each-p0-entry.json`](tools/data/what-closed-each-p0-entry.json), and the mark of each is read from the tracker every time this
file is built: a criterion that is MET is what closed the entry, and one that is CODED or MISSING is what stays open. The pull requests are
the ones that carried the work; how each ended, and that many reached `main` inside an integration branch, is in
[`PR_LEDGER.md`](PR_LEDGER.md).

**CLOSED** is about the entry as the register of 2026-11-12 states it, in the code. Every switch behind it ships off, and nothing here says
that a market may open or that a security finding is safe.

| id | category | entry (as the register's short list states it) | state | what closed it | what stays open |
|---|---|---|---|---|---|
%s
## 3. The criteria section 2 reads

| criterion | mark today | what it says | the entries that stand on it |
|---|---|---|---|
%s
MARKDOWN;

$register = sprintf(
    $register,
    count($questions),
    $extents['none'],
    $extents['part'],
    $extents['whole'],
    $extents['deferred'],
    $settled['yes'],
    $settled['in part'],
    $settled['no'],
    count($entries),
    $states['CLOSED'],
    $states['**PART**'],
    $states['**OPEN**'],
    '`' . implode('`, `', ANSWER_SOURCES) . '`',
    $questionRows,
    $entryRows,
    rowsOfTheCriteria($entries),
);

$path = REPOSITORY_ROOT . '/' . REGISTER;

if (in_array('--check', $argv, true)) {
    if (is_file($path) && file_get_contents($path) === $register) {
        echo "the register is current\n";
        exit(0);
    }

    fwrite(STDERR, "the register is NOT what this tool produces; run it without --check\n");
    exit(1);
}

file_put_contents($path, $register);

printf(
    "wrote %s: %d questions and decisions (%d open, %d in part, %d answered, %d deferred), %d P0 entries (%d closed, %d in part, %d open)\n",
    REGISTER,
    count($questions),
    $extents['none'],
    $extents['part'],
    $extents['whole'],
    $extents['deferred'],
    count($entries),
    $states['CLOSED'],
    $states['**PART**'],
    $states['**OPEN**'],
);

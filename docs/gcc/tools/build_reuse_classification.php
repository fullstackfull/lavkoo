<?php

declare(strict_types=1);

/**
 * Builds `docs/gcc/REUSE_CLASSIFICATION_REGISTER.md`: every row of the feature list, the one of the six reuse classes it carries, and
 * where that class was recorded (criterion `m:427`).
 *
 * WHICH LIST IS THE FEATURE LIST. The reuse matrix of Discovery-01's report 04, with the rows of the annexes E01 to E23 it condenses. It is
 * the list the owner's decision 37 accepted for the sister criterion `m:946`, so the two criteria are read against one list. The coverage
 * gaps of the Discovery-02 follow-up are not on it: a gap is a question the discovery could not answer, and it keeps its owner in its own
 * register instead of being given a class here.
 *
 * WHERE A CLASS COMES FROM. From the row's own mark wherever the mark names one, read by its LEADING WORD as report 04's section 1 says a
 * composite mark is to be read. The names of the six and what report 04 calls each are read out of `REUSE_CLASSIFICATION.md`, which is their
 * key, so this file holds no second copy of the mapping. The few rows whose mark names no class are in the data file below, and no class is
 * taken from it on its word: an entry cites the line that carries the class, and the entry is refused when that line does not.
 *
 * WHAT IT REFUSES, exit 1 and nothing written: an entry of the data file that names no row, whose row says something else now, whose cited
 * words are not on the cited line, whose class is not the class of that line, or whose row carries a class of its own and needs no entry.
 *
 * IT ALSO PRINTS WHERE EACH FINDING OF REPORT 04 WAS READ (criterion `m:1090`). The report is another session's and is not rewritten, so a
 * finding whose own row names no file and line, or no tag, takes them from a second data file, `PLACES` below. A finding in neither is named
 * and refused.
 *
 * WHAT IT NAMES, exit 1 and the register written: a row that carries no class. The register prints the row under a heading of its own, so
 * that a reader sees which row it is and the guard is red until somebody reads it.
 *
 * Read-only on everything except the register. `tests/Unit/Ci/EveryRowOfTheFeatureListCarriesOneReuseClassTest` runs it in `--check` mode
 * and counts the same rows with a reader of its own.
 *
 * Usage: php docs/gcc/tools/build_reuse_classification.php [--check] [--data=<file>] [--places=<file>] [--print]
 *   --check        write nothing, exit 1 when the committed register differs from what this would write or a row carries no class
 *   --data=<file>  read the hand-read rows from this file instead of the committed one, which is how the guard proves what is refused
 *   --places=<file> read the places of report 04's findings from this file, for the same reason
 *   --print        write the register to standard output and touch no file
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

const REGISTER = 'docs/gcc/REUSE_CLASSIFICATION_REGISTER.md';

const KEY = 'docs/gcc/REUSE_CLASSIFICATION.md';

const DISCOVERY = 'docs/gcc/audits/2026-11-12-0115-discovery-01';

/** The same directory as a link of the register writes it, beside which the register stands. */
const DISCOVERY_FROM_HERE = 'audits/2026-11-12-0115-discovery-01';

const READ_BY_HAND = 'docs/gcc/tools/data/reuse-classes-of-the-annex-rows.json';

/** The report whose section 3 is the matrix, and the section of an annex that the matrix condenses. */
const MATRIX = '04';

/** The findings of the matrix report whose own row names no file and line, or no tag (m:1090). */
const PLACES = 'docs/gcc/tools/data/where-the-findings-of-report-04-were-read.json';

/** The sections of the matrix report whose rows are no findings: the key of the classes, and the proposals. */
const SECTIONS_WITHOUT_FINDINGS = '/^## (1|4)\./u';

const MATRIX_SECTION = '/^## 3\./u';

const ANNEX_SECTION = '/^## 5\./u';

/** Report 04 folds this mark of two annexes into Refactor, in its section 1 and in the key. */
const FOLDED = ['Isolate' => 'Refactor'];

/** The class of a row nobody has classed yet, which is the sixth of the requirement and none of report 04's five. */
const UNDECIDED = 'Unknown / Requires Verification';

/** How the reports head the column that carries the class. */
const CLASS_COLUMN = 'التصنيف';

function stop(string $why): never
{
    fwrite(STDERR, $why . "\n");
    exit(1);
}

/** The file a short code names: `04` is a report of Discovery-01 and `E02` is one of its annexes. */
function pathOf(string $code): string
{
    static $paths = [];

    $folder = REPOSITORY_ROOT . '/' . DISCOVERY . (str_starts_with($code, 'E') ? '/evidence/' : '/');
    $paths[$code] ??= glob($folder . $code . '-*.md')[0] ?? stop("no report of Discovery-01 is called {$code}");

    return $paths[$code];
}

/** @return array<int, string> the lines of a report, numbered from one as a citation numbers them */
function linesOf(string $code): array
{
    static $lines = [];

    if (!isset($lines[$code])) {
        $read = explode("\n", (string) file_get_contents(pathOf($code)));
        $lines[$code] = array_combine(range(1, count($read)), $read);
    }

    return $lines[$code];
}

function lineAt(string $place): string
{
    [$code, $number] = [...explode(':', $place), ''];

    return linesOf($code)[(int) $number] ?? '';
}

/**
 * The cells of a table row. A pipe the row escapes is part of its cell, which is how these reports write one.
 *
 * @return list<string>
 */
function cellsOf(string $line): array
{
    return array_map('trim', preg_split('/(?<!\\\\)\|/u', preg_replace('/^\||\|$/u', '', trim($line))) ?: []);
}

/**
 * The classes and what report 04 calls each, read out of the key's own table.
 *
 * @return array<string, string> report 04's word => the requirement's class
 */
function classesOfTheKey(): array
{
    $key = (string) file_get_contents(REPOSITORY_ROOT . '/' . KEY);
    preg_match_all('/^\| \*\*([^*|]+)\*\* \| (?:`([A-Za-z-]+)`|\*no class\*) \|/mu', $key, $rows, PREG_SET_ORDER);

    $classes = [];
    foreach ($rows as $row) {
        $classes[$row[2] ?? ''] = trim($row[1]);
    }

    if (count($classes) !== 6 || ($classes[''] ?? '') !== UNDECIDED) {
        stop(KEY . ' no longer maps the six classes in its table, and this register reads them from there');
    }

    return $classes;
}

/** The class a mark names, by its leading word, or null when it names none of report 04's five. */
function classNamedBy(string $mark, array $classes): ?string
{
    if (preg_match('/^[*`\s]*([A-Za-z][A-Za-z-]*)/u', $mark, $word) !== 1) {
        return null;
    }

    return $classes[FOLDED[$word[1]] ?? $word[1]] ?? null;
}

/**
 * Every table row of one section of a report: where it is, what it names and the mark in its class column, which is null where its table
 * has no such column.
 *
 * @return list<array{at: string, section: string, names: string, mark: string|null}>
 */
function rowsOfTheSection(string $code, string $sectionHeading): array
{
    $rows = [];
    $lines = linesOf($code);
    $header = [];
    $section = '';
    $inside = false;

    foreach ($lines as $number => $line) {
        if (str_starts_with($line, '## ')) {
            $inside = preg_match($sectionHeading, $line) === 1;
        }
        if (preg_match('/^#{2,3} (\d+(?:\.\d+)?)/u', $line, $heading) === 1) {
            $section = $heading[1];
        }
        if (!$inside || !str_starts_with($line, '|') || isTheRuleOfATable($line)) {
            continue;
        }
        if (isTheRuleOfATable($lines[$number + 1] ?? '')) {
            $header = cellsOf($line);

            continue;
        }

        $cells = cellsOf($line);
        $column = array_key_first(array_filter($header, static fn (string $title): bool => str_contains($title, CLASS_COLUMN)));
        $rows[] = [
            'at' => $code . ':' . $number,
            'section' => $section,
            'names' => ($header[0] ?? '') === '#' ? $cells[0] . ' ' . ($cells[1] ?? '') : $cells[0],
            'mark' => $column === null ? null : ($cells[$column] ?? ''),
        ];
    }

    return $rows;
}

function isTheRuleOfATable(string $line): bool
{
    return preg_match('/^\|(?:\s*:?-+:?\s*\|)+\s*$/', $line) === 1;
}

/** @return list<string> the codes of the annexes, `E01` to `E23` */
function annexes(): array
{
    return array_map(
        static fn (string $path): string => substr(basename($path), 0, 3),
        glob(REPOSITORY_ROOT . '/' . DISCOVERY . '/evidence/E*.md') ?: [],
    );
}

/** The class one cited line records: a matrix row's class column, or the first cell of report 04's own table of what a class means. */
function classOnTheLine(string $place, array $classes): ?string
{
    foreach (cellsOf(lineAt($place)) as $cell) {
        $class = classNamedBy($cell, $classes);

        if ($class !== null) {
            return $class;
        }
    }

    return null;
}

/**
 * The hand-read rows, each held to the lines it cites.
 *
 * @param list<array{at: string, section: string, names: string, mark: string|null}> $rows
 * @return array{array<string, array<string, mixed>>, list<array<string, string>>} the entries by row, and the classes a row holds back
 */
function readByHand(string $path, array $rows, array $classes): array
{
    $data = json_decode((string) @file_get_contents($path), true);
    if (!is_array($data) || !isset($data['rows'], $data['classes_the_row_itself_holds_back'])) {
        stop("{$path} is not the data file of the hand-read rows");
    }

    $byPlace = array_column($rows, null, 'at');
    $entries = [];
    $wrong = [];

    foreach ($data['rows'] as $entry) {
        $row = $byPlace[$entry['row']] ?? null;
        $problem = match (true) {
            $row === null => 'names no row of the feature list',
            !str_contains($row['names'], $entry['names']) => 'says "' . $entry['names'] . '" and the row says "' . $row['names'] . '"',
            classNamedBy((string) $row['mark'], $classes) !== null => 'needs no entry: its own mark names a class',
            isset($entries[$entry['row']]) => 'is entered twice',
            default => whatIsWrongWithTheEvidence($entry, $classes),
        };

        if ($problem !== null) {
            $wrong[] = $entry['row'] . ' ' . $problem;
        }
        $entries[$entry['row']] = $entry;
    }

    foreach ($data['classes_the_row_itself_holds_back'] as $reservation) {
        if (!isset($byPlace[$reservation['row']]) || !str_contains((string) $byPlace[$reservation['row']]['mark'], $reservation['words'])) {
            $wrong[] = $reservation['row'] . ' does not carry the mark "' . $reservation['words'] . '"';
        }
    }

    if ($wrong !== []) {
        stop("the hand-read rows and the reports disagree, and nothing was written:\n  " . implode("\n  ", $wrong));
    }

    return [$entries, $data['classes_the_row_itself_holds_back']];
}

/** What is wrong with one entry's evidence, or null when every line it cites says what the entry says it does. */
function whatIsWrongWithTheEvidence(array $entry, array $classes): ?string
{
    foreach ([...$entry['evidence'], ...($entry['read_and_not_taken'] ?? [])] as $citation) {
        if (!str_contains(lineAt($citation['at']), $citation['words'])) {
            return 'cites ' . $citation['at'] . ' for words that are not on that line: ' . $citation['words'];
        }
    }

    if (!in_array($entry['class'], $classes, true)) {
        return 'carries "' . $entry['class'] . '", which is none of the six classes';
    }
    if ($entry['class'] === UNDECIDED) {
        return trim((string) ($entry['who_settles_it'] ?? '')) === '' ? 'is not decided and names nobody who settles it' : null;
    }

    $recorded = array_values(array_unique(array_filter(array_map(
        static fn (array $citation): ?string => classOnTheLine($citation['at'], $classes),
        $entry['evidence'],
    ))));

    return $recorded === [$entry['class']]
        ? null
        : 'carries "' . $entry['class'] . '" and the lines it cites record ' . ($recorded === [] ? 'no class' : implode(' and ', $recorded));
}

/**
 * The findings of the matrix report, and whether a row names a file and a line, and a tag, itself.
 *
 * @return array<string, array{names: string, complete: bool, unknown: bool}> by place
 */
function findingsOfTheMatrix(): array
{
    $lines = linesOf(MATRIX);
    $findings = [];
    $counted = true;

    foreach ($lines as $number => $line) {
        if (str_starts_with($line, '## ')) {
            $counted = preg_match(SECTIONS_WITHOUT_FINDINGS, $line) !== 1;
        }
        if (!$counted || !str_starts_with($line, '|') || isTheRuleOfATable($line) || isTheRuleOfATable($lines[$number + 1] ?? '')) {
            continue;
        }

        $findings[MATRIX . ':' . $number] = [
            'names' => cellsOf($line)[0],
            'complete' => preg_match('/\b(?:lavkoo|lavkooapp|lavkooappseller):(?!\/)[A-Za-z0-9_.\/-]+:\d+/', $line) === 1
                && preg_match('/VERIFIED|INFERRED|UNKNOWN/', $line) === 1,
            'unknown' => str_contains($line, 'UNKNOWN'),
        ];
    }

    return $findings;
}

/**
 * Where each finding was read that does not say so itself.
 *
 * @return array{read_at: array<string, string>, rows: list<array<string, string>>, findings: int}
 */
function placesOfTheFindings(string $path): array
{
    $data = json_decode((string) @file_get_contents($path), true);
    if (!is_array($data) || !isset($data['rows'], $data['read_at'])) {
        stop("{$path} is not the data file of the places");
    }

    $findings = findingsOfTheMatrix();
    $wanted = array_filter($findings, static fn (array $finding): bool => !$finding['complete']);
    $entered = array_column($data['rows'], null, 'row');
    $wrong = array_map(static fn (string $row): string => $row . ' names no file, line and tag, and has no entry', array_keys(array_diff_key($wanted, $entered)));

    foreach ($data['rows'] as $entry) {
        $finding = $findings[$entry['row']] ?? null;
        $problem = match (true) {
            $finding === null => 'is no finding of the report',
            $finding['complete'] => 'needs no entry: its own row names all three',
            !str_starts_with($finding['names'], $entry['names']) => 'says "' . $entry['names'] . '" and the row says "' . $finding['names'] . '"',
            preg_match('/^(\w+):[\w.\/-]+:\d+$/', $entry['at'], $place) !== 1 || !isset($data['read_at'][$place[1]]) => 'names no file and line: ' . $entry['at'],
            !in_array($entry['state'], ['VERIFIED', 'INFERRED', 'UNKNOWN'], true) => 'carries the tag "' . $entry['state'] . '"',
            $entry['state'] === 'UNKNOWN' && !$finding['unknown'] => 'is entered as UNKNOWN, which its own row does not say',
            trim($entry['shows']) === '' => 'does not say what the line shows',
            default => null,
        };

        if ($problem !== null) {
            $wrong[] = $entry['row'] . ' ' . $problem;
        }
    }

    if (count($entered) !== count($data['rows'])) {
        $wrong[] = 'a row is entered twice';
    }
    if ($wrong !== []) {
        stop("the findings of the matrix report and their places disagree, and nothing was written:\n  " . implode("\n  ", $wrong));
    }

    return ['read_at' => $data['read_at'], 'rows' => $data['rows'], 'findings' => count($findings)];
}

/** @return list<string> */
function theFindingsAndTheirPlaces(array $places): array
{
    $count = static fn (string $state): int => count(array_filter($places['rows'], static fn (array $entry): bool => $entry['state'] === $state));

    return [
        '## Where each finding of report 04 was read',
        '',
        sprintf(
            'Criterion `m:1090` asks that each finding names a file, a line and VERIFIED or INFERRED. Of the **%d findings** of report 04, %d say all',
            $places['findings'],
            $places['findings'] - count($places['rows']),
        ),
        sprintf('three in their own row. The other **%d** are below. Its key of the classes and its eleven proposals are not findings.', count($places['rows'])),
        '',
        'Citations of this document are read at ' . implode(', ', array_map(static fn (string $repository, string $sha): string => "`{$repository}@{$sha}`", array_keys($places['read_at']), $places['read_at'])) . '.',
        '',
        sprintf('**VERIFIED** (%d): the line was opened at that commit and shows what the finding says. **INFERRED** (%d): the finding rests on more than', $count('VERIFIED'), $count('INFERRED')),
        sprintf('the line shows, and the last column says on what. **UNKNOWN** (%d): the code cannot answer, and the report says so itself.', $count('UNKNOWN')),
        '',
        '| Row | Finding | Read at | Tag | What the line shows |',
        '|---|---|---|---|---|',
        ...array_map(static fn (array $entry): string => sprintf(
            '| `%s` | %s | `%s` | %s | %s |',
            $entry['row'],
            findingsOfTheMatrix()[$entry['row']]['names'],
            $entry['at'],
            $entry['state'],
            $entry['shows'],
        ), $places['rows']),
        '',
    ];
}

/**
 * Every row with the class it carries, null where nothing gives it one.
 *
 * @return list<array{at: string, section: string, names: string, mark: string|null, class: string|null, where: string}>
 */
function classified(array $rows, array $entries, array $classes): array
{
    return array_map(static function (array $row) use ($entries, $classes): array {
        $entry = $entries[$row['at']] ?? null;
        $own = classNamedBy((string) $row['mark'], $classes);

        return $row + match (true) {
            $own !== null => ['class' => $own, 'where' => 'the row\'s own mark'],
            $entry === null => ['class' => null, 'where' => '**nowhere**'],
            $entry['class'] === UNDECIDED => ['class' => UNDECIDED, 'where' => 'not decided, see above'],
            default => ['class' => $entry['class'], 'where' => placesOf($entry['evidence'])],
        };
    }, $rows);
}

/** @param list<array{at: string, words: string}> $citations */
function placesOf(array $citations): string
{
    return implode(', ', array_map(static fn (string $place): string => "`{$place}`", array_unique(array_column($citations, 'at'))));
}

/** The mark as a table cell: what the row says, or that its table has no column for one. */
function markOf(array $row): string
{
    return $row['mark'] === null ? '*no column for a class*' : $row['mark'];
}

/** @return list<string> */
function theCounts(array $annexRows, array $matrixRows, array $classes): array
{
    $annex = array_count_values(array_filter(array_column($annexRows, 'class')));
    $matrix = array_count_values(array_filter(array_column($matrixRows, 'class')));
    $out = ['| Class | Report 04\'s word | Rows of the annexes | Components of the matrix |', '|---|---|---:|---:|'];

    foreach ($classes as $word => $class) {
        $out[] = sprintf('| **%s** | %s | %d | %d |', $class, $word === '' ? '*no class*' : "`{$word}`", $annex[$class] ?? 0, $matrix[$class] ?? 0);
    }

    $out[] = sprintf('| *no class at all* | | %d | %d |', count($annexRows) - array_sum($annex), count($matrixRows) - array_sum($matrix));
    $out[] = sprintf('| **total** | | **%d** | **%d** |', count($annexRows), count($matrixRows));

    return $out;
}

/** @return list<string> */
function theRowsWithoutAClass(array $rows): array
{
    $bare = array_filter($rows, static fn (array $row): bool => $row['class'] === null);
    if ($bare === []) {
        return ['None. A row that carries none is printed here by name, and the guard is red while one is.'];
    }

    return ['| Row | What it is | Its mark |', '|---|---|---|', ...array_map(
        static fn (array $row): string => sprintf('| `%s` | %s | %s |', $row['at'], $row['names'], markOf($row)),
        array_values($bare),
    )];
}

/** @return list<string> */
function theUndecided(array $rows, array $entries): array
{
    $out = ['| Row | What it is | Why no class can be told | Who settles it |', '|---|---|---|---|'];

    foreach ($rows as $row) {
        if ($row['class'] === UNDECIDED) {
            $entry = $entries[$row['at']];
            $why = $entry['why'] . ' Read at ' . placesOf($entry['evidence']) . '.';
            $out[] = sprintf('| `%s` | %s | %s | %s |', $row['at'], $row['names'], $why, $entry['who_settles_it']);
        }
    }

    return $out;
}

/** A line that classes something beside the row and was not followed, with its own words, so that a reader can disagree. */
function whatTheLineNotTakenSays(array $citation): string
{
    [$names, $mark] = cellsOf(lineAt($citation['at']));

    return sprintf('Not taken: `%s`, %s of %s.', $citation['at'], $mark, $names);
}

/** @return list<string> */
function theRowsReadByHand(array $rows, array $entries): array
{
    $out = ['| Row | What it is | Its mark | Class | Recorded at | Why that line answers for this row |', '|---|---|---|---|---|---|'];

    foreach ($rows as $row) {
        $entry = $entries[$row['at']] ?? null;
        if ($entry === null || $entry['class'] === UNDECIDED) {
            continue;
        }

        $out[] = sprintf(
            '| `%s` | %s | %s | %s | %s | %s |',
            $row['at'],
            $row['names'],
            markOf($row),
            $row['class'],
            $row['where'],
            implode(' ', [$entry['why'], ...array_map(whatTheLineNotTakenSays(...), $entry['read_and_not_taken'] ?? [])]),
        );
    }

    return $out;
}

function register(array $annexRows, array $matrixRows, array $entries, array $reservations, array $places, array $classes): string
{
    $all = [...$annexRows, ...$matrixRows];
    $byHand = count(array_filter($all, static fn (array $row): bool => isset($entries[$row['at']])));
    $undecided = count(array_filter($all, static fn (array $row): bool => $row['class'] === UNDECIDED));
    $report = basename(pathOf(MATRIX));

    $out = [
        '# The reuse register — every row of the feature list, its class, and where the class was recorded',
        '',
        '<!-- Generated by docs/gcc/tools/build_reuse_classification.php; edit the data file it reads, never this file. -->',
        '',
        'Built by `php docs/gcc/tools/build_reuse_classification.php`. What the six classes mean is in their key,',
        '[REUSE_CLASSIFICATION.md](./REUSE_CLASSIFICATION.md).',
        '',
        '## Which list is the feature list',
        '',
        sprintf('The reuse matrix of Discovery-01\'s [report 04](./%s/%s), **%d components**,', DISCOVERY_FROM_HERE, $report, count($matrixRows)),
        sprintf('with the **%d rows** of the annexes E01 to E23 it condenses. Criterion `m:427` ("Each feature is classified ... before it is', count($annexRows)),
        'designed") and its sister `m:946` ("Every subsystem component of the reuse matrix carries a class", the wording the owner\'s',
        'decision 37 gave it) are read against this ONE list.',
        '',
        'The 286 coverage gaps of the Discovery-02 follow-up are **not on it**. A gap is a question the discovery could not answer and not a',
        'feature: it stays an open question with an owner in [COVERAGE_GAPS.md](./COVERAGE_GAPS.md), and none is given a class here to make',
        'a number come out.',
        '',
        'What no register can say is whether a class is the RIGHT one: that is a reviewer\'s reading, and `m:949` does not take its place.',
        'Whether the class of a NEW feature came before its code is read out of the git history ([FEATURE_CLASSES.md](./FEATURE_CLASSES.md)).',
        '',
        '`E02:359` is line 359 of annex E02 and `04:44` is line 44 of report 04. A mark that names two classes is read by its leading word,',
        'as report 04 says in its section 1, and is printed whole so that nothing it adds is lost.',
        '',
        '## The count per class',
        '',
        ...theCounts($annexRows, $matrixRows, $classes),
        '',
        '## Rows that carry no class',
        '',
        ...theRowsWithoutAClass($all),
        '',
        '## Rows whose class is not decided',
        '',
        sprintf('%d, and each is the sixth class by name: designing against one of these is designing against a guess.', $undecided),
        '',
        ...theUndecided($all, $entries),
        '',
        '## Rows whose own mark names no class, and where their class is recorded',
        '',
        sprintf(
            '%d of the %d rows have their class somewhere else than in their own mark. Each cites the line that carries it, and the tool'
            . ' refuses an entry whose line does not.',
            $byHand - $undecided,
            count($all),
        ),
        '',
        ...theRowsReadByHand($all, $entries),
        '',
        '## Rows that hold back their own class',
        '',
        '| Row | Its mark | What the row says against it |',
        '|---|---|---|',
        ...array_map(
            static fn (array $held): string => sprintf('| `%s` | %s | %s |', $held['row'], $held['words'], $held['what_the_row_says_against_its_own_class']),
            $reservations,
        ),
        '',
        ...theFindingsAndTheirPlaces($places),
        '## The rows of the annexes',
    ];

    foreach (annexes() as $annex) {
        $own = array_values(array_filter($annexRows, static fn (array $row): bool => str_starts_with($row['at'], $annex . ':')));
        $file = basename(pathOf($annex));
        array_push(
            $out,
            '',
            sprintf('### %s — [%s](./%s/evidence/%s), %d rows', $annex, substr($file, 4, -3), DISCOVERY_FROM_HERE, $file, count($own)),
            '',
            '| Row | Component | Its mark | Class | Where the class was recorded |',
            '|---|---|---|---|---|',
            ...array_map(static fn (array $row): string => sprintf(
                '| `%s` | %s | %s | %s | %s |',
                $row['at'],
                $row['names'],
                markOf($row),
                $row['class'] ?? '**none**',
                $row['where'],
            ), $own),
        );
    }

    array_push(
        $out,
        '',
        '## The components of the matrix',
        '',
        '| Row | Section | Component | Its mark | Class |',
        '|---|---|---|---|---|',
        ...array_map(static fn (array $row): string => sprintf(
            '| `%s` | %s | %s | %s | %s |',
            $row['at'],
            $row['section'],
            $row['names'],
            markOf($row),
            $row['class'] ?? '**none**',
        ), $matrixRows),
    );

    return implode("\n", $out) . "\n";
}

$options = getopt('', ['check', 'print', 'data:', 'places:']);
$classes = classesOfTheKey();
$annexRows = array_merge(...array_map(static fn (string $annex): array => rowsOfTheSection($annex, ANNEX_SECTION), annexes()));
$matrixRows = rowsOfTheSection(MATRIX, MATRIX_SECTION);
[$entries, $reservations] = readByHand($options['data'] ?? REPOSITORY_ROOT . '/' . READ_BY_HAND, [...$annexRows, ...$matrixRows], $classes);

$annexRows = classified($annexRows, $entries, $classes);
$matrixRows = classified($matrixRows, $entries, $classes);
$places = placesOfTheFindings($options['places'] ?? REPOSITORY_ROOT . '/' . PLACES);
$register = register($annexRows, $matrixRows, $entries, $reservations, $places, $classes);

$bare = array_column(array_filter([...$annexRows, ...$matrixRows], static fn (array $row): bool => $row['class'] === null), 'at');
$file = REPOSITORY_ROOT . '/' . REGISTER;

if (isset($options['print'])) {
    fwrite(STDOUT, $register);
} elseif (isset($options['check'])) {
    if ($register !== (string) @file_get_contents($file)) {
        stop(REGISTER . ' is not what this tool writes. Run php docs/gcc/tools/build_reuse_classification.php');
    }
} else {
    file_put_contents($file, $register);
}

if ($bare !== []) {
    stop(count($bare) . ' row(s) of the feature list carry no class: ' . implode(', ', $bare));
}

if (!isset($options['print'])) {
    fwrite(STDOUT, sprintf("%s: %d rows of the annexes and %d components, every one with a class\n", REGISTER, count($annexRows), count($matrixRows)));
}
